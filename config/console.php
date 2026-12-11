<?php

$params = require __DIR__ . '/params.php';
$db = require __DIR__ . '/db.php';

return [
    'id' => 'agenda-meeting-console',
    'basePath' => dirname(__DIR__),
    'bootstrap' => ['log'],
    'controllerNamespace' => 'app\commands',

    // Harus sama dengan config/web.php. Tanpa ini perintah console (termasuk
    // sinkronisasi status agenda) berjalan di UTC sementara web di
    // Asia/Jakarta, sehingga status bisa berbeda antara keduanya.
    'timeZone' => 'Asia/Jakarta',

    'aliases' => [
        '@storage' => dirname(__DIR__) . '/storage',
        '@webroot' => dirname(__DIR__) . '/web',
        '@web' => '/',
    ],

    'components' => [
        'cache' => [
            'class' => 'yii\caching\FileCache',
        ],

        'log' => [
            'targets' => [
                [
                    'class' => 'yii\log\FileTarget',
                    'levels' => ['error', 'warning'],
                ],
            ],
        ],

        'db' => $db,
    ],

    'params' => $params,
];
