#!/usr/bin/env bash
# Outside uptime check for production, run by cron on the VPS HOST (not in a
# container) every minute. It needs nothing from the app: no PHP, no MySQL,
# no Docker. When /up stops answering 200 it sends a Telegram message with the
# bot and chat from the app's .env (MONITORING_TELEGRAM_BOT_TOKEN /
# MONITORING_TELEGRAM_CHAT_ID), repeats it every REALERT_MINUTES while the site
# stays down, and sends one "back up" message when it recovers.
#
# Why: on 2026-12-04 MySQL was unreachable for ~35 minutes and the in-app
# alerts never fired. /up now returns 500 when the database is unreachable.
#
# Install and test: scripts/deploy/UPTIME-CHECK.md
#
# Settings (environment, all optional):
#   UPTIME_URL         page to check            (https://aer.jargas-pgas.my.id/up)
#   ENV_FILE           .env with the bot token  (<repo root>/.env)
#   STATE_DIR          where state is kept      (/var/tmp/aergas-uptime)
#   FAIL_THRESHOLD     failed checks in a row before alerting (2)
#   REALERT_MINUTES    minutes between repeat alerts while down (30)
#   TIMEOUT_SECONDS    curl timeout per check   (15)
#   TELEGRAM_API       Bot API base, for testing (https://api.telegram.org)
#
# Usage: uptime-check.sh          run one check (what cron does)
#        uptime-check.sh --test   send a test message and exit
set -Euo pipefail

SCRIPT_DIR=$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)
UPTIME_URL="${UPTIME_URL:-https://aer.jargas-pgas.my.id/up}"
ENV_FILE="${ENV_FILE:-$SCRIPT_DIR/../../.env}"
STATE_DIR="${STATE_DIR:-/var/tmp/aergas-uptime}"
FAIL_THRESHOLD="${FAIL_THRESHOLD:-2}"
REALERT_MINUTES="${REALERT_MINUTES:-30}"
TIMEOUT_SECONDS="${TIMEOUT_SECONDS:-15}"
TELEGRAM_API="${TELEGRAM_API:-https://api.telegram.org}"
STATE_FILE="$STATE_DIR/state"

log() { echo "[$(date '+%Y-%m-%d %H:%M:%S')] $*"; }

# Read KEY from .env without sourcing it (values may contain shell characters).
env_value() {
    local line
    line=$(grep -E "^$1=" "$ENV_FILE" 2>/dev/null | tail -n 1 || true)
    line=${line#*=}
    line=${line%$'\r'}
    line=${line#\"}; line=${line%\"}
    line=${line#\'}; line=${line%\'}
    printf '%s' "$line"
}

send_telegram() {
    local token chat_id status
    token=$(env_value MONITORING_TELEGRAM_BOT_TOKEN)
    [ -n "$token" ] || token=$(env_value TELEGRAM_BOT_TOKEN)
    chat_id=$(env_value MONITORING_TELEGRAM_CHAT_ID)

    if [ -z "$token" ] || [ -z "$chat_id" ]; then
        log "not sent: MONITORING_TELEGRAM_BOT_TOKEN / MONITORING_TELEGRAM_CHAT_ID missing in $ENV_FILE"
        return 1
    fi

    # The URL holds the token: pass it through a curl config on stdin so it
    # never shows up in `ps` or in this script's output.
    status=$(printf 'url = "%s/bot%s/sendMessage"\n' "$TELEGRAM_API" "$token" \
        | curl -K - -sS -o /dev/null -w '%{http_code}' --max-time 15 \
            --data-urlencode "chat_id=$chat_id" \
            --data-urlencode "text=$1" \
            --data-urlencode "disable_web_page_preview=true" || true)

    if [ "$status" != "200" ]; then
        log "Telegram request failed (HTTP ${status:-none})"
        return 1
    fi
}

now() { date +%s; }
stamp() { TZ=Asia/Jakarta date -d "@$1" '+%d %b %Y %H:%M WIB'; }

if [ "${1:-}" = "--test" ]; then
    send_telegram "🧪 AERGAS uptime check: test message from $(hostname) for $UPTIME_URL" && log "test message sent"
    exit $?
fi

mkdir -p "$STATE_DIR"

# One check at a time, even if a slow one overlaps the next cron minute.
exec 9>"$STATE_DIR/lock"
flock -n 9 || { log "previous check still running, skipped"; exit 0; }

# State: failures in a row, when the failure started, when we last alerted.
fails=0; down_since=0; last_alert=0
if [ -f "$STATE_FILE" ]; then
    read -r fails down_since last_alert < "$STATE_FILE" || true
fi
fails=${fails:-0}; down_since=${down_since:-0}; last_alert=${last_alert:-0}

code=$(curl -sS -o /dev/null -w '%{http_code}' --max-time "$TIMEOUT_SECONDS" "$UPTIME_URL" 2>/dev/null || true)
code=${code:-000}

if [ "$code" = "200" ]; then
    if [ "$last_alert" -gt 0 ]; then
        minutes=$(( ($(now) - down_since) / 60 ))
        send_telegram "✅ AERGAS kembali normal: $UPTIME_URL menjawab 200 lagi ($(stamp "$(now)")), down sekitar $minutes menit." \
            && log "recovery sent" || true
    fi
    echo "0 0 0" > "$STATE_FILE"
    exit 0
fi

fails=$((fails + 1))
[ "$down_since" -gt 0 ] || down_since=$(now)
log "check failed: HTTP $code ($fails in a row)"

if [ "$fails" -ge "$FAIL_THRESHOLD" ] && [ $(( $(now) - last_alert )) -ge $(( REALERT_MINUTES * 60 )) ]; then
    detail="HTTP $code"
    [ "$code" = "000" ] && detail="tidak ada respons (timeout/koneksi gagal)"
    if send_telegram "🚨 AERGAS DOWN: $UPTIME_URL → $detail
Sejak $(stamp "$down_since"), $fails pengecekan gagal berturut-turut.
Cek dari $(hostname) (cron host, di luar container)."; then
        last_alert=$(now)
        log "alert sent"
    fi
fi

echo "$fails $down_since $last_alert" > "$STATE_FILE"
