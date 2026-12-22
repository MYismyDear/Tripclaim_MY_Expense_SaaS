#!/usr/bin/env bash
set -euo pipefail

mkdir -p /var/www/html/storage/receipts /var/www/html/storage/exports /var/www/html/storage/logs
chown -R www-data:www-data /var/www/html/storage
chmod -R 750 /var/www/html/storage

echo "[TripClaim MY] Initializing database schema and reference seed if needed..."
php /var/www/html/database/migrate.php init

exec "$@"
