<?php

$db = require __DIR__ . '/db.php';

// Database khusus testing. Jangan jalankan test ke database production/dev.
// Nama database dapat dioverride lewat variabel TEST_DB_NAME (.env / Docker).
$db['dsn'] = 'mysql:host='
    . (string) env('DB_HOST', 'localhost')
    . ';port=' . (string) env('DB_PORT', '3306')
    . ';dbname=' . (string) env('TEST_DB_NAME', 'yii2basic_test');

return $db;
