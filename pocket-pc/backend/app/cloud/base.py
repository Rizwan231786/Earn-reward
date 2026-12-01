"""Provider-independent cloud interface used by the orchestrator.

A provider manages exactly one kind of thing: a per-user Windows VM with a persistent data disk,
reachable only on a private network. Implementations must be idempotent where noted, because
orchestration steps are retried.
"""
from __future__ import annotations

import abc
import enum
from dataclasses import dataclass, field
from decimal import Decimal


class PowerState(str, enum.Enum):
    starting = "starting"
    running = "running"
    stopping = "stopping"
    stopped = "stopped"  # deallocated / not billing for compute
    unknown = "unknown"
    missing = "missing"  # resource no longer exists


class ProviderError(Exception):
    """Permanent failure: retrying the same call will not help."""


class TransientProviderError(ProviderError):
    """Throttling, timeouts, 5xx — safe to retry with backoff."""


class CapacityError(ProviderError):
    """The provider has no capacity for this size/region right now."""


@dataclass(frozen=True)
class InstanceSpec:
    name: str  # unique, provider-safe resource name, e.g. "ppc-3f2a9c1b7d4e"
    region: str
    size: str
    storage_gb: int
    admin_username: str
    admin_password: str
    tags: dict[str, str] = field(default_factory=dict)


@dataclass(frozen=True)
class InstanceRef:
    resource_id: str
    data_disk_id: str | None = None
    private_ip: str | None = None
    os_image: str = ""


@dataclass(frozen=True)
class CommandResult:
    exit_code: int
    stdout: str
    stderr: str = ""

    @property
    def ok(self) -> bool:
        return self.exit_code == 0


class CloudProvider(abc.ABC):
    name: str
    is_simulated: bool = False
    default_region: str = ""

    @abc.abstractmethod
    async def create_instance(self, spec: InstanceSpec) -> InstanceRef:
        """Create VM + private NIC + data disk and start it. Idempotent on spec.name."""

    @abc.abstractmethod
    async def start_instance(self, ref: InstanceRef) -> None: ...

    @abc.abstractmethod
    async def stop_instance(self, ref: InstanceRef) -> None:
        """Stop and release compute (deallocate). Disks persist."""

    @abc.abstractmethod
    async def restart_instance(self, ref: InstanceRef) -> None: ...

    @abc.abstractmethod
    async def delete_instance(self, ref: InstanceRef, *, keep_data_disk: bool = True) -> None:
        """Delete VM and NIC. Must tolerate partially created resources."""

    @abc.abstractmethod
    async def get_power_state(self, ref: InstanceRef) -> PowerState: ...

    @abc.abstractmethod
    async def get_private_ip(self, ref: InstanceRef) -> str | None: ...

    @abc.abstractmethod
    async def run_command(self, ref: InstanceRef, script: str, *, protected_params: dict[str, str] | None = None,
                          timeout_s: int = 300) -> CommandResult:
        """Run a PowerShell script inside the guest. `protected_params` must never be logged or persisted."""

    async def estimate_hourly_cost(self, size: str, region: str) -> Decimal | None:
        return None

    async def close(self) -> None:
        return None
