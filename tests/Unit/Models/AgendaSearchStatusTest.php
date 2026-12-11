<?php

declare(strict_types=1);

namespace app\tests\Unit\Models;

use app\models\Agenda;
use app\models\AgendaSearch;
use app\services\AgendaStatusResolver;
use Yii;

/**
 * Regression test untuk filter AgendaSearch.
 *
 * Dua bug yang dijaga:
 *
 * 1. Sumber waktu berbeda (temuan #5).
 *    AgendaSearch memakai date('Y-m-d H:i:s') mentah, sedangkan status di
 *    halaman detail/dashboard dihitung AgendaStatusResolver yang memakai
 *    zona waktu aplikasi secara eksplisit. Kalau zona waktu PHP berbeda
 *    dengan Yii::$app->timeZone (mis. CLI/cron), filter dan tampilan bisa
 *    memberi hasil berbeda.
 *
 * 2. Logika status berbeda (temuan #6).
 *    Filter status memakai perbandingan SQL sendiri (CONCAT tanggal+waktu),
 *    bukan aturan AgendaStatusResolver. Perbedaan kecil -- format waktu
 *    berdetik, batas tepat mulai/selesai, atau nilai waktu yang tidak valid
 *    -- bisa membuat filter tidak cocok dengan badge status yang tampil.
 */
final class AgendaSearchStatusTest extends \Codeception\Test\Unit
{
    /** @var Agenda[] */
    private array $dibuat = [];

    protected function _after()
    {
        foreach ($this->dibuat as $agenda) {
            $agenda->delete();
        }
        $this->dibuat = [];
    }

    private function buatAgenda(string $judul, string $tanggal, string $mulai, string $selesai): Agenda
    {
        $agenda = new Agenda();
        $agenda->pembahasan = $judul;
        $agenda->nomor_surat = 'UJI/SEARCH/' . uniqid();
        $agenda->tanggal = $tanggal;
        $agenda->waktu_mulai = $mulai;
        $agenda->waktu_selesai = $selesai;
        $agenda->tahun_akademik = '2026/2027';
        $agenda->lokasi_id = 1;
        // Status tersimpan sengaja basi: yang benar adalah hasil hitung jadwal.
        $agenda->status = Agenda::STATUS_TERJADWAL;
        $agenda->save(false);

        $this->dibuat[] = $agenda;

        return $agenda;
    }

    /**
     * @return string[]
     */
    private function cariJudul(array $params, ?\DateTimeImmutable $sekarang = null): array
    {
        $search = new AgendaSearch();
        $provider = $search->search($params, $sekarang);

        $judul = [];
        foreach ($provider->getModels() as $model) {
            $judul[] = $model->pembahasan;
        }

        return $judul;
    }

    /**
     * Filter status harus sejalan dengan AgendaStatusResolver untuk agenda
     * yang sedang berlangsung tepat sekarang.
     */
    public function testFilterBerlangsungCocokDenganResolver()
    {
        $sekarang = AgendaStatusResolver::sekarang();
        $judul = 'Agenda Berlangsung ' . uniqid();

        $agenda = $this->buatAgenda(
            $judul,
            $sekarang->format('Y-m-d'),
            $sekarang->modify('-30 minutes')->format('H:i:s'),
            $sekarang->modify('+30 minutes')->format('H:i:s'),
        );

        // Prasyarat: resolver menyatakan berlangsung.
        verify($agenda->getStatusSaatIni())->equals(Agenda::STATUS_BERLANGSUNG);

        // Filter harus ikut menyertakan agenda ini.
        $this->assertContains($judul, $this->cariJudul(['AgendaSearch' => ['status' => Agenda::STATUS_BERLANGSUNG]]));
    }

    public function testFilterSelesaiCocokDenganResolver()
    {
        $judul = 'Agenda Selesai ' . uniqid();
        $agenda = $this->buatAgenda($judul, '2020-03-10', '09:00:00', '11:00:00');

        verify($agenda->getStatusSaatIni())->equals(Agenda::STATUS_SELESAI);

        $this->assertContains($judul, $this->cariJudul(['AgendaSearch' => ['status' => Agenda::STATUS_SELESAI]]));
        $this->assertNotContains($judul, $this->cariJudul(['AgendaSearch' => ['status' => Agenda::STATUS_TERJADWAL]]));
    }

    public function testFilterTerjadwalCocokDenganResolver()
    {
        $judul = 'Agenda Terjadwal ' . uniqid();
        $agenda = $this->buatAgenda($judul, '2099-03-10', '09:00:00', '11:00:00');

        verify($agenda->getStatusSaatIni())->equals(Agenda::STATUS_TERJADWAL);

        $this->assertContains($judul, $this->cariJudul(['AgendaSearch' => ['status' => Agenda::STATUS_TERJADWAL]]));
    }

    /**
     * Agenda dibatalkan tidak boleh ikut terhitung sebagai status otomatis,
     * walau jadwalnya sudah lewat.
     */
    public function testAgendaDibatalkanTidakIkutFilterOtomatis()
    {
        $judul = 'Agenda Batal ' . uniqid();
        $agenda = $this->buatAgenda($judul, '2020-03-10', '09:00:00', '11:00:00');
        $agenda->status = Agenda::STATUS_DIBATALKAN;
        $agenda->save(false);

        verify($agenda->getStatusSaatIni())->equals(Agenda::STATUS_DIBATALKAN);

        // Tidak boleh muncul sebagai 'selesai' (status manual dihormati).
        $this->assertNotContains($judul, $this->cariJudul(['AgendaSearch' => ['status' => Agenda::STATUS_SELESAI]]));
    }

    /**
     * Filter waktu "Sudah Lewat" dan "Akan Datang" harus memakai patokan
     * waktu yang sama dengan resolver, sehingga hasilnya saling melengkapi.
     */
    public function testFilterWaktuMemakaiSumberWaktuYangSama()
    {
        $judulLewat = 'Agenda Lewat ' . uniqid();
        $judulDepan = 'Agenda Depan ' . uniqid();

        $this->buatAgenda($judulLewat, '2020-03-10', '09:00:00', '11:00:00');
        $this->buatAgenda($judulDepan, '2099-03-10', '09:00:00', '11:00:00');

        $lewat = $this->cariJudul(['AgendaSearch' => ['waktuFilter' => 'selesai']]);
        $depan = $this->cariJudul(['AgendaSearch' => ['waktuFilter' => 'akan_datang']]);

        $this->assertContains($judulLewat, $lewat);
        $this->assertNotContains($judulDepan, $lewat);
        $this->assertContains($judulDepan, $depan);
        $this->assertNotContains($judulLewat, $depan);
    }

    /**
     * Nilai waktu yang tidak valid tidak boleh membuat query error, dan
     * resolver mempertahankan status tersimpan untuk data rusak.
     */
    public function testDataJadwalRusakTidakMembuatError()
    {
        $judul = 'Agenda Rusak ' . uniqid();
        $agenda = $this->buatAgenda($judul, '2026-03-10', '09:00:00', '11:00:00');

        // Simulasikan data kotor langsung di atribut (tanpa menyentuh DB).
        $agenda->setAttributes(['tanggal' => 'bukan-tanggal']);
        verify($agenda->getStatusSaatIni())->equals(Agenda::STATUS_TERJADWAL);

        // Filter tetap berjalan tanpa exception.
        $hasil = $this->cariJudul(['AgendaSearch' => ['status' => Agenda::STATUS_SELESAI]]);
        verify(is_array($hasil))->true();
    }

    /**
     * Zona waktu yang dipakai filter harus sama dengan zona waktu aplikasi.
     */
    public function testZonaWaktuFilterSamaDenganAplikasi()
    {
        verify(AgendaStatusResolver::zonaWaktu()->getName())->equals(Yii::$app->timeZone);
    }

    /**
     * BUKTI BUG temuan #5: filter harus memakai zona waktu APLIKASI, bukan
     * zona waktu PHP mentah. Kalau proses berjalan dengan zona waktu PHP
     * berbeda (mis. CLI/cron yang default-nya UTC), filter tidak boleh ikut
     * bergeser sehingga hasilnya meleset dari status yang ditampilkan.
     */
    public function testFilterTetapBenarWalauZonaWaktuPhpBerbeda()
    {
        $zonaAsli = date_default_timezone_get();

        try {
            // Tirukan proses non-web: PHP memakai UTC, aplikasi Asia/Jakarta.
            date_default_timezone_set('UTC');

            // Titik acuan tetap zona waktu aplikasi.
            $acuan = AgendaStatusResolver::sekarang();
            $tanggal = $acuan->format('Y-m-d');

            // Agenda 09:00-11:00 pada tanggal tersebut.
            $judul = 'Agenda Beda Zona ' . uniqid();
            $this->buatAgenda($judul, $tanggal, '09:00:00', '11:00:00');

            // Uji pada 12:00 WIB: jadwal sudah lewat.
            $setelah = AgendaStatusResolver::gabungkan($tanggal, '12:00:00');
            verify($setelah)->notNull();

            $this->assertContains(
                $judul,
                $this->cariJudul(
                    ['AgendaSearch' => ['status' => Agenda::STATUS_SELESAI]],
                    $setelah,
                ),
                'Filter status harus memakai zona waktu aplikasi (Asia/Jakarta).'
            );

            // Dan pada 08:00 WIB jadwal belum mulai.
            $sebelum = AgendaStatusResolver::gabungkan($tanggal, '08:00:00');
            verify($sebelum)->notNull();

            $this->assertContains(
                $judul,
                $this->cariJudul(
                    ['AgendaSearch' => ['status' => Agenda::STATUS_TERJADWAL]],
                    $sebelum,
                ),
                'Filter status harus memakai zona waktu aplikasi (Asia/Jakarta).'
            );
        } finally {
            date_default_timezone_set($zonaAsli);
        }
    }

    /**
     * BUKTI BUG temuan #6: resolver memotong detik (09:00:59 -> 09:00),
     * sedangkan perbandingan SQL memakai nilai apa adanya. Pada rentang
     * detik tersebut keduanya memberi status berbeda.
     */
    public function testFilterCocokDenganResolverSaatWaktuBerjalanBerbedaDetik()
    {
        $sekarang = AgendaStatusResolver::sekarang();

        // waktu_mulai 09:00:59 -> resolver menganggap mulai 09:00:00.
        // Buat "sekarang" jatuh di antara 09:00:00 dan 09:00:59.
        $tanggal = $sekarang->format('Y-m-d');
        $mulai = '09:00:59';
        $selesai = '23:59:59';

        $judul = 'Agenda Detik ' . uniqid();
        $agenda = $this->buatAgenda($judul, $tanggal, $mulai, $selesai);

        // Simulasikan resolver pada 09:00:30 (setelah 09:00:00, sebelum 09:00:59).
        $titikUji = AgendaStatusResolver::gabungkan($tanggal, '09:00:30');
        verify($titikUji)->notNull();

        verify($agenda->getStatusSaatIni($titikUji))->equals(Agenda::STATUS_BERLANGSUNG);

        // Filter SQL pada titik waktu yang sama harus memberi jawaban sama.
        // Bandingkan pada titik waktu yang SAMA dengan yang dipakai resolver.
        $search = new AgendaSearch();
        $provider = $search->search(
            ['AgendaSearch' => ['status' => Agenda::STATUS_BERLANGSUNG]],
            $titikUji,
        );

        $judulBerlangsung = [];
        foreach ($provider->getModels() as $model) {
            $judulBerlangsung[] = $model->pembahasan;
        }

        // Agenda ini sedang berlangsung menurut resolver, jadi harus muncul.
        $this->assertContains(
            $judul,
            $judulBerlangsung,
            'Filter status harus memakai aturan resolver, termasuk pemotongan detik.'
        );
    }
}
