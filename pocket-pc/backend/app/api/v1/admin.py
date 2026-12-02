"""Administrative API. Every route is role-protected; every write is audit-logged.

Roles: support (users/sessions/tickets read, ticket replies), finance (stats & reports),
admin (all operations except role grants & provider credentials), superadmin (everything).
"""
from __future__ import annotations

import uuid
from datetime import UTC, date, datetime, timedelta
from decimal import Decimal
from typing import Any

from fastapi import APIRouter, Depends, Query, Request
from pydantic import BaseModel, ConfigDict, Field
from sqlalchemy import Date, cast, func, or_, select
from sqlalchemy.exc import IntegrityError
from sqlalchemy.ext.asyncio import AsyncSession

from app.api.deps import require_role
from app.api.v1.plans import PlanOut
from app.core import crypto
from app.core.errors import AppError, Conflict, Forbidden, NotFound
from app.db.session import get_db
from app.models import (
    AdminUser,
    AuditLog,
    CloudInstance,
    Notification,
    PcSession,
    Plan,
    Profile,
    ProviderCredential,
    Subscription,
    SupportTicket,
    UsageRecord,
    User,
)
from app.models.compute import ACTIVE_SESSION_STATES
from app.schemas.account import InstanceOut, Page, SessionOut, SubscriptionOut, SupportTicketOut
from app.services import auth_service, settings_service, usage
from app.services.audit import audit
from app.services.plans import current_subscription

router = APIRouter(prefix="/admin", tags=["admin"])

support_up = require_role("support")
finance_or_support = require_role("support", "finance")
admin_only = require_role("admin")
superadmin_only = require_role("superadmin")


def _now() -> datetime:
    return datetime.now(UTC)


async def _page(db: AsyncSession, q, limit: int, offset: int, order) -> dict:
    total = (await db.execute(select(func.count()).select_from(q.subquery()))).scalar_one()
    items = (await db.execute(q.order_by(order).limit(limit).offset(offset))).scalars().all()
    return {"items": items, "total": total, "limit": limit, "offset": offset}


# --------------------------------------------------------------------------- dashboard


@router.get("/stats")
async def stats(_: User = Depends(finance_or_support), db: AsyncSession = Depends(get_db)) -> dict[str, Any]:
    now = _now()
    today = now.date()
    month_start = today.replace(day=1)
    scalar = lambda q: db.execute(q)  # noqa: E731

    users_total = (await scalar(select(func.count(User.id)).where(User.status != "deleted"))).scalar_one()
    users_new_7d = (await scalar(select(func.count(User.id)).where(User.created_at >= now - timedelta(days=7)))).scalar_one()
    subs_by_plan = (await scalar(
        select(Plan.code, func.count(Subscription.id)).join(Plan, Plan.id == Subscription.plan_id)
        .where(Subscription.status.in_(("active", "trialing", "past_due"))).group_by(Plan.code)
    )).all()
    instances_by_state = (await scalar(
        select(CloudInstance.state, func.count(CloudInstance.id)).where(CloudInstance.state != "deleted")
        .group_by(CloudInstance.state)
    )).all()
    active_sessions = (await scalar(select(func.count(PcSession.id)).where(PcSession.state.in_(ACTIVE_SESSION_STATES)))).scalar_one()
    seconds_today = (await scalar(select(func.coalesce(func.sum(UsageRecord.seconds), 0)).where(UsageRecord.usage_date == today))).scalar_one()
    month = (await scalar(
        select(func.coalesce(func.sum(UsageRecord.seconds), 0), func.coalesce(func.sum(UsageRecord.cost_estimate), 0))
        .where(UsageRecord.usage_date >= month_start)
    )).one()
    open_tickets = (await scalar(select(func.count(SupportTicket.id)).where(SupportTicket.status == "open"))).scalar_one()
    signups = (await scalar(
        select(cast(User.created_at, Date), func.count(User.id))
        .where(User.created_at >= now - timedelta(days=13)).group_by(cast(User.created_at, Date))
    )).all()
    signup_map = {d: c for d, c in signups}
    budget = await settings_service.get(db, "monthly_budget_usd")
    return {
        "users_total": users_total,
        "users_new_7d": users_new_7d,
        "subscriptions_by_plan": {c: n for c, n in subs_by_plan},
        "instances_by_state": {s: n for s, n in instances_by_state},
        "active_sessions": active_sessions,
        "minutes_today": int(seconds_today) // 60,
        "minutes_month": int(month[0]) // 60,
        "estimated_cost_month": str(Decimal(month[1]).quantize(Decimal("0.01"))),
        "monthly_budget_usd": budget,
        "open_support_tickets": open_tickets,
        "signups_14d": [
            {"date": (today - timedelta(days=13 - i)).isoformat(), "count": signup_map.get(today - timedelta(days=13 - i), 0)}
            for i in range(14)
        ],
    }


# --------------------------------------------------------------------------- users


class AdminUserRow(BaseModel):
    model_config = ConfigDict(from_attributes=True)
    id: uuid.UUID
    email: str
    status: str
    email_verified: bool
    created_at: datetime
    last_login_at: datetime | None
    display_name: str | None = None
    admin_role: str | None = None
    plan_code: str | None = None


def _row(u: User, plan_code: str | None = None) -> AdminUserRow:
    r = AdminUserRow.model_validate(u)
    r.display_name = u.profile.display_name if u.profile else None
    r.admin_role = u.admin.role if u.admin and u.admin.is_active else None
    r.plan_code = plan_code
    return r


@router.get("/users", response_model=Page[AdminUserRow])
async def list_users(q: str | None = Query(None, max_length=120), status: str | None = None,
                     limit: int = Query(25, ge=1, le=200), offset: int = Query(0, ge=0),
                     _: User = Depends(support_up), db: AsyncSession = Depends(get_db)):
    base = select(User)
    if q:
        like = f"%{q.lower()}%"
        base = base.outerjoin(Profile, Profile.user_id == User.id).where(
            or_(func.lower(User.email).like(like), func.lower(Profile.display_name).like(like)))
    if status:
        base = base.where(User.status == status)
    page = await _page(db, base, limit, offset, User.created_at.desc())
    ids = [u.id for u in page["items"]]
    plans = dict((await db.execute(
        select(Subscription.user_id, Plan.code).join(Plan, Plan.id == Subscription.plan_id)
        .where(Subscription.user_id.in_(ids), Subscription.status.in_(("active", "trialing", "past_due")))
    )).all()) if ids else {}
    page["items"] = [_row(u, plans.get(u.id)) for u in page["items"]]
    return page


@router.get("/users/{user_id}")
async def get_user(user_id: uuid.UUID, _: User = Depends(support_up), db: AsyncSession = Depends(get_db)) -> dict:
    u = await db.get(User, user_id)
    if u is None:
        raise NotFound("User not found")
    sub = await current_subscription(db, u.id)
    inst = (await db.execute(select(CloudInstance).where(CloudInstance.user_id == u.id, CloudInstance.state != "deleted"))).scalar_one_or_none()
    sessions = (await db.execute(select(PcSession).where(PcSession.user_id == u.id)
                                 .order_by(PcSession.requested_at.desc()).limit(10))).scalars().all()
    summary = await usage.summary(db, u.id, sub.plan if sub else None)
    return {
        "user": _row(u, sub.plan.code if sub else None),
        "profile": {"country": u.profile.country, "performance_mode": u.profile.performance_mode} if u.profile else None,
        "subscription": SubscriptionOut.model_validate(sub) if sub else None,
        "instance": InstanceOut.model_validate(inst) if inst else None,
        "recent_sessions": [SessionOut.model_validate(s) for s in sessions],
        "usage": summary.__dict__,
        "files_used_bytes": __import__("app.services.files", fromlist=["usage_bytes"]).usage_bytes(u.id),
    }


class StatusChange(BaseModel):
    status: str = Field(pattern=r"^(active|suspended)$")
    reason: str = Field(min_length=3, max_length=300)


@router.post("/users/{user_id}/status", response_model=AdminUserRow)
async def set_user_status(user_id: uuid.UUID, body: StatusChange, request: Request,
                          actor: User = Depends(admin_only), db: AsyncSession = Depends(get_db)):
    u = await db.get(User, user_id)
    if u is None:
        raise NotFound("User not found")
    if u.id == actor.id:
        raise Forbidden("You cannot change your own status", code="self_action")
    before = u.status
    u.status = body.status
    if body.status == "suspended":
        await auth_service.logout_all(db, u.id)
    await audit(db, "admin.user.status", actor_user_id=actor.id, actor_type="admin", target_type="user", target_id=u.id,
                request=request, details={"from": before, "to": body.status, "reason": body.reason})
    return _row(u)


class PlanChange(BaseModel):
    plan_code: str
    reason: str = Field(min_length=3, max_length=300)
    period_days: int | None = Field(default=None, ge=1, le=3660)


@router.post("/users/{user_id}/plan", response_model=SubscriptionOut)
async def set_user_plan(user_id: uuid.UUID, body: PlanChange, request: Request,
                        actor: User = Depends(admin_only), db: AsyncSession = Depends(get_db)):
    u = await db.get(User, user_id)
    if u is None:
        raise NotFound("User not found")
    plan = (await db.execute(select(Plan).where(Plan.code == body.plan_code))).scalar_one_or_none()
    if plan is None or not plan.is_active:
        raise NotFound("Plan not found or inactive")
    current = await current_subscription(db, u.id)
    old_code = current.plan.code if current else None
    now = _now()
    if current:
        current.status = "canceled"
        current.current_period_end = now
        await db.flush()
    sub = Subscription(user_id=u.id, plan_id=plan.id, status="active", current_period_start=now, source="admin",
                       current_period_end=now + timedelta(days=body.period_days) if body.period_days else None)
    db.add(sub)
    await db.flush()
    await db.refresh(sub, ["plan"])
    db.add(Notification(user_id=u.id, kind="plan_changed", title="Your plan was updated",
                        body=f"Your Pocket PC plan is now {plan.name}."))
    await audit(db, "admin.user.plan", actor_user_id=actor.id, actor_type="admin", target_type="user", target_id=u.id,
                request=request, details={"from": old_code, "to": plan.code, "reason": body.reason})
    return sub


class RoleChange(BaseModel):
    role: str | None = Field(default=None, pattern=r"^(superadmin|admin|support|finance)$")


@router.put("/users/{user_id}/role", response_model=AdminUserRow)
async def set_role(user_id: uuid.UUID, body: RoleChange, request: Request,
                   actor: User = Depends(superadmin_only), db: AsyncSession = Depends(get_db)):
    u = await db.get(User, user_id)
    if u is None:
        raise NotFound("User not found")
    if u.id == actor.id:
        raise Forbidden("You cannot change your own role", code="self_action")
    before = u.admin.role if u.admin and u.admin.is_active else None
    if body.role is None:
        if u.admin:
            u.admin.is_active = False
    elif u.admin:
        u.admin.role, u.admin.is_active = body.role, True
    else:
        db.add(AdminUser(user_id=u.id, role=body.role, created_by_id=actor.id))
    await db.flush()
    await db.refresh(u, ["admin"])
    # Role claims live in access tokens; force re-login so they refresh.
    await auth_service.logout_all(db, u.id)
    await audit(db, "admin.user.role", actor_user_id=actor.id, actor_type="admin", target_type="user", target_id=u.id,
                request=request, details={"from": before, "to": body.role})
    return _row(u)


# --------------------------------------------------------------------------- PCs & sessions


@router.post("/sessions/{session_id}/stop", response_model=SessionOut)
async def admin_stop_session(session_id: uuid.UUID, request: Request, actor: User = Depends(admin_only),
                             db: AsyncSession = Depends(get_db)):
    from app.services import orchestrator

    s = await db.get(PcSession, session_id)
    if s is None:
        raise NotFound("Session not found")
    owner = await db.get(User, s.user_id)
    s = await orchestrator.request_stop(db, owner, reason="admin", request=request)
    await audit(db, "admin.session.stop", actor_user_id=actor.id, actor_type="admin", target_type="session",
                target_id=s.id, request=request)
    await db.commit()
    if s.state == "stopping":
        orchestrator.enqueue("pocketpc.stop_session", str(s.id))
    return s


class AdminInstanceRow(InstanceOut):
    user_id: uuid.UUID
    provider_resource_id: str | None
    private_ip: str | None
    last_heartbeat_at: datetime | None
    hourly_cost_estimate: Decimal | None


@router.get("/instances", response_model=Page[AdminInstanceRow])
async def list_instances(state: str | None = None, limit: int = Query(50, ge=1, le=200), offset: int = Query(0, ge=0),
                         _: User = Depends(support_up), db: AsyncSession = Depends(get_db)):
    q = select(CloudInstance)
    q = q.where(CloudInstance.state == state) if state else q.where(CloudInstance.state != "deleted")
    return await _page(db, q, limit, offset, CloudInstance.updated_at.desc())


class AdminSessionRow(SessionOut):
    user_id: uuid.UUID
    instance_id: uuid.UUID | None
    status_message: str | None


@router.get("/sessions", response_model=Page[AdminSessionRow])
async def list_sessions(state: str | None = None, active: bool = False, user_id: uuid.UUID | None = None,
                        limit: int = Query(50, ge=1, le=200), offset: int = Query(0, ge=0),
                        _: User = Depends(support_up), db: AsyncSession = Depends(get_db)):
    q = select(PcSession)
    if active:
        q = q.where(PcSession.state.in_(ACTIVE_SESSION_STATES))
    if state:
        q = q.where(PcSession.state == state)
    if user_id:
        q = q.where(PcSession.user_id == user_id)
    return await _page(db, q, limit, offset, PcSession.requested_at.desc())


# --------------------------------------------------------------------------- plans


class AdminPlanOut(PlanOut):
    is_active: bool
    is_public: bool
    sort_order: int
    instance_sizes: dict


class PlanIn(BaseModel):
    code: str = Field(pattern=r"^[a-z0-9_]{2,32}$")
    name: str = Field(min_length=1, max_length=80)
    description: str = Field(default="", max_length=500)
    is_free: bool = False
    is_active: bool = True
    is_public: bool = True
    sort_order: int = 0
    price_amount: Decimal = Field(default=Decimal("0"), ge=0, le=100000)
    currency: str = Field(default="USD", pattern=r"^[A-Z]{3}$")
    billing_period: str = Field(default="month", pattern=r"^(none|month|year)$")
    google_play_product_id: str | None = Field(default=None, max_length=120)
    vcpus: int = Field(ge=1, le=128)
    ram_mb: int = Field(ge=1024, le=1_048_576)
    storage_gb: int = Field(ge=1, le=16384)
    daily_minutes: int | None = Field(default=None, ge=0, le=1440)
    monthly_minutes: int | None = Field(default=None, ge=0, le=44640)
    max_session_minutes: int = Field(ge=1, le=1440)
    idle_timeout_minutes: int = Field(default=10, ge=1, le=240)
    queue_priority: int = Field(default=0, ge=0, le=100)
    instance_sizes: dict[str, str] = Field(default_factory=dict)
    features: list[str] = Field(default_factory=list, max_length=20)


class PlanPatch(BaseModel):
    name: str | None = Field(default=None, min_length=1, max_length=80)
    description: str | None = Field(default=None, max_length=500)
    is_active: bool | None = None
    is_public: bool | None = None
    sort_order: int | None = None
    price_amount: Decimal | None = Field(default=None, ge=0, le=100000)
    currency: str | None = Field(default=None, pattern=r"^[A-Z]{3}$")
    google_play_product_id: str | None = Field(default=None, max_length=120)
    vcpus: int | None = Field(default=None, ge=1, le=128)
    ram_mb: int | None = Field(default=None, ge=1024, le=1_048_576)
    storage_gb: int | None = Field(default=None, ge=1, le=16384)
    daily_minutes: int | None = Field(default=None, ge=0, le=1440)
    monthly_minutes: int | None = Field(default=None, ge=0, le=44640)
    max_session_minutes: int | None = Field(default=None, ge=1, le=1440)
    idle_timeout_minutes: int | None = Field(default=None, ge=1, le=240)
    queue_priority: int | None = Field(default=None, ge=0, le=100)
    instance_sizes: dict[str, str] | None = None
    features: list[str] | None = Field(default=None, max_length=20)


@router.get("/plans", response_model=list[AdminPlanOut])
async def admin_plans(_: User = Depends(finance_or_support), db: AsyncSession = Depends(get_db)):
    return (await db.execute(select(Plan).order_by(Plan.sort_order, Plan.code))).scalars().all()


@router.post("/plans", response_model=AdminPlanOut, status_code=201)
async def create_plan(body: PlanIn, request: Request, actor: User = Depends(admin_only), db: AsyncSession = Depends(get_db)):
    plan = Plan(**body.model_dump())
    db.add(plan)
    try:
        await db.flush()
    except IntegrityError as e:
        raise Conflict("A plan with this code or product id already exists") from e
    await audit(db, "admin.plan.create", actor_user_id=actor.id, actor_type="admin", target_type="plan",
                target_id=plan.id, request=request, details={"code": plan.code})
    return plan


@router.patch("/plans/{plan_id}", response_model=AdminPlanOut)
async def update_plan(plan_id: uuid.UUID, body: PlanPatch, request: Request, actor: User = Depends(admin_only),
                      db: AsyncSession = Depends(get_db)):
    plan = await db.get(Plan, plan_id)
    if plan is None:
        raise NotFound("Plan not found")
    # Explicitly-sent nulls are meaningful for daily/monthly minutes (= no cap) and product id.
    changes = body.model_dump(exclude_unset=True)
    nullable = {"daily_minutes", "monthly_minutes", "google_play_product_id"}
    diff = {}
    for k, v in changes.items():
        if v is None and k not in nullable:
            continue
        old = getattr(plan, k)
        if old != v:
            diff[k] = {"from": str(old), "to": str(v)}
            setattr(plan, k, v)
    if plan.is_free and diff.get("is_active", {}).get("to") == "False":
        free_count = (await db.execute(select(func.count(Plan.id)).where(Plan.is_free.is_(True), Plan.is_active.is_(True)))).scalar_one()
        if free_count == 0:
            raise AppError("At least one active free plan is required for new users", code="free_plan_required")
    try:
        await db.flush()
    except IntegrityError as e:
        raise Conflict("Plan update conflicts with an existing plan") from e
    await audit(db, "admin.plan.update", actor_user_id=actor.id, actor_type="admin", target_type="plan",
                target_id=plan.id, request=request, details=diff)
    return plan


# --------------------------------------------------------------------------- settings


@router.get("/settings")
async def get_settings_(_: User = Depends(support_up), db: AsyncSession = Depends(get_db)) -> dict:
    values = await settings_service.get_all(db)
    return {k: {"value": values[k], "description": d.description} for k, d in settings_service.DEFINITIONS.items()}


@router.patch("/settings")
async def patch_settings(body: dict[str, Any], request: Request, actor: User = Depends(admin_only),
                         db: AsyncSession = Depends(get_db)) -> dict:
    before = await settings_service.get_all(db)
    after = await settings_service.update(db, body, actor.id)
    await audit(db, "admin.settings.update", actor_user_id=actor.id, actor_type="admin", target_type="settings",
                request=request, details={k: {"from": before[k], "to": after[k]} for k in body})
    return {k: {"value": after[k], "description": d.description} for k, d in settings_service.DEFINITIONS.items()}


# --------------------------------------------------------------------------- provider credentials


class CredentialIn(BaseModel):
    provider: str = Field(pattern=r"^(azure|aws|google_play|static_host)$")
    label: str = Field(min_length=1, max_length=80)
    secrets: dict[str, str] = Field(description="Secret values, e.g. tenant_id/client_id/client_secret/subscription_id")
    config: dict[str, Any] = Field(default_factory=dict, description="Non-secret config: region, resource_group, subnet_id")


class CredentialOut(BaseModel):
    model_config = ConfigDict(from_attributes=True)
    id: uuid.UUID
    provider: str
    label: str
    config: dict
    is_active: bool
    created_at: datetime
    last_validated_at: datetime | None
    last_validation_error: str | None
    secret_keys: list[str] = []


REQUIRED_SECRETS = {"azure": {"tenant_id", "client_id", "client_secret", "subscription_id"},
                    "aws": {"access_key_id", "secret_access_key"},
                    "google_play": {"service_account_json"},
                    "static_host": {"username", "password"}}


def _cred_out(c: ProviderCredential) -> CredentialOut:
    out = CredentialOut.model_validate(c)
    out.secret_keys = sorted(crypto.decrypt_json(c.encrypted_payload).keys())  # names only, never values
    return out


@router.get("/provider-credentials", response_model=list[CredentialOut])
async def list_credentials(_: User = Depends(admin_only), db: AsyncSession = Depends(get_db)):
    rows = (await db.execute(select(ProviderCredential).order_by(ProviderCredential.created_at.desc()))).scalars().all()
    return [_cred_out(c) for c in rows]


@router.post("/provider-credentials", response_model=CredentialOut, status_code=201)
async def create_credential(body: CredentialIn, request: Request, actor: User = Depends(superadmin_only),
                            db: AsyncSession = Depends(get_db)):
    missing = REQUIRED_SECRETS[body.provider] - set(body.secrets)
    if missing:
        raise AppError(f"Missing secret fields: {', '.join(sorted(missing))}", code="missing_secrets", status_code=422)
    # Deactivate the previous active credential for this provider (one active at a time).
    for c in (await db.execute(select(ProviderCredential).where(ProviderCredential.provider == body.provider,
                                                                ProviderCredential.is_active.is_(True)))).scalars():
        c.is_active = False
    await db.flush()
    cred = ProviderCredential(provider=body.provider, label=body.label, config=body.config,
                              encrypted_payload=crypto.encrypt_json(body.secrets), created_by_id=actor.id)
    db.add(cred)
    await db.flush()
    await db.refresh(cred)
    await audit(db, "admin.credentials.create", actor_user_id=actor.id, actor_type="admin", target_type="credential",
                target_id=cred.id, request=request, details={"provider": body.provider, "label": body.label})
    return _cred_out(cred)


@router.post("/provider-credentials/{cred_id}/validate", response_model=CredentialOut)
async def validate_credential(cred_id: uuid.UUID, request: Request, actor: User = Depends(superadmin_only),
                              db: AsyncSession = Depends(get_db)):
    """Calls the provider API with the stored credential (resource group + subnet read)."""
    from app.cloud.azure import AzureConfig, AzureProvider
    from app.cloud.base import ProviderError

    c = await db.get(ProviderCredential, cred_id)
    if c is None:
        raise NotFound("Credential not found")
    sec = crypto.decrypt_json(c.encrypted_payload)
    error = None
    if c.provider == "google_play":
        from app.billing.google_play import GooglePlayClient, PlayError

        try:
            gp = GooglePlayClient(__import__("json").loads(sec["service_account_json"]), c.config.get("package_name", ""))
            try:
                await gp.validate()
            finally:
                await gp.close()
        except (PlayError, ValueError, KeyError) as e:
            error = str(e)[:500] or "Invalid service account JSON"
        c.last_validated_at, c.last_validation_error = _now(), error
        await db.flush()
        await audit(db, "admin.credentials.validate", actor_user_id=actor.id, actor_type="admin", target_type="credential",
                    target_id=c.id, request=request, success=error is None)
        return _cred_out(c)
    if c.provider == "static_host":
        # Proves the gateway can reach the host's Remote Desktop port (the only management signal a VPS gives).
        from app.cloud.static_host import tcp_probe

        host, port = (c.config or {}).get("host", ""), int((c.config or {}).get("port") or 3389)
        error = None if host and await tcp_probe(host, port) else f"Remote Desktop not reachable at {host}:{port} from the server"
        c.last_validated_at, c.last_validation_error = _now(), error
        await db.flush()
        await audit(db, "admin.credentials.validate", actor_user_id=actor.id, actor_type="admin", target_type="credential",
                    target_id=c.id, request=request, success=error is None)
        return _cred_out(c)
    if c.provider != "azure":
        raise AppError("Validation is not implemented for this provider", code="unsupported_provider")
    try:
        cfg = AzureConfig(tenant_id=sec.get("tenant_id", ""), client_id=sec.get("client_id", ""),
                          client_secret=sec.get("client_secret", ""), subscription_id=sec.get("subscription_id", ""),
                          resource_group=c.config.get("resource_group", ""), region=c.config.get("region", ""),
                          subnet_id=c.config.get("subnet_id", ""))
        provider = AzureProvider(cfg, max_retries=1)
        try:
            await provider.validate()
        finally:
            await provider.close()
    except ProviderError as e:
        error = str(e)[:500]
    c.last_validated_at = _now()
    c.last_validation_error = error
    await db.flush()
    await audit(db, "admin.credentials.validate", actor_user_id=actor.id, actor_type="admin", target_type="credential",
                target_id=c.id, request=request, success=error is None)
    return _cred_out(c)


@router.post("/provider-credentials/{cred_id}/deactivate", response_model=CredentialOut)
async def deactivate_credential(cred_id: uuid.UUID, request: Request, actor: User = Depends(superadmin_only),
                                db: AsyncSession = Depends(get_db)):
    c = await db.get(ProviderCredential, cred_id)
    if c is None:
        raise NotFound("Credential not found")
    c.is_active = False
    await db.flush()
    await audit(db, "admin.credentials.deactivate", actor_user_id=actor.id, actor_type="admin",
                target_type="credential", target_id=c.id, request=request)
    return _cred_out(c)


# --------------------------------------------------------------------------- audit & reports


class AuditOut(BaseModel):
    model_config = ConfigDict(from_attributes=True)
    id: int
    created_at: datetime
    actor_user_id: uuid.UUID | None
    actor_type: str
    action: str
    target_type: str | None
    target_id: str | None
    ip_address: str | None
    success: bool
    details: dict | None


@router.get("/audit", response_model=Page[AuditOut])
async def audit_log(action: str | None = Query(None, max_length=64), actor_user_id: uuid.UUID | None = None,
                    success: bool | None = None, limit: int = Query(50, ge=1, le=200), offset: int = Query(0, ge=0),
                    _: User = Depends(admin_only), db: AsyncSession = Depends(get_db)):
    q = select(AuditLog)
    if action:
        q = q.where(AuditLog.action.like(f"{action}%"))
    if actor_user_id:
        q = q.where(AuditLog.actor_user_id == actor_user_id)
    if success is not None:
        q = q.where(AuditLog.success.is_(success))
    return await _page(db, q, limit, offset, AuditLog.id.desc())


@router.get("/reports/usage")
async def usage_report(days: int = Query(30, ge=1, le=366), _: User = Depends(finance_or_support),
                       db: AsyncSession = Depends(get_db)) -> dict:
    start: date = _now().date() - timedelta(days=days - 1)
    per_day = (await db.execute(
        select(UsageRecord.usage_date, func.sum(UsageRecord.seconds), func.coalesce(func.sum(UsageRecord.cost_estimate), 0),
               func.count(func.distinct(UsageRecord.user_id)))
        .where(UsageRecord.usage_date >= start).group_by(UsageRecord.usage_date)
    )).all()
    m = {d: (int(s), Decimal(c), int(u)) for d, s, c, u in per_day}
    rows = []
    for i in range(days):
        d = start + timedelta(days=i)
        s, c, u = m.get(d, (0, Decimal(0), 0))
        rows.append({"date": d.isoformat(), "minutes": s // 60, "cost_estimate": str(c.quantize(Decimal("0.01"))),
                     "active_users": u})
    by_plan = (await db.execute(
        select(Plan.code, func.sum(UsageRecord.seconds), func.coalesce(func.sum(UsageRecord.cost_estimate), 0))
        .join(PcSession, PcSession.id == UsageRecord.session_id).join(Plan, Plan.id == PcSession.plan_id)
        .where(UsageRecord.usage_date >= start).group_by(Plan.code)
    )).all()
    return {
        "days": rows,
        "by_plan": [{"plan": p, "minutes": int(s) // 60, "cost_estimate": str(Decimal(c).quantize(Decimal("0.01")))}
                    for p, s, c in by_plan],
    }


# --------------------------------------------------------------------------- support


class AdminTicketOut(SupportTicketOut):
    user_id: uuid.UUID
    device_info: dict | None


class TicketReply(BaseModel):
    reply: str = Field(min_length=2, max_length=4000)
    close: bool = True


@router.get("/support", response_model=Page[AdminTicketOut])
async def list_tickets(status: str | None = None, limit: int = Query(50, ge=1, le=200), offset: int = Query(0, ge=0),
                       _: User = Depends(support_up), db: AsyncSession = Depends(get_db)):
    q = select(SupportTicket)
    if status:
        q = q.where(SupportTicket.status == status)
    return await _page(db, q, limit, offset, SupportTicket.created_at.desc())


@router.post("/support/{ticket_id}/reply", response_model=AdminTicketOut)
async def reply_ticket(ticket_id: uuid.UUID, body: TicketReply, request: Request, actor: User = Depends(support_up),
                       db: AsyncSession = Depends(get_db)):
    t = await db.get(SupportTicket, ticket_id)
    if t is None:
        raise NotFound("Ticket not found")
    t.admin_reply, t.replied_by_id = body.reply, actor.id
    t.status = "closed" if body.close else "answered"
    db.add(Notification(user_id=t.user_id, kind="support_reply", title=f"Re: {t.subject}"[:120], body=body.reply[:1000],
                        data={"ticket_id": str(t.id)}))
    await db.flush()
    await db.refresh(t)
    await audit(db, "admin.support.reply", actor_user_id=actor.id, actor_type="admin", target_type="ticket",
                target_id=t.id, request=request)
    return t


# --------------------------------------------------------------------------- costs, metrics, payments


@router.get("/costs")
async def costs(_: User = Depends(finance_or_support), db: AsyncSession = Depends(get_db)) -> dict:
    from app.services.operations import cost_overview

    return await cost_overview(db)


@router.get("/instances/{instance_id}/metrics")
async def instance_metrics(instance_id: uuid.UUID, hours: int = Query(24, ge=1, le=720), _: User = Depends(support_up),
                           db: AsyncSession = Depends(get_db)) -> dict:
    from app.models import ResourceMetric

    inst = await db.get(CloudInstance, instance_id)
    if inst is None:
        raise NotFound("Instance not found")
    rows = (await db.execute(select(ResourceMetric).where(ResourceMetric.instance_id == instance_id,
                                                          ResourceMetric.recorded_at >= _now() - timedelta(hours=hours))
                             .order_by(ResourceMetric.recorded_at))).scalars().all()
    return {"instance_id": str(instance_id), "ram_mb": inst.ram_mb, "points": [
        {"t": r.recorded_at.isoformat(), "cpu": r.cpu_percent, "ram_mb": r.ram_used_mb, "disk_gb": r.disk_used_gb,
         "idle_s": r.idle_seconds} for r in rows]}


class PaymentRow(BaseModel):
    model_config = ConfigDict(from_attributes=True)
    id: uuid.UUID
    created_at: datetime
    user_id: uuid.UUID
    provider: str
    provider_order_id: str
    amount: Decimal
    currency: str
    status: str


@router.get("/payments", response_model=Page[PaymentRow])
async def payments(status: str | None = None, limit: int = Query(50, ge=1, le=200), offset: int = Query(0, ge=0),
                   _: User = Depends(finance_or_support), db: AsyncSession = Depends(get_db)):
    from app.models import Payment

    q = select(Payment)
    if status:
        q = q.where(Payment.status == status)
    return await _page(db, q, limit, offset, Payment.created_at.desc())
