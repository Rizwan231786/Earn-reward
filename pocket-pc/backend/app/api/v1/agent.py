"""Endpoint for the Windows guest agent (windows-agent/agent.ps1). Authenticated by a per-VM token."""
from __future__ import annotations

from datetime import UTC, datetime

from fastapi import APIRouter, Depends, Header
from pydantic import BaseModel, Field
from sqlalchemy import select
from sqlalchemy.ext.asyncio import AsyncSession

from app.core.errors import Unauthorized
from app.core.rate_limit import limiter
from app.core.security import hash_token
from app.db.session import get_db
from app.models import CloudInstance, PcSession, ResourceMetric
from app.models.compute import ACTIVE_SESSION_STATES

router = APIRouter(prefix="/agent", tags=["agent"])


class Heartbeat(BaseModel):
    agent_version: str = Field(max_length=32)
    cpu_percent: float | None = Field(default=None, ge=0, le=100)
    ram_used_mb: int | None = Field(default=None, ge=0)
    disk_used_gb: float | None = Field(default=None, ge=0)
    idle_seconds: int | None = Field(default=None, ge=0)


@router.post("/heartbeat", dependencies=[Depends(limiter("agent", "rate_limit_default"))])
async def heartbeat(body: Heartbeat, x_agent_token: str = Header(min_length=20, max_length=200),
                    db: AsyncSession = Depends(get_db)) -> dict:
    inst = (await db.execute(select(CloudInstance).where(CloudInstance.agent_token_hash == hash_token(x_agent_token),
                                                         CloudInstance.state != "deleted"))).scalar_one_or_none()
    if inst is None:
        raise Unauthorized("Unknown agent", code="invalid_agent_token")
    now = datetime.now(UTC)
    inst.last_heartbeat_at, inst.agent_version, inst.last_idle_seconds = now, body.agent_version, body.idle_seconds
    db.add(ResourceMetric(instance_id=inst.id, cpu_percent=body.cpu_percent, ram_used_mb=body.ram_used_mb,
                          disk_used_gb=body.disk_used_gb, idle_seconds=body.idle_seconds))
    session = (await db.execute(select(PcSession).where(PcSession.user_id == inst.user_id,
                                                        PcSession.state.in_(ACTIVE_SESSION_STATES)))).unique().scalar_one_or_none()
    if session is not None and body.idle_seconds is not None and body.idle_seconds < 60:
        session.last_activity_at = now
    return {"ok": True}
