# Outside uptime check (VPS host cron)

`scripts/deploy/uptime-check.sh` checks `https://aer.jargas-pgas.my.id/up` every
minute from the VPS **host**, outside the app containers. When the page stops
answering 200 it sends a Telegram message to the monitoring chat. It uses the
bot and chat from the app's `.env` (`MONITORING_TELEGRAM_BOT_TOKEN`,
`MONITORING_TELEGRAM_CHAT_ID`).

It does not use PHP, MySQL or Docker, so it still alerts when the in-app
monitoring cannot run. That happened on 2026-12-04: MySQL was unreachable for
about 35 minutes and no alert went out. `/up` returns 500 when the database is
unreachable.

What it sends:

- **Down alert**: after `FAIL_THRESHOLD` failed checks in a row (default 2, so
  about 2 minutes). A failed check is any non-200 answer or a timeout. While
  the site stays down the alert repeats every `REALERT_MINUTES` (default 30).
  If Telegram cannot be reached, it tries again on the next check.
- **Recovery**: one message when `/up` answers 200 again after a down alert.

State (failures in a row, down since, last alert) is kept in
`/var/tmp/aergas-uptime/state`.

## Install (once, on the VPS)

The script is part of the repository checkout at `/var/www/aergas`, so each
deploy updates it. Run these steps as the `deployer` user, which can read
`.env`.

1. Check the requirements: `bash`, `curl` and `flock` (from util-linux). Ubuntu
   and Debian include all three.

   ```sh
   command -v bash curl flock
   ```

2. Send a test message. It should show up in the monitoring Telegram chat:

   ```sh
   bash /var/www/aergas/scripts/deploy/uptime-check.sh --test
   ```

3. Add the cron entry with `crontab -e`:

   ```cron
   * * * * * /bin/bash /var/www/aergas/scripts/deploy/uptime-check.sh 2>&1 | /usr/bin/logger -t aergas-uptime
   ```

   Read the log with `journalctl -t aergas-uptime` (or
   `grep aergas-uptime /var/log/syslog`). A healthy check writes nothing to
   the log.

4. Optional: check a failure without taking the site down. Point the script
   at a URL that fails and use a temporary state directory:

   ```sh
   UPTIME_URL=https://aer.jargas-pgas.my.id/does-not-exist STATE_DIR=/tmp/uptime-test FAIL_THRESHOLD=1 \
     bash /var/www/aergas/scripts/deploy/uptime-check.sh
   rm -rf /tmp/uptime-test
   ```

   That URL returns 404, so the script sends a real down alert. The real
   state in `/var/tmp/aergas-uptime` is not touched.

## Settings

Set these in the cron line, for example
`REALERT_MINUTES=60 /bin/bash .../uptime-check.sh`.

| Variable          | Default                              | Meaning                                  |
| ----------------- | ------------------------------------ | ---------------------------------------- |
| `UPTIME_URL`      | `https://aer.jargas-pgas.my.id/up`   | Page to check                            |
| `ENV_FILE`        | `<repo>/.env`                        | Where the bot token and chat id are read |
| `STATE_DIR`       | `/var/tmp/aergas-uptime`             | State and lock file                      |
| `FAIL_THRESHOLD`  | `2`                                  | Failed checks in a row before alerting   |
| `REALERT_MINUTES` | `30`                                 | Minutes between repeat alerts while down |
| `TIMEOUT_SECONDS` | `15`                                 | Timeout for each check                   |

## Limits

This check runs on the same VPS as the app. If the whole VPS goes down or loses
its network, nothing alerts. To cover that, add a check from somewhere else,
such as a free external uptime monitor pointed at the same `/up` URL.
