# POCKET PC — Development Roadmap

Status legend: ✅ done & tested · 🟡 in progress · ⬜ not started · 🔒 blocked on external prerequisite

## Phase 1 — Foundation
| Item | Status |
|---|---|
| Architecture & roadmap docs | ✅ |
| Monorepo layout, `.env.example`, Docker Compose (postgres, redis, api, worker, guacd, nginx) | ✅ |
| FastAPI app skeleton, settings, structured errors, health/readiness | ✅ |
| Full PostgreSQL schema (18 tables) + Alembic initial migration | ✅ |
| Argon2id hashing, JWT access tokens, refresh-token rotation with reuse detection | ✅ |
| Register / login / refresh / logout / me / profile / device registration | ✅ |
| Redis rate limiting, RBAC dependencies, audit logging, encrypted credential store | ✅ |
| Seed of default plans (FREE / PREMIUM 8 GB / PREMIUM 16 GB) | ✅ |
| Flutter app foundation: theme, routing, secure token storage, API client with auto-refresh, Splash/Onboarding/Login/Register | ✅ |
| Backend test suite against real PostgreSQL + Redis | ✅ |

## Phase 2 — Product surfaces
| Item | Status |
|---|---|
| Account APIs: subscription, usage summary & daily history, session history, notifications, support tickets | ✅ |
| `/pc/status`: honest availability (maintenance, provisioning switch, licensing gate, provider registry, quota) | ✅ |
| Runtime system settings (DB-backed, validated, audited) | ✅ |
| Admin API with RBAC: stats, users (search/detail/suspend/plan/role), PCs, sessions, plans CRUD, settings, encrypted provider credentials, usage & cost report, support replies, audit log | ✅ |
| Admin panel SPA (no build step, CSP-safe) + Playwright E2E | ✅ |
| Android: tab shell, Dashboard (status, progress, specs, remaining minutes, session timer, measured connection quality), My PC, Usage History, Plans, Profile, Settings (stream mode, theme), Support, Notifications | ✅ |
| Android native device capability detection (Kotlin MethodChannel) | ✅ written, 🔒 not compiled here (no Android SDK in sandbox) |
| START / STOP / RESTART actions | ⬜ Phase 3 — the button is shown disabled with the server's reason until a real provider exists |

## Phase 3 — Cloud provisioning
Provider interface, labelled dev provider, Azure adapter (ARM REST via `azure-mgmt-compute`), Celery orchestration (create/start/boot-wait/readiness/stop/deallocate), retries, timeouts, cleanup; licensing gate. ⬜ / 🔒 Azure subscription + service principal + SPLA RDS SALs

## Phase 4 — Remote desktop
guacd in Compose, FastAPI WS tunnel with one-time tokens, Android desktop view (guacamole-common-js in WebView), keyboard, mouse, touch gestures, clipboard, reconnect, quality modes. ⬜

## Phase 5 — Files
Per-user storage, upload/download via Guacamole drive redirection + REST, file manager screen, quotas. ⬜

## Phase 6 — Billing & operations
Google Play Billing verification, subscription lifecycle, usage enforcement, idle shutdown, cost monitoring, metrics ingestion from Windows agent. ⬜ / 🔒 Google Play Console + service account

## Phase 7 — Hardening & release
Security tests, load tests, integration tests, production Nginx/TLS, signed APK + AAB, deployment docs. ⬜ / 🔒 upload keystore, domain + TLS certificate

## External prerequisites (owner must supply)
| Need | Why | Minimum permissions |
|---|---|---|
| Azure subscription + service principal (client id/secret, tenant, subscription) | Create/start/stop Windows VMs | Custom role scoped to **one resource group**: `Microsoft.Compute/virtualMachines/*`, `Microsoft.Compute/disks/*`, `Microsoft.Network/networkInterfaces/*`, `Microsoft.Network/virtualNetworks/subnets/join/action`, `Microsoft.Compute/virtualMachines/runCommand/action` |
| SPLA agreement / RDS SALs | Legally offer Windows Server desktops to end users | n/a (licensing) |
| Google Play Console + service account | Verify purchases & subscriptions | Play Android Developer API, "View financial data" + "Manage orders" |
| Domain + TLS cert | HTTPS / WSS | DNS records |
| Android upload keystore | Signed AAB for Play Store | n/a |
