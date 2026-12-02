from __future__ import annotations

from datetime import UTC, datetime

from fastapi import APIRouter, Depends, Request
from pydantic import BaseModel, Field
from sqlalchemy import select
from sqlalchemy.ext.asyncio import AsyncSession

from app.api.deps import get_current_user
from app.core.rate_limit import limiter
from app.db.session import get_db
from app.models import CloudInstance, PcSession, User
from app.models.compute import ACTIVE_SESSION_STATES
from app.schemas.account import PcStatusOut, SessionOut
from app.services import orchestrator, settings_service, usage
from app.services.auth_service import device_for_installation
from app.services.plans import current_subscription

router = APIRouter(prefix="/pc", tags=["pc"])


async def provisioning_availability(db: AsyncSession, user_email: str | None = None) -> tuple[bool, str | None]:
    """Whether START PC can work right now, and if not, an honest reason."""
    # Imported lazily so Phase 3 can register providers without import cycles.
    from app.core.config import get_settings

    s = get_settings()
    cfg = await settings_service.get_all(db)
    if cfg["maintenance_mode"]:
        return False, "maintenance"
    if not cfg["provisioning_enabled"]:
        return False, "provisioning_disabled"
    if s.cloud_provider != "dev" and not s.licensing_acknowledged:
        return False, "licensing_not_acknowledged"
    from app.cloud.factory import provider_configured

    if not await provider_configured(db):
        return False, "provider_not_configured"
    if user_email is not None:
        from app.cloud.factory import provider_serves

        if not await provider_serves(db, user_email):
            return False, "host_reserved"
    return True, None


@router.get("/status", response_model=PcStatusOut)
async def pc_status(user: User = Depends(get_current_user), db: AsyncSession = Depends(get_db)):
    available, reason = await provisioning_availability(db, user.email)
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


class StartRequest(BaseModel):
    performance_mode: str | None = Field(default=None, pattern=r"^(auto|basic|balanced|high)$")
    installation_id: str | None = Field(default=None, max_length=64)


@router.post("/start", response_model=SessionOut, status_code=202,
             dependencies=[Depends(limiter("pc:start", "rate_limit_auth"))])
async def start_pc(body: StartRequest, request: Request, user: User = Depends(get_current_user),
                   db: AsyncSession = Depends(get_db)):
    device_id = await device_for_installation(db, user.id, body.installation_id)
    session = await orchestrator.request_start(db, user, performance_mode=body.performance_mode,
                                               device_id=device_id, request=request)
    await db.commit()  # the worker must see the queued session
    orchestrator.enqueue("pocketpc.dispatch_queue")
    return session


@router.post("/stop", response_model=SessionOut, status_code=202,
             dependencies=[Depends(limiter("pc:stop", "rate_limit_auth"))])
async def stop_pc(request: Request, user: User = Depends(get_current_user), db: AsyncSession = Depends(get_db)):
    session = await orchestrator.request_stop(db, user, reason="user", request=request)
    await db.commit()
    if session.state == "stopping":
        orchestrator.enqueue("pocketpc.stop_session", str(session.id))
    orchestrator.enqueue("pocketpc.dispatch_queue")  # a slot may have freed up
    return session


@router.post("/restart", response_model=SessionOut, status_code=202,
             dependencies=[Depends(limiter("pc:restart", "rate_limit_auth"))])
async def restart_pc(request: Request, user: User = Depends(get_current_user), db: AsyncSession = Depends(get_db)):
    session = await orchestrator.request_restart(db, user, request=request)
    await db.commit()
    orchestrator.enqueue("pocketpc.restart_session", str(session.id))
    return session


@router.get("/metrics")
async def my_metrics(user: User = Depends(get_current_user), db: AsyncSession = Depends(get_db)) -> dict:
    """Latest resource sample reported by the Windows agent on the user's PC (null if none yet)."""
    from app.models import ResourceMetric

    inst = (await db.execute(select(CloudInstance).where(CloudInstance.user_id == user.id,
                                                         CloudInstance.state != "deleted"))).scalar_one_or_none()
    if inst is None:
        return {"latest": None}
    m = (await db.execute(select(ResourceMetric).where(ResourceMetric.instance_id == inst.id)
                          .order_by(ResourceMetric.recorded_at.desc()).limit(1))).scalar_one_or_none()
    if m is None:
        return {"latest": None}
    return {"latest": {"recorded_at": m.recorded_at.isoformat(), "cpu_percent": m.cpu_percent, "ram_used_mb": m.ram_used_mb,
                       "ram_total_mb": inst.ram_mb, "disk_used_gb": m.disk_used_gb, "storage_gb": inst.storage_gb}}
