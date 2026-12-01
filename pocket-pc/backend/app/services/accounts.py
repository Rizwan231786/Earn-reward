"""Password reset and account deletion."""
from __future__ import annotations

import hmac
import secrets
import shutil
import uuid
from datetime import UTC, datetime, timedelta

from fastapi import Request
from sqlalchemy import delete, select, update
from sqlalchemy.ext.asyncio import AsyncSession

from app.core.errors import AppError, Unauthorized
from app.core.security import hash_password_async, hash_token, verify_password_async
from app.models import CloudInstance, Device, PasswordReset, PcSession, Subscription, User
from app.models.compute import ACTIVE_SESSION_STATES
from app.services import auth_service
from app.services.audit import audit
from app.services.email import send_email

RESET_TTL = timedelta(minutes=15)
MAX_ATTEMPTS = 5


def _now() -> datetime:
    return datetime.now(UTC)


async def request_reset(db: AsyncSession, email: str, request: Request | None) -> None:
    """Always behaves the same whether or not the account exists (no account enumeration)."""
    user = await auth_service.get_user_by_email(db, email)
    if user is None or user.status != "active":
        await audit(db, "auth.password_reset.request", request=request, success=False, details={"reason": "no_account"})
        return
    await db.execute(update(PasswordReset).where(PasswordReset.user_id == user.id, PasswordReset.used_at.is_(None))
                     .values(used_at=_now()))  # older codes stop working
    code = f"{secrets.randbelow(1_000_000):06d}"
    db.add(PasswordReset(user_id=user.id, code_hash=hash_token(f"{user.id}:{code}"), expires_at=_now() + RESET_TTL))
    await db.flush()
    await send_email(user.email, "Your Pocket PC password reset code",
                     f"Your Pocket PC password reset code is {code}\n\nIt expires in 15 minutes. "
                     "If you didn't ask to reset your password, you can ignore this email.")
    await audit(db, "auth.password_reset.request", actor_user_id=user.id, request=request)


async def confirm_reset(db: AsyncSession, email: str, code: str, new_password: str, request: Request | None) -> None:
    generic = Unauthorized("That code is invalid or has expired", code="invalid_reset_code")
    user = await auth_service.get_user_by_email(db, email)
    if user is None or user.status != "active":
        raise generic
    pr = (await db.execute(select(PasswordReset).where(PasswordReset.user_id == user.id, PasswordReset.used_at.is_(None),
                                                       PasswordReset.expires_at > _now())
                           .order_by(PasswordReset.created_at.desc()).limit(1).with_for_update())).scalar_one_or_none()
    if pr is None or pr.attempts >= MAX_ATTEMPTS:
        raise generic
    pr.attempts += 1
    if not hmac.compare_digest(pr.code_hash, hash_token(f"{user.id}:{code.strip()}")):
        await audit(db, "auth.password_reset.confirm", actor_user_id=user.id, request=request, success=False)
        await db.commit()  # keep the attempt count
        raise generic
    pr.used_at = _now()
    user.password_hash = await hash_password_async(new_password)
    user.failed_login_count, user.locked_until = 0, None
    await auth_service.logout_all(db, user.id)
    await audit(db, "auth.password_reset.confirm", actor_user_id=user.id, request=request)


async def delete_account(db: AsyncSession, user: User, password: str, request: Request | None) -> uuid.UUID | None:
    """Erase personal data and schedule the cloud machine for deletion.

    Kept (legal/financial records): payments and audit entries, linked to the anonymised user id.
    Returns the active session id that must be stopped, if any.
    """
    if not await verify_password_async(user.password_hash, password):
        await audit(db, "account.delete", actor_user_id=user.id, request=request, success=False)
        await db.commit()
        raise Unauthorized("Password is incorrect", code="invalid_credentials")
    session = (await db.execute(select(PcSession).where(PcSession.user_id == user.id,
                                                        PcSession.state.in_(ACTIVE_SESSION_STATES)).with_for_update(of=PcSession)))\
        .unique().scalar_one_or_none()
    stop_id = None
    if session is not None:
        if session.state == "queued":
            session.state, session.ended_at, session.stop_reason = "stopped", _now(), "account_deleted"
        else:
            session.state, session.stop_reason = "stopping", "account_deleted"
            stop_id = session.id
    await db.execute(update(Subscription).where(Subscription.user_id == user.id,
                                                Subscription.status.in_(("active", "trialing", "past_due")))
                     .values(status="canceled", current_period_end=_now()))
    await auth_service.logout_all(db, user.id)
    original = user.email
    user.email = f"deleted-{user.id}@deleted.invalid"
    user.password_hash = await hash_password_async(secrets.token_urlsafe(32))
    user.status = "deleted"
    if user.profile:
        user.profile.display_name, user.profile.country, user.profile.avatar_url = "Deleted user", None, None
        user.profile.marketing_opt_in = False
    await db.execute(delete(Device).where(Device.user_id == user.id))
    from app.services.files import user_root

    shutil.rmtree(user_root(user.id, create=False), ignore_errors=True)
    await audit(db, "account.delete", actor_user_id=user.id, request=request,
                details={"email_domain": original.split("@")[-1]})
    return stop_id


async def erase_instance(user_id: str) -> str:
    """Worker job: delete the user's VM, NIC and disks once any running session has stopped."""
    from app.cloud.base import InstanceRef, ProviderError
    from app.cloud.factory import get_provider
    from app.db.session import get_sessionmaker
    from app.services.orchestrator import _close

    async with get_sessionmaker()() as db:
        inst = (await db.execute(select(CloudInstance).where(CloudInstance.user_id == uuid.UUID(user_id),
                                                             CloudInstance.state != "deleted"))).scalar_one_or_none()
        if inst is None:
            return "nothing"
        active = (await db.execute(select(PcSession.id).where(PcSession.user_id == inst.user_id,
                                                              PcSession.state.in_(ACTIVE_SESSION_STATES)))).first()
        if active:
            raise AppError("session still stopping", code="retry")  # retried by Celery
        if inst.provider_resource_id:
            provider = await get_provider(db)
            if provider is None:
                return "no_provider"
            try:
                await provider.delete_instance(InstanceRef(inst.provider_resource_id, inst.data_disk_resource_id),
                                               keep_data_disk=False)
            except ProviderError:
                raise
            finally:
                await _close(provider)
        inst.state, inst.state_reason = "deleted", "Account deleted"
        inst.provider_resource_id = inst.data_disk_resource_id = inst.private_ip = None
        inst.rdp_credentials_enc = inst.agent_token_hash = None
        await db.commit()
        return "deleted"
