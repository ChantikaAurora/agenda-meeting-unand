<?php

declare(strict_types=1);

namespace app\controllers;

use Yii;
use app\models\Absensi;
use app\models\Agenda;
use app\models\Lampiran;
use app\services\FileStorage;
use yii\filters\AccessControl;
use yii\filters\VerbFilter;
use yii\web\Controller;
use yii\web\NotFoundHttpException;
use yii\web\Response;

/**
 * FileController menyajikan file yang disimpan di luar webroot (@storage):
 * tanda tangan peserta, notulen, foto dokumentasi, dan QR code.
 *
 * Semua action WAJIB login dan diperiksa izinnya. Dengan begini file tidak
 * lagi bisa diakses langsung lewat URL tebakan, dan tidak ada nama file yang
 * membocorkan nomor identitas peserta.
 */
class FileController extends Controller
{
    public function behaviors(): array
    {
        return [
            'access' => [
                'class' => AccessControl::class,
                'rules' => [
                    [
                        'allow' => true,
                        'actions' => ['qrcode'],
                        'matchCallback' => static fn (): bool => self::hasAny(['viewAgenda', 'manageAgenda']),
                    ],
                    [
                        'allow' => true,
                        'actions' => ['signature'],
                        'matchCallback' => static fn (): bool => self::hasAny(['viewLaporan', 'manageLampiran', 'manageMember']),
                    ],
                    [
                        'allow' => true,
                        'actions' => ['lampiran'],
                        'matchCallback' => static fn (): bool => self::hasAny(['manageLampiran', 'viewAgenda']),
                    ],
                    [
                        'allow' => false,
                    ],
                ],
            ],
            'verbs' => [
                'class' => VerbFilter::class,
                'actions' => [
                    '*' => ['GET'],
                ],
            ],
        ];
    }

    private static function hasAny(array $permissions): bool
    {
        /** @var \app\models\User|null $identity */
        $identity = Yii::$app->user->identity;

        if ($identity === null) {
            return false;
        }

        foreach ($permissions as $permission) {
            if ($identity->can($permission)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Sajikan QR code absensi milik sebuah agenda.
     */
    public function actionQrcode(int $id): Response
    {
        $agenda = Agenda::findOne(['agenda_id' => $id, 'deleted_at' => null]);

        if ($agenda === null || empty($agenda->qr_code_path)) {
            throw new NotFoundHttpException('QR Code tidak ditemukan.');
        }

        return $this->serve($agenda->qr_code_path, 'qr-agenda-' . $agenda->agenda_id . '.png', inline: true);
    }

    /**
     * Sajikan gambar tanda tangan peserta berdasarkan id absensi.
     */
    public function actionSignature(int $id): Response
    {
        $absensi = Absensi::findOne(['absensi_id' => $id, 'deleted_at' => null]);

        if ($absensi === null || empty($absensi->tanda_tangan_path)) {
            throw new NotFoundHttpException('Tanda tangan tidak ditemukan.');
        }

        return $this->serve($absensi->tanda_tangan_path, 'ttd-' . $absensi->absensi_id . '.png', inline: true);
    }

    /**
     * Sajikan file lampiran/notulen (inline untuk preview, unduh bila diminta).
     */
    public function actionLampiran(int $id): Response
    {
        $lampiran = Lampiran::findOne(['lampiran_id' => $id, 'deleted_at' => null]);

        if ($lampiran === null) {
            throw new NotFoundHttpException('Lampiran tidak ditemukan.');
        }

        $download = (bool) Yii::$app->request->get('download', false);
        $filename = $lampiran->original_name ?: basename((string) $lampiran->file_path);

        return $this->serve($lampiran->file_path, $filename, inline: !$download);
    }

    /**
     * Kirim file ke browser dengan header yang aman.
     */
    private function serve(?string $dbPath, string $downloadName, bool $inline): Response
    {
        $file = FileStorage::resolve($dbPath);

        if ($file === null) {
            throw new NotFoundHttpException('File tidak ditemukan di server.');
        }

        $response = Yii::$app->response;
        $response->headers->set('Content-Type', $this->mimeType($file));
        $response->headers->set('X-Content-Type-Options', 'nosniff');
        // Cegah file yang di-serve dirender sebagai HTML (mitigasi XSS via upload).
        $response->headers->set('Content-Security-Policy', "default-src 'none'; img-src 'self'; object-src 'none'; sandbox");

        return $response->sendFile($file, $downloadName, ['inline' => $inline]);
    }

    private function mimeType(string $file): string
    {
        $extension = strtolower(pathinfo($file, PATHINFO_EXTENSION));

        return match ($extension) {
            'pdf'  => 'application/pdf',
            'doc'  => 'application/msword',
            'docx' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
            'xls'  => 'application/vnd.ms-excel',
            'xlsx' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'ppt'  => 'application/vnd.ms-powerpoint',
            'pptx' => 'application/vnd.openxmlformats-officedocument.presentationml.presentation',
            'png'  => 'image/png',
            'jpg', 'jpeg' => 'image/jpeg',
            'gif'  => 'image/gif',
            'webp' => 'image/webp',
            default => 'application/octet-stream',
        };
    }
}
