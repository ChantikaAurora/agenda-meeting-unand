<?php

$params = require __DIR__ . '/params.php';
$db = require __DIR__ . '/db.php';
require_once __DIR__ . '/env.php';

$cookieValidationKey = (string) env('COOKIE_VALIDATION_KEY', '');

$config = [
    'defaultRoute' => 'site/index',
    'id' => 'basic',
    'timeZone' => 'Asia/Jakarta',
    'basePath' => dirname(__DIR__),
    'bootstrap' => ['log'],
    'container' => [
        'singletons' => [
            \yii\mail\MailerInterface::class => [
                'class' => \yii\symfonymailer\Mailer::class,
                // send all mails to a file by default.
                'useFileTransport' => (bool) env('MAIL_USE_FILE_TRANSPORT', true),
                'viewPath' => '@app/mail',
            ],
        ],
    ],
    'aliases' => [
        '@bower' => '@vendor/bower-asset',
        '@npm'   => '@vendor/npm-asset',
        // Semua file yang di-upload/di-generate (TTD, notulen, lampiran, QR)
        // disimpan di luar webroot dan disajikan lewat controller.
        '@storage' => dirname(__DIR__) . '/storage',
    ],
    'components' => [
        'request' => [
            // Kunci validasi cookie. Diambil dari environment; di production
            // WAJIB diisi dengan string acak yang panjang & rahasia.
            'cookieValidationKey' => $cookieValidationKey !== ''
                ? $cookieValidationKey
                : 'dev-only-insecure-key-change-me',
            // Percayai header X-Forwarded-* hanya kalau berjalan di belakang
            // reverse proxy tepercaya (mis. Nginx). Default: jangan percaya.
            'trustedHosts' => [],
        ],
        'cache' => [
            'class' => \yii\caching\FileCache::class,
        ],
        'user' => [
            'identityClass' => '\app\models\User',
            'enableAutoLogin' => true,
        ],
        'errorHandler' => [
            'errorAction' => 'site/error',
        ],
        'mailer' => \yii\mail\MailerInterface::class,
        'log' => [
            'traceLevel' => YII_DEBUG ? 3 : 0,
            'targets' => [
                [
                    'class' => \yii\log\FileTarget::class,
                    'levels' => ['error', 'warning'],
                ],
            ],
        ],
        'db' => require __DIR__ . '/db.php',

        'formatter' => [
            'defaultTimeZone' => 'Asia/Jakarta',
            'timeZone' => 'Asia/Jakarta',
        ],

        'urlManager' => [
            'enablePrettyUrl' => true,
            'showScriptName' => false,
            'rules' => [
            ],
        ],

    ],
    'params' => $params,
];

// Gii & Debug Toolbar HANYA aktif di environment development. Di production
// (YII_ENV=prod) modul-modul ini tidak pernah terdaftar, sehingga Gii -- yang
// bisa menulis file PHP ke server -- tidak bisa dieksploitasi.
if (YII_ENV_DEV) {
    $config['bootstrap'][] = 'debug';
    $config['modules']['debug'] = [
        'class' => \yii\debug\Module::class,
        // Batasi ke localhost + host container Docker.
        'allowedIPs' => ['127.0.0.1', '::1', '172.16.0.0/12', '192.168.0.0/16', '10.0.0.0/8'],
    ];

    $config['bootstrap'][] = 'gii';
    $config['modules']['gii'] = [
        'class' => \yii\gii\Module::class,
        'allowedIPs' => ['127.0.0.1', '::1', '172.16.0.0/12', '192.168.0.0/16', '10.0.0.0/8'],
    ];
}

return $config;
