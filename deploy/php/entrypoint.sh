#!/bin/sh
# Container entrypoint: make the runtime directories usable, then hand over to
# php-fpm (or to whatever command compose asks for: queue:work, reverb:start...).

set -e

APP_DIR=/var/www
MARKER="$APP_DIR/storage/.shopnest-initialized"

DIRS="
storage/app/public
storage/framework/cache/data
storage/framework/sessions
storage/framework/views
storage/logs
"

# The storage directory is a fresh Docker volume on first boot: create the
# framework subdirectories and hand them to www-data once, not on every restart.
if [ ! -f "$MARKER" ]; then
    for dir in $DIRS; do
        mkdir -p "$APP_DIR/$dir" 2>/dev/null || true
    done

    if [ "$(id -u)" = "0" ]; then
        chown -R www-data:www-data "$APP_DIR/storage" 2>/dev/null || true
        chmod -R ug+rwX "$APP_DIR/storage" 2>/dev/null || true
        : > "$MARKER" 2>/dev/null || true
    fi
fi

mkdir -p "$APP_DIR/bootstrap/cache" 2>/dev/null || true

# On every boot (not only the first): a root-run `artisan` command can leave
# root-owned files in these directories, and www-data must keep write access or
# logging/view compilation fails with a 500.
if [ "$(id -u)" = "0" ]; then
    chown -R www-data:www-data "$APP_DIR/bootstrap/cache" "$APP_DIR/storage/logs" "$APP_DIR/storage/framework" 2>/dev/null || true
    chmod -R ug+rwX "$APP_DIR/bootstrap/cache" "$APP_DIR/storage/logs" "$APP_DIR/storage/framework" 2>/dev/null || true
fi

exec "$@"
