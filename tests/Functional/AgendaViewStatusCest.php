<?php

declare(strict_types=1);

namespace app\tests\Functional;

use app\models\Agenda;
use app\models\User;
use app\services\AgendaStatusResolver;
use app\tests\Support\FunctionalTester;

/**
 * Regression test untuk konsistensi status pada halaman detail agenda.
 *
 * Bug yang dijaga:
 *   views/agenda/view.php dulu mengambil badge header dari `$model->status`
 *   (nilai kolom database yang bisa basi), sementara bagian QR Code memakai
 *   `$model->getStatusSaatIni()` (dihitung dari jadwal). Akibatnya satu
 *   halaman bisa menampilkan dua status berbeda sekaligus, misalnya badge
 *   "Akan Datang" padahal QR Code menyatakan "Rapat sudah selesai".
 *
 * Semua test di sini memakai agenda yang tanggalnya sudah lampau sehingga
 * status tersimpan ('terjadwal') sengaja dibuat basi.
 */
final class AgendaViewStatusCest
{
    /**
     * Siapkan satu agenda lampau dengan status tersimpan yang sudah basi,
     * lalu kembalikan modelnya. Data dipulihkan pada _after.
     */
    private function buatAgendaLampau(): Agenda
    {
        $agenda = new Agenda();
        $agenda->pembahasan = 'Agenda uji regresi status';
        $agenda->nomor_surat = 'UJI/STATUS/2026';
        $agenda->tanggal = '2020-01-15';
        $agenda->waktu_mulai = '09:00:00';
        $agenda->waktu_selesai = '11:00:00';
        $agenda->tahun_akademik = '2019/2020';
        $agenda->lokasi_id = 1;
        $agenda->status = Agenda::STATUS_TERJADWAL; // sengaja basi
        $agenda->save(false);

        return $agenda;
    }

    public function statusHeaderSamaDenganStatusHitung(FunctionalTester $I)
    {
        $admin = User::findByUsername('admin');
        $I->amLoggedInAs($admin);

        $agenda = $this->buatAgendaLampau();

        try {
            // Prasyarat: status tersimpan memang basi, dan resolver bilang selesai.
            verify($agenda->status)->equals(Agenda::STATUS_TERJADWAL);
            verify($agenda->getStatusSaatIni())->equals(Agenda::STATUS_SELESAI);

            $I->amOnRoute('agenda/view', ['id' => $agenda->agenda_id]);

            // Badge header harus memakai status hasil hitung, bukan kolom DB.
            $I->see('Selesai', '.badge-status');
            $I->dontSee('Akan Datang', '.badge-status');

            // Status pada bagian QR juga harus sama (sumber yang sama).
            $I->see('Rapat sudah selesai, absensi ditutup');
        } finally {
            $agenda->delete();
        }
    }

    public function statusDibatalkanTetapDihormati(FunctionalTester $I)
    {
        $admin = User::findByUsername('admin');
        $I->amLoggedInAs($admin);

        $agenda = $this->buatAgendaLampau();
        $agenda->status = Agenda::STATUS_DIBATALKAN;
        $agenda->save(false);

        try {
            // Agenda batal tidak boleh "dihidupkan" lagi oleh perhitungan waktu.
            verify(AgendaStatusResolver::dikelolaOtomatis($agenda->status))->false();

            $I->amOnRoute('agenda/view', ['id' => $agenda->agenda_id]);
            $I->see('Dibatalkan', '.badge-status');
        } finally {
            $agenda->delete();
        }
    }

    public function statusBerlangsungSaatRapatSedangJalan(FunctionalTester $I)
    {
        $admin = User::findByUsername('admin');
        $I->amLoggedInAs($admin);

        // Agenda yang sedang berlangsung tepat sekarang.
        $sekarang = AgendaStatusResolver::sekarang();
        $agenda = new Agenda();
        $agenda->pembahasan = 'Agenda uji berlangsung';
        $agenda->nomor_surat = 'UJI/BERLANGSUNG/2026';
        $agenda->tanggal = $sekarang->format('Y-m-d');
        $agenda->waktu_mulai = $sekarang->modify('-30 minutes')->format('H:i:s');
        $agenda->waktu_selesai = $sekarang->modify('+30 minutes')->format('H:i:s');
        $agenda->tahun_akademik = '2026/2027';
        $agenda->lokasi_id = 1;
        $agenda->status = Agenda::STATUS_TERJADWAL; // sengaja basi
        $agenda->save(false);

        try {
            verify($agenda->getStatusSaatIni())->equals(Agenda::STATUS_BERLANGSUNG);

            $I->amOnRoute('agenda/view', ['id' => $agenda->agenda_id]);
            $I->see('Sedang Berlangsung', '.badge-status');
            $I->dontSee('Akan Datang', '.badge-status');
        } finally {
            $agenda->delete();
        }
    }
}
