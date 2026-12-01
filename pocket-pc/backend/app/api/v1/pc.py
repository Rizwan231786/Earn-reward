from __future__ import annotations

from datetime import UTC, datetime

from fastapi import APIRouter, Depends
from sqlalchemy import select
from sqlalchemy.ext.asyncio import AsyncSession

from app.api.deps import get_current_user
from app.db.session import get_db
from app.models import CloudInstance, PcSession, User
from app.models.compute import ACTIVE_SESSION_STATES
from app.schemas.account import PcStatusOut
from app.services import settings_service, usage
from app.services.plans import current_subscription

router = APIRouter(prefix="/pc", tags=["pc"])


async def provisioning_availability(db: AsyncSession) -> tuple[bool, str | None]:
    """Whether START PC can work right now, and if not, an honest reason."""
    # Imported lazily so Phase 3 can register providers without import cycles.
    from app.core.config import get_settings

    s = get_settings()
    if await settings_service.get(db, "maintenance_mode"):
        return False, "maintenance"
    if not await settings_service.get(db, "provisioning_enabled"):
        return False, "provisioning_disabled"
    if s.cloud_provider != "dev" and not s.licensing_acknowledged:
        return False, "licensing_not_acknowledged"
    from app.cloud.registry import get_provider

    if get_provider(s.cloud_provider) is None:
        return False, "provider_not_configured"
    return True, None


@router.get("/status", response_model=PcStatusOut)
async def pc_status(user: User = Depends(get_current_user), db: AsyncSession = Depends(get_db)):
    available, reason = await provisioning_availability(db)
    instance = (await db.execute(
        select(CloudInstance).where(CloudInstance.user_id == user.id, CloudInstance.state != "deleted")
    )).scalar_one_or_none()
    session = (await db.execute(
        select(PcSession).where(PcSession.user_id == user.id, PcSession.state.in_(ACTIVE_SESSION_STATES))
    )).scalar_one_or_none()
    sub = await current_subscription(db, user.id)
    plan = sub.plan if sub else None
    summary = await usage.summary(db, user.id, plan)
    if available and plan is None:
        available, reason = False, "no_subscription"
    if available and summary.remaining_minutes == 0:
        available, reason = False, "quota_exhausted"
    maint = await settings_service.get(db, "maintenance_message") if reason == "maintenance" else None
    return {
        "provisioning_available": available,
        "unavailable_reason": reason,
        "maintenance_message": maint or None,
        "instance": instance,
        "active_session": session,
        "plan": plan,
        "usage": summary.__dict__,
        "server_time": datetime.now(UTC),
    }
