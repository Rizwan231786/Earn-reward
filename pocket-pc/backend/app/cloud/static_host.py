"""Static Windows host provider — a manually installed Windows Server (e.g. a VPS) without a provisioning API.

What it does:
  * "create"/"start" = verify that Remote Desktop on the host really answers (TCP probe of the RDP port);
    nothing is created and no fake machine is reported.
  * "stop" = end the Pocket PC session (the VPS itself keeps running; there is no API to power it off).
  * "restart" = reconnect (no API to reboot the VPS).
  * "delete" never touches the VPS.
  * RDP credentials of a pre-created Windows account are held server-side (Fernet-encrypted DB row or environment
    variables) and are only ever given to guacd — never to the phone.

One Windows account on one machine is one desktop, so the host can be reserved for specific users (`owner_emails`).
Everyone else sees START PC as unavailable instead of sharing someone's desktop.
"""
from __future__ import annotations

import asyncio
import json
from decimal import Decimal

from app.cloud.base import CloudProvider, CommandResult, InstanceRef, InstanceSpec, PowerState, ProviderError, TransientProviderError
from app.core.rate_limit import get_redis


async def tcp_probe(host: str, port: int, timeout: float = 5.0) -> bool:
    try:
        _, writer = await asyncio.wait_for(asyncio.open_connection(host, port), timeout)
        writer.close()
        await writer.wait_closed()
        return True
    except (OSError, asyncio.TimeoutError):
        return False


class StaticHostProvider(CloudProvider):
    name = "static"
    is_simulated = False
    supports_guest_commands = False

    def __init__(self, *, host: str, port: int, username: str, password: str, label: str = "Windows Server",
                 region: str = "vps", owner_emails: list[str] | None = None, vcpus: int | None = None,
                 ram_mb: int | None = None, storage_gb: int | None = None, monthly_cost_usd: float | None = None):
        if not host or not username or not password:
            raise ProviderError("Static host configuration incomplete: host, username and password are required")
        self.host, self.port = host, int(port)
        self._username, self._password = username, password
        self.label = label
        self.default_region = region
        self.owner_emails = {e.strip().lower() for e in (owner_emails or []) if e.strip()}
        self.fixed_size_label = f"static:{host}"
        specs = {k: v for k, v in (("vcpus", vcpus), ("ram_mb", ram_mb), ("storage_gb", storage_gb)) if v}
        self.fixed_specs = specs or None
        self.hourly = Decimal(str(monthly_cost_usd)) / Decimal(730) if monthly_cost_usd else None

    def __repr__(self) -> str:  # never print credentials
        return f"StaticHostProvider({self.host}:{self.port})"

    def fixed_credentials(self) -> tuple[str, str]:
        return self._username, self._password

    def can_serve(self, user_email: str) -> bool:
        return not self.owner_emails or user_email.lower() in self.owner_emails

    # -- session power flag (the VPS itself is never powered off) ------------------------------------------------
    @staticmethod
    def _key(ref: InstanceRef) -> str:
        return f"static:{ref.resource_id}"

    async def _set(self, ref: InstanceRef, state: str) -> None:
        await get_redis().set(self._key(ref), json.dumps({"state": state}))

    async def create_instance(self, spec: InstanceSpec) -> InstanceRef:
        if not await tcp_probe(self.host, self.port):
            raise TransientProviderError(f"The Windows host is not answering on its Remote Desktop port ({self.port})")
        ref = InstanceRef(resource_id=f"static:{self.host}:{self.port}:{spec.name}", private_ip=self.host, os_image=self.label)
        await self._set(ref, "running")
        return ref

    async def start_instance(self, ref: InstanceRef) -> None:
        await self._set(ref, "running")

    async def stop_instance(self, ref: InstanceRef) -> None:
        await self._set(ref, "stopped")

    async def restart_instance(self, ref: InstanceRef) -> None:
        await self._set(ref, "running")  # no reboot API: a restart reconnects to the running host

    async def delete_instance(self, ref: InstanceRef, *, keep_data_disk: bool = True) -> None:
        await get_redis().delete(self._key(ref))  # the VPS itself is never deleted by Pocket PC

    async def get_power_state(self, ref: InstanceRef) -> PowerState:
        raw = await get_redis().get(self._key(ref))
        state = json.loads(raw)["state"] if raw else "stopped"
        if state == "stopped":
            return PowerState.stopped
        return PowerState.running if await tcp_probe(self.host, self.port) else PowerState.starting

    async def get_private_ip(self, ref: InstanceRef) -> str | None:
        return self.host

    async def run_command(self, ref: InstanceRef, script: str, *, protected_params: dict[str, str] | None = None,
                          timeout_s: int = 300) -> CommandResult:
        raise ProviderError("This host has no management API; guest commands are not supported")

    async def estimate_hourly_cost(self, size: str, region: str) -> Decimal | None:
        return self.hourly.quantize(Decimal("0.0001")) if self.hourly is not None else None
