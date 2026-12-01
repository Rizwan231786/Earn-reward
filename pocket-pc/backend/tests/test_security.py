"""Security regression tests: route-wide auth sweeps, token forgery, cross-user access, reset & deletion."""
from __future__ import annotations

import logging
import re
import time
import uuid

import jwt
import pytest
from sqlalchemy import select

from app.db.session import get_sessionmaker
from app.main import create_app
from app.models import AuditLog, CloudInstance, PasswordReset, RefreshToken, User
from tests.conftest import STRONG_PASSWORD, auth, enable_provisioning, make_admin, register

# Endpoints that are intentionally reachable without a user access token.
PUBLIC = {
    ("GET", "/health"), ("GET", "/ready"), ("GET", "/api/v1/plans"),
    ("POST", "/api/v1/auth/register"), ("POST", "/api/v1/auth/login"), ("POST", "/api/v1/auth/refresh"),
    ("POST", "/api/v1/auth/password-reset/request"), ("POST", "/api/v1/auth/password-reset/confirm"),
    ("POST", "/api/v1/agent/heartbeat"),            # per-VM agent token
    ("POST", "/api/v1/billing/google-play/rtdn"),   # shared-secret push URL
}
DUMMY = str(uuid.uuid4())


def _routes():
    """Every HTTP operation the app exposes, from its OpenAPI document (WebSocket auth is tested separately)."""
    for path, ops in create_app().openapi()["paths"].items():
        for method in ops:
            if method.upper() in ("GET", "POST", "PUT", "PATCH", "DELETE"):
                yield method.upper(), path


def _fill(path: str) -> str:
    return re.sub(r"\{[^}]+\}", DUMMY, path)


async def test_every_non_public_route_requires_a_token(client):
    checked = 0
    for method, path in _routes():
        if (method, path) in PUBLIC:
            continue
        r = await client.request(method, _fill(path), json={})
        assert r.status_code == 401, f"{method} {path} -> {r.status_code}"
        checked += 1
    assert checked > 40


async def test_every_admin_route_refuses_normal_users(client):
    u = await register(client)
    h = auth(u["tokens"])
    checked = 0
    for method, path in _routes():
        if path.startswith("/api/v1/admin"):
            r = await client.request(method, _fill(path), json={}, headers=h)
            assert r.status_code == 403, f"{method} {path} -> {r.status_code}"
            checked += 1
    assert checked >= 20


async def test_public_routes_are_listed_explicitly():
    # A new unauthenticated route must be added to PUBLIC on purpose.
    all_routes = set(_routes())
    assert PUBLIC <= all_routes


async def test_forged_tokens_rejected(client, settings):
    data = await register(client)
    claims = jwt.decode(data["tokens"]["access_token"], options={"verify_signature": False})
    none_alg = jwt.encode(claims, key=None, algorithm="none")
    wrong_type = jwt.encode({**claims, "typ": "refresh"}, settings.jwt_secret, algorithm="HS256")
    wrong_iss = jwt.encode({**claims, "iss": "evil"}, settings.jwt_secret, algorithm="HS256")
    future_admin = jwt.encode({**claims, "roles": ["superadmin"]}, settings.jwt_secret, algorithm="HS256")
    for tok in (none_alg, wrong_type, wrong_iss, "", "a.b.c"):
        r = await client.get("/api/v1/me", headers={"Authorization": f"Bearer {tok}"})
        assert r.status_code == 401
    # Role claims in the token are never trusted for authorization; the database decides.
    r = await client.get("/api/v1/admin/stats", headers={"Authorization": f"Bearer {future_admin}"})
    assert r.status_code == 403


async def test_cross_user_access_is_impossible(client, jobs):
    admin = await make_admin(client)
    await enable_provisioning(client, admin["tokens"])
    a = await register(client, email="a@example.com")
    b = await register(client, email="b@example.com")
    ha, hb = auth(a["tokens"]), auth(b["tokens"])
    await client.post("/api/v1/pc/start", json={}, headers=ha)
    await jobs.drain()
    # B sees none of A's machine, sessions or usage, and cannot stop or connect to it.
    st = (await client.get("/api/v1/pc/status", headers=hb)).json()
    assert st["instance"] is None and st["active_session"] is None
    assert (await client.get("/api/v1/me/sessions", headers=hb)).json()["total"] == 0
    assert (await client.post("/api/v1/pc/stop", headers=hb)).status_code == 404
    assert (await client.post("/api/v1/desktop/token", json={"width": 800, "height": 600}, headers=hb)).status_code == 409
    assert (await client.get("/api/v1/pc/status", headers=ha)).json()["active_session"]["state"] == "ready"


async def test_secrets_never_leak_into_responses_or_audit(client, jobs, caplog):
    caplog.set_level(logging.DEBUG)
    admin = await make_admin(client)
    await enable_provisioning(client, admin["tokens"])
    u = await register(client)
    h = auth(u["tokens"])
    await client.post("/api/v1/pc/start", json={}, headers=h)
    await jobs.drain()
    async with get_sessionmaker()() as db:
        from app.core import crypto

        pw = crypto.decrypt_json((await db.execute(select(CloudInstance))).scalar_one().rdp_credentials_enc)["password"]
        audit_blob = " ".join(str(a.details) for a in (await db.execute(select(AuditLog))).scalars())
        token_rows = (await db.execute(select(RefreshToken.token_hash))).scalars().all()
    responses = [await client.get(p, headers=h) for p in ("/api/v1/pc/status", "/api/v1/me", "/api/v1/me/sessions")]
    responses.append(await client.get(f"/api/v1/admin/users?q=alice", headers=auth(admin["tokens"])))
    for r in responses:
        assert pw not in r.text and STRONG_PASSWORD not in r.text
    assert pw not in audit_blob and STRONG_PASSWORD not in audit_blob and pw not in caplog.text
    assert u["tokens"]["refresh_token"] not in token_rows  # stored hashed


async def test_password_reset_flow(client, caplog):
    caplog.set_level(logging.WARNING, logger="pocketpc.email")
    await register(client)
    # Same answer whether or not the account exists (no enumeration).
    r1 = await client.post("/api/v1/auth/password-reset/request", json={"email": "alice@example.com"})
    r2 = await client.post("/api/v1/auth/password-reset/request", json={"email": "nobody@example.com"})
    assert r1.status_code == r2.status_code == 202 and r1.json() == r2.json()
    code = re.search(r"reset code is (\d{6})", caplog.text).group(1)  # dev mode logs the email instead of sending
    bad = await client.post("/api/v1/auth/password-reset/confirm",
                            json={"email": "alice@example.com", "code": f"{(int(code) + 1) % 1000000:06d}", "new_password": "Brand-New-Pass-77"})
    assert bad.status_code == 401
    ok = await client.post("/api/v1/auth/password-reset/confirm",
                           json={"email": "alice@example.com", "code": code, "new_password": "Brand-New-Pass-77"})
    assert ok.status_code == 204
    again = await client.post("/api/v1/auth/password-reset/confirm",
                              json={"email": "alice@example.com", "code": code, "new_password": "Another-Pass-88"})
    assert again.status_code == 401  # single use
    assert (await client.post("/api/v1/auth/login", json={"email": "alice@example.com", "password": "Brand-New-Pass-77"})).status_code == 200


async def test_reset_code_attempts_are_limited(client, caplog):
    caplog.set_level(logging.WARNING, logger="pocketpc.email")
    await register(client)
    await client.post("/api/v1/auth/password-reset/request", json={"email": "alice@example.com"})
    code = re.search(r"reset code is (\d{6})", caplog.text).group(1)
    wrong = f"{(int(code) + 7) % 1000000:06d}"
    for _ in range(5):
        await client.post("/api/v1/auth/password-reset/confirm", json={"email": "alice@example.com", "code": wrong, "new_password": "Brand-New-Pass-77"})
    r = await client.post("/api/v1/auth/password-reset/confirm", json={"email": "alice@example.com", "code": code, "new_password": "Brand-New-Pass-77"})
    assert r.status_code == 401  # even the right code is dead after 5 wrong tries
    async with get_sessionmaker()() as db:
        assert (await db.execute(select(PasswordReset.code_hash))).scalar_one() != code


async def test_account_deletion(client, jobs, files_root=None):
    admin = await make_admin(client)
    await enable_provisioning(client, admin["tokens"])
    u = await register(client)
    h = auth(u["tokens"])
    await client.put("/api/v1/files/content?path=/doc.txt", content=b"personal", headers=h)
    await client.post("/api/v1/pc/start", json={}, headers=h)
    await jobs.drain()
    r = await client.post("/api/v1/me/delete", json={"password": "wrong", "confirm": True}, headers=h)
    assert r.status_code == 401
    r = await client.post("/api/v1/me/delete", json={"password": STRONG_PASSWORD, "confirm": True}, headers=h)
    assert r.status_code == 204
    results = await jobs.drain()
    assert ("pocketpc.stop_session", "stopped") in results and ("pocketpc.erase_instance", "deleted") in results
    assert (await client.get("/api/v1/me", headers=h)).status_code == 401
    assert (await client.post("/api/v1/auth/login", json={"email": "alice@example.com", "password": STRONG_PASSWORD})).status_code == 401
    async with get_sessionmaker()() as db:
        user = (await db.execute(select(User).where(User.status == "deleted"))).scalar_one()
        assert user.email.endswith("@deleted.invalid") and user.profile.display_name == "Deleted user"
        assert (await db.execute(select(CloudInstance.state))).scalar_one() == "deleted"
    # The email can be used to sign up again as a brand-new account.
    await register(client)
