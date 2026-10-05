<?php

declare(strict_types=1);

/**
 * Entry point KHUSUS TESTING.
 *
 * File ini TIDAK lagi berada di webroot aplikasi (dipindah ke sini demi
 * keamanan). Saat menjalankan test, tests/_bootstrap.php menyalinnya ke
 * web/index-test.php secara otomatis. File hasil salinan itu sudah masuk
 * .gitignore dan .dockerignore, jadi tidak pernah ikut ke production.
 */

// Hanya boleh diakses dari localhost.
if (!in_array(@$_SERVER['REMOTE_ADDR'], ['127.0.0.1', '::1'], true)) {
    die('You are not allowed to access this file.');
}

defined('YII_DEBUG') or define('YII_DEBUG', true);
defined('YII_ENV') or define('YII_ENV', 'test');

error_reporting(E_ALL & ~E_DEPRECATED);

require __DIR__ . '/../../vendor/autoload.php';
require __DIR__ . '/../../vendor/yiisoft/yii2/Yii.php';

$c3 = dirname(__DIR__, 2) . '/tests/Support/c3.php';

if (file_exists($c3)) {
    require_once $c3;
}

$config = require __DIR__ . '/../../config/test.php';

(new yii\web\Application($config))->run();
