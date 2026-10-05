<?php

/**
 * Loader environment sederhana tanpa dependency tambahan.
 *
 * Tujuan:
 * - Membaca file `.env` di root project (kalau ada) dan mendaftarkan tiap
 *   baris `KEY=VALUE` sebagai environment variable (putenv + $_ENV + $_SERVER).
 * - Menyediakan helper env() untuk mengambil nilai dengan default.
 *
 * Catatan keamanan:
 * - File `.env` TIDAK boleh ikut ter-commit (sudah ada di .gitignore).
 * - Nilai yang sudah diset di environment asli (mis. lewat Docker) menang,
 *   jadi `.env` hanya dipakai sebagai fallback untuk pengembangan lokal.
 */

if (!function_exists('env')) {
    /**
     * Ambil environment variable dengan konversi tipe sederhana.
     *
     * @param string $key
     * @param mixed  $default
     * @return mixed
     */
    function env(string $key, mixed $default = null): mixed
    {
        $value = $_ENV[$key] ?? $_SERVER[$key] ?? getenv($key);

        if ($value === false || $value === null) {
            return $default;
        }

        return match (strtolower((string) $value)) {
            'true', '(true)'   => true,
            'false', '(false)' => false,
            'null', '(null)'   => null,
            'empty', '(empty)' => '',
            default            => $value,
        };
    }
}

if (!function_exists('load_env_file')) {
    /**
     * Baca file .env dan daftarkan isinya sebagai environment variable.
     * Tidak menimpa variable yang sudah ada (environment asli diutamakan).
     */
    function load_env_file(string $path): void
    {
        if (!is_file($path) || !is_readable($path)) {
            return;
        }

        $lines = file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
        if ($lines === false) {
            return;
        }

        foreach ($lines as $line) {
            $line = trim($line);

            // Lewati komentar dan baris kosong.
            if ($line === '' || str_starts_with($line, '#')) {
                continue;
            }

            // Hanya proses baris dengan format KEY=VALUE.
            if (!str_contains($line, '=')) {
                continue;
            }

            [$key, $value] = explode('=', $line, 2);
            $key = trim($key);
            $value = trim($value);

            if ($key === '') {
                continue;
            }

            // Hapus tanda kutip pembungkus kalau ada.
            if (
                strlen($value) >= 2
                && (
                    ($value[0] === '"' && $value[strlen($value) - 1] === '"')
                    || ($value[0] === "'" && $value[strlen($value) - 1] === "'")
                )
            ) {
                $value = substr($value, 1, -1);
            }

            // Environment asli (Docker/OS) tidak boleh ditimpa oleh .env.
            if (getenv($key) !== false) {
                continue;
            }

            putenv("{$key}={$value}");
            $_ENV[$key] = $value;
            $_SERVER[$key] = $value;
        }
    }
}

// Muat .env dari root project satu kali.
load_env_file(dirname(__DIR__) . DIRECTORY_SEPARATOR . '.env');
