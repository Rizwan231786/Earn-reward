"""Cost monitoring, budget alerts, resource metrics retention and cleanup of unused machines."""
from __future__ import annotations

import calendar
import logging
from datetime import UTC, datetime, timedelta
from decimal import Decimal

from sqlalchemy import delete, func, select
from sqlalchemy.ext.asyncio import AsyncSession

from app.cloud.base import InstanceRef, ProviderError
from app.cloud.factory import get_provider
from app.core.rate_limit import get_redis
from app.db.session import get_sessionmaker
from app.models import AdminUser, CloudInstance, FileTransfer, Notification, PcSession, ResourceMetric, UsageRecord
from app.models.compute import ACTIVE_SESSION_STATES
from app.services import settings_service
from app.services.audit import audit
from app.services.plans import current_subscription

log = logging.getLogger("pocketpc.ops")
Q = Decimal("0.01")


def _now() -> datetime:
    return datetime.now(UTC)


async def cost_overview(db: AsyncSession) -> dict:
    """Month-to-date estimates: compute (metered usage × provider list price) + disks, burn rate and projection."""
    now = _now()
    month_start = now.replace(day=1, hour=0, minute=0, second=0, microsecond=0)
    days_in_month = calendar.monthrange(now.year, now.month)[1]
    elapsed_days = max((now - month_start).total_seconds() / 86400, 1 / 24)

    compute = Decimal((await db.execute(select(func.coalesce(func.sum(UsageRecord.cost_estimate), 0))
                                        .where(UsageRecord.usage_date >= month_start.date()))).scalar_one())
    unpriced = (await db.execute(select(func.coalesce(func.sum(UsageRecord.seconds), 0))
                                 .where(UsageRecord.usage_date >= month_start.date(), UsageRecord.cost_estimate.is_(None)))).scalar_one()
    burn = Decimal((await db.execute(select(func.coalesce(func.sum(CloudInstance.hourly_cost_estimate), 0))
                                     .where(CloudInstance.state == "running"))).scalar_one())
    running = (await db.execute(select(func.count(CloudInstance.id)).where(CloudInstance.state == "running"))).scalar_one()
    disk_gb = (await db.execute(select(func.coalesce(func.sum(CloudInstance.storage_gb), 0))
                                .where(CloudInstance.state != "deleted", CloudInstance.provider_resource_id.is_not(None)))).scalar_one()
    disk_rate = Decimal(str(await settings_service.get(db, "disk_cost_per_gb_month")))
    # OS disk (~127 GB on Windows Server images) + data disk, prorated for the month so far.
    disks_month = disk_rate * Decimal(disk_gb + 127 * (await db.execute(select(func.count(CloudInstance.id)).where(
        CloudInstance.state != "deleted", CloudInstance.provider_resource_id.is_not(None)))).scalar_one())
    disks_mtd = disks_month * Decimal(elapsed_days / days_in_month)
    mtd = compute + disks_mtd
    projected = compute / Decimal(elapsed_days) * days_in_month + disks_month
    budget = await settings_service.get(db, "monthly_budget_usd")
    by_day = (await db.execute(select(UsageRecord.usage_date, func.coalesce(func.sum(UsageRecord.cost_estimate), 0))
                               .where(UsageRecord.usage_date >= month_start.date()).group_by(UsageRecord.usage_date)
                               .order_by(UsageRecord.usage_date))).all()
    return {
        "month": now.strftime("%Y-%m"),
        "compute_mtd": str(compute.quantize(Q)),
        "disks_mtd": str(disks_mtd.quantize(Q)),
        "total_mtd": str(mtd.quantize(Q)),
        "projected_month": str(projected.quantize(Q)),
        "burn_rate_per_hour": str(burn.quantize(Decimal("0.0001"))),
        "running_instances": running,
        "unpriced_minutes": int(unpriced) // 60,  # usage on instances without a price estimate
        "disk_pricing_configured": disk_rate > 0,
        "budget_usd": budget,
        "budget_used_pct": round(float(mtd) / budget * 100, 1) if budget else None,
        "by_day": [{"date": d.isoformat(), "cost": str(Decimal(c).quantize(Q))} for d, c in by_day],
    }


async def check_budget() -> dict:
    """Alert admins once per month at 80% and 100% of budget; optionally pause new starts at 100%."""
    async with get_sessionmaker()() as db:
        budget = await settings_service.get(db, "monthly_budget_usd")
        if not budget:
            return {"checked": False}
        c = await cost_overview(db)
        pct = float(c["total_mtd"]) / budget * 100
        fired = []
        r = get_redis()
        for threshold in (80, 100):
            if pct >= threshold and await r.set(f"budget:{c['month']}:{threshold}", "1", nx=True, ex=40 * 86400):
                fired.append(threshold)
                admins = (await db.execute(select(AdminUser.user_id).where(AdminUser.is_active.is_(True),
                                                                           AdminUser.role.in_(("superadmin", "admin", "finance"))))).scalars()
                for uid in admins:
                    db.add(Notification(user_id=uid, kind="budget_alert", title=f"Cloud spend at {threshold}% of budget",
                                        body=f"Estimated {c['total_mtd']} USD of {budget} USD this month "
                                             f"(projected {c['projected_month']} USD)."))
                details = {"threshold": threshold, "total_mtd": c["total_mtd"], "budget": budget}
                if threshold == 100 and await settings_service.get(db, "auto_pause_on_budget"):
                    await settings_service.update(db, {"provisioning_enabled": False}, None)
                    details["provisioning_paused"] = True
                await audit(db, "cost.budget_alert", actor_type="system", success=False, details=details)
        await db.commit()
        return {"checked": True, "pct": round(pct, 1), "fired": fired}


async def cleanup_inactive_instances() -> dict:
    """Free-plan machines unused for `free_instance_retention_days` are deleted (warned 7 days before).

    Premium machines are never auto-deleted while the subscription is current. The user's Pocket PC Files storage
    is separate and is not touched.
    """
    warned = deleted = 0
    async with get_sessionmaker()() as db:
        days = await settings_service.get(db, "free_instance_retention_days")
        if not days:
            return {"warned": 0, "deleted": 0}
        now = _now()
        rows = (await db.execute(select(CloudInstance).where(CloudInstance.state == "stopped"))).scalars().all()
        provider = None
        try:
            for inst in rows:
                sub = await current_subscription(db, inst.user_id)
                if sub is not None and not sub.plan.is_free:
                    continue
                active = (await db.execute(select(PcSession.id).where(PcSession.user_id == inst.user_id,
                                                                      PcSession.state.in_(ACTIVE_SESSION_STATES)))).first()
                if active:
                    continue
                last = (await db.execute(select(func.max(func.coalesce(PcSession.ended_at, PcSession.requested_at)))
                                         .where(PcSession.user_id == inst.user_id))).scalar_one() or inst.created_at
                idle_days = (now - last).total_seconds() / 86400
                if idle_days >= days:
                    provider = provider or await get_provider(db)
                    if provider is None:
                        break
                    try:
                        if inst.provider_resource_id:
                            await provider.delete_instance(InstanceRef(inst.provider_resource_id, inst.data_disk_resource_id),
                                                           keep_data_disk=False)
                    except ProviderError as e:
                        log.warning("cleanup delete failed for %s: %s", inst.id, e)
                        continue
                    inst.state, inst.last_state_change_at = "deleted", now
                    # Release the unique resource id: the user's next START recreates a VM with the same name.
                    inst.state_reason = f"Unused for {days} days; was {inst.provider_resource_id}"[:500]
                    inst.provider_resource_id = inst.data_disk_resource_id = inst.private_ip = None
                    inst.rdp_credentials_enc = inst.agent_token_hash = None
                    db.add(Notification(user_id=inst.user_id, kind="instance_deleted", title="Your cloud PC was removed",
                                        body=f"Your Free-plan PC wasn't used for {days} days, so it was removed. "
                                             "Press START PC any time to get a fresh one. Your Pocket PC Files are kept."))
                    await audit(db, "pc.instance_deleted", actor_type="system", actor_user_id=inst.user_id,
                                target_type="instance", target_id=inst.id, details={"idle_days": int(idle_days)})
                    deleted += 1
                elif idle_days >= days - 7:
                    since = now - timedelta(days=8)
                    already = (await db.execute(select(Notification.id).where(
                        Notification.user_id == inst.user_id, Notification.kind == "instance_retention_warning",
                        Notification.created_at > since))).first()
                    if not already:
                        left = max(1, int(days - idle_days))
                        db.add(Notification(user_id=inst.user_id, kind="instance_retention_warning",
                                            title="Your cloud PC will be removed soon",
                                            body=f"Start your PC within {left} day(s) to keep it. Free-plan PCs unused for "
                                                 f"{days} days are removed; your Pocket PC Files are always kept."))
                        warned += 1
            await db.commit()
        finally:
            if provider is not None:
                from app.cloud import factory

                if provider is not factory._override:
                    await provider.close()
    return {"warned": warned, "deleted": deleted}


async def purge_old_data() -> dict:
    async with get_sessionmaker()() as db:
        now = _now()
        m = await db.execute(delete(ResourceMetric).where(ResourceMetric.recorded_at < now - timedelta(days=30)))
        t = await db.execute(delete(FileTransfer).where(FileTransfer.created_at < now - timedelta(days=180)))
        await db.commit()
        return {"metrics": m.rowcount or 0, "transfers": t.rowcount or 0}
