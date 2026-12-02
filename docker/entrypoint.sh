#!/bin/sh
set -eu

cd /var/www/html

if [ ! -f artisan ]; then
    echo "ERROR: Laravel project files were not found in /var/www/html."
    echo "Place this Docker setup in the root of the aergas repository."
    exit 1
fi

if [ ! -f .env ]; then
    if [ -f .env.example ]; then
        cp .env.example .env
        echo "Created .env from .env.example."
    else
        echo "ERROR: Neither .env nor .env.example exists."
        exit 1
    fi
fi

mkdir -p storage/framework/cache storage/framework/sessions \
         storage/framework/views storage/logs bootstrap/cache

# Container environment variables above take precedence over .env in Laravel.
echo "==> Installing PHP dependencies (PHP container version):"
composer install --no-interaction --prefer-dist

echo "==> Installing JavaScript dependencies:"
if [ -f package-lock.json ]; then
    npm ci
else
    npm install
fi

if ! grep -q '^APP_KEY=base64:' .env; then
    echo "==> Generating Laravel application key:"
    php artisan key:generate --force
fi

echo "==> Building frontend assets:"
npm run build

echo "==> Waiting for MySQL to become ready:"
attempt=0
until php -r '
try {
    new PDO(
        "mysql:host=" . getenv("DB_HOST") . ";port=" . getenv("DB_PORT") . ";dbname=" . getenv("DB_DATABASE"),
        getenv("DB_USERNAME"),
        getenv("DB_PASSWORD")
    );
    exit(0);
} catch (Throwable $e) {
    exit(1);
}
'; do
    attempt=$((attempt + 1))
    if [ "$attempt" -ge 30 ]; then
        echo "ERROR: Could not connect to MySQL. Check docker compose logs aergas-db."
        exit 1
    fi
    sleep 2
done

echo "==> Running database migrations:"
php artisan migrate --force

echo "==> Clearing Laravel caches:"
php artisan optimize:clear

if [ ! -L public/storage ]; then
    echo "==> Creating storage symlink:"
    php artisan storage:link --force || true
fi

echo "==> Starting Laravel:"
exec "$@"
