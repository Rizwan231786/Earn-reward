"""Static Windows host (manually installed VPS) provider — orchestration without a cloud API."""
from __future__ import annotations

import asyncio

import pytest
from sqlalchemy import select

from app.cloud import factory
from app.cloud.static_host import StaticHostProvider
from app.core import crypto
from app.db.session import get_sessionmaker
from app.models import CloudInstance, PcSession
from tests.conftest import auth, enable_provisioning, make_admin, register


@pytest.fixture
async def rdp_port(settings, monkeypatch):
    """A local TCP listener standing in for the VPS's Remote Desktop port."""
    server = await asyncio.start_server(lambda r, w: w.close(), "127.0.0.1", 0)
    port = server.sockets[0].getsockname()[1]
    monkeypatch.setattr(settings, "rdp_port", port)
    yield port
    server.close()


def provider(port, **kw):
    return StaticHostProvider(host="127.0.0.1", port=port, username="pocketpc", password="Vps-Pass-For-Tests-1",
                              label="Windows Server 2025 Datacenter", vcpus=2, ram_mb=4096, storage_gb=60,
                              monthly_cost_usd=0, **kw)


async def _status(client, h):
    return (await client.get("/api/v1/pc/status", headers=h)).json()


async def test_full_cycle_on_static_host(client, jobs, rdp_port, monkeypatch):
    p = provider(rdp_port)
    calls = []
    monkeypatch.setattr(p, "run_command", lambda *a, **k: calls.append(a))  # must never be used
    factory.set_override(p)
    admin = await make_admin(client)
    await enable_provisioning(client, admin["tokens"])
    u = await register(client)
    h = auth(u["tokens"])
    assert (await client.post("/api/v1/pc/start", json={}, headers=h)).status_code == 202
    assert ("pocketpc.provision_session", "ready") in await jobs.drain()
    st = await _status(client, h)
    inst = st["instance"]
    assert inst["is_simulated"] is False and inst["os_image"] == "Windows Server 2025 Datacenter"
    assert (inst["vcpus"], inst["ram_mb"], inst["storage_gb"]) == (2, 4096, 60)  # the VPS's real specs, not the plan's
    assert calls == []  # no guest scripts on a host without a management API
    async with get_sessionmaker()() as db:
        row = (await db.execute(select(CloudInstance))).scalar_one()
        assert crypto.decrypt_json(row.rdp_credentials_enc) == {"username": "pocketpc", "password": "Vps-Pass-For-Tests-1"}
        assert row.private_ip == "127.0.0.1"
    # The phone never receives the Windows password.
    for path in ("/api/v1/pc/status", "/api/v1/me"):
        assert "Vps-Pass-For-Tests-1" not in (await client.get(path, headers=h)).text
    r = await client.post("/api/v1/desktop/token", json={"width": 1600, "height": 720}, headers=h)
    assert r.status_code == 200 and "Vps-Pass" not in r.text

    assert (await client.post("/api/v1/pc/restart", headers=h)).status_code == 202  # = reconnect, no reboot API
    assert ("pocketpc.restart_session", "ready") in await jobs.drain()
    await client.post("/api/v1/pc/stop", headers=h)
    await jobs.drain()
    st = await _status(client, h)
    assert st["active_session"] is None and st["instance"]["state"] == "stopped"
    assert await p.get_power_state(__import__("app.cloud.base", fromlist=["InstanceRef"]).InstanceRef(
        f"static:127.0.0.1:{rdp_port}:x")) is not None


async def test_unreachable_host_fails_honestly(client, jobs, settings, monkeypatch):
    monkeypatch.setattr(settings, "rdp_port", 1)
    factory.set_override(provider(1))  # nothing listens on port 1
    admin = await make_admin(client)
    await enable_provisioning(client, admin["tokens"])
    u = await register(client)
    h = auth(u["tokens"])
    await client.post("/api/v1/pc/start", json={}, headers=h)
    results = await jobs.drain()
    assert [r for _, r in results if r in ("requeued", "failed")][-1] == "failed"
    async with get_sessionmaker()() as db:
        s = (await db.execute(select(PcSession))).scalars().one()
        assert s.state == "failed" and "Remote Desktop" in s.failure_reason


async def test_host_is_reserved_for_its_owner(client, jobs, rdp_port):
    factory.set_override(provider(rdp_port, owner_emails=["owner@example.com"]))
    admin = await make_admin(client)
    await enable_provisioning(client, admin["tokens"])
    other = await register(client, email="someone@example.com")
    st = await _status(client, auth(other["tokens"]))
    assert st["provisioning_available"] is False and st["unavailable_reason"] == "host_reserved"
    r = await client.post("/api/v1/pc/start", json={}, headers=auth(other["tokens"]))
    assert r.status_code == 503 and r.json()["error"]["code"] == "host_reserved"
    owner = await register(client, email="Owner@Example.com")
    assert (await _status(client, auth(owner["tokens"])))["provisioning_available"] is True


async def test_cleanup_never_deletes_the_vps(client, jobs, rdp_port):
    from app.services import operations

    p = provider(rdp_port)
    factory.set_override(p)
    admin = await make_admin(client)
    await enable_provisioning(client, admin["tokens"])
    u = await register(client)
    h = auth(u["tokens"])
    await client.post("/api/v1/pc/start", json={}, headers=h)
    await jobs.drain()
    await client.post("/api/v1/pc/stop", headers=h)
    await jobs.drain()
    from datetime import UTC, datetime, timedelta
    from sqlalchemy import update
    async with get_sessionmaker()() as db:
        await db.execute(update(PcSession).values(ended_at=datetime.now(UTC) - timedelta(days=60)))
        await db.commit()
    assert (await operations.cleanup_inactive_instances())["deleted"] == 1  # only Pocket PC's record is retired
    assert await asyncio.wait_for(asyncio.open_connection("127.0.0.1", rdp_port), 2)  # host untouched


async def test_admin_registers_and_validates_the_vps(client, settings, monkeypatch, rdp_port):
    monkeypatch.setattr(settings, "cloud_provider", "static")
    admin = await make_admin(client)
    ah = auth(admin["tokens"])
    body = {"provider": "static_host", "label": "freevps Windows 2025",
            "config": {"host": "127.0.0.1", "port": rdp_port, "label": "Windows Server 2025", "owner_emails": ["admin@example.com"]},
            "secrets": {"username": "pocketpc", "password": "Never-Shown-Again-9"}}
    r = await client.post("/api/v1/admin/provider-credentials", json=body, headers=ah)
    assert r.status_code == 201 and "Never-Shown-Again-9" not in r.text
    v = await client.post(f"/api/v1/admin/provider-credentials/{r.json()['id']}/validate", headers=ah)
    assert v.json()["last_validation_error"] is None
    async with get_sessionmaker()() as db:
        p = await factory.get_provider(db)
    assert isinstance(p, StaticHostProvider) and p.port == rdp_port and p.can_serve("admin@example.com")
    assert not p.can_serve("x@example.com") and "Never-Shown" not in repr(p)
    bad = await client.post("/api/v1/admin/provider-credentials", headers=ah, json={**body, "config": {"host": "127.0.0.1", "port": 1}})
    v = await client.post(f"/api/v1/admin/provider-credentials/{bad.json()['id']}/validate", headers=ah)
    assert "not reachable" in v.json()["last_validation_error"]
