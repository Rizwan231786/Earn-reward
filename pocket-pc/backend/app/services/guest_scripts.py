"""Loads the PowerShell guest scripts from windows-agent/ (copied into the image in Docker)."""
from __future__ import annotations

import base64
from functools import lru_cache
from pathlib import Path

from app.core.config import get_settings

BOOTSTRAP_VERSION = 1  # bump when bootstrap.ps1 changes so existing VMs re-run it


def _dir() -> Path:
    configured = get_settings().guest_scripts_dir
    return Path(configured) if configured else Path(__file__).resolve().parents[3] / "windows-agent"


@lru_cache
def load(name: str) -> str:
    return (_dir() / name).read_text(encoding="utf-8")


def agent_script_b64() -> str:
    return base64.b64encode(load("agent.ps1").encode("utf-8")).decode()
