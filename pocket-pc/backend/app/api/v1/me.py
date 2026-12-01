from __future__ import annotations

from datetime import UTC, datetime

from fastapi import APIRouter, Depends, Request, Response, status
from sqlalchemy import select
from sqlalchemy.ext.asyncio import AsyncSession

from app.api.deps import get_current_user
from app.api.v1.auth import user_out
from app.core.errors import Unauthorized
from app.core.security import hash_password, verify_password
from app.db.session import get_db
from app.models import Device, User
from app.schemas.auth import ChangePasswordRequest, DeviceIn, DeviceOut, ProfileUpdate, UserOut
from app.services import auth_service
from app.services.audit import audit
from app.services.devices import recommend_mode

router = APIRouter(prefix="/me", tags=["me"])


@router.get("", response_model=UserOut)
async def me(user: User = Depends(get_current_user)) -> UserOut:
    return user_out(user)


@router.patch("/profile", response_model=UserOut)
async def update_profile(body: ProfileUpdate, user: User = Depends(get_current_user),
                         db: AsyncSession = Depends(get_db)) -> UserOut:
    for k, v in body.model_dump(exclude_unset=True).items():
        if v is not None:
            setattr(user.profile, k, v.strip() if isinstance(v, str) and k == "display_name" else v)
    await db.flush()
    return user_out(user)


@router.post("/password", status_code=status.HTTP_204_NO_CONTENT, response_class=Response, response_model=None)
async def change_password(body: ChangePasswordRequest, request: Request, user: User = Depends(get_current_user),
                          db: AsyncSession = Depends(get_db)) -> None:
    if not verify_password(user.password_hash, body.current_password):
        await audit(db, "auth.change_password", actor_user_id=user.id, request=request, success=False)
        await db.commit()
        raise Unauthorized("Current password is incorrect", code="invalid_credentials")
    user.password_hash = hash_password(body.new_password)
    await auth_service.logout_all(db, user.id)
    await audit(db, "auth.change_password", actor_user_id=user.id, request=request)


@router.put("/devices", response_model=DeviceOut)
async def upsert_device(body: DeviceIn, user: User = Depends(get_current_user), db: AsyncSession = Depends(get_db)) -> Device:
    res = await db.execute(select(Device).where(Device.user_id == user.id, Device.installation_id == body.installation_id))
    device = res.scalar_one_or_none()
    if device is None:
        device = Device(user_id=user.id, installation_id=body.installation_id)
        db.add(device)
    for k, v in body.model_dump().items():
        setattr(device, k, v)
    device.recommended_mode = recommend_mode(
        total_ram_mb=body.total_ram_mb, cpu_cores=body.cpu_cores, android_sdk=body.android_sdk,
        cpu_abi=body.cpu_abi, screen_width=body.screen_width, screen_height=body.screen_height,
        video_codecs=body.video_codecs,
    )
    device.last_seen_at = datetime.now(UTC)
    await db.flush()
    return device


@router.get("/devices", response_model=list[DeviceOut])
async def list_devices(user: User = Depends(get_current_user), db: AsyncSession = Depends(get_db)) -> list[Device]:
    res = await db.execute(select(Device).where(Device.user_id == user.id).order_by(Device.last_seen_at.desc().nullslast()))
    return list(res.scalars().all())
