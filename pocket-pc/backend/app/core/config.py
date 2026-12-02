"""Application settings loaded from environment variables (never from source)."""
from __future__ import annotations

from functools import lru_cache
from typing import Literal

from pydantic import Field, model_validator
from pydantic_settings import BaseSettings, SettingsConfigDict


class Settings(BaseSettings):
    model_config = SettingsConfigDict(env_file=".env", env_file_encoding="utf-8", extra="ignore")

    app_name: str = "Pocket PC API"
    environment: Literal["development", "test", "staging", "production"] = "development"
    debug: bool = False

    database_url: str = "postgresql+asyncpg://pocketpc:pocketpc@localhost:5432/pocketpc"
    redis_url: str = "redis://localhost:6379/0"

    # JWT
    jwt_secret: str = Field(default="", description="HS256 signing secret, >= 32 bytes")
    jwt_algorithm: Literal["HS256"] = "HS256"
    jwt_issuer: str = "pocket-pc"
    access_token_ttl_seconds: int = 15 * 60
    refresh_token_ttl_seconds: int = 30 * 24 * 3600

    # Fernet key(s) for encrypting provider credentials; comma separated, first is primary.
    credentials_encryption_keys: str = ""

    # Rate limits ("<count>/<seconds>")
    rate_limit_auth: str = "10/60"
    rate_limit_default: str = "120/60"

    cors_origins: str = ""

    # Cloud
    cloud_provider: Literal["dev", "azure", "static"] = "dev"
    licensing_acknowledged: bool = False
    # Development provider (never in production)
    dev_provider_delay_seconds: float = 8.0
    dev_rdp_host: str = ""
    # Only for the dev provider pointed at an RDP host you own (e.g. a local test VM)
    dev_rdp_username: str = ""
    dev_rdp_password: str = ""
    # Remote desktop gateway
    guacd_host: str = "localhost"
    guacd_port: int = 4822
    rdp_security: str = "nla"  # Windows: nla. ("any" for non-Windows test hosts)
    desktop_token_ttl_seconds: int = 60
    # Per-user "Pocket PC Files" storage, shared with guacd for RDP drive redirection
    files_root: str = "./data/files"
    # Shared secret in the Pub/Sub push URL for Google Play real-time developer notifications (>= 24 chars)
    play_rtdn_secret: str = ""
    # Outgoing email (password reset). Without SMTP, non-production logs the email instead of sending it.
    smtp_host: str = ""
    smtp_port: int = 587
    smtp_username: str = ""
    smtp_password: str = ""
    smtp_from: str = "Pocket PC <no-reply@example.com>"
    smtp_starttls: bool = True
    # Orchestration
    rdp_port: int = 3389
    # Probe RDP over TCP from the worker (worker must sit on the gateway network / VNet)
    rdp_probe_enabled: bool = True
    power_poll_seconds: float = 5.0
    windows_admin_username: str = "pocketpc"
    # CIDR of the RDP gateway (guacd) subnet; the only source allowed to reach 3389 on user VMs
    gateway_cidr: str = "10.20.1.0/24"
    # Directory containing the Windows guest scripts (windows-agent/)
    guest_scripts_dir: str = ""
    # Public base URL the Windows agent uses to reach the API (must be reachable from the VNet)
    agent_api_base_url: str = ""
    # Azure fallback configuration (preferred: encrypted credential via admin panel)
    azure_tenant_id: str = ""
    azure_client_id: str = ""
    azure_client_secret: str = ""
    azure_subscription_id: str = ""
    azure_resource_group: str = ""
    azure_region: str = ""
    azure_subnet_id: str = ""
    azure_image: str = "MicrosoftWindowsServer:WindowsServer:2022-datacenter-azure-edition:latest"
    # Static Windows host (manually installed VPS). Preferred: register it in the admin panel (encrypted at rest).
    static_host_host: str = ""
    static_host_port: int = 3389
    static_host_username: str = ""
    static_host_password: str = ""
    static_host_label: str = "Windows Server 2025"
    static_host_owner_emails: str = ""  # comma separated; empty = anyone (only safe for single-user testing)
    static_host_vcpus: int = 0
    static_host_ram_mb: int = 0
    static_host_storage_gb: int = 0
    static_host_monthly_cost_usd: float = 0.0

    # Number of reverse proxies (nginx) in front of the API whose X-Forwarded-For we trust
    trusted_proxy_count: int = 0

    # Optional: serve the admin SPA from the API in development
    admin_panel_dir: str = ""

    @model_validator(mode="after")
    def _validate(self) -> "Settings":
        if len(self.jwt_secret.encode()) < 32:
            raise ValueError("JWT_SECRET must be set and at least 32 bytes long")
        if not self.credentials_encryption_keys:
            raise ValueError("CREDENTIALS_ENCRYPTION_KEYS must be set (Fernet key)")
        if self.environment == "production":
            if self.cloud_provider == "dev":
                raise ValueError("The development cloud provider is forbidden in production")
            if self.debug:
                raise ValueError("DEBUG must be false in production")
        return self

    @property
    def cors_origin_list(self) -> list[str]:
        return [o.strip() for o in self.cors_origins.split(",") if o.strip()]


@lru_cache
def get_settings() -> Settings:
    return Settings()
