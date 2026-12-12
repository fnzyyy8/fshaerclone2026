#!/usr/bin/env bash
# Daily database backup, run by cron on the VPS HOST (not in a container).
#
# 1. mysqldump over the host MySQL socket, gzip, into $BACKUP_DIR (mode 600).
#    The newest $KEEP backups are kept.
# 2. An encrypted copy (gpg, AES256, passphrase file) goes to the monitoring
#    Telegram chat (MONITORING_TELEGRAM_BOT_TOKEN / _CHAT_ID in .env), so a
#    copy exists off the VPS. The plain dump never leaves the server.
# 3. Any failure sends a Telegram message and exits 1. The local backup is
#    kept even when the off-VPS copy fails.
#
# Why: before this, backups were only made by deploys and kept on the VPS.
#
# Install, restore and key handling: scripts/deploy/DB-BACKUP.md
#
# Settings (environment, all optional):
#   ENV_FILE          .env with DB and Telegram settings  (<repo root>/.env)
#   TELEGRAM_ENV_FILE .env with the Telegram settings      ($ENV_FILE)
#   LABEL             app name in Telegram messages      (AERGAS)
#   BACKUP_DIR        where daily backups are kept       (<repo root>/backups/daily)
#   KEEP              how many daily backups to keep     (14)
#   PASSPHRASE_FILE   gpg passphrase for the off-VPS copy ($HOME/.config/aergas-backup/passphrase)
#   MYSQL_SOCKET      MySQL socket on the host           (/var/run/mysqld/mysqld.sock)
#   MAX_UPLOAD_BYTES  largest copy sent to Telegram      (47185920 = 45 MB; the Bot API limit is 50 MB)
#   TELEGRAM_API      Bot API base, for testing          (https://api.telegram.org)
#
# Usage: db-backup.sh             make a backup (what cron does)
#        db-backup.sh --init-key  create the passphrase file if it is missing
set -Euo pipefail
umask 077

SCRIPT_DIR=$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)
ENV_FILE="${ENV_FILE:-$SCRIPT_DIR/../../.env}"
# Another app's database can be backed up with its own ENV_FILE while the
# alerts and copies still go to the monitoring chat set in this .env.
TELEGRAM_ENV_FILE="${TELEGRAM_ENV_FILE:-$ENV_FILE}"
LABEL="${LABEL:-AERGAS}"
BACKUP_DIR="${BACKUP_DIR:-$SCRIPT_DIR/../../backups/daily}"
KEEP="${KEEP:-14}"
PASSPHRASE_FILE="${PASSPHRASE_FILE:-$HOME/.config/aergas-backup/passphrase}"
MYSQL_SOCKET="${MYSQL_SOCKET:-/var/run/mysqld/mysqld.sock}"
MAX_UPLOAD_BYTES="${MAX_UPLOAD_BYTES:-47185920}"
TELEGRAM_API="${TELEGRAM_API:-https://api.telegram.org}"

log() { echo "[$(date '+%Y-%m-%d %H:%M:%S')] $*"; }

# Read KEY from a .env (default $ENV_FILE) without sourcing it (values may
# contain shell characters).
env_value() {
    local line
    line=$(grep -E "^$1=" "${2:-$ENV_FILE}" 2>/dev/null | tail -n 1 || true)
    line=${line#*=}
    line=${line%$'\r'}
    line=${line#\"}; line=${line%\"}
    line=${line#\'}; line=${line%\'}
    printf '%s' "$line"
}

TOKEN=$(env_value MONITORING_TELEGRAM_BOT_TOKEN "$TELEGRAM_ENV_FILE")
[ -n "$TOKEN" ] || TOKEN=$(env_value TELEGRAM_BOT_TOKEN "$TELEGRAM_ENV_FILE")
CHAT_ID=$(env_value MONITORING_TELEGRAM_CHAT_ID "$TELEGRAM_ENV_FILE")

# POST to the Bot API. The URL holds the token: it goes through a curl config
# on stdin so it never shows up in `ps` or in this script's output.
telegram() {
    local method=$1 status
    shift
    if [ -z "$TOKEN" ] || [ -z "$CHAT_ID" ]; then
        log "Telegram not configured in $TELEGRAM_ENV_FILE"
        return 1
    fi
    status=$(printf 'url = "%s/bot%s/%s"\n' "$TELEGRAM_API" "$TOKEN" "$method" \
        | curl -K - -sS -o /dev/null -w '%{http_code}' --max-time 120 "$@" || true)
    if [ "$status" != "200" ]; then
        log "Telegram $method failed (HTTP ${status:-none})"
        return 1
    fi
}

alert() {
    log "FAILED: $1"
    telegram sendMessage --data-urlencode "chat_id=$CHAT_ID" \
        --data-urlencode "text=🚨 $LABEL backup database gagal ($(hostname)): $1" || true
    exit 1
}

if [ "${1:-}" = "--init-key" ]; then
    if [ -s "$PASSPHRASE_FILE" ]; then
        log "passphrase file already exists: $PASSPHRASE_FILE (not changed)"
        exit 0
    fi
    mkdir -p "$(dirname "$PASSPHRASE_FILE")"
    chmod 700 "$(dirname "$PASSPHRASE_FILE")"
    openssl rand -base64 36 | tr -d '\n' > "$PASSPHRASE_FILE"
    chmod 600 "$PASSPHRASE_FILE"
    log "passphrase created: $PASSPHRASE_FILE. Copy it to a password manager now (see DB-BACKUP.md)."
    exit 0
fi

mkdir -p "$BACKUP_DIR"
chmod 700 "$BACKUP_DIR"

# One backup at a time.
exec 9>"$BACKUP_DIR/.lock"
flock -n 9 || { log "another backup is still running, skipped"; exit 0; }

db=$(env_value DB_DATABASE)
user=$(env_value DB_USERNAME)
pass=$(env_value DB_PASSWORD)
[ -n "$db" ] && [ -n "$user" ] || alert "DB_DATABASE/DB_USERNAME tidak ada di $ENV_FILE"

name="db-daily-$(date +%Y%m%d-%H%M%S).sql.gz"
file="$BACKUP_DIR/$name"

# 1. Local backup
if ! MYSQL_PWD="$pass" mysqldump --socket="$MYSQL_SOCKET" -u "$user" \
        --single-transaction --quick --no-tablespaces --routines --triggers "$db" \
        | gzip > "$file.part"; then
    rm -f "$file.part"
    alert "mysqldump gagal untuk database '$db'"
fi
if ! gzip -t "$file.part" 2>/dev/null; then
    rm -f "$file.part"
    alert "file backup rusak (gzip -t gagal)"
fi
mv "$file.part" "$file"
chmod 600 "$file"
size=$(wc -c < "$file" | tr -d ' ')
log "backup saved: $file ($size bytes)"

# Keep only the newest $KEEP daily backups.
ls -1t "$BACKUP_DIR"/db-daily-*.sql.gz 2>/dev/null | tail -n +"$((KEEP + 1))" | xargs -r rm -f

# 2. Encrypted off-VPS copy
[ -s "$PASSPHRASE_FILE" ] \
    || alert "backup lokal OK ($name), tapi file passphrase $PASSPHRASE_FILE tidak ada: salinan di luar VPS tidak dibuat"

encrypted="$BACKUP_DIR/.$name.gpg"
trap 'rm -f "$encrypted"' EXIT
if ! gpg --batch --yes --quiet --pinentry-mode loopback --passphrase-file "$PASSPHRASE_FILE" \
        --symmetric --cipher-algo AES256 --output "$encrypted" "$file"; then
    alert "backup lokal OK ($name), tapi enkripsi gpg gagal"
fi

enc_size=$(wc -c < "$encrypted" | tr -d ' ')
if [ "$enc_size" -gt "$MAX_UPLOAD_BYTES" ]; then
    alert "backup lokal OK ($name), tapi terlalu besar untuk Telegram ($enc_size bytes): butuh tujuan off-VPS lain"
fi

sha=$(sha256sum "$file" | cut -d' ' -f1)
caption="💾 $LABEL backup $(TZ=Asia/Jakarta date '+%d %b %Y %H:%M WIB')
$db, $size bytes (gzip), terenkripsi gpg AES256
sha256 (sebelum enkripsi): ${sha:0:16}…"

telegram sendDocument \
    --form-string "chat_id=$CHAT_ID" \
    --form-string "caption=$caption" \
    -F "document=@$encrypted;filename=$name.gpg" \
    || alert "backup lokal OK ($name), tapi upload ke Telegram gagal"

log "off-VPS copy sent to Telegram ($enc_size bytes)"
