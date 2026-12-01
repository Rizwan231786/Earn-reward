"""Full START/STOP/RESTART lifecycle with the labelled development provider, real PostgreSQL and Redis."""
from __future__ import annotations

from datetime import UTC, datetime, timedelta

from sqlalchemy import select

from app.cloud import factory
from app.cloud.base import CapacityError, ProviderError, TransientProviderError
from app.cloud.dev import DEV_OS_LABEL, DevProvider
from app.core import crypto
from app.core.security import hash_token
from app.db.session import get_sessionmaker
from app.models import AuditLog, CloudInstance, Notification, PcSession, UsageRecord, User
from app.services import orchestrator
from tests.conftest import add_usage, auth, enable_provisioning, make_admin, register


async def _setup(client, **settings):
    admin = await make_admin(client)
    await enable_provisioning(client, admin["tokens"], **settings)
    user = await register(client)
    return admin, user, auth(user["tokens"])


async def _status(client, h):
    return (await client.get("/api/v1/pc/status", headers=h)).json()


async def test_full_start_meter_stop_cycle(client, jobs):
    _, _, h = await _setup(client)
    st = await _status(client, h)
    assert st["provisioning_available"] is True

    r = await client.post("/api/v1/pc/start", json={"performance_mode": "balanced"}, headers=h)
    assert r.status_code == 202 and r.json()["state"] == "queued"
    results = await jobs.drain()
    assert ("pocketpc.provision_session", "ready") in results

    st = await _status(client, h)
    assert st["active_session"]["state"] == "ready" and st["active_session"]["progress"] == 100
    inst = st["instance"]
    assert inst["is_simulated"] is True and inst["os_image"] == DEV_OS_LABEL and inst["state"] == "running"
    assert inst["instance_size"] == "dev-2c-4g" and inst["ram_mb"] == 4096

    async with get_sessionmaker()() as db:
        row = (await db.execute(select(CloudInstance))).scalar_one()
        creds = crypto.decrypt_json(row.rdp_credentials_enc)
        assert creds["username"] == "pocketpc" and len(creds["password"]) >= 20
        assert row.bootstrap_version == 1 and row.agent_token_hash
        # Pretend the session has been running 10 minutes, then meter.
        s = (await db.execute(select(PcSession))).scalars().one()
        s.metered_at = datetime.now(UTC) - timedelta(minutes=10)
        await db.commit()
    await orchestrator.meter_sessions()
    u = (await client.get("/api/v1/me/usage", headers=h)).json()
    assert 599 <= u["today_seconds"] <= 602 and u["remaining_minutes"] == 20

    r = await client.post("/api/v1/pc/stop", headers=h)
    assert r.status_code == 202 and r.json()["state"] == "stopping"
    await jobs.drain()
    st = await _status(client, h)
    assert st["active_session"] is None and st["instance"]["state"] == "stopped"
    async with get_sessionmaker()() as db:
        row = (await db.execute(select(CloudInstance))).scalar_one()
        assert row.rdp_credentials_enc is None  # credentials die with the session
        s = (await db.execute(select(PcSession))).scalars().one()
        assert s.state == "stopped" and s.stop_reason == "user" and s.billable_seconds >= 600
        actions = set((await db.execute(select(AuditLog.action))).scalars().all())
        assert {"pc.start", "pc.ready", "pc.stop", "pc.stopped"} <= actions

    # Second start reuses the same machine (persistent storage), no new instance.
    await client.post("/api/v1/pc/start", json={}, headers=h)
    await jobs.drain()
    async with get_sessionmaker()() as db:
        assert len((await db.execute(select(CloudInstance))).scalars().all()) == 1
    assert (await _status(client, h))["active_session"]["state"] == "ready"


async def test_double_start_and_stop_without_session(client, jobs):
    _, _, h = await _setup(client)
    assert (await client.post("/api/v1/pc/stop", headers=h)).status_code == 404
    assert (await client.post("/api/v1/pc/start", json={}, headers=h)).status_code == 202
    r = await client.post("/api/v1/pc/start", json={}, headers=h)
    assert r.status_code == 409 and r.json()["error"]["code"] == "session_active"


async def test_start_refused_when_unavailable_or_quota_used(client, jobs):
    user = await register(client)
    h = auth(user["tokens"])
    r = await client.post("/api/v1/pc/start", json={}, headers=h)
    assert r.status_code == 503 and r.json()["error"]["code"] == "provisioning_disabled"
    admin = await make_admin(client)
    await enable_provisioning(client, admin["tokens"])
    await add_usage("alice@example.com", 30 * 60)
    r = await client.post("/api/v1/pc/start", json={}, headers=h)
    assert r.status_code == 402 and r.json()["error"]["code"] == "quota_exhausted"


async def test_cancel_while_queued(client, jobs):
    _, _, h = await _setup(client)
    await client.post("/api/v1/pc/start", json={}, headers=h)
    r = await client.post("/api/v1/pc/stop", headers=h)
    assert r.json()["state"] == "stopped"
    jobs.jobs.clear()
    assert (await _status(client, h))["active_session"] is None


async def test_cancel_during_provisioning_stops_compute(client, jobs):
    _, _, h = await _setup(client)
    await client.post("/api/v1/pc/start", json={}, headers=h)
    await orchestrator.dispatch_queue()  # -> provisioning
    await client.post("/api/v1/pc/stop", headers=h)  # user cancels before the worker runs
    results = await jobs.drain()
    assert ("pocketpc.provision_session", "skipped") in results
    st = await _status(client, h)
    assert st["active_session"] is None


async def test_queue_respects_capacity_and_priority(client, jobs):
    admin, free_user, fh = await _setup(client, max_concurrent_instances=1)
    prem = await register(client, email="pat@example.com", name="Pat")
    ph = auth(prem["tokens"])
    pid = (await client.get("/api/v1/me", headers=ph)).json()["id"]
    await client.post(f"/api/v1/admin/users/{pid}/plan", json={"plan_code": "premium_8", "reason": "test"},
                      headers=auth(admin["tokens"]))
    assert (await client.post("/api/v1/pc/start", json={}, headers=fh)).status_code == 202  # free user first
    assert (await client.post("/api/v1/pc/start", json={}, headers=ph)).status_code == 202
    jobs.jobs.clear()
    dispatched = await orchestrator.dispatch_queue()
    async with get_sessionmaker()() as db:
        s = await db.get(PcSession, __import__("uuid").UUID(dispatched[0]))
        assert len(dispatched) == 1 and str(s.user_id) == pid  # premium jumps the standard queue
    assert (await orchestrator.dispatch_queue()) == []  # no free slot
    assert (await _status(client, fh))["active_session"]["state"] == "queued"


async def test_quota_enforcement_stops_pc(client, jobs):
    _, _, h = await _setup(client)
    await client.post("/api/v1/pc/start", json={}, headers=h)
    await jobs.drain()
    async with get_sessionmaker()() as db:
        s = (await db.execute(select(PcSession))).scalars().one()
        s.metered_at = datetime.now(UTC) - timedelta(minutes=31)
        await db.commit()
    assert (await orchestrator.meter_sessions()) == {"stopped": 1}
    await jobs.drain()
    async with get_sessionmaker()() as db:
        s = (await db.execute(select(PcSession))).scalars().one()
        assert s.state == "stopped" and s.stop_reason == "quota"
        kinds = (await db.execute(select(Notification.kind))).scalars().all()
        assert "pc_stopped_quota" in kinds
    st = await _status(client, h)
    assert st["unavailable_reason"] == "quota_exhausted"


async def test_max_session_and_idle_enforcement(client, jobs):
    _, _, h = await _setup(client)
    await client.post("/api/v1/pc/start", json={}, headers=h)
    await jobs.drain()
    async with get_sessionmaker()() as db:
        inst = (await db.execute(select(CloudInstance))).scalar_one()
        inst.last_idle_seconds, inst.last_heartbeat_at = 6 * 60, datetime.now(UTC)  # free plan idle timeout = 5 min
        await db.commit()
    await orchestrator.meter_sessions()
    await jobs.drain()
    async with get_sessionmaker()() as db:
        s = (await db.execute(select(PcSession))).scalars().one()
        assert s.stop_reason == "idle" and s.state == "stopped"

    await client.post("/api/v1/pc/start", json={}, headers=h)
    await jobs.drain()
    async with get_sessionmaker()() as db:
        inst = (await db.execute(select(CloudInstance))).scalar_one()
        inst.last_idle_seconds = 0
        s = (await db.execute(select(PcSession).where(PcSession.state == "ready"))).scalars().one()
        s.ready_at = datetime.now(UTC) - timedelta(minutes=31)
        await db.commit()
    await orchestrator.meter_sessions()
    await jobs.drain()
    async with get_sessionmaker()() as db:
        s = (await db.execute(select(PcSession).order_by(PcSession.requested_at.desc()))).scalars().first()
        assert s.stop_reason == "max_session"


async def test_restart(client, jobs):
    _, _, h = await _setup(client)
    assert (await client.post("/api/v1/pc/restart", headers=h)).status_code == 404
    await client.post("/api/v1/pc/start", json={}, headers=h)
    await jobs.drain()
    async with get_sessionmaker()() as db:
        old = crypto.decrypt_json((await db.execute(select(CloudInstance))).scalar_one().rdp_credentials_enc)["password"]
    r = await client.post("/api/v1/pc/restart", headers=h)
    assert r.status_code == 202 and r.json()["state"] == "booting"
    assert ("pocketpc.restart_session", "ready") in await jobs.drain()
    async with get_sessionmaker()() as db:
        new = crypto.decrypt_json((await db.execute(select(CloudInstance))).scalar_one().rdp_credentials_enc)["password"]
    assert new != old  # credentials are rotated on every (re)start
    assert (await _status(client, h))["active_session"]["state"] == "ready"


class FailingProvider(DevProvider):
    def __init__(self, exc):
        super().__init__(transition_seconds=0)
        self.exc = exc
        self.calls = 0

    async def create_instance(self, spec):
        self.calls += 1
        raise self.exc


async def test_permanent_failure_marks_failed_without_charge(client, jobs):
    _, _, h = await _setup(client)
    factory.set_override(FailingProvider(ProviderError("Azure InvalidParameter: bad size")))
    await client.post("/api/v1/pc/start", json={}, headers=h)
    results = await jobs.drain()
    assert ("pocketpc.provision_session", "failed") in results
    async with get_sessionmaker()() as db:
        s = (await db.execute(select(PcSession))).scalars().one()
        assert s.state == "failed" and "bad size" in s.failure_reason and s.billable_seconds == 0
        n = (await db.execute(select(Notification))).scalars().one()
        assert "not charged" in n.body
        assert (await db.execute(select(UsageRecord))).first() is None
    assert (await _status(client, h))["active_session"] is None  # user can try again


async def test_transient_failures_retry_then_fail(client, jobs):
    _, _, h = await _setup(client)
    p = FailingProvider(TransientProviderError("Azure 503"))
    factory.set_override(p)
    await client.post("/api/v1/pc/start", json={}, headers=h)
    results = await jobs.drain()
    assert [r for _, r in results if r in ("requeued", "failed")] == ["requeued", "requeued", "failed"]
    assert p.calls == orchestrator.MAX_ATTEMPTS


async def test_capacity_error_is_explained(client, jobs):
    _, _, h = await _setup(client)
    factory.set_override(FailingProvider(CapacityError("Azure SkuNotAvailable")))
    await client.post("/api/v1/pc/start", json={}, headers=h)
    await jobs.drain()
    async with get_sessionmaker()() as db:
        s = (await db.execute(select(PcSession))).scalars().one()
        assert s.state == "failed" and "No cloud capacity" in s.failure_reason


async def test_reaper_fails_stuck_sessions(client, jobs):
    _, _, h = await _setup(client)
    await client.post("/api/v1/pc/start", json={}, headers=h)
    await orchestrator.dispatch_queue()
    jobs.jobs.clear()
    async with get_sessionmaker()() as db:
        from sqlalchemy import update
        await db.execute(update(PcSession).values(updated_at=datetime.now(UTC) - timedelta(hours=2)))
        await db.commit()
    assert (await orchestrator.reap_stuck())["failed"] == 1


async def test_metering_splits_at_midnight():
    async with get_sessionmaker()() as db:
        u = User(email="m@example.com", password_hash="x")
        db.add(u)
        await db.flush()
        now = datetime.now(UTC).replace(hour=0, minute=0, second=30, microsecond=0)
        s = PcSession(user_id=u.id, state="ready", metered_at=now - timedelta(seconds=60))
        db.add(s)
        await db.flush()
        added = await orchestrator._meter_one(db, s, now=now)
        await db.commit()
        rows = sorted((r.usage_date, r.seconds) for r in (await db.execute(select(UsageRecord))).scalars())
    assert added == 60
    assert rows == [((now - timedelta(days=1)).date(), 30), (now.date(), 30)]


async def test_agent_heartbeat(client, jobs):
    _, _, h = await _setup(client)
    await client.post("/api/v1/pc/start", json={}, headers=h)
    await jobs.drain()
    async with get_sessionmaker()() as db:
        inst = (await db.execute(select(CloudInstance))).scalar_one()
        inst.agent_token_hash = hash_token("agent-token-" + "z" * 30)
        await db.commit()
    bad = await client.post("/api/v1/agent/heartbeat", json={"agent_version": "1.0.0"},
                            headers={"X-Agent-Token": "wrong-token-" + "q" * 30})
    assert bad.status_code == 401
    ok = await client.post("/api/v1/agent/heartbeat", headers={"X-Agent-Token": "agent-token-" + "z" * 30},
                           json={"agent_version": "1.0.0", "cpu_percent": 12.5, "ram_used_mb": 2100, "idle_seconds": 5})
    assert ok.status_code == 200
    async with get_sessionmaker()() as db:
        inst = (await db.execute(select(CloudInstance))).scalar_one()
        assert inst.last_heartbeat_at is not None and inst.last_idle_seconds == 5
        s = (await db.execute(select(PcSession))).scalars().one()
        assert s.last_activity_at is not None


async def test_admin_can_stop_a_users_pc(client, jobs):
    admin, _, h = await _setup(client)
    await client.post("/api/v1/pc/start", json={}, headers=h)
    await jobs.drain()
    sid = (await _status(client, h))["active_session"]["id"]
    r = await client.post(f"/api/v1/admin/sessions/{sid}/stop", headers=auth(admin["tokens"]))
    assert r.status_code == 200
    await jobs.drain()
    async with get_sessionmaker()() as db:
        s = (await db.execute(select(PcSession))).scalars().one()
        assert s.state == "stopped" and s.stop_reason == "admin"


async def test_dev_provider_refused_in_production(settings, monkeypatch):
    import pytest

    monkeypatch.setattr(settings, "environment", "production")
    async with get_sessionmaker()() as db:
        assert await factory.get_provider(db) is None
    with pytest.raises(ProviderError):
        DevProvider()
