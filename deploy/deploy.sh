#!/usr/bin/env bash
#
# Deploy one ShopNest image on the VPS. Runs on the server (invoked by GitHub
# Actions over SSH), never on a developer machine.
#
#   ./deploy/deploy.sh ghcr.io/qh20812/shopnest:sha-abc1234
#
# Guarantees:
#   - the previous release keeps serving until the new one passes /health;
#   - a failed health check rolls the stack back to the previous image + release;
#   - at most 5 release directories and their images are kept on disk.

set -euo pipefail

IMAGE="${1:-}"
APP_DIR="${APP_DIR:-/srv/shopnest}"
COMPOSE_FILE="${COMPOSE_FILE:-docker-compose.prod.yml}"
HEALTH_URL="${HEALTH_URL:-https://shopnest.id.vn/health}"
HEALTH_RETRIES="${HEALTH_RETRIES:-20}"
HEALTH_DELAY="${HEALTH_DELAY:-3}"

if [[ -z "$IMAGE" ]]; then
    echo "usage: $0 <image:tag>" >&2
    exit 2
fi

cd "$APP_DIR"

# Every deploy keeps a timestamped log on the server so the pipeline can be
# diagnosed without downloading the GitHub Actions log.
LOG_DIR="$APP_DIR/logs"
mkdir -p "$LOG_DIR"
LOG_FILE="$LOG_DIR/deploy-$(date +%Y%m%d-%H%M%S).log"
exec > >(tee -a "$LOG_FILE") 2>&1

START_TS="$(date +%s)"

log()  { printf '[deploy +%ss] %s\n' "$(( $(date +%s) - START_TS ))" "$*"; }
fail() { printf '[deploy +%ss][ERROR] %s\n' "$(( $(date +%s) - START_TS ))" "$*" >&2; }

if [[ ! -f "$APP_DIR/.env" ]]; then
    fail "$APP_DIR/.env is missing (see deploy/.env.prod.example)"
    exit 4
fi

# One deploy at a time: two overlapping pushes would race on the symlink.
exec 9>"$APP_DIR/.deploy.lock"
if ! flock -w 600 9; then
    fail "another deploy is already running"
    exit 3
fi

TAG="${IMAGE##*:}"
RELEASE_DIR="$APP_DIR/releases/$TAG"
PREV_LINK="$(readlink -f "$APP_DIR/releases/current" 2>/dev/null || true)"
PREV_IMAGE="$(cat "$APP_DIR/.deployed_image" 2>/dev/null || true)"

log "image      : $IMAGE"
log "release dir: $RELEASE_DIR"
log "previous   : ${PREV_IMAGE:-<none>}"

compose() { docker compose -f "$COMPOSE_FILE" "$@"; }

# `releases/current` must always be a symlink. Docker creates an EMPTY DIRECTORY
# for the edge bind mount (`./releases/current/public`) when it does not exist
# yet, and `mv -T` cannot replace a directory with a symlink — that is what made
# the very first deploy abort between "stage public/" and "up -d".
point_current_to() {
    local target="$1"

    rm -rf "$APP_DIR/releases/current.tmp"
    ln -s "$target" "$APP_DIR/releases/current.tmp"

    if [[ -d "$APP_DIR/releases/current" && ! -L "$APP_DIR/releases/current" ]]; then
        rmdir "$APP_DIR/releases/current" 2>/dev/null || rm -rf "$APP_DIR/releases/current"
    fi

    mv -Tf "$APP_DIR/releases/current.tmp" "$APP_DIR/releases/current"
}

rollback() {
    log "rolling back to ${PREV_IMAGE:-<none>}"

    if [[ -n "$PREV_LINK" && -d "$PREV_LINK" ]]; then
        point_current_to "$PREV_LINK"
        compose up -d --no-deps --force-recreate edge || true
    fi

    if [[ -n "$PREV_IMAGE" ]]; then
        export APP_IMAGE="$PREV_IMAGE"
        compose up -d --remove-orphans || true
        log "rollback finished, previous image is live again"
    else
        fail "no previous image recorded; stack left in its current state"
    fi
}

on_error() {
    local exit_code=$?
    trap - ERR
    fail "deploy aborted (exit $exit_code)"

    if [[ "${STACK_TOUCHED:-0}" == "1" ]]; then
        rollback
    fi

    exit "$exit_code"
}
trap on_error ERR

# ---------------------------------------------------------------------------
# 1. Fetch the artifact built on the CI runner and stage its public/ directory
#    (the edge nginx serves /build/* and other static files straight from it).
# ---------------------------------------------------------------------------
log "pulling image"
if ! docker pull "$IMAGE" >/dev/null 2>&1; then
    if docker image inspect "$IMAGE" >/dev/null 2>&1; then
        log "pull denied/failed but the image is already present locally; continuing"
    else
        fail "cannot pull $IMAGE and it is not available locally (private GHCR needs 'docker login')"
        exit 6
    fi
fi

rm -rf "$RELEASE_DIR"
mkdir -p "$RELEASE_DIR"

log "extracting public/ from the image"
CONTAINER_ID="$(docker create "$IMAGE")"
docker cp "$CONTAINER_ID:/var/www/public" "$RELEASE_DIR/public" >/dev/null
docker rm "$CONTAINER_ID" >/dev/null

log "switching the current release"
point_current_to "$TAG"

# The edge container bind-mounts releases/current/public. Docker resolves that
# symlink when the container is created, so the container has to be recreated
# (not just restarted) for nginx to see the new release directory.
log "recreating edge against the new release"
compose up -d --no-deps --force-recreate edge

mkdir -p "$APP_DIR/storage"
chown -R 33:33 "$APP_DIR/storage" "$RELEASE_DIR/public" 2>/dev/null || true

# ---------------------------------------------------------------------------
# 2. Bring the stack up on the new image.
# ---------------------------------------------------------------------------
export APP_IMAGE="$IMAGE"
STACK_TOUCHED=1

log "starting containers"
compose up -d --remove-orphans

log "waiting for the database"
for _ in $(seq 1 30); do
    status="$(docker inspect -f '{{.State.Health.Status}}' shopnest-db 2>/dev/null || echo starting)"
    [[ "$status" == "healthy" ]] && break
    sleep 2
done

log "waiting for the app container"
app_state=""
for _ in $(seq 1 20); do
    app_state="$(docker inspect -f '{{.State.Status}}' shopnest-app 2>/dev/null || echo missing)"
    [[ "$app_state" == "running" ]] && break
    sleep 2
done

if [[ "$app_state" != "running" ]]; then
    fail "app container is '$app_state' (expected running); recent logs:"
    docker logs --tail 40 shopnest-app 2>&1 || true
    exit 5
fi

# ---------------------------------------------------------------------------
# 3. Release tasks: migrations + caches inside the new app container.
# ---------------------------------------------------------------------------
log "running migrations"
compose exec -T app php artisan migrate --force

log "wiring storage and warming caches"
compose exec -T app php artisan storage:link --force || true
compose exec -T app php artisan optimize

# `compose exec` runs as root, so every file those commands create (compiled
# views, config/route caches, storage/logs/laravel.log) ends up owned by root.
# The PHP-FPM workers run as www-data: a root-owned log file makes Monolog throw
# and turns any admin request into a 500, so hand the runtime directories back.
log "restoring runtime ownership to www-data"
compose exec -T app sh -c 'chown -R www-data:www-data storage bootstrap/cache && chmod -R ug+rwX storage bootstrap/cache'

# ---------------------------------------------------------------------------
# 4. Health gate. Anything but 200 rolls back.
# ---------------------------------------------------------------------------
log "health check: $HEALTH_URL"
healthy=0
for attempt in $(seq 1 "$HEALTH_RETRIES"); do
    body="$(curl -fsS --max-time 10 "$HEALTH_URL" 2>/dev/null || true)"
    if [[ "$body" == *'"status":"ok"'* || "$body" == *'"status": "ok"'* ]]; then
        healthy=1
        break
    fi
    log "attempt $attempt/$HEALTH_RETRIES failed, retrying in ${HEALTH_DELAY}s"
    sleep "$HEALTH_DELAY"
done

if [[ "$healthy" != "1" ]]; then
    fail "health check never became healthy"
    rollback
    exit 1
fi

# ---------------------------------------------------------------------------
# 5. Record the release and clean up.
# ---------------------------------------------------------------------------
printf '%s\n' "$IMAGE" > "$APP_DIR/.deployed_image"
printf '%s\n' "$(date -u +%Y-%m-%dT%H:%M:%SZ)" > "$APP_DIR/.deployed_at"

# On reboot systemd replays this file so `docker compose up -d` starts the exact
# image that was deployed (not whatever ":latest" points at by then).
printf 'APP_IMAGE=%s\n' "$IMAGE" > "$APP_DIR/.deploy.env"
chmod 600 "$APP_DIR/.deploy.env"

log "keeping the 5 most recent releases"
ls -1dt "$APP_DIR"/releases/*/ 2>/dev/null | grep -v '/current' | tail -n +6 | xargs -r rm -rf

log "keeping the 20 most recent deploy logs"
ls -1t "$LOG_DIR"/deploy-*.log 2>/dev/null | tail -n +21 | xargs -r rm -f

docker image prune -f --filter "until=168h" >/dev/null 2>&1 || true

log "deployed $IMAGE successfully"
