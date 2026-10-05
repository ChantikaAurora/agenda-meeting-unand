<?php

declare(strict_types=1);

namespace app\tests\Unit\Models;

use app\models\LoginForm;
use app\models\User;
use Yii;
use yii\base\Security;

final class LoginFormTest extends \Codeception\Test\Unit
{
    private $_model;

    protected function _before()
    {
        // RateLimiter memakai cache; bersihkan supaya hitungan tidak bocor
        // antar-test (semua test berjalan di proses yang sama).
        Yii::$app->cache->flush();
    }

    protected function _after()
    {
        Yii::$app->user->logout();
    }

    public function testLoginNoUser()
    {
        $this->_model = new LoginForm(
            new Security(),
            [
                'username' => 'not_existing_username',
                'password' => 'not_existing_password',
            ],
        );

        verify($this->_model->login())->false();
        verify(Yii::$app->user->isGuest)->true();
    }

    public function testLoginWrongPassword()
    {
        $this->_model = new LoginForm(
            new Security(),
            [
                'username' => 'admin',
                'password' => 'wrong_password',
            ],
        );

        verify($this->_model->login())->false();
        verify(Yii::$app->user->isGuest)->true();
        verify($this->_model->errors)->arrayHasKey('password');
    }

    public function testLoginCorrect()
    {
        $this->_model = new LoginForm(
            new Security(),
            [
                'username' => 'admin',
                'password' => 'admin123',
            ],
        );

        verify($this->_model->login())->true();
        verify(Yii::$app->user->isGuest)->false();
        verify($this->_model->errors)->arrayHasNotKey('password');
    }

    public function testCaptchaNotRequiredBeforeThreshold()
    {
        $model = new LoginForm(new Security(), [
            'username' => 'admin',
            'password' => 'wrong',
        ]);

        verify($model->captchaRequired())->false();
    }

    public function testCaptchaRequiredAfterRepeatedFailures()
    {
        // 3 kegagalan pertama belum memicu captcha, kegagalan ke-3 memicunya.
        for ($i = 0; $i < 3; $i++) {
            $model = new LoginForm(new Security(), [
                'username' => 'admin',
                'password' => 'salah-' . $i,
            ]);
            $model->validate();
        }

        $model = new LoginForm(new Security(), [
            'username' => 'admin',
            'password' => 'salah-lagi',
        ]);

        verify($model->captchaRequired())->true();
        // Tanpa verifyCode, validasi harus gagal karena captcha diwajibkan.
        verify($model->validate())->false();
        verify($model->errors)->arrayHasKey('verifyCode');
    }

    public function testLoginBlockedAfterTooManyAttempts()
    {
        for ($i = 0; $i < 12; $i++) {
            $model = new LoginForm(new Security(), [
                'username' => 'admin',
                'password' => 'salah-' . $i,
            ]);
            $model->validate();
        }

        // Setelah kuota habis, captcha diwajibkan dan login diblokir --
        // password yang benar pun tidak bisa dipakai sampai jendela reset.
        $model = new LoginForm(new Security(), [
            'username' => 'admin',
            'password' => 'admin123',
        ]);

        verify($model->captchaRequired())->true();
        verify($model->validate())->false();
        verify($model->hasErrors())->true();
    }

    public function testSuccessfulLoginResetsFailures()
    {
        // Satu kegagalan, lalu login benar -> hitungan kegagalan dibersihkan.
        (new LoginForm(new Security(), ['username' => 'admin', 'password' => 'salah']))->validate();

        $model = new LoginForm(new Security(), [
            'username' => 'admin',
            'password' => 'admin123',
        ]);

        verify($model->login())->true();
        verify($model->captchaRequired())->false();

        Yii::$app->user->logout();
    }
}
