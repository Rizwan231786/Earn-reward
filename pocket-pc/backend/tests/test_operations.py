from __future__ import annotations

from datetime import UTC, datetime, timedelta
from decimal import Decimal

from sqlalchemy import select, update

from app.core.security import hash_token
from app.db.session import get_sessionmaker
from app.models import AuditLog, CloudInstance, Notification, PcSession, ResourceMetric
from app.services import operations
from tests.conftest import add_usage, auth, enable_provisioning, make_admin, register


async def _running_pc(client, jobs, email="alice@example.com"):
    u = await register(client, email=email)
    h = auth(u["tokens"])
    await client.post("/api/v1/pc/start", json={}, headers=h)
    await jobs.drain()
    return h


async def test_cost_overview_and_projection(client, jobs):
    admin = await make_admin(client)
    ah = auth(admin["tokens"])
    await enable_provisioning(client, admin["tokens"], disk_cost_per_gb_month=0.1)
    await _running_pc(client, jobs)
    async with get_sessionmaker()() as db:
        await db.execute(update(CloudInstance).values(hourly_cost_estimate=Decimal("0.0496")))
        await db.commit()
    await add_usage("alice@example.com", 3600, cost="0.05")
    c = (await client.get("/api/v1/admin/costs", headers=ah)).json()
    assert c["compute_mtd"] == "0.05" and c["running_instances"] == 1 and c["burn_rate_per_hour"] == "0.0496"
    assert c["disk_pricing_configured"] is True and Decimal(c["disks_mtd"]) > 0
    assert Decimal(c["projected_month"]) >= Decimal(c["total_mtd"])
    assert c["by_day"][-1]["cost"] == "0.05"


async def test_budget_alert_fires_once_and_can_pause_provisioning(client, jobs):
    admin = await make_admin(client)
    await enable_provisioning(client, admin["tokens"], monthly_budget_usd=1, auto_pause_on_budget=True)
    await register(client)
    await add_usage("alice@example.com", 600, cost="0.85")
    r = await operations.check_budget()
    assert r["fired"] == [80]
    await add_usage("alice@example.com", 600, cost="0.20")
    r = await operations.check_budget()
    assert r["fired"] == [100]
    assert (await operations.check_budget())["fired"] == []  # once per threshold per month
    s = (await client.get("/api/v1/admin/settings", headers=auth(admin["tokens"]))).json()
    assert s["provisioning_enabled"]["value"] is False
    async with get_sessionmaker()() as db:
        kinds = (await db.execute(select(Notification.kind).where(Notification.kind == "budget_alert"))).scalars().all()
        assert len(kinds) == 2  # one per threshold, to the admin
        assert len((await db.execute(select(AuditLog).where(AuditLog.action == "cost.budget_alert"))).scalars().all()) == 2


async def test_unused_free_machines_are_warned_then_removed(client, jobs):
    admin = await make_admin(client)
    await enable_provisioning(client, admin["tokens"])
    h = await _running_pc(client, jobs)
    await client.post("/api/v1/pc/stop", headers=h)
    await jobs.drain()

    async def age(days):
        async with get_sessionmaker()() as db:
            await db.execute(update(PcSession).values(ended_at=datetime.now(UTC) - timedelta(days=days),
                                                      requested_at=datetime.now(UTC) - timedelta(days=days)))
            await db.commit()

    await age(10)
    assert await operations.cleanup_inactive_instances() == {"warned": 0, "deleted": 0}
    await age(25)
    assert await operations.cleanup_inactive_instances() == {"warned": 1, "deleted": 0}
    assert await operations.cleanup_inactive_instances() == {"warned": 0, "deleted": 0}  # warned only once
    await age(31)
    assert await operations.cleanup_inactive_instances() == {"warned": 0, "deleted": 1}
    st = (await client.get("/api/v1/pc/status", headers=h)).json()
    assert st["instance"] is None  # a fresh machine will be created on next START
    await client.post("/api/v1/pc/start", json={}, headers=h)
    await jobs.drain()
    assert (await client.get("/api/v1/pc/status", headers=h)).json()["instance"]["state"] == "running"


async def test_premium_machines_are_never_auto_removed(client, jobs):
    admin = await make_admin(client)
    await enable_provisioning(client, admin["tokens"])
    h = await _running_pc(client, jobs)
    uid = (await client.get("/api/v1/me", headers=h)).json()["id"]
    await client.post(f"/api/v1/admin/users/{uid}/plan", json={"plan_code": "premium_8", "reason": "test grant"}, headers=auth(admin["tokens"]))
    await client.post("/api/v1/pc/stop", headers=h)
    await jobs.drain()
    async with get_sessionmaker()() as db:
        await db.execute(update(PcSession).values(ended_at=datetime.now(UTC) - timedelta(days=400)))
        await db.commit()
    assert await operations.cleanup_inactive_instances() == {"warned": 0, "deleted": 0}


async def test_metrics_from_agent(client, jobs):
    admin = await make_admin(client)
    await enable_provisioning(client, admin["tokens"])
    h = await _running_pc(client, jobs)
    assert (await client.get("/api/v1/pc/metrics", headers=h)).json() == {"latest": None}
    async with get_sessionmaker()() as db:
        inst = (await db.execute(select(CloudInstance))).scalar_one()
        inst.agent_token_hash = hash_token("agent-" + "t" * 30)
        await db.commit()
    for cpu in (10.0, 55.5):
        await client.post("/api/v1/agent/heartbeat", headers={"X-Agent-Token": "agent-" + "t" * 30},
                          json={"agent_version": "1.0.0", "cpu_percent": cpu, "ram_used_mb": 2048, "disk_used_gb": 1.5, "idle_seconds": 0})
    latest = (await client.get("/api/v1/pc/metrics", headers=h)).json()["latest"]
    assert latest["cpu_percent"] == 55.5 and latest["ram_total_mb"] == 4096
    series = (await client.get(f"/api/v1/admin/instances/{inst.id}/metrics?hours=1", headers=auth(admin["tokens"]))).json()
    assert [p["cpu"] for p in series["points"]] == [10.0, 55.5]
    async with get_sessionmaker()() as db:
        await db.execute(update(ResourceMetric).values(recorded_at=datetime.now(UTC) - timedelta(days=40)))
        await db.commit()
    assert (await operations.purge_old_data())["metrics"] == 2


async def test_payments_listing_requires_finance_or_support(client):
    fin = await make_admin(client, role="finance", email="fin@example.com")
    u = await register(client)
    assert (await client.get("/api/v1/admin/payments", headers=auth(fin["tokens"]))).json()["total"] == 0
    assert (await client.get("/api/v1/admin/payments", headers=auth(u["tokens"]))).status_code == 403
