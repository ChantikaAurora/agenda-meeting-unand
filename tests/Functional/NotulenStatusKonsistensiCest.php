<?php

declare(strict_types=1);

namespace app\tests\Functional;

use app\models\Agenda;
use app\models\Lampiran;
use app\models\User;
use app\services\FileStorage;
use app\services\StatusNotulenResolver;
use app\tests\Support\FunctionalTester;

/**
 * Regression test untuk konsistensi status notulen antara Dashboard Notulen
 * dan Daftar Agenda Notulen.
 *
 * Bug yang dijaga:
 *   Untuk agenda yang record lampirannya ada tetapi file fisiknya hilang,
 *   Dashboard menampilkan "Selesai Diunggah" sementara Daftar Agenda
 *   menampilkan "Belum Diunggah". Kedua halaman sekarang memakai
 *   StatusNotulenResolver sebagai sumber tunggal.
 */
final class NotulenStatusKonsistensiCest
{
    /** @var Agenda[] */
    private array $agendaDibuat = [];

    /** @var string[] */
    private array $fileDibuat = [];

    public function _after(FunctionalTester $I)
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

    private function buatAgenda(string $judul): Agenda
    {
        $agenda = new Agenda();
        $agenda->pembahasan = $judul;
        $agenda->nomor_surat = 'UJI/KONSISTENSI/2026';
        $agenda->tanggal = '2026-02-10';
        $agenda->waktu_mulai = '09:00:00';
        $agenda->waktu_selesai = '11:00:00';
        $agenda->tahun_akademik = '2025/2026';
        $agenda->lokasi_id = 1;
        $agenda->status = Agenda::STATUS_SELESAI;
        $agenda->save(false);

        $this->agendaDibuat[] = $agenda;

        return $agenda;
    }

    private function tambahLampiran(Agenda $agenda, string $status, bool $fileAda): Lampiran
    {
        if ($fileAda) {
            $dir = FileStorage::dir(FileStorage::CAT_NOTULEN);
            $nama = 'uji-konsisten-' . uniqid() . '.pdf';
            $path = $dir . DIRECTORY_SEPARATOR . $nama;
            file_put_contents($path, '%PDF-1.4 dummy');
            $this->fileDibuat[] = $path;
            $filePath = FileStorage::dbPath(FileStorage::CAT_NOTULEN, $nama);
        } else {
            // Record ada, file fisik tidak ada (kasus data seed / file hilang).
            $filePath = 'uploads/notulen/hilang-' . uniqid() . '.pdf';
        }

        $lampiran = new Lampiran();
        $lampiran->agenda_id = $agenda->agenda_id;
        $lampiran->jenis_lampiran = 'notulen';
        $lampiran->file_path = $filePath;
        $lampiran->original_name = basename($filePath);
        $lampiran->uploaded_by = 1;
        $lampiran->status = $status;
        $lampiran->save(false);

        unset($agenda->lampirans);

        return $lampiran;
    }

    private function loginNotulen(FunctionalTester $I): void
    {
        $notulen = User::findByUsername('notulen1');
        verify($notulen)->notEmpty();
        $I->amLoggedInAs($notulen);
    }

    /**
     * Kasus inti: record yatim harus menghasilkan status yang SAMA di kedua
     * halaman, yaitu "Belum Diunggah".
     */
    public function recordYatimMemberiStatusSamaDiKeduaHalaman(FunctionalTester $I)
    {
        $this->loginNotulen($I);

        $judul = 'Agenda Yatim ' . uniqid();
        $agenda = $this->buatAgenda($judul);
        $this->tambahLampiran($agenda, Lampiran::STATUS_FINAL, false);

        // Prasyarat: resolver memang menyatakan belum diunggah.
        verify(StatusNotulenResolver::resolve($agenda))
            ->equals(StatusNotulenResolver::BELUM_DIUNGGAH);

        // Dashboard
        $I->amOnRoute('notulis/dashboard');
        $I->seeResponseCodeIs(200);
        $barisDashboard = "//tr[contains(., '" . $judul . "')]";
        $I->see($judul, $barisDashboard);
        $I->see('Belum Diunggah', $barisDashboard);
        $I->dontSee('Selesai Diunggah', $barisDashboard);

        // Daftar Agenda
        $I->amOnRoute('notulis/index');
        $I->seeResponseCodeIs(200);
        $barisIndex = "//tr[contains(., '" . $judul . "')]";
        $I->see($judul, $barisIndex);
        $I->see('Belum Diunggah', $barisIndex);
        $I->dontSee('Selesai Diunggah', $barisIndex);
    }

    public function lampiranBerfileMemberiStatusSelesaiDiunggah(FunctionalTester $I)
    {
        $this->loginNotulen($I);

        $judul = 'Agenda Berfile ' . uniqid();
        $agenda = $this->buatAgenda($judul);
        $this->tambahLampiran($agenda, Lampiran::STATUS_FINAL, true);

        verify(StatusNotulenResolver::resolve($agenda))
            ->equals(StatusNotulenResolver::SELESAI_DIUNGGAH);

        $I->amOnRoute('notulis/dashboard');
        $I->seeResponseCodeIs(200);
        $I->see('Selesai Diunggah');

        $I->amOnRoute('notulis/index');
        $I->seeResponseCodeIs(200);
        $I->see('Selesai Diunggah');
    }

    public function draftTampilSebagaiDraftDiKeduaHalaman(FunctionalTester $I)
    {
        $this->loginNotulen($I);

        $judul = 'Agenda Draft ' . uniqid();
        $agenda = $this->buatAgenda($judul);
        $this->tambahLampiran($agenda, Lampiran::STATUS_DRAFT, true);

        verify(StatusNotulenResolver::resolve($agenda))
            ->equals(StatusNotulenResolver::DRAFT);

        $I->amOnRoute('notulis/dashboard');
        $I->seeResponseCodeIs(200);
        $I->see('Draft');

        $I->amOnRoute('notulis/index');
        $I->seeResponseCodeIs(200);
        $I->see('Draft');
    }

    public function filterEmailTerkirimTersediaDiUi(FunctionalTester $I)
    {
        $this->loginNotulen($I);

        $I->amOnRoute('notulis/index');
        $I->seeResponseCodeIs(200);

        // Dulu filter tidak menyediakan opsi "Email Terkirim" padahal status
        // itu bisa muncul di tabel.
        $I->see('Email Terkirim', 'option');
    }

    public function filterStatusMemakaiAturanYangSama(FunctionalTester $I)
    {
        $this->loginNotulen($I);

        $judul = 'Agenda Filter Yatim ' . uniqid();
        $agenda = $this->buatAgenda($judul);
        $this->tambahLampiran($agenda, Lampiran::STATUS_FINAL, false);

        // Filter "Belum Diunggah" harus memuat agenda dengan record yatim.
        $I->amOnRoute('notulis/index', ['status_notulen' => StatusNotulenResolver::BELUM_DIUNGGAH]);
        $I->seeResponseCodeIs(200);
        $I->see($judul);

        // Sebaliknya, filter "Selesai Diunggah" tidak boleh memuatnya.
        $I->amOnRoute('notulis/index', ['status_notulen' => StatusNotulenResolver::SELESAI_DIUNGGAH]);
        $I->seeResponseCodeIs(200);
        $I->dontSee($judul);
    }
}
