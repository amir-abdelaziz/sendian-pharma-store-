#!/bin/sh
# Container start: prepare storage, migrate, optionally seed the demo, then run
# Apache (foreground) with the queue worker and the scheduler beside it.
set -e
cd /var/www/html
export PORT="${PORT:-8080}"

# A volume mounted on storage/app arrives empty and owned by root.
mkdir -p storage/app/private storage/app/public storage/framework/cache/data storage/framework/sessions storage/framework/views storage/logs bootstrap/cache
chown -R www-data:www-data storage bootstrap/cache
as_app() { su -s /bin/sh www-data -c "$1"; }

# ---- Configuration with as little setup as possible:
#   * real deployment: set APP_KEY and DATABASE_URL (see docs/DEPLOY-RAILWAY.md);
#   * shareable demo:  set nothing — an embedded database and fictional data are used.
. /usr/local/bin/sendian-embedded-db
. /usr/local/bin/sendian-env-defaults

if [ -z "$APP_KEY" ]; then
    echo "APP_KEY is not set. Generate one with: php artisan key:generate --show" >&2
    exit 1
fi
[ -f storage/app/private/.app_key ] && chown www-data:www-data storage/app/private/.app_key

as_app "php artisan storage:link --force"
as_app "php artisan migrate --force"

# Demo data: only when asked for, only outside production, only into an empty database.
if [ "$SENDIAN_SEED_DEMO" = "true" ]; then
    as_app "php artisan sendian:seed-demo-if-empty"
fi

as_app "php artisan optimize"

# Background processes restart themselves if they exit.
( while true; do as_app "php artisan queue:work --tries=3 --max-time=3600 --sleep=3" || true; sleep 2; done ) &
( while true; do as_app "php artisan schedule:work" || true; sleep 2; done ) &

sed -i "s/^Listen .*/Listen ${PORT}/" /etc/apache2/ports.conf
exec apache2-foreground
