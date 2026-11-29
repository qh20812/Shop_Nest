#!/usr/bin/env bash
#
# Create a throw-away self-signed certificate so nginx can start BEFORE the
# real Let's Encrypt certificate exists. Without it the edge container would
# crash on boot ("cannot load certificate") and the ACME webroot challenge
# could never be served.
#
# Overwritten by ./issue.sh on the first successful issuance.

set -euo pipefail

DOMAIN="${DOMAIN:-shopnest.id.vn}"
CONF_DIR="${CONF_DIR:-/srv/shopnest/certbot/conf}"
LIVE_DIR="$CONF_DIR/live/$DOMAIN"

if [[ -f "$LIVE_DIR/fullchain.pem" ]]; then
    echo "[certbot] certificate already present, nothing to bootstrap"
    exit 0
fi

mkdir -p "$LIVE_DIR"

openssl req -x509 -nodes -newkey rsa:2048 -days 1 \
    -subj "/CN=$DOMAIN" \
    -keyout "$LIVE_DIR/privkey.pem" \
    -out "$LIVE_DIR/fullchain.pem"

echo "[certbot] temporary self-signed certificate created for $DOMAIN"
