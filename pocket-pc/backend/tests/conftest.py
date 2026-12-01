"""Tests run against a real PostgreSQL database and a real Redis (db 15).

Override with TEST_DATABASE_URL / TEST_REDIS_URL.
"""
from __future__ import annotations

import os

from cryptography.fernet import Fernet

os.environ["ENVIRONMENT"] = "test"
os.environ["DATABASE_URL"] = os.environ.get(
    "TEST_DATABASE_URL", "postgresql+asyncpg://pocketpc:pocketpc@localhost:5432/pocketpc_test"
)
os.environ["REDIS_URL"] = os.environ.get("TEST_REDIS_URL", "redis://localhost:6379/15")
os.environ["JWT_SECRET"] = "test-secret-" + "x" * 40
os.environ["CREDENTIALS_ENCRYPTION_KEYS"] = Fernet.generate_key().decode()
os.environ["RATE_LIMIT_AUTH"] = "1000/60"

import pytest  # noqa: E402
from alembic import command  # noqa: E402
from alembic.config import Config  # noqa: E402
from httpx import ASGITransport, AsyncClient  # noqa: E402
from sqlalchemy import text  # noqa: E402

from app.core.config import get_settings  # noqa: E402
from app.core.rate_limit import close_redis, get_redis  # noqa: E402
from app.db.session import dispose_engine, get_sessionmaker  # noqa: E402
from app.main import create_app  # noqa: E402
from app.services.plans import seed_default_plans  # noqa: E402

HERE = os.path.dirname(os.path.dirname(__file__))


@pytest.fixture(scope="session", autouse=True)
def migrated_db():
    cfg = Config(os.path.join(HERE, "alembic.ini"))
    cfg.set_main_option("script_location", os.path.join(HERE, "alembic"))
    command.downgrade(cfg, "base")
    command.upgrade(cfg, "head")
    yield


@pytest.fixture(autouse=True)
async def clean_state():
    async with get_sessionmaker()() as db:
        tables = (await db.execute(text(
            "SELECT tablename FROM pg_tables WHERE schemaname='public' AND tablename <> 'alembic_version'"
        ))).scalars().all()
        await db.execute(text(f"TRUNCATE {', '.join(tables)} RESTART IDENTITY CASCADE"))
        await seed_default_plans(db)
        await db.commit()
    await get_redis().flushdb()
    yield
    await close_redis()
    await dispose_engine()


@pytest.fixture
def settings():
    return get_settings()


@pytest.fixture
async def client():
    app = create_app()
    async with AsyncClient(transport=ASGITransport(app=app), base_url="http://test") as c:
        yield c


STRONG_PASSWORD = "Correct-Horse-9-Battery"


async def register(client, email="alice@example.com", password=STRONG_PASSWORD, name="Alice"):
    r = await client.post("/api/v1/auth/register", json={
        "email": email, "password": password, "display_name": name, "accept_terms": True,
    })
    assert r.status_code == 201, r.text
    return r.json()


def auth(tokens: dict) -> dict:
    return {"Authorization": f"Bearer {tokens['access_token']}"}


async def make_admin(client, role="superadmin", email="admin@example.com"):
    """Register a user and grant an admin role directly in the database."""
    from sqlalchemy import select

    from app.models import AdminUser, User

    data = await register(client, email=email, name=role.title())
    async with get_sessionmaker()() as db:
        uid = (await db.execute(select(User.id).where(User.email == email))).scalar_one()
        db.add(AdminUser(user_id=uid, role=role))
        await db.commit()
    return data


async def add_usage(user_email: str, seconds: int, days_ago: int = 0, cost: str | None = None):
    """Insert a finished session with a metered usage record (what Phase 3/6 metering writes)."""
    from datetime import UTC, datetime, timedelta
    from decimal import Decimal

    from sqlalchemy import select

    from app.models import PcSession, Subscription, UsageRecord, User

    async with get_sessionmaker()() as db:
        user = (await db.execute(select(User).where(User.email == user_email))).scalar_one()
        sub = (await db.execute(select(Subscription).where(Subscription.user_id == user.id,
                                                           Subscription.status == "active"))).scalar_one()
        day = datetime.now(UTC) - timedelta(days=days_ago)
        s = PcSession(user_id=user.id, plan_id=sub.plan_id, state="stopped", requested_at=day, ended_at=day,
                      billable_seconds=seconds, stop_reason="user")
        db.add(s)
        await db.flush()
        db.add(UsageRecord(user_id=user.id, session_id=s.id, usage_date=day.date(), seconds=seconds,
                           cost_estimate=Decimal(cost) if cost else None))
        await db.commit()
