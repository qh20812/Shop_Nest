# Deploy runbook (VPS `162.4.176.62`)

Everything here runs on the server. GitHub Actions only copies these files and
calls `deploy/deploy.sh`.

## Layout on the VPS

```
/srv/shopnest
├── .env                      # real secrets, chmod 600, never in git
├── .deployed_image           # image tag currently live (rollback pointer)
├── docker-compose.prod.yml
├── deploy/                   # synced from the repository
├── certbot/
│   ├── conf/                 # Let's Encrypt state (live/<domain>/...)
│   └── www/                  # ACME webroot served by the edge container
├── releases/
│   ├── <sha>/public/         # static files extracted from the image
│   └── current -> <sha>      # what the edge container serves
└── storage/                  # uploads + logs, chown 33:33
```

## One-time provisioning

```bash
# 1. Base host
adduser --disabled-password --gecos "" deploy   # optional non-root user
apt-get update && apt-get upgrade -y
apt-get install -y git rsync ufw curl certbot openssl
fallocate -l 2G /swapfile && chmod 600 /swapfile && mkswap /swapfile && swapon /swapfile
echo '/swapfile none swap sw 0 0' >> /etc/fstab

# 2. Docker
curl -fsSL https://get.docker.com | sh

# 3. Firewall: only SSH (24700), HTTP and HTTPS
ufw default deny incoming
ufw default allow outgoing
ufw allow 24700/tcp comment 'ssh'
ufw allow 80/tcp
ufw allow 443/tcp
ufw enable

# 4. Directories
mkdir -p /srv/shopnest/{releases,certbot/www,storage,deploy}
chown -R 33:33 /srv/shopnest/storage

# 5. Environment
cp deploy/.env.prod.example /srv/shopnest/.env
chmod 600 /srv/shopnest/.env
php -r "echo 'base64:'.base64_encode(random_bytes(32)).PHP_EOL;"   # APP_KEY
openssl rand -base64 24 | tr -d '/+=' | cut -c1-24                 # DB_PASSWORD
openssl rand -base64 32 | tr -d '/+=' | cut -c1-28                 # DB_ROOT_PASSWORD
# fill APP_KEY, DB_PASSWORD, DB_ROOT_PASSWORD, REVERB_* in /srv/shopnest/.env

# 6. systemd units
cp deploy/systemd/shopnest.service        /etc/systemd/system/
cp deploy/systemd/shopnest-certbot.service /etc/systemd/system/
cp deploy/systemd/shopnest-certbot.timer   /etc/systemd/system/
cp deploy/systemd/shopnest-backup.service  /etc/systemd/system/
cp deploy/systemd/shopnest-backup.timer    /etc/systemd/system/
chmod +x deploy/backup-db.sh deploy/deploy.sh deploy/certbot/*.sh
systemctl daemon-reload
systemctl enable --now shopnest-certbot.timer
systemctl enable --now shopnest-backup.timer
```

## Backups

`deploy/backup-db.sh` (driven by `shopnest-backup.timer` at 02:00) runs
`mysqldump --single-transaction` inside the `db` container, gzips the dump into
`/srv/shopnest/backups/<database>-<timestamp>.sql.gz`, keeps 7 days and fails
loudly when the dump comes out empty. Restore:

```bash
gunzip -c /srv/shopnest/backups/shopnest-YYYYmmdd-HHMM.sql.gz \
  | docker compose -f docker-compose.prod.yml exec -T db \
      mysql -u root -p"$DB_ROOT_PASSWORD" shopnest
```

## First certificate

`edge.conf` loads `live/shopnest.id.vn/{fullchain,privkey}.pem`, so the
self-signed placeholder has to exist before the container starts:

```bash
bash /srv/shopnest/deploy/certbot/bootstrap.sh          # 1-day throwaway cert
cd /srv/shopnest && docker compose -f docker-compose.prod.yml up -d edge
DOMAIN=shopnest.id.vn ACME_EMAIL=you@example.com bash /srv/shopnest/deploy/certbot/issue.sh
```

Renewal: `shopnest-certbot.timer` runs `deploy/certbot/renew.sh` twice a day and
reloads nginx only when a certificate was actually renewed.

## First deploy

The CD workflow on `main` does it. Manually:

```bash
cd /srv/shopnest
docker login ghcr.io -u <github-user> --password-stdin   # only for a private package
./deploy/deploy.sh ghcr.io/qh20812/shopnest:<sha>
```

## What `deploy.sh` guarantees

1. locks (one deploy at a time),
2. pulls the image and extracts its `public/` into `releases/<sha>/`,
3. flips the `releases/current` symlink (atomic),
4. `docker compose up -d`,
5. `artisan migrate --force` + `storage:link` + `optimize`,
6. polls `https://shopnest.id.vn/health` until it answers `"status": "ok"`,
7. rolls back to the previous image and release directory if it never does,
8. keeps the last 5 releases and prunes images older than 7 days.

## Health and metrics

| Endpoint | Exposure |
|---|---|
| `GET /health`, `GET /api/health` | public (200 = ready, 503 = degraded) |
| `GET /metrics` | private only — edge nginx answers 403, app rejects proxied calls |
| `GET /up` | Laravel's built-in liveness route |

## Useful commands

```bash
cd /srv/shopnest
docker compose -f docker-compose.prod.yml ps
docker compose -f docker-compose.prod.yml logs -f app
docker compose -f docker-compose.prod.yml exec app php artisan about
docker exec shopnest-edge nginx -t
certbot certificates --config-dir /srv/shopnest/certbot/conf
```

Manual container operations must use the image that is actually deployed —
`.env` keeps `APP_IMAGE=…:latest`, which is not present on the server:

```bash
export APP_IMAGE="$(cat /srv/shopnest/.deployed_image)"
docker compose -f docker-compose.prod.yml up -d --force-recreate app queue scheduler reverb
```

Each deploy writes `/srv/shopnest/logs/deploy-<timestamp>.log` with the elapsed
seconds per phase (pull, up -d, migrate, health), so a slow deploy can be
diagnosed from the server without the GitHub Actions log.
