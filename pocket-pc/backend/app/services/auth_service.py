"""Registration, login, and refresh-token rotation with reuse detection."""
from __future__ import annotations

import uuid
from datetime import UTC, datetime, timedelta

from fastapi import Request
from sqlalchemy import func, select, update
from sqlalchemy.exc import IntegrityError
from sqlalchemy.ext.asyncio import AsyncSession

from app.core.config import get_settings
from app.core.errors import Conflict, Forbidden, Unauthorized
from app.core.rate_limit import client_ip
from app.core.security import (
    create_access_token,
    hash_password_async,
    hash_token,
    needs_rehash,
    new_opaque_token,
    verify_password_async,
)
from app.models import Device, Profile, RefreshToken, User
from app.schemas.auth import TokenPair
from app.services.audit import audit
from app.services.plans import assign_free_plan

MAX_FAILED_LOGINS = 8
LOCKOUT = timedelta(minutes=15)


def _now() -> datetime:
    return datetime.now(UTC)


def _roles(user: User) -> list[str]:
    return [user.admin.role] if user.admin and user.admin.is_active else []


async def get_user_by_email(db: AsyncSession, email: str) -> User | None:
    res = await db.execute(select(User).where(func.lower(User.email) == email.lower()))
    return res.scalar_one_or_none()


async def register(db: AsyncSession, *, email: str, password: str, display_name: str, request: Request | None) -> User:
    from app.services import settings_service

    if not await settings_service.get(db, "registration_enabled"):
        raise Forbidden("New registrations are temporarily closed", code="registration_closed")
    if await get_user_by_email(db, email):
        raise Conflict("An account with this email already exists", code="email_taken")
    user = User(email=email.lower(), password_hash=await hash_password_async(password))
    user.profile = Profile(display_name=display_name)
    db.add(user)
    try:
        await db.flush()
    except IntegrityError as e:  # race on the unique index
        raise Conflict("An account with this email already exists", code="email_taken") from e
    await assign_free_plan(db, user.id)
    await db.refresh(user, ["profile", "admin"])
    await audit(db, "auth.register", actor_user_id=user.id, target_type="user", target_id=user.id, request=request)
    return user


async def authenticate(db: AsyncSession, *, email: str, password: str, request: Request | None) -> User:
    user = await get_user_by_email(db, email)
    now = _now()
    if user and user.locked_until and user.locked_until > now:
        await audit(db, "auth.login", actor_user_id=user.id, request=request, success=False, details={"reason": "locked"})
        raise Forbidden("Account temporarily locked after too many failed attempts. Try again later.", code="account_locked")

    ok = await verify_password_async(user.password_hash if user else None, password)
    if not user or not ok:
        if user:
            user.failed_login_count += 1
            if user.failed_login_count >= MAX_FAILED_LOGINS:
                user.locked_until = now + LOCKOUT
                user.failed_login_count = 0
        await audit(db, "auth.login", actor_user_id=user.id if user else None, request=request, success=False,
                    details={"reason": "bad_credentials"})
        raise Unauthorized("Incorrect email or password", code="invalid_credentials")

    if user.status != "active":
        raise Forbidden("This account is not active", code="account_inactive")

    if needs_rehash(user.password_hash):
        user.password_hash = await hash_password_async(password)
    user.failed_login_count = 0
    user.locked_until = None
    user.last_login_at = now
    await audit(db, "auth.login", actor_user_id=user.id, request=request)
    return user


async def issue_tokens(
    db: AsyncSession, user: User, *, request: Request | None, family_id: uuid.UUID | None = None,
    device_id: uuid.UUID | None = None, rotated_from: RefreshToken | None = None,
) -> TokenPair:
    s = get_settings()
    family = family_id or uuid.uuid4()
    raw = new_opaque_token()
    rt = RefreshToken(
        id=uuid.uuid4(),
        user_id=user.id,
        token_hash=hash_token(raw),
        family_id=family,
        device_id=device_id,
        expires_at=_now() + timedelta(seconds=s.refresh_token_ttl_seconds),
        ip_address=client_ip(request) if request else None,
        user_agent=(request.headers.get("user-agent") or "")[:256] if request else None,
    )
    db.add(rt)
    await db.flush()
    if rotated_from is not None:
        rotated_from.replaced_by_id = rt.id
    access, ttl = create_access_token(user.id, roles=_roles(user), session_family=family)
    return TokenPair(access_token=access, refresh_token=raw, expires_in=ttl)


async def device_for_installation(db: AsyncSession, user_id: uuid.UUID, installation_id: str | None) -> uuid.UUID | None:
    if not installation_id:
        return None
    res = await db.execute(select(Device.id).where(Device.user_id == user_id, Device.installation_id == installation_id))
    return res.scalar_one_or_none()


async def revoke_family(db: AsyncSession, family_id: uuid.UUID, reason: str) -> None:
    await db.execute(
        update(RefreshToken)
        .where(RefreshToken.family_id == family_id, RefreshToken.revoked_at.is_(None))
        .values(revoked_at=_now(), revoked_reason=reason)
    )


async def rotate_refresh(db: AsyncSession, raw_token: str, *, request: Request | None) -> tuple[User, TokenPair]:
    res = await db.execute(
        select(RefreshToken).where(RefreshToken.token_hash == hash_token(raw_token)).with_for_update()
    )
    rt = res.scalar_one_or_none()
    if rt is None:
        raise Unauthorized("Invalid refresh token", code="invalid_refresh_token")

    now = _now()
    if rt.used_at is not None or rt.revoked_at is not None:
        # Reuse of a rotated/revoked token => likely theft. Kill the whole family.
        await revoke_family(db, rt.family_id, "reuse_detected")
        await audit(db, "auth.refresh_reuse", actor_user_id=rt.user_id, target_type="token_family",
                    target_id=rt.family_id, request=request, success=False)
        # Commit the revocation even though we raise.
        await db.commit()
        raise Unauthorized("Refresh token has already been used. Please sign in again.", code="refresh_token_reused")
    if rt.expires_at <= now:
        raise Unauthorized("Refresh token expired", code="refresh_token_expired")

    user = await db.get(User, rt.user_id)
    if user is None or user.status != "active":
        await revoke_family(db, rt.family_id, "user_inactive")
        raise Unauthorized("Account not active", code="account_inactive")

    rt.used_at = now
    tokens = await issue_tokens(db, user, request=request, family_id=rt.family_id, device_id=rt.device_id, rotated_from=rt)
    return user, tokens


async def logout(db: AsyncSession, raw_token: str, user_id: uuid.UUID) -> None:
    res = await db.execute(select(RefreshToken).where(RefreshToken.token_hash == hash_token(raw_token)))
    rt = res.scalar_one_or_none()
    if rt and rt.user_id == user_id:
        await revoke_family(db, rt.family_id, "logout")


async def logout_all(db: AsyncSession, user_id: uuid.UUID) -> None:
    await db.execute(
        update(RefreshToken)
        .where(RefreshToken.user_id == user_id, RefreshToken.revoked_at.is_(None))
        .values(revoked_at=_now(), revoked_reason="logout_all")
    )
