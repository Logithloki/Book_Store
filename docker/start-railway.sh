#!/bin/sh
set -eu

: "${APP_KEY:?Set APP_KEY on the Railway service}"
: "${RAILWAY_VOLUME_MOUNT_PATH:?Attach the persistent Railway volume first}"

if [ "$RAILWAY_VOLUME_MOUNT_PATH" != /var/www/storage ]; then
    printf '%s\n' 'Mount the Railway volume at /var/www/storage.' >&2
    exit 1
fi

install -d -o www-data -g www-data \
    storage/app/private storage/app/public storage/database \
    storage/framework/cache/data storage/framework/sessions storage/framework/views \
    storage/logs bootstrap/cache

if [ "${DB_CONNECTION:-sqlite}" = sqlite ]; then
    : "${DB_DATABASE:?Set the SQLite database path on the volume}"
    runuser -u www-data -- touch "$DB_DATABASE"
fi

if [ ! -L public/storage ]; then
    php artisan storage:link
fi
runuser -u www-data -- php artisan migrate --force
exec supervisord -c /var/www/docker/supervisord.railway.conf
