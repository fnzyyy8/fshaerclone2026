#!/usr/bin/env bash
# Tests for scripts/deploy/remote-deploy.sh with fake `docker` and `curl`
# commands, so the deploy flow can be checked without a VPS.
#   bash scripts/deploy/tests/remote-deploy.test.sh
set -uo pipefail

ROOT=$(cd "$(dirname "$0")/../../.." && pwd)
SCRIPT="$ROOT/scripts/deploy/remote-deploy.sh"
PASS=0
FAIL=0

make_fakes() {
    local bin="$1"
    mkdir -p "$bin"

    cat > "$bin/docker" <<'EOF'
#!/usr/bin/env bash
echo "docker $* IMAGE_TAG=${IMAGE_TAG:-}" >> "$CALLS"
case "$*" in
  *"up -d"*) echo "${IMAGE_TAG:-}" > "$LIVE_TAG" ;;
  *"inspect -f {{.State.Running}}"*) echo "${FAKE_RUNNING:-true}" ;;
  *"inspect -f {{.Image}}"*) [ "${FAKE_RUNNING:-true}" = true ] && echo "sha256:previous" || exit 1 ;;
  *mysqldump*) [ -n "${FAKE_DUMP_FAIL:-}" ] && exit 2; echo "-- fake dump" ;;
  *"migrate:status --pending"*) [ -n "${FAKE_STATUS_FAIL:-}" ] && exit 1; [ -n "${FAKE_PENDING:-}" ] && echo "  2026_01_01_000000_example ... Pending" || echo "INFO  No pending migrations." ;;
  *"migrate --force"*) [ -n "${FAKE_MIGRATE_FAIL:-}" ] && exit 1 ;;
  *"compose -f docker-compose.prod.yml pull"*) [ -n "${FAKE_PULL_FAIL:-}" ] && exit 1 ;;
  # Image of the deployed tag and of :rollback (FAKE_NO_KEEP: neither can be read).
  *"image inspect -f {{.Id}}"*) [ -n "${FAKE_NO_KEEP:-}" ] && exit 1; echo "sha256:new"; echo "sha256:previous" ;;
  *"images ghcr.io/fnzyyy8/fshaerclone2026"*)
    repo=ghcr.io/fnzyyy8/fshaerclone2026
    printf '%s\n' "sha256:new $repo:abcdef1234567890" "sha256:previous $repo:rollback" \
      "sha256:previous $repo:prevsha" "sha256:old1 $repo:oldsha1" "sha256:old2 $repo:latest" ;;
esac
exit 0
EOF

    cat > "$bin/curl" <<'EOF'
#!/usr/bin/env bash
live=$(cat "$LIVE_TAG" 2>/dev/null || true)
echo "curl $* live=$live" >> "$CALLS"
# FAKE_HEALTH_FAIL: always unhealthy. FAKE_HEALTH_FAIL_TAG: unhealthy while that tag is live.
if [ -n "${FAKE_HEALTH_FAIL:-}" ]; then exit 22; fi
if [ -n "${FAKE_HEALTH_FAIL_TAG:-}" ] && [ "$live" = "$FAKE_HEALTH_FAIL_TAG" ]; then exit 22; fi
exit 0
EOF
    cat > "$bin/systemctl" <<'EOF'
#!/usr/bin/env bash
echo "systemctl $*" >> "$CALLS"
[ -n "${FAKE_PROXY_DOWN:-}" ] && exit 3
exit 0
EOF
    chmod +x "$bin/docker" "$bin/curl" "$bin/systemctl"
}

# run_case NAME EXPECTED_EXIT [VAR=VALUE ...]  -> sets $WORK, $CALLS, $OUT
run_case() {
    local name="$1" expected="$2"; shift 2
    WORK=$(mktemp -d)
    CALLS="$WORK/calls.log"
    OUT="$WORK/out.log"
    make_fakes "$WORK/bin"
    : > "$CALLS"
    printf 'APP_ENV=production\nDB_DATABASE=jars\nDB_USERNAME="jars"\nDB_PASSWORD=s3cr#t\nMONITORING_TELEGRAM_CHAT_ID=old\n' > "$WORK/.env"

    (
        cd "$WORK" && env PATH="$WORK/bin:$PATH" CALLS="$CALLS" LIVE_TAG="$WORK/live_tag" \
            DEPLOY_SHA=abcdef1234567890 HEALTH_RETRIES=2 HEALTH_INTERVAL=0 "$@" \
            bash "$SCRIPT"
    ) > "$OUT" 2>&1
    local code=$?
    CASE_NAME="$name"
    if [ "$expected" = nonzero ]; then
        if [ "$code" -eq 0 ]; then fail "exit code 0, expected a failure"; else ok "exit code $code"; fi
    elif [ "$code" -ne "$expected" ]; then
        fail "exit code $code, expected $expected"
    else
        ok "exit code $code"
    fi
}

ok() { PASS=$((PASS + 1)); echo "  ok   - $CASE_NAME: $1"; }
fail() { FAIL=$((FAIL + 1)); echo "  FAIL - $CASE_NAME: $1"; echo "----- output"; cat "$OUT"; echo "----- calls"; cat "$CALLS"; echo "-----"; }

called() { grep -qF -- "$1" "$CALLS"; }
not_called() { ! grep -qF -- "$1" "$CALLS"; }
# line number of first call containing $1 (0 if absent)
pos() { grep -nF -- "$1" "$CALLS" | head -n 1 | cut -d: -f1 || echo 0; }
before() { local a b; a=$(pos "$1"); b=$(pos "$2"); [ -n "$a" ] && [ -n "$b" ] && [ "$a" -lt "$b" ]; }

check() { if eval "$2"; then ok "$1"; else fail "$1"; fi; }

echo "remote-deploy.sh"

run_case "no pending migrations" 0
check "pulls before backup" 'before "compose -f docker-compose.prod.yml pull" "mysqldump"'
check "backup file written with sha" 'ls "$WORK"/backups/db-*-abcdef1.sql.gz >/dev/null'
check "password passed via env, not argv" 'called "MYSQL_PWD=s3cr#t" && not_called "-ps3cr#t"'
check "quoted username unwrapped" 'called "-u jars "'
check "no maintenance without migrations" 'not_called "artisan down"'
check "no migrate without pending" 'not_called "migrate --force"'
check "containers started" 'called "up -d --no-build --remove-orphans"'
check "health checked" 'called "curl -fsS"'
check "success marker" 'grep -q "DEPLOY_SUCCESS abcdef1234567890" "$OUT"'
check "image pinned to commit sha" 'called "pull app IMAGE_TAG=abcdef1234567890" && called "up -d --no-build --remove-orphans IMAGE_TAG=abcdef1234567890"'
check "previous image tagged for rollback" 'called "tag sha256:previous ghcr.io/fnzyyy8/fshaerclone2026:rollback"'
check "rollback tag saved before new containers" 'before ":rollback" "up -d --no-build"'
check "deployed sha recorded in .env" 'grep -qx "IMAGE_TAG=abcdef1234567890" "$WORK/.env"'
check "old app images removed" 'grep -E "^docker rmi .*fshaerclone2026:oldsha1" "$CALLS" | grep -q "fshaerclone2026:latest"'
check "deployed and rollback images kept" '! grep -E "^docker rmi .*fshaerclone2026:(abcdef1234567890|rollback|prevsha)( |$)" "$CALLS"'
check "old images removed only after health check" 'before "curl -fsS" "docker rmi"'

run_case "keep list unreadable" 0 FAKE_NO_KEEP=1
check "no image removed" 'not_called "docker rmi"'
check "deploy still succeeds" 'grep -q "DEPLOY_SUCCESS" "$OUT"'

run_case "pending migrations" 0 FAKE_PENDING=1
check "backup before maintenance" 'before "mysqldump" "artisan down"'
check "maintenance before migrate" 'before "artisan down" "migrate --force"'
check "migrate runs in new image (compose run)" 'called "run --rm --no-deps -T app php artisan migrate --force"'
check "migrate before new containers" 'before "migrate --force" "up -d --no-build"'
check "maintenance lifted" 'called "exec -T app php artisan up"'

run_case "migration fails" nonzero FAKE_PENDING=1 FAKE_MIGRATE_FAIL=1
check "old app leaves maintenance" 'called "docker exec aergas-prod-app php artisan up"'
check "new containers not started" 'not_called "up -d --no-build"'

run_case "backup fails" nonzero FAKE_PENDING=1 FAKE_DUMP_FAIL=1
check "stops before migrations" 'not_called "migrate --force"'
check "stops before new containers" 'not_called "up -d --no-build"'
check "no partial backup left as .sql.gz" '! ls "$WORK"/backups/*.sql.gz >/dev/null 2>&1'

check "mysql proxy checked first" 'before "systemctl is-active --quiet mysql-docker-proxy.socket" "compose -f docker-compose.prod.yml pull"'

run_case "mysql proxy not active" nonzero FAKE_PROXY_DOWN=1
check "nothing else runs" 'not_called "docker " && grep -q "DEPLOY_FAILED" "$OUT"'
check "points to the setup doc" 'grep -q "mysql-docker-proxy/README.md" "$OUT"'

run_case "pull fails" nonzero FAKE_PULL_FAIL=1
check "nothing else runs" 'not_called "mysqldump" && not_called "up -d"'

run_case "health fails, rollback healthy" nonzero FAKE_HEALTH_FAIL_TAG=abcdef1234567890
check "no success marker" '! grep -q DEPLOY_SUCCESS "$OUT"'
check "previous image started again" 'called "up -d --no-build --remove-orphans IMAGE_TAG=rollback"'
check "rollback reported healthy" 'grep -q "Rollback is healthy" "$OUT"'
check "points to the backup" 'grep -q "backup: backups/db-" "$OUT"'
check ".env keeps old version" '! grep -q "^IMAGE_TAG=" "$WORK/.env"'
check "no image removed after failed deploy" 'not_called "docker rmi"'

run_case "health fails, rollback also unhealthy" nonzero FAKE_HEALTH_FAIL=1
check "says rollback unhealthy" 'grep -q "Rollback is NOT healthy" "$OUT"'

run_case "health fails on first deploy" nonzero FAKE_HEALTH_FAIL=1 FAKE_RUNNING=false
check "no rollback without previous image" 'not_called "IMAGE_TAG=rollback"'

run_case "migration status unreadable" 0 FAKE_STATUS_FAIL=1
check "treated as pending: maintenance + migrate" 'called "artisan down" && called "migrate --force"'

run_case "first deploy, app not running" 0 FAKE_PENDING=1 FAKE_RUNNING=false
check "no maintenance on stopped app" 'not_called "artisan down"'
check "still migrates" 'called "migrate --force"'

run_case "telegram secrets synced" 0 MONITORING_TELEGRAM_CHAT_ID=new MONITORING_TELEGRAM_BOT_TOKEN=tok
check "existing key replaced" 'grep -qx "MONITORING_TELEGRAM_CHAT_ID=new" "$WORK/.env"'
check "missing key appended" 'grep -qx "MONITORING_TELEGRAM_BOT_TOKEN=tok" "$WORK/.env"'

run_case "registry login uses stdin" 0 GHCR_USER=bot GHCR_TOKEN=t0ken
check "token not in argv" 'called "login ghcr.io -u bot --password-stdin" && not_called "t0ken"'

# Retention: 12 old backups + 1 new -> keep 10.
WORK_RET=$(mktemp -d)
mkdir -p "$WORK_RET/backups"
for i in $(seq -w 1 12); do touch -d "2026-01-$i" "$WORK_RET/backups/db-202601$i-000000-old.sql.gz"; done
run_case "backup retention" 0 BACKUP_DIR="$WORK_RET/backups"
check "keeps newest 10" '[ "$(ls "$WORK_RET"/backups/db-*.sql.gz | wc -l)" -eq 10 ]'
check "newest kept" 'ls "$WORK_RET"/backups/db-*-abcdef1.sql.gz >/dev/null'
check "oldest removed" '! ls "$WORK_RET"/backups/db-20260101-* >/dev/null 2>&1'

echo
echo "passed: $PASS, failed: $FAIL"
[ "$FAIL" -eq 0 ]
