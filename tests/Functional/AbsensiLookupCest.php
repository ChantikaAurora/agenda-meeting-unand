<?php

declare(strict_types=1);

namespace app\tests\Functional;

use app\models\Agenda;
use app\tests\Support\FunctionalTester;
use Yii;

/**
 * Regression test untuk endpoint lookup absensi (sebelumnya bisa dipakai
 * memanen data pribadi lintas agenda).
 */
final class AbsensiLookupCest
{
    public function _before(FunctionalTester $I)
    {
        Yii::$app->cache->flush();
    }

    public function lookupRequiresValidToken(FunctionalTester $I)
    {
        $I->amOnRoute('absensi/lookup', ['token' => 'token-ngawur', 'q' => 'budi']);
        $I->seeResponseCodeIs(200);
        $I->seeInSource('"items":[]');
    }

    public function lookupRejectsShortKeyword(FunctionalTester $I)
    {
        $agenda = Agenda::find()->andWhere(['deleted_at' => null])->one();
        if ($agenda === null) {
            return; // tidak ada data seed, lewati
        }

        $I->amOnRoute('absensi/lookup', ['token' => $agenda->qr_code_value, 'q' => 'ab']);
        $I->seeResponseCodeIs(200);
        $I->seeInSource('"items":[]');
    }

    public function lookupIsRateLimited(FunctionalTester $I)
    {
        $agenda = Agenda::find()->andWhere(['deleted_at' => null])->one();
        if ($agenda === null) {
            return;
        }

        // Lewati ambang batas (30 permintaan/menit). Permintaan ke-31 harus 429.
        for ($i = 0; $i < 31; $i++) {
            $I->amOnRoute('absensi/lookup', ['token' => $agenda->qr_code_value, 'q' => 'budi']);
        }

        $I->seeResponseCodeIs(429);
    }
}
