#!/bin/sh
set -e

# Render sets RENDER_EXTERNAL_URL; Laravel needs a key even when none was configured
export APP_URL="${APP_URL:-$RENDER_EXTERNAL_URL}"

if [ -z "$APP_KEY" ]; then
    export APP_KEY="base64:$(head -c 32 /dev/urandom | base64)"
    echo "APP_KEY is not set, so this run uses a temporary one. Set APP_KEY in Render to keep sessions across restarts."
fi

php artisan config:cache
php artisan route:cache
php artisan view:cache
php artisan migrate --force

# Free instances restart whenever they wake, so this keeps the timetables fresh without a scheduler
php artisan gtfs:import || echo "GTFS refresh failed, serving the timetables from the build."

exec frankenphp run --config /app/docker/Caddyfile
