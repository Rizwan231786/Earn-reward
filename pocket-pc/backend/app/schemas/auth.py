from __future__ import annotations

import re
import uuid
from datetime import datetime

from pydantic import BaseModel, ConfigDict, EmailStr, Field, field_validator


class RegisterRequest(BaseModel):
    email: EmailStr
    password: str = Field(min_length=10, max_length=128)
    display_name: str = Field(min_length=1, max_length=80)
    accept_terms: bool

    @field_validator("password")
    @classmethod
    def strong(cls, v: str) -> str:
        classes = sum(bool(re.search(p, v)) for p in (r"[a-z]", r"[A-Z]", r"\d", r"[^A-Za-z0-9]"))
        if classes < 3:
            raise ValueError("Password must contain at least 3 of: lowercase, uppercase, digit, symbol")
        return v

    @field_validator("accept_terms")
    @classmethod
    def must_accept(cls, v: bool) -> bool:
        if not v:
            raise ValueError("You must accept the terms of service")
        return v

    @field_validator("display_name")
    @classmethod
    def strip_name(cls, v: str) -> str:
        v = v.strip()
        if not v:
            raise ValueError("Display name required")
        return v


class LoginRequest(BaseModel):
    email: EmailStr
    password: str = Field(min_length=1, max_length=128)
    installation_id: str | None = Field(default=None, max_length=64)


class RefreshRequest(BaseModel):
    refresh_token: str = Field(min_length=20, max_length=200)


class TokenPair(BaseModel):
    access_token: str
    refresh_token: str
    token_type: str = "bearer"
    expires_in: int


class ProfileOut(BaseModel):
    model_config = ConfigDict(from_attributes=True)
    display_name: str
    country: str | None
    avatar_url: str | None
    performance_mode: str
    marketing_opt_in: bool


class UserOut(BaseModel):
    model_config = ConfigDict(from_attributes=True)
    id: uuid.UUID
    email: str
    status: str
    email_verified: bool
    created_at: datetime
    profile: ProfileOut | None
    admin_role: str | None = None


class AuthResponse(BaseModel):
    user: UserOut
    tokens: TokenPair


class ProfileUpdate(BaseModel):
    display_name: str | None = Field(default=None, min_length=1, max_length=80)
    country: str | None = Field(default=None, pattern=r"^[A-Z]{2}$")
    performance_mode: str | None = Field(default=None, pattern=r"^(auto|basic|balanced|high)$")
    marketing_opt_in: bool | None = None


class ChangePasswordRequest(BaseModel):
    current_password: str = Field(min_length=1, max_length=128)
    new_password: str = Field(min_length=10, max_length=128)

    _strong = field_validator("new_password")(RegisterRequest.strong.__func__)


class DeviceIn(BaseModel):
    installation_id: str = Field(min_length=8, max_length=64)
    model: str | None = Field(default=None, max_length=120)
    manufacturer: str | None = Field(default=None, max_length=120)
    android_sdk: int | None = Field(default=None, ge=1, le=100)
    cpu_abi: str | None = Field(default=None, max_length=32)
    cpu_cores: int | None = Field(default=None, ge=1, le=64)
    total_ram_mb: int | None = Field(default=None, ge=128, le=1_000_000)
    screen_width: int | None = Field(default=None, ge=100, le=10000)
    screen_height: int | None = Field(default=None, ge=100, le=10000)
    screen_density: int | None = Field(default=None, ge=50, le=1000)
    video_codecs: list[str] | None = Field(default=None, max_length=50)


class DeviceOut(DeviceIn):
    model_config = ConfigDict(from_attributes=True)
    id: uuid.UUID
    recommended_mode: str | None
    last_seen_at: datetime | None


class ResetRequest(BaseModel):
    email: EmailStr


class ResetConfirm(BaseModel):
    email: EmailStr
    code: str = Field(min_length=6, max_length=6, pattern=r"^\d{6}$")
    new_password: str = Field(min_length=10, max_length=128)

    _strong = field_validator("new_password")(RegisterRequest.strong.__func__)


class DeleteAccountRequest(BaseModel):
    password: str = Field(min_length=1, max_length=128)
    confirm: bool

    @field_validator("confirm")
    @classmethod
    def must_confirm(cls, v: bool) -> bool:
        if not v:
            raise ValueError("Please confirm account deletion")
        return v
