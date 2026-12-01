# POCKET PC — *Your Computer in Your Pocket.*

Pocket PC gives Android users a **real, licensed Windows cloud computer** streamed to their phone.
No simulation: the desktop is a genuine Windows VM in a cloud provider, delivered over Apache Guacamole (FreeRDP).

* Architecture: [`PROJECT_ARCHITECTURE.md`](PROJECT_ARCHITECTURE.md)
* Roadmap & status: [`DEVELOPMENT_ROADMAP.md`](DEVELOPMENT_ROADMAP.md)
* Licensing prerequisites: [`docs/LICENSING.md`](docs/LICENSING.md)
* Phase reports: [`docs/PHASE_REPORTS.md`](docs/PHASE_REPORTS.md)

## Current status (Phase 1 complete)

| Area | State |
|---|---|
| Backend auth (Argon2id, JWT, refresh rotation + reuse detection, lockout, rate limits, audit) | Working, 20 tests on real PostgreSQL + Redis |
| PostgreSQL schema (19 tables) + Alembic migration | Working (upgrade/downgrade/`alembic check` verified) |
| Flutter app: splash, onboarding, register, login, home with live plans | Working, 8 tests, `flutter analyze` clean |
| Docker Compose (postgres, redis, api, worker, guacd, nginx) | Config validated; image build not verified in CI sandbox (Docker Hub rate limit) |
| Cloud PC provisioning / remote desktop | **Not yet built** (Phases 3–4). The app shows no START PC button until it is real. |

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

Interactive docs at `/docs` outside production.
