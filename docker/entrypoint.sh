#!/bin/bash
# ============================================================
#  Entry point container (production & development).
#  Tugas:
#   1. Menyiapkan folder runtime/storage dan permission-nya.
#   2. (Opsional) install dependency Composer bila vendor belum ada.
#   3. Menunggu database siap (kalau DB_HOST diisi).
#   4. Menjalankan migrasi Yii (kalau RUN_MIGRATIONS=1).
#   5. Menyerahkan kendali ke entry point resmi image (Apache).
# ============================================================
set -e

APP_DIR="${APP_DIR:-/app}"

log() { echo "[entrypoint] $*"; }

# ---------- 1. Folder yang perlu ditulis ----------
mkdir -p \
    "$APP_DIR/storage/notulen" \
    "$APP_DIR/storage/lampiran" \
    "$APP_DIR/storage/signatures" \
    "$APP_DIR/storage/qrcodes" \
    "$APP_DIR/runtime" \
    "$APP_DIR/web/assets"

# Betulkan ownership hanya kalau perlu (idempoten, aman untuk bind mount).
if [ "$(stat -c '%U' "$APP_DIR/runtime")" != "www-data" ] \
    || [ "$(stat -c '%U' "$APP_DIR/storage")" != "www-data" ]; then
    log "memperbaiki permission runtime & storage..."
    chown -R www-data:www-data "$APP_DIR/runtime" "$APP_DIR/storage" "$APP_DIR/web/assets" 2>/dev/null || true
    chmod -R ug+rwX "$APP_DIR/runtime" "$APP_DIR/storage" "$APP_DIR/web/assets" 2>/dev/null || true
fi

# ---------- 2. Dependency Composer (untuk dev / fresh clone) ----------
if [ ! -f "$APP_DIR/vendor/autoload.php" ] && [ "${INSTALL_DEPS:-0}" = "1" ]; then
    log "vendor belum ada, menjalankan composer install..."
    composer install --no-interaction --no-progress --prefer-dist || {
        log "PERINGATAN: composer install gagal."
    }
fi

# ---------- 3. Tunggu database ----------
if [ -n "${DB_HOST:-}" ]; then
    log "menunggu database di ${DB_HOST}:${DB_PORT:-3306}..."
    tries=0
    until php -r '
        try {
            new PDO(
                "mysql:host=" . getenv("DB_HOST") . ";port=" . (getenv("DB_PORT") ?: "3306") . ";dbname=" . (getenv("DB_NAME") ?: ""),
                getenv("DB_USER") ?: "root",
                getenv("DB_PASSWORD") ?: ""
            );
            exit(0);
        } catch (Throwable $e) { exit(1); }
    ' 2>/dev/null; do
        tries=$((tries + 1))
        if [ "$tries" -ge 60 ]; then
            log "PERINGATAN: database tidak siap setelah 60 percobaan, lanjut saja."
            break
        fi
        sleep 2
    done
    log "database siap."
fi

# ---------- 4. Migrasi ----------
if [ "${RUN_MIGRATIONS:-0}" = "1" ] && [ -n "${DB_HOST:-}" ]; then
    log "menjalankan migrasi database..."
    runuser -u www-data -- php "$APP_DIR/yii" migrate --interactive=0 || {
        log "PERINGATAN: migrasi gagal atau sudah pernah dijalankan."
    }
fi

# ---------- 5. Serahkan ke entry point resmi image ----------
log "menjalankan: $*"
exec /usr/local/bin/docker-php-entrypoint "$@"
