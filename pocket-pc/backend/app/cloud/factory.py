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


async def static_host_provider(db: AsyncSession):
    from app.cloud.static_host import StaticHostProvider

    s = get_settings()
    cred = (await db.execute(select(ProviderCredential).where(ProviderCredential.provider == "static_host",
                                                              ProviderCredential.is_active.is_(True)))).scalar_one_or_none()
    if cred is not None:
        sec, c = crypto.decrypt_json(cred.encrypted_payload), (cred.config or {})
        owners = c.get("owner_emails") or []
        if isinstance(owners, str):
            owners = owners.split(",")
        return StaticHostProvider(host=c.get("host", ""), port=int(c.get("port") or 3389), username=sec.get("username", ""),
                                  password=sec.get("password", ""), label=c.get("label") or "Windows Server",
                                  region=c.get("region") or "vps", owner_emails=owners, vcpus=c.get("vcpus"),
                                  ram_mb=c.get("ram_mb"), storage_gb=c.get("storage_gb"),
                                  monthly_cost_usd=c.get("monthly_cost_usd"))
    if s.static_host_host and s.static_host_password:
        return StaticHostProvider(host=s.static_host_host, port=s.static_host_port, username=s.static_host_username,
                                  password=s.static_host_password, label=s.static_host_label,
                                  owner_emails=s.static_host_owner_emails.split(","), vcpus=s.static_host_vcpus or None,
                                  ram_mb=s.static_host_ram_mb or None, storage_gb=s.static_host_storage_gb or None,
                                  monthly_cost_usd=s.static_host_monthly_cost_usd or None)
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
    if s.cloud_provider == "static":
        try:
            return await static_host_provider(db)
        except ProviderError:
            return None
    return None


async def provider_configured(db: AsyncSession) -> bool:
    return await provider_serves(db, None)


async def provider_serves(db: AsyncSession, user_email: str | None) -> bool:
    """A provider is configured and (if a user is given) may serve that user."""
    p = await get_provider(db)
    if p is None:
        return False
    try:
        return user_email is None or p.can_serve(user_email)
    finally:
        if p is not _override:
            await p.close()
