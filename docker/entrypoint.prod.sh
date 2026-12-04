#!/bin/sh
set -e

mkdir -p /run/php \
         /var/www/html/storage/app/public \
         /var/www/html/storage/framework/cache/data \
         /var/www/html/storage/framework/sessions \
         /var/www/html/storage/framework/views \
         /var/www/html/storage/logs \
         /var/www/html/bootstrap/cache

# Cache config, events, routes and views in every container (app, scheduler,
# queue, pulse). remote-deploy.sh runs `optimize` in the app container only, so
# the scheduler, where health:check runs, used an uncached config and the
# "Optimized App" check failed. The cache is built from the mounted .env when
# the container starts: recreate the containers after changing .env.
# Not fatal: the app still works without the cache.
php /var/www/html/artisan optimize > /dev/null 2>&1 \
    || echo "entrypoint: php artisan optimize failed, running without the cache" >&2

chown -R www-data:www-data /var/www/html/storage /var/www/html/bootstrap/cache || true
chmod -R 775 /var/www/html/storage /var/www/html/bootstrap/cache || true

if [ $# -gt 0 ]; then
    exec "$@"
fi

php-fpm8.4 -D
exec nginx -g 'daemon off;'
