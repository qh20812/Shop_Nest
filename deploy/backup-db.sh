#!/usr/bin/env bash
#
# Nightly logical backup of the production database. Runs on the VPS from
# shopnest-backup.timer (02:00 Asia/Ho_Chi_Minh) and can be run by hand:
#
#   /srv/shopnest/deploy/backup-db.sh
#
# Dumps are gzipped into /srv/shopnest/backups and pruned after 7 days.

set -euo pipefail

APP_DIR="${APP_DIR:-/srv/shopnest}"
KEEP_DAYS="${KEEP_DAYS:-7}"

cd "$APP_DIR"

if [[ ! -f .env ]]; then
    echo "[backup][ERROR] $APP_DIR/.env is missing" >&2
    exit 2
fi

# Load DB_DATABASE / DB_USERNAME / DB_PASSWORD without exporting anything else.
DB_DATABASE="$(grep -E '^DB_DATABASE=' .env | cut -d= -f2-)"
DB_USERNAME="$(grep -E '^DB_USERNAME=' .env | cut -d= -f2-)"
DB_PASSWORD="$(grep -E '^DB_PASSWORD=' .env | cut -d= -f2-)"

if [[ -z "$DB_DATABASE" || -z "$DB_USERNAME" || -z "$DB_PASSWORD" ]]; then
    echo "[backup][ERROR] DB_* variables are incomplete in .env" >&2
    exit 3
fi

OUT_DIR="$APP_DIR/backups"
mkdir -p "$OUT_DIR"
STAMP="$(date +%Y%m%d-%H%M)"
TARGET="$OUT_DIR/${DB_DATABASE}-${STAMP}.sql.gz"

echo "[backup] dumping $DB_DATABASE -> $TARGET"

docker compose -f docker-compose.prod.yml exec -T \
    -e MYSQL_PWD="$DB_PASSWORD" \
    db mysqldump \
        --single-transaction \
        --quick \
        --routines \
        --events \
        --no-tablespaces \
        --user="$DB_USERNAME" \
        "$DB_DATABASE" | gzip -9 > "$TARGET"

if [[ ! -s "$TARGET" ]]; then
    echo "[backup][ERROR] dump is empty, removing it" >&2
    rm -f "$TARGET"
    exit 4
fi

chmod 600 "$TARGET"
SIZE="$(du -h "$TARGET" | cut -f1)"

echo "[backup] ok ($SIZE); pruning dumps older than ${KEEP_DAYS} days"
find "$OUT_DIR" -type f -name '*.sql.gz' -mtime +"$KEEP_DAYS" -delete

ls -1t "$OUT_DIR"/*.sql.gz 2>/dev/null | head -5 || true
