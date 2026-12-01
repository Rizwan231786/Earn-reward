from __future__ import annotations

import enum
import uuid
from datetime import date, datetime
from decimal import Decimal

from sqlalchemy import (
    BigInteger,
    Boolean,
    CheckConstraint,
    Date,
    DateTime,
    Float,
    ForeignKey,
    Index,
    Integer,
    LargeBinary,
    Numeric,
    String,
    func,
    text,
)
from sqlalchemy.dialects.postgresql import JSONB, UUID
from sqlalchemy.orm import Mapped, mapped_column, relationship

from app.db.base import Base, Timestamps, UUIDPk


class InstanceState(str, enum.Enum):
    none = "none"  # nothing provisioned yet
    creating = "creating"
    starting = "starting"
    running = "running"
    stopping = "stopping"
    stopped = "stopped"  # deallocated, disk preserved
    failed = "failed"
    deleting = "deleting"
    deleted = "deleted"


class SessionState(str, enum.Enum):
    validating = "validating"
    queued = "queued"
    provisioning = "provisioning"
    starting = "starting"
    booting = "booting"
    ready = "ready"
    connected = "connected"
    stopping = "stopping"
    stopped = "stopped"
    failed = "failed"


ACTIVE_SESSION_STATES = ("validating", "queued", "provisioning", "starting", "booting", "ready", "connected", "stopping")


class CloudInstance(UUIDPk, Timestamps, Base):
    """One persistent cloud Windows machine per user."""

    __tablename__ = "cloud_instances"
    __table_args__ = (
        Index("uq_cloud_instances_user_live", "user_id", unique=True, postgresql_where=text("state <> 'deleted'")),
        Index("ix_cloud_instances_state", "state"),
    )

    user_id: Mapped[uuid.UUID] = mapped_column(UUID(as_uuid=True), ForeignKey("users.id", ondelete="RESTRICT"), nullable=False)
    provider: Mapped[str] = mapped_column(String(16), nullable=False)
    is_simulated: Mapped[bool] = mapped_column(Boolean, nullable=False, default=False, server_default="false")
    region: Mapped[str] = mapped_column(String(64), nullable=False)
    instance_size: Mapped[str] = mapped_column(String(64), nullable=False)
    vcpus: Mapped[int] = mapped_column(Integer, nullable=False)
    ram_mb: Mapped[int] = mapped_column(Integer, nullable=False)
    storage_gb: Mapped[int] = mapped_column(Integer, nullable=False)
    os_image: Mapped[str] = mapped_column(String(255), nullable=False)
    provider_resource_id: Mapped[str | None] = mapped_column(String(512), unique=True)
    data_disk_resource_id: Mapped[str | None] = mapped_column(String(512))
    private_ip: Mapped[str | None] = mapped_column(String(64))
    state: Mapped[str] = mapped_column(String(16), nullable=False, default=InstanceState.none.value)
    state_reason: Mapped[str | None] = mapped_column(String(500))
    last_state_change_at: Mapped[datetime | None] = mapped_column(DateTime(timezone=True))
    last_heartbeat_at: Mapped[datetime | None] = mapped_column(DateTime(timezone=True))
    agent_version: Mapped[str | None] = mapped_column(String(32))
    agent_token_hash: Mapped[str | None] = mapped_column(String(64), unique=True)
    admin_username: Mapped[str | None] = mapped_column(String(32))
    bootstrap_version: Mapped[int] = mapped_column(Integer, nullable=False, default=0, server_default="0")
    last_idle_seconds: Mapped[int | None] = mapped_column(Integer)
    # Encrypted (Fernet) local Windows account credentials, rotated per session. Never returned by the API.
    rdp_credentials_enc: Mapped[bytes | None] = mapped_column(LargeBinary)
    hourly_cost_estimate: Mapped[Decimal | None] = mapped_column(Numeric(10, 4))


class PcSession(UUIDPk, Timestamps, Base):
    """A START → STOP lifecycle of a user's PC."""

    __tablename__ = "pc_sessions"
    __table_args__ = (
        Index("uq_pc_sessions_one_active", "user_id", unique=True, postgresql_where=text(
            "state IN ('validating','queued','provisioning','starting','booting','ready','connected','stopping')"
        )),
        Index("ix_pc_sessions_state", "state"),
    )

    user_id: Mapped[uuid.UUID] = mapped_column(UUID(as_uuid=True), ForeignKey("users.id", ondelete="RESTRICT"), nullable=False, index=True)
    instance_id: Mapped[uuid.UUID | None] = mapped_column(UUID(as_uuid=True), ForeignKey("cloud_instances.id", ondelete="SET NULL"), index=True)
    device_id: Mapped[uuid.UUID | None] = mapped_column(UUID(as_uuid=True), ForeignKey("devices.id", ondelete="SET NULL"))
    plan_id: Mapped[uuid.UUID | None] = mapped_column(UUID(as_uuid=True), ForeignKey("plans.id", ondelete="SET NULL"))
    state: Mapped[str] = mapped_column(String(16), nullable=False)
    progress: Mapped[int] = mapped_column(Integer, nullable=False, default=0, server_default="0")
    status_message: Mapped[str | None] = mapped_column(String(255))
    failure_reason: Mapped[str | None] = mapped_column(String(500))
    stop_reason: Mapped[str | None] = mapped_column(String(32))  # user|idle|quota|max_session|admin|error
    requested_at: Mapped[datetime] = mapped_column(DateTime(timezone=True), server_default=func.now(), nullable=False)
    ready_at: Mapped[datetime | None] = mapped_column(DateTime(timezone=True))
    connected_at: Mapped[datetime | None] = mapped_column(DateTime(timezone=True))
    last_activity_at: Mapped[datetime | None] = mapped_column(DateTime(timezone=True))
    ended_at: Mapped[datetime | None] = mapped_column(DateTime(timezone=True))
    billable_seconds: Mapped[int] = mapped_column(Integer, nullable=False, default=0, server_default="0")
    performance_mode: Mapped[str | None] = mapped_column(String(16))
    metered_at: Mapped[datetime | None] = mapped_column(DateTime(timezone=True))
    attempts: Mapped[int] = mapped_column(Integer, nullable=False, default=0, server_default="0")
    restart_requested: Mapped[bool] = mapped_column(Boolean, nullable=False, default=False, server_default="false")

    instance: Mapped[CloudInstance | None] = relationship(lazy="joined")


class UsageRecord(UUIDPk, Base):
    """Metered usage per session per UTC day; used for daily/monthly quota enforcement."""

    __tablename__ = "usage_records"
    __table_args__ = (
        Index("uq_usage_records_session_day", "session_id", "usage_date", unique=True),
        Index("ix_usage_records_user_day", "user_id", "usage_date"),
    )

    user_id: Mapped[uuid.UUID] = mapped_column(UUID(as_uuid=True), ForeignKey("users.id", ondelete="RESTRICT"), nullable=False)
    session_id: Mapped[uuid.UUID] = mapped_column(UUID(as_uuid=True), ForeignKey("pc_sessions.id", ondelete="CASCADE"), nullable=False)
    usage_date: Mapped[date] = mapped_column(Date, nullable=False)
    seconds: Mapped[int] = mapped_column(Integer, nullable=False, default=0)
    cost_estimate: Mapped[Decimal | None] = mapped_column(Numeric(10, 4))
    updated_at: Mapped[datetime] = mapped_column(DateTime(timezone=True), server_default=func.now(), onupdate=func.now(), nullable=False)


class ProviderCredential(UUIDPk, Timestamps, Base):
    __tablename__ = "provider_credentials"
    __table_args__ = (Index("uq_provider_credentials_active", "provider", unique=True, postgresql_where=text("is_active")),)

    provider: Mapped[str] = mapped_column(String(16), nullable=False)
    label: Mapped[str] = mapped_column(String(80), nullable=False)
    encrypted_payload: Mapped[bytes] = mapped_column(LargeBinary, nullable=False)
    config: Mapped[dict] = mapped_column(JSONB, nullable=False, default=dict, server_default=text("'{}'::jsonb"))  # non-secret: region, rg, subnet
    is_active: Mapped[bool] = mapped_column(Boolean, nullable=False, default=True, server_default="true")
    last_validated_at: Mapped[datetime | None] = mapped_column(DateTime(timezone=True))
    last_validation_error: Mapped[str | None] = mapped_column(String(500))
    created_by_id: Mapped[uuid.UUID | None] = mapped_column(UUID(as_uuid=True), ForeignKey("users.id", ondelete="SET NULL"))


class ResourceMetric(Base):
    __tablename__ = "resource_metrics"

    id: Mapped[int] = mapped_column(BigInteger, primary_key=True, autoincrement=True)
    instance_id: Mapped[uuid.UUID] = mapped_column(UUID(as_uuid=True), ForeignKey("cloud_instances.id", ondelete="CASCADE"), nullable=False)
    recorded_at: Mapped[datetime] = mapped_column(DateTime(timezone=True), server_default=func.now(), nullable=False)
    cpu_percent: Mapped[float | None] = mapped_column(Float)
    ram_used_mb: Mapped[int | None] = mapped_column(Integer)
    disk_used_gb: Mapped[float | None] = mapped_column(Float)
    net_rx_kbps: Mapped[float | None] = mapped_column(Float)
    net_tx_kbps: Mapped[float | None] = mapped_column(Float)
    idle_seconds: Mapped[int | None] = mapped_column(Integer)
    extra: Mapped[dict | None] = mapped_column(JSONB)

    __table_args__ = (
        Index("ix_resource_metrics_instance_time", "instance_id", "recorded_at"),
        CheckConstraint("cpu_percent IS NULL OR (cpu_percent >= 0 AND cpu_percent <= 100)", name="cpu_range"),
    )
