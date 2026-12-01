# Production deployment

Single-region topology (scale the API/worker horizontally later; guacd scales per host):

```
Internet ──443──▶ Linux gateway host (Azure VM in the "gateway" subnet, docker compose)
                    nginx ─▶ api (FastAPI) ─▶ postgres, redis
                             worker (Celery + beat)
                             guacd ──3389 (private VNet)──▶ user Windows VMs ("vms" subnet, no public IPs)
```

## 1. Prerequisites
* Licensing in place (docs/LICENSING.md) — Windows Server + RDS SALs via SPLA.
* Azure network + service principal (docs/AZURE_SETUP.md). Gateway host: e.g. Standard_D4s_v5, Ubuntu 24.04, in the
  gateway subnet, with a public IP allowing only 80/443 (and SSH from your IP).
* DNS `api.yourdomain.com` → gateway public IP.
* SMTP account for password-reset email; Google Play setup (docs/GOOGLE_PLAY_BILLING.md).

## 2. Install
```bash
sudo apt-get install -y docker.io docker-compose-v2 certbot
git clone <repo> && cd <repo>/pocket-pc
cp .env.example .env && chmod 600 .env
# fill: ENVIRONMENT=production, POSTGRES_PASSWORD, JWT_SECRET, CREDENTIALS_ENCRYPTION_KEYS, CORS_ORIGINS,
#       CLOUD_PROVIDER=azure, LICENSING_ACKNOWLEDGED=true (only when true), AGENT_API_BASE_URL=https://api.yourdomain.com,
#       GATEWAY_CIDR, SMTP_*, PLAY_RTDN_SECRET
sudo certbot certonly --standalone -d api.yourdomain.com
sudo cp /etc/letsencrypt/live/api.yourdomain.com/{fullchain,privkey}.pem infrastructure/nginx/certs/
docker compose up -d --build
docker compose exec api python -m app.cli create-admin --email you@yourdomain.com --role superadmin
curl -fsS https://api.yourdomain.com/ready
```
The API refuses to start in production with the development cloud provider, `DEBUG=true`, a short `JWT_SECRET` or a
missing encryption key. `/docs` and `/openapi.json` are disabled in production.

## 3. Configure in the admin panel (`https://api.yourdomain.com/admin/`)
1. Cloud provider → add & **Validate** the Azure credential; add the Google Play credential.
2. Plans → set prices, Azure VM sizes and Play product ids.
3. Settings → `monthly_budget_usd`, `auto_pause_on_budget`, `disk_cost_per_gb_month`, `support_email`, then
   `provisioning_enabled` = on.
4. Run one START → desktop → STOP yourself and check Cloud spend shows a price for it.

## 4. Operations
| Task | How |
|---|---|
| Health | `GET /ready` (DB + Redis) every minute from your monitor; alert on non-200 |
| Logs | `docker compose logs -f api worker guacd` (configure the Docker log driver with rotation) |
| Backups | `infrastructure/scripts/backup.sh` nightly via cron, copied off-host; test a restore monthly |
| Certificates | `certbot renew` + copy + `docker compose restart nginx` (cron) |
| Upgrades | `git pull && docker compose up -d --build` — migrations run on API start (`RUN_MIGRATIONS=1`) |
| Key rotation | add a new Fernet key first in `CREDENTIALS_ENCRYPTION_KEYS` (comma-separated, newest first), restart; rotate `JWT_SECRET` signs everyone out |
| Incident: runaway cost | Settings → `provisioning_enabled` off; Sessions → stop active sessions |

## 5. Android release
CI (`.github/workflows/pocket-pc.yml`) builds a debug APK on every push. For Play releases set repository
variable `POCKETPC_API_BASE_URL=https://api.yourdomain.com` and secrets `ANDROID_UPLOAD_KEYSTORE_BASE64`,
`ANDROID_UPLOAD_STORE_PASSWORD`, `ANDROID_UPLOAD_KEY_ALIAS`, `ANDROID_UPLOAD_KEY_PASSWORD`; CI then also builds a
signed release APK and AAB (artifact `pocket-pc-android`). Create the upload key once:
```bash
keytool -genkey -v -keystore upload-keystore.jks -keyalg RSA -keysize 4096 -validity 10000 -alias upload
base64 -w0 upload-keystore.jks   # -> ANDROID_UPLOAD_KEYSTORE_BASE64
```
Play Console listing requirements this app already meets: in-app account deletion (Profile → Delete account),
Play Billing for digital subscriptions, no cleartext traffic in release. You must still provide a privacy policy URL,
a web page for account-deletion requests, and the Data safety form.
