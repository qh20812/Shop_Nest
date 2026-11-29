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

CONF_DIR="$APP_DIR/certbot/conf"

# The bootstrap step writes a throw-away self-signed certificate into
# live/<domain>/ so nginx can start before the first issuance. Certbot refuses
# to create a lineage when a real directory already exists there, so move the
# placeholder aside (nginx keeps the already-loaded cert in memory until we
# reload after the real one is written). A zero-byte renewal config left behind
# by an interrupted attempt is removed as well.
if [ -d "$CONF_DIR/live/$DOMAIN" ] && [ ! -L "$CONF_DIR/live/$DOMAIN" ]; then
    mv "$CONF_DIR/live/$DOMAIN" "$CONF_DIR/live/$DOMAIN.bootstrap.$(date +%s)"
    echo "[certbot] moved the self-signed placeholder aside"
fi

if [ -f "$CONF_DIR/renewal/$DOMAIN.conf" ] && [ ! -s "$CONF_DIR/renewal/$DOMAIN.conf" ]; then
    rm -f "$CONF_DIR/renewal/$DOMAIN.conf"
    echo "[certbot] removed an empty renewal config"
fi

certbot certonly \
    --webroot \
    --webroot-path "$APP_DIR/certbot/www" \
    --config-dir "$CONF_DIR" \
    --work-dir "$APP_DIR/certbot/work" \
    --logs-dir "$APP_DIR/certbot/logs" \
    --cert-name "$DOMAIN" \
    --domains "$DOMAIN" \
    --email "$ACME_EMAIL" \
    --agree-tos \
    --no-eff-email \
    --non-interactive

docker exec shopnest-edge nginx -s reload
echo "[certbot] certificate for $DOMAIN issued and nginx reloaded"
