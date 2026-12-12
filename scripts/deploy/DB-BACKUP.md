# Daily database backup (VPS host cron)

`scripts/deploy/db-backup.sh` backs up the production database every day from
the VPS **host**:

1. `mysqldump` over the host MySQL socket, gzipped, into
   `/var/www/aergas/backups/daily/` (mode 600). The newest 14 are kept.
2. An **encrypted** copy (gpg, AES256) is sent to the monitoring Telegram chat
   (`MONITORING_TELEGRAM_BOT_TOKEN` / `MONITORING_TELEGRAM_CHAT_ID` in `.env`,
   a private chat with the bot), so a copy exists if the VPS is lost. The
   plain dump never leaves the server.
3. If anything fails, a "🚨 AERGAS backup database gagal" message is sent to
   the same chat. The local backup is kept even when the off-VPS copy fails.

Deploys still make their own backup before migrating (`backups/db-*.sql.gz`,
newest 10, see `remote-deploy.sh`). The daily backups live in `backups/daily/`
and do not interfere with those.

## The passphrase

The off-VPS copy can only be opened with the passphrase in
`~deployer/.config/aergas-backup/passphrase`. **If the VPS is lost, that file
is lost too.** Keep a copy in a password manager. Without it the Telegram
copies cannot be opened.

Show it once to copy it (run this yourself on the VPS):

```sh
cat ~/.config/aergas-backup/passphrase; echo
```

`db-backup.sh --init-key` creates the file if it is missing and never
overwrites an existing one. If you replace the passphrase, older copies still
need the old one.

## Install (once, on the VPS, as `deployer`)

1. Requirements: `mysqldump`, `gzip`, `gpg`, `openssl`, `curl`, `flock`
   (all on Ubuntu 24.04 with MySQL installed).

   ```sh
   command -v mysqldump gzip gpg openssl curl flock
   ```

2. Create the passphrase and copy it to a password manager (see above):

   ```sh
   bash /var/www/aergas/scripts/deploy/db-backup.sh --init-key
   ```

3. Run one backup by hand. A file should appear in `backups/daily/` and an
   encrypted `.gpg` file in the Telegram chat:

   ```sh
   bash /var/www/aergas/scripts/deploy/db-backup.sh
   ```

4. Add the cron entry with `crontab -e` (02:30 WIB, a quiet time; the VPS
   clock is WIB):

   ```cron
   30 2 * * * /bin/bash /var/www/aergas/scripts/deploy/db-backup.sh 2>&1 | /usr/bin/logger -t aergas-backup
   ```

   Read the log with `journalctl -t aergas-backup`.

## The jargas database (dashboard-jargas)

The same script backs up `jargas_database` (app.jargas-pgas.my.id). It reads
the database settings from the jargas `.env` and the Telegram settings from the
aergas `.env`, so the copy goes to the same monitoring chat and not to the
jargas business chat (`TELEGRAM_CHAT_ID` in the jargas `.env`). It uses the same
passphrase. Cron entry, 15 minutes after the aergas backup:

```cron
45 2 * * * ENV_FILE=/var/www/dashboard-jargas/.env TELEGRAM_ENV_FILE=/var/www/aergas/.env BACKUP_DIR=/var/www/aergas/backups/jargas-daily LABEL=JARGAS /bin/bash /var/www/aergas/scripts/deploy/db-backup.sh 2>&1 | /usr/bin/logger -t jargas-backup
```

Backups go to `backups/jargas-daily/`. Read the log with
`journalctl -t jargas-backup`. Restore as below, into `jargas_database`.

## Restore

From a local backup:

```sh
gunzip -c backups/daily/db-daily-YYYYMMDD-HHMMSS.sql.gz | mysql -u <user> -p <database>
```

From a Telegram copy, download the `.gpg` file, then:

```sh
gpg --batch --pinentry-mode loopback --passphrase-file passphrase.txt \
    --decrypt db-daily-YYYYMMDD-HHMMSS.sql.gz.gpg > db.sql.gz
gunzip -c db.sql.gz | mysql -u <user> -p <database>
```

Restore into an empty or test database first if you are unsure. Restoring
over production replaces its data.

## Settings

Set these in the cron line, for example `KEEP=30 /bin/bash .../db-backup.sh`.

| Variable           | Default                                 | Meaning                                  |
| ------------------ | --------------------------------------- | ---------------------------------------- |
| `KEEP`             | `14`                                    | Daily backups kept on the VPS            |
| `BACKUP_DIR`       | `<repo>/backups/daily`                  | Where local backups go                   |
| `PASSPHRASE_FILE`  | `~/.config/aergas-backup/passphrase`    | gpg passphrase for the off-VPS copy      |
| `ENV_FILE`         | `<repo>/.env`                           | DB and Telegram settings                 |
| `MYSQL_SOCKET`     | `/var/run/mysqld/mysqld.sock`           | MySQL socket on the host                 |
| `MAX_UPLOAD_BYTES` | `47185920` (45 MB)                      | Largest copy sent to Telegram (limit 50 MB) |

When the database outgrows the Telegram limit, the script alerts every day
and only the local backup is made. Move the off-VPS copy to object storage
(S3, R2, B2) then.
