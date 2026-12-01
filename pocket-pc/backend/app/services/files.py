"""Per-user "Pocket PC Files" storage.

Each user has an isolated directory `<FILES_ROOT>/<user_id>/`. The phone reads/writes it through the REST API,
and while the remote desktop is open the same directory is redirected into Windows as a drive by guacd
(RDP drive redirection), so files move both ways without the VM needing its own internet access.

Isolation rules (enforced for every operation):
  * paths are normalised, `..`/`.` and empty segments are rejected, never absolute;
  * names must be valid on Windows (no <>:"|?* or control chars, no reserved device names, no trailing dot/space);
  * symlinks are never followed and the resolved path must stay under the user's root.
"""
from __future__ import annotations

import hashlib
import mimetypes
import os
import re
import shutil
import uuid
from dataclasses import dataclass
from datetime import UTC, datetime
from pathlib import Path, PurePosixPath

from app.core.config import get_settings
from app.core.errors import AppError, Conflict, NotFound

_INVALID = re.compile(r'[<>:"|?*\x00-\x1f\\]')
_RESERVED = {"CON", "PRN", "AUX", "NUL", *(f"COM{i}" for i in range(1, 10)), *(f"LPT{i}" for i in range(1, 10))}
MAX_PATH = 1024


class PathError(AppError):
    status_code = 422
    code = "invalid_path"


def clean_path(raw: str | None, *, allow_root: bool = True) -> PurePosixPath:
    """'/Docs//report.pdf' -> PurePosixPath('Docs/report.pdf'); raises PathError for anything unsafe."""
    raw = (raw or "").replace("\\", "/").strip()
    if len(raw) > MAX_PATH:
        raise PathError("Path is too long")
    parts = [p for p in raw.split("/") if p != ""]
    for p in parts:
        if p in (".", ".."):
            raise PathError("Relative path segments are not allowed")
        if len(p) > 255:
            raise PathError("Name is too long")
        if _INVALID.search(p):
            raise PathError(f"'{p}' contains characters Windows does not allow")
        if p.split(".")[0].upper() in _RESERVED:
            raise PathError(f"'{p}' is a reserved Windows name")
        if p.endswith((" ", ".")):
            raise PathError("Names cannot end with a space or a dot")
    if not parts and not allow_root:
        raise PathError("A file or folder name is required")
    return PurePosixPath(*parts) if parts else PurePosixPath(".")


def user_root(user_id: uuid.UUID, *, create: bool = True) -> Path:
    root = Path(get_settings().files_root).resolve() / str(user_id)
    if create:
        root.mkdir(parents=True, exist_ok=True, mode=0o770)
    return root


def resolve(user_id: uuid.UUID, rel: PurePosixPath) -> Path:
    root = user_root(user_id)
    full = root.joinpath(*rel.parts) if rel.parts and rel != PurePosixPath(".") else root
    # Refuse symlinks anywhere on the path, then double-check containment.
    cur = root
    for part in full.relative_to(root).parts:
        cur = cur / part
        if cur.is_symlink():
            raise PathError("Links are not allowed")
    real = Path(os.path.realpath(full))
    if real != root and root not in real.parents:
        raise PathError("Path escapes your storage")
    return full


def to_api_path(rel: PurePosixPath) -> str:
    return "/" if rel == PurePosixPath(".") else "/" + rel.as_posix()


@dataclass
class Entry:
    name: str
    path: str
    is_dir: bool
    size: int
    modified: datetime
    content_type: str | None


def _entry(full: Path, rel: PurePosixPath) -> Entry:
    st = full.stat(follow_symlinks=False)
    is_dir = full.is_dir()
    return Entry(
        name=full.name, path=to_api_path(rel), is_dir=is_dir, size=0 if is_dir else st.st_size,
        modified=datetime.fromtimestamp(st.st_mtime, UTC),
        content_type=None if is_dir else (mimetypes.guess_type(full.name)[0] or "application/octet-stream"),
    )


def list_dir(user_id: uuid.UUID, rel: PurePosixPath) -> list[Entry]:
    full = resolve(user_id, rel)
    if not full.exists():
        raise NotFound("Folder not found")
    if not full.is_dir():
        raise PathError("Not a folder")
    out = []
    with os.scandir(full) as it:
        for de in it:
            if de.is_symlink() or de.name.startswith(".pocketpc-upload-"):
                continue
            child = rel / de.name if rel != PurePosixPath(".") else PurePosixPath(de.name)
            out.append(_entry(Path(de.path), child))
    return sorted(out, key=lambda e: (not e.is_dir, e.name.lower()))


def usage_bytes(user_id: uuid.UUID) -> int:
    total = 0
    stack = [user_root(user_id)]
    while stack:
        with os.scandir(stack.pop()) as it:
            for de in it:
                if de.is_symlink():
                    continue
                if de.is_dir(follow_symlinks=False):
                    stack.append(Path(de.path))
                else:
                    total += de.stat(follow_symlinks=False).st_size
    return total


def make_dir(user_id: uuid.UUID, rel: PurePosixPath) -> Entry:
    full = resolve(user_id, rel)
    if full.exists():
        raise Conflict("Something with that name already exists", code="exists")
    if not full.parent.is_dir():
        raise NotFound("Parent folder not found")
    full.mkdir(mode=0o770)
    return _entry(full, rel)


def delete(user_id: uuid.UUID, rel: PurePosixPath) -> None:
    if rel == PurePosixPath("."):
        raise PathError("You cannot delete your whole storage")
    full = resolve(user_id, rel)
    if not full.exists():
        raise NotFound("File not found")
    if full.is_dir():
        shutil.rmtree(full)
    else:
        full.unlink()


def move(user_id: uuid.UUID, src: PurePosixPath, dst: PurePosixPath) -> Entry:
    if src == PurePosixPath(".") or dst == PurePosixPath("."):
        raise PathError("Invalid move")
    s, d = resolve(user_id, src), resolve(user_id, dst)
    if not s.exists():
        raise NotFound("File not found")
    if d.exists():
        raise Conflict("Something with that name already exists", code="exists")
    if not d.parent.is_dir():
        raise NotFound("Destination folder not found")
    if s.is_dir() and (d == s or s in d.parents):
        raise PathError("Cannot move a folder into itself")
    s.rename(d)
    return _entry(d, dst)


class QuotaExceeded(AppError):
    status_code = 413
    code = "storage_full"


async def write_stream(user_id: uuid.UUID, rel: PurePosixPath, chunks, *, quota_bytes: int, max_bytes: int,
                       overwrite: bool = False) -> tuple[Entry, int, str]:
    """Stream bytes to a temp file, enforcing quota and size limits as data arrives, then atomically rename.

    Returns (entry, bytes_written, sha256).
    """
    target = resolve(user_id, rel)
    if target.exists() and (target.is_dir() or not overwrite):
        raise Conflict("A file with that name already exists", code="exists")
    if not target.parent.is_dir():
        raise NotFound("Folder not found")
    existing = target.stat().st_size if target.exists() else 0
    available = quota_bytes - (usage_bytes(user_id) - existing)
    tmp = target.parent / f".pocketpc-upload-{uuid.uuid4().hex}"
    digest = hashlib.sha256()
    written = 0
    try:
        with open(tmp, "xb") as f:
            async for chunk in chunks:
                if not chunk:
                    continue
                written += len(chunk)
                if written > max_bytes:
                    raise AppError(f"Files larger than {max_bytes // (1024 * 1024)} MB are not allowed",
                                   code="file_too_large", status_code=413)
                if written > available:
                    raise QuotaExceeded("Not enough storage left on your plan")
                digest.update(chunk)
                f.write(chunk)
        os.replace(tmp, target)
    except BaseException:
        tmp.unlink(missing_ok=True)
        raise
    return _entry(target, rel), written, digest.hexdigest()
