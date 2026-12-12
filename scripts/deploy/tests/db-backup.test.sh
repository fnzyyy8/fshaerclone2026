#!/usr/bin/env bash
# Tests for scripts/deploy/db-backup.sh with fake `mysqldump`, `gpg` and
# `curl`, so the backup, retention, off-VPS copy and failure alerts can be
# checked without MySQL, a key or a network.
#   bash scripts/deploy/tests/db-backup.test.sh
set -uo pipefail

ROOT=$(cd "$(dirname "$0")/../../.." && pwd)
SCRIPT="$ROOT/scripts/deploy/db-backup.sh"
PASS=0
FAIL=0

WORK=$(mktemp -d)
trap 'rm -rf "$WORK"' EXIT
BIN="$WORK/bin"
mkdir -p "$BIN"

# Fake mysqldump: prints a small dump, or fails when FAKE_DUMP_FAIL=1.
# Records the password it received so the test can check it is passed via
# MYSQL_PWD and not on the command line.
cat > "$BIN/mysqldump" <<'EOF'
#!/usr/bin/env bash
echo "mysqldump $* pwd=${MYSQL_PWD:-}" >> "$CALLS"
[ "${FAKE_DUMP_FAIL:-0}" = "1" ] && { echo "mysqldump: Got error: 2002" >&2; exit 2; }
echo "-- MySQL dump"
echo "INSERT INTO users VALUES (1,'secret-customer-row');"
EOF

# Fake gpg: "encrypts" by prefixing ENC: and base64 so the plain text is not
# readable in the uploaded file; fails when FAKE_GPG_FAIL=1.
cat > "$BIN/gpg" <<'EOF'
#!/usr/bin/env bash
echo "gpg $*" >> "$CALLS"
[ "${FAKE_GPG_FAIL:-0}" = "1" ] && exit 2
out=""; in=""
while [ $# -gt 0 ]; do
    case "$1" in
        --output) out=$2; shift ;;
        --passphrase-file) shift ;;
        --*) ;;
        *) in=$1 ;;
    esac
    shift
done
{ echo "ENC:"; base64 < "$in"; } > "$out"
EOF

# Fake curl: Telegram calls (config on stdin via -K -) are logged to $SENT
# with their form fields, and answer $FAKE_TG_STATUS. An uploaded document
# is copied to $UPLOADED so the test can inspect it.
cat > "$BIN/curl" <<'EOF'
#!/usr/bin/env bash
echo "url: $(cat)" >> "$SENT"
while [ $# -gt 0 ]; do
    case "$1" in
        --data-urlencode|--form-string) echo "$2" >> "$SENT"; shift ;;
        -F)
            echo "$2" >> "$SENT"
            f=${2#document=@}; f=${f%%;*}
            [ -f "$f" ] && cp "$f" "$UPLOADED"
            shift ;;
    esac
    shift
done
echo "=====" >> "$SENT"
printf '%s' "${FAKE_TG_STATUS:-200}"
EOF
chmod +x "$BIN"/*

cat > "$WORK/.env" <<'EOF'
APP_NAME=x
DB_DATABASE=aergas_prod
DB_USERNAME=aergas
DB_PASSWORD="p@ss w0rd"
MONITORING_TELEGRAM_BOT_TOKEN="123:s3cret-token"
MONITORING_TELEGRAM_CHAT_ID=555
EOF

export PATH="$BIN:$PATH" ENV_FILE="$WORK/.env" BACKUP_DIR="$WORK/backups" \
    PASSPHRASE_FILE="$WORK/key/passphrase" CALLS="$WORK/calls" SENT="$WORK/sent" \
    UPLOADED="$WORK/uploaded" OUT="$WORK/out"

reset() {
    rm -rf "$BACKUP_DIR" "$CALLS" "$SENT" "$UPLOADED" "$WORK/key"
    touch "$CALLS" "$SENT"
    mkdir -p "$WORK/key"
    printf 'test-passphrase' > "$PASSPHRASE_FILE"
}
# run [VAR=value ...] [-- script args]
run() {
    local vars=()
    while [ $# -gt 0 ] && [ "$1" != "--" ]; do vars+=("$1"); shift; done
    [ "${1:-}" = "--" ] && shift
    env "${vars[@]}" bash "$SCRIPT" "$@" > "$OUT" 2>&1
    echo $? > "$WORK/rc"
}
rc() { cat "$WORK/rc"; }
backups() { ls -1 "$BACKUP_DIR"/db-daily-*.sql.gz 2>/dev/null | wc -l | tr -d ' '; }
sent_count() { grep -c '^=====' "$SENT"; }

ok() { PASS=$((PASS + 1)); echo "  ok   - $1"; }
fail() { FAIL=$((FAIL + 1)); echo "  FAIL - $1"; echo "----- output"; cat "$OUT"; echo "----- sent"; cat "$SENT"; echo "-----"; }
check() { if eval "$2"; then ok "$1"; else fail "$1"; fi; }

# --- success -------------------------------------------------------------
reset
run
f=$(ls "$BACKUP_DIR"/db-daily-*.sql.gz 2>/dev/null | head -1)
check "success: exit 0" '[ "$(rc)" -eq 0 ]'
check "success: one gzip backup, valid, mode 600" '[ "$(backups)" -eq 1 ] && gzip -t "$f" && [ "$(stat -c %a "$f")" = "600" ]'
check "success: dump content is in the backup" 'gzip -dc "$f" | grep -q "secret-customer-row"'
check "success: password passed via MYSQL_PWD, not argv" 'grep -q "pwd=p@ss w0rd" "$CALLS" && ! grep -q -- "-pp@ss" "$CALLS"'
check "success: one Telegram upload to the monitoring chat" '[ "$(sent_count)" -eq 1 ] && grep -q "bot123:s3cret-token/sendDocument" "$SENT" && grep -qx "chat_id=555" "$SENT"'
check "success: uploaded file is the encrypted copy, not the dump" 'grep -q "^ENC:" "$UPLOADED" && ! grep -q "secret-customer-row" "$UPLOADED" && grep -q "filename=db-daily-.*\.sql\.gz\.gpg" "$SENT"'
check "success: gpg used AES256 with the passphrase file" 'grep -q -- "--cipher-algo AES256" "$CALLS" && grep -q -- "--passphrase-file $PASSPHRASE_FILE" "$CALLS"'
check "success: no encrypted temp file left" '[ -z "$(ls -A "$BACKUP_DIR" | grep "\.gpg$")" ]'
check "success: token not printed" '! grep -q "s3cret-token" "$OUT"'

# --- retention -----------------------------------------------------------
reset
mkdir -p "$BACKUP_DIR"
for d in 01 02 03 04 05; do
    echo x | gzip > "$BACKUP_DIR/db-daily-202601${d}-010000.sql.gz"
    touch -d "2026-01-$d" "$BACKUP_DIR/db-daily-202601${d}-010000.sql.gz"
done
run KEEP=3
check "retention: keeps the newest KEEP backups" '[ "$(backups)" -eq 3 ] && [ ! -f "$BACKUP_DIR/db-daily-20260101-010000.sql.gz" ] && [ -f "$BACKUP_DIR/db-daily-20260105-010000.sql.gz" ]'

# --- failures ------------------------------------------------------------
reset
run FAKE_DUMP_FAIL=1
check "dump fails: exit 1, alert sent, no partial file" '[ "$(rc)" -eq 1 ] && grep -q "mysqldump gagal" "$SENT" && [ "$(backups)" -eq 0 ] && [ -z "$(ls "$BACKUP_DIR" | grep part)" ]'

reset
rm -f "$PASSPHRASE_FILE"
run
check "no passphrase: local backup kept, alert, exit 1" '[ "$(rc)" -eq 1 ] && [ "$(backups)" -eq 1 ] && grep -q "file passphrase" "$SENT" && ! grep -q sendDocument "$SENT"'

reset
run FAKE_GPG_FAIL=1
check "gpg fails: local backup kept, alert, nothing uploaded" '[ "$(rc)" -eq 1 ] && [ "$(backups)" -eq 1 ] && grep -q "enkripsi gpg gagal" "$SENT" && [ ! -f "$UPLOADED" ]'

reset
run MAX_UPLOAD_BYTES=10
check "too large: local backup kept, alert, nothing uploaded" '[ "$(rc)" -eq 1 ] && [ "$(backups)" -eq 1 ] && grep -q "terlalu besar" "$SENT" && [ ! -f "$UPLOADED" ]'

reset
run FAKE_TG_STATUS=400
check "upload fails: exit 1, local backup kept" '[ "$(rc)" -eq 1 ] && [ "$(backups)" -eq 1 ] && grep -q "upload ke Telegram gagal" "$OUT"'

reset
sed -i '/^DB_DATABASE=/d' "$ENV_FILE"
run
check "missing DB settings: exit 1, alert" '[ "$(rc)" -eq 1 ] && grep -q "DB_DATABASE/DB_USERNAME" "$SENT"'
echo 'DB_DATABASE=aergas_prod' >> "$ENV_FILE"

# --- another app's database, Telegram from the aergas .env ---------------
# The other .env has its own (business) Telegram chat: it must not be used.
cat > "$WORK/jargas.env" <<'EOF'
DB_DATABASE=jargas_database
DB_USERNAME=jargas
DB_PASSWORD=j4rgas
TELEGRAM_BOT_TOKEN="999:other-bot"
TELEGRAM_CHAT_ID=777
EOF
reset
run ENV_FILE="$WORK/jargas.env" TELEGRAM_ENV_FILE="$WORK/.env" LABEL=JARGAS
check "other app: dumps its own database" '[ "$(rc)" -eq 0 ] && grep -q "jargas_database pwd=j4rgas" "$CALLS"'
check "other app: copy goes to the monitoring chat" 'grep -q "bot123:s3cret-token/sendDocument" "$SENT" && grep -qx "chat_id=555" "$SENT" && ! grep -q "other-bot" "$SENT"'
check "other app: caption names the app and database" 'grep -q "JARGAS backup" "$SENT" && grep -q "^jargas_database," "$SENT"'

reset
run ENV_FILE="$WORK/jargas.env" TELEGRAM_ENV_FILE="$WORK/.env" LABEL=JARGAS FAKE_DUMP_FAIL=1
check "other app: alert names the app" '[ "$(rc)" -eq 1 ] && grep -q "JARGAS backup database gagal" "$SENT"'

# --- --init-key ----------------------------------------------------------
reset
rm -rf "$WORK/key"
run -- --init-key
check "init-key: creates a 600 passphrase file and does not print it" '[ "$(rc)" -eq 0 ] && [ -s "$PASSPHRASE_FILE" ] && [ "$(stat -c %a "$PASSPHRASE_FILE")" = "600" ] && ! grep -qF "$(cat "$PASSPHRASE_FILE")" "$OUT"'
before=$(cat "$PASSPHRASE_FILE")
run -- --init-key
check "init-key: never overwrites an existing passphrase" '[ "$(cat "$PASSPHRASE_FILE")" = "$before" ] && grep -q "not changed" "$OUT"'

echo
echo "passed: $PASS, failed: $FAIL"
[ "$FAIL" -eq 0 ]
