# Sourced by start.sh. Only fills in values that were not set explicitly.

# Database: platforms usually expose DATABASE_URL; Laravel reads DB_URL.
if [ -z "$DB_URL" ] && [ -n "$DATABASE_URL" ]; then
    export DB_URL="$DATABASE_URL"
fi

# Public address: Railway provides the generated domain.
if [ -z "$APP_URL" ] && [ -n "$RAILWAY_PUBLIC_DOMAIN" ]; then
    export APP_URL="https://$RAILWAY_PUBLIC_DOMAIN"
fi
case "$APP_URL" in
    https://*) export SESSION_SECURE_COOKIE="${SESSION_SECURE_COOKIE:-true}" ;;
esac

# One switch for a shareable demonstration site with fictional data.
# It is never production: the demo seeder and these relaxations do not apply when APP_ENV=production is set explicitly.
if [ "$SENDIAN_DEMO_SITE" = "true" ]; then
    export APP_ENV="${SENDIAN_DEMO_ENV:-staging}"
    export SENDIAN_DEMO="${SENDIAN_DEMO:-true}"
    export SENDIAN_SEED_DEMO="${SENDIAN_SEED_DEMO:-true}"
    export SENDIAN_STAFF_REQUIRE_2FA="${SENDIAN_STAFF_REQUIRE_2FA:-false}"
fi
