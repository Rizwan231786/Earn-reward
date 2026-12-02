#!/usr/bin/env bash
# Pocket PC — native (no Docker) install on Ubuntu 24.04, e.g. inside WSL on a Windows Server VPS.
# Normally started by windows-agent/vps/Setup-PocketPCVps.ps1; can be run by hand as root:
#
#   bash install-native.sh --fqdn 203-0-113-7.sslip.io --owner-email you@gmail.com \
#        --secrets-file /mnt/c/ProgramData/PocketPC/vps-secrets.env [--licensing-acknowledged]
#
# Options
#   --fqdn NAME              public DNS name for HTTPS (Let's Encrypt). With --no-tls: used as server name only.
#   --owner-email EMAIL      the only Pocket PC user allowed to use this single Windows desktop; also the admin login
#   --secrets-file PATH      KEY=VALUE file with STATIC_HOST_USERNAME / STATIC_HOST_PASSWORD (read, then deleted)
#   --rdp-host HOST          where guacd reaches Windows RDP (default 127.0.0.1 = same machine)
#   --rdp-security MODE      nla (Windows, default) | any (non-Windows test hosts only)
#   --licensing-acknowledged set only after confirming Windows is activated/licensed for this use
#   --no-tls                 plain HTTP on port 80 (local testing only — never for real use)
#   --ref BRANCH             git branch to install (default main)
set -euo pipefail

FQDN="" OWNER="" SECRETS="" RDP_HOST=127.0.0.1 RDP_SEC=nla LIC=false TLS=1
REF=${REF:-main}
REPO=${REPO:-https://github.com/Rizwan231786/Earn-reward.git}
APP=${APP_DIR:-/opt/pocketpc}
DATA=${DATA_DIR:-/var/lib/pocketpc}
LOG=/var/log/pocketpc
while [ $# -gt 0 ]; do
  case "$1" in
    --fqdn) FQDN=$2; shift 2;;
    --owner-email) OWNER=$2; shift 2;;
    --secrets-file) SECRETS=$2; shift 2;;
    --rdp-host) RDP_HOST=$2; shift 2;;
    --rdp-security) RDP_SEC=$2; shift 2;;
    --licensing-acknowledged) LIC=true; shift;;
    --no-tls) TLS=0; shift;;
    --ref) REF=$2; shift 2;;
    *) echo "unknown option $1" >&2; exit 2;;
  esac
done
say() { printf '\n==> %s\n' "$*"; }
die() { printf '\nERROR: %s\n' "$*" >&2; exit 1; }
[ "$(id -u)" = 0 ] || die "run as root"
[ -n "$FQDN" ] || die "--fqdn is required"
[ -n "$OWNER" ] || die "--owner-email is required"

# Secrets: never passed on the command line (would show in process lists). Read once, then remove the file.
if [ -n "$SECRETS" ]; then
  [ -f "$SECRETS" ] || die "secrets file $SECRETS not found"
  # Parse KEY=VALUE literally (never execute it): Windows passwords often contain $ ` ( ) ! and similar.
  while IFS= read -r line || [ -n "$line" ]; do
    line=${line%$'\r'}
    case "$line" in ''|'#'*) continue;; esac
    key=${line%%=*}; val=${line#*=}
    case "$key" in
      STATIC_HOST_USERNAME|STATIC_HOST_PASSWORD|STATIC_HOST_LABEL|STATIC_HOST_VCPUS|STATIC_HOST_RAM_MB|STATIC_HOST_STORAGE_GB)
        printf -v "$key" '%s' "$val";;
    esac
  done < "$SECRETS"
  rm -f "$SECRETS"
fi
[ -n "${STATIC_HOST_USERNAME:-}" ] && [ -n "${STATIC_HOST_PASSWORD:-}" ] || die "STATIC_HOST_USERNAME/PASSWORD missing"

say "Packages"
export DEBIAN_FRONTEND=noninteractive
apt-get update -qq
apt-get install -y -qq git python3-venv python3-dev build-essential postgresql redis-server guacd libguac-client-rdp0t64 \
  nginx certbot openssl curl >/dev/null
mkdir -p "$LOG" "$DATA/files"

say "Source ($REF)"
if [ -d "$APP/.git" ]; then git -C "$APP" fetch -q origin "$REF" && git -C "$APP" checkout -q -B "$REF" FETCH_HEAD
else git clone -q --depth 50 -b "$REF" "$REPO" "$APP"; fi
BE="$APP/pocket-pc/backend"
python3 -m venv "$BE/.venv"
"$BE/.venv/bin/pip" install -q --upgrade pip
"$BE/.venv/bin/pip" install -q -r "$BE/requirements.txt"

say "Database"
service postgresql start >/dev/null
if [ ! -f "$BE/.env" ]; then
  DB_PASS=$(openssl rand -hex 24)
  su postgres -c "psql -q" <<SQL
DO \$\$ BEGIN
  IF NOT EXISTS (SELECT FROM pg_roles WHERE rolname = 'pocketpc') THEN CREATE ROLE pocketpc LOGIN PASSWORD '$DB_PASS';
  ELSE ALTER ROLE pocketpc PASSWORD '$DB_PASS'; END IF;
END \$\$;
SQL
  su postgres -c "psql -tAc \"SELECT 1 FROM pg_database WHERE datname='pocketpc'\"" | grep -q 1 || su postgres -c "createdb -O pocketpc pocketpc"
  SCHEME=https; [ "$TLS" = 1 ] || SCHEME=http
  umask 077
  cat > "$BE/.env" <<ENV
ENVIRONMENT=production
DATABASE_URL=postgresql+asyncpg://pocketpc:$DB_PASS@127.0.0.1:5432/pocketpc
REDIS_URL=redis://127.0.0.1:6379/0
JWT_SECRET=$(openssl rand -base64 48 | tr -d '\n')
CREDENTIALS_ENCRYPTION_KEYS=$(openssl rand -base64 32 | tr '+/' '-_' | tr -d '\n')
CLOUD_PROVIDER=static
LICENSING_ACKNOWLEDGED=$LIC
TRUSTED_PROXY_COUNT=1
GUACD_HOST=127.0.0.1
GUACD_PORT=4822
RDP_SECURITY=$RDP_SEC
FILES_ROOT=$DATA/files
GUEST_SCRIPTS_DIR=$APP/pocket-pc/windows-agent
AGENT_API_BASE_URL=$SCHEME://$FQDN
ENV
else
  sed -i "s|^LICENSING_ACKNOWLEDGED=.*|LICENSING_ACKNOWLEDGED=$LIC|" "$BE/.env"  # re-run: keep secrets, update flag
fi
chmod 600 "$BE/.env"
(cd "$BE" && .venv/bin/alembic upgrade head >/dev/null && .venv/bin/python -m app.cli seed-plans)

# The Windows account is stored Fernet-encrypted in the database (not in .env). JSON is built by Python from the
# environment so any character in the password is preserved exactly.
# (Helper variables use a PPC_ prefix so they can't be mistaken for backend STATIC_HOST_* settings.)
export PPC_HOST="$RDP_HOST" PPC_OWNER="$OWNER" PPC_USER="$STATIC_HOST_USERNAME" PPC_PASS="$STATIC_HOST_PASSWORD" \
       PPC_LABEL="${STATIC_HOST_LABEL:-Windows Server}" PPC_VCPUS="${STATIC_HOST_VCPUS:-}" \
       PPC_RAM="${STATIC_HOST_RAM_MB:-}" PPC_DISK="${STATIC_HOST_STORAGE_GB:-}"
"$BE/.venv/bin/python" - <<'PY' | (cd "$BE" && env -u PPC_PASS .venv/bin/python -m app.cli register-static-host)
import json, os
num = lambda k: int(os.environ[k]) if os.environ.get(k, "").isdigit() else None
print(json.dumps({"host": os.environ["PPC_HOST"], "port": 3389, "username": os.environ["PPC_USER"],
                  "password": os.environ["PPC_PASS"], "label": os.environ["PPC_LABEL"],
                  "owner_emails": [os.environ["PPC_OWNER"]], "vcpus": num("PPC_VCPUS"),
                  "ram_mb": num("PPC_RAM"), "storage_gb": num("PPC_DISK")}))
PY
unset PPC_PASS STATIC_HOST_PASSWORD

say "Web server"
NGX_ROOT="$APP/pocket-pc/admin-panel"
if [ "$TLS" = 1 ]; then
  if [ ! -d "/etc/letsencrypt/live/$FQDN" ]; then
    service nginx stop >/dev/null 2>&1 || true
    certbot certonly --standalone -d "$FQDN" --agree-tos --register-unsafely-without-email --non-interactive -q \
      || die "Let's Encrypt failed. Check that ports 80 and 443 are open in the VPS firewall and $FQDN points to this server."
  fi
  LISTEN="listen 443 ssl; http2 on;
    ssl_certificate /etc/letsencrypt/live/$FQDN/fullchain.pem;
    ssl_certificate_key /etc/letsencrypt/live/$FQDN/privkey.pem;
    ssl_protocols TLSv1.2 TLSv1.3;
    add_header Strict-Transport-Security \"max-age=63072000\" always;"
  REDIRECT="server { listen 80; server_name $FQDN; location /.well-known/acme-challenge/ { root /var/www/html; } location / { return 301 https://\$host\$request_uri; } }"
else
  LISTEN="listen 80;"
  REDIRECT=""
fi
cat > /etc/nginx/sites-available/pocketpc <<NGX
map \$http_upgrade \$connection_upgrade { default upgrade; '' close; }
limit_req_zone \$binary_remote_addr zone=ppc_api:10m rate=30r/s;
upstream ppc_api { server 127.0.0.1:8000; keepalive 16; }
$REDIRECT
server {
    $LISTEN
    server_name $FQDN;
    server_tokens off;
    client_max_body_size 2g;
    location /api/v1/desktop/tunnel {
        proxy_pass http://ppc_api; proxy_http_version 1.1;
        proxy_set_header Upgrade \$http_upgrade; proxy_set_header Connection \$connection_upgrade;
        proxy_set_header X-Forwarded-For \$proxy_add_x_forwarded_for; proxy_read_timeout 1h; proxy_buffering off;
    }
    location /api/ {
        limit_req zone=ppc_api burst=60 nodelay;
        proxy_pass http://ppc_api; proxy_http_version 1.1; proxy_request_buffering off;
        proxy_set_header Host \$host; proxy_set_header X-Forwarded-For \$proxy_add_x_forwarded_for;
        proxy_set_header X-Forwarded-Proto \$scheme;
    }
    location ~ ^/(health|ready)\$ { proxy_pass http://ppc_api; }
    location /admin/ {
        alias $NGX_ROOT/;
        try_files \$uri \$uri/ /admin/index.html;
        add_header Content-Security-Policy "default-src 'self'; connect-src 'self'; img-src 'self' data:; style-src 'self' 'unsafe-inline'" always;
    }
}
NGX
ln -sf /etc/nginx/sites-available/pocketpc /etc/nginx/sites-enabled/pocketpc
rm -f /etc/nginx/sites-enabled/default
nginx -t -q

say "Service launcher"
cat > "$APP/start-all.sh" <<START
#!/usr/bin/env bash
# Starts every Pocket PC service (no systemd in WSL). Kept in the foreground so the Windows task keeps WSL alive.
cd "$BE"
service postgresql start >/dev/null; service redis-server start >/dev/null
pgrep -x guacd >/dev/null || guacd -b 127.0.0.1 -l 4822 -L info >>"$LOG/guacd.log" 2>&1
pgrep -f "uvicorn app.main:app" >/dev/null || nohup .venv/bin/uvicorn app.main:app --host 127.0.0.1 --port 8000 --workers 2 \
  --proxy-headers --forwarded-allow-ips 127.0.0.1 >>"$LOG/api.log" 2>&1 &
pgrep -f "celery -A app.workers" >/dev/null || nohup .venv/bin/celery -A app.workers.celery_app worker -B --concurrency 2 \
  --loglevel INFO --schedule "$DATA/celerybeat-schedule" >>"$LOG/worker.log" 2>&1 &
service nginx start >/dev/null 2>&1 || nginx
[ "\${1:-}" = "--detach" ] && exit 0
exec sleep infinity
START
chmod +x "$APP/start-all.sh"
"$APP/start-all.sh" --detach
for i in $(seq 1 40); do curl -fsS http://127.0.0.1:8000/ready >/dev/null 2>&1 && break; sleep 2; done
curl -fsS http://127.0.0.1:8000/ready >/dev/null || die "API did not start; see $LOG/api.log"

say "Admin account and settings"
ADMIN_PASSWORD="Ppc-$(openssl rand -base64 18 | tr -dc 'A-Za-z0-9' | cut -c1-16)!"
(cd "$BE" && POCKETPC_ADMIN_PASSWORD="$ADMIN_PASSWORD" .venv/bin/python -m app.cli create-admin --email "$OWNER" --role superadmin >/dev/null)
su postgres -c "psql -q pocketpc" <<SQL
INSERT INTO system_settings(key, value, description) VALUES
  ('provisioning_enabled', 'true'::jsonb, 'Master switch'),
  ('max_concurrent_instances', '1'::jsonb, 'One Windows desktop on this VPS')
ON CONFLICT (key) DO UPDATE SET value = EXCLUDED.value;
SQL

SCHEME=https; [ "$TLS" = 1 ] || SCHEME=http
cat <<DONE

Pocket PC is running on this server.
  Server address : $SCHEME://$FQDN        <- enter this in the app (Sign in → Server) / send to Claude for the APK
  Admin panel    : $SCHEME://$FQDN/admin/
  Login (app & admin) : $OWNER
  Password       : $ADMIN_PASSWORD        <- save it now; it is not shown again
  Licensing acknowledged: $LIC
Logs: $LOG
DONE
