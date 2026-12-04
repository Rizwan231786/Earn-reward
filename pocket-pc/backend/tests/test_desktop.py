from __future__ import annotations

import asyncio
import json

import pytest
from sqlalchemy import select

from app.api.v1.desktop import fit_resolution
from app.core.rate_limit import get_redis
from app.db.session import get_sessionmaker
from app.models import CloudInstance
from app.services.guac import GuacProtocolError, InstructionStream, RdpParams, connect_rdp, encode, parse_one
from tests.conftest import auth, enable_provisioning, make_admin, register


def test_encode_and_parse_roundtrip_unicode():
    raw = encode("clipboard", "héllo 👋", "", 12)
    assert raw == "9.clipboard,7.héllo 👋,0.,2.12;"
    assert parse_one(raw) == (["clipboard", "héllo 👋", "", "12"], len(raw))
    assert parse_one("4.size,1.0") is None  # incomplete
    with pytest.raises(GuacProtocolError):
        parse_one("x.size;")


def test_instruction_stream_handles_split_utf8():
    data = (encode("name", "Pocket PC – 🖥") + encode("sync", 1234)).encode()
    s = InstructionStream()
    out = []
    for i in range(len(data)):  # feed one byte at a time, splitting multi-byte characters
        out += s.feed(data[i:i + 1])
    assert [e for e, _ in out] == [["name", "Pocket PC – 🖥"], ["sync", "1234"]]


def test_fit_resolution():
    assert fit_resolution(2400, 1080, "high") == (1920, 864)
    assert fit_resolution(2400, 1080, "basic") == (1280, 576)
    assert fit_resolution(1080, 2400, "basic") == (576, 1280)  # portrait
    assert fit_resolution(800, 600, "high") == (800, 600)  # never upscales


async def test_guacd_handshake_against_fake_guacd():
    received: dict = {}

    async def fake_guacd(reader, writer):
        s = InstructionStream()
        got: list = []

        async def nxt():
            while not got:
                got.extend(s.feed(await reader.read(4096)))
            return got.pop(0)[0]

        assert await nxt() == ["select", "rdp"]
        writer.write(encode("args", "VERSION_1_5_0", "hostname", "port", "username", "password", "security",
                            "ignore-cert", "width", "height", "dpi", "color-depth", "drive-path").encode())
        await writer.drain()
        for _ in range(5):  # size, audio, video, image, timezone
            ins = await nxt()
            received[ins[0]] = ins[1:]
        connect = await nxt()
        received["connect"] = connect[1:]
        writer.write((encode("ready", "$abc") + encode("sync", "1")).encode())
        await writer.drain()

    server = await asyncio.start_server(fake_guacd, "127.0.0.1", 0)
    port = server.sockets[0].getsockname()[1]
    params = RdpParams(hostname="10.20.4.5", port=3389, username="pocketpc", password="S3cret!pw", width=1600,
                       height=900, dpi=144, color_depth=24)
    conn = await connect_rdp("127.0.0.1", port, params)
    await conn.close()
    server.close()
    assert conn.connection_id == "$abc"
    assert received["size"] == ["1600", "900", "144"]
    assert received["image"] == ["image/png", "image/jpeg", "image/webp"]
    assert received["audio"] == ["audio/L16", "audio/L8"]  # sound is negotiated
    assert received["timezone"] == ["UTC"]
    assert received["connect"] == ["VERSION_1_1_0", "10.20.4.5", "3389", "pocketpc", "S3cret!pw", "nla", "true",
                                   "1600", "900", "144", "24", ""]
    assert [e for e, _ in conn.pending] == [["sync", "1"]]  # instructions after `ready` are not lost


async def test_guacd_error_is_reported():
    async def fake(reader, writer):
        await reader.read(100)
        writer.write(encode("error", "Aborted. See logs.", "519").encode())
        await writer.drain()

    server = await asyncio.start_server(fake, "127.0.0.1", 0)
    port = server.sockets[0].getsockname()[1]
    with pytest.raises(GuacProtocolError):
        await connect_rdp("127.0.0.1", port, RdpParams("h", 1, "u", "p", 800, 600, 96, 16))
    server.close()


async def test_desktop_token_requires_ready_pc_and_is_single_purpose(client, jobs, settings, monkeypatch):
    admin = await make_admin(client)
    await enable_provisioning(client, admin["tokens"])
    user = await register(client)
    h = auth(user["tokens"])
    body = {"width": 2400, "height": 1080, "dpi": 420}
    r = await client.post("/api/v1/desktop/token", json=body, headers=h)
    assert r.status_code == 409 and r.json()["error"]["code"] == "not_ready"

    await client.post("/api/v1/pc/start", json={}, headers=h)
    await jobs.drain()
    # Dev provider without DEV_RDP_HOST has no reachable desktop: say so instead of faking one.
    r = await client.post("/api/v1/desktop/token", json=body, headers=h)
    assert r.status_code == 409 and r.json()["error"]["code"] == "desktop_unavailable"

    async with get_sessionmaker()() as db:
        (await db.execute(select(CloudInstance))).scalar_one().private_ip = "10.20.4.5"
        await db.commit()
    r = await client.post("/api/v1/desktop/token", json={**body, "mode": "basic"}, headers=h)
    assert r.status_code == 200
    t = r.json()
    assert t["width"] == 1280 and t["height"] == 576 and t["mode"] == "basic" and t["expires_in"] == 60
    assert (t["max_width"], t["max_height"]) == (1280, 720)
    stored = json.loads(await get_redis().get(f"desk:{t['token']}"))
    assert "password" not in json.dumps(stored)  # credentials never placed in the token store
    assert 50 <= await get_redis().ttl(f"desk:{t['token']}") <= 60


def test_audio_parameters():
    on = RdpParams("h", 3389, "u", "p", 800, 600, 96, 16).values()
    off = RdpParams("h", 3389, "u", "p", 800, 600, 96, 16, audio=False).values()
    assert on["disable-audio"] == "false" and off["disable-audio"] == "true"
    assert on["enable-audio-input"] == "false"  # never the microphone
