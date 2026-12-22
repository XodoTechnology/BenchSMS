#!/bin/bash
set -e

cd /var/www/html
mkdir -p writable/cache writable/logs writable/session \
         writable/uploads/mms writable/debugbar
chown -R www-data:www-data writable

# Run migrations as www-data so the SQLite file keeps the right owner
# Failing migrations must stop the container -- running against a
# half-migrated schema is worse than a restart loop.
su www-data -s /bin/sh -c "php spark migrate --all"

cron
exec apache2-foreground
