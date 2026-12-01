"""Password hashing (Argon2id), JWT access tokens and opaque refresh tokens."""
from __future__ import annotations

import asyncio
import hashlib
import os
import secrets
import uuid
from datetime import UTC, datetime, timedelta

import jwt
from argon2 import PasswordHasher
from argon2.exceptions import InvalidHashError, VerificationError, VerifyMismatchError
from argon2.profiles import RFC_9106_LOW_MEMORY

from app.core.config import get_settings

# Argon2id with RFC 9106 "low memory" parameters (t=3, m=64 MiB, p=4).
_hasher = PasswordHasher.from_parameters(RFC_9106_LOW_MEMORY)

# A precomputed hash used to equalise timing when the user does not exist.
_DUMMY_HASH = _hasher.hash(secrets.token_urlsafe(16))


def hash_password(password: str) -> str:
    return _hasher.hash(password)


def verify_password(password_hash: str | None, password: str) -> bool:
    try:
        return _hasher.verify(password_hash or _DUMMY_HASH, password) and password_hash is not None
    except (VerifyMismatchError, VerificationError, InvalidHashError):
        return False


# Argon2 is deliberately CPU/memory heavy (~tens of ms). Run it in worker threads so it never blocks the event
# loop (and every other request), and cap concurrency at the CPU count so a login burst cannot exhaust memory.
_hash_slots = asyncio.Semaphore(max(2, os.cpu_count() or 2))


async def hash_password_async(password: str) -> str:
    async with _hash_slots:
        return await asyncio.to_thread(hash_password, password)


async def verify_password_async(password_hash: str | None, password: str) -> bool:
    async with _hash_slots:
        return await asyncio.to_thread(verify_password, password_hash, password)


def needs_rehash(password_hash: str) -> bool:
    return _hasher.check_needs_rehash(password_hash)


def create_access_token(user_id: uuid.UUID, *, roles: list[str] | None = None, session_family: uuid.UUID | None = None) -> tuple[str, int]:
    s = get_settings()
    now = datetime.now(UTC)
    payload = {
        "sub": str(user_id),
        "iss": s.jwt_issuer,
        "iat": int(now.timestamp()),
        "nbf": int(now.timestamp()),
        "exp": int((now + timedelta(seconds=s.access_token_ttl_seconds)).timestamp()),
        "jti": uuid.uuid4().hex,
        "typ": "access",
        "roles": roles or [],
    }
    if session_family:
        payload["fam"] = str(session_family)
    return jwt.encode(payload, s.jwt_secret, algorithm=s.jwt_algorithm), s.access_token_ttl_seconds


def decode_access_token(token: str) -> dict:
    s = get_settings()
    payload = jwt.decode(
        token,
        s.jwt_secret,
        algorithms=[s.jwt_algorithm],
        issuer=s.jwt_issuer,
        options={"require": ["exp", "sub", "iat", "jti"]},
    )
    if payload.get("typ") != "access":
        raise jwt.InvalidTokenError("wrong token type")
    return payload


def new_opaque_token() -> str:
    """256-bit random token for refresh tokens / one-time connection tokens."""
    return secrets.token_urlsafe(32)


def hash_token(token: str) -> str:
    return hashlib.sha256(token.encode()).hexdigest()
