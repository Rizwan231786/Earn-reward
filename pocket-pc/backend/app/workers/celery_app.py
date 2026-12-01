"""Celery application: orchestration jobs and periodic maintenance.

Every task runs the async implementation in a fresh event loop and disposes DB/Redis pools afterwards,
so connection pools are never shared across loops.
"""
from __future__ import annotations

import asyncio
from collections.abc import Awaitable, Callable
from datetime import UTC, datetime, timedelta

from celery import Celery
from sqlalchemy import delete, or_

from app.cloud.base import TransientProviderError
from app.core.config import get_settings

celery_app = Celery("pocketpc", broker=get_settings().redis_url, backend=get_settings().redis_url)
celery_app.conf.update(
    task_acks_late=True,
    task_reject_on_worker_lost=True,
    worker_prefetch_multiplier=1,
    timezone="UTC",
    result_expires=3600,
    beat_schedule={
        "dispatch-queue": {"task": "pocketpc.dispatch_queue", "schedule": 15.0},
        "meter-sessions": {"task": "pocketpc.meter_sessions", "schedule": 60.0},
        "reap-stuck": {"task": "pocketpc.reap_stuck", "schedule": 120.0},
        "purge-expired-refresh-tokens": {"task": "pocketpc.purge_refresh_tokens", "schedule": 3600.0},
        "expire-subscriptions": {"task": "pocketpc.expire_subscriptions", "schedule": 3600.0},
        "check-budget": {"task": "pocketpc.check_budget", "schedule": 900.0},
        "cleanup-inactive-instances": {"task": "pocketpc.cleanup_inactive_instances", "schedule": 86400.0},
        "purge-old-data": {"task": "pocketpc.purge_old_data", "schedule": 86400.0},
    },
)


def run_async(fn: Callable[[], Awaitable]):
    async def _wrapped():
        from app.core.rate_limit import close_redis
        from app.db.session import dispose_engine

        try:
            return await fn()
        finally:
            await dispose_engine()
            await close_redis()

    return asyncio.run(_wrapped())


def _orch():
    from app.services import orchestrator

    return orchestrator


RETRY = dict(autoretry_for=(TransientProviderError,), retry_backoff=30, retry_backoff_max=600, max_retries=5)


@celery_app.task(name="pocketpc.dispatch_queue")
def dispatch_queue() -> list[str]:
    return run_async(_orch().dispatch_queue)


@celery_app.task(name="pocketpc.provision_session", soft_time_limit=3600, time_limit=3700)
def provision_session(session_id: str) -> str:
    return run_async(lambda: _orch().provision_session(session_id))


@celery_app.task(name="pocketpc.stop_session", soft_time_limit=1200, time_limit=1300, **RETRY)
def stop_session(session_id: str) -> str:
    return run_async(lambda: _orch().stop_session(session_id))


@celery_app.task(name="pocketpc.ensure_stopped", soft_time_limit=1200, time_limit=1300, **RETRY)
def ensure_stopped(session_id: str) -> str:
    return run_async(lambda: _orch().ensure_stopped(session_id))


@celery_app.task(name="pocketpc.restart_session", soft_time_limit=3600, time_limit=3700)
def restart_session(session_id: str) -> str:
    return run_async(lambda: _orch().restart_session(session_id))


@celery_app.task(name="pocketpc.meter_sessions")
def meter_sessions() -> dict:
    return run_async(_orch().meter_sessions)


@celery_app.task(name="pocketpc.reap_stuck")
def reap_stuck() -> dict:
    return run_async(_orch().reap_stuck)


async def purge_refresh_tokens_async() -> int:
    from app.db.session import get_sessionmaker
    from app.models import RefreshToken

    cutoff = datetime.now(UTC) - timedelta(days=7)
    async with get_sessionmaker()() as db:
        res = await db.execute(delete(RefreshToken).where(or_(RefreshToken.expires_at < cutoff, RefreshToken.revoked_at < cutoff)))
        await db.commit()
        return res.rowcount or 0


@celery_app.task(name="pocketpc.purge_refresh_tokens")
def purge_refresh_tokens() -> int:
    return run_async(purge_refresh_tokens_async)


async def _expire_subs() -> int:
    from app.db.session import get_sessionmaker
    from app.services.billing import expire_due_subscriptions

    async with get_sessionmaker()() as db:
        n = await expire_due_subscriptions(db)
        await db.commit()
        return n


@celery_app.task(name="pocketpc.expire_subscriptions")
def expire_subscriptions() -> int:
    return run_async(_expire_subs)


@celery_app.task(name="pocketpc.check_budget")
def check_budget() -> dict:
    from app.services.operations import check_budget as fn

    return run_async(fn)


@celery_app.task(name="pocketpc.cleanup_inactive_instances", soft_time_limit=3600)
def cleanup_inactive_instances() -> dict:
    from app.services.operations import cleanup_inactive_instances as fn

    return run_async(fn)


@celery_app.task(name="pocketpc.purge_old_data")
def purge_old_data() -> dict:
    from app.services.operations import purge_old_data as fn

    return run_async(fn)


@celery_app.task(name="pocketpc.erase_instance", soft_time_limit=1800, autoretry_for=(Exception,), retry_backoff=60,
                 retry_backoff_max=900, max_retries=10)
def erase_instance(user_id: str) -> str:
    from app.services.accounts import erase_instance as fn

    return run_async(lambda: fn(user_id))
