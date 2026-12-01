from __future__ import annotations

import os
from pathlib import PurePosixPath

import pytest
from sqlalchemy import select

from app.api.v1 import files as files_api
from app.db.session import get_sessionmaker
from app.models import FileTransfer, StoredFile, User
from app.services import files as fs
from tests.conftest import auth, make_admin, register


@pytest.fixture(autouse=True)
def files_root(tmp_path, settings, monkeypatch):
    monkeypatch.setattr(settings, "files_root", str(tmp_path / "files"))
    return tmp_path / "files"


@pytest.mark.parametrize("bad", ["../etc/passwd", "a/../../b", "./x", "a/./b", "CON", "docs/nul.txt", "a<b", 'q"uote',
                                 "pipe|x", "star*", "trail.", "dir /x", "x\x01y", "c:evil", "a\\..\\b"])
def test_clean_path_rejects_unsafe(bad):
    with pytest.raises(fs.PathError):
        fs.clean_path(bad)


def test_clean_path_normalises():
    assert fs.clean_path("/Docs//Report 2026.pdf") == PurePosixPath("Docs/Report 2026.pdf")
    assert fs.clean_path("\\Photos\\été.jpg") == PurePosixPath("Photos/été.jpg")
    assert fs.clean_path("/") == PurePosixPath(".")
    with pytest.raises(fs.PathError):
        fs.clean_path("/", allow_root=False)


async def test_upload_list_download_range_and_index(client):
    u = await register(client)
    h = auth(u["tokens"])
    r = await client.get("/api/v1/files?path=/", headers=h)
    assert r.status_code == 200 and r.json()["entries"] == []
    assert r.json()["usage"] == {"used_bytes": 0, "quota_bytes": 5 * 1024 ** 3}  # Free plan: 5 GB

    assert (await client.post("/api/v1/files/folder", json={"path": "/Docs"}, headers=h)).status_code == 201
    data = b"Hello Pocket PC \xe2\x9c\x93\n" * 1000
    r = await client.put("/api/v1/files/content?path=/Docs/notes.txt", content=data, headers=h)
    assert r.status_code == 201 and r.json()["size"] == len(data) and r.json()["content_type"] == "text/plain"
    r = await client.put("/api/v1/files/content?path=/Docs/notes.txt", content=b"x", headers=h)
    assert r.status_code == 409  # no silent overwrite
    r = await client.put("/api/v1/files/content?path=/Docs/notes.txt&overwrite=true", content=data, headers=h)
    assert r.status_code == 201

    listing = (await client.get("/api/v1/files?path=/Docs", headers=h)).json()
    assert [e["name"] for e in listing["entries"]] == ["notes.txt"] and listing["usage"]["used_bytes"] == len(data)
    root = (await client.get("/api/v1/files", headers=h)).json()
    assert root["entries"][0] == {**root["entries"][0], "name": "Docs", "is_dir": True}

    r = await client.get("/api/v1/files/content?path=/Docs/notes.txt", headers=h)
    assert r.status_code == 200 and r.content == data and "notes.txt" in r.headers["content-disposition"]
    r = await client.get("/api/v1/files/content?path=/Docs/notes.txt", headers={**h, "Range": "bytes=6-15"})
    assert r.status_code == 206 and r.content == data[6:16]  # resumable downloads

    async with get_sessionmaker()() as db:
        row = (await db.execute(select(StoredFile).where(StoredFile.is_deleted.is_(False)))).scalar_one()
        assert row.path == "/Docs/notes.txt" and row.size_bytes == len(data) and len(row.sha256) == 64
        kinds = sorted((t.direction, t.status) for t in (await db.execute(select(FileTransfer))).scalars())
        assert kinds == [("download", "completed"), ("download", "completed"), ("upload", "completed"),
                         ("upload", "completed"), ("upload", "failed")]


async def test_move_rename_delete(client):
    u = await register(client)
    h = auth(u["tokens"])
    await client.post("/api/v1/files/folder", json={"path": "/A"}, headers=h)
    await client.post("/api/v1/files/folder", json={"path": "/B"}, headers=h)
    await client.put("/api/v1/files/content?path=/A/f.bin", content=b"1234", headers=h)
    await client.get("/api/v1/files?path=/A", headers=h)
    r = await client.post("/api/v1/files/move", json={"from_path": "/A/f.bin", "to_path": "/B/g.bin"}, headers=h)
    assert r.status_code == 200 and r.json()["path"] == "/B/g.bin"
    assert (await client.post("/api/v1/files/move", json={"from_path": "/B", "to_path": "/B/inner"}, headers=h)).status_code == 422
    assert (await client.get("/api/v1/files/content?path=/A/f.bin", headers=h)).status_code == 404
    assert (await client.get("/api/v1/files/content?path=/B/g.bin", headers=h)).content == b"1234"
    assert (await client.delete("/api/v1/files?path=/B", headers=h)).status_code == 204
    assert (await client.delete("/api/v1/files?path=/", headers=h)).status_code == 422
    async with get_sessionmaker()() as db:
        assert (await db.execute(select(StoredFile).where(StoredFile.is_deleted.is_(False)))).first() is None


async def test_users_are_isolated(client, files_root):
    a = await register(client, email="a@example.com")
    b = await register(client, email="b@example.com")
    await client.put("/api/v1/files/content?path=/secret.txt", content=b"A's secret", headers=auth(a["tokens"]))
    async with get_sessionmaker()() as db:
        a_id = (await db.execute(select(User.id).where(User.email == "a@example.com"))).scalar_one()
    hb = auth(b["tokens"])
    assert (await client.get("/api/v1/files/content?path=/secret.txt", headers=hb)).status_code == 404
    for attempt in (f"/../{a_id}/secret.txt", f"..\\{a_id}\\secret.txt", "/%2e%2e/x"):
        r = await client.get("/api/v1/files/content", params={"path": attempt}, headers=hb)
        assert r.status_code in (404, 422), attempt
        assert b"secret" not in r.content


async def test_symlinks_are_refused(client, files_root, tmp_path):
    u = await register(client)
    h = auth(u["tokens"])
    await client.get("/api/v1/files", headers=h)  # creates root
    (tmp_path / "outside.txt").write_text("host secret")
    user_dir = next(p for p in files_root.iterdir())
    os.symlink(tmp_path / "outside.txt", user_dir / "link.txt")
    os.symlink(tmp_path, user_dir / "linkdir")
    assert (await client.get("/api/v1/files/content?path=/link.txt", headers=h)).status_code == 422
    assert (await client.get("/api/v1/files?path=/linkdir", headers=h)).status_code == 422
    assert [e["name"] for e in (await client.get("/api/v1/files", headers=h)).json()["entries"]] == []


async def test_quota_and_max_upload(client, monkeypatch):
    monkeypatch.setattr(files_api, "GB", 1024)  # Free plan "5 GB" -> 5 KB for the test
    u = await register(client)
    h = auth(u["tokens"])
    assert (await client.put("/api/v1/files/content?path=/a.bin", content=b"x" * 4000, headers=h)).status_code == 201
    r = await client.put("/api/v1/files/content?path=/b.bin", content=b"x" * 2000, headers=h)
    assert r.status_code == 413 and r.json()["error"]["code"] == "storage_full"
    assert (await client.get("/api/v1/files", headers=h)).json()["entries"][0]["name"] == "a.bin"  # partial upload removed
    admin = await make_admin(client)
    await client.patch("/api/v1/admin/settings", json={"max_upload_mb": 1}, headers=auth(admin["tokens"]))
    monkeypatch.setattr(files_api, "GB", 1024 ** 3)
    r = await client.put("/api/v1/files/content?path=/big.bin", content=b"x" * (1024 * 1024 + 1), headers=h)
    assert r.status_code == 413 and r.json()["error"]["code"] == "file_too_large"


async def test_files_written_by_windows_are_indexed(client, files_root):
    u = await register(client)
    h = auth(u["tokens"])
    await client.get("/api/v1/files", headers=h)
    user_dir = next(p for p in files_root.iterdir())
    (user_dir / "from-windows.docx").write_bytes(b"PK\x03\x04 fake docx")  # as if saved inside Windows
    listing = (await client.get("/api/v1/files", headers=h)).json()
    assert listing["entries"][0]["name"] == "from-windows.docx"
    async with get_sessionmaker()() as db:
        row = (await db.execute(select(StoredFile))).scalar_one()
        assert row.path == "/from-windows.docx" and row.size_bytes == 14
    (user_dir / "from-windows.docx").unlink()
    await client.get("/api/v1/files", headers=h)
    async with get_sessionmaker()() as db:
        assert (await db.execute(select(StoredFile))).scalar_one().is_deleted


async def test_desktop_tunnel_redirects_users_drive(client, jobs, files_root):
    from app.api.v1.desktop import _load_target
    from app.models import CloudInstance, PcSession
    from tests.conftest import enable_provisioning

    admin = await make_admin(client)
    await enable_provisioning(client, admin["tokens"])
    u = await register(client)
    await client.post("/api/v1/pc/start", json={}, headers=auth(u["tokens"]))
    await jobs.drain()
    async with get_sessionmaker()() as db:
        inst = (await db.execute(select(CloudInstance))).scalar_one()
        inst.private_ip = "10.20.4.5"
        s = (await db.execute(select(PcSession))).scalars().one()
        await db.commit()
    params, _ = await _load_target({"session_id": str(s.id), "instance_id": str(inst.id), "user_id": str(s.user_id),
                                    "width": 1280, "height": 720, "dpi": 96, "mode": "basic"})
    assert params.extra["enable-drive"] == "true" and params.extra["drive-name"] == "Pocket PC"
    assert params.extra["drive-path"] == str(files_root.resolve() / str(s.user_id))
