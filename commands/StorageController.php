<?php

declare(strict_types=1);

namespace app\commands;

use app\models\Absensi;
use app\models\Agenda;
use app\models\Lampiran;
use app\services\FileStorage;
use Yii;
use yii\console\Controller;
use yii\console\ExitCode;

/**
 * Memindahkan file lama dari webroot (`web/uploads/...`) ke folder
 * penyimpanan baru di luar webroot (`@storage`), lalu memperbarui path di
 * database supaya tetap kompatibel.
 *
 * Jalankan sekali setelah upgrade:
 *   php yii storage/migrate
 *
 * Gunakan --dry-run untuk melihat rencana tanpa mengubah apa pun.
 */
class StorageController extends Controller
{
    /** @var bool Hanya tampilkan rencana, jangan ubah file/DB. */
    public $dryRun = false;

    /** @var bool Hapus file lama di webroot setelah berhasil dipindah. */
    public $deleteOld = true;

    public function options($actionID): array
    {
        return array_merge(parent::options($actionID), ['dryRun', 'deleteOld']);
    }

    public function optionAliases(): array
    {
        return array_merge(parent::optionAliases(), ['d' => 'dryRun']);
    }

    public function actionMigrate(): int
    {
        $moved = 0;
        $skipped = 0;
        $missing = 0;

        // ---------- 1. Lampiran & notulen ----------
        foreach (Lampiran::find()->all() as $lampiran) {
            $category = $lampiran->jenis_lampiran === 'notulen'
                ? FileStorage::CAT_NOTULEN
                : FileStorage::CAT_LAMPILAN;

            [$newPath, $status] = $this->relocate($lampiran->file_path, $category);

            if ($status === 'moved') {
                if (!$this->dryRun) {
                    $lampiran->file_path = $newPath;
                    $lampiran->save(false, ['file_path']);
                }
                $moved++;
            } elseif ($status === 'missing') {
                $missing++;
            } else {
                $skipped++;
            }
        }

        // ---------- 2. Tanda tangan absensi ----------
        foreach (Absensi::find()->all() as $absensi) {
            [$newPath, $status] = $this->relocate($absensi->tanda_tangan_path, FileStorage::CAT_SIGNATURES);

            if ($status === 'moved') {
                if (!$this->dryRun) {
                    $absensi->tanda_tangan_path = $newPath;
                    $absensi->save(false, ['tanda_tangan_path']);
                }
                $moved++;
            } elseif ($status === 'missing') {
                $missing++;
            } else {
                $skipped++;
            }
        }

        // ---------- 3. QR code agenda ----------
        foreach (Agenda::find()->all() as $agenda) {
            [$newPath, $status] = $this->relocate($agenda->qr_code_path, FileStorage::CAT_QRCODES);

            if ($status === 'moved') {
                if (!$this->dryRun) {
                    $agenda->qr_code_path = $newPath;
                    $agenda->save(false, ['qr_code_path']);
                }
                $moved++;
            } elseif ($status === 'missing') {
                $missing++;
            } else {
                $skipped++;
            }
        }

        // ---------- 4. Sapu file yatim yang tersisa di webroot ----------
        // File yang tidak lagi direferensikan DB tetap berbahaya kalau
        // dibiarkan di webroot (masih bisa diakses lewat URL langsung),
        // jadi ikut dipindahkan ke storage.
        $orphans = $this->sweepOrphans();
        $moved += $orphans;

        $this->stdout("\nRingkasan:\n", \yii\helpers\Console::FG_GREEN);
        $this->stdout("  dipindah : {$moved}\n");
        $this->stdout("  dilewati : {$skipped}\n");
        $this->stdout("  hilang   : {$missing}\n");
        $this->stdout("  yatim    : {$orphans}\n");

        if ($this->dryRun) {
            $this->stdout("\n(--dry-run: tidak ada perubahan yang disimpan)\n", \yii\helpers\Console::FG_YELLOW);
        }

        return ExitCode::OK;
    }

    /**
     * Pindahkan file yatim (tidak direferensikan DB) dari webroot ke storage
     * sesuai kategori folder asalnya. Mengembalikan jumlah file dipindah.
     */
    private function sweepOrphans(): int
    {
        $map = [
            'notulen' => FileStorage::CAT_NOTULEN,
            'lampiran' => FileStorage::CAT_LAMPIRAN,
            'signatures' => FileStorage::CAT_SIGNATURES,
            'qrcodes' => FileStorage::CAT_QRCODES,
            'ttd' => FileStorage::CAT_SIGNATURES,
        ];

        $webrootUploads = Yii::getAlias('@webroot') . '/uploads';
        $count = 0;

        foreach ($map as $folder => $category) {
            $dir = $webrootUploads . '/' . $folder;

            if (!is_dir($dir)) {
                continue;
            }

            $iterator = new \RecursiveIteratorIterator(
                new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS)
            );

            foreach ($iterator as $fileInfo) {
                if (!$fileInfo->isFile()) {
                    continue;
                }

                $basename = $fileInfo->getFilename();
                if (in_array($basename, ['.htaccess', '.gitkeep'], true)) {
                    continue;
                }

                $filename = $basename;
                $targetDir = FileStorage::dir($category);
                $target = $targetDir . DIRECTORY_SEPARATOR . $filename;

                if (is_file($target)) {
                    $filename = Yii::$app->security->generateRandomString(8) . '-' . $basename;
                    $target = $targetDir . DIRECTORY_SEPARATOR . $filename;
                }

                $this->stdout("  [yatim] {$fileInfo->getPathname()} -> storage/{$category}/{$filename}\n");

                if ($this->dryRun) {
                    $count++;
                    continue;
                }

                if (@rename($fileInfo->getPathname(), $target) || @copy($fileInfo->getPathname(), $target)) {
                    if ($this->deleteOld && is_file($fileInfo->getPathname())) {
                        @unlink($fileInfo->getPathname());
                    }
                    @chmod($target, 0644);
                    $count++;
                }
            }
        }

        return $count;
    }

    /**
     * Pindahkan satu file dari lokasi lama ke @storage/<category>.
     *
     * @return array{0: string|null, 1: string} [path DB baru, status]
     */
    private function relocate(?string $dbPath, string $category): array
    {
        $dbPath = trim((string) $dbPath);

        if ($dbPath === '') {
            return [null, 'skip'];
        }

        $source = $this->legacyAbsolutePath($dbPath);

        if ($source === null || !is_file($source)) {
            // Mungkin sudah berada di storage.
            return [null, FileStorage::exists($dbPath) ? 'skip' : 'missing'];
        }

        $filename = basename($source);
        $targetDir = FileStorage::dir($category);
        $target = $targetDir . DIRECTORY_SEPARATOR . $filename;

        // Hindari menimpa file yang sudah ada.
        if (is_file($target) && realpath($target) !== realpath($source)) {
            $filename = Yii::$app->security->generateRandomString(8) . '-' . $filename;
            $target = $targetDir . DIRECTORY_SEPARATOR . $filename;
        }

        $this->stdout("  {$dbPath} -> storage/{$category}/{$filename}\n");

        if ($this->dryRun) {
            return [FileStorage::dbPath($category, $filename), 'moved'];
        }

        if (!@rename($source, $target)) {
            if (!@copy($source, $target)) {
                $this->stderr("  GAGAL memindahkan {$source}\n", \yii\helpers\Console::FG_RED);
                return [null, 'missing'];
            }
            if ($this->deleteOld) {
                @unlink($source);
            }
        }

        @chmod($target, 0644);

        return [FileStorage::dbPath($category, $filename), 'moved'];
    }

    /**
     * Path absolut lokasi lama (webroot/uploads/...).
     */
    private function legacyAbsolutePath(string $dbPath): ?string
    {
        $relative = preg_replace('#^/?uploads/#', '', $dbPath);
        $relative = ltrim((string) $relative, '/');

        if ($relative === '' || str_contains($relative, '..')) {
            return null;
        }

        $candidates = [
            Yii::getAlias('@webroot') . '/uploads/' . $relative,
            Yii::getAlias('@storage') . '/' . $relative,
        ];

        foreach ($candidates as $candidate) {
            if (is_file($candidate)) {
                return $candidate;
            }
        }

        return null;
    }
}
