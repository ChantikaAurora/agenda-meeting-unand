# syntax=docker/dockerfile:1

# ============================================================
#  Sistem Manajemen Agenda Rapat - Image Production
# ============================================================
#  Base image resmi Yii2 (PHP 8.5 + Apache + ekstensi siap pakai).
#  CATATAN: pakai tag `8.5-apache`, BUKAN `8.5-apache-latest`.
#  Tag `-latest` tidak menyediakan varian linux/arm64 sehingga gagal
#  di Apple Silicon / server ARM.
# ============================================================

# ---------- Stage 1: install dependency Composer ----------
FROM yiisoftware/yii2-php:8.5-apache AS vendor

WORKDIR /app

# Manifest dulu supaya layer cache composer tetap valid saat kode berubah.
COPY composer.json composer.lock ./

# Install dependency produksi saja (tanpa paket dev/testing).
# --no-scripts: jangan biarkan paket menulis ke file config kita.
# Autoloader dioptimalkan untuk performa.
RUN composer install \
        --no-dev \
        --no-interaction \
        --no-progress \
        --prefer-dist \
        --optimize-autoloader \
        --no-scripts \
    && composer dump-autoload --no-dev --optimize --classmap-authoritative --no-interaction


# ---------- Stage 2: image aplikasi final ----------
FROM yiisoftware/yii2-php:8.5-apache AS app

WORKDIR /app

# Konfigurasi PHP untuk production (opcache, error handling, session).
COPY docker/php/production.ini /usr/local/etc/php/conf.d/zz-agenda-production.ini

# Security headers (CSP, X-Frame-Options, ServerTokens, dll) di level Apache.
COPY docker/apache/security-headers.conf /etc/apache2/conf-enabled/zz-security-headers.conf

# Timpa vhost bawaan: matikan directory listing (Options -Indexes) & symlink
# yang terlalu longgar. Symlink sites-enabled/000-default.conf sudah menunjuk
# ke file di sites-available, jadi cukup menimpa file di sites-available.
COPY docker/apache/000-default.conf /etc/apache2/sites-available/000-default.conf

# Matikan modul yang tidak dipakai & berisiko membocorkan informasi:
#  - autoindex : directory listing (sudah dicegah juga lewat Options -Indexes)
#  - status    : /server-status (bocorkan request & worker Apache)
# Debian menandai autoindex sebagai "essential" (peringatan paket), padahal
# tidak ada konfigurasi lain yang bergantung padanya, jadi dipaksa dengan -f.
RUN a2dismod -f autoindex status \
    && a2enmod headers rewrite \
    && apache2ctl configtest

# Salin kode aplikasi + vendor hasil build stage sebelumnya.
COPY --from=vendor /app/vendor ./vendor
COPY . .

# Siapkan folder yang perlu ditulis saat runtime, milik www-data.
RUN mkdir -p \
        storage/notulen \
        storage/lampiran \
        storage/signatures \
        storage/qrcodes \
        runtime \
        web/assets \
    && chown -R www-data:www-data storage runtime web/assets \
    && chmod -R ug+rwX storage runtime web/assets

# Entry point: siapkan folder, tunggu database, jalankan migrasi, lalu Apache.
COPY docker/entrypoint.sh /usr/local/bin/agenda-entrypoint.sh
RUN chmod +x /usr/local/bin/agenda-entrypoint.sh

# Health check bawaan: pastikan aplikasi merespons.
HEALTHCHECK --interval=30s --timeout=5s --start-period=40s --retries=3 \
    CMD curl -fsS http://127.0.0.1/ >/dev/null || exit 1

ENTRYPOINT ["/usr/local/bin/agenda-entrypoint.sh"]
CMD ["apache2-foreground"]

EXPOSE 80
