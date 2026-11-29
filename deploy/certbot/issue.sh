#!/usr/bin/env bash
#
# Issue the real Let's Encrypt certificate once (task in Phase 2 / manual run).
#
#   DOMAIN=shopnest.id.vn ACME_EMAIL=you@example.com ./deploy/certbot/issue.sh
#
# Prerequisites: DNS A record points to this VPS and the edge container is up
# (it serves /.well-known/acme-challenge from /srv/shopnest/certbot/www).

set -euo pipefail

DOMAIN="${DOMAIN:-shopnest.id.vn}"
ACME_EMAIL="${ACME_EMAIL:?set ACME_EMAIL to your address}"
APP_DIR="${APP_DIR:-/srv/shopnest}"

cd "$APP_DIR"

certbot certonly \
    --webroot \
    --webroot-path "$APP_DIR/certbot/www" \
    --config-dir "$APP_DIR/certbot/conf" \
    --work-dir "$APP_DIR/certbot/work" \
    --logs-dir "$APP_DIR/certbot/logs" \
    --domains "$DOMAIN" \
    --email "$ACME_EMAIL" \
    --agree-tos \
    --no-eff-email \
    --non-interactive

docker exec shopnest-edge nginx -s reload
echo "[certbot] certificate for $DOMAIN issued and nginx reloaded"
