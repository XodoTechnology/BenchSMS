#!/bin/bash
set -e

cd /var/www/html
mkdir -p writable/cache writable/logs writable/session \
         writable/uploads/mms writable/debugbar
chown -R www-data:www-data writable

# Run migrations as www-data so the SQLite file keeps the right owner
su www-data -s /bin/sh -c "php spark migrate --all" || true

cron
exec apache2-foreground
