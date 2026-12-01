from __future__ import annotations

import uuid
from datetime import datetime
from decimal import Decimal

from sqlalchemy import Boolean, CheckConstraint, DateTime, ForeignKey, Index, Integer, Numeric, String, text
from sqlalchemy.dialects.postgresql import JSONB, UUID
from sqlalchemy.orm import Mapped, mapped_column, relationship

from app.db.base import Base, Timestamps, UUIDPk


class Plan(UUIDPk, Timestamps, Base):
    """A configurable plan. All limits are enforced by the backend from these columns."""

    __tablename__ = "plans"

    code: Mapped[str] = mapped_column(String(32), nullable=False, unique=True)
    name: Mapped[str] = mapped_column(String(80), nullable=False)
    description: Mapped[str] = mapped_column(String(500), nullable=False, default="", server_default="")
    is_free: Mapped[bool] = mapped_column(Boolean, nullable=False, default=False, server_default="false")
    is_active: Mapped[bool] = mapped_column(Boolean, nullable=False, default=True, server_default="true")
    is_public: Mapped[bool] = mapped_column(Boolean, nullable=False, default=True, server_default="true")
    sort_order: Mapped[int] = mapped_column(Integer, nullable=False, default=0, server_default="0")

    price_amount: Mapped[Decimal] = mapped_column(Numeric(10, 2), nullable=False, default=Decimal("0"), server_default="0")
    currency: Mapped[str] = mapped_column(String(3), nullable=False, default="USD", server_default="USD")
    billing_period: Mapped[str] = mapped_column(String(16), nullable=False, default="month", server_default="month")
    google_play_product_id: Mapped[str | None] = mapped_column(String(120), unique=True)

    vcpus: Mapped[int] = mapped_column(Integer, nullable=False)
    ram_mb: Mapped[int] = mapped_column(Integer, nullable=False)
    storage_gb: Mapped[int] = mapped_column(Integer, nullable=False)
    daily_minutes: Mapped[int | None] = mapped_column(Integer)  # NULL = no daily cap (still bounded by monthly)
    monthly_minutes: Mapped[int | None] = mapped_column(Integer)
    max_session_minutes: Mapped[int] = mapped_column(Integer, nullable=False)
    idle_timeout_minutes: Mapped[int] = mapped_column(Integer, nullable=False, default=10, server_default="10")
    queue_priority: Mapped[int] = mapped_column(Integer, nullable=False, default=0, server_default="0")
    # Provider-specific instance size, e.g. {"azure": "Standard_B2s", "aws": "t3.medium"}
    instance_sizes: Mapped[dict] = mapped_column(JSONB, nullable=False, default=dict, server_default=text("'{}'::jsonb"))
    features: Mapped[list] = mapped_column(JSONB, nullable=False, default=list, server_default=text("'[]'::jsonb"))

    __table_args__ = (
        CheckConstraint("vcpus > 0 AND ram_mb > 0 AND storage_gb > 0 AND max_session_minutes > 0", name="resources_positive"),
        CheckConstraint("billing_period IN ('none','month','year')", name="billing_period_valid"),
    )


class Subscription(UUIDPk, Timestamps, Base):
    __tablename__ = "subscriptions"
    __table_args__ = (
        CheckConstraint("status IN ('active','trialing','past_due','canceled','expired')", name="status_valid"),
        # At most one current subscription per user.
        Index("uq_subscriptions_one_current", "user_id", unique=True, postgresql_where=text("status IN ('active','trialing','past_due')")),
    )

    user_id: Mapped[uuid.UUID] = mapped_column(UUID(as_uuid=True), ForeignKey("users.id", ondelete="CASCADE"), nullable=False, index=True)
    plan_id: Mapped[uuid.UUID] = mapped_column(UUID(as_uuid=True), ForeignKey("plans.id", ondelete="RESTRICT"), nullable=False, index=True)
    status: Mapped[str] = mapped_column(String(16), nullable=False)
    current_period_start: Mapped[datetime] = mapped_column(DateTime(timezone=True), nullable=False)
    current_period_end: Mapped[datetime | None] = mapped_column(DateTime(timezone=True))
    cancel_at_period_end: Mapped[bool] = mapped_column(Boolean, nullable=False, default=False, server_default="false")
    source: Mapped[str] = mapped_column(String(16), nullable=False, default="system", server_default="system")  # system|google_play|admin
    external_ref: Mapped[str | None] = mapped_column(String(255))
    storage_gb_override: Mapped[int | None] = mapped_column(Integer)

    plan: Mapped[Plan] = relationship(lazy="joined")


class Payment(UUIDPk, Timestamps, Base):
    __tablename__ = "payments"
    __table_args__ = (
        CheckConstraint("status IN ('pending','succeeded','failed','refunded')", name="status_valid"),
        Index("uq_payments_provider_order", "provider", "provider_order_id", unique=True),
    )

    user_id: Mapped[uuid.UUID] = mapped_column(UUID(as_uuid=True), ForeignKey("users.id", ondelete="RESTRICT"), nullable=False, index=True)
    subscription_id: Mapped[uuid.UUID | None] = mapped_column(UUID(as_uuid=True), ForeignKey("subscriptions.id", ondelete="SET NULL"), index=True)
    provider: Mapped[str] = mapped_column(String(32), nullable=False)  # google_play
    provider_order_id: Mapped[str] = mapped_column(String(255), nullable=False)
    purchase_token_hash: Mapped[str | None] = mapped_column(String(64))
    amount: Mapped[Decimal] = mapped_column(Numeric(10, 2), nullable=False)
    currency: Mapped[str] = mapped_column(String(3), nullable=False)
    status: Mapped[str] = mapped_column(String(16), nullable=False)
    raw: Mapped[dict | None] = mapped_column(JSONB)
