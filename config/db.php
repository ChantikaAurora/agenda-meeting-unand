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

    /*
     * Samakan zona waktu sesi MySQL dengan zona waktu aplikasi.
     *
     * Banyak kolom memakai DEFAULT CURRENT_TIMESTAMP (agenda.created_at,
     * lampiran.uploaded_at, email_log.sent_at, absensi.waktu_scan, dst).
     * CURRENT_TIMESTAMP dievaluasi oleh MySQL, yang default-nya UTC,
     * sedangkan aplikasi memakai Asia/Jakarta. Tanpa ini nilai default
     * tersimpan 7 jam lebih awal daripada waktu sebenarnya.
     *
     * Offset dihitung dari zona waktu aplikasi, bukan ditulis mati, supaya
     * tetap benar bila zona waktunya diubah. Offset numerik dipakai supaya
     * tidak bergantung pada tabel zona waktu MySQL (mysql.time_zone_name)
     * yang belum tentu terisi di server.
     */
    'on afterOpen' => static function ($event): void {
        $zona = new \DateTimeZone(\Yii::$app->timeZone);
        $offset = (new \DateTimeImmutable('now', $zona))->format('P');

        $event->sender->createCommand('SET time_zone = :tz', [':tz' => $offset])->execute();
    },

    // Schema cache options (untuk production, aktifkan bila perlu).
    //'enableSchemaCache' => true,
    //'schemaCacheDuration' => 60,
    //'schemaCache' => 'cache',
];
