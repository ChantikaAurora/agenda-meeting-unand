<?php

declare(strict_types=1);

namespace app\tests\Unit;

use app\controllers\SiteController;
use app\tests\UnitTester;
use Yii;
use yii\base\Security;
use yii\web\View;

final class LoginTest extends \Codeception\Test\Unit
{
    /**
     * Tamu (belum login) tidak boleh melihat tautan logout di layout utama.
     */
    public function testGuestSeesNoLogoutLink(): void
    {
        // Beberapa helper (homeUrl, ActiveForm) butuh request URI yang valid
        // saat merender layout di luar siklus request web.
        Yii::$app->request->setUrl('site/login');

        $controller = new SiteController(
            'site',
            Yii::$app,
            Yii::$app->mailer,
            new Security(),
        );

        $view = new View(['context' => $controller]);

        $html = $view->render('//layouts/main.php', ['content' => 'Hello World°']);

        self::assertStringNotContainsString(
            'Logout (',
            $html,
            'Failed asserting that the logout link is not rendered for a guest.',
        );
    }
}
