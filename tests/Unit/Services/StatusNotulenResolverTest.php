<?php

declare(strict_types=1);

namespace app\tests\Unit\Services;

use app\models\Agenda;
use app\models\Lampiran;
use app\services\FileStorage;
use app\services\StatusNotulenResolver;

/**
 * Regression test untuk konsistensi status notulen.
 *
 * Bug yang dijaga:
 *   Status notulen dihitung dengan tiga cara berbeda di tiga tempat
 *   (NotulisController, views/notulis/dashboard.php, views/notulis/index.php).
 *   Dashboard menganggap record lampiran di database sebagai bukti "sudah
 *   diunggah", sedangkan Daftar Agenda mewajibkan file fisiknya ada. Untuk
 *   agenda yang record-nya ada tapi filenya hilang, keduanya menampilkan
 *   status berbeda.
 *
 * Test ini mengunci satu aturan tunggal lewat StatusNotulenResolver.
 */
final class StatusNotulenResolverTest extends \Codeception\Test\Unit
{
    /** @var Agenda[] */
    private array $agendaDibuat = [];

    /** @var string[] */
    private array $fileDibuat = [];

    protected function _after()
    {
        foreach ($this->agendaDibuat as $agenda) {
            foreach ($agenda->lampirans as $lampiran) {
                $lampiran->delete();
            }
            $agenda->delete();
        }

        foreach ($this->fileDibuat as $file) {
            @unlink($file);
        }

        $this->agendaDibuat = [];
        $this->fileDibuat = [];
    }

    private function buatAgenda(): Agenda
    {
        $agenda = new Agenda();
        $agenda->pembahasan = 'Agenda uji status notulen';
        $agenda->nomor_surat = 'UJI/NOTULEN/2026';
        $agenda->tanggal = '2026-01-10';
        $agenda->waktu_mulai = '09:00:00';
        $agenda->waktu_selesai = '11:00:00';
        $agenda->tahun_akademik = '2025/2026';
        $agenda->lokasi_id = 1;
        $agenda->status = Agenda::STATUS_SELESAI;
        $agenda->save(false);

        $this->agendaDibuat[] = $agenda;

        return $agenda;
    }

    /**
     * Buat lampiran dengan file fisik sungguhan di storage.
     */
    private function buatLampiranBerfile(Agenda $agenda, string $status): Lampiran
    {
        $dir = FileStorage::dir(FileStorage::CAT_NOTULEN);
        $nama = 'uji-' . uniqid() . '.pdf';
        $path = $dir . DIRECTORY_SEPARATOR . $nama;
        file_put_contents($path, '%PDF-1.4 dummy');
        $this->fileDibuat[] = $path;

        return $this->buatLampiran($agenda, $status, FileStorage::dbPath(FileStorage::CAT_NOTULEN, $nama));
    }

    /**
     * Buat lampiran yang record-nya ada tapi file fisiknya TIDAK ada.
     */
    private function buatLampiranYatim(Agenda $agenda, string $status): Lampiran
    {
        return $this->buatLampiran($agenda, $status, 'uploads/notulen/tidak-ada-' . uniqid() . '.pdf');
    }

    private function buatLampiran(Agenda $agenda, string $status, string $filePath): Lampiran
    {
        $lampiran = new Lampiran();
        $lampiran->agenda_id = $agenda->agenda_id;
        $lampiran->jenis_lampiran = 'notulen';
        $lampiran->file_path = $filePath;
        $lampiran->original_name = basename($filePath);
        $lampiran->uploaded_by = 1;
        $lampiran->status = $status;
        $lampiran->save(false);

        // Relasi sudah di-cache; bersihkan cache-nya supaya resolver membaca
        // data terbaru dari database. (Jangan pakai unlink(): parameter ketiga
        // unlink() adalah $delete yang justru menghapus record lampiran.)
        unset($agenda->lampirans);

        return $lampiran;
    }

    public function testTanpaLampiranBerartiBelumDiunggah()
    {
        $agenda = $this->buatAgenda();

        verify(StatusNotulenResolver::resolve($agenda))
            ->equals(StatusNotulenResolver::BELUM_DIUNGGAH);
        verify(StatusNotulenResolver::punyaBerkasTerbaca($agenda))->false();
    }

    public function testLampiranFinalDenganFileBerartiSelesaiDiunggah()
    {
        $agenda = $this->buatAgenda();
        $this->buatLampiranBerfile($agenda, Lampiran::STATUS_FINAL);

        verify(StatusNotulenResolver::resolve($agenda))
            ->equals(StatusNotulenResolver::SELESAI_DIUNGGAH);
        verify(StatusNotulenResolver::punyaBerkasTerbaca($agenda))->true();
    }

    /**
     * Inti bug: record ada, file hilang.
     *
     * Sebelum perbaikan, dashboard bilang "Selesai Diunggah" sementara
     * daftar agenda bilang "Belum Diunggah".
     */
    public function testRecordYatimTidakDiklaimSudahDiunggah()
    {
        $agenda = $this->buatAgenda();
        $this->buatLampiranYatim($agenda, Lampiran::STATUS_FINAL);

        verify(StatusNotulenResolver::resolve($agenda))
            ->equals(StatusNotulenResolver::BELUM_DIUNGGAH);
        verify(StatusNotulenResolver::punyaBerkasTerbaca($agenda))->false();
    }

    public function testDraftTetapDraftWalauFileHilang()
    {
        $agenda = $this->buatAgenda();
        $this->buatLampiranYatim($agenda, Lampiran::STATUS_DRAFT);

        // Draft harus tetap Draft supaya pengguna diarahkan mengunggah ulang.
        verify(StatusNotulenResolver::resolve($agenda))
            ->equals(StatusNotulenResolver::DRAFT);
        verify(StatusNotulenResolver::punyaBerkasTerbaca($agenda))->false();
    }

    public function testDraftDenganFileTetapDraft()
    {
        $agenda = $this->buatAgenda();
        $this->buatLampiranBerfile($agenda, Lampiran::STATUS_DRAFT);

        verify(StatusNotulenResolver::resolve($agenda))
            ->equals(StatusNotulenResolver::DRAFT);
    }

    public function testEmailTerkirimDihormati()
    {
        $agenda = $this->buatAgenda();
        $lampiran = $this->buatLampiranBerfile($agenda, Lampiran::STATUS_FINAL);

        $lampiran->email_sent_at = date('Y-m-d H:i:s');
        $lampiran->save(false);
        $agenda->refresh();

        verify(StatusNotulenResolver::resolve($agenda))
            ->equals(StatusNotulenResolver::EMAIL_TERKIRIM);
        verify(StatusNotulenResolver::sudahDiunggah(StatusNotulenResolver::EMAIL_TERKIRIM))->true();
    }

    public function testLampiranTerhapusDiabaikan()
    {
        $agenda = $this->buatAgenda();
        $lampiran = $this->buatLampiranBerfile($agenda, Lampiran::STATUS_FINAL);

        $lampiran->deleted_at = date('Y-m-d H:i:s');
        $lampiran->save(false);
        $agenda->refresh();

        verify(StatusNotulenResolver::resolve($agenda))
            ->equals(StatusNotulenResolver::BELUM_DIUNGGAH);
    }

    public function testLampiranTerbaruYangDipakai()
    {
        $agenda = $this->buatAgenda();

        // Lampiran lama sudah final & berfile, lalu diunggah draft baru.
        $this->buatLampiranBerfile($agenda, Lampiran::STATUS_FINAL);
        $this->buatLampiranBerfile($agenda, Lampiran::STATUS_DRAFT);

        // Yang menentukan adalah lampiran terbaru (draft).
        verify(StatusNotulenResolver::resolve($agenda))
            ->equals(StatusNotulenResolver::DRAFT);
    }

    public function testPilihanStatusMencakupEmailTerkirim()
    {
        $pilihan = StatusNotulenResolver::pilihan();

        // Filter UI dulu tidak menyediakan "Email Terkirim".
        verify($pilihan)->arrayHasKey(StatusNotulenResolver::EMAIL_TERKIRIM);
        verify($pilihan)->arrayHasKey(StatusNotulenResolver::BELUM_DIUNGGAH);
        verify($pilihan)->arrayHasKey(StatusNotulenResolver::DRAFT);
        verify($pilihan)->arrayHasKey(StatusNotulenResolver::SELESAI_DIUNGGAH);
    }

    public function testKelasBadgeDanLabelAksiKonsisten()
    {
        verify(StatusNotulenResolver::kelasBadge(StatusNotulenResolver::BELUM_DIUNGGAH))->equals('red');
        verify(StatusNotulenResolver::kelasBadge(StatusNotulenResolver::DRAFT))->equals('gray');
        verify(StatusNotulenResolver::kelasBadge(StatusNotulenResolver::EMAIL_TERKIRIM))->equals('blue');
        verify(StatusNotulenResolver::kelasBadge(StatusNotulenResolver::SELESAI_DIUNGGAH))->equals('green');

        verify(StatusNotulenResolver::labelAksi(StatusNotulenResolver::BELUM_DIUNGGAH))
            ->equals('Upload Notulen');
        verify(StatusNotulenResolver::labelAksi(StatusNotulenResolver::DRAFT))
            ->equals('Edit Notulen');
    }
}
