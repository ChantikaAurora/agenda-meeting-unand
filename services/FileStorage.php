<?php

declare(strict_types=1);

namespace app\services;

use Yii;
use yii\helpers\FileHelper;

/**
 * FileStorage memusatkan lokasi penyimpanan & penyelesaian path untuk
 * semua file yang di-upload/di-generate (notulen, lampiran, tanda tangan, QR).
 *
 * Prinsip keamanan:
 * - File FISIK disimpan di luar webroot (`@storage`), sehingga tidak bisa
 *   diakses langsung lewat URL -- harus lewat controller yang memeriksa izin.
 * - Path yang tersimpan di database tetap kompatibel ke belakang dengan
 *   format lama `uploads/<kategori>/<nama-file>`.
 * - `resolve()` menolak path traversal dan hanya mengembalikan file yang
 *   benar-benar ada di dalam folder storage (atau webroot lama sebagai
 *   fallback untuk data lama).
 */
class FileStorage
{
    public const CAT_NOTULEN = 'notulen';
    public const CAT_LAMPIRAN = 'lampiran';
    public const CAT_SIGNATURES = 'signatures';
    public const CAT_QRCODES = 'qrcodes';

    /**
     * Path relatif (untuk disimpan di DB) dari kategori + nama file.
     */
    public static function dbPath(string $category, string $filename): string
    {
        return 'uploads/' . $category . '/' . $filename;
    }

    /**
     * Folder fisik untuk sebuah kategori, dibuat bila belum ada.
     */
    public static function dir(string $category): string
    {
        $dir = Yii::getAlias('@storage') . DIRECTORY_SEPARATOR . $category;
        if (!is_dir($dir)) {
            FileHelper::createDirectory($dir, 0755);
        }

        return $dir;
    }

    /**
     * Nama file acak yang aman + tidak memuat data pribadi.
     */
    public static function randomFilename(string $extension): string
    {
        $extension = strtolower(ltrim($extension, '.'));

        return Yii::$app->security->generateRandomString(32) . '.' . $extension;
    }

    /**
     * Ubah path relatif (DB) menjadi path absolut di disk.
     *
     * Mengembalikan null kalau file tidak ada atau path tidak aman.
     */
    public static function resolve(?string $dbPath): ?string
    {
        $dbPath = trim(str_replace('\\', '/', (string) $dbPath));

        if ($dbPath === '') {
            return null;
        }

        // Tolak URL eksternal & traversal.
        if (preg_match('#^(https?:)?//#i', $dbPath) || str_contains($dbPath, '..')) {
            return null;
        }

        // Buang prefix `uploads/` bila ada (format DB lama & baru).
        $relative = preg_replace('#^/?uploads/#', '', $dbPath);
        $relative = ltrim((string) $relative, '/');

        if ($relative === '') {
            return null;
        }

        $storage = realpath(Yii::getAlias('@storage'));
        $legacyWebroot = realpath(Yii::getAlias('@webroot') . '/uploads');

        $candidates = [];

        if ($storage !== false) {
            $candidates[] = $storage . DIRECTORY_SEPARATOR . $relative;
        }
        if ($legacyWebroot !== false) {
            $candidates[] = $legacyWebroot . DIRECTORY_SEPARATOR . $relative;
        }

        foreach ($candidates as $candidate) {
            $real = realpath($candidate);

            if ($real === false || !is_file($real)) {
                continue;
            }

            // Pastikan hasil akhir tetap di dalam salah satu folder yang diizinkan.
            if (
                ($storage !== false && str_starts_with($real, rtrim($storage, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR))
                || ($legacyWebroot !== false && str_starts_with($real, rtrim($legacyWebroot, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR))
            ) {
                return $real;
            }
        }

        return null;
    }

    /**
     * Apakah file untuk path relatif ini ada.
     */
    public static function exists(?string $dbPath): bool
    {
        return self::resolve($dbPath) !== null;
    }
}
