from __future__ import annotations

import uuid
from datetime import UTC, datetime

from fastapi import APIRouter, Depends, Query, Request
from sqlalchemy import func, select, update
from sqlalchemy.ext.asyncio import AsyncSession

from app.api.deps import get_current_user
from app.core.errors import NotFound
from app.core.rate_limit import limiter
from app.db.session import get_db
from app.models import Notification, PcSession, SupportTicket, User
from app.schemas.account import (
    DailyUsage,
    NotificationOut,
    Page,
    SessionOut,
    SubscriptionOut,
    SupportTicketIn,
    SupportTicketOut,
    UsageSummaryOut,
)
from app.services import usage
from app.services.audit import audit
from app.services.plans import current_subscription

router = APIRouter(prefix="/me", tags=["account"])


@router.get("/subscription", response_model=SubscriptionOut | None)
async def my_subscription(user: User = Depends(get_current_user), db: AsyncSession = Depends(get_db)):
    return await current_subscription(db, user.id)


@router.get("/usage", response_model=UsageSummaryOut)
async def my_usage(user: User = Depends(get_current_user), db: AsyncSession = Depends(get_db)):
    sub = await current_subscription(db, user.id)
    return (await usage.summary(db, user.id, sub.plan if sub else None)).__dict__


@router.get("/usage/daily", response_model=list[DailyUsage])
async def my_daily_usage(days: int = Query(30, ge=1, le=90), user: User = Depends(get_current_user),
                         db: AsyncSession = Depends(get_db)):
    return await usage.daily_history(db, user.id, days)


@router.get("/sessions", response_model=Page[SessionOut])
async def my_sessions(limit: int = Query(20, ge=1, le=100), offset: int = Query(0, ge=0),
                      user: User = Depends(get_current_user), db: AsyncSession = Depends(get_db)):
    base = select(PcSession).where(PcSession.user_id == user.id)
    total = (await db.execute(select(func.count()).select_from(base.subquery()))).scalar_one()
    rows = (await db.execute(base.order_by(PcSession.requested_at.desc()).limit(limit).offset(offset))).scalars().all()
    return {"items": rows, "total": total, "limit": limit, "offset": offset}


@router.get("/notifications", response_model=list[NotificationOut])
async def my_notifications(unread_only: bool = False, user: User = Depends(get_current_user),
                           db: AsyncSession = Depends(get_db)):
    q = select(Notification).where(Notification.user_id == user.id)
    if unread_only:
        q = q.where(Notification.read_at.is_(None))
    return (await db.execute(q.order_by(Notification.created_at.desc()).limit(100))).scalars().all()


@router.post("/notifications/{notification_id}/read", response_model=NotificationOut)
async def mark_read(notification_id: uuid.UUID, user: User = Depends(get_current_user), db: AsyncSession = Depends(get_db)):
    n = await db.get(Notification, notification_id)
    if n is None or n.user_id != user.id:
        raise NotFound("Notification not found")
    n.read_at = n.read_at or datetime.now(UTC)
    await db.flush()
    return n


@router.post("/notifications/read-all", response_model=dict)
async def mark_all_read(user: User = Depends(get_current_user), db: AsyncSession = Depends(get_db)):
    res = await db.execute(update(Notification).where(Notification.user_id == user.id, Notification.read_at.is_(None))
                           .values(read_at=datetime.now(UTC)))
    return {"updated": res.rowcount}


@router.post("/support", response_model=SupportTicketOut, status_code=201,
             dependencies=[Depends(limiter("support", "rate_limit_auth"))])
async def create_ticket(body: SupportTicketIn, request: Request, user: User = Depends(get_current_user),
                        db: AsyncSession = Depends(get_db)):
    t = SupportTicket(user_id=user.id, **body.model_dump())
    db.add(t)
    await db.flush()
    await audit(db, "support.create", actor_user_id=user.id, target_type="ticket", target_id=t.id, request=request)
    await db.refresh(t)
    return t


@router.get("/support", response_model=list[SupportTicketOut])
async def my_tickets(user: User = Depends(get_current_user), db: AsyncSession = Depends(get_db)):
    return (await db.execute(select(SupportTicket).where(SupportTicket.user_id == user.id)
                             .order_by(SupportTicket.created_at.desc()).limit(50))).scalars().all()
