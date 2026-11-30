# Sourced by start.sh.
#
# Zero-configuration demo mode: when no external database is configured, run a
# small PostgreSQL server inside this container, generate and remember an
# application key, and switch the demo site on. Intended for a shareable
# demonstration only. Data lives under storage/app (mount a volume there to
# keep it between deployments; without one the demo is rebuilt on each deploy).
#
# A real deployment sets DATABASE_URL (or DB_URL) and never enters this mode.

sendian_embedded_demo() {
    PGBIN="$(ls -d /usr/lib/postgresql/*/bin 2>/dev/null | sort -V | tail -1)"
    if [ -z "$PGBIN" ]; then
        echo "No database configured and no embedded PostgreSQL available. Set DATABASE_URL." >&2
        exit 1
    fi
    PGDATA="${SENDIAN_EMBEDDED_PGDATA:-/var/www/html/storage/app/pgdata}"
    PGPORT_LOCAL="${SENDIAN_EMBEDDED_PGPORT:-5432}"
    echo "==> No DATABASE_URL: starting the self-contained demo (embedded PostgreSQL, fictional data)."

    mkdir -p "$PGDATA"
    chown -R postgres:postgres "$PGDATA"
    chmod 700 "$PGDATA"
    if [ ! -s "$PGDATA/PG_VERSION" ]; then
        su -s /bin/sh postgres -c "$PGBIN/initdb -D '$PGDATA' --auth=trust --encoding=UTF8 --locale=C.UTF-8" >/dev/null
    fi
    rm -f "$PGDATA/postmaster.pid"
    su -s /bin/sh postgres -c "$PGBIN/pg_ctl -D '$PGDATA' -w -t 60 -l /tmp/embedded-postgres.log \
        -o '-c listen_addresses=127.0.0.1 -c port=$PGPORT_LOCAL -c shared_buffers=32MB -c max_connections=40 -c unix_socket_directories=/tmp' start" >/dev/null
    psql_admin() { "$PGBIN/psql" -h 127.0.0.1 -p "$PGPORT_LOCAL" -U postgres -d postgres -Atq -c "$1"; }
    [ "$(psql_admin "SELECT 1 FROM pg_roles WHERE rolname = 'sendian'")" = "1" ] || psql_admin "CREATE ROLE sendian LOGIN"
    [ "$(psql_admin "SELECT 1 FROM pg_database WHERE datname = 'sendian'")" = "1" ] || psql_admin "CREATE DATABASE sendian OWNER sendian"

    # These always win in this mode, even over leftover local-development values.
    unset DB_URL DATABASE_URL
    export DB_CONNECTION=pgsql DB_HOST=127.0.0.1 DB_PORT="$PGPORT_LOCAL" DB_DATABASE=sendian DB_USERNAME=sendian DB_PASSWORD=
    export APP_DEBUG=false LOG_CHANNEL=stderr SENDIAN_DEMO_SITE=true SENDIAN_DEMO_ENV=staging
    export SESSION_DRIVER=database CACHE_STORE=database QUEUE_CONNECTION=database MAIL_MAILER=log
    case "$APP_URL" in http://localhost*|http://127.0.0.1*) unset APP_URL ;; esac

    # Application key: generated once and remembered next to the data.
    KEYFILE="${SENDIAN_EMBEDDED_KEYFILE:-/var/www/html/storage/app/private/.app_key}"
    if [ -z "$APP_KEY" ]; then
        if [ ! -s "$KEYFILE" ]; then
            mkdir -p "$(dirname "$KEYFILE")"
            echo "base64:$(head -c 32 /dev/urandom | base64)" > "$KEYFILE"
            chmod 600 "$KEYFILE"
        fi
        APP_KEY="$(cat "$KEYFILE")"
        export APP_KEY
    fi
}

case "$DB_HOST" in ''|127.0.0.1|localhost) _sendian_local_db=1 ;; *) _sendian_local_db=0 ;; esac
if [ -z "$DB_URL" ] && [ -z "$DATABASE_URL" ] && [ "$_sendian_local_db" = "1" ]; then
    sendian_embedded_demo
fi
