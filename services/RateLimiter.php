<?php

declare(strict_types=1);

namespace app\services;

use Yii;

/**
 * RateLimiter sederhana berbasis cache (FileCache/APCu) tanpa dependency
 * tambahan. Dipakai untuk melindungi endpoint sensitif (lookup PII, login)
 * dari penyalahgunaan berulang.
 *
 * Algoritma: fixed window. Untuk setiap key disimpan jumlah percobaan dan
 * waktu mulai jendela. Kalau jendela sudah lewat, hitungan direset.
 */
class RateLimiter
{
    public function __construct(
        private readonly string $key,
        private readonly int $maxAttempts,
        private readonly int $windowSeconds,
    ) {
    }

    private function cacheKey(): string
    {
        return 'ratelimit:' . sha1($this->key);
    }

    private function read(): array
    {
        $data = Yii::$app->cache->get($this->cacheKey());
        $now = time();

        if (!is_array($data) || ($now - (int) $data['start']) >= $this->windowSeconds) {
            $data = ['start' => $now, 'count' => 0];
        }

        return $data;
    }

    /**
     * Catat satu percobaan dan kembalikan apakah masih diizinkan.
     */
    public function allow(): bool
    {
        return $this->hit() <= $this->maxAttempts;
    }

    /**
     * Catat satu percobaan, kembalikan jumlah percobaan di jendela saat ini.
     */
    public function hit(): int
    {
        $data = $this->read();
        $data['count']++;

        Yii::$app->cache->set($this->cacheKey(), $data, $this->windowSeconds);

        return $data['count'];
    }

    /**
     * Apakah kuota sudah terlampaui (tanpa menambah hitungan).
     */
    public function tooManyAttempts(): bool
    {
        return $this->read()['count'] >= $this->maxAttempts;
    }

    /**
     * Jumlah percobaan pada jendela saat ini (tanpa menambah hitungan).
     */
    public function count(): int
    {
        return $this->read()['count'];
    }

    /**
     * Berapa detik lagi sampai jendela reset (untuk header Retry-After).
     */
    public function retryAfter(): int
    {
        $data = $this->read();

        $remaining = $this->windowSeconds - (time() - (int) $data['start']);

        return max(1, $remaining);
    }

    /**
     * Hapus hitungan (mis. setelah login sukses).
     */
    public function reset(): void
    {
        Yii::$app->cache->delete($this->cacheKey());
    }
}
