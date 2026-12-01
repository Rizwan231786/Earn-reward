from __future__ import annotations

from tests.conftest import add_usage, auth, make_admin, register


async def test_subscription_and_usage_summary(client):
    data = await register(client)
    h = auth(data["tokens"])
    sub = (await client.get("/api/v1/me/subscription", headers=h)).json()
    assert sub["plan"]["code"] == "free" and sub["status"] == "active"

    u = (await client.get("/api/v1/me/usage", headers=h)).json()
    assert u["today_seconds"] == 0 and u["remaining_minutes"] == 30

    await add_usage("alice@example.com", 12 * 60)
    await add_usage("alice@example.com", 100 * 60, days_ago=40)  # outside this month/day: ignored for daily
    u = (await client.get("/api/v1/me/usage", headers=h)).json()
    assert u["today_seconds"] == 720
    assert u["remaining_today_minutes"] == 18
    assert u["remaining_minutes"] == 18

    daily = (await client.get("/api/v1/me/usage/daily?days=7", headers=h)).json()
    assert len(daily) == 7 and daily[-1]["seconds"] == 720

    sessions = (await client.get("/api/v1/me/sessions", headers=h)).json()
    assert sessions["total"] == 2 and sessions["items"][0]["billable_seconds"] == 720


async def test_pc_status_is_honest_when_provisioning_disabled(client):
    data = await register(client)
    st = (await client.get("/api/v1/pc/status", headers=auth(data["tokens"]))).json()
    assert st["provisioning_available"] is False
    assert st["unavailable_reason"] == "provisioning_disabled"
    assert st["instance"] is None and st["active_session"] is None
    assert st["plan"]["code"] == "free"


async def test_pc_status_unavailable_without_provider(client, settings, monkeypatch):
    monkeypatch.setattr(settings, "cloud_provider", "azure")  # azure selected but no credentials stored
    monkeypatch.setattr(settings, "licensing_acknowledged", True)
    admin = await make_admin(client)
    data = await register(client)
    await client.patch("/api/v1/admin/settings", json={"provisioning_enabled": True}, headers=auth(admin["tokens"]))
    st = (await client.get("/api/v1/pc/status", headers=auth(data["tokens"]))).json()
    assert st["provisioning_available"] is False and st["unavailable_reason"] == "provider_not_configured"


async def test_pc_status_reflects_settings_and_quota(client):
    admin = await make_admin(client)
    ah = auth(admin["tokens"])
    data = await register(client)
    h = auth(data["tokens"])
    r = await client.patch("/api/v1/admin/settings", json={"provisioning_enabled": True}, headers=ah)
    assert r.status_code == 200
    st = (await client.get("/api/v1/pc/status", headers=h)).json()
    assert st["provisioning_available"] is True and st["unavailable_reason"] is None

    await add_usage("alice@example.com", 30 * 60)
    st = (await client.get("/api/v1/pc/status", headers=h)).json()
    assert st["provisioning_available"] is False and st["unavailable_reason"] == "quota_exhausted"

    await client.patch("/api/v1/admin/settings", json={"maintenance_mode": True, "maintenance_message": "Back at 5pm"}, headers=ah)
    st = (await client.get("/api/v1/pc/status", headers=h)).json()
    assert st["unavailable_reason"] == "maintenance" and st["maintenance_message"] == "Back at 5pm"


async def test_registration_can_be_closed(client):
    admin = await make_admin(client)
    await client.patch("/api/v1/admin/settings", json={"registration_enabled": False}, headers=auth(admin["tokens"]))
    r = await client.post("/api/v1/auth/register", json={"email": "z@example.com", "password": "Correct-Horse-9",
                                                         "display_name": "Z", "accept_terms": True})
    assert r.status_code == 403 and r.json()["error"]["code"] == "registration_closed"


async def test_support_ticket_and_admin_reply_creates_notification(client):
    admin = await make_admin(client, role="support")
    data = await register(client)
    h = auth(data["tokens"])
    r = await client.post("/api/v1/me/support", json={"category": "connection", "subject": "Cannot connect",
                                                      "message": "The desktop never loads on 4G."}, headers=h)
    assert r.status_code == 201
    tid = r.json()["id"]
    tickets = (await client.get("/api/v1/admin/support?status=open", headers=auth(admin["tokens"]))).json()
    assert tickets["total"] == 1
    r = await client.post(f"/api/v1/admin/support/{tid}/reply", json={"reply": "Try Basic mode."}, headers=auth(admin["tokens"]))
    assert r.status_code == 200 and r.json()["status"] == "closed"
    notes = (await client.get("/api/v1/me/notifications?unread_only=true", headers=h)).json()
    assert len(notes) == 1 and notes[0]["body"] == "Try Basic mode."
    r = await client.post(f"/api/v1/me/notifications/{notes[0]['id']}/read", headers=h)
    assert r.json()["read_at"] is not None
    mine = (await client.get("/api/v1/me/support", headers=h)).json()
    assert mine[0]["admin_reply"] == "Try Basic mode."


async def test_cannot_read_other_users_notifications(client):
    a = await register(client, email="a@example.com")
    b = await register(client, email="b@example.com")
    sup = await make_admin(client, role="support")
    r = await client.post("/api/v1/me/support", json={"category": "other", "subject": "Hello", "message": "Hello there friends"},
                          headers=auth(a["tokens"]))
    await client.post(f"/api/v1/admin/support/{r.json()['id']}/reply", json={"reply": "hi"}, headers=auth(sup["tokens"]))
    nid = (await client.get("/api/v1/me/notifications", headers=auth(a["tokens"]))).json()[0]["id"]
    r = await client.post(f"/api/v1/me/notifications/{nid}/read", headers=auth(b["tokens"]))
    assert r.status_code == 404
