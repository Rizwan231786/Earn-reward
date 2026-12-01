"""Runtime system settings stored in `system_settings` and editable from the admin panel.

Each known key has a default and a validator; unknown keys are rejected.
"""
from __future__ import annotations

import uuid
import time
from dataclasses import dataclass
from typing import Any, Callable

from sqlalchemy import select
from sqlalchemy.ext.asyncio import AsyncSession

from app.core.errors import AppError
from app.models import SystemSetting


@dataclass(frozen=True)
class SettingDef:
    default: Any
    description: str
    validate: Callable[[Any], bool]


def _bool(v: Any) -> bool:
    return isinstance(v, bool)


def _int_range(lo: int, hi: int) -> Callable[[Any], bool]:
    return lambda v: isinstance(v, int) and not isinstance(v, bool) and lo <= v <= hi


def _float_range(lo: float, hi: float) -> Callable[[Any], bool]:
    return lambda v: isinstance(v, (int, float)) and not isinstance(v, bool) and lo <= v <= hi


def _str(maxlen: int) -> Callable[[Any], bool]:
    return lambda v: isinstance(v, str) and len(v) <= maxlen


DEFINITIONS: dict[str, SettingDef] = {
    "provisioning_enabled": SettingDef(False, "Master switch: allow users to start cloud PCs.", _bool),
    "maintenance_mode": SettingDef(False, "Block new PC starts and show a maintenance notice.", _bool),
    "maintenance_message": SettingDef("", "Message shown to users during maintenance.", _str(300)),
    "registration_enabled": SettingDef(True, "Allow new account registrations.", _bool),
    "max_concurrent_instances": SettingDef(20, "Global cap on simultaneously running cloud PCs.", _int_range(0, 100000)),
    "boot_timeout_minutes": SettingDef(15, "Fail a start if Windows is not ready within this time.", _int_range(3, 60)),
    "support_email": SettingDef("", "Support email shown in the app.", _str(200)),
    "max_upload_mb": SettingDef(2048, "Largest single file a user may upload (MB).", _int_range(1, 51200)),
    "monthly_budget_usd": SettingDef(0, "Alert threshold for estimated monthly cloud spend (0 = off).", _int_range(0, 10_000_000)),
    "auto_pause_on_budget": SettingDef(False, "Switch off new PC starts automatically when the monthly budget is reached.", _bool),
    "disk_cost_per_gb_month": SettingDef(0.0, "Your provider's managed-disk price per GB-month, for cost estimates (0 = not estimated).", _float_range(0, 100)),
    "free_instance_retention_days": SettingDef(30, "Delete Free-plan machines unused for this many days (0 = never). Users are warned 7 days before.", _int_range(0, 3650)),
}


# Settings are read on hot paths (every dashboard poll). Cache them per process for a few seconds;
# an admin update clears this process's cache immediately, other workers pick it up within CACHE_TTL.
CACHE_TTL = 5.0
_cache: tuple[float, dict[str, Any]] | None = None


def invalidate_cache() -> None:
    global _cache
    _cache = None


async def get_all(db: AsyncSession, *, fresh: bool = False) -> dict[str, Any]:
    global _cache
    now = time.monotonic()
    if not fresh and _cache is not None and now - _cache[0] < CACHE_TTL:
        return dict(_cache[1])
    rows = {r.key: r.value for r in (await db.execute(select(SystemSetting))).scalars().all()}
    values = {k: rows.get(k, d.default) for k, d in DEFINITIONS.items()}
    _cache = (now, values)
    return dict(values)


async def get(db: AsyncSession, key: str) -> Any:
    return (await get_all(db))[key]


async def update(db: AsyncSession, changes: dict[str, Any], actor_id: uuid.UUID | None) -> dict[str, Any]:
    for key, value in changes.items():
        d = DEFINITIONS.get(key)
        if d is None:
            raise AppError(f"Unknown setting '{key}'", code="unknown_setting", status_code=422)
        if not d.validate(value):
            raise AppError(f"Invalid value for '{key}'", code="invalid_setting", status_code=422)
        row = await db.get(SystemSetting, key)
        if row is None:
            db.add(SystemSetting(key=key, value=value, description=d.description, updated_by_id=actor_id))
        else:
            row.value, row.updated_by_id = value, actor_id
    await db.flush()
    values = await get_all(db, fresh=True)
    invalidate_cache()  # don't keep values from a transaction that might still roll back
    return values
