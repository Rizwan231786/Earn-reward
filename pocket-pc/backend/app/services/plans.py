"""Plan catalogue defaults and subscription helpers."""
from __future__ import annotations

import uuid
from datetime import UTC, datetime
from decimal import Decimal

from sqlalchemy import select
from sqlalchemy.ext.asyncio import AsyncSession

from app.models import Plan, Subscription

# Default catalogue. These are *seed values only*; the live values are rows in `plans`
# and are editable from the admin panel. Prices are placeholders the operator must set
# after calculating real cloud cost (see docs/PRICING.md).
DEFAULT_PLANS: list[dict] = [
    {
        "code": "free",
        "name": "Free",
        "description": "Try a real cloud Windows PC for 30 minutes a day.",
        "is_free": True,
        "sort_order": 0,
        "price_amount": Decimal("0"),
        "billing_period": "none",
        "vcpus": 2,
        "ram_mb": 4096,
        "storage_gb": 5,
        "daily_minutes": 30,
        "monthly_minutes": 600,
        "max_session_minutes": 30,
        "idle_timeout_minutes": 5,
        "queue_priority": 0,
        "instance_sizes": {"azure": "Standard_B2s", "aws": "t3.medium", "dev": "dev-2c-4g"},
        "features": ["Standard queue", "30 min/day", "5 GB storage"],
    },
    {
        "code": "premium_8",
        "name": "Premium 8 GB",
        "description": "4 vCPU, 8 GB RAM and 30 GB storage with priority start.",
        "sort_order": 10,
        "price_amount": Decimal("0"),
        "billing_period": "month",
        "google_play_product_id": "pocketpc_premium_8",
        "vcpus": 4,
        "ram_mb": 8192,
        "storage_gb": 30,
        "daily_minutes": 240,
        "monthly_minutes": 3000,
        "max_session_minutes": 240,
        "idle_timeout_minutes": 15,
        "queue_priority": 10,
        "instance_sizes": {"azure": "Standard_B4ms", "aws": "t3.xlarge", "dev": "dev-4c-8g"},
        "features": ["Priority provisioning", "4 h sessions", "30 GB storage"],
    },
    {
        "code": "premium_16",
        "name": "Premium 16 GB",
        "description": "4 vCPU, 16 GB RAM and 100 GB storage for heavier apps.",
        "sort_order": 20,
        "price_amount": Decimal("0"),
        "billing_period": "month",
        "google_play_product_id": "pocketpc_premium_16",
        "vcpus": 4,
        "ram_mb": 16384,
        "storage_gb": 100,
        "daily_minutes": 480,
        "monthly_minutes": 6000,
        "max_session_minutes": 480,
        "idle_timeout_minutes": 20,
        "queue_priority": 20,
        "instance_sizes": {"azure": "Standard_D4s_v5", "aws": "m6i.xlarge", "dev": "dev-4c-16g"},
        "features": ["Highest priority", "8 h sessions", "100 GB storage"],
    },
]


async def seed_default_plans(db: AsyncSession) -> int:
    """Insert default plans that don't exist yet. Never overwrites admin edits."""
    existing = set((await db.execute(select(Plan.code))).scalars().all())
    created = 0
    for p in DEFAULT_PLANS:
        if p["code"] not in existing:
            db.add(Plan(**p))
            created += 1
    await db.flush()
    return created


async def get_free_plan(db: AsyncSession) -> Plan | None:
    res = await db.execute(select(Plan).where(Plan.is_free.is_(True), Plan.is_active.is_(True)).order_by(Plan.sort_order).limit(1))
    return res.scalar_one_or_none()


async def assign_free_plan(db: AsyncSession, user_id: uuid.UUID) -> Subscription | None:
    plan = await get_free_plan(db)
    if plan is None:
        return None
    sub = Subscription(user_id=user_id, plan_id=plan.id, status="active",
                       current_period_start=datetime.now(UTC), source="system")
    db.add(sub)
    await db.flush()
    return sub


async def current_subscription(db: AsyncSession, user_id: uuid.UUID) -> Subscription | None:
    res = await db.execute(
        select(Subscription)
        .where(Subscription.user_id == user_id, Subscription.status.in_(("active", "trialing", "past_due")))
        .limit(1)
    )
    return res.scalar_one_or_none()
