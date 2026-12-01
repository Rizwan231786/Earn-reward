"""Symmetric encryption for secrets stored in the database (e.g. cloud credentials).

Uses MultiFernet so keys can be rotated: the first key encrypts, all keys decrypt.
"""
from __future__ import annotations

import json
from functools import lru_cache

from cryptography.fernet import Fernet, MultiFernet

from app.core.config import get_settings


@lru_cache
def _fernet() -> MultiFernet:
    keys = [k.strip() for k in get_settings().credentials_encryption_keys.split(",") if k.strip()]
    return MultiFernet([Fernet(k.encode()) for k in keys])


def encrypt_json(data: dict) -> bytes:
    return _fernet().encrypt(json.dumps(data, separators=(",", ":")).encode())


def decrypt_json(token: bytes) -> dict:
    return json.loads(_fernet().decrypt(token))


def rotate(token: bytes) -> bytes:
    return _fernet().rotate(token)
