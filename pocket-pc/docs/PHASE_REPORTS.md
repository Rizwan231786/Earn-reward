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

## Phase 2 — Product surfaces & admin panel (2026-12-01)

### Files created
* Backend: `app/api/v1/{account,pc,admin}.py`, `app/schemas/account.py`, `app/services/{usage,settings_service}.py`,
  `app/cloud/registry.py`, `alembic/versions/20261201_0002_support_tickets.py`, `tests/{test_account,test_admin}.py`
* Admin panel: `admin-panel/{index.html,app.css,app.js}`; `tests/e2e/admin_panel.e2e.js`
* Android: `lib/core/{device_service,app_settings,async_view,format}.dart`,
  `lib/features/{dashboard,mypc,usage,plans,profile,settings,support,shell}/…`,
  `android/app/src/main/kotlin/com/pocketpc/app/DeviceCapabilities.kt`, `test/{fake_backend,dashboard_test}.dart`

### Files modified
`app/main.py`, `app/core/config.py` (`ADMIN_PANEL_DIR`), `app/models/{__init__,system}.py` (SupportTicket),
`app/services/auth_service.py` (registration switch), `tests/conftest.py`; Android `app.dart`, `main.dart`,
`auth_controller.dart`, `models.dart`, `MainActivity.kt`, `test/auth_flow_test.dart`; README, roadmap.
`lib/features/home/home_screen.dart` was replaced by the dashboard shell.

### Functionality implemented
* Usage accounting from metered `usage_records` against plan daily/monthly caps; daily history; session history.
* `/pc/status` returns only persisted state and an explicit reason when START is unavailable
  (maintenance, provisioning switched off, licensing not acknowledged, no provider registered, no plan, quota used).
* DB-backed system settings with validation (provisioning switch, maintenance, registration switch, capacity cap,
  boot timeout, support email, budget alert).
* Admin API with role hierarchy (support / finance / admin / superadmin), self-action protection, session
  revocation on suspend and role change, plan assignment with user notification, plan CRUD with
  "keep one active free plan" guard, Fernet-encrypted provider credentials whose values are never returned or audited,
  usage & cost report, support replies delivered as in-app notifications, filterable audit log.
* Admin panel: login (admin role required), dashboard, users (search, detail, suspend/reactivate, change plan,
  grant role), cloud PCs, sessions, plans editor, usage & cost, support inbox, settings, provider credentials, audit.
* Android: bottom-tab shell; dashboard with real status, startup progress, plan specs, minutes left, session timer
  (server-clock corrected), connection quality from measured API latency; My PC with instance and phone details;
  usage chart and session list; plans with current plan; profile edit, password change, sign out everywhere;
  settings (stream mode saved to account, re-detect phone, theme); support FAQ and tickets; notifications.
* Native capability detection: RAM, cores, ABI, SDK, screen, hardware video decoders, network type and bandwidth.

### Tests
| Suite | Result |
|---|---|
| Backend pytest (real PostgreSQL + Redis) | **38 passed, 0 failed** |
| `alembic check` after migration 0002 | no drift |
| Admin panel Playwright E2E against live API | **passed** (non-admin refused, all 10 pages render, search, settings save → audit, session restore) |
| `flutter analyze` | no issues |
| Flutter tests | **14 passed, 0 failed** (found and fixed a real overflow in the support form on phone-width screens) |
| Kotlin `DeviceCapabilities.kt` compile | **not verified** — Android SDK unavailable in this sandbox |

### External prerequisites
None new. Google Play Billing (Phase 6) is required before upgrades can be purchased in the app.

### Remaining work
Phase 3: provider interface, labelled dev provider, Azure adapter, Celery orchestration for START/STOP/RESTART.
