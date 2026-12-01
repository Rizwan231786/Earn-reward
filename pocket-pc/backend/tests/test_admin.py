from __future__ import annotations

from sqlalchemy import select

from app.db.session import get_sessionmaker
from app.models import AuditLog, ProviderCredential
from tests.conftest import STRONG_PASSWORD, add_usage, auth, make_admin, register


async def test_non_admin_is_forbidden(client):
    data = await register(client)
    for path in ("/api/v1/admin/stats", "/api/v1/admin/users", "/api/v1/admin/audit", "/api/v1/admin/settings"):
        r = await client.get(path, headers=auth(data["tokens"]))
        assert r.status_code == 403, path
    assert (await client.get("/api/v1/admin/stats")).status_code == 401


async def test_role_hierarchy(client):
    sup = await make_admin(client, role="support", email="sup@example.com")
    fin = await make_admin(client, role="finance", email="fin@example.com")
    adm = await make_admin(client, role="admin", email="adm@example.com")
    # support: users yes, settings write no, audit no, credentials no
    assert (await client.get("/api/v1/admin/users", headers=auth(sup["tokens"]))).status_code == 200
    assert (await client.patch("/api/v1/admin/settings", json={"maintenance_mode": True}, headers=auth(sup["tokens"]))).status_code == 403
    assert (await client.get("/api/v1/admin/audit", headers=auth(sup["tokens"]))).status_code == 403
    # finance: stats & reports yes, users no
    assert (await client.get("/api/v1/admin/stats", headers=auth(fin["tokens"]))).status_code == 200
    assert (await client.get("/api/v1/admin/reports/usage", headers=auth(fin["tokens"]))).status_code == 200
    assert (await client.get("/api/v1/admin/users", headers=auth(fin["tokens"]))).status_code == 403
    # admin: audit yes, role grant no, credential create no
    assert (await client.get("/api/v1/admin/audit", headers=auth(adm["tokens"]))).status_code == 200
    r = await client.get("/api/v1/admin/users?q=sup", headers=auth(adm["tokens"]))
    uid = r.json()["items"][0]["id"]
    assert (await client.put(f"/api/v1/admin/users/{uid}/role", json={"role": "admin"}, headers=auth(adm["tokens"]))).status_code == 403


async def test_stats_and_usage_report(client):
    admin = await make_admin(client)
    await register(client)
    await add_usage("alice@example.com", 600, cost="0.05")
    st = (await client.get("/api/v1/admin/stats", headers=auth(admin["tokens"]))).json()
    assert st["users_total"] == 2 and st["subscriptions_by_plan"] == {"free": 2}
    assert st["minutes_today"] == 10 and st["estimated_cost_month"] == "0.05"
    assert len(st["signups_14d"]) == 14 and st["signups_14d"][-1]["count"] == 2
    rep = (await client.get("/api/v1/admin/reports/usage?days=7", headers=auth(admin["tokens"]))).json()
    assert rep["days"][-1] == {**rep["days"][-1], "minutes": 10, "active_users": 1}
    assert rep["by_plan"] == [{"plan": "free", "minutes": 10, "cost_estimate": "0.05"}]


async def test_user_search_detail_suspend_and_plan_change(client):
    admin = await make_admin(client)
    ah = auth(admin["tokens"])
    data = await register(client)
    page = (await client.get("/api/v1/admin/users?q=alice", headers=ah)).json()
    assert page["total"] == 1 and page["items"][0]["plan_code"] == "free"
    uid = page["items"][0]["id"]

    detail = (await client.get(f"/api/v1/admin/users/{uid}", headers=ah)).json()
    assert detail["subscription"]["plan"]["code"] == "free" and detail["instance"] is None

    r = await client.post(f"/api/v1/admin/users/{uid}/plan", json={"plan_code": "premium_8", "reason": "promo", "period_days": 30}, headers=ah)
    assert r.status_code == 200 and r.json()["plan"]["code"] == "premium_8" and r.json()["source"] == "admin"
    sub = (await client.get("/api/v1/me/subscription", headers=auth(data["tokens"]))).json()
    assert sub["plan"]["code"] == "premium_8"

    r = await client.post(f"/api/v1/admin/users/{uid}/status", json={"status": "suspended", "reason": "abuse"}, headers=ah)
    assert r.status_code == 200
    # Suspended: access token rejected, refresh revoked, login blocked.
    assert (await client.get("/api/v1/me", headers=auth(data["tokens"]))).status_code == 401
    assert (await client.post("/api/v1/auth/refresh", json={"refresh_token": data["tokens"]["refresh_token"]})).status_code == 401
    r = await client.post("/api/v1/auth/login", json={"email": "alice@example.com", "password": STRONG_PASSWORD})
    assert r.status_code == 403

    async with get_sessionmaker()() as db:
        actions = (await db.execute(select(AuditLog.action).where(AuditLog.actor_type == "admin"))).scalars().all()
    assert {"admin.user.plan", "admin.user.status"} <= set(actions)


async def test_admin_cannot_suspend_self(client):
    admin = await make_admin(client)
    me = (await client.get("/api/v1/me", headers=auth(admin["tokens"]))).json()
    r = await client.post(f"/api/v1/admin/users/{me['id']}/status", json={"status": "suspended", "reason": "oops"},
                          headers=auth(admin["tokens"]))
    assert r.status_code == 403


async def test_plan_crud_and_validation(client):
    admin = await make_admin(client, role="admin")
    ah = auth(admin["tokens"])
    body = {"code": "student", "name": "Student", "vcpus": 2, "ram_mb": 8192, "storage_gb": 20,
            "daily_minutes": 120, "max_session_minutes": 120, "price_amount": "2.99", "instance_sizes": {"azure": "Standard_B2ms"}}
    r = await client.post("/api/v1/admin/plans", json=body, headers=ah)
    assert r.status_code == 201
    pid = r.json()["id"]
    assert (await client.post("/api/v1/admin/plans", json=body, headers=ah)).status_code == 409
    assert (await client.post("/api/v1/admin/plans", json={**body, "code": "x y", "ram_mb": 10}, headers=ah)).status_code == 422
    r = await client.patch(f"/api/v1/admin/plans/{pid}", json={"daily_minutes": None, "price_amount": "3.49"}, headers=ah)
    assert r.json()["daily_minutes"] is None and r.json()["price_amount"] == "3.49"
    public = [p["code"] for p in (await client.get("/api/v1/plans")).json()]
    assert "student" in public
    await client.patch(f"/api/v1/admin/plans/{pid}", json={"is_public": False}, headers=ah)
    public = [p["code"] for p in (await client.get("/api/v1/plans")).json()]
    assert "student" not in public


async def test_cannot_deactivate_last_free_plan(client):
    admin = await make_admin(client)
    ah = auth(admin["tokens"])
    free = next(p for p in (await client.get("/api/v1/admin/plans", headers=ah)).json() if p["code"] == "free")
    r = await client.patch(f"/api/v1/admin/plans/{free['id']}", json={"is_active": False}, headers=ah)
    assert r.status_code == 400 and r.json()["error"]["code"] == "free_plan_required"


async def test_settings_validation(client):
    admin = await make_admin(client)
    ah = auth(admin["tokens"])
    assert (await client.patch("/api/v1/admin/settings", json={"nope": 1}, headers=ah)).status_code == 422
    assert (await client.patch("/api/v1/admin/settings", json={"boot_timeout_minutes": 999}, headers=ah)).status_code == 422
    r = await client.patch("/api/v1/admin/settings", json={"boot_timeout_minutes": 20}, headers=ah)
    assert r.json()["boot_timeout_minutes"]["value"] == 20


async def test_provider_credentials_encrypted_and_never_returned(client):
    admin = await make_admin(client)
    ah = auth(admin["tokens"])
    body = {"provider": "azure", "label": "prod", "config": {"region": "westeurope"},
            "secrets": {"tenant_id": "t", "client_id": "c", "client_secret": "SUPER-SECRET-VALUE", "subscription_id": "s"}}
    r = await client.post("/api/v1/admin/provider-credentials", json=body, headers=ah)
    assert r.status_code == 201
    assert "SUPER-SECRET-VALUE" not in r.text
    assert r.json()["secret_keys"] == ["client_id", "client_secret", "subscription_id", "tenant_id"]
    listing = await client.get("/api/v1/admin/provider-credentials", headers=ah)
    assert "SUPER-SECRET-VALUE" not in listing.text
    # second credential deactivates the first
    await client.post("/api/v1/admin/provider-credentials", json={**body, "label": "prod2"}, headers=ah)
    async with get_sessionmaker()() as db:
        rows = (await db.execute(select(ProviderCredential))).scalars().all()
        assert sorted(r.is_active for r in rows) == [False, True]
        assert all(b"SUPER-SECRET-VALUE" not in r.encrypted_payload for r in rows)
        audit_details = (await db.execute(select(AuditLog.details).where(AuditLog.action == "admin.credentials.create"))).scalars().all()
        assert all("SUPER-SECRET-VALUE" not in str(d) for d in audit_details)
    r = await client.post("/api/v1/admin/provider-credentials", json={**body, "secrets": {"tenant_id": "t"}}, headers=ah)
    assert r.status_code == 422


async def test_role_grant_by_superadmin_revokes_target_sessions(client):
    admin = await make_admin(client)
    data = await register(client)
    uid = (await client.get("/api/v1/me", headers=auth(data["tokens"]))).json()["id"]
    r = await client.put(f"/api/v1/admin/users/{uid}/role", json={"role": "support"}, headers=auth(admin["tokens"]))
    assert r.status_code == 200 and r.json()["admin_role"] == "support"
    assert (await client.post("/api/v1/auth/refresh", json={"refresh_token": data["tokens"]["refresh_token"]})).status_code == 401
    r = await client.put(f"/api/v1/admin/users/{uid}/role", json={"role": None}, headers=auth(admin["tokens"]))
    assert r.json()["admin_role"] is None


async def test_audit_log_filter(client):
    admin = await make_admin(client)
    await client.patch("/api/v1/admin/settings", json={"maintenance_mode": True}, headers=auth(admin["tokens"]))
    r = (await client.get("/api/v1/admin/audit?action=admin.settings", headers=auth(admin["tokens"]))).json()
    assert r["total"] == 1 and r["items"][0]["details"]["maintenance_mode"] == {"from": False, "to": True}
