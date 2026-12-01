# POCKET PC — *Your Computer in Your Pocket.*

Pocket PC gives Android users a **real, licensed Windows cloud computer** streamed to their phone.
No simulation: the desktop is a genuine Windows VM in a cloud provider, delivered over Apache Guacamole (FreeRDP).

* Architecture: [`PROJECT_ARCHITECTURE.md`](PROJECT_ARCHITECTURE.md)
* Roadmap & status: [`DEVELOPMENT_ROADMAP.md`](DEVELOPMENT_ROADMAP.md)
* Licensing prerequisites: [`docs/LICENSING.md`](docs/LICENSING.md)
* Phase reports: [`docs/PHASE_REPORTS.md`](docs/PHASE_REPORTS.md)

## Current status (Phases 1–3 complete)

| Area | State |
|---|---|
| Backend auth (Argon2id, JWT, refresh rotation + reuse detection, lockout, rate limits, audit) | Working, 20 tests on real PostgreSQL + Redis |
| PostgreSQL schema (19 tables) + Alembic migration | Working (upgrade/downgrade/`alembic check` verified) |
| Account, usage, PC-status, support and admin APIs (RBAC, audit) | Working, 38 backend tests total |
| Admin panel (`admin-panel/`) | Working; Playwright E2E in `tests/e2e/` |
| Flutter app: auth, dashboard, My PC, usage, plans, profile, settings, support, notifications | Working, 14 tests, `flutter analyze` clean |
| Docker Compose (postgres, redis, api, worker, guacd, nginx) | Config validated; image build not verified in CI sandbox (Docker Hub rate limit) |
| Cloud PC provisioning (START / STOP / RESTART, queue, metering, quotas) | Working with the labelled dev provider (67 backend tests + real Celery E2E). Azure adapter tested against a fake ARM; needs your Azure subscription — see [`docs/AZURE_SETUP.md`](docs/AZURE_SETUP.md) |
| Remote desktop streaming | **Not yet built** (Phase 4). A ready PC shows "desktop arrives in the next update" — no fake desktop. |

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
