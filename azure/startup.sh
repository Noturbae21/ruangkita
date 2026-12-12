#!/bin/bash
set -e

APP_DIR="/home/site/wwwroot"
NGINX_CUSTOM="${APP_DIR}/azure/nginx/default"

echo "[RuangKita Azure Startup] Preparing writable directories..."
mkdir -p \
    "${APP_DIR}/storage/framework/cache/data" \
    "${APP_DIR}/storage/framework/sessions" \
    "${APP_DIR}/storage/framework/views" \
    "${APP_DIR}/storage/logs" \
    "${APP_DIR}/bootstrap/cache"

chmod -R 775 "${APP_DIR}/storage" "${APP_DIR}/bootstrap/cache" || true

if [ -f "${NGINX_CUSTOM}" ]; then
    echo "[RuangKita Azure Startup] Applying custom Nginx config (root -> public/)..."
    cp "${NGINX_CUSTOM}" /etc/nginx/sites-available/default
    service nginx reload || nginx -s reload || true
else
    echo "[RuangKita Azure Startup] WARNING: ${NGINX_CUSTOM} not found!"
fi

cd "${APP_DIR}"

# Clear cached config so Azure App Settings are always read directly
php artisan config:clear || true
php artisan route:clear || true
php artisan view:clear || true

# Optional: run migrations/seeders automatically when enabled in App Settings
if [ "${RUN_MIGRATIONS}" = "true" ]; then
    echo "[RuangKita Azure Startup] Running database migrations..."
    php artisan migrate --force
fi

if [ "${RUN_SEEDER}" = "true" ]; then
    echo "[RuangKita Azure Startup] Running database seeder..."
    php artisan db:seed --force
fi

echo "[RuangKita Azure Startup] Done."
