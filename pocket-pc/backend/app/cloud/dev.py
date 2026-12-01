"""DEVELOPMENT provider — explicitly NOT a Windows machine.

It exists so the orchestration state machine, metering, quotas and app UI can be exercised without
cloud spend. Every instance it creates is persisted with `is_simulated = True` and an OS label that
says so; the API exposes that flag and the app shows a red "not a real Windows PC" banner.
It is refused when ENVIRONMENT=production (see Settings validation and `factory.py`).

If DEV_RDP_HOST is set (an RDP host you own, e.g. a local Windows VM), it is returned as the
instance's private IP so Phase 4 streaming can be tested end-to-end against a real desktop.
"""
from __future__ import annotations

import json
import time

from app.cloud.base import CloudProvider, CommandResult, InstanceRef, InstanceSpec, PowerState, ProviderError
from app.core.config import get_settings
from app.core.rate_limit import get_redis

DEV_OS_LABEL = "DEV-SIMULATED (not a Windows PC)"


class DevProvider(CloudProvider):
    name = "dev"
    is_simulated = True
    default_region = "dev-local"

    def __init__(self, transition_seconds: float | None = None):
        s = get_settings()
        if s.environment == "production":
            raise ProviderError("The development provider cannot run in production")
        self.delay = s.dev_provider_delay_seconds if transition_seconds is None else transition_seconds
        self.rdp_host = s.dev_rdp_host or None

    @staticmethod
    def _key(resource_id: str) -> str:
        return f"devprov:{resource_id}"

    async def _get(self, ref: InstanceRef) -> dict | None:
        raw = await get_redis().get(self._key(ref.resource_id))
        return json.loads(raw) if raw else None

    async def _put(self, resource_id: str, data: dict) -> None:
        await get_redis().set(self._key(resource_id), json.dumps(data))

    async def _transition(self, ref: InstanceRef, target: str, via: str) -> None:
        d = await self._get(ref)
        if d is None:
            raise ProviderError("instance not found")
        d.update(state=via, target=target, until=time.time() + self.delay)
        await self._put(ref.resource_id, d)

    async def create_instance(self, spec: InstanceSpec) -> InstanceRef:
        rid = f"dev/{spec.name}"
        if await get_redis().get(self._key(rid)) is None:
            await self._put(rid, {"state": "starting", "target": "running", "until": time.time() + self.delay,
                                  "size": spec.size, "storage_gb": spec.storage_gb, "user": spec.admin_username})
        return InstanceRef(resource_id=rid, data_disk_id=f"{rid}/data", private_ip=self.rdp_host, os_image=DEV_OS_LABEL)

    async def start_instance(self, ref: InstanceRef) -> None:
        await self._transition(ref, "running", "starting")

    async def stop_instance(self, ref: InstanceRef) -> None:
        await self._transition(ref, "stopped", "stopping")

    async def restart_instance(self, ref: InstanceRef) -> None:
        await self._transition(ref, "running", "starting")

    async def delete_instance(self, ref: InstanceRef, *, keep_data_disk: bool = True) -> None:
        await get_redis().delete(self._key(ref.resource_id))

    async def get_power_state(self, ref: InstanceRef) -> PowerState:
        d = await self._get(ref)
        if d is None:
            return PowerState.missing
        if d.get("target") and time.time() >= d.get("until", 0):
            d["state"] = d.pop("target")
            await self._put(ref.resource_id, d)
        return PowerState(d["state"])

    def fixed_credentials(self) -> tuple[str, str] | None:
        """When pointed at a real RDP host you own, use its configured account instead of rotating a password."""
        s = get_settings()
        if self.rdp_host and s.dev_rdp_username and s.dev_rdp_password:
            return s.dev_rdp_username, s.dev_rdp_password
        return None

    async def get_private_ip(self, ref: InstanceRef) -> str | None:
        return self.rdp_host

    async def run_command(self, ref: InstanceRef, script: str, *, protected_params: dict[str, str] | None = None,
                          timeout_s: int = 300) -> CommandResult:
        if await self.get_power_state(ref) != PowerState.running:
            raise ProviderError("VM is not running")
        # Nothing is executed. The output says so, and readiness markers are emitted so the
        # orchestrator's parsing path is exercised.
        return CommandResult(0, "POCKETPC_SIMULATED (no script was executed)\n"
                                "POCKETPC_READY TermService=Running Port3389=Listening\n"
                                "POCKETPC_BOOTSTRAP_OK\nPOCKETPC_PASSWORD_OK\n")
