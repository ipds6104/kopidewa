#!/bin/sh
set -e

cd /var/www/html

# Ensure writable Laravel storage directories
mkdir -p storage/framework/cache/data storage/framework/sessions storage/framework/views storage/logs bootstrap/cache
chown -R www-data:www-data storage bootstrap/cache

# Wait for MySQL to accept connections
if [ -n "${DB_HOST:-}" ]; then
    echo "[entrypoint] Waiting for MySQL at ${DB_HOST}:${DB_PORT:-3306}..."
    MAX_TRIES=30
    COUNT=0
    until mysqladmin ping -h "$DB_HOST" -P "${DB_PORT:-3306}" -u "${DB_USERNAME:-kopidewa}" -p"${DB_PASSWORD:-}" --silent 2>/dev/null; do
        COUNT=$((COUNT + 1))
        if [ "$COUNT" -ge "$MAX_TRIES" ]; then
            echo "[entrypoint] ERROR: MySQL not reachable after ${MAX_TRIES} attempts."
            exit 1
        fi
        sleep 2
    done
    echo "[entrypoint] MySQL is ready."

    # Only run bootstrap seed/migrate on the main php-fpm container
    if [ "$1" = "php-fpm" ]; then
        TABLE_EXISTS=$(mysql -h "$DB_HOST" -P "${DB_PORT:-3306}" -u "${DB_USERNAME:-kopidewa}" -p"${DB_PASSWORD:-}" \
            -N -s -e "SELECT COUNT(*) FROM information_schema.tables WHERE table_schema='${DB_DATABASE:-harga}' AND table_name='komoditas';" 2>/dev/null || echo "0")

        if [ "$TABLE_EXISTS" = "0" ] && [ -f /var/www/html/harga.sql ]; then
            echo "[entrypoint] Importing initial database dump (harga.sql)..."
            mysql -h "$DB_HOST" -P "${DB_PORT:-3306}" -u "${DB_USERNAME:-kopidewa}" -p"${DB_PASSWORD:-}" "${DB_DATABASE:-harga}" < /var/www/html/harga.sql
            echo "[entrypoint] Initial database dump imported successfully."
        fi

        echo "[entrypoint] Running pending migrations..."
        php artisan migrate --force || true

        echo "[entrypoint] Caching Laravel configuration and routes..."
        php artisan package:discover --ansi || true
        php artisan config:cache
        php artisan route:cache
    fi
fi

exec "$@"
