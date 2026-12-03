JARS - Docker local setup with MySQL (Windows)

WHAT THIS PROVIDES
- PHP 8.4 in Docker, so Composer does not use the host's PHP 8.5.
- Composer and common Laravel PHP extensions, including pdo_mysql.
- Node.js 22 and npm for Vite assets.
- MySQL 8.4 in a separate container with persistent storage.
- Laravel available at http://localhost:8000.
- Hot reload: the Vite dev server runs on http://localhost:5173. CSS/JS changes apply
  instantly and Blade/PHP/route changes reload the browser automatically.
  To turn it off, set VITE_DEV_SERVER: "false" in docker-compose.yml (assets are then built once at start).
- MySQL published on localhost:3307 to avoid the usual host port 3306 conflict.

INSTALL
1. Back up any local changes to existing Dockerfile/docker-compose.yml/docker/entrypoint.sh.
2. Copy the files from this package into the ROOT of the existing JARS repository.
   The root should contain artisan, composer.json, package.json and .env.example.
3. Start in PowerShell from the repository root:
     docker compose up --build
4. Open:
     http://localhost:8000

DATABASE CONFIGURATION
Inside Docker, Laravel uses:
  DB_CONNECTION=mysql
  DB_HOST=jars-db
  DB_PORT=3306
  DB_DATABASE=jars
  DB_USERNAME=jars
  DB_PASSWORD=jars_local_password

From a MySQL client running on Windows, connect to:
  Host: 127.0.0.1
  Port: 3307
  Database: jars
  User: jars
  Password: jars_local_password

These are local-development credentials. Change them before any shared or production use.
If the project .env has DB_CONNECTION=sqlite, Laravel's environment variables injected by Compose should override it at runtime. For clarity, you can also update the .env values to the MySQL settings above.

USEFUL COMMANDS
- Start:
    docker compose up
- Stop without deleting database:
    docker compose down
- Check PHP version:
    docker compose exec jars-app php -v
- Run migrations:
    docker compose exec jars-app php artisan migrate
- Seed data (only after checking project seeders):
    docker compose exec jars-app php artisan db:seed
- App logs:
    docker compose logs -f jars-app
- MySQL logs:
    docker compose logs -f jars-db
- Open MySQL shell:
    docker compose exec jars-db mysql -ujars -pjars_local_password jars

IMPORTANT
- The MySQL data is stored in the named volume jars_mysql_data.
- Do not run `docker compose down -v` unless you intentionally want to delete this project's MySQL data and dependency volumes.
- This setup does not delete or modify any existing database containers. It uses container name jars-db and host port 3307.
- If port 8000 is occupied, change the left side of "8000:8000", e.g. "8010:8000".
- If port 5173 is occupied, stop the other Vite process; the Vite port must stay 5173:5173.
- If port 3307 is occupied, change the left side of "3307:3306", e.g. "3308:3306"; DB_PORT inside the application remains 3306.
- This is intended for local development/testing, not production.
- On every start with APP_ENV=local, a local superadmin is created or reset:
    username: superadmin   password: password123
  Credentials come from LOCAL_SUPERADMIN_* in docker-compose.yml. Local use only.
