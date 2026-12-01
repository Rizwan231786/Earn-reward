# POCKET PC — Project Architecture

> *Your Computer in Your Pocket.* A real, licensed, cloud-hosted Windows machine streamed to an Android phone.

This document describes the system as designed **and** marks what is implemented today versus what is still planned. Nothing in this repository simulates Windows: the desktop the user sees is always pixels streamed by a remote-desktop protocol from a real cloud VM.

---

## 1. High-level topology

```
 ┌──────────────────────┐        HTTPS / WSS (443 only)
 │  Android app         │ ─────────────────────────────────────┐
 │  (Flutter + Kotlin)  │                                      │
 └──────────────────────┘                                      ▼
                                                    ┌──────────────────────┐
 ┌──────────────────────┐   HTTPS                   │  Nginx (TLS, limits) │
 │  Admin panel (web)   │ ────────────────────────▶ └─────────┬────────────┘
 └──────────────────────┘                                     │
                                ┌─────────────────────────────┼───────────────────┐
                                ▼                             ▼                   ▼
                      ┌──────────────────┐         ┌───────────────────┐  ┌──────────────┐
                      │ FastAPI (api)    │◀───────▶│ PostgreSQL 16     │  │ Redis 7      │
                      │  REST + WS tunnel│         └───────────────────┘  └──────┬───────┘
                      └───────┬──────────┘                                       │
                              │ Guacamole protocol (TCP 4822, private)           │
                              ▼                                                  ▼
                      ┌──────────────────┐                             ┌──────────────────┐
                      │ guacd (FreeRDP)  │                             │ Celery workers   │
                      └───────┬──────────┘                             │ provision/stop/  │
                              │ RDP 3389 over private VNet / VPN       │ idle shutdown/   │
                              ▼                                        │ metering         │
                      ┌──────────────────────────────┐                 └────────┬─────────┘
                      │ Per-user Windows VM (cloud)  │◀──── Cloud provider API ─┘
                      │ + Pocket PC Windows agent    │      (Azure ARM first)
                      │ + persistent data disk       │
                      └──────────────────────────────┘
```

Key property: **RDP is never exposed to the public internet.** VMs have no public IP. Only `guacd`, which lives inside the provider VNet (or is peered/VPN-connected to it), can reach port 3389.

## 2. Components

| Component | Tech | Responsibility |
|---|---|---|
| `android/` | Flutter 3, Dart, Kotlin platform channels | UI, auth, device capability detection, remote desktop view, file manager |
| `backend/` | Python 3.12+, FastAPI, SQLAlchemy 2 (async), Alembic, Celery | Auth, plans, enforcement, orchestration, metering, WS tunnel to guacd, admin API |
| `admin-panel/` | Static SPA served by Nginx, talks to `/api/v1/admin/*` | Operations UI with RBAC |
| `infrastructure/` | Docker Compose, Nginx, provider IaC templates | Deployment |
| `windows-agent/` | PowerShell + small service | Boot-readiness heartbeat, idle reporting, data-disk mount, file-share mapping |
| PostgreSQL | 16 | System of record |
| Redis | 7 | Rate limits, Celery broker, short-lived connection tokens, locks |
| guacd | Apache Guacamole daemon (uses FreeRDP internally) | Translates RDP ↔ Guacamole protocol |

## 3. Remote desktop decision: Apache Guacamole (guacd) vs. raw FreeRDP

| Criterion | FreeRDP on the phone | guacd + Guacamole protocol |
|---|---|---|
| RDP port exposure | Phone must reach 3389 → needs public RDP or per-device VPN | Only server-side guacd reaches 3389 |
| Android effort | NDK build of FreeRDP, JNI bindings, GPL/Apache mixing | Plain WebSocket + well-specified text protocol |
| Keyboard/mouse/touch | Yes | Yes (`key`, `mouse`, `touch` instructions) |
| Clipboard | Yes | Yes (`clipboard` streams) |
| File transfer | Drive redirection | RDP drive redirection exposed as Guacamole filesystem objects (upload/download) |
| Auth / short-lived creds | Hard (RDP creds land on device) | Backend issues a one-time token; RDP credentials never leave the server |
| Bandwidth | RDP codecs (best) | PNG/JPEG/WebP tiles; adequate on 4G, tunable |

**Decision:** guacd as the streaming gateway, FastAPI as the authenticated WebSocket tunnel (`/api/v1/desktop/tunnel`), and a Guacamole-protocol client on Android (rendered in a Flutter `WebView` using the official `guacamole-common-js` client, which already implements display, keyboard, mouse, touch and clipboard). A native FreeRDP client can be added later as a "Direct mode" for premium users over a per-user WireGuard tunnel.

## 4. Cloud provider decision

A provider-independent interface lives at `backend/app/cloud/base.py`:

```python
class CloudProvider(Protocol):
    name: str
    async def ensure_network(...)
    async def create_instance(spec) -> InstanceRef
    async def start_instance(ref) / stop_instance(ref, deallocate=True) / restart_instance(ref)
    async def delete_instance(ref)
    async def get_power_state(ref) -> PowerState
    async def run_command(ref, script) -> str          # used for readiness probe & credential rotation
    async def get_private_ip(ref) -> str
    async def resize_instance(ref, size)
    async def estimate_hourly_cost(size, region) -> Decimal
```

| | Microsoft Azure | AWS EC2 |
|---|---|---|
| Windows images | Windows Server 2022/2025 (license included, pay-as-you-go). Windows 10/11 client images exist but are only licensable for multi-tenant end users via Azure Virtual Desktop with eligible per-user licenses | Windows Server (license included). Windows client only via BYOL on dedicated hosts or WorkSpaces |
| Stop billing | `deallocate` stops compute billing; managed disk persists | `stop` stops compute billing; EBS persists |
| Run command for readiness | `Run Command` API | SSM `SendCommand` (needs agent + instance profile) |
| Private-only networking | VNet + NSG, no public IP | VPC + SG, no public IP |
| Spot pricing for free tier | Spot VMs with eviction | Spot instances |

**Decision: Azure is the first real provider** (`backend/app/cloud/azure.py`, Phase 3), because deallocate semantics, Run Command and Windows Server license-included images give the simplest compliant path. AWS is the second adapter.

### Windows licensing — a hard prerequisite, not a code problem

Offering Windows desktops to the public as a hosted service is governed by Microsoft licensing:

* The VM's **Windows Server license** is included in Azure/AWS license-included pricing.
* End-user interactive remote desktop access to Windows Server by a third party normally requires **RDS Subscriber Access Licenses (SALs)** obtained through a **Services Provider License Agreement (SPLA)** partner. "Admin mode" RDP (2 sessions) is licensed for administration, not for end-user desktops.
* **Windows 10/11 client** OS may not be offered as a multi-tenant hosted desktop to arbitrary consumers outside Azure Virtual Desktop/Windows 365 entitlement rules.

Pocket PC therefore provisions **Windows Server with Desktop Experience** and the operator must hold RDS SALs (SPLA) before commercial launch. This is recorded in `docs/LICENSING.md` and enforced by the `LICENSING_ACKNOWLEDGED` setting: production provisioning refuses to run until it is set by an admin. Get qualified legal review before launch.

### Development provider

`backend/app/cloud/dev.py` is an explicitly labelled **development provider** (`provider = "dev"`). It never claims a Windows machine exists: its instances are labelled `DEV — NOT A REAL WINDOWS PC`, the API returns `is_simulated: true`, the app displays a red banner, and it is **refused at startup when `ENVIRONMENT=production`**. It exists only so the orchestration state machine, metering and UI can be tested without cloud spend. Optionally it can point at a real RDP host you own (`DEV_RDP_HOST`) for end-to-end streaming tests.

## 5. Data model (PostgreSQL)

| Table | Purpose / key columns |
|---|---|
| `users` | email (unique, citext-like lower index), password_hash (Argon2id), status, email_verified |
| `profiles` | 1:1 user, display_name, country, avatar, preferred performance mode |
| `devices` | per-user Android devices: model, abi, ram_mb, android_sdk, screen, codecs |
| `refresh_tokens` | hashed refresh tokens, family_id, rotated_from, revoked_at (rotation + reuse detection) |
| `plans` | code, price, ram_mb, vcpus, storage_gb, daily_minutes, max_session_minutes, priority, vm_size per provider |
| `subscriptions` | user↔plan, status, current_period_start/end, provider ref |
| `cloud_instances` | one per user, provider, provider_resource_id, region, size, state, private_ip, data_disk_id, is_simulated |
| `pc_sessions` | a START→STOP lifecycle, state machine, timestamps, failure reason |
| `usage_records` | metered minutes per session per day (enforcement source) |
| `stored_files` | per-user file metadata on persistent storage |
| `file_transfers` | upload/download jobs, direction, bytes, status |
| `payments` | provider (Google Play), purchase token hash, amount, status |
| `provider_credentials` | cloud credentials, **Fernet-encrypted** at rest |
| `resource_metrics` | CPU/RAM/disk/net samples from the Windows agent |
| `admin_users` | RBAC: user ↔ role (`superadmin`, `admin`, `support`, `finance`) |
| `audit_logs` | actor, action, target, ip, metadata, created_at |
| `notifications` | user notifications |
| `system_settings` | key/value JSON config editable from admin panel |

All FKs are indexed; usage queries use `(user_id, usage_date)` indexes; state transitions use `SELECT … FOR UPDATE` row locks.

## 6. START PC state machine

```
 IDLE ─start→ VALIDATING ─ok→ QUEUED ─worker→ PROVISIONING|STARTING ─vm running→ BOOTING
   ▲                │fail                                                     │ agent heartbeat
   │                ▼                                                         ▼  + RDP probe OK
 STOPPED ◀─ STOPPING ◀─stop/idle/quota── CONNECTED ◀─ client attaches ─ READY
   │                                                                          │
   └────────────────────── FAILED (reason, cleanup task scheduled) ◀──────────┘ timeout
```

Every state is persisted; the app polls `/api/v1/pc/status` (and later subscribes via WS). The app only shows "Ready" when the backend has verified the RDP endpoint through guacd.

## 7. Security

* Argon2id (`argon2-cffi`, RFC 9106 low-memory profile) password hashing with transparent rehash.
* JWT (HS256 in dev, EdDSA/RS256 configurable) access tokens, 15 min; opaque refresh tokens (256-bit) stored hashed, rotated on every use, **family revocation on reuse**.
* Redis sliding-window rate limits on auth and orchestration endpoints.
* RBAC via `admin_users` roles and per-route `require_role(...)` dependencies.
* Provider credentials encrypted with Fernet (key from env / secrets manager, rotatable via `MultiFernet`).
* Remote desktop: per-session random Windows password rotated by Run Command, held server-side only; client receives a one-time, 60 s connection token.
* Per-user VM, per-user data disk, per-user storage prefix; every file query filters by `user_id`.
* Audit log on auth events, admin actions and PC lifecycle events.
* Idle shutdown: Celery beat checks agent idle time and session quotas every minute.
* No secrets in the Android app — it only holds the user's own tokens in Android Keystore-backed secure storage.

## 8. Repository layout

```
pocket-pc/
  PROJECT_ARCHITECTURE.md  DEVELOPMENT_ROADMAP.md  README.md
  docker-compose.yml  .env.example
  android/            Flutter app (package: com.pocketpc.app)
  backend/            FastAPI app, Alembic migrations, tests
  admin-panel/        Admin SPA
  infrastructure/     nginx/, azure/ (Bicep), scripts/
  windows-agent/      PowerShell agent + install script
  tests/              cross-component integration tests
  docs/               API, licensing, deployment, security docs
```
