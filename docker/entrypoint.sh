#!/bin/sh
set -e

echo "Starting Laravel app..."

# The .env file is volume-mounted read-only from the infra server in prod.
# For local runs without a mounted env, synthesize one from example.
if [ ! -f "/var/www/html/.env" ]; then
    echo "No .env file found — bootstrapping from .env.example."
    cp /var/www/html/.env.example /var/www/html/.env
fi

# Import .env values as shell env so this script can branch on e.g.
# AUTO_MIGRATE. Laravel's PHP dotenv reads the file at request time; the
# shell doesn't unless we explicitly source it. Quoted values stay quoted.
set -a
. /var/www/html/.env
set +a

# Ensure runtime storage subdirectories exist and are writable BEFORE any
# artisan command that touches them. When storage/ is mounted as an empty
# volume (first boot), these paths don't exist yet.
mkdir -p /var/www/html/storage/framework/cache/data \
         /var/www/html/storage/framework/sessions \
         /var/www/html/storage/framework/views \
         /var/www/html/storage/logs \
         /var/www/html/storage/app/public \
         /var/www/html/bootstrap/cache
chown -R www-data:www-data /var/www/html/storage /var/www/html/bootstrap/cache
chmod -R 775 /var/www/html/storage /var/www/html/bootstrap/cache

# Wait for Postgres.
echo "Waiting for Postgres..."
RETRIES=30
until php artisan db:monitor > /dev/null 2>&1; do
    RETRIES=$((RETRIES - 1))
    if [ "$RETRIES" -le 0 ]; then
        echo "Postgres did not become reachable; continuing anyway."
        break
    fi
    sleep 1
done

# APP_KEY must already be set in the mounted env file (it's read-only here, so
# we can't `php artisan key:generate --force` — that would try to rewrite .env
# and crash the container). Only run key:generate as a last-resort in the rare
# case that .env is actually writable (local/dev).
APP_KEY_FROM_FILE=$(grep "^APP_KEY=" /var/www/html/.env 2>/dev/null | cut -d'=' -f2- | tr -d '"' || echo "")
if [ -z "$APP_KEY_FROM_FILE" ] || [ "$APP_KEY_FROM_FILE" = "base64:CHANGEME" ]; then
    if [ -w "/var/www/html/.env" ]; then
        echo "Generating APP_KEY..."
        php artisan key:generate --force
    else
        echo "WARNING: APP_KEY is empty and .env is read-only. Set APP_KEY in the mounted env file."
    fi
fi

# Run migrations when AUTO_MIGRATE=true (set in env file for demos).
if [ "$AUTO_MIGRATE" = "true" ]; then
    echo "Running migrations..."
    php artisan migrate --force || echo "WARNING: migrate failed, continuing..."
fi

# Optimize (after storage dirs exist). Failures here are non-fatal.
echo "Caching config / routes / views..."
php artisan config:cache || echo "WARNING: config:cache failed"
php artisan route:cache || echo "WARNING: route:cache failed"
if [ -d "/var/www/html/resources/views" ] && [ "$(ls -A /var/www/html/resources/views 2>/dev/null)" ]; then
    php artisan view:cache || echo "WARNING: view:cache failed"
fi
php artisan event:cache || true

# Storage link.
if [ ! -L "/var/www/html/public/storage" ]; then
    echo "Creating storage link..."
    php artisan storage:link || true
fi

mkdir -p /var/log/php /var/log/supervisor
chown www-data:www-data /var/log/php
touch /var/log/supervisor/supervisord.log

echo "Application ready!"
exec "$@"
