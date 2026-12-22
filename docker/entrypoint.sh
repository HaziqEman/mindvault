#!/usr/bin/env sh
set -e

mkdir -p /var/www/html/database \
    /var/www/html/storage/framework/cache \
    /var/www/html/storage/framework/sessions \
    /var/www/html/storage/framework/views \
    /var/www/html/storage/logs

touch /var/www/html/database/database.sqlite

case "${APP_KEY}" in
    base64:*) ;;
    *)
        export APP_KEY="$(php -r "echo 'base64:' . base64_encode(hash('sha256', getenv('APP_KEY') ?: random_bytes(32), true));")"
        ;;
esac

php artisan config:clear
php artisan migrate --force

if [ "${APP_DEMO_MODE}" = "true" ]; then
    php artisan db:seed --class=DemoDataSeeder --force
fi

php artisan config:cache
php artisan route:cache
php artisan view:cache

exec php artisan serve --host=0.0.0.0 --port="${PORT:-10000}"
