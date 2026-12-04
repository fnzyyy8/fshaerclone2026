#!/usr/bin/env bash
# Tests for scripts/deploy/uptime-check.sh with a fake `curl`, so the alert,
# throttle and recovery flow can be checked without a network or a VPS.
#   bash scripts/deploy/tests/uptime-check.test.sh
set -uo pipefail

ROOT=$(cd "$(dirname "$0")/../../.." && pwd)
SCRIPT="$ROOT/scripts/deploy/uptime-check.sh"
PASS=0
FAIL=0

WORK=$(mktemp -d)
trap 'rm -rf "$WORK"' EXIT
BIN="$WORK/bin"
mkdir -p "$BIN"

# Fake curl: a Telegram call (config on stdin via -K -) is logged to $SENT and
# answers $FAKE_TG_STATUS; the uptime check answers $FAKE_SITE_STATUS.
cat > "$BIN/curl" <<'EOF'
#!/usr/bin/env bash
echo "curl $*" >> "$CALLS"
if [ "${1:-}" = "-K" ]; then
    echo "url: $(cat)" >> "$SENT"
    while [ $# -gt 0 ]; do
        [ "$1" = "--data-urlencode" ] && echo "$2" >> "$SENT"
        shift
    done
    echo "=====" >> "$SENT"
    printf '%s' "${FAKE_TG_STATUS:-200}"
    exit 0
fi
printf '%s' "${FAKE_SITE_STATUS:-200}"
[ "${FAKE_SITE_STATUS:-200}" = "000" ] && exit 28
exit 0
EOF
chmod +x "$BIN/curl"

printf 'APP_NAME=x\nMONITORING_TELEGRAM_BOT_TOKEN="123:s3cret-token"\nMONITORING_TELEGRAM_CHAT_ID=-100999\n' > "$WORK/.env"

export PATH="$BIN:$PATH" ENV_FILE="$WORK/.env" STATE_DIR="$WORK/state" CALLS="$WORK/calls" SENT="$WORK/sent" OUT="$WORK/out"
export UPTIME_URL="https://example.test/up"

reset() { rm -rf "$STATE_DIR" "$CALLS" "$SENT"; touch "$CALLS" "$SENT"; }
run() { env "$@" bash "$SCRIPT" > "$OUT" 2>&1; }
sent_count() { grep -c '^=====' "$SENT"; }

ok() { PASS=$((PASS + 1)); echo "  ok   - $1"; }
fail() { FAIL=$((FAIL + 1)); echo "  FAIL - $1"; echo "----- output"; cat "$OUT"; echo "----- sent"; cat "$SENT"; echo "-----"; }
check() { if eval "$2"; then ok "$1"; else fail "$1"; fi; }

reset
run FAKE_SITE_STATUS=200
check "healthy: nothing sent" '[ "$(sent_count)" -eq 0 ] && [ ! -s "$OUT" ]'

reset
run FAKE_SITE_STATUS=500
check "first failure: no alert yet" '[ "$(sent_count)" -eq 0 ] && grep -q "HTTP 500 (1 in a row)" "$OUT"'
run FAKE_SITE_STATUS=500
check "second failure: alert sent" '[ "$(sent_count)" -eq 1 ] && grep -q "AERGAS DOWN: https://example.test/up → HTTP 500" "$SENT"'
check "alert goes to the monitoring chat" 'grep -qx "chat_id=-100999" "$SENT" && grep -q "bot123:s3cret-token/sendMessage" "$SENT"'
check "token not in argv or output" '! grep -q "s3cret" "$CALLS" && ! grep -q "s3cret" "$OUT"'
run FAKE_SITE_STATUS=500
check "still down: throttled" '[ "$(sent_count)" -eq 1 ]'

read -r f d a < "$STATE_DIR/state"
echo "$f $d $((a - 31 * 60))" > "$STATE_DIR/state"
run FAKE_SITE_STATUS=502
check "down past REALERT_MINUTES: alert again" '[ "$(sent_count)" -eq 2 ] && grep -q "HTTP 502" "$SENT"'

run FAKE_SITE_STATUS=200
check "recovered: one recovery message" '[ "$(sent_count)" -eq 3 ] && grep -q "AERGAS kembali normal" "$SENT"'
run FAKE_SITE_STATUS=200
check "stays up: nothing more" '[ "$(sent_count)" -eq 3 ] && [ "$(cat "$STATE_DIR/state")" = "0 0 0" ]'

reset
run FAKE_SITE_STATUS=000
run FAKE_SITE_STATUS=000
check "timeout counts as down" '[ "$(sent_count)" -eq 1 ] && grep -q "tidak ada respons" "$SENT"'

reset
run FAKE_SITE_STATUS=500 FAKE_TG_STATUS=502
run FAKE_SITE_STATUS=500 FAKE_TG_STATUS=502
check "telegram failure logged without token" 'grep -q "Telegram request failed (HTTP 502)" "$OUT" && ! grep -q "s3cret" "$OUT"'
run FAKE_SITE_STATUS=500
check "telegram failure: retried next check" '[ "$(sent_count)" -eq 2 ] && grep -q "alert sent" "$OUT"'

reset
run FAKE_SITE_STATUS=200
check "healthy without prior alert: no recovery message" '[ "$(sent_count)" -eq 0 ]'

reset
run FAKE_SITE_STATUS=500 ENV_FILE="$WORK/missing.env"
run FAKE_SITE_STATUS=500 ENV_FILE="$WORK/missing.env"
check "no token: says so, sends nothing" '[ "$(sent_count)" -eq 0 ] && grep -q "MONITORING_TELEGRAM_BOT_TOKEN / MONITORING_TELEGRAM_CHAT_ID missing" "$OUT"'

reset
env bash "$SCRIPT" --test > "$OUT" 2>&1
check "--test sends a message" '[ "$(sent_count)" -eq 1 ] && grep -q "test message" "$SENT" && [ ! -e "$STATE_DIR/state" ]'

echo
echo "passed: $PASS, failed: $FAIL"
[ "$FAIL" -eq 0 ]
