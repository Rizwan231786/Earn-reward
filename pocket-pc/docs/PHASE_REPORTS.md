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

## Phase 3 — Cloud provider adapter & provisioning (2026-12-01)

### Files created
* Backend: `app/cloud/{base,dev,azure,factory}.py`, `app/services/{orchestrator,guest_scripts}.py`, `app/api/v1/agent.py`,
  `alembic/versions/20261201_0003_orchestration_columns.py`, `tests/{test_orchestrator,test_azure}.py`
* Windows: `windows-agent/{bootstrap,readiness,rotate_password,agent}.ps1`, `windows-agent/README.md`
* Infra/docs: `infrastructure/azure/{network.bicep,pocketpc-provisioner-role.json}`, `docs/AZURE_SETUP.md`,
  `.dockerignore`, `tests/e2e/orchestration_e2e.py`

### Files modified
`app/api/v1/{pc,admin}.py`, `app/workers/celery_app.py`, `app/core/config.py`, `app/models/compute.py`, `app/main.py`,
`requirements.txt` (redis 6.2.0, kombu pinned), `backend/Dockerfile` + `docker-compose.yml` (repo-root build context so the
image contains the guest scripts), `tests/{conftest,test_account}.py`; admin panel (`app.js`: stop session, validate credentials);
Android dashboard controller/screen and tests. `app/cloud/registry.py` was replaced by `factory.py`.

### Functionality implemented
* START: lock user → availability (maintenance, switch, licensing, provider) → plan → allowance → one active session
  (unique index) → queued. Dispatcher honours the global capacity cap and plan `queue_priority` (premium first).
* Worker: create VM on first use or start the deallocated one; wait for running; genuine readiness via guest script
  (TermService running + 3389 listening) and TCP probe from the gateway; one-time bootstrap; per-session password
  rotation via protected parameters; ready → metering starts.
* STOP: final metering, deallocate (disks kept), wipe stored session credentials, mark stopped. Cancel while queued or
  provisioning is handled; `ensure_stopped` guarantees no VM keeps billing after a failure or cancellation.
* RESTART: reboot, readiness, new password.
* Failures: permanent → failed + notification (no charge if never ready); transient/capacity → requeue up to 3 attempts;
  stuck sessions reaped; stalled stops retried.
* Metering every minute, split at UTC midnight, with cost estimates from the Azure Retail Prices API; enforcement of daily/
  monthly quota, plan max session length and agent-reported idle time.
* Admin: stop any session; validate Azure credentials against ARM.
* Android: START enabled only when the server says it can work; live progress; Stop (with confirmation) / Cancel / Restart.

### Tests
| Suite | Result |
|---|---|
| Backend pytest (real PostgreSQL + Redis) | **67 passed, 0 failed** |
| Azure adapter vs. fake ARM (payloads, LRO polling, retries, capacity errors, protected params, secret hygiene, pricing) | included above (12 tests) |
| Real-process E2E: uvicorn + Celery worker/beat, dev provider | **passed** (`queued → starting → ready → stopped`) |
| Admin panel Playwright E2E | **passed** |
| `flutter analyze` / `flutter test` | no issues / **16 passed** |
| Docker image build | **passed** using a sandbox-only CA workaround (Docker Hub was rate-limited, so the base image came from Google's Docker Hub mirror); the image imports the app and contains the guest scripts |
| Real Azure VM provisioning | **not run** — needs the operator's Azure subscription and service principal |
| Guest PowerShell scripts | **not executed** on Windows yet (first real Azure run) |

Bugs found and fixed by these tests: httpx dropped `api-version` from ARM polling URLs (would have broken every
long-running Azure operation); `kombu` required redis-py ≥ 6.1 (Celery worker could not start); the dev provider's run
command output lacked success markers.

### External credentials needed (to run real Windows VMs)
* **Azure subscription** + service principal with the custom role in `infrastructure/azure/pocketpc-provisioner-role.json`,
  scoped to one resource group (+ subnet join). Entered in the admin panel, never in the app.
* **Windows Server RDS SALs via SPLA** before offering desktops to the public (`docs/LICENSING.md`).

### Remaining work
Phase 4: guacd WebSocket tunnel with one-time tokens and the Android remote desktop view.

## Phase 4 — Remote desktop streaming (2026-12-01)

### Files created
* Backend: `app/services/guac.py`, `app/api/v1/desktop.py`, `tests/test_desktop.py`
* Android: `assets/desktop/{index.html,desktop.js,guacamole-common-1.5.0.min.js,GUACAMOLE-LICENSE.txt,NOTICE.txt}`,
  `lib/features/desktop/{desktop_bridge,desktop_controller,desktop_screen}.dart`, `test/desktop_test.dart`
* `tests/e2e/desktop_stream.e2e.js`, `docs/e2e-desktop-stream.png`

### Files modified
`app/main.py`, `app/core/config.py` (guacd, RDP security, desktop token TTL, dev RDP test account), `app/cloud/dev.py`
(optional fixed test-host credentials), `app/services/orchestrator.py` (fixed credentials; repair stale `connected`);
Android `pubspec.yaml` (webview_flutter, assets), `app.dart` (`/desktop` route), dashboard (OPEN DESKTOP button),
`core/device_service.dart` (stream mode choice), tests.

### Functionality implemented
* `POST /desktop/token`: only for the owner's `ready`/`connected` session with a reachable machine; picks resolution from
  the phone's real pixels capped by Basic (720p) / Balanced (900p) / High (1080p); stores a random single-use token
  (60 s) in Redis. RDP credentials stay server-side (Fernet-encrypted in the DB).
* `WS /desktop/tunnel`: consumes the token, re-validates the session, connects to guacd, performs the RDP handshake
  (NLA for Windows, ignore self-signed cert on the private network, display-update resize, clipboard normalisation),
  relays complete Guacamole instructions both ways, answers tunnel pings locally, and closes the stream when the PC
  session stops (user, quota, idle, max-session, admin). Session becomes `connected` while any tunnel is open.
* Desktop page: Guacamole display scaled to fit, desktop mouse, touchpad gestures (drag/tap/two-finger tap & scroll) or
  direct touch, hardware keyboard, Android soft keyboard via an IME text field, chords (Ctrl+Alt+Del, Win, Alt+Tab…),
  clipboard both directions, remote resize.
* Flutter: OPEN DESKTOP on the dashboard; full-screen landscape desktop with toolbar (keyboard, Windows key, special keys,
  touch/touchpad switch, paste phone clipboard, hide, leave). Auto-reconnect with a fresh token and backoff (max 5);
  stops when the server says the session ended. "Automatic" quality uses the phone's recommended mode and measured latency.

### Tests
| Suite | Result |
|---|---|
| Backend pytest | **73 passed, 0 failed** (protocol codec, split UTF-8 stream, fake-guacd handshake, token rules) |
| **Real streaming E2E** — Chromium running the app's desktop page → FastAPI tunnel → guacd 1.3 (FreeRDP) → xrdp | **passed**: connected, real pixels, soft-keyboard typing, phone→PC and PC→phone clipboard, chords, token reuse refused, `connected → ready` on disconnect |
| `flutter analyze` / `flutter test` | no issues / **23 passed** |
| Android WebView on a device | **not run** (no Android SDK/device here) |
| Against a Windows VM | **not run** (needs Azure); the RDP host in the E2E is Linux xrdp, used only to exercise the pipeline |

Bugs found and fixed by the E2E: a row lock combined with a joined eager-load failed in PostgreSQL; a tunnel crash could
leak the open-tunnel counter and leave a session stuck in `connected` (replaced by expiring per-tunnel keys + repair in
the meter).

### Remaining work
Phase 5: file manager — upload/download between phone and the PC's persistent `P:` drive (Guacamole RDP drive
redirection + REST), quotas.

## Phase 5 — File manager & persistent storage (2026-12-01)

### Design
Each user has an isolated folder `FILES_ROOT/<user_id>` ("Pocket PC Files"). The phone uses it over REST at any time,
even when the PC is off. While the remote desktop is open, guacd redirects the same folder into Windows as the
**"Pocket PC"** drive, so files move between phone and PC without the VM needing its own internet access. Its size
counts against the plan's `storage_gb` (or the subscription's override). The VM's own disks (C: and the persistent `P:`
data disk) are separate and survive every stop.

### Files created
`backend/app/services/files.py`, `backend/app/api/v1/files.py`, `backend/tests/test_files.py`,
`android/lib/features/files/{files_controller,files_screen}.dart`, `android/test/files_test.dart`, `tests/e2e/files_drive.e2e.js`

### Files modified
`app/api/v1/desktop.py` (drive redirection; guacd in-stream transfers disabled), `app/core/config.py` (`FILES_ROOT`),
`app/services/settings_service.py` (`max_upload_mb`), `app/api/v1/admin.py` + admin panel (storage usage),
`app/main.py`; Android `api_client.dart` (streamed upload/download), `home_shell.dart` (Files tab), `pubspec.yaml`
(file_picker, path_provider, share_plus), `test/fake_backend.dart`; `docker-compose.yml` (shared `userfiles` volume,
guacd user/HOME), `backend/Dockerfile` (volume ownership).

### Tests
| Suite | Result |
|---|---|
| Backend pytest | **96 passed, 0 failed** (path-attack cases, user isolation, symlink refusal, quota and size limits during streaming, partial-upload cleanup, Range, index reconciliation, drive params) |
| Real E2E: REST upload → read inside the remote session from the redirected drive → write a file in the session → appears in the REST listing and downloads intact | **passed** with Ubuntu guacd 1.3 and with the **production `guacamole/guacd:1.5.5` image** running as uid 10001 |
| Streaming E2E re-run on guacd 1.5.5 | **passed** |
| Admin panel E2E | **passed** |
| `flutter analyze` / `flutter test` | no issues / **27 passed** |

Found by testing the production guacd image: run as a non-default uid, FreeRDP has no writable home and RDP security
negotiation fails. Fixed in compose with `HOME=/tmp`. The shared volume is pre-owned by uid 10001 in the API image.

### Remaining work
Phase 6: Google Play Billing verification and subscription lifecycle, cost monitoring and budget alerts, resource-metric
views, automatic cleanup of long-unused machines.

## Phase 6 — Billing, cost monitoring, metrics, cleanup (2026-12-01)

### Files created
`backend/app/billing/google_play.py`, `backend/app/services/{billing,operations}.py`, `backend/app/api/v1/billing.py`,
`backend/tests/{test_billing,test_operations}.py`, `android/lib/features/plans/{store_billing,billing_controller}.dart`,
`android/test/billing_test.dart`, `docs/GOOGLE_PLAY_BILLING.md`

### Files modified
`app/api/v1/{admin,pc}.py` (costs, metrics, payments, Google Play credential + validation), `app/services/settings_service.py`
(budget auto-pause, disk price, retention days; float settings), `app/workers/celery_app.py` (4 new scheduled jobs),
`app/core/config.py` (`PLAY_RTDN_SECRET`), `app/main.py`; admin panel (Cloud spend, Payments, CPU/RAM charts, Google Play form);
Android plans screen, models, `app.dart`, `main.dart`, My PC (live usage), `pubspec.yaml` (`in_app_purchase`); `.env.example`, README, roadmap.

### Tests
| Suite | Result |
|---|---|
| Backend pytest | **112 passed, 0 failed** (billing: 10 tests against a fake Google OAuth + Android Publisher API that verifies the RS256 service-account assertion; operations: 6) |
| New Celery jobs executed by a real worker | all succeeded |
| Admin panel Playwright E2E (now 13 pages) | **passed** |
| `flutter analyze` / `flutter test` | no issues / **30 passed** |
| Real Google Play purchase | **not run** — needs Play Console app, products and service account |

Bugs found and fixed by the tests: a malformed service-account key crashed credential validation with a 500; after an
unused machine was deleted, the next START failed on a unique-constraint clash (the deleted row kept the provider id).

### External prerequisites
Google Play Console developer account, the app uploaded at least to internal testing, subscription products, a service
account with Play permissions, and a Pub/Sub topic for real-time notifications (steps in `docs/GOOGLE_PLAY_BILLING.md`).

### Remaining work
Phase 7: security review and hardening, load testing, production deployment guide, signed APK/AAB.

## Phase 7 — Security, performance, release engineering (2026-12-01)

### Files created
`backend/app/services/{accounts,email}.py`, `backend/alembic/versions/20261201_0004_password_resets.py`,
`backend/tests/test_security.py`, `android/lib/features/auth/forgot_password_screen.dart`, `android/test/account_test.dart`,
`tests/load/load_test.py`, `.github/workflows/pocket-pc.yml` (repo root), `infrastructure/scripts/backup.sh`,
`docs/{DEPLOYMENT,SECURITY}.md`

### Files modified
`backend/requirements*.txt` (security upgrades), `app/core/security.py` (Argon2 in worker threads),
`app/services/{auth_service,settings_service}.py`, `app/api/v1/{auth,me,pc}.py`, `app/models/{user,__init__}.py`,
`app/core/config.py` (SMTP), `app/workers/celery_app.py` (`erase_instance`), `tests/conftest.py`; Android login, profile,
auth controller, router, tests; `docker-compose.yml`, `.env.example`, README, roadmap.

### Security results
* pip-audit: 5 packages with advisories → upgraded → **0 known vulnerabilities**.
* bandit: **0 high/medium**, 3 low false positives.
* New `test_security.py` (9 tests): every non-public HTTP route returns 401 without a token; every admin route returns 403
  to a normal user; `alg=none`, wrong type/issuer and role-claim forgery rejected; no cross-user access to PCs, sessions,
  desktop tokens; RDP passwords, user passwords and refresh tokens never appear in responses, audit rows or logs;
  password reset (no enumeration, single use, attempt limit) and account deletion end to end.

### Performance (4-vCPU sandbox, 2 API workers, load generator on the same machine, 40 users)
| Scenario | Before | After |
|---|---|---|
| `/pc/status` alone — p50 / p95 / rps | 31.8 ms / 186 ms / 151 | **15.1 ms / 57.1 ms / 168** |
| `/pc/status` during a login burst — p50 / p95 | 312 ms / 738 ms | **103 ms / 600 ms** |
| `/pc/status` throughput during logins | 70 rps | **109 rps** |
Fixes: Argon2 hashing moved off the event loop (bounded thread pool) — it previously stalled every request during
logins; system settings cached per process (5 s, invalidated on update) instead of several DB reads per poll.
Logins remain CPU-bound by design (Argon2id); scale API workers with CPU count.

### Tests
| Suite | Result |
|---|---|
| Backend pytest | **121 passed, 0 failed** |
| `flutter analyze` / `flutter test` | no issues / **32 passed** |
| CI workflow YAML | parsed; first real run happens on GitHub after push |
| APK / AAB | **not built here** (Android SDK host blocked); built by the CI workflow |

## Phase 8 — Windows VPS host instead of Azure (2026-12-02)

### Audit findings
The app never talked to Azure directly — it only knows the backend URL — so switching hosts needs no APK change.
Azure-specific assumptions were all in the backend orchestrator: create/start/stop/reboot APIs, in-guest Run Command
(readiness, bootstrap, password rotation), per-plan VM sizes, one VM per user, and a separate Linux gateway host.

### Changes
* `app/cloud/static_host.py` (new): provider for a manually installed Windows host. START = verify Remote Desktop answers;
  STOP = end the session (VPS keeps running); RESTART = reconnect; never deletes the VPS; credentials Fernet-encrypted
  server-side; `owner_emails` reservation so users never share one Windows desktop.
* `app/cloud/base.py`: capability flags (`supports_guest_commands`, `fixed_size_label`, `fixed_specs`, `fixed_credentials()`,
  `can_serve()`); orchestrator uses them (TCP readiness, no guest scripts, real host specs).
* `app/cloud/factory.py`, `config.py`: `CLOUD_PROVIDER=static` from the admin-registered (encrypted) credential or env.
* `/pc/status` + START: new reason `host_reserved`; admin: `static_host` credentials + reachability validation.
* `app/cli.py`: `register-static-host` (reads JSON on stdin, stores encrypted).
* `infrastructure/vps/install-native.sh` (new): Docker-free install for Ubuntu/WSL (PostgreSQL, Redis, guacd, API, worker,
  nginx, Let's Encrypt), secrets parsed literally and stored encrypted, service launcher.
* `windows-agent/vps/Setup-PocketPCVps.ps1` (new): Windows checks (edition/build/activation/RDP/NLA), `pocketpc` account with
  random never-shown password, WSL 1 + Ubuntu, firewall 80/443 only, optional `-LockDownRdp`, boot task, outside check.
* Android: server address editable at runtime (Sign in → Server, checked via `/health`, HTTPS-only in release);
  `host_reserved` message. Admin panel: "Windows VPS host" form. CI: PowerShell/shell syntax job. Docs: `docs/VPS_SETUP.md`.

### Tests
| Suite | Result |
|---|---|
| Backend pytest | **126 passed** (5 new static-host tests) · pip-audit clean |
| Flutter | **35 passed** (server-address validation & switching, host_reserved) |
| Native installer run in Ubuntu 24.04 (this sandbox), xrdp as a stand-in RDP host, password containing `$ ( ) ' " # ! \| `` ` `` | **passed** — secrets file deleted, no password in `.env`, services up behind nginx |
| Through that install: START → ready via static provider, other user refused (`host_reserved`), desktop streaming (pixels, keyboard, clipboard both ways, token reuse refused, session back to ready), phone↔PC files | **passed** |
| Windows setup script on a real Windows Server 2025 VPS | **not run** — this sandbox has no Windows and cannot open RDP connections; CI parse-checks it |

Bugs found by this phase's end-to-end runs and fixed: (1) secrets file was shell-sourced (passwords with `$`/`(` broke it);
(2) Celery worker crashed on a clean install — kombu imports `packaging` without declaring it (pinned); (3) after the
Phase 7 Starlette upgrade the tunnel cleanup raised on an already-closed socket and left sessions "connected".

### Honest status
The real success condition — a genuine Windows Server 2025 desktop on the owner's phone — needs the owner to run
`Setup-PocketPCVps.ps1` on the VPS (docs/VPS_SETUP.md). Nothing here has connected to that VPS.
