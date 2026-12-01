"""Microsoft Azure provider (Azure Resource Manager REST API).

Creates, per user:
  * a NIC in an existing private subnet (NO public IP — RDP is only reachable from the gateway subnet),
  * a Windows Server (license-included) VM with a managed OS disk,
  * a managed data disk (`deleteOption: Detach`) that holds the user's persistent files.

Stopping uses `deallocate`, so compute billing stops while disks persist.
Guest scripts run through *managed* Run Command with `protectedParameters`, so secrets such as the
per-session Windows password are never stored in the run command resource or logged.

Required RBAC for the service principal, scoped to one resource group (see docs/AZURE_SETUP.md):
  Microsoft.Compute/virtualMachines/*, Microsoft.Compute/disks/*, Microsoft.Network/networkInterfaces/*,
  Microsoft.Network/virtualNetworks/subnets/join/action (on the subnet), Microsoft.Resources/subscriptions/resourceGroups/read
"""
from __future__ import annotations

import asyncio
import random
import time
import uuid
from dataclasses import dataclass
from decimal import Decimal
from typing import Any

import httpx

from app.cloud.base import (
    CapacityError,
    CloudProvider,
    CommandResult,
    InstanceRef,
    InstanceSpec,
    PowerState,
    ProviderError,
    TransientProviderError,
)

ARM = "https://management.azure.com"
LOGIN = "https://login.microsoftonline.com"
PRICES = "https://prices.azure.com/api/retail/prices"
COMPUTE_API = "2024-07-01"
NETWORK_API = "2024-05-01"
RG_API = "2021-04-01"

CAPACITY_CODES = {"SkuNotAvailable", "AllocationFailed", "ZonalAllocationFailed", "OverconstrainedAllocationRequest",
                  "OverconstrainedZonalAllocationRequest", "QuotaExceeded", "OperationNotAllowed"}
_price_cache: dict[tuple[str, str], tuple[float, Decimal | None]] = {}


@dataclass(frozen=True)
class AzureConfig:
    tenant_id: str
    client_id: str
    client_secret: str
    subscription_id: str
    resource_group: str
    region: str
    subnet_id: str
    image: str = "MicrosoftWindowsServer:WindowsServer:2022-datacenter-azure-edition:latest"
    os_disk_type: str = "StandardSSD_LRS"
    data_disk_type: str = "StandardSSD_LRS"

    def __post_init__(self) -> None:
        missing = [k for k in ("tenant_id", "client_id", "client_secret", "subscription_id", "resource_group",
                               "region", "subnet_id") if not getattr(self, k)]
        if missing:
            raise ProviderError(f"Azure configuration incomplete: missing {', '.join(missing)}")
        if len(self.image.split(":")) != 4:
            raise ProviderError("Azure image must be publisher:offer:sku:version")

    def __repr__(self) -> str:  # never print the secret
        return f"AzureConfig(subscription={self.subscription_id}, rg={self.resource_group}, region={self.region})"


class AzureProvider(CloudProvider):
    name = "azure"
    is_simulated = False

    def __init__(self, cfg: AzureConfig, *, client: httpx.AsyncClient | None = None, poll_interval: float = 5.0,
                 max_retries: int = 4):
        self.cfg = cfg
        self.default_region = cfg.region
        self._http = client or httpx.AsyncClient(timeout=httpx.Timeout(60.0, connect=15.0))
        self._token: str | None = None
        self._token_exp = 0.0
        self.poll_interval = poll_interval
        self.max_retries = max_retries

    async def close(self) -> None:
        await self._http.aclose()

    # ------------------------------------------------------------------ plumbing

    @property
    def _rg_url(self) -> str:
        return f"{ARM}/subscriptions/{self.cfg.subscription_id}/resourceGroups/{self.cfg.resource_group}"

    def _vm_url(self, name: str) -> str:
        return f"{self._rg_url}/providers/Microsoft.Compute/virtualMachines/{name}"

    def _nic_url(self, name: str) -> str:
        return f"{self._rg_url}/providers/Microsoft.Network/networkInterfaces/{name}-nic"

    def _disk_url(self, name: str) -> str:
        return f"{self._rg_url}/providers/Microsoft.Compute/disks/{name}"

    @staticmethod
    def _name_from_id(resource_id: str) -> str:
        return resource_id.rstrip("/").split("/")[-1]

    async def _get_token(self) -> str:
        if self._token and time.time() < self._token_exp - 60:
            return self._token
        r = await self._http.post(
            f"{LOGIN}/{self.cfg.tenant_id}/oauth2/v2.0/token",
            data={"grant_type": "client_credentials", "client_id": self.cfg.client_id,
                  "client_secret": self.cfg.client_secret, "scope": f"{ARM}/.default"},
        )
        if r.status_code != 200:
            # Error body from AAD contains no secrets, but keep only the code.
            code = (r.json().get("error") if r.headers.get("content-type", "").startswith("application/json") else None)
            raise ProviderError(f"Azure authentication failed ({r.status_code} {code or ''})".strip())
        body = r.json()
        self._token = body["access_token"]
        self._token_exp = time.time() + int(body.get("expires_in", 3600))
        return self._token

    async def _request(self, method: str, url: str, *, api_version: str | None = None, json: Any = None,
                       params: dict | None = None, ok: tuple[int, ...] = (200, 201, 202, 204),
                       allow_404: bool = False) -> httpx.Response:
        params = dict(params or {})
        if api_version:
            params["api-version"] = api_version
        for attempt in range(self.max_retries + 1):
            headers = {"Authorization": f"Bearer {await self._get_token()}"}
            try:
                # Pass params only when we have some: httpx would otherwise replace the query string of
                # ARM-provided polling URLs (which already carry api-version).
                r = await self._http.request(method, url, params=params or None, json=json, headers=headers)
            except httpx.TransportError as e:
                if attempt == self.max_retries:
                    raise TransientProviderError(f"Azure unreachable: {type(e).__name__}") from e
                await asyncio.sleep(self._backoff(attempt))
                continue
            if r.status_code in ok or (allow_404 and r.status_code == 404):
                return r
            if r.status_code == 401 and attempt == 0:
                self._token = None  # token revoked/expired early: refresh once
                continue
            if r.status_code in (429, 500, 502, 503, 504) or (r.status_code == 409 and self._is_retryable_conflict(r)):
                if attempt == self.max_retries:
                    raise TransientProviderError(f"Azure {method} failed after retries ({r.status_code})")
                await asyncio.sleep(self._retry_after(r, attempt))
                continue
            raise self._error(r)
        raise TransientProviderError("Azure request retries exhausted")

    @staticmethod
    def _is_retryable_conflict(r: httpx.Response) -> bool:
        try:
            code = r.json().get("error", {}).get("code", "")
        except Exception:  # noqa: BLE001
            return False
        return code in ("Conflict", "RetryableError", "AnotherOperationInProgress", "OperationPreempted")

    def _backoff(self, attempt: int) -> float:
        return min(30.0, self.poll_interval * (2 ** attempt)) * (0.5 + random.random() / 2)

    def _retry_after(self, r: httpx.Response, attempt: int) -> float:
        ra = r.headers.get("retry-after")
        if ra and ra.isdigit():
            return min(60.0, float(ra))
        return self._backoff(attempt)

    @staticmethod
    def _error(r: httpx.Response) -> ProviderError:
        try:
            err = r.json().get("error", {})
        except Exception:  # noqa: BLE001
            err = {}
        code, msg = err.get("code", f"HTTP{r.status_code}"), err.get("message", "")
        text = f"Azure {code}: {msg}"[:480]
        if code in CAPACITY_CODES:
            return CapacityError(text)
        return ProviderError(text)

    async def _wait_lro(self, r: httpx.Response, timeout_s: float = 1800) -> dict | None:
        """Follow an ARM long-running operation to completion."""
        if r.status_code not in (201, 202):
            return r.json() if r.content else None
        async_url = r.headers.get("azure-asyncoperation")
        location = r.headers.get("location")
        if not async_url and not location:
            return r.json() if r.content else None
        deadline = time.monotonic() + timeout_s
        while time.monotonic() < deadline:
            await asyncio.sleep(self._retry_after(r, 0) if r.headers.get("retry-after") else self.poll_interval)
            if async_url:
                r = await self._request("GET", async_url)
                body = r.json()
                status = body.get("status")
                if status == "Succeeded":
                    return body
                if status in ("Failed", "Canceled"):
                    err = body.get("error", {})
                    code = err.get("code", status)
                    text = f"Azure operation {status}: {code} {err.get('message', '')}"[:480]
                    raise CapacityError(text) if code in CAPACITY_CODES else ProviderError(text)
            else:
                r = await self._request("GET", location, ok=(200, 201, 202, 204))
                if r.status_code != 202:
                    return r.json() if r.content else None
        raise TransientProviderError("Azure operation timed out")

    # ------------------------------------------------------------------ operations

    async def validate(self) -> None:
        """Checks credentials and resource-group access. Raises ProviderError on failure."""
        await self._request("GET", self._rg_url, api_version=RG_API, ok=(200,))
        await self._request("GET", f"{ARM}{self.cfg.subnet_id}", api_version=NETWORK_API, ok=(200,))

    async def create_instance(self, spec: InstanceSpec) -> InstanceRef:
        existing = await self._request("GET", self._vm_url(spec.name), api_version=COMPUTE_API, allow_404=True)
        if existing.status_code == 200:
            return await self._ref_from_vm(existing.json(), spec.name)

        tags = {"app": "pocket-pc", **spec.tags}
        nic = await self._request("PUT", self._nic_url(spec.name), api_version=NETWORK_API, json={
            "location": spec.region,
            "tags": tags,
            "properties": {
                "ipConfigurations": [{
                    "name": "ipconfig1",
                    "properties": {"subnet": {"id": self.cfg.subnet_id}, "privateIPAllocationMethod": "Dynamic"},
                }],
                # Explicitly no publicIPAddress: the VM is private-only.
            },
        })
        nic_body = await self._wait_lro(nic) or {}
        nic_id = nic_body.get("id") or nic.json().get("id") or self._nic_url(spec.name).replace(ARM, "")

        publisher, offer, sku, version = self.cfg.image.split(":")
        vm = await self._request("PUT", self._vm_url(spec.name), api_version=COMPUTE_API, json={
            "location": spec.region,
            "tags": tags,
            "properties": {
                "hardwareProfile": {"vmSize": spec.size},
                "storageProfile": {
                    "imageReference": {"publisher": publisher, "offer": offer, "sku": sku, "version": version},
                    "osDisk": {"name": f"{spec.name}-os", "createOption": "FromImage", "deleteOption": "Delete",
                               "managedDisk": {"storageAccountType": self.cfg.os_disk_type}},
                    "dataDisks": [{"lun": 0, "name": f"{spec.name}-data", "createOption": "Empty",
                                   "diskSizeGB": spec.storage_gb, "deleteOption": "Detach",
                                   "managedDisk": {"storageAccountType": self.cfg.data_disk_type}}],
                },
                "osProfile": {
                    "computerName": spec.name[:15],
                    "adminUsername": spec.admin_username,
                    "adminPassword": spec.admin_password,
                    "windowsConfiguration": {"enableAutomaticUpdates": True, "provisionVMAgent": True, "timeZone": "UTC"},
                },
                "networkProfile": {"networkInterfaces": [{"id": nic_id, "properties": {"primary": True, "deleteOption": "Delete"}}]},
                "diagnosticsProfile": {"bootDiagnostics": {"enabled": True}},
            },
        })
        await self._wait_lro(vm)
        final = await self._request("GET", self._vm_url(spec.name), api_version=COMPUTE_API, ok=(200,))
        return await self._ref_from_vm(final.json(), spec.name)

    async def _ref_from_vm(self, vm: dict, name: str) -> InstanceRef:
        props = vm.get("properties", {})
        data = (props.get("storageProfile", {}).get("dataDisks") or [{}])[0]
        data_id = (data.get("managedDisk") or {}).get("id") or self._disk_url(f"{name}-data").replace(ARM, "")
        img = props.get("storageProfile", {}).get("imageReference", {})
        os_image = ":".join(str(img.get(k, "")) for k in ("publisher", "offer", "sku", "exactVersion")) if img else self.cfg.image
        vm_id = vm.get("id") or self._vm_url(name).replace(ARM, "")
        ip = await self.get_private_ip(InstanceRef(resource_id=vm_id))
        return InstanceRef(resource_id=vm_id, data_disk_id=data_id, private_ip=ip, os_image=os_image)

    async def _vm_action(self, ref: InstanceRef, action: str) -> None:
        url = f"{ARM}{ref.resource_id}/{action}"
        r = await self._request("POST", url, api_version=COMPUTE_API)
        await self._wait_lro(r)

    async def start_instance(self, ref: InstanceRef) -> None:
        await self._vm_action(ref, "start")

    async def stop_instance(self, ref: InstanceRef) -> None:
        await self._vm_action(ref, "deallocate")

    async def restart_instance(self, ref: InstanceRef) -> None:
        await self._vm_action(ref, "restart")

    async def delete_instance(self, ref: InstanceRef, *, keep_data_disk: bool = True) -> None:
        name = self._name_from_id(ref.resource_id)
        r = await self._request("DELETE", f"{ARM}{ref.resource_id}", api_version=COMPUTE_API, allow_404=True)
        if r.status_code != 404:
            await self._wait_lro(r)
        r = await self._request("DELETE", self._nic_url(name), api_version=NETWORK_API, allow_404=True)
        if r.status_code != 404:
            await self._wait_lro(r)
        if not keep_data_disk and ref.data_disk_id:
            r = await self._request("DELETE", f"{ARM}{ref.data_disk_id}", api_version=COMPUTE_API, allow_404=True)
            if r.status_code != 404:
                await self._wait_lro(r)

    async def get_power_state(self, ref: InstanceRef) -> PowerState:
        r = await self._request("GET", f"{ARM}{ref.resource_id}/instanceView", api_version=COMPUTE_API, allow_404=True)
        if r.status_code == 404:
            return PowerState.missing
        codes = [s.get("code", "") for s in r.json().get("statuses", [])]
        power = next((c.split("/", 1)[1] for c in codes if c.startswith("PowerState/")), None)
        return {
            "running": PowerState.running, "starting": PowerState.starting,
            "stopping": PowerState.stopping, "deallocating": PowerState.stopping,
            "stopped": PowerState.stopped, "deallocated": PowerState.stopped,
        }.get(power or "", PowerState.unknown)

    async def get_private_ip(self, ref: InstanceRef) -> str | None:
        name = self._name_from_id(ref.resource_id)
        r = await self._request("GET", self._nic_url(name), api_version=NETWORK_API, allow_404=True)
        if r.status_code == 404:
            return None
        cfgs = r.json().get("properties", {}).get("ipConfigurations", [])
        return cfgs[0].get("properties", {}).get("privateIPAddress") if cfgs else None

    async def run_command(self, ref: InstanceRef, script: str, *, protected_params: dict[str, str] | None = None,
                          timeout_s: int = 300) -> CommandResult:
        cmd_url = f"{ARM}{ref.resource_id}/runCommands/ppc-{uuid.uuid4().hex[:12]}"
        body = {
            "location": self.default_region,
            "properties": {
                "source": {"script": script},
                "protectedParameters": [{"name": k, "value": v} for k, v in (protected_params or {}).items()],
                "asyncExecution": False,
                "timeoutInSeconds": timeout_s,
                "treatFailureAsDeploymentFailure": False,
            },
        }
        try:
            r = await self._request("PUT", cmd_url, api_version=COMPUTE_API, json=body)
            await self._wait_lro(r, timeout_s=timeout_s + 120)
            r = await self._request("GET", cmd_url, api_version=COMPUTE_API, params={"$expand": "instanceView"}, ok=(200,))
            view = r.json().get("properties", {}).get("instanceView", {})
            if view.get("executionState") not in ("Succeeded", "Failed"):
                raise TransientProviderError(f"Run command ended in state {view.get('executionState')}")
            return CommandResult(int(view.get("exitCode", 1)), view.get("output") or "", view.get("error") or "")
        finally:
            # Best-effort cleanup of the run command resource.
            try:
                await self._request("DELETE", cmd_url, api_version=COMPUTE_API, allow_404=True)
            except ProviderError:
                pass

    async def estimate_hourly_cost(self, size: str, region: str) -> Decimal | None:
        """Pay-as-you-go Windows price from the public Azure Retail Prices API (cached 24 h)."""
        key = (size, region)
        hit = _price_cache.get(key)
        if hit and time.time() - hit[0] < 86400:
            return hit[1]
        flt = (f"serviceName eq 'Virtual Machines' and armRegionName eq '{region}' and armSkuName eq '{size}' "
               "and priceType eq 'Consumption'")
        try:
            r = await self._http.get(PRICES, params={"$filter": flt})
            items = r.json().get("Items", []) if r.status_code == 200 else []
        except (httpx.HTTPError, ValueError):
            return None
        price = None
        for it in items:
            name = f"{it.get('productName', '')} {it.get('skuName', '')}"
            if "Windows" in name and "Spot" not in name and "Low Priority" not in name and it.get("unitOfMeasure") == "1 Hour":
                price = Decimal(str(it["retailPrice"]))
                break
        _price_cache[key] = (time.time(), price)
        return price
