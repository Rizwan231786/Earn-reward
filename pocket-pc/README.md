# POCKET PC — *Your Computer in Your Pocket.*

Pocket PC gives Android users a **real, licensed Windows cloud computer** streamed to their phone.
No simulation: the desktop is a genuine Windows VM in a cloud provider, delivered over Apache Guacamole (FreeRDP).

* Architecture: [`PROJECT_ARCHITECTURE.md`](PROJECT_ARCHITECTURE.md)
* Roadmap & status: [`DEVELOPMENT_ROADMAP.md`](DEVELOPMENT_ROADMAP.md)
* Licensing prerequisites: [`docs/LICENSING.md`](docs/LICENSING.md)
* Phase reports: [`docs/PHASE_REPORTS.md`](docs/PHASE_REPORTS.md)
* **Windows VPS host (first host, no cloud API): [`docs/VPS_SETUP.md`](docs/VPS_SETUP.md)**
* Production deployment: [`docs/DEPLOYMENT.md`](docs/DEPLOYMENT.md) · Security: [`docs/SECURITY.md`](docs/SECURITY.md)

## Current status (Phases 1–7 complete)

| Area | State |
|---|---|
| Backend auth (Argon2id, JWT, refresh rotation + reuse detection, lockout, rate limits, audit) | Working, 20 tests on real PostgreSQL + Redis |
| PostgreSQL schema (19 tables) + Alembic migration | Working (upgrade/downgrade/`alembic check` verified) |
| Account, usage, PC-status, support and admin APIs (RBAC, audit) | Working, 38 backend tests total |
| Admin panel (`admin-panel/`) | Working; Playwright E2E in `tests/e2e/` |
| Flutter app: auth, dashboard, My PC, usage, plans, profile, settings, support, notifications | Working, 14 tests, `flutter analyze` clean |
| Docker Compose (postgres, redis, api, worker, guacd, nginx) | Config validated; image build not verified in CI sandbox (Docker Hub rate limit) |
| Cloud PC provisioning (START / STOP / RESTART, queue, metering, quotas) | Working with the labelled dev provider (67 backend tests + real Celery E2E). Azure adapter tested against a fake ARM; needs your Azure subscription — see [`docs/AZURE_SETUP.md`](docs/AZURE_SETUP.md) |
| File manager + "Pocket PC" drive inside Windows (RDP drive redirection) | Working: 23 backend file tests; real E2E phone→PC→phone through guacd 1.5.5 |
| Google Play subscriptions, cost monitoring & budget alerts, metrics, unused-machine cleanup | Working: tested against a fake Google API; real purchases need Play Console setup — see [`docs/GOOGLE_PLAY_BILLING.md`](docs/GOOGLE_PLAY_BILLING.md) |
| Remote desktop streaming (guacd + WebSocket tunnel + Android desktop view) | Working: real-browser E2E streams a real RDP session (keyboard, clipboard both ways) — see `docs/e2e-desktop-stream.png` |

## Run the backend locally

```bash
cd backend
python3 -m venv .venv && .venv/bin/pip install -r requirements-dev.txt
cp ../.env.example .env   # set DATABASE_URL, REDIS_URL, JWT_SECRET, CREDENTIALS_ENCRYPTION_KEYS
.venv/bin/alembic upgrade head
.venv/bin/python -m app.cli seed-plans
.venv/bin/uvicorn app.main:app --reload
# tests (needs a pocketpc_test database and Redis):
.venv/bin/pytest -q
```

Create the first administrator (password read from a prompt, never from argv):

```bash
.venv/bin/python -m app.cli create-admin --email you@yourdomain.com --role superadmin
```

Run the worker (needed for START/STOP) in another terminal:

```bash
.venv/bin/celery -A app.workers.celery_app worker -B --loglevel=INFO
```

With `CLOUD_PROVIDER=dev` (default outside production) START PC runs the full state machine against the
**development provider**, which never pretends to be Windows: instances are flagged `is_simulated` and the app
shows a red "not a real Windows PC" banner.

### Testing the desktop stream locally without Azure

Point the development provider at an RDP host you own and run guacd:

```bash
guacd -b 127.0.0.1 -l 4822 -f &          # apt install guacd (or the guacamole/guacd image)
export DEV_RDP_HOST=<rdp host> DEV_RDP_USERNAME=<user> DEV_RDP_PASSWORD=<pass> RDP_SECURITY=any GUACD_HOST=127.0.0.1
# start API + worker, START PC for a user, then:
API=http://localhost:8000 USER_TOKEN=<access token> node tests/e2e/desktop_stream.e2e.js
```

The E2E in this repo was run against **xrdp** (a Linux RDP server) purely to exercise the real streaming path;
production machines are Windows Server VMs on Azure.

## Run everything with Docker

```bash
cp .env.example .env    # fill in all required values
docker compose up -d --build
```

Put TLS certificates in `infrastructure/nginx/certs/` (see README there).

## Android app

Requires Flutter 3.50+ and the Android SDK.

```bash
cd android
flutter pub get
flutter test
flutter run --dart-define=API_BASE_URL=http://10.0.2.2:8000           # emulator → local backend
flutter build apk --release --dart-define=API_BASE_URL=https://api.yourdomain.com
flutter build appbundle --release --dart-define=API_BASE_URL=https://api.yourdomain.com
```

Release builds refuse non-HTTPS API URLs. For a Play-uploadable AAB create `android/android/key.properties`
(`storeFile`, `storePassword`, `keyAlias`, `keyPassword`); it is git-ignored.

## API (Phase 1)

| Method | Path | |
|---|---|---|
| GET | `/health`, `/ready` | liveness; readiness checks PostgreSQL + Redis |
| POST | `/api/v1/auth/register` | creates user, profile, FREE subscription |
| POST | `/api/v1/auth/login` | returns access + refresh token |
| POST | `/api/v1/auth/refresh` | rotates refresh token; reuse revokes the family |
| POST | `/api/v1/auth/logout`, `/logout-all` | |
| POST | `/api/v1/auth/password-reset/request`, `/confirm` | emailed 6-digit code |
| POST | `/api/v1/me/delete` | permanent account deletion (password required) |
| GET | `/api/v1/me` | |
| PATCH | `/api/v1/me/profile` | |
| POST | `/api/v1/me/password` | revokes all sessions |
| PUT/GET | `/api/v1/me/devices` | device capabilities → recommended stream mode |
| GET | `/api/v1/plans` | public plan catalogue (configurable in DB) |

| GET | `/api/v1/me/subscription`, `/me/usage`, `/me/usage/daily`, `/me/sessions` | plan, allowance, history |
| GET/POST | `/api/v1/me/notifications`, `/me/notifications/{id}/read`, `/read-all` | |
| GET/POST | `/api/v1/me/support` | support tickets |
| GET | `/api/v1/pc/status` | dashboard state; never invents a machine |
| POST | `/api/v1/pc/start`, `/pc/stop`, `/pc/restart` | queue / stop / restart the user's cloud PC (202, async) |
| POST | `/api/v1/agent/heartbeat` | Windows guest agent (per-VM token) |
| GET/PUT/DELETE | `/api/v1/files`, `/files/content`, `/files/folder`, `/files/move`, `/files/transfers` | user's Pocket PC Files (quota-enforced, Range downloads) |
| GET | `/api/v1/billing/account-id` | id passed to Play as obfuscatedAccountId |
| POST | `/api/v1/billing/google-play/verify` | verify a purchase token with Google and apply the plan |
| POST | `/api/v1/billing/google-play/rtdn?token=` | Pub/Sub push for Play real-time notifications |
| GET | `/api/v1/pc/metrics` | latest CPU/RAM/disk sample from the user's PC |
| POST | `/api/v1/desktop/token` | one-time (60 s) remote desktop token for the user's ready PC |
| WS | `/api/v1/desktop/tunnel?token=` | Guacamole tunnel (subprotocol `guacamole`) to guacd → RDP |
| * | `/api/v1/admin/*` | stats, users, instances, sessions, plans, settings, provider-credentials, reports/usage, support, audit (role-protected) |

Interactive docs at `/docs` outside production.

## Admin panel

Served by Nginx at `/admin/`. In development the API can serve it too: set `ADMIN_PANEL_DIR=../admin-panel`
and open `http://localhost:8000/admin/`. Roles: `support`, `finance`, `admin`, `superadmin`.

E2E test (needs a running backend with an admin and a normal user):

```bash
ADMIN_URL=http://localhost:8000/admin/ ADMIN_EMAIL=… ADMIN_PASSWORD=… USER_EMAIL=… USER_PASSWORD=… \
  node tests/e2e/admin_panel.e2e.js
```
