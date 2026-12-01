"""Cloud provider registry.

Phase 2: no provider adapters are registered yet, so `get_provider()` returns None and
the API reports START PC as unavailable ("provider_not_configured"). Phase 3 registers the
development provider and the Azure adapter here.
"""
from __future__ import annotations

from typing import Any

_PROVIDERS: dict[str, Any] = {}


def register(name: str, provider: Any) -> None:
    _PROVIDERS[name] = provider


def unregister(name: str) -> None:
    _PROVIDERS.pop(name, None)


def get_provider(name: str) -> Any | None:
    return _PROVIDERS.get(name)
