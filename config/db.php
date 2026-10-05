<?php

/**
 * Konfigurasi koneksi database.
 *
 * Semua nilai sensitif dibaca dari environment (.env / Docker) supaya file ini
 * aman untuk di-commit ke repository. Lihat .env.example untuk daftar variabel.
 */

require_once __DIR__ . '/env.php';

$host = (string) env('DB_HOST', 'localhost');
$port = (string) env('DB_PORT', '3306');
$name = (string) env('DB_NAME', 'db_agendameeting');
$user = (string) env('DB_USER', 'root');
$pass = (string) env('DB_PASSWORD', '');

return [
    'class' => \yii\db\Connection::class,
    'dsn' => "mysql:host={$host};port={$port};dbname={$name}",
    'username' => $user,
    'password' => $pass,
    'charset' => 'utf8mb4',

    // Schema cache options (untuk production, aktifkan bila perlu).
    //'enableSchemaCache' => true,
    //'schemaCacheDuration' => 60,
    //'schemaCache' => 'cache',
];
