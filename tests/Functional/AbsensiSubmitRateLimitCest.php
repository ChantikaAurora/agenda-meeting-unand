<?php

declare(strict_types=1);

namespace app\tests\Functional;

use app\tests\Support\FunctionalTester;
use Yii;

/**
 * Regression test untuk endpoint submit absensi.
 *
 * Sebelumnya POST /absensi/submit TIDAK punya pembatasan laju, sehingga
 * penyerang bisa mengirim absensi palsu berkali-kali (membanjiri daftar
 * hadir dan memenuhi penyimpanan dengan berkas tanda tangan). Test ini
 * memastikan pembatasan per IP kembali terpasang.
 */
final class AbsensiSubmitRateLimitCest
{
    public function _before(FunctionalTester $I)
    {
        // Cache dipakai RateLimiter; bersihkan agar hitungan tidak bocor
        // dari test lain.
        Yii::$app->cache->flush();
    }

    /**
     * Setelah melewati ambang batas (30 percobaan/menit), permintaan
     * berikutnya harus ditolak dengan status 429.
     */
    public function submitIsRateLimited(FunctionalTester $I)
    {
        // Token boleh tidak valid: rate limit dicek SEBELUM token diproses,
        // jadi percobaan tetap dihitung dan dibatasi.
        for ($i = 0; $i < 31; $i++) {
            $I->sendAjaxPostRequest('/index.php?r=absensi/submit', [
                'token' => 'token-ngawur',
                'Absensi[nama]' => 'Spam ' . $i,
                'Absensi[identitas_number]' => 'SPAM' . $i,
            ]);
        }

        $I->seeResponseCodeIs(429);
    }

    /**
     * Permintaan di bawah ambang batas tetap dilayani (tidak 429), supaya
     * peserta asli tidak ikut terblokir.
     */
    public function submitAllowedBelowThreshold(FunctionalTester $I)
    {
        $I->sendAjaxPostRequest('/index.php?r=absensi/submit', [
            'token' => 'token-ngawur',
        ]);

        // Token tidak valid -> halaman "tidak dapat diproses" (200),
        // bukan 429.
        $I->seeResponseCodeIs(200);
    }
}
