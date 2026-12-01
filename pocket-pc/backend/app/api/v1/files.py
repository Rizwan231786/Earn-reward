"""File manager API for the user's "Pocket PC Files" storage (also visible inside Windows as a drive)."""
from __future__ import annotations

import uuid
from datetime import UTC, datetime
from pathlib import PurePosixPath

from fastapi import APIRouter, Depends, Query, Request
from fastapi.responses import FileResponse
from pydantic import BaseModel, Field
from sqlalchemy import func, select, update
from sqlalchemy.ext.asyncio import AsyncSession

from app.api.deps import get_current_user
from app.core.errors import NotFound
from app.core.rate_limit import limiter
from app.db.session import get_db
from app.models import FileTransfer, PcSession, StoredFile, User
from app.models.compute import ACTIVE_SESSION_STATES
from app.services import files as fs
from app.services import settings_service
from app.services.audit import audit
from app.services.plans import current_subscription

router = APIRouter(prefix="/files", tags=["files"])
GB = 1024 ** 3


class EntryOut(BaseModel):
    name: str
    path: str
    is_dir: bool
    size: int
    modified: datetime
    content_type: str | None


class UsageOut(BaseModel):
    used_bytes: int
    quota_bytes: int


class ListingOut(BaseModel):
    path: str
    entries: list[EntryOut]
    usage: UsageOut


class PathIn(BaseModel):
    path: str = Field(min_length=1, max_length=fs.MAX_PATH)


class MoveIn(BaseModel):
    from_path: str = Field(min_length=1, max_length=fs.MAX_PATH)
    to_path: str = Field(min_length=1, max_length=fs.MAX_PATH)


async def quota_bytes(db: AsyncSession, user_id: uuid.UUID) -> int:
    sub = await current_subscription(db, user_id)
    if sub is None:
        return 0
    return (sub.storage_gb_override or sub.plan.storage_gb) * GB


def _key(user_id: uuid.UUID, rel: PurePosixPath) -> str:
    return f"{user_id}/{rel.as_posix()}"


async def _reconcile(db: AsyncSession, user_id: uuid.UUID, rel: PurePosixPath, entries: list[fs.Entry]) -> None:
    """Keep the stored_files index in step with the directory (Windows can change files directly)."""
    prefix = "" if rel == PurePosixPath(".") else fs.to_api_path(rel)
    rows = (await db.execute(select(StoredFile).where(
        StoredFile.user_id == user_id, StoredFile.is_deleted.is_(False),
        StoredFile.path.like(f"{prefix}/%"), ~StoredFile.path.like(f"{prefix}/%/%")))).scalars().all()
    by_path = {r.path: r for r in rows}
    on_disk = {e.path: e for e in entries if not e.is_dir}
    for path, e in on_disk.items():
        r = by_path.get(path)
        if r is None:
            db.add(StoredFile(user_id=user_id, path=path, storage_key=f"{user_id}{path}", size_bytes=e.size,
                              content_type=e.content_type))
        elif r.size_bytes != e.size:
            r.size_bytes, r.sha256 = e.size, None
    for path, r in by_path.items():
        if path not in on_disk:
            r.is_deleted = True
    await db.flush()


@router.get("", response_model=ListingOut)
async def list_files(path: str = Query("/", max_length=fs.MAX_PATH), user: User = Depends(get_current_user),
                     db: AsyncSession = Depends(get_db)):
    rel = fs.clean_path(path)
    entries = fs.list_dir(user.id, rel)
    await _reconcile(db, user.id, rel, entries)
    return {"path": fs.to_api_path(rel), "entries": [e.__dict__ for e in entries],
            "usage": {"used_bytes": fs.usage_bytes(user.id), "quota_bytes": await quota_bytes(db, user.id)}}


@router.put("/content", response_model=EntryOut, status_code=201,
            dependencies=[Depends(limiter("files:upload", "rate_limit_default"))])
async def upload(request: Request, path: str = Query(..., min_length=1, max_length=fs.MAX_PATH),
                 overwrite: bool = False, user: User = Depends(get_current_user), db: AsyncSession = Depends(get_db)):
    """Raw-body streaming upload: PUT /files/content?path=/Folder/name.ext with the file bytes as the body."""
    rel = fs.clean_path(path, allow_root=False)
    quota = await quota_bytes(db, user.id)
    max_bytes = (await settings_service.get(db, "max_upload_mb")) * 1024 * 1024
    declared = request.headers.get("content-length")
    if declared and declared.isdigit() and int(declared) > max_bytes:
        raise fs.AppError(f"Files larger than {max_bytes // (1024 * 1024)} MB are not allowed",
                          code="file_too_large", status_code=413)
    session = (await db.execute(select(PcSession.id).where(PcSession.user_id == user.id,
                                                           PcSession.state.in_(ACTIVE_SESSION_STATES)))).scalar_one_or_none()
    t = FileTransfer(user_id=user.id, session_id=session, direction="upload", file_name=rel.name, status="in_progress",
                     total_bytes=int(declared) if declared and declared.isdigit() else None)
    db.add(t)
    await db.commit()  # visible even if the upload fails midway
    try:
        entry, written, sha = await fs.write_stream(user.id, rel, request.stream(), quota_bytes=quota,
                                                    max_bytes=max_bytes, overwrite=overwrite)
    except Exception as e:
        t.status, t.error = "failed", str(getattr(e, "message", e))[:500]
        await db.commit()
        raise
    t.status, t.transferred_bytes, t.completed_at = "completed", written, datetime.now(UTC)
    api_path = fs.to_api_path(rel)
    row = (await db.execute(select(StoredFile).where(StoredFile.user_id == user.id, StoredFile.path == api_path,
                                                     StoredFile.is_deleted.is_(False)))).scalar_one_or_none()
    if row is None:
        row = StoredFile(user_id=user.id, path=api_path, storage_key=_key(user.id, rel), size_bytes=written)
        db.add(row)
    row.size_bytes, row.sha256, row.content_type = written, sha, entry.content_type
    await db.flush()
    t.file_id = row.id
    return entry.__dict__


@router.get("/content")
async def download(path: str = Query(..., min_length=1, max_length=fs.MAX_PATH), user: User = Depends(get_current_user),
                   db: AsyncSession = Depends(get_db)):
    rel = fs.clean_path(path, allow_root=False)
    full = fs.resolve(user.id, rel)
    if not full.is_file():
        raise NotFound("File not found")
    size = full.stat().st_size
    db.add(FileTransfer(user_id=user.id, direction="download", file_name=rel.name, total_bytes=size,
                        transferred_bytes=size, status="completed", completed_at=datetime.now(UTC)))
    # FileResponse streams from disk and honours HTTP Range (resumable downloads).
    return FileResponse(full, filename=rel.name, media_type=fs.mimetypes.guess_type(rel.name)[0] or "application/octet-stream",
                        headers={"Cache-Control": "no-store"})


@router.post("/folder", response_model=EntryOut, status_code=201)
async def new_folder(body: PathIn, user: User = Depends(get_current_user)):
    return fs.make_dir(user.id, fs.clean_path(body.path, allow_root=False)).__dict__


@router.post("/move", response_model=EntryOut)
async def move(body: MoveIn, user: User = Depends(get_current_user), db: AsyncSession = Depends(get_db)):
    src, dst = fs.clean_path(body.from_path, allow_root=False), fs.clean_path(body.to_path, allow_root=False)
    entry = fs.move(user.id, src, dst)
    old, new = fs.to_api_path(src), fs.to_api_path(dst)
    rows = (await db.execute(select(StoredFile).where(
        StoredFile.user_id == user.id, StoredFile.is_deleted.is_(False),
        (StoredFile.path == old) | StoredFile.path.like(f"{old}/%")))).scalars().all()
    for r in rows:
        r.path = new + r.path[len(old):]
        r.storage_key = f"{user.id}{r.path}"
    return entry.__dict__


@router.delete("", status_code=204, response_model=None)
async def remove(request: Request, path: str = Query(..., min_length=1, max_length=fs.MAX_PATH),
                 user: User = Depends(get_current_user), db: AsyncSession = Depends(get_db)) -> None:
    rel = fs.clean_path(path, allow_root=False)
    fs.delete(user.id, rel)
    p = fs.to_api_path(rel)
    await db.execute(update(StoredFile).where(StoredFile.user_id == user.id, StoredFile.is_deleted.is_(False),
                                              (StoredFile.path == p) | StoredFile.path.like(f"{p}/%"))
                     .values(is_deleted=True))
    await audit(db, "files.delete", actor_user_id=user.id, target_type="file", target_id=None, request=request,
                details={"path": p})


@router.get("/transfers")
async def transfers(user: User = Depends(get_current_user), db: AsyncSession = Depends(get_db)) -> list[dict]:
    rows = (await db.execute(select(FileTransfer).where(FileTransfer.user_id == user.id)
                             .order_by(FileTransfer.created_at.desc()).limit(50))).scalars().all()
    return [{"id": str(r.id), "direction": r.direction, "file_name": r.file_name, "status": r.status,
             "total_bytes": r.total_bytes, "transferred_bytes": r.transferred_bytes, "error": r.error,
             "created_at": r.created_at.isoformat()} for r in rows]
