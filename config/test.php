<?php

$params = require __DIR__ . '/params.php';
$db = require __DIR__ . '/test_db.php';

/**
 * Application configuration shared by all test types
 */
return [
    'id' => 'basic-tests',
    'basePath' => dirname(__DIR__),
    'bootstrap' => [
        \app\tests\Support\MailerBootstrap::class,
    ],
    'aliases' => [
        '@bower' => '@vendor/bower-asset',
        '@npm'   => '@vendor/npm-asset',
        '@storage' => dirname(__DIR__) . '/storage',
    ],
    'language' => 'en-US',
    // Zona waktu HARUS sama dengan konfigurasi web (config/web.php). Tanpa ini
    // test berjalan di UTC sementara produksi Asia/Jakarta, sehingga bug
    // pergeseran waktu tidak pernah tertangkap oleh test.
    'timeZone' => 'Asia/Jakarta',
    'components' => [
        'db' => $db,
        // RateLimiter (login & lookup absensi) memakai komponen cache.
        // Di test dipakai ArrayCache supaya hitungan tidak bocor antar-test.
        'cache' => [
            'class' => \yii\caching\ArrayCache::class,
        ],
        'mailer' => [
            'class' => \yii\symfonymailer\Mailer::class,
            'messageClass' => \yii\symfonymailer\Message::class,
            'useFileTransport' => true,
            'viewPath' => '@app/mail',
        ],
        'assetManager' => [
            'basePath' => __DIR__ . '/../web/assets',
        ],
        'urlManager' => [
            'showScriptName' => true,
        ],
        'user' => [
            'identityClass' => \app\models\User::class,
        ],
        'request' => [
            'cookieValidationKey' => 'test',
            'enableCsrfValidation' => false,
            // but if you absolutely need it set cookie domain to localhost
            /*
            'csrfCookie' => [
                'domain' => 'localhost',
            ],
            */
        ],
    ],
    'params' => $params,
];
