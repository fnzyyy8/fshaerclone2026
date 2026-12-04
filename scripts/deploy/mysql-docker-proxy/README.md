# MySQL proxy for the Docker containers (VPS host)

MySQL runs on the VPS host and listens only on `127.0.0.1`. The app
containers reach it through this proxy:

```
container --TCP--> host.docker.internal:3306 (172.17.0.1, docker0)
          --> mysql-docker-proxy (systemd-socket-proxyd)
          --> /run/mysqld/mysqld.sock --> MySQL
```

## Why

The containers used to bind-mount `/var/run/mysqld` and connect to the
socket. When MySQL restarted (for example an unattended upgrade), systemd
recreated that directory, the containers kept the old, empty one, and every
page returned 500 until the containers were recreated (2026-12-04). The
proxy opens the socket path on the host for every connection, so a MySQL
restart only drops the open connections.

Opening MySQL itself to the Docker network was not an option: the VPS has no
firewall, so `bind-address = 0.0.0.0` would put port 3306 on the internet.
The proxy listens only on docker0's private address, and MySQL sees the
connections as coming over its socket, so the users and grants stay as they
are (`aergas_prod@localhost`).

The app connects with TLS (`DB_SSL=true` in `docker-compose.prod.yml`).
Without it, MySQL 8's first login for a user after a MySQL restart
(`caching_sha2_password` full authentication) fails over plain TCP with
"MySQL server has gone away".

`remote-deploy.sh` stops a deploy before it changes anything when
`mysql-docker-proxy.socket` is not active.

## Install (once, on the VPS)

```sh
cd /var/www/aergas
sudo cp scripts/deploy/mysql-docker-proxy/mysql-docker-proxy.{socket,service} /etc/systemd/system/
sudo systemctl daemon-reload
sudo systemctl enable --now mysql-docker-proxy.socket
sudo ss -ltn | grep 172.17.0.1:3306
```

`172.17.0.1` is docker0's address and what `host.docker.internal`
(`host-gateway`) resolves to in the containers. Check it with
`docker exec aergas-prod-app getent hosts host.docker.internal`. If Docker is
ever set up with another `bip`, change `ListenStream` to match.

## Check and troubleshoot

```sh
systemctl status mysql-docker-proxy.socket mysql-docker-proxy.service
journalctl -u mysql-docker-proxy.service -n 50
```

The service starts on the first connection and stays running; the socket
unit is the one that must be enabled.

## Roll back to the socket mount

In `docker-compose.prod.yml`, remove the four `DB_*` lines under
`environment`, add `DB_SOCKET: /var/run/mysqld/mysqld.sock` back, and add the
volume `- /var/run/mysqld:/var/run/mysqld`. Deploy with
`MYSQL_PROXY_UNIT=` if the proxy is gone.
