<?php

declare(strict_types=1);

defined('YII_DEBUG') or define('YII_DEBUG', true);
defined('YII_ENV') or define('YII_ENV', 'test');

// Deprecation dari dependency pihak ketiga (PHP 8.5) tidak boleh mematikan test.
error_reporting(E_ALL & ~E_DEPRECATED);

require_once __DIR__ . '/../vendor/yiisoft/yii2/Yii.php';
require __DIR__ . '/../vendor/autoload.php';

/*
 * Salin entry point testing ke webroot HANYA saat menjalankan test.
 * File sumber disimpan di tests/Support/webroot/index-test.php (di luar
 * webroot) supaya tidak pernah ikut ter-deploy ke production.
 * Hasil salinan (web/index-test.php) sudah di-.gitignore & .dockerignore.
 */
$testEntrySource = __DIR__ . '/Support/webroot/index-test.php';
$testEntryTarget = __DIR__ . '/../web/index-test.php';

if (is_file($testEntrySource)) {
    @copy($testEntrySource, $testEntryTarget);
}
