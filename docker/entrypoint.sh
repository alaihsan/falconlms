#!/bin/sh
set -eu
cd /var/www/html

mkdir -p storage/config storage/app/private storage/app/public storage/logs \
    storage/framework/cache/data storage/framework/sessions storage/framework/views

# The application key is created once and kept in the storage volume.
if [ ! -s storage/config/.env ]; then
    (umask 077 && php -r 'echo "APP_KEY=base64:", base64_encode(random_bytes(32)), PHP_EOL;' > storage/config/.env)
fi

case "${1:-web}" in
    web)
        # Also brings the tables up to date after an upgrade.
        php artisan migrate --force --no-interaction
        php artisan optimize
        php artisan falcon:prepare --url="${FALCON_URL:-http://localhost}"
        exec frankenphp run --config /etc/falcon/Caddyfile --adapter caddyfile
        ;;
    queue)
        exec php artisan queue:work --sleep=1 --tries=3 --max-time=3600
        ;;
    scheduler)
        exec php artisan schedule:work
        ;;
    *)
        exec "$@"
        ;;
esac
