from __future__ import annotations

import os

import pytest
from pydantic import ValidationError

from app.core import crypto
from app.core.config import Settings
from app.core.rate_limit import hit
from app.core.errors import RateLimited
from app.services.devices import adapt_for_network, recommend_mode
from tests.conftest import auth, register


async def test_health_and_readiness_check_real_services(client):
    assert (await client.get("/health")).json() == {"status": "ok"}
    r = await client.get("/ready")
    assert r.status_code == 200
    assert r.json()["checks"] == {"database": "ok", "redis": "ok"}


async def test_security_headers(client):
    r = await client.get("/health")
    assert r.headers["x-content-type-options"] == "nosniff"
    assert r.headers["x-frame-options"] == "DENY"


async def test_public_plans_seeded(client):
    r = await client.get("/api/v1/plans")
    codes = [p["code"] for p in r.json()]
    assert codes == ["free", "premium_8", "premium_16"]
    free = r.json()[0]
    assert free["daily_minutes"] == 30 and free["storage_gb"] == 5 and free["is_free"]


async def test_profile_update(client):
    data = await register(client)
    r = await client.patch("/api/v1/me/profile", json={"display_name": "  Al  ", "performance_mode": "balanced", "country": "PK"},
                           headers=auth(data["tokens"]))
    assert r.status_code == 200
    p = r.json()["profile"]
    assert p == {**p, "display_name": "Al", "performance_mode": "balanced", "country": "PK"}
    r = await client.patch("/api/v1/me/profile", json={"performance_mode": "ultra"}, headers=auth(data["tokens"]))
    assert r.status_code == 422


async def test_device_registration_recommends_mode(client):
    data = await register(client)
    body = {"installation_id": "inst-12345678", "model": "Pixel 8", "android_sdk": 34, "cpu_abi": "arm64-v8a",
            "cpu_cores": 9, "total_ram_mb": 8000, "screen_width": 1080, "screen_height": 2400,
            "video_codecs": ["video/hevc", "video/avc"]}
    r = await client.put("/api/v1/me/devices", json=body, headers=auth(data["tokens"]))
    assert r.status_code == 200 and r.json()["recommended_mode"] == "high"
    r = await client.put("/api/v1/me/devices", json={**body, "total_ram_mb": 2000, "cpu_cores": 4}, headers=auth(data["tokens"]))
    assert r.json()["recommended_mode"] == "balanced"
    r = await client.get("/api/v1/me/devices", headers=auth(data["tokens"]))
    assert len(r.json()) == 1  # upsert, not duplicate


def test_recommend_and_network_adaptation():
    assert recommend_mode(total_ram_mb=1500, cpu_cores=4, android_sdk=26, cpu_abi="armeabi-v7a",
                          screen_width=720, screen_height=1280, video_codecs=[]) == "basic"
    assert adapt_for_network("high", downlink_kbps=3000, rtt_ms=40) == "basic"
    assert adapt_for_network("high", downlink_kbps=7000, rtt_ms=40) == "balanced"
    assert adapt_for_network("high", downlink_kbps=50000, rtt_ms=200) == "balanced"
    assert adapt_for_network("high", downlink_kbps=50000, rtt_ms=400) == "basic"


async def test_rate_limiter_blocks_after_limit():
    for _ in range(3):
        await hit("t:1.2.3.4", 3, 60)
    with pytest.raises(RateLimited):
        await hit("t:1.2.3.4", 3, 60)


async def test_auth_endpoint_rate_limited(client, settings, monkeypatch):
    monkeypatch.setattr(settings, "rate_limit_auth", "2/60")
    for _ in range(2):
        await client.post("/api/v1/auth/login", json={"email": "x@example.com", "password": "x"})
    r = await client.post("/api/v1/auth/login", json={"email": "x@example.com", "password": "x"})
    assert r.status_code == 429 and "retry-after" in r.headers


def test_credentials_encryption_roundtrip():
    blob = crypto.encrypt_json({"client_secret": "s3cr3t"})
    assert b"s3cr3t" not in blob
    assert crypto.decrypt_json(blob) == {"client_secret": "s3cr3t"}


def test_production_refuses_dev_provider_and_weak_secret():
    base = dict(jwt_secret="z" * 40, credentials_encryption_keys=os.environ["CREDENTIALS_ENCRYPTION_KEYS"])
    with pytest.raises(ValidationError):
        Settings(environment="production", cloud_provider="dev", **base)
    with pytest.raises(ValidationError):
        Settings(**{**base, "jwt_secret": "short"})
    assert Settings(environment="production", cloud_provider="azure", **base).cloud_provider == "azure"
