<?php

declare(strict_types=1);

namespace app\tests\Unit\Models;

use app\models\User;

/**
 * Regression test untuk pemisahan izin antara role Administrasi dan Notulen.
 *
 * Bug yang dijaga:
 *   Role 'notulen' dulu diberi izin 'manageAgenda', sehingga notulen bisa
 *   membuat, mengubah, dan menghapus agenda rapat -- padahal tugas notulen
 *   hanya mendokumentasikan dan mendistribusikan hasil rapat. Izin yang
 *   seharusnya dimiliki notulen adalah 'viewAgenda' (melihat) dan
 *   'manageLampiran' (mengelola notulen/dokumentasi).
 */
final class UserPermissionTest extends \Codeception\Test\Unit
{
    public function testNotulenTidakBolehMengelolaAgenda()
    {
        $notulen = User::findByUsername('notulen1');

        verify($notulen)->notEmpty();
        verify($notulen->role)->equals('notulen');

        // Inti perbaikan: notulen TIDAK boleh mengelola agenda.
        verify($notulen->can('manageAgenda'))->false();
    }

    public function testNotulenTetapBolehMelihatAgendaDanMengelolaNotulen()
    {
        $notulen = User::findByUsername('notulen1');

        // Hak yang memang dibutuhkan alur kerja notulen.
        verify($notulen->can('viewAgenda'))->true();
        verify($notulen->can('manageLampiran'))->true();
    }

    public function testNotulenTidakBolehMengelolaModulAdministrasi()
    {
        $notulen = User::findByUsername('notulen1');

        verify($notulen->can('manageUnitLokasi'))->false();
        verify($notulen->can('manageMember'))->false();
        verify($notulen->can('viewLaporan'))->false();
    }

    public function testAdministrasiTetapPunyaIzinPenuh()
    {
        $admin = User::findByUsername('admin');

        verify($admin)->notEmpty();
        verify($admin->role)->equals('administrasi');

        // Perbaikan tidak boleh mengurangi hak role administrasi.
        verify($admin->can('manageAgenda'))->true();
        verify($admin->can('viewAgenda'))->true();
        verify($admin->can('manageLampiran'))->true();
        verify($admin->can('manageUnitLokasi'))->true();
        verify($admin->can('manageMember'))->true();
        verify($admin->can('viewLaporan'))->true();
    }
}
