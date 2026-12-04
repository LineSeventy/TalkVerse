#!/usr/bin/env bash
set -euo pipefail

APP_DIR="/var/www/reverb-chat"
cd "$APP_DIR"

echo "==> Pulling latest changes..."
git pull --ff-only

echo "==> Installing PHP dependencies..."
composer install --no-dev --optimize-autoloader --no-interaction

echo "==> Building frontend assets..."
npm ci
npm run build

echo "==> Running database migrations..."
php artisan migrate --force

echo "==> Caching configuration, routes, and views..."
php artisan optimize

echo "==> Restarting queue workers and Reverb..."
php artisan queue:restart
php artisan reverb:restart

echo "==> Deployment complete!"
