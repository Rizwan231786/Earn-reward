from __future__ import annotations

import uuid
from datetime import date, datetime

from pydantic import BaseModel, ConfigDict, Field

from app.api.v1.plans import PlanOut


class SubscriptionOut(BaseModel):
    model_config = ConfigDict(from_attributes=True)
    id: uuid.UUID
    status: str
    source: str
    current_period_start: datetime
    current_period_end: datetime | None
    cancel_at_period_end: bool
    plan: PlanOut


class UsageSummaryOut(BaseModel):
    today_seconds: int
    month_seconds: int
    daily_limit_minutes: int | None
    monthly_limit_minutes: int | None
    remaining_today_minutes: int | None
    remaining_month_minutes: int | None
    remaining_minutes: int | None
    resets_at: datetime


class DailyUsage(BaseModel):
    date: date
    seconds: int


class SessionOut(BaseModel):
    model_config = ConfigDict(from_attributes=True)
    id: uuid.UUID
    state: str
    requested_at: datetime
    ready_at: datetime | None
    connected_at: datetime | None
    ended_at: datetime | None
    billable_seconds: int
    stop_reason: str | None
    failure_reason: str | None
    performance_mode: str | None
    progress: int = 0
    status_message: str | None = None


class Page[T](BaseModel):
    items: list[T]
    total: int
    limit: int
    offset: int


class NotificationOut(BaseModel):
    model_config = ConfigDict(from_attributes=True)
    id: uuid.UUID
    created_at: datetime
    kind: str
    title: str
    body: str
    read_at: datetime | None


class InstanceOut(BaseModel):
    model_config = ConfigDict(from_attributes=True)
    id: uuid.UUID
    provider: str
    is_simulated: bool
    region: str
    instance_size: str
    vcpus: int
    ram_mb: int
    storage_gb: int
    os_image: str
    state: str
    state_reason: str | None
    last_state_change_at: datetime | None


class PcStatusOut(BaseModel):
    """Everything the dashboard needs. All values come from persisted state; nothing is invented."""
    provisioning_available: bool
    unavailable_reason: str | None
    maintenance_message: str | None
    instance: InstanceOut | None
    active_session: SessionOut | None
    plan: PlanOut | None
    usage: UsageSummaryOut
    server_time: datetime


class SupportTicketIn(BaseModel):
    category: str = Field(pattern=r"^(account|billing|connection|performance|files|other)$")
    subject: str = Field(min_length=3, max_length=160)
    message: str = Field(min_length=10, max_length=4000)
    device_info: dict | None = None


class SupportTicketOut(BaseModel):
    model_config = ConfigDict(from_attributes=True)
    id: uuid.UUID
    created_at: datetime
    category: str
    subject: str
    message: str
    status: str
    admin_reply: str | None
