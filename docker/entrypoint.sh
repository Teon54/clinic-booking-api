#!/bin/sh
set -e
cd /var/www/html

if [ -z "$APP_KEY" ] && [ ! -f .env ]; then
    cp .env.example .env
    php artisan key:generate --force
fi

# Wait for MySQL when running under Compose.
if [ "$DB_CONNECTION" = "mysql" ]; then
    until php -r "new PDO('mysql:host='.getenv('DB_HOST').';port='.(getenv('DB_PORT')?:3306), getenv('DB_USERNAME'), getenv('DB_PASSWORD'));" 2>/dev/null; do
        echo "Waiting for database..."
        sleep 2
    done
    php artisan migrate --force
fi

php artisan config:cache
php artisan route:cache

exec "$@"
