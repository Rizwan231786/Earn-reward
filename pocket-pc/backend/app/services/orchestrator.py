"""START / STOP / RESTART orchestration for per-user cloud Windows PCs.

API-side functions (`request_start`, `request_stop`, `request_restart`) validate and persist intent,
then enqueue worker jobs. Worker-side functions (`dispatch_queue`, `provision_session`, `stop_session`,
`restart_session`, `meter_sessions`, `reap_stuck`) do the slow provider work, committing progress at
every step so the app always shows real, persisted state.

Session states: queued → provisioning → starting → booting → ready → (connected) → stopping → stopped
                any → failed (with reason; compute is stopped so nothing keeps billing)
"""
from __future__ import annotations

import asyncio
import logging
import secrets
import string
import uuid
from collections.abc import Awaitable, Callable
from datetime import UTC, datetime, timedelta
from decimal import Decimal

from sqlalchemy import func, select
from sqlalchemy.exc import IntegrityError
from sqlalchemy.ext.asyncio import AsyncSession

from app.cloud.base import (
    CapacityError,
    CloudProvider,
    InstanceRef,
    InstanceSpec,
    PowerState,
    ProviderError,
    TransientProviderError,
)
from app.cloud.factory import get_provider, set_override
from app.core import crypto
from app.core.config import get_settings
from app.core.errors import AppError, Conflict, NotFound
from app.core.security import hash_token
from app.db.session import get_sessionmaker
from app.models import CloudInstance, Notification, PcSession, Plan, UsageRecord, User
from app.models.compute import ACTIVE_SESSION_STATES
from app.services import guest_scripts, settings_service, usage
from app.services.audit import audit
from app.services.plans import current_subscription

log = logging.getLogger("pocketpc.orchestrator")

RUNNING_SESSION_STATES = ("provisioning", "starting", "booting", "ready", "connected", "stopping")
METERED_STATES = ("ready", "connected")
MAX_ATTEMPTS = 3


def _now() -> datetime:
    return datetime.now(UTC)


# Indirection so tests can capture/inline jobs instead of sending them to Celery.
Enqueue = Callable[..., None]


def _default_enqueue(task: str, *args, countdown: float | None = None) -> None:
    from app.workers.celery_app import celery_app

    try:
        celery_app.send_task(task, args=list(args), countdown=countdown)
    except Exception:  # noqa: BLE001
        # Broker unavailable. State is already committed; the periodic dispatcher/reaper will pick it up.
        log.exception("could not enqueue %s", task)


enqueue: Enqueue = _default_enqueue


def set_enqueue(fn: Enqueue | None) -> None:
    global enqueue
    enqueue = fn or _default_enqueue


def generate_password(length: int = 24) -> str:
    """Windows-complexity-compliant random password."""
    alphabet = string.ascii_letters + string.digits + "!#%+-=?@^_"
    while True:
        pw = "".join(secrets.choice(alphabet) for _ in range(length))
        if (any(c.islower() for c in pw) and any(c.isupper() for c in pw) and any(c.isdigit() for c in pw)
                and any(not c.isalnum() for c in pw)):
            return pw


def instance_name(user_id: uuid.UUID) -> str:
    return f"ppc-{user_id.hex[:12]}"


def _ref(inst: CloudInstance) -> InstanceRef:
    return InstanceRef(resource_id=inst.provider_resource_id or "", data_disk_id=inst.data_disk_resource_id,
                       private_ip=inst.private_ip, os_image=inst.os_image)


def _set_instance_state(inst: CloudInstance, state: str, reason: str | None = None) -> None:
    inst.state = state
    inst.state_reason = reason
    inst.last_state_change_at = _now()


def _set_session(s: PcSession, state: str, progress: int | None = None, message: str | None = None) -> None:
    s.state = state
    if progress is not None:
        s.progress = progress
    s.status_message = message


# --------------------------------------------------------------------------- API side


async def request_start(db: AsyncSession, user: User, *, performance_mode: str | None, device_id: uuid.UUID | None,
                        request=None) -> PcSession:
    from app.api.v1.pc import provisioning_availability

    # Serialise concurrent starts for the same user.
    await db.execute(select(User.id).where(User.id == user.id).with_for_update())

    existing = (await db.execute(select(PcSession).where(PcSession.user_id == user.id,
                                                         PcSession.state.in_(ACTIVE_SESSION_STATES)))).scalar_one_or_none()
    if existing is not None:
        raise Conflict("Your PC is already starting or running", code="session_active",
                       extra={"session_id": str(existing.id), "state": existing.state})

    available, reason = await provisioning_availability(db, user.email)
    if not available:
        raise AppError("START PC is unavailable right now", code=reason or "unavailable", status_code=503)

    sub = await current_subscription(db, user.id)
    if sub is None:
        raise AppError("You have no active plan", code="no_subscription", status_code=402)
    summary = await usage.summary(db, user.id, sub.plan)
    if summary.remaining_minutes is not None and summary.remaining_minutes <= 0:
        raise AppError("You have used all your minutes for now", code="quota_exhausted", status_code=402,
                       extra={"resets_at": summary.resets_at.isoformat()})

    session = PcSession(user_id=user.id, plan_id=sub.plan_id, device_id=device_id, state="queued", progress=2,
                        status_message="Waiting for a free machine slot",
                        performance_mode=performance_mode or (user.profile.performance_mode if user.profile else None))
    db.add(session)
    try:
        await db.flush()
    except IntegrityError as e:  # unique partial index: one active session per user
        raise Conflict("Your PC is already starting or running", code="session_active") from e
    await audit(db, "pc.start", actor_user_id=user.id, target_type="session", target_id=session.id, request=request)
    return session


async def _active_session(db: AsyncSession, user_id: uuid.UUID, lock: bool = False) -> PcSession:
    q = select(PcSession).where(PcSession.user_id == user_id, PcSession.state.in_(ACTIVE_SESSION_STATES))
    if lock:
        q = q.with_for_update(of=PcSession)
    s = (await db.execute(q)).unique().scalar_one_or_none()
    if s is None:
        raise NotFound("Your PC is not running", code="no_active_session")
    return s


async def request_stop(db: AsyncSession, user: User, *, reason: str = "user", request=None) -> PcSession:
    s = await _active_session(db, user.id, lock=True)
    if s.state == "stopping":
        return s
    was_queued = s.state == "queued"
    if was_queued:
        # Nothing was provisioned yet: end immediately.
        _set_session(s, "stopped", 100, "Cancelled before starting")
        s.ended_at, s.stop_reason = _now(), reason
    else:
        _set_session(s, "stopping", s.progress, "Saving your session and shutting down")
        s.stop_reason = reason
    await audit(db, "pc.stop", actor_user_id=user.id, target_type="session", target_id=s.id, request=request,
                details={"reason": reason})
    return s


async def request_restart(db: AsyncSession, user: User, *, request=None) -> PcSession:
    s = await _active_session(db, user.id, lock=True)
    if s.state not in ("ready", "connected"):
        raise Conflict("Your PC can only be restarted once it is running", code="not_running")
    s.restart_requested = True
    _set_session(s, "booting", 60, "Restarting Windows")
    await audit(db, "pc.restart", actor_user_id=user.id, target_type="session", target_id=s.id, request=request)
    return s


# --------------------------------------------------------------------------- worker side


async def _with_db(fn: Callable[[AsyncSession], Awaitable]):
    async with get_sessionmaker()() as db:
        try:
            result = await fn(db)
            await db.commit()
            return result
        except BaseException:
            await db.rollback()
            raise


async def dispatch_queue() -> list[str]:
    """Move queued sessions to provisioning while capacity allows, highest plan priority first."""

    async def _run(db: AsyncSession) -> list[str]:
        cap = await settings_service.get(db, "max_concurrent_instances")
        busy = (await db.execute(select(func.count(PcSession.id))
                                 .where(PcSession.state.in_(RUNNING_SESSION_STATES)))).scalar_one()
        free = max(0, cap - busy)
        if free == 0:
            return []
        rows = (await db.execute(
            select(PcSession).join(Plan, Plan.id == PcSession.plan_id, isouter=True)
            .where(PcSession.state == "queued")
            .order_by(func.coalesce(Plan.queue_priority, 0).desc(), PcSession.requested_at)
            .limit(free).with_for_update(of=PcSession, skip_locked=True)
        )).unique().scalars().all()
        for s in rows:
            _set_session(s, "provisioning", 8, "Preparing your PC")
        return [str(s.id) for s in rows]

    ids = await _with_db(_run)
    for sid in ids:
        enqueue("pocketpc.provision_session", sid)
    return ids


async def _load(db: AsyncSession, session_id: str) -> tuple[PcSession, CloudInstance | None]:
    s = await db.get(PcSession, uuid.UUID(session_id), with_for_update=False)
    if s is None:
        raise NotFound("session not found")
    inst = (await db.execute(select(CloudInstance).where(CloudInstance.user_id == s.user_id,
                                                         CloudInstance.state != "deleted"))).scalar_one_or_none()
    return s, inst


async def _update(session_id: str, **fields) -> str:
    """Commit progress for a session and return its current state (to detect user cancellation)."""

    async def _run(db: AsyncSession) -> str:
        s = await db.get(PcSession, uuid.UUID(session_id))
        if s.state in ("stopping", "stopped", "failed"):
            return s.state
        for k, v in fields.items():
            setattr(s, k, v)
        return s.state

    return await _with_db(_run)


class Cancelled(Exception):
    pass


async def _check_cancel(session_id: str, **fields) -> None:
    state = await _update(session_id, **fields)
    if state in ("stopping", "stopped", "failed"):
        raise Cancelled(state)


async def _wait_power(provider: CloudProvider, ref: InstanceRef, target: PowerState, deadline: datetime,
                      session_id: str | None = None) -> None:
    poll = get_settings().power_poll_seconds
    while True:
        state = await provider.get_power_state(ref)
        if state == target:
            return
        if state == PowerState.missing:
            raise ProviderError("The cloud machine no longer exists")
        if _now() > deadline:
            raise TransientProviderError(f"Timed out waiting for the machine to be {target.value} (is {state.value})")
        if session_id:
            await _check_cancel(session_id)
        await asyncio.sleep(poll)


async def _tcp_probe(host: str, port: int, timeout: float = 5.0) -> bool:
    try:
        _, writer = await asyncio.wait_for(asyncio.open_connection(host, port), timeout)
        writer.close()
        await writer.wait_closed()
        return True
    except (OSError, asyncio.TimeoutError):
        return False


async def _wait_windows_ready(provider: CloudProvider, inst_id: uuid.UUID, ref: InstanceRef, deadline: datetime,
                              session_id: str) -> None:
    """Genuine readiness: guest reports TermService running + 3389 listening, then the gateway can reach 3389."""
    s = get_settings()
    poll = s.power_poll_seconds
    if not provider.supports_guest_commands:
        # No management API (static VPS): Windows is ready when its Remote Desktop port answers the gateway.
        await _check_cancel(session_id, progress=90, status_message="Checking the remote desktop connection")
        while not (ref.private_ip and await _tcp_probe(ref.private_ip, s.rdp_port)):
            if _now() > deadline:
                raise TransientProviderError("The Windows host's Remote Desktop is not reachable")
            await asyncio.sleep(poll)
        return
    script = guest_scripts.load("readiness.ps1")
    while True:
        await _check_cancel(session_id, status_message="Waiting for Windows to finish booting")
        try:
            res = await provider.run_command(ref, script, timeout_s=120)
            if res.ok and "POCKETPC_READY" in res.stdout:
                break
        except TransientProviderError:
            pass
        except ProviderError as e:
            # The VM agent may not accept run commands for the first minute of boot.
            log.info("readiness probe not yet possible: %s", e)
        if _now() > deadline:
            raise TransientProviderError("Windows did not become ready in time")
        await asyncio.sleep(poll)

    # Bootstrap once per VM (data disk, firewall, agent).
    async def _need_bootstrap(db: AsyncSession) -> tuple[bool, str]:
        inst = await db.get(CloudInstance, inst_id)
        token = ""
        if inst.bootstrap_version < guest_scripts.BOOTSTRAP_VERSION:
            token = secrets.token_urlsafe(32)
            inst.agent_token_hash = hash_token(token)
        return inst.bootstrap_version < guest_scripts.BOOTSTRAP_VERSION, token

    needed, agent_token = await _with_db(_need_bootstrap)
    if needed:
        await _check_cancel(session_id, progress=82, status_message="Setting up your storage and security")
        res = await provider.run_command(ref, guest_scripts.load("bootstrap.ps1"), timeout_s=600, protected_params={
            "AgentToken": agent_token,
            "ApiBase": s.agent_api_base_url,
            "GatewayCidr": s.gateway_cidr,
            "AgentScript": guest_scripts.agent_script_b64(),
        })
        if not res.ok or "POCKETPC_BOOTSTRAP_OK" not in res.stdout:
            raise ProviderError(f"Windows setup failed: {res.stderr[:200] or res.stdout[-200:]}")

        async def _mark(db: AsyncSession) -> None:
            (await db.get(CloudInstance, inst_id)).bootstrap_version = guest_scripts.BOOTSTRAP_VERSION

        await _with_db(_mark)

    if s.rdp_probe_enabled and ref.private_ip:
        await _check_cancel(session_id, progress=90, status_message="Checking the remote desktop connection")
        while not await _tcp_probe(ref.private_ip, s.rdp_port):
            if _now() > deadline:
                raise TransientProviderError("Remote desktop port is not reachable from the gateway")
            await asyncio.sleep(poll)


async def _rotate_credentials(provider: CloudProvider, inst_id: uuid.UUID, ref: InstanceRef, session_id: str) -> None:
    await _check_cancel(session_id, progress=94, status_message="Securing your session")
    fixed = provider.fixed_credentials()
    if fixed:  # pre-created Windows account (static VPS host, or dev provider pointed at a test RDP host)
        username, password = fixed
    else:
        username = get_settings().windows_admin_username
        password = generate_password()
        res = await provider.run_command(ref, guest_scripts.load("rotate_password.ps1"), timeout_s=120,
                                         protected_params={"Username": username, "Password": password})
        if not res.ok or "POCKETPC_PASSWORD_OK" not in res.stdout:
            raise ProviderError("Could not set session credentials on the machine")

    async def _store(db: AsyncSession) -> None:
        inst = await db.get(CloudInstance, inst_id)
        inst.rdp_credentials_enc = crypto.encrypt_json({"username": username, "password": password})
        inst.admin_username = username

    await _with_db(_store)


async def _mark_ready(session_id: str, inst_id: uuid.UUID) -> None:
    async def _run(db: AsyncSession) -> None:
        s = await db.get(PcSession, uuid.UUID(session_id))
        inst = await db.get(CloudInstance, inst_id)
        if s.state in ("stopping", "stopped", "failed"):
            return
        now = _now()
        _set_session(s, "ready", 100, "Your PC is ready")
        s.ready_at = s.ready_at or now
        s.metered_at = s.metered_at or now
        s.restart_requested = False
        _set_instance_state(inst, "running")
        await audit(db, "pc.ready", actor_type="system", actor_user_id=s.user_id, target_type="session", target_id=s.id)

    await _with_db(_run)


async def _fail(session_id: str, reason: str, *, stop_compute: bool = True) -> None:
    async def _run(db: AsyncSession) -> None:
        s = await db.get(PcSession, uuid.UUID(session_id))
        if s.state in ("stopped", "failed"):
            return
        await _meter_one(db, s)
        _set_session(s, "failed", s.progress, "Your PC could not start")
        s.failure_reason, s.ended_at, s.stop_reason = reason[:500], _now(), "error"
        note = " Your minutes were not charged for the failed start." if s.billable_seconds == 0 else ""
        db.add(Notification(user_id=s.user_id, kind="pc_failed", title="Your PC could not start",
                            body=f"{reason[:300]}{note}"))
        await audit(db, "pc.failed", actor_type="system", actor_user_id=s.user_id, target_type="session",
                    target_id=s.id, success=False, details={"reason": reason[:300]})

    await _with_db(_run)
    if stop_compute:
        enqueue("pocketpc.ensure_stopped", session_id)


async def provision_session(session_id: str) -> str:
    """Find/create/start the user's VM, wait for genuine Windows readiness, rotate credentials."""
    s_cfg = get_settings()

    async def _prepare(db: AsyncSession):
        s, inst = await _load(db, session_id)
        if s.state != "provisioning":
            return None
        s.attempts += 1
        plan = await db.get(Plan, s.plan_id) if s.plan_id else None
        provider = await get_provider(db)
        if provider is None or plan is None:
            return ("fail", "Cloud provisioning is not configured", None, None)
        boot_timeout = await settings_service.get(db, "boot_timeout_minutes")
        if inst is None:
            size = provider.fixed_size_label or plan.instance_sizes.get(provider.name)
            if not size:
                return ("fail", f"Plan '{plan.code}' has no machine size for provider '{provider.name}'", provider, None)
            spec = {"vcpus": plan.vcpus, "ram_mb": plan.ram_mb, "storage_gb": plan.storage_gb, **(provider.fixed_specs or {})}
            inst = CloudInstance(user_id=s.user_id, provider=provider.name, is_simulated=provider.is_simulated,
                                 region=provider.default_region, instance_size=size, os_image="pending", state="none", **spec)
            db.add(inst)
            await db.flush()
        s.instance_id = inst.id
        return ("go", boot_timeout, provider, inst.id)

    prepared = await _with_db(_prepare)
    if prepared is None:
        return "skipped"
    kind, arg, provider, inst_id = prepared
    if kind == "fail":
        await _fail(session_id, arg, stop_compute=False)
        if provider is not None:
            await _close(provider)
        return "failed"

    deadline = _now() + timedelta(minutes=arg)
    try:
        ref = await _ensure_running(provider, inst_id, session_id, deadline)
        await _check_cancel(session_id, state="booting", progress=70, status_message="Windows is booting")
        await _wait_windows_ready(provider, inst_id, ref, deadline, session_id)
        await _rotate_credentials(provider, inst_id, ref, session_id)
        await _mark_ready(session_id, inst_id)
        return "ready"
    except Cancelled:
        # The API already queued stop_session; this guards against a VM whose creation finished after it ran.
        enqueue("pocketpc.ensure_stopped", session_id)
        return "cancelled"
    except CapacityError as e:
        return await _requeue_or_fail(session_id, f"No cloud capacity available right now. ({e})")
    except TransientProviderError as e:
        return await _requeue_or_fail(session_id, str(e))
    except (ProviderError, Exception) as e:  # noqa: BLE001
        log.exception("provisioning failed")
        await _fail(session_id, str(e) if isinstance(e, ProviderError) else "Unexpected error while starting your PC")
        return "failed"
    finally:
        await _close(provider)


async def _close(provider: CloudProvider) -> None:
    from app.cloud import factory

    if provider is not factory._override:
        await provider.close()


async def _requeue_or_fail(session_id: str, reason: str) -> str:
    async def _run(db: AsyncSession) -> bool:
        s = await db.get(PcSession, uuid.UUID(session_id))
        if s.state in ("stopping", "stopped", "failed"):
            return False
        if s.attempts < MAX_ATTEMPTS:
            _set_session(s, "queued", 5, f"Retrying shortly ({reason[:120]})")
            return True
        return False

    if await _with_db(_run):
        enqueue("pocketpc.dispatch_queue", countdown=30)
        return "requeued"
    await _fail(session_id, reason)
    return "failed"


async def _ensure_running(provider: CloudProvider, inst_id: uuid.UUID, session_id: str, deadline: datetime) -> InstanceRef:
    s = get_settings()

    async def _snapshot(db: AsyncSession) -> CloudInstance:
        return await db.get(CloudInstance, inst_id)

    inst = await _with_db(_snapshot)
    if not inst.provider_resource_id:
        await _check_cancel(session_id, state="provisioning", progress=15, status_message="Creating your Windows PC (first time takes a few minutes)")

        async def _creating(db: AsyncSession) -> None:
            _set_instance_state(await db.get(CloudInstance, inst_id), "creating")

        await _with_db(_creating)
        ref = await provider.create_instance(InstanceSpec(
            name=instance_name(inst.user_id), region=inst.region, size=inst.instance_size, storage_gb=inst.storage_gb,
            admin_username=f"ppcadm{secrets.token_hex(3)}", admin_password=generate_password(),
            tags={"pocketpc_user": str(inst.user_id)},
        ))
        cost = await provider.estimate_hourly_cost(inst.instance_size, inst.region)

        async def _created(db: AsyncSession) -> None:
            i = await db.get(CloudInstance, inst_id)
            i.provider_resource_id, i.data_disk_resource_id = ref.resource_id, ref.data_disk_id
            i.private_ip, i.os_image, i.hourly_cost_estimate = ref.private_ip, ref.os_image, cost
            _set_instance_state(i, "starting")

        await _with_db(_created)
    else:
        ref = _ref(inst)
        power = await provider.get_power_state(ref)
        if power == PowerState.missing:
            raise ProviderError("Your cloud machine is missing; support has been notified")
        if power != PowerState.running:
            await _check_cancel(session_id, state="starting", progress=25, status_message="Starting your PC")

            async def _starting(db: AsyncSession) -> None:
                _set_instance_state(await db.get(CloudInstance, inst_id), "starting")

            await _with_db(_starting)
            if power == PowerState.stopping:
                await _wait_power(provider, ref, PowerState.stopped, deadline, session_id)
            if power != PowerState.starting:
                await provider.start_instance(ref)

    await _check_cancel(session_id, state="starting", progress=45, status_message="Powering on")
    await _wait_power(provider, ref, PowerState.running, deadline, session_id)
    ip = await provider.get_private_ip(ref)

    async def _running(db: AsyncSession) -> None:
        i = await db.get(CloudInstance, inst_id)
        i.private_ip = ip or i.private_ip
        _set_instance_state(i, "running")

    await _with_db(_running)
    return InstanceRef(resource_id=ref.resource_id, data_disk_id=ref.data_disk_id, private_ip=ip or ref.private_ip,
                       os_image=ref.os_image)


async def stop_session(session_id: str) -> str:
    """Final metering, deallocate the VM (disks persist), clear credentials, mark stopped."""

    async def _prepare(db: AsyncSession):
        s, inst = await _load(db, session_id)
        await _meter_one(db, s)
        provider = await get_provider(db)
        return (inst.id if inst else None, _ref(inst) if inst and inst.provider_resource_id else None, provider)

    inst_id, ref, provider = await _with_db(_prepare)
    try:
        if ref is not None and provider is not None:
            async def _stopping(db: AsyncSession) -> None:
                _set_instance_state(await db.get(CloudInstance, inst_id), "stopping")

            await _with_db(_stopping)
            power = await provider.get_power_state(ref)
            if power not in (PowerState.stopped, PowerState.missing):
                await provider.stop_instance(ref)
                await _wait_power(provider, ref, PowerState.stopped, _now() + timedelta(minutes=15))
    except ProviderError as e:
        async def _err(db: AsyncSession) -> None:
            _set_instance_state(await db.get(CloudInstance, inst_id), "failed", f"Stop failed: {e}"[:500])

        await _with_db(_err)
        enqueue("pocketpc.ensure_stopped", session_id, countdown=60)
        raise
    finally:
        if provider is not None:
            await _close(provider)

    async def _done(db: AsyncSession) -> None:
        s = await db.get(PcSession, uuid.UUID(session_id))
        if inst_id:
            inst = await db.get(CloudInstance, inst_id)
            inst.rdp_credentials_enc = None  # session credentials die with the session
            _set_instance_state(inst, "stopped")
        if s.state not in ("stopped", "failed"):
            _set_session(s, "stopped", 100, "Your PC is off. Your files are saved.")
            s.ended_at = _now()
            s.stop_reason = s.stop_reason or "user"
        await audit(db, "pc.stopped", actor_type="system", actor_user_id=s.user_id, target_type="session",
                    target_id=s.id, details={"reason": s.stop_reason})

    await _with_db(_done)
    return "stopped"


async def ensure_stopped(session_id: str) -> str:
    """Cleanup after failures: make sure compute is not left running (billing) for a failed session."""

    async def _prepare(db: AsyncSession):
        s, inst = await _load(db, session_id)
        if inst is None or not inst.provider_resource_id:
            return None
        active = (await db.execute(select(PcSession.id).where(PcSession.user_id == s.user_id, PcSession.id != s.id,
                                                              PcSession.state.in_(ACTIVE_SESSION_STATES)))).first()
        if active is not None:
            return None  # a newer session owns the machine now
        return inst.id, _ref(inst), await get_provider(db)

    prepared = await _with_db(_prepare)
    if prepared is None:
        return "nothing"
    inst_id, ref, provider = prepared
    if provider is None:
        return "no_provider"
    try:
        if await provider.get_power_state(ref) not in (PowerState.stopped, PowerState.missing):
            await provider.stop_instance(ref)
            await _wait_power(provider, ref, PowerState.stopped, _now() + timedelta(minutes=15))
    finally:
        await _close(provider)

    async def _done(db: AsyncSession) -> None:
        inst = await db.get(CloudInstance, inst_id)
        inst.rdp_credentials_enc = None
        _set_instance_state(inst, "stopped", "Stopped after a failed start")

    await _with_db(_done)
    return "stopped"


async def restart_session(session_id: str) -> str:
    async def _prepare(db: AsyncSession):
        s, inst = await _load(db, session_id)
        if not s.restart_requested or inst is None:
            return None
        await _meter_one(db, s)
        return inst.id, _ref(inst), await get_provider(db), await settings_service.get(db, "boot_timeout_minutes")

    prepared = await _with_db(_prepare)
    if prepared is None:
        return "skipped"
    inst_id, ref, provider, boot_timeout = prepared
    deadline = _now() + timedelta(minutes=boot_timeout)
    try:
        await provider.restart_instance(ref)
        await _wait_power(provider, ref, PowerState.running, deadline, session_id)
        await _wait_windows_ready(provider, inst_id, ref, deadline, session_id)
        await _rotate_credentials(provider, inst_id, ref, session_id)
        await _mark_ready(session_id, inst_id)
        return "ready"
    except Cancelled:
        enqueue("pocketpc.ensure_stopped", session_id)
        return "cancelled"
    except ProviderError as e:
        await _fail(session_id, f"Restart failed: {e}")
        return "failed"
    finally:
        await _close(provider)


# --------------------------------------------------------------------------- metering & enforcement


async def _meter_one(db: AsyncSession, s: PcSession, now: datetime | None = None) -> int:
    """Add the time since `metered_at` to usage records (split at UTC midnight). Returns seconds added."""
    if s.metered_at is None:
        return 0
    now = now or _now()
    start = s.metered_at
    if now <= start:
        return 0
    inst = await db.get(CloudInstance, s.instance_id) if s.instance_id else None
    hourly = inst.hourly_cost_estimate if inst else None
    total = 0
    cursor = start
    while cursor < now:
        day_end = datetime(cursor.year, cursor.month, cursor.day, tzinfo=UTC) + timedelta(days=1)
        seg_end = min(now, day_end)
        secs = int((seg_end - cursor).total_seconds())
        if secs > 0:
            rec = (await db.execute(select(UsageRecord).where(UsageRecord.session_id == s.id,
                                                              UsageRecord.usage_date == cursor.date())
                                    .with_for_update())).scalar_one_or_none()
            if rec is None:
                rec = UsageRecord(user_id=s.user_id, session_id=s.id, usage_date=cursor.date(), seconds=0,
                                  cost_estimate=Decimal("0") if hourly is not None else None)
                db.add(rec)
            rec.seconds += secs
            if hourly is not None:
                rec.cost_estimate = (rec.cost_estimate or Decimal("0")) + (hourly * secs / Decimal(3600)).quantize(Decimal("0.0001"))
            total += secs
        cursor = seg_end
    # Keep sub-second remainder so nothing is lost or double counted.
    s.metered_at = start + timedelta(seconds=total) if total else s.metered_at
    s.billable_seconds += total
    await db.flush()
    return total


async def meter_sessions() -> dict[str, int]:
    """Meter running sessions and enforce quota, max session length and idle timeout."""

    async def _run(db: AsyncSession) -> list[tuple[str, str]]:
        stops: list[tuple[str, str]] = []
        rows = (await db.execute(select(PcSession).where(PcSession.state.in_(METERED_STATES))
                                 .with_for_update(of=PcSession, skip_locked=True))).unique().scalars().all()
        from app.api.v1.desktop import live_tunnels

        for s in rows:
            await _meter_one(db, s)
            if s.state == "connected" and await live_tunnels(str(s.id)) == 0:
                s.state, s.status_message = "ready", "Your PC is ready"  # repair after a gateway crash
            plan = await db.get(Plan, s.plan_id) if s.plan_id else None
            if plan is None:
                continue
            summary = await usage.summary(db, s.user_id, plan)
            inst = await db.get(CloudInstance, s.instance_id) if s.instance_id else None
            reason = None
            if summary.remaining_minutes is not None and summary.remaining_minutes <= 0:
                reason, title = "quota", "You've used your minutes"
            elif s.ready_at and _now() - s.ready_at >= timedelta(minutes=plan.max_session_minutes):
                reason, title = "max_session", "Session time limit reached"
            elif (inst and inst.last_idle_seconds is not None and inst.last_heartbeat_at
                  and _now() - inst.last_heartbeat_at < timedelta(minutes=5)
                  and inst.last_idle_seconds >= plan.idle_timeout_minutes * 60):
                reason, title = "idle", "Your PC was idle"
            if reason:
                _set_session(s, "stopping", s.progress, "Stopping automatically")
                s.stop_reason = reason
                db.add(Notification(user_id=s.user_id, kind=f"pc_stopped_{reason}", title=title,
                                    body="Your PC was stopped automatically. Your files are saved."))
                stops.append((str(s.id), reason))
        return stops

    stops = await _with_db(_run)
    for sid, _ in stops:
        enqueue("pocketpc.stop_session", sid)
    return {"stopped": len(stops)}


async def reap_stuck() -> dict[str, int]:
    """Fail sessions stuck in transitional states and retry stalled stops."""

    async def _run(db: AsyncSession) -> tuple[list[str], list[str]]:
        boot = await settings_service.get(db, "boot_timeout_minutes")
        now = _now()
        stuck = (await db.execute(select(PcSession.id).where(
            PcSession.state.in_(("provisioning", "starting", "booting")),
            PcSession.updated_at < now - timedelta(minutes=boot + 10)))).scalars().all()
        stalled = (await db.execute(select(PcSession.id).where(
            PcSession.state == "stopping", PcSession.updated_at < now - timedelta(minutes=10)))).scalars().all()
        return [str(x) for x in stuck], [str(x) for x in stalled]

    stuck, stalled = await _with_db(_run)
    for sid in stuck:
        await _fail(sid, "Starting took too long and was cancelled")
    for sid in stalled:
        enqueue("pocketpc.stop_session", sid)
    return {"failed": len(stuck), "stop_retried": len(stalled)}


__all__ = [
    "request_start", "request_stop", "request_restart", "dispatch_queue", "provision_session", "stop_session",
    "ensure_stopped", "restart_session", "meter_sessions", "reap_stuck", "set_enqueue", "set_override",
]
