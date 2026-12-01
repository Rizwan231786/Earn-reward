from __future__ import annotations

import time

import jwt
from sqlalchemy import func, select

from app.db.session import get_sessionmaker
from app.models import AuditLog, RefreshToken, Subscription, User
from tests.conftest import STRONG_PASSWORD, auth, register


async def test_register_creates_user_profile_and_free_subscription(client):
    data = await register(client)
    assert data["user"]["email"] == "alice@example.com"
    assert data["user"]["profile"]["display_name"] == "Alice"
    assert data["tokens"]["token_type"] == "bearer"
    async with get_sessionmaker()() as db:
        user = (await db.execute(select(User))).scalar_one()
        assert user.password_hash.startswith("$argon2id$")
        assert STRONG_PASSWORD not in user.password_hash
        sub = (await db.execute(select(Subscription).where(Subscription.user_id == user.id))).scalar_one()
        assert sub.plan.code == "free" and sub.status == "active"
        assert (await db.execute(select(func.count()).select_from(AuditLog).where(AuditLog.action == "auth.register"))).scalar() == 1


async def test_register_duplicate_email_case_insensitive(client):
    await register(client)
    r = await client.post("/api/v1/auth/register", json={
        "email": "ALICE@example.com", "password": STRONG_PASSWORD, "display_name": "A", "accept_terms": True})
    assert r.status_code == 409
    assert r.json()["error"]["code"] == "email_taken"


async def test_register_rejects_weak_password_and_unaccepted_terms(client):
    r = await client.post("/api/v1/auth/register", json={
        "email": "b@example.com", "password": "alllowercase", "display_name": "B", "accept_terms": True})
    assert r.status_code == 422
    r = await client.post("/api/v1/auth/register", json={
        "email": "b@example.com", "password": STRONG_PASSWORD, "display_name": "B", "accept_terms": False})
    assert r.status_code == 422


async def test_login_success_and_failure(client):
    await register(client)
    r = await client.post("/api/v1/auth/login", json={"email": "Alice@Example.com", "password": STRONG_PASSWORD})
    assert r.status_code == 200
    r = await client.post("/api/v1/auth/login", json={"email": "alice@example.com", "password": "wrong-password"})
    assert r.status_code == 401
    assert r.json()["error"]["code"] == "invalid_credentials"
    r = await client.post("/api/v1/auth/login", json={"email": "nobody@example.com", "password": "x"})
    assert r.status_code == 401


async def test_account_lockout_after_repeated_failures(client):
    await register(client)
    for _ in range(8):
        r = await client.post("/api/v1/auth/login", json={"email": "alice@example.com", "password": "bad"})
        assert r.status_code == 401
    r = await client.post("/api/v1/auth/login", json={"email": "alice@example.com", "password": STRONG_PASSWORD})
    assert r.status_code == 403
    assert r.json()["error"]["code"] == "account_locked"


async def test_me_requires_valid_token(client):
    data = await register(client)
    assert (await client.get("/api/v1/me")).status_code == 401
    assert (await client.get("/api/v1/me", headers={"Authorization": "Bearer garbage"})).status_code == 401
    r = await client.get("/api/v1/me", headers=auth(data["tokens"]))
    assert r.status_code == 200 and r.json()["email"] == "alice@example.com"


async def test_expired_and_tampered_access_tokens_rejected(client, settings):
    data = await register(client)
    payload = jwt.decode(data["tokens"]["access_token"], options={"verify_signature": False})
    payload["exp"] = int(time.time()) - 5
    expired = jwt.encode(payload, settings.jwt_secret, algorithm="HS256")
    r = await client.get("/api/v1/me", headers={"Authorization": f"Bearer {expired}"})
    assert r.status_code == 401 and r.json()["error"]["code"] == "token_expired"
    forged = jwt.encode({**payload, "exp": int(time.time()) + 600}, "another-secret-" + "y" * 40, algorithm="HS256")
    r = await client.get("/api/v1/me", headers={"Authorization": f"Bearer {forged}"})
    assert r.status_code == 401 and r.json()["error"]["code"] == "invalid_token"


async def test_refresh_rotation_and_reuse_detection(client):
    data = await register(client)
    rt1 = data["tokens"]["refresh_token"]
    r = await client.post("/api/v1/auth/refresh", json={"refresh_token": rt1})
    assert r.status_code == 200
    rt2 = r.json()["refresh_token"]
    assert rt2 != rt1
    # Reusing rt1 is treated as theft: the whole family (including rt2) is revoked.
    r = await client.post("/api/v1/auth/refresh", json={"refresh_token": rt1})
    assert r.status_code == 401 and r.json()["error"]["code"] == "refresh_token_reused"
    r = await client.post("/api/v1/auth/refresh", json={"refresh_token": rt2})
    assert r.status_code == 401
    async with get_sessionmaker()() as db:
        rows = (await db.execute(select(RefreshToken))).scalars().all()
        assert len(rows) == 2 and all(t.revoked_at is not None for t in rows)
        # Raw tokens are never stored.
        assert all(t.token_hash not in (rt1, rt2) for t in rows)


async def test_logout_revokes_refresh_token(client):
    data = await register(client)
    r = await client.post("/api/v1/auth/logout", json={"refresh_token": data["tokens"]["refresh_token"]},
                          headers=auth(data["tokens"]))
    assert r.status_code == 204
    r = await client.post("/api/v1/auth/refresh", json={"refresh_token": data["tokens"]["refresh_token"]})
    assert r.status_code == 401


async def test_change_password_revokes_sessions(client):
    data = await register(client)
    h = auth(data["tokens"])
    r = await client.post("/api/v1/me/password", json={"current_password": "nope", "new_password": "New-Password-123"}, headers=h)
    assert r.status_code == 401
    r = await client.post("/api/v1/me/password", json={"current_password": STRONG_PASSWORD, "new_password": "New-Password-123"}, headers=h)
    assert r.status_code == 204
    r = await client.post("/api/v1/auth/refresh", json={"refresh_token": data["tokens"]["refresh_token"]})
    assert r.status_code == 401
    r = await client.post("/api/v1/auth/login", json={"email": "alice@example.com", "password": "New-Password-123"})
    assert r.status_code == 200
