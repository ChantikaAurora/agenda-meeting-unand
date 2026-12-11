<?php

declare(strict_types=1);

namespace app\tests\Unit\Services;

use app\models\Agenda;
use app\services\AgendaStatusResolver;
use Yii;

/**
 * Regression test untuk sumber waktu tunggal (temuan #5).
 *
 * Bug yang dijaga:
 *   - Beberapa model memakai `new Expression('NOW()')` untuk created_at /
 *     updated_at. NOW() dievaluasi oleh MySQL, yang berjalan di zona waktu
 *     server (UTC), sedangkan aplikasi memakai Asia/Jakarta. Akibatnya
 *     timestamp tersimpan 7 jam lebih awal daripada waktu sebenarnya.
 *   - Controller dan model memakai date() mentah, yang bergantung pada zona
 *     waktu PHP dan bisa berbeda antara proses web dan CLI/cron.
 *
 * Semua waktu sekarang diambil dari AgendaStatusResolver yang memakai zona
 * waktu aplikasi secara eksplisit.
 */
final class WaktuAplikasiTest extends \Codeception\Test\Unit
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

    public function testZonaWaktuAplikasiAdalahAsiaJakarta()
    {
        verify(AgendaStatusResolver::zonaWaktu()->getName())->equals('Asia/Jakarta');
        verify(Yii::$app->timeZone)->equals('Asia/Jakarta');
    }

    public function testSekarangDbMemakaiZonaWaktuAplikasi()
    {
        $dariResolver = AgendaStatusResolver::sekarangDb();

        // Format harus siap dipakai kolom DATETIME MySQL.
        $this->assertMatchesRegularExpression('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/', $dariResolver);

        // Harus sama dengan waktu WIB, bukan UTC.
        $wib = new \DateTimeImmutable('now', new \DateTimeZone('Asia/Jakarta'));
        $selisih = abs(strtotime($dariResolver) - $wib->getTimestamp());

        verify($selisih)->lessThan(5);
    }

    public function testSekarangDbTetapBenarWalauZonaPhpBerbeda()
    {
        $zonaAsli = date_default_timezone_get();

        try {
            date_default_timezone_set('UTC');

            $wib = new \DateTimeImmutable('now', new \DateTimeZone('Asia/Jakarta'));
            $selisih = abs(strtotime(AgendaStatusResolver::sekarangDb()) - $wib->getTimestamp());

            // Tetap mengikuti WIB walau PHP disetel UTC.
            verify($selisih)->lessThan(5);
        } finally {
            date_default_timezone_set($zonaAsli);
        }
    }

    public function testTanggalHariIniMemakaiZonaWaktuAplikasi()
    {
        $wib = new \DateTimeImmutable('now', new \DateTimeZone('Asia/Jakarta'));

        verify(AgendaStatusResolver::tanggalHariIni())->equals($wib->format('Y-m-d'));
    }

    /**
     * Inti perbaikan: created_at yang ditulis model harus memakai WIB,
     * bukan NOW() milik MySQL (UTC).
     */
    public function testCreatedAtModelMemakaiWib()
    {
        $agenda = new Agenda();
        $agenda->pembahasan = 'Agenda uji waktu ' . uniqid();
        $agenda->nomor_surat = 'UJI/WAKTU/2026';
        $agenda->tanggal = '2026-05-10';
        $agenda->waktu_mulai = '09:00:00';
        $agenda->waktu_selesai = '11:00:00';
        $agenda->tahun_akademik = '2025/2026';
        $agenda->lokasi_id = 1;
        $agenda->status = Agenda::STATUS_TERJADWAL;
        $agenda->save(false);

        $this->dibuat[] = $agenda;
        $agenda->refresh();

        $wib = new \DateTimeImmutable('now', new \DateTimeZone('Asia/Jakarta'));
        $selisih = abs(strtotime($agenda->created_at) - $wib->getTimestamp());

        // Toleransi longgar (60 detik) untuk waktu eksekusi test, tetapi
        // cukup ketat untuk menangkap selisih 7 jam (UTC vs WIB).
        verify($selisih)->lessThan(60);
    }

    /**
     * Kolom yang diisi DEFAULT CURRENT_TIMESTAMP dievaluasi oleh MySQL.
     * Sesi DB harus memakai zona waktu aplikasi, kalau tidak nilai default
     * tersimpan 7 jam lebih awal.
     */
    public function testSesiDatabaseMemakaiZonaWaktuAplikasi()
    {
        $sesi = Yii::$app->db
            ->createCommand('SELECT @@session.time_zone AS tz, NOW() AS sekarang')
            ->queryOne();

        $wib = new \DateTimeImmutable('now', new \DateTimeZone('Asia/Jakarta'));

        // Format offset numerik yang diharapkan, mis. '+07:00'.
        verify($sesi['tz'])->equals($wib->format('P'));

        // NOW() milik MySQL harus sama dengan waktu WIB, bukan UTC.
        $selisih = abs(strtotime($sesi['sekarang']) - $wib->getTimestamp());
        verify($selisih)->lessThan(5);
    }

    /**
     * Bukti nyata: kolom dengan DEFAULT CURRENT_TIMESTAMP (email_log.sent_at)
     * harus terisi WIB saat baris disisipkan tanpa menyebut kolom itu.
     */
    public function testKolomDefaultCurrentTimestampTerisiWib()
    {
        $lampiran = \app\models\Lampiran::find()->one();

        if ($lampiran === null) {
            $this->markTestSkipped('Butuh minimal satu baris lampiran sebagai referensi.');
        }

        $pengirim = (int) \app\models\User::find()->select('user_id')->scalar();
        if ($pengirim === 0) {
            $this->markTestSkipped('Butuh minimal satu baris user sebagai pengirim.');
        }

        Yii::$app->db->createCommand()->insert('{{%email_log}}', [
            'lampiran_id' => $lampiran->lampiran_id,
            'member_id' => null,
            'nama' => 'Uji Waktu',
            'email' => 'uji-waktu@example.test',
            'status' => 'gagal',
            'sent_by' => $pengirim,
        ])->execute();

        $id = (int) Yii::$app->db->getLastInsertID();

        try {
            $sentAt = Yii::$app->db->createCommand(
                'SELECT sent_at FROM {{%email_log}} WHERE id = :id',
                [':id' => $id]
            )->queryScalar();

            $wib = new \DateTimeImmutable('now', new \DateTimeZone('Asia/Jakarta'));
            $selisih = abs(strtotime((string) $sentAt) - $wib->getTimestamp());

            verify($selisih)->lessThan(60);
        } finally {
            Yii::$app->db->createCommand(
                'DELETE FROM {{%email_log}} WHERE id = :id',
                [':id' => $id]
            )->execute();
        }
    }
}
