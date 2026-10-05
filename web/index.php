<?php

declare(strict_types=1);

require __DIR__ . '/../config/env.php';

/*
 * Beberapa dependency (mis. endroid/qr-code 5.x) masih memicu deprecation
 * di PHP 8.5. Yii mengubah semua error yang masuk `error_reporting()` menjadi
 * ErrorException, sehingga deprecation dari library pihak ketiga bisa
 * mematikan halaman. Kecualikan E_DEPRECATED dari pelaporan.
 */
error_reporting(E_ALL & ~E_DEPRECATED);

/*
 * Environment aplikasi ditentukan lewat variabel APP_ENV / APP_DEBUG
 * (lihat .env atau environment Docker). Default ke `prod` supaya aman:
 * kalau konfigurasi lupa diisi, aplikasi tidak pernah membocorkan
 * stack trace atau menyalakan Gii/Debug Toolbar.
 */
defined('YII_DEBUG') or define('YII_DEBUG', (bool) env('APP_DEBUG', false));
defined('YII_ENV') or define('YII_ENV', (string) env('APP_ENV', 'prod'));

require __DIR__ . '/../vendor/autoload.php';
require __DIR__ . '/../vendor/yiisoft/yii2/Yii.php';

$config = require __DIR__ . '/../config/web.php';

(new yii\web\Application($config))->run();
