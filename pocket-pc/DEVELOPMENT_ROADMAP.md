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
| START / STOP / RESTART actions | ✅ (Phase 3) |

## Phase 3 — Cloud provisioning
| Item | Status |
|---|---|
| Provider-independent interface (`app/cloud/base.py`) and factory (dev / azure, encrypted DB credentials) | ✅ |
| Labelled development provider (refused in production, `is_simulated` everywhere) | ✅ |
| Azure adapter over ARM REST: private NIC, Windows Server license-included VM, persistent data disk, start/deallocate/restart/delete, instanceView, managed Run Command with protected parameters, retail price lookup, credential validation | ✅ tested against a fake ARM; 🔒 not yet run against a real subscription |
| Orchestrator: validation, priority queue with capacity cap, create/start, genuine readiness (guest probe + gateway TCP probe), one-time bootstrap, per-session password rotation, cancel, retries, failure cleanup, metering split at UTC midnight, quota / max-session / idle enforcement, stuck-session reaper | ✅ |
| Celery tasks + beat schedule; verified with real worker processes | ✅ |
| Windows guest scripts (bootstrap, readiness, password rotation, agent) + agent heartbeat API | ✅ written; 🔒 not executed on a real Windows VM yet |
| Azure network Bicep, least-privilege custom role, setup guide | ✅ written; 🔒 not deployed |
| Android START / STOP (with confirmation) / RESTART, live progress | ✅ |

## Phase 4 — Remote desktop
| Item | Status |
|---|---|
| Guacamole protocol codec + guacd RDP handshake (`app/services/guac.py`) | ✅ |
| One-time desktop tokens (60 s, Redis GETDEL, credentials never in token) + authenticated WebSocket tunnel with session watchdog | ✅ |
| Session `ready ⇄ connected` tracking with crash-safe per-tunnel keys | ✅ |
| Desktop page (official guacamole-common-js 1.5.0): display scaling, mouse, touchpad & direct-touch gestures, hardware + Android soft keyboard, special-key chords, clipboard both ways | ✅ |
| Flutter desktop screen: landscape/immersive, toolbar, auto-reconnect with fresh tokens, quality mode from phone + measured latency | ✅ |
| Real E2E: Chromium → tunnel → guacd (FreeRDP) → RDP host, pixels + keyboard + clipboard both ways | ✅ against an xrdp test host; 🔒 Windows host needs Azure |
| WebView on a real Android device | 🔒 needs Android SDK / device |

## Phase 5 — Files
| Item | Status |
|---|---|
| Per-user "Pocket PC Files" storage with strict path rules (Windows-valid names, no traversal, no symlinks) | ✅ |
| REST: list, streaming upload (quota + max-size enforced while streaming, atomic rename), Range-capable download, folders, move/rename, delete, transfer history | ✅ |
| `stored_files` index reconciled with disk (files saved from Windows show up), `file_transfers` records | ✅ |
| RDP drive redirection: storage appears in Windows as the "Pocket PC" drive while connected | ✅ E2E with production guacd 1.5.5 image |
| Android file manager tab: browse, upload (streamed, progress), download + open/share, new folder, rename, delete, usage bar | ✅ |
| Admin: per-user storage usage | ✅ |

## Phase 6 — Billing & operations
| Item | Status |
|---|---|
| Google Play verification (service-account JWT, subscriptionsv2, acknowledge), account binding, product→plan mapping, upgrades, grace/hold/cancel/expiry/refund, idempotent payments | ✅ tested against a fake Google API; 🔒 needs Play Console + service account for real purchases |
| RTDN Pub/Sub push endpoint (shared-secret URL) + hourly expiry/resync job | ✅ |
| Android purchase flow (`in_app_purchase`), Play-localised prices, restore, pending/rejected handling | ✅ unit/widget tested; 🔒 not run against the Play Store |
| Cost monitoring (compute from metered usage × list price, disks, burn rate, projection), budget alerts at 80/100 % with optional auto-pause | ✅ |
| Resource metrics: admin CPU/RAM charts, user's live usage, 30-day retention | ✅ |
| Cleanup of unused Free-plan machines (warn at N−7 days, delete at N; premium never) | ✅ |
| Usage enforcement & idle shutdown | ✅ (Phase 3) |

## Phase 7 — Hardening & release
| Item | Status |
|---|---|
| Dependency audit (pip-audit) — vulnerable Starlette, python-multipart, PyJWT, cryptography, pytest upgraded; now clean | ✅ |
| Static analysis (bandit) — no high/medium findings | ✅ |
| Security regression suite: route-wide auth & admin sweeps, token forgery, cross-user access, secret leakage | ✅ |
| Password reset (emailed 6-digit code, no enumeration, 5 attempts, single use) and in-app account deletion | ✅ backend + Android |
| Load test + optimisation: Argon2 off the event loop, cached settings (`/pc/status` p50 32 → 15 ms) | ✅ |
| CI workflow: backend tests + audit, Flutter analyze/test, debug APK, signed release APK/AAB when configured | ✅ written; 🔒 runs on GitHub |
| Deployment guide, backup script, security doc | ✅ |
| Signed APK/AAB artifacts | 🔒 built by CI once the upload keystore secrets and API URL are set |
| Third-party penetration test | 🔒 recommended before launch |

## External prerequisites (owner must supply)
| Need | Why | Minimum permissions |
|---|---|---|
| Azure subscription + service principal (client id/secret, tenant, subscription) | Create/start/stop Windows VMs | Custom role scoped to **one resource group**: `Microsoft.Compute/virtualMachines/*`, `Microsoft.Compute/disks/*`, `Microsoft.Network/networkInterfaces/*`, `Microsoft.Network/virtualNetworks/subnets/join/action`, `Microsoft.Compute/virtualMachines/runCommand/action` |
| SPLA agreement / RDS SALs | Legally offer Windows Server desktops to end users | n/a (licensing) |
| Google Play Console + service account | Verify purchases & subscriptions | Play Android Developer API, "View financial data" + "Manage orders" |
| Domain + TLS cert | HTTPS / WSS | DNS records |
| Android upload keystore | Signed AAB for Play Store | n/a |

## Phase 8 — Windows VPS host (replaces Azure as the first host)
| Item | Status |
|---|---|
| Static Windows host provider (no cloud API): RDP-probe readiness, server-held encrypted credentials, owner reservation, never powers off/deletes the VPS | ✅ |
| Provider capabilities in the interface (guest commands, fixed size/specs, fixed credentials, per-user eligibility); Azure kept as optional provider | ✅ |
| Admin panel: register & validate a Windows VPS host | ✅ |
| Native (no Docker) installer for Ubuntu/WSL + Windows setup script (checks edition, activation, RDP; creates account; WSL; HTTPS; autostart) | ✅ installer verified end to end in Ubuntu 24.04; 🔒 Windows script not run on a real VPS yet |
| App: server address changeable at runtime (same APK for VPS and future cloud) | ✅ |
| Real Windows Server 2025 desktop on the user's phone | 🔒 waiting for the owner to run the setup on the VPS |
