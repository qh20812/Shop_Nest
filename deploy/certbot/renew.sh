#!/usr/bin/env bash
#
# Renewal entry point, driven by shopnest-certbot.timer (twice a day).
# Certbot only acts when the certificate is within 30 days of expiry, so this
# is cheap to run often.

set -euo pipefail

APP_DIR="${APP_DIR:-/srv/shopnest}"

cd "$APP_DIR"

certbot renew \
    --webroot \
    --webroot-path "$APP_DIR/certbot/www" \
    --config-dir "$APP_DIR/certbot/conf" \
    --work-dir "$APP_DIR/certbot/work" \
    --logs-dir "$APP_DIR/certbot/logs" \
    --quiet

# Reload is harmless when nothing was renewed; it makes the new certificate
# visible to nginx without any interruption.
if docker inspect -f '{{.State.Running}}' shopnest-edge >/dev/null 2>&1; then
    docker exec shopnest-edge nginx -s reload
fi

echo "[certbot] renewal check finished at $(date -u +%Y-%m-%dT%H:%M:%SZ)"
