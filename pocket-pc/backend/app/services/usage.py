"""Usage accounting: reads metered `usage_records` and the plan to compute remaining allowance."""
from __future__ import annotations

import uuid
from dataclasses import dataclass
from datetime import UTC, date, datetime, timedelta

from sqlalchemy import func, select
from sqlalchemy.ext.asyncio import AsyncSession

from app.models import Plan, UsageRecord


@dataclass
class UsageSummary:
    today_seconds: int
    month_seconds: int
    daily_limit_minutes: int | None
    monthly_limit_minutes: int | None
    remaining_today_minutes: int | None
    remaining_month_minutes: int | None
    remaining_minutes: int | None  # min of daily/monthly remaining; None = no cap
    resets_at: datetime


def _today() -> date:
    return datetime.now(UTC).date()


async def used_seconds(db: AsyncSession, user_id: uuid.UUID, since: date, until: date | None = None) -> int:
    q = select(func.coalesce(func.sum(UsageRecord.seconds), 0)).where(
        UsageRecord.user_id == user_id, UsageRecord.usage_date >= since
    )
    if until is not None:
        q = q.where(UsageRecord.usage_date <= until)
    return int((await db.execute(q)).scalar_one())


async def summary(db: AsyncSession, user_id: uuid.UUID, plan: Plan | None) -> UsageSummary:
    today = _today()
    month_start = today.replace(day=1)
    today_s = await used_seconds(db, user_id, today)
    month_s = await used_seconds(db, user_id, month_start)
    daily = plan.daily_minutes if plan else 0
    monthly = plan.monthly_minutes if plan else 0
    rem_d = None if daily is None else max(0, daily - today_s // 60)
    rem_m = None if monthly is None else max(0, monthly - month_s // 60)
    candidates = [x for x in (rem_d, rem_m) if x is not None]
    tomorrow = datetime(today.year, today.month, today.day, tzinfo=UTC)
    return UsageSummary(
        today_seconds=today_s, month_seconds=month_s,
        daily_limit_minutes=daily, monthly_limit_minutes=monthly,
        remaining_today_minutes=rem_d, remaining_month_minutes=rem_m,
        remaining_minutes=min(candidates) if candidates else None,
        resets_at=tomorrow + timedelta(days=1),
    )


async def daily_history(db: AsyncSession, user_id: uuid.UUID, days: int = 30) -> list[dict]:
    start = _today() - timedelta(days=days - 1)
    rows = (await db.execute(
        select(UsageRecord.usage_date, func.sum(UsageRecord.seconds))
        .where(UsageRecord.user_id == user_id, UsageRecord.usage_date >= start)
        .group_by(UsageRecord.usage_date).order_by(UsageRecord.usage_date)
    )).all()
    by_day = {d: int(s) for d, s in rows}
    return [{"date": (start + timedelta(days=i)).isoformat(), "seconds": by_day.get(start + timedelta(days=i), 0)}
            for i in range(days)]
