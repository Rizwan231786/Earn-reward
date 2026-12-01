"""Resolves the configured cloud provider.

* `dev`   — the labelled development provider; refused in production.
* `azure` — built from the active, Fernet-encrypted `provider_credentials` row (admin panel),
            falling back to AZURE_* environment variables.
"""
from __future__ import annotations

from sqlalchemy import select
from sqlalchemy.ext.asyncio import AsyncSession

from app.cloud.base import CloudProvider, ProviderError
from app.core import crypto
from app.core.config import get_settings
from app.models import ProviderCredential

_override: CloudProvider | None = None


def set_override(provider: CloudProvider | None) -> None:
    """Test hook: force a specific provider instance."""
    global _override
    _override = provider


async def azure_config(db: AsyncSession):
    from app.cloud.azure import AzureConfig

    s = get_settings()
    cred = (await db.execute(select(ProviderCredential).where(ProviderCredential.provider == "azure",
                                                              ProviderCredential.is_active.is_(True)))).scalar_one_or_none()
    if cred is not None:
        sec = crypto.decrypt_json(cred.encrypted_payload)
        c = cred.config or {}
        return AzureConfig(tenant_id=sec.get("tenant_id", ""), client_id=sec.get("client_id", ""),
                           client_secret=sec.get("client_secret", ""), subscription_id=sec.get("subscription_id", ""),
                           resource_group=c.get("resource_group", ""), region=c.get("region", ""),
                           subnet_id=c.get("subnet_id", ""), image=c.get("image") or s.azure_image)
    if s.azure_client_secret:
        return AzureConfig(tenant_id=s.azure_tenant_id, client_id=s.azure_client_id, client_secret=s.azure_client_secret,
                           subscription_id=s.azure_subscription_id, resource_group=s.azure_resource_group,
                           region=s.azure_region, subnet_id=s.azure_subnet_id, image=s.azure_image)
    return None


async def get_provider(db: AsyncSession) -> CloudProvider | None:
    """Return a ready provider, or None if none is configured. Caller must `await provider.close()`."""
    if _override is not None:
        return _override
    s = get_settings()
    if s.cloud_provider == "dev":
        if s.environment == "production":
            return None
        from app.cloud.dev import DevProvider

        return DevProvider()
    if s.cloud_provider == "azure":
        try:
            cfg = await azure_config(db)
        except ProviderError:
            return None
        if cfg is None:
            return None
        from app.cloud.azure import AzureProvider

        return AzureProvider(cfg, poll_interval=s.power_poll_seconds)
    return None


async def provider_configured(db: AsyncSession) -> bool:
    p = await get_provider(db)
    if p is None:
        return False
    if p is not _override:
        await p.close()
    return True
