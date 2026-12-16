#!/bin/sh
set -eu

cd /var/www/html

if [ ! -f artisan ]; then
    echo "ERROR: Laravel project files were not found in /var/www/html."
    echo "Place this Docker setup in the root of the JARS repository."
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

# A leftover public/hot would point Laravel at a dev server that is not running.
rm -f public/hot

if [ "${APP_ENV:-}" = "local" ] && [ "${VITE_DEV_SERVER:-false}" = "true" ]; then
    echo "==> Hot reload on: Vite dev server will start on port 5173 (no build)."
else
    echo "==> Building frontend assets:"
    npm run build
fi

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
        echo "ERROR: Could not connect to MySQL. Check docker compose logs jars-db."
        exit 1
    fi
    sleep 2
done

echo "==> Running database migrations:"
php artisan migrate --force

if [ "${APP_ENV:-}" = "local" ] && [ -n "${LOCAL_SUPERADMIN_PASSWORD:-}" ]; then
    echo "==> Ensuring local superadmin account:"
    php artisan db:seed --class=LocalSuperAdminSeeder --force
fi

echo "==> Clearing Laravel caches:"
php artisan optimize:clear

if [ ! -L public/storage ]; then
    echo "==> Creating storage symlink:"
    php artisan storage:link --force || true
fi

if [ "${APP_ENV:-}" = "local" ] && [ "${VITE_DEV_SERVER:-false}" = "true" ]; then
    echo "==> Starting Vite dev server (hot reload) on http://localhost:5173:"
    npm run dev &
fi

if [ "${APP_ENV:-}" = "local" ] && [ "${REVERB_DEV_SERVER:-false}" = "true" ]; then
    # Realtime (customer/project lists reload by themselves). Production runs it in its own container.
    echo "==> Starting Reverb (realtime) on ws://localhost:8080:"
    php artisan reverb:start --host=0.0.0.0 --port=8080 &
fi

if [ "${APP_ENV:-}" = "local" ] && [ "${QUEUE_DEV_WORKER:-false}" = "true" ]; then
    # Background jobs (Drive sending, spreadsheet). queue:listen reloads the code for every job,
    # so edits apply without a restart. Production runs queue:work in its own container.
    # queue:listen exits for good when one job outlives --timeout (ProcessTimedOutException),
    # which left Drive and spreadsheet jobs waiting forever: restart it whenever it stops.
    echo "==> Starting queue worker (queue:listen, restarted when it stops):"
    (
        while true; do
            php artisan queue:listen --tries=3 --timeout=600 || true
            echo "==> Queue worker stopped; restarting in 5 seconds."
            sleep 5
        done
    ) &
fi

echo "==> Starting Laravel:"
exec "$@"
