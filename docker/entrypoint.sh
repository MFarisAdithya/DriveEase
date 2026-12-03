#!/usr/bin/env sh
set -eu

APP_PORT="${PORT:-10000}"

sed -i -E "s/^Listen [0-9]+/Listen ${APP_PORT}/" /etc/apache2/ports.conf
sed -i -E "s/<VirtualHost \*:[0-9]+>/<VirtualHost *:${APP_PORT}>/" /etc/apache2/sites-available/000-default.conf

mkdir -p storage/framework/cache/data storage/framework/sessions storage/framework/views storage/logs storage/app/private storage/app/public bootstrap/cache
chown -R www-data:www-data storage bootstrap/cache

php artisan storage:link --force || true
php artisan optimize:clear
php artisan migrate --force
php artisan driveease:bootstrap-production
php artisan config:cache
php artisan route:cache
php artisan view:cache

chown -R www-data:www-data storage bootstrap/cache

if [ "${RUN_SCHEDULER:-true}" = "true" ]; then
    su -s /bin/sh www-data -c "php /var/www/html/artisan schedule:work" &
fi

exec apache2-foreground
