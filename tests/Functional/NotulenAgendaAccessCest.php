<?php

declare(strict_types=1);

namespace app\tests\Functional;

use app\models\Agenda;
use app\models\User;
use app\tests\Support\FunctionalTester;

/**
 * Regression test untuk pembatasan akses role Notulen pada modul Agenda.
 *
 * Bug yang dijaga:
 *   Role 'notulen' dulu memiliki izin 'manageAgenda', sehingga bisa membuka
 *   form pembuatan agenda dan (berdasarkan konfigurasi AccessControl) juga
 *   berpotensi memanggil update/delete/generate-qr/send-invitations.
 *
 * Notulen tetap boleh MELIHAT agenda (index/view) dan mengelola notulen
 * lewat modul Lampiran serta halaman /notulis.
 */
final class NotulenAgendaAccessCest
{
    private function loginNotulen(FunctionalTester $I): void
    {
        $notulen = User::findByUsername('notulen1');
        verify($notulen)->notEmpty();
        $I->amLoggedInAs($notulen);
    }

    public function notulenDitolakSaatMembuatAgenda(FunctionalTester $I)
    {
        $this->loginNotulen($I);

        $I->amOnRoute('agenda/create');
        $I->seeResponseCodeIs(403);
    }

    public function notulenDitolakSaatMengubahAgenda(FunctionalTester $I)
    {
        $this->loginNotulen($I);

        $agenda = Agenda::find()->andWhere(['deleted_at' => null])->one();
        verify($agenda)->notEmpty();

        $I->amOnRoute('agenda/update', ['id' => $agenda->agenda_id]);
        $I->seeResponseCodeIs(403);
    }

    public function notulenDitolakSaatMenghapusAgenda(FunctionalTester $I)
    {
        $this->loginNotulen($I);

        $agenda = Agenda::find()->andWhere(['deleted_at' => null])->one();
        verify($agenda)->notEmpty();

        // delete hanya menerima POST; kalau GET ditolak lebih dulu oleh
        // AccessControl (403), berarti izinnya memang sudah dicabut.
        $I->amOnRoute('agenda/delete', ['id' => $agenda->agenda_id]);
        $I->seeResponseCodeIs(403);
    }

    public function notulenDitolakSaatMengirimUndangan(FunctionalTester $I)
    {
        $this->loginNotulen($I);

        $agenda = Agenda::find()->andWhere(['deleted_at' => null])->one();
        verify($agenda)->notEmpty();

        $I->amOnRoute('agenda-member/compose', ['agenda_id' => $agenda->agenda_id]);
        $I->seeResponseCodeIs(403);
    }

    public function notulenTetapBolehMelihatDaftarDanDetailAgenda(FunctionalTester $I)
    {
        $this->loginNotulen($I);

        $agenda = Agenda::find()->andWhere(['deleted_at' => null])->one();
        verify($agenda)->notEmpty();

        // Hak lihat tidak boleh ikut hilang.
        $I->amOnRoute('agenda/index');
        $I->seeResponseCodeIs(200);

        $I->amOnRoute('agenda/view', ['id' => $agenda->agenda_id]);
        $I->seeResponseCodeIs(200);
    }

    public function notulenTetapBolehMembukaHalamanNotulis(FunctionalTester $I)
    {
        $this->loginNotulen($I);

        $I->amOnRoute('notulis/dashboard');
        $I->seeResponseCodeIs(200);

        $I->amOnRoute('notulis/index');
        $I->seeResponseCodeIs(200);
    }

    public function administrasiTetapBolehMembuatAgenda(FunctionalTester $I)
    {
        $admin = User::findByUsername('admin');
        $I->amLoggedInAs($admin);

        // Perbaikan tidak boleh memblokir admin.
        $I->amOnRoute('agenda/create');
        $I->seeResponseCodeIs(200);
    }
}
