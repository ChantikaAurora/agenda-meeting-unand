<?php

declare(strict_types=1);

namespace app\services;

use app\models\Agenda;
use app\models\Lampiran;

/**
 * StatusNotulenResolver menentukan status dokumentasi notulen sebuah agenda.
 *
 * Sebelumnya logika ini ditulis TIGA kali dengan aturan yang berbeda:
 *
 *   1. NotulisController::hitungStatusNotulen()  -> abaikan file fisik
 *   2. views/notulis/dashboard.php ($statusFor)  -> abaikan file fisik
 *   3. views/notulis/index.php (statusNotulenBadge + latestAvailableLampiran)
 *      -> mewajibkan file fisik ada
 *
 * Akibatnya satu agenda yang sama bisa tampil "Selesai Diunggah" di Dashboard
 * tetapi "Belum Diunggah" di Daftar Agenda. Perbedaan ini muncul ketika record
 * lampiran ada di database tapi file fisiknya tidak ditemukan -- misalnya
 * karena data seed, file terhapus manual, atau kegagalan upload.
 *
 * Kelas ini jadi satu-satunya sumber kebenaran aturan tersebut. Semua halaman
 * (dashboard, daftar agenda, filter, statistik, tombol aksi) WAJIB memakainya
 * supaya tidak bisa berbeda lagi.
 *
 * Aturan yang dipakai:
 *   - Hanya lampiran yang belum dihapus (deleted_at NULL) yang dihitung.
 *   - Lampiran terbaru ditentukan dari lampiran_id terbesar.
 *   - Status 'final' hanya sah kalau file fisiknya benar-benar ada. Record
 *     yatim (file hilang) tidak boleh diklaim sebagai "sudah diunggah",
 *     karena notulennya tidak bisa dibuka sama sekali.
 *   - Status 'draft' tetap dianggap "Draft" walau file fisiknya hilang,
 *     supaya pengguna diarahkan memperbaiki/mengunggah ulang, bukan diberi
 *     tombol "Lihat Berkas" yang pasti gagal.
 *   - 'Email Terkirim' hanya berlaku bila email benar-benar sudah dikirim.
 */
final class StatusNotulenResolver
{
    public const BELUM_DIUNGGAH = 'Belum Diunggah';
    public const DRAFT = 'Draft';
    public const SELESAI_DIUNGGAH = 'Selesai Diunggah';
    public const EMAIL_TERKIRIM = 'Email Terkirim';

    /**
     * Semua status yang mungkin, berurutan untuk kebutuhan dropdown filter.
     *
     * @return array<string,string>
     */
    public static function pilihan(): array
    {
        return [
            self::BELUM_DIUNGGAH => self::BELUM_DIUNGGAH,
            self::DRAFT => self::DRAFT,
            self::SELESAI_DIUNGGAH => self::SELESAI_DIUNGGAH,
            self::EMAIL_TERKIRIM => self::EMAIL_TERKIRIM,
        ];
    }

    /**
     * Lampiran terbaru yang masih aktif (belum dihapus).
     *
     * Tidak menyaring berdasarkan keberadaan file fisik: pemanggil yang
     * butuh file (mis. tombol "Lihat Berkas") harus memakai
     * {@see lampiranTerbaruYangAda()}.
     */
    public static function lampiranTerbaru(Agenda $agenda): ?Lampiran
    {
        $kandidat = [];

        foreach ($agenda->lampirans as $lampiran) {
            if ($lampiran->deleted_at !== null) {
                continue;
            }
            $kandidat[] = $lampiran;
        }

        if ($kandidat === []) {
            return null;
        }

        usort(
            $kandidat,
            static fn (Lampiran $a, Lampiran $b): int => $b->lampiran_id <=> $a->lampiran_id
        );

        return $kandidat[0];
    }

    /**
     * Lampiran terbaru yang file fisiknya benar-benar bisa dibuka.
     *
     * Dipakai untuk memutuskan apakah tombol "Lihat Berkas" layak ditampilkan.
     */
    public static function lampiranTerbaruYangAda(Agenda $agenda): ?Lampiran
    {
        $kandidat = [];

        foreach ($agenda->lampirans as $lampiran) {
            if ($lampiran->deleted_at !== null) {
                continue;
            }
            if (empty($lampiran->file_path) || !FileStorage::exists($lampiran->file_path)) {
                continue;
            }
            $kandidat[] = $lampiran;
        }

        if ($kandidat === []) {
            return null;
        }

        usort(
            $kandidat,
            static fn (Lampiran $a, Lampiran $b): int => $b->lampiran_id <=> $a->lampiran_id
        );

        return $kandidat[0];
    }

    /**
     * Apakah agenda ini punya berkas notulen yang benar-benar bisa dibuka?
     */
    public static function punyaBerkasTerbaca(Agenda $agenda): bool
    {
        return self::lampiranTerbaruYangAda($agenda) !== null;
    }

    /**
     * Hitung status notulen sebuah agenda.
     */
    public static function resolve(Agenda $agenda): string
    {
        $lampiran = self::lampiranTerbaru($agenda);

        if ($lampiran === null) {
            return self::BELUM_DIUNGGAH;
        }

        // Draft selalu Draft: pengguna perlu memperbaiki/mengunggah ulang,
        // terlepas dari ada tidaknya file fisik.
        if ($lampiran->status === Lampiran::STATUS_DRAFT) {
            return self::DRAFT;
        }

        // Sampai di sini statusnya final. Kalau file fisiknya hilang, jangan
        // mengklaim "sudah diunggah" -- notulennya tidak bisa dibuka.
        if (!self::punyaBerkasTerbaca($agenda)) {
            return self::BELUM_DIUNGGAH;
        }

        if (!empty($lampiran->email_sent_at)) {
            return self::EMAIL_TERKIRIM;
        }

        return self::SELESAI_DIUNGGAH;
    }

    /**
     * Kelas CSS badge untuk sebuah status.
     */
    public static function kelasBadge(string $status): string
    {
        return match ($status) {
            self::BELUM_DIUNGGAH => 'red',
            self::DRAFT => 'gray',
            self::EMAIL_TERKIRIM => 'blue',
            default => 'green',
        };
    }

    /**
     * Label aksi utama yang sesuai untuk sebuah status.
     */
    public static function labelAksi(string $status): string
    {
        return match ($status) {
            self::BELUM_DIUNGGAH => 'Upload Notulen',
            self::DRAFT => 'Edit Notulen',
            default => 'Lihat Berkas',
        };
    }

    /**
     * Apakah status ini sudah punya berkas yang bisa dilihat?
     */
    public static function sudahDiunggah(string $status): bool
    {
        return in_array($status, [self::SELESAI_DIUNGGAH, self::EMAIL_TERKIRIM], true);
    }
}
