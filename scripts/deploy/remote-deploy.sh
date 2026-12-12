#!/usr/bin/env bash
# Production deploy, run on the VPS from the repository root by
# .github/workflows/deploy.yml after the checkout is moved to the commit
# being deployed.
#
# Order: pull image -> back up database -> remember the running image ->
# maintenance mode (only when migrations are pending) -> migrate with the NEW
# image -> start the new containers -> health check. If the health check
# fails, the previous image is started again (database changes stay; the
# backup made in this run is the way back for those).
#
# Inputs (environment):
#   DEPLOY_SHA        commit being deployed (required); also the image tag
#   GHCR_USER/TOKEN   registry login (optional)
#   MONITORING_TELEGRAM_BOT_TOKEN / _CHAT_ID  synced into .env when set
set -Eeuo pipefail

COMPOSE_FILE="${COMPOSE_FILE:-docker-compose.prod.yml}"
APP_CONTAINER="${APP_CONTAINER:-aergas-prod-app}"
HEALTH_URL="${HEALTH_URL:-http://127.0.0.1:8091/up}"
HEALTH_RETRIES="${HEALTH_RETRIES:-20}"
HEALTH_INTERVAL="${HEALTH_INTERVAL:-3}"
BACKUP_DIR="${BACKUP_DIR:-backups}"
BACKUP_KEEP="${BACKUP_KEEP:-10}"
BACKUP_IMAGE="${BACKUP_IMAGE:-mysql:8.4}"
MYSQL_SOCKET_DIR="${MYSQL_SOCKET_DIR:-/var/run/mysqld}"
IMAGE_REPO="${IMAGE_REPO:-ghcr.io/fnzyyy8/fshaerclone2026}"
MYSQL_PROXY_UNIT="${MYSQL_PROXY_UNIT-mysql-docker-proxy.socket}"

: "${DEPLOY_SHA:?DEPLOY_SHA is required}"

# docker-compose.prod.yml uses ${IMAGE_TAG}; the shell value wins over .env.
export IMAGE_TAG="$DEPLOY_SHA"
LAST_BACKUP=""

compose() { docker compose -f "$COMPOSE_FILE" "$@"; }
log() { echo "==> $*"; }

# Read KEY from .env without sourcing it (values may contain shell characters).
env_value() {
    local line
    line=$(grep -E "^$1=" .env | tail -n 1 || true)
    line=${line#*=}
    line=${line%$'\r'}
    line=${line#\"}; line=${line%\"}
    line=${line#\'}; line=${line%\'}
    printf '%s' "$line"
}

# Set KEY=VALUE in .env (skipped when VALUE is empty). Rewritten with `cat >`
# so the inode stays the same: .env is bind-mounted into the containers.
upsert_env() {
    [ -n "${2:-}" ] || return 0
    local tmp
    if grep -q "^$1=" .env; then
        tmp=$(mktemp)
        K="$1" V="$2" awk 'index($0, ENVIRON["K"] "=") == 1 { print ENVIRON["K"] "=" ENVIRON["V"]; next } { print }' .env > "$tmp"
        cat "$tmp" > .env
        rm -f "$tmp"
    else
        printf '%s=%s\n' "$1" "$2" >> .env
    fi
    echo "env: $1 updated"
}

app_running() {
    [ "$(docker inspect -f '{{.State.Running}}' "$APP_CONTAINER" 2>/dev/null || echo false)" = "true" ]
}

backup_database() {
    local db user pass file
    db=$(env_value DB_DATABASE)
    user=$(env_value DB_USERNAME)
    pass=$(env_value DB_PASSWORD)
    [ -n "$db" ] && [ -n "$user" ] || { echo "DB_DATABASE/DB_USERNAME missing in .env" >&2; return 1; }

    mkdir -p "$BACKUP_DIR"
    chmod 700 "$BACKUP_DIR"
    file="$BACKUP_DIR/db-$(date +%Y%m%d-%H%M%S)-${DEPLOY_SHA:0:7}.sql.gz"
    log "Backing up database '$db' to $file"

    docker run --rm --network none \
        -v "$MYSQL_SOCKET_DIR:/var/run/mysqld" \
        -e MYSQL_PWD="$pass" \
        "$BACKUP_IMAGE" \
        mysqldump --socket=/var/run/mysqld/mysqld.sock -u "$user" \
        --single-transaction --quick --no-tablespaces "$db" \
        | gzip > "$file.part"
    mv "$file.part" "$file"
    chmod 600 "$file"
    LAST_BACKUP="$file"

    # Keep only the newest $BACKUP_KEEP backups.
    find "$BACKUP_DIR" -maxdepth 1 -name 'db-*.sql.gz' -printf '%T@ %p\n' \
        | sort -rn | tail -n +"$((BACKUP_KEEP + 1))" | cut -d' ' -f2- | xargs -r rm -f
}

has_pending_migrations() {
    local status
    # Captured first: `cmd | grep -q` can report a false negative under pipefail.
    # If the status cannot be read, assume migrations are pending (safe side).
    status=$(compose run --rm --no-deps -T app php artisan migrate:status --pending --no-ansi 2>&1) || return 0
    grep -q 'Pending' <<< "$status"
}

# Tag the image the app runs now as :rollback, so a failed deploy can return to it.
save_rollback_image() {
    local current
    current=$(docker inspect -f '{{.Image}}' "$APP_CONTAINER" 2>/dev/null) || return 1
    [ -n "$current" ] || return 1
    docker tag "$current" "$IMAGE_REPO:rollback"
    log "Previous image saved as $IMAGE_REPO:rollback"
}

rollback() {
    echo "Rolling back to the previous image." >&2
    IMAGE_TAG=rollback compose up -d --no-build --remove-orphans
    if health_check; then
        echo "Rollback is healthy. Database migrations of this deploy were NOT undone; backup: ${LAST_BACKUP:-none}" >&2
    else
        echo "Rollback is NOT healthy either. Check the server now; backup: ${LAST_BACKUP:-none}" >&2
    fi
}

# Remove older images of this app. Keeps the deployed image and :rollback;
# docker rmi (without -f) also refuses images a container still uses.
prune_old_images() {
    local keep
    keep=$(docker image inspect -f '{{.Id}}' "$IMAGE_REPO:$DEPLOY_SHA" "$IMAGE_REPO:rollback" 2>/dev/null || true)
    [ -n "$keep" ] || return 0
    docker images "$IMAGE_REPO" --no-trunc --format '{{.ID}} {{.Repository}}:{{.Tag}}' \
        | grep -vF "$keep" | awk '{print $2}' | xargs -r docker rmi > /dev/null 2>&1 || true
}

health_check() {
    local _
    for _ in $(seq 1 "$HEALTH_RETRIES"); do
        if curl -fsS -o /dev/null --max-time 5 "$HEALTH_URL"; then
            log "Health check passed ($HEALTH_URL)"
            return 0
        fi
        sleep "$HEALTH_INTERVAL"
    done
    echo "Health check failed after $HEALTH_RETRIES attempts ($HEALTH_URL)" >&2
    return 1
}

main() {
    log "Deploying ${DEPLOY_SHA}"

    # The containers reach MySQL through this host systemd socket
    # (docker-compose.prod.yml). Without it every page would fail, so stop
    # before anything changes. Set MYSQL_PROXY_UNIT= to skip the check.
    if [ -n "$MYSQL_PROXY_UNIT" ] && ! systemctl is-active --quiet "$MYSQL_PROXY_UNIT"; then
        echo "$MYSQL_PROXY_UNIT is not active: containers could not reach MySQL." >&2
        echo "Set it up first: scripts/deploy/mysql-docker-proxy/README.md" >&2
        echo "DEPLOY_FAILED ${DEPLOY_SHA}" >&2
        return 1
    fi

    upsert_env MONITORING_TELEGRAM_BOT_TOKEN "${MONITORING_TELEGRAM_BOT_TOKEN:-}"
    upsert_env MONITORING_TELEGRAM_CHAT_ID "${MONITORING_TELEGRAM_CHAT_ID:-}"

    if [ -n "${GHCR_TOKEN:-}" ]; then
        printf '%s' "$GHCR_TOKEN" | docker login ghcr.io -u "${GHCR_USER:?GHCR_USER is required with GHCR_TOKEN}" --password-stdin
    fi

    log "Pulling image $IMAGE_REPO:$IMAGE_TAG"
    compose pull app

    backup_database

    local can_rollback=false
    save_rollback_image && can_rollback=true

    local maintenance=false
    if has_pending_migrations; then
        if app_running; then
            log "Pending migrations: enabling maintenance mode"
            docker exec "$APP_CONTAINER" php artisan down --retry=15 || true
            maintenance=true
        fi
        log "Running migrations with the new image"
        if ! compose run --rm --no-deps -T app php artisan migrate --force; then
            echo "Migration failed; the previous version keeps running." >&2
            [ "$maintenance" = true ] && docker exec "$APP_CONTAINER" php artisan up || true
            return 1
        fi
    else
        log "No pending migrations"
    fi

    log "Starting new containers"
    compose up -d --no-build --remove-orphans

    # The new container has no maintenance flag, but if the image did not
    # change the old container is reused: make sure it leaves maintenance.
    [ "$maintenance" = true ] && compose exec -T app php artisan up || true

    compose exec -T app php artisan optimize:clear
    compose exec -T app php artisan schedule-monitor:sync
    compose exec -T app php artisan optimize

    if ! health_check; then
        if [ "$can_rollback" = true ]; then
            rollback
        fi
        echo "DEPLOY_FAILED ${DEPLOY_SHA}" >&2
        return 1
    fi

    # Manual `docker compose` runs on the server keep using this version.
    upsert_env IMAGE_TAG "$DEPLOY_SHA"

    prune_old_images
    docker image prune -f > /dev/null 2>&1 || true
    log "DEPLOY_SUCCESS ${DEPLOY_SHA}"
}

main "$@"
