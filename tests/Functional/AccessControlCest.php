<?php

declare(strict_types=1);

namespace app\tests\Functional;

use app\tests\Support\FunctionalTester;

/**
 * Regression test untuk kontrol akses (AccessControl) pada controller
 * yang sebelumnya bisa diakses tamu tanpa login.
 */
final class AccessControlCest
{
    public function notulisIndexRequiresLogin(FunctionalTester $I)
    {
        $I->amOnRoute('notulis/index');
        // Tamu diarahkan ke halaman login, bukan melihat daftar agenda.
        $I->seeCurrentUrlMatches('~site(%2F|/)login~');
    }

    public function notulisDashboardRequiresLogin(FunctionalTester $I)
    {
        $I->amOnRoute('notulis/dashboard');
        $I->seeCurrentUrlMatches('~site(%2F|/)login~');
    }

    public function cetakDokumenRequiresLogin(FunctionalTester $I)
    {
        $I->amOnRoute('cetak/dokumen', ['agenda_id' => 1]);
        $I->seeCurrentUrlMatches('~site(%2F|/)login~');
    }

    public function fileQrcodeRequiresLogin(FunctionalTester $I)
    {
        $I->amOnRoute('file/qrcode', ['id' => 1]);
        $I->seeCurrentUrlMatches('~site(%2F|/)login~');
    }

    public function fileSignatureRequiresLogin(FunctionalTester $I)
    {
        $I->amOnRoute('file/signature', ['id' => 1]);
        $I->seeCurrentUrlMatches('~site(%2F|/)login~');
    }

    public function fileLampiranRequiresLogin(FunctionalTester $I)
    {
        $I->amOnRoute('file/lampiran', ['id' => 1]);
        $I->seeCurrentUrlMatches('~site(%2F|/)login~');
    }

    public function dashboardRequiresLogin(FunctionalTester $I)
    {
        $I->amOnRoute('dashboard/index');
        $I->seeCurrentUrlMatches('~site(%2F|/)login~');
    }

    public function publicAbsensiScanIsAccessible(FunctionalTester $I)
    {
        // Halaman scan absensi memang publik (tanpa login); token salah
        // harus menampilkan pesan error, bukan redirect login.
        $I->amOnRoute('absensi/scan', ['token' => 'token-tidak-valid']);
        $I->seeResponseCodeIs(200);
    }
}
