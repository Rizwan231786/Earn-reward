"""Celery application. Orchestration tasks (provision/start/stop/idle shutdown) are added in Phase 3/6."""
from __future__ import annotations

import asyncio
from datetime import UTC, datetime, timedelta

from celery import Celery
from sqlalchemy import delete, or_

from app.core.config import get_settings

celery_app = Celery("pocketpc", broker=get_settings().redis_url, backend=get_settings().redis_url)
celery_app.conf.update(
    task_acks_late=True,
    task_reject_on_worker_lost=True,
    worker_prefetch_multiplier=1,
    timezone="UTC",
    beat_schedule={
        "purge-expired-refresh-tokens": {"task": "pocketpc.purge_refresh_tokens", "schedule": 3600.0},
    },
)


async def purge_refresh_tokens_async() -> int:
    from app.db.session import dispose_engine, get_sessionmaker
    from app.models import RefreshToken

    cutoff = datetime.now(UTC) - timedelta(days=7)
    try:
        async with get_sessionmaker()() as db:
            res = await db.execute(
                delete(RefreshToken).where(or_(RefreshToken.expires_at < cutoff, RefreshToken.revoked_at < cutoff))
            )
            await db.commit()
            return res.rowcount or 0
    finally:
        await dispose_engine()


@celery_app.task(name="pocketpc.purge_refresh_tokens")
def purge_refresh_tokens() -> int:
    return asyncio.run(purge_refresh_tokens_async())
