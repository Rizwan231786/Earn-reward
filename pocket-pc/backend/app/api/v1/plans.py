from __future__ import annotations

import uuid
from decimal import Decimal

from fastapi import APIRouter, Depends
from pydantic import BaseModel, ConfigDict
from sqlalchemy import select
from sqlalchemy.ext.asyncio import AsyncSession

from app.db.session import get_db
from app.models import Plan

router = APIRouter(prefix="/plans", tags=["plans"])


class PlanOut(BaseModel):
    model_config = ConfigDict(from_attributes=True)
    id: uuid.UUID
    code: str
    name: str
    description: str
    is_free: bool
    price_amount: Decimal
    currency: str
    billing_period: str
    google_play_product_id: str | None
    vcpus: int
    ram_mb: int
    storage_gb: int
    daily_minutes: int | None
    monthly_minutes: int | None
    max_session_minutes: int
    idle_timeout_minutes: int
    queue_priority: int
    features: list


@router.get("", response_model=list[PlanOut])
async def list_plans(db: AsyncSession = Depends(get_db)) -> list[Plan]:
    res = await db.execute(
        select(Plan).where(Plan.is_active.is_(True), Plan.is_public.is_(True)).order_by(Plan.sort_order, Plan.code)
    )
    return list(res.scalars().all())
