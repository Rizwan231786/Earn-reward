# Security

## Controls
| Area | Implementation | Verified by |
|---|---|---|
| Passwords | Argon2id (RFC 9106 low-memory), transparent rehash, constant-time unknown-user path, lockout after 8 failures (15 min) | `test_auth.py` |
| Sessions | 15-min JWT access tokens; opaque refresh tokens stored SHA-256-hashed, rotated on every use, family revoked on reuse; all sessions revoked on password change/reset, suspension, role change, deletion | `test_auth.py`, `test_admin.py`, `test_security.py` |
| Authorization | Every non-public route requires a token; every admin route requires a DB-held role (token role claims are never trusted) | route-wide sweeps in `test_security.py` (built from the OpenAPI document, so new routes are covered automatically) |
| Tenant isolation | All queries filter by the caller's user id; per-user VM, files directory, desktop token bound to the owner's session | `test_security.py`, `test_files.py`, `test_desktop.py` |
| Remote desktop | No public RDP: VMs have private NICs only, NSG + Windows firewall allow 3389 from the gateway subnet only; RDP credentials rotated per session, Fernet-encrypted, never sent to the phone; 60-s single-use desktop tokens | `test_azure.py`, `test_desktop.py`, streaming E2E |
| Files | Windows-safe names, no traversal, symlinks refused, quota & size limits enforced while streaming | `test_files.py` |
| Secrets | Cloud/Play credentials Fernet-encrypted (MultiFernet rotation), names-only in API responses, never audited or logged; run-command secrets passed as protected parameters | `test_admin.py`, `test_security.py`, `test_azure.py` |
| Billing | Purchase tokens verified with Google; bound to the buyer via obfuscatedAccountId; RTDN endpoint needs a shared secret | `test_billing.py` |
| Abuse limits | Redis sliding-window rate limits on auth/reset/start/stop/desktop/support/uploads; nginx request rate limit | `test_platform.py` |
| Transport | TLS 1.2/1.3 + HSTS at nginx; release Android builds refuse non-HTTPS; cleartext only in debug builds | config review |
| Headers | `nosniff`, `X-Frame-Options: DENY`, `no-referrer`, `no-store`; admin panel CSP `default-src 'self'` (no inline script) | `test_platform.py`, admin E2E |
| Audit | Auth events, admin actions, PC lifecycle, billing, deletions — `audit_logs`, viewable in admin | multiple |
| Privacy | Password reset without account enumeration; in-app account deletion (erases profile, files, VM; keeps payments/audit for legal retention) | `test_security.py` |

## Phase 7 scan results (2026-12-01)
* **pip-audit**: Starlette 0.41, python-multipart 0.0.20, PyJWT 2.10, cryptography 44 and pytest 8.3 had published
  advisories → upgraded (FastAPI 0.165 / Starlette 1.10, python-multipart 0.0.34, PyJWT 2.15.1, cryptography 50.0.2,
  pytest 9.2). Now: **no known vulnerabilities**. CI re-runs the audit on every push.
* **bandit** (`-r app`): 0 high/medium; 3 low, reviewed as false positives (retry-jitter `random`, an internal
  `assert`, an empty-string default).

## Known limitations / operator responsibilities
* Each user is a local administrator of their own Windows VM (needed to install software). A user can therefore break
  their own VM; the NSG still blocks VM-to-VM traffic and inbound internet.
* `LICENSING_ACKNOWLEDGED` is a manual gate; Pocket PC cannot verify your SPLA reporting.
* Admin panel keeps its refresh token in `sessionStorage` (cleared when the tab closes); serve it only over HTTPS
  with the shipped CSP.
* Email verification is not enforced at sign-up (password reset works via email).
* No third-party penetration test has been performed; do one before launch.
