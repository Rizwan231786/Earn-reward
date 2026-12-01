"""Redis-backed sliding-window rate limiter."""
from __future__ import annotations

import time
import uuid

from fastapi import Request
from redis.asyncio import Redis

from app.core.config import get_settings
from app.core.errors import RateLimited

_redis: Redis | None = None


def get_redis() -> Redis:
    global _redis
    if _redis is None:
        _redis = Redis.from_url(get_settings().redis_url, decode_responses=True)
    return _redis


async def close_redis() -> None:
    global _redis
    if _redis is not None:
        await _redis.aclose()
        _redis = None


def parse_rate(rate: str) -> tuple[int, int]:
    count, seconds = rate.split("/")
    return int(count), int(seconds)


def client_ip(request: Request) -> str:
    n = get_settings().trusted_proxy_count
    if n > 0:
        fwd = request.headers.get("x-forwarded-for", "")
        parts = [p.strip() for p in fwd.split(",") if p.strip()]
        if len(parts) >= n:
            return parts[-n]
    return request.client.host if request.client else "unknown"


async def hit(key: str, limit: int, window: int) -> None:
    r = get_redis()
    now = time.time()
    rkey = f"rl:{key}"
    async with r.pipeline(transaction=True) as p:
        p.zremrangebyscore(rkey, 0, now - window)
        p.zadd(rkey, {f"{now}:{uuid.uuid4().hex[:8]}": now})
        p.zcard(rkey)
        p.expire(rkey, window)
        _, _, count, _ = await p.execute()
    if count > limit:
        raise RateLimited("Too many requests, slow down.", extra={"retry_after": window})


def limiter(scope: str, rate_setting: str = "rate_limit_default"):
    """FastAPI dependency factory: limits by client IP per scope."""

    async def _dep(request: Request) -> None:
        limit, window = parse_rate(getattr(get_settings(), rate_setting))
        await hit(f"{scope}:{client_ip(request)}", limit, window)

    return _dep
