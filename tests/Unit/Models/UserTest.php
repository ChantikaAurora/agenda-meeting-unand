<?php

declare(strict_types=1);

namespace app\tests\Unit\Models;

use app\models\User;

final class UserTest extends \Codeception\Test\Unit
{
    public function testFindUserById()
    {
        /** @var User $user */
        $user = User::findByUsername('admin');

        verify($user)->notEmpty();

        $byId = User::findIdentity($user->user_id);

        verify($byId)->notEmpty();
        verify($byId->username)->equals('admin');
        verify(User::findIdentity(999999))->empty();
    }

    public function testFindUserByAccessToken()
    {
        // Aplikasi ini sengaja tidak mendukung login lewat access token.
        // Pastikan kontraknya tetap terjaga (NotSupportedException).
        $this->expectException(\yii\base\NotSupportedException::class);

        User::findIdentityByAccessToken('100-token');
    }

    public function testFindUserByUsername()
    {
        /** @var User $user */
        $user = User::findByUsername('admin');

        verify($user)->notEmpty();
        verify(User::findByUsername('not-admin'))->empty();
    }

    /**
     * @depends testFindUserByUsername
     */
    public function testValidateUser()
    {
        /** @var User $user */
        $user = User::findByUsername('admin');

        verify($user->validateAuthKey($user->auth_key))->true();
        verify($user->validateAuthKey('salah-sekali'))->false();
    }

    public function testNotulenCannotManageAgenda()
    {
        /** @var User $user */
        $user = User::findByUsername('notulen1');

        verify($user)->notEmpty();
        // Notulen hanya mendokumentasikan hasil rapat, jadi tidak boleh
        // membuat/mengubah/menghapus agenda. Ia tetap boleh melihatnya.
        verify($user->can('manageAgenda'))->false();
        verify($user->can('viewAgenda'))->true();
        verify($user->can('manageLampiran'))->true();
        // Notulen bukan administrator, jadi tidak boleh mengelola unit/lokasi.
        verify($user->can('manageUnitLokasi'))->false();
    }

    public function testAdministrasiHasFullPermissions()
    {
        /** @var User $user */
        $user = User::findByUsername('admin');

        verify($user)->notEmpty();
        verify($user->can('manageAgenda'))->true();
        verify($user->can('manageUnitLokasi'))->true();
        verify($user->can('manageMember'))->true();
        verify($user->can('manageLampiran'))->true();
        verify($user->can('viewLaporan'))->true();
        verify($user->can('viewAgenda'))->true();
    }
}
