# Phase reports

## Phase 1 — Foundation (2026-12-01)

### Files created
* `PROJECT_ARCHITECTURE.md`, `DEVELOPMENT_ROADMAP.md`, `README.md`, `docker-compose.yml`, `.env.example`, `.gitignore`
* `backend/` — `app/core/{config,security,crypto,errors,rate_limit}.py`, `app/db/{base,session}.py`,
  `app/models/{user,billing,compute,files,system}.py`, `app/schemas/auth.py`,
  `app/services/{auth_service,plans,devices,audit}.py`, `app/api/deps.py`, `app/api/v1/{auth,me,plans,health}.py`,
  `app/workers/celery_app.py`, `app/cli.py`, `app/main.py`, `alembic/` + `versions/20261201_0001_initial_schema.py`,
  `tests/{conftest,test_auth,test_platform}.py`, `Dockerfile`, `docker-entrypoint.sh`, `requirements*.txt`, `pytest.ini`
* `android/` — Flutter project (`com.pocketpc.app`): `lib/core/{config,api_client,token_store,models,theme}.dart`,
  `lib/features/{splash,onboarding,auth,home}/…`, `lib/app.dart`, `lib/main.dart`,
  `test/{api_client_test,auth_flow_test}.dart`, Android manifest/Gradle release-signing config
* `infrastructure/nginx/nginx.conf`, `docs/LICENSING.md`, this file

### Files modified
None outside `pocket-pc/` (the existing `AI_Video_Studio/`, `index.html` are untouched).

### Functionality implemented
* Registration with strong-password policy, case-insensitive unique email, automatic FREE subscription.
* Login with Argon2id verification, timing-equalised unknown-user path, transparent rehash, lockout after 8 failures.
* JWT access tokens (15 min); opaque refresh tokens stored as SHA-256 hashes, rotated on every use;
  reuse of an old token revokes the whole token family.
* Logout / logout-all / change-password (revokes all sessions).
* Profile editing; device registration with capability-based stream mode recommendation (basic/balanced/high)
  and network-based downgrade logic.
* Redis sliding-window rate limits; RBAC dependency (`require_role`) over `admin_users`; audit logging;
  Fernet (MultiFernet, rotatable) encryption for provider credentials.
* Full 19-table PostgreSQL schema with FKs, partial unique indexes (one active PC session per user,
  one live instance per user, one current subscription per user), check constraints.
* Celery app with an hourly expired-token purge.
* Production guards: dev cloud provider and DEBUG refused when `ENVIRONMENT=production`; release Android builds
  refuse non-HTTPS endpoints; cleartext HTTP only in debug builds.
* Flutter: splash, 4-page onboarding, register, login, home (live plan catalogue), secure token storage,
  API client with single-flight token refresh and session-expiry handling, GoRouter auth redirects.

### Tests
| Suite | Result |
|---|---|
| Backend pytest (real PostgreSQL 16 + Redis) | **20 passed, 0 failed** |
| Alembic upgrade → downgrade → upgrade, `alembic check` | passed (no drift) |
| Live uvicorn smoke test (`/ready`, register) | passed |
| `flutter analyze` | no issues |
| Flutter tests (unit + widget) | **8 passed, 0 failed** |
| `docker compose config` | valid |
| `docker build` backend image | **not verified** — Docker Hub returned 429 (rate limited) in the build sandbox |
| `flutter build apk` / `appbundle` | **not run** — Android SDK host `dl.google.com` is blocked in the build sandbox |

### External prerequisites identified
None needed for Phase 1. Upcoming: Azure service principal (Phase 3), SPLA/RDS SALs (before launch),
Google Play Console service account (Phase 6), domain + TLS cert and upload keystore (Phase 7).

### Remaining work
Phases 2–7 per `DEVELOPMENT_ROADMAP.md`.
