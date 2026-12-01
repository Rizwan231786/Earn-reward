"""Azure adapter tests against an in-process fake of Azure Resource Manager.

The fake implements the parts of ARM the adapter uses — OAuth client-credentials, PUT/GET/POST/DELETE with
long-running operations (Azure-AsyncOperation and Location polling), instanceView, managed Run Command and
the Retail Prices API — and records every request so we can assert on exact payloads.
"""
from __future__ import annotations

import json
import re

import httpx
import pytest

from app.cloud.azure import AzureConfig, AzureProvider
from app.cloud.base import CapacityError, InstanceSpec, PowerState, ProviderError, TransientProviderError

SUB, RG = "00000000-1111-2222-3333-444444444444", "pocketpc-rg"
SUBNET = f"/subscriptions/{SUB}/resourceGroups/net-rg/providers/Microsoft.Network/virtualNetworks/vnet/subnets/vms"
SECRET = "super-secret-client-value"


def cfg(**kw) -> AzureConfig:
    base = dict(tenant_id="tenant", client_id="client", client_secret=SECRET, subscription_id=SUB,
                resource_group=RG, region="westeurope", subnet_id=SUBNET)
    return AzureConfig(**{**base, **kw})


class FakeArm:
    def __init__(self):
        self.requests: list[httpx.Request] = []
        self.resources: dict[str, dict] = {}
        self.power: dict[str, str] = {}
        self.ops: dict[str, list] = {}  # op id -> remaining statuses
        self.fail_next: list[tuple[int, dict | None, dict]] = []  # (status, body, headers)
        self.token_calls = 0
        self.run_outputs: list[tuple[int, str]] = []

    def _op(self, final="Succeeded", error=None):
        oid = f"op{len(self.ops)}"
        self.ops[oid] = ["InProgress", final]
        self.ops[oid + ":err"] = error
        return {"azure-asyncoperation": f"https://management.azure.com/operations/{oid}", "retry-after": "0"}

    def handler(self, req: httpx.Request) -> httpx.Response:
        self.requests.append(req)
        url, path, m = str(req.url), req.url.path, req.method
        if "login.microsoftonline.com" in url:
            self.token_calls += 1
            form = dict(x.split("=", 1) for x in req.content.decode().split("&"))
            if form.get("client_secret") != SECRET.replace("-", "-"):
                return httpx.Response(401, json={"error": "invalid_client"})
            return httpx.Response(200, json={"access_token": "tok", "expires_in": 3600})
        if "prices.azure.com" in url:
            return httpx.Response(200, json={"Items": [
                {"productName": "Virtual Machines BS Series Windows", "skuName": "B2s Spot", "retailPrice": 0.01, "unitOfMeasure": "1 Hour"},
                {"productName": "Virtual Machines BS Series", "skuName": "B2s", "retailPrice": 0.0416, "unitOfMeasure": "1 Hour"},
                {"productName": "Virtual Machines BS Series Windows", "skuName": "B2s", "retailPrice": 0.0496, "unitOfMeasure": "1 Hour"},
            ]})
        assert req.headers["authorization"] == "Bearer tok"
        assert "api-version" in req.url.params or "/operations/" in path
        if self.fail_next:
            status, body, headers = self.fail_next.pop(0)
            return httpx.Response(status, json=body, headers=headers)

        if path.startswith("/operations/"):
            oid = path.rsplit("/", 1)[1]
            status = self.ops[oid].pop(0)
            body = {"status": status}
            if status == "Failed":
                body["error"] = self.ops[oid + ":err"]
            return httpx.Response(200, json=body)
        if path.startswith("/locations/"):
            return httpx.Response(200)

        if "/runCommands/" in path:
            if m == "PUT":
                body = json.loads(req.content)
                self.resources[path] = body
                return httpx.Response(201, json={"id": path}, headers=self._op())
            if m == "GET":
                code, out = self.run_outputs.pop(0) if self.run_outputs else (0, "OK")
                return httpx.Response(200, json={"properties": {"instanceView": {
                    "executionState": "Succeeded" if code == 0 else "Failed", "exitCode": code, "output": out, "error": ""}}})
            if m == "DELETE":
                self.resources.pop(path, None)
                return httpx.Response(200)

        if path.endswith("/instanceView"):
            vm = path[: -len("/instanceView")]
            if vm not in self.resources:
                return httpx.Response(404, json={"error": {"code": "ResourceNotFound", "message": "nope"}})
            return httpx.Response(200, json={"statuses": [{"code": "ProvisioningState/succeeded"},
                                                          {"code": f"PowerState/{self.power.get(vm, 'running')}"}]})
        for action, state in (("/start", "running"), ("/deallocate", "deallocated"), ("/restart", "running")):
            if m == "POST" and path.endswith(action):
                vm = path[: -len(action)]
                self.power[vm] = state
                return httpx.Response(202, headers={"location": f"https://management.azure.com/locations/x{len(self.requests)}?api-version=2024-07-01", "retry-after": "0"})

        if m == "PUT":
            body = json.loads(req.content)
            self.resources[path] = body
            if "networkInterfaces" in path:
                cfgs = json.loads(json.dumps(body["properties"]["ipConfigurations"]))
                cfgs[0]["properties"]["privateIPAddress"] = "10.20.2.4"
                body = {**body, "id": path, "properties": {**body["properties"], "ipConfigurations": cfgs}}
                self.resources[path] = body
                return httpx.Response(201, json=body, headers=self._op())
            self.power[path] = "running"
            return httpx.Response(201, json={**body, "id": path}, headers=self._op())
        if m == "GET":
            if path in self.resources:
                body = self.resources[path]
                if "virtualMachines" in path:
                    body = json.loads(json.dumps(body))
                    body["id"] = path
                    body["properties"]["storageProfile"]["dataDisks"][0]["managedDisk"]["id"] = path.replace(
                        "virtualMachines/ppc-abc", "disks/ppc-abc-data")
                    body["properties"]["storageProfile"]["imageReference"]["exactVersion"] = "20348.2700.240901"
                return httpx.Response(200, json=body)
            if path.endswith(f"/resourceGroups/{RG}") or path == SUBNET:
                return httpx.Response(200, json={"id": path})
            return httpx.Response(404, json={"error": {"code": "ResourceNotFound", "message": "not found"}})
        if m == "DELETE":
            existed = self.resources.pop(path, None)
            return httpx.Response(202 if existed else 404, headers=self._op() if existed else {})
        return httpx.Response(400, json={"error": {"code": "Unexpected", "message": f"{m} {path}"}})


@pytest.fixture
def arm():
    return FakeArm()


@pytest.fixture
async def provider(arm):
    p = AzureProvider(cfg(), client=httpx.AsyncClient(transport=httpx.MockTransport(arm.handler)), poll_interval=0)
    yield p
    await p.close()


SPEC = InstanceSpec(name="ppc-abc", region="westeurope", size="Standard_B2s", storage_gb=5, admin_username="ppcadm01",
                    admin_password="Pw-Very-Secret-123", tags={"pocketpc_user": "u1"})


async def test_create_instance_payloads_are_private_and_persistent(provider, arm):
    ref = await provider.create_instance(SPEC)
    vm_path = f"/subscriptions/{SUB}/resourceGroups/{RG}/providers/Microsoft.Compute/virtualMachines/ppc-abc"
    nic_path = f"/subscriptions/{SUB}/resourceGroups/{RG}/providers/Microsoft.Network/networkInterfaces/ppc-abc-nic"
    assert ref.resource_id == vm_path and ref.private_ip == "10.20.2.4"
    assert ref.data_disk_id.endswith("/disks/ppc-abc-data")
    assert ref.os_image == "MicrosoftWindowsServer:WindowsServer:2022-datacenter-azure-edition:20348.2700.240901"

    nic = arm.resources[nic_path]
    ipcfg = nic["properties"]["ipConfigurations"][0]["properties"]
    assert ipcfg["subnet"]["id"] == SUBNET and "publicIPAddress" not in ipcfg  # never a public IP
    # Polling URLs keep their api-version (regression: httpx used to drop it).
    assert all("api-version" in r.url.params for r in arm.requests if "/locations/" in r.url.path)

    vm = arm.resources[vm_path]["properties"]
    assert vm["hardwareProfile"]["vmSize"] == "Standard_B2s"
    assert vm["storageProfile"]["imageReference"]["offer"] == "WindowsServer"
    data = vm["storageProfile"]["dataDisks"][0]
    assert data["diskSizeGB"] == 5 and data["deleteOption"] == "Detach" and data["createOption"] == "Empty"
    assert vm["osProfile"]["computerName"] == "ppc-abc" and vm["osProfile"]["adminUsername"] == "ppcadm01"
    assert "licenseType" not in vm  # license-included pay-as-you-go image
    assert arm.resources[vm_path]["tags"] == {"app": "pocket-pc", "pocketpc_user": "u1"}
    # One token for the whole flow (cached).
    assert arm.token_calls == 1


async def test_create_is_idempotent(provider, arm):
    await provider.create_instance(SPEC)
    puts = sum(1 for r in arm.requests if r.method == "PUT")
    await provider.create_instance(SPEC)
    assert sum(1 for r in arm.requests if r.method == "PUT") == puts


async def test_power_lifecycle(provider, arm):
    ref = await provider.create_instance(SPEC)
    assert await provider.get_power_state(ref) == PowerState.running
    await provider.stop_instance(ref)
    assert any(r.url.path.endswith("/deallocate") for r in arm.requests)  # deallocate, not just stop
    assert await provider.get_power_state(ref) == PowerState.stopped
    await provider.start_instance(ref)
    assert await provider.get_power_state(ref) == PowerState.running
    await provider.restart_instance(ref)
    await provider.delete_instance(ref, keep_data_disk=True)
    assert await provider.get_power_state(ref) == PowerState.missing
    assert not any(r.method == "DELETE" and "/disks/" in r.url.path for r in arm.requests)


async def test_run_command_uses_protected_parameters_and_cleans_up(provider, arm):
    ref = await provider.create_instance(SPEC)
    arm.run_outputs.append((0, "POCKETPC_PASSWORD_OK"))
    res = await provider.run_command(ref, "param($Password) Write-Output ok", protected_params={"Password": "Hunter2-xyz!"})
    assert res.ok and "POCKETPC_PASSWORD_OK" in res.stdout
    put = next(r for r in arm.requests if r.method == "PUT" and "/runCommands/" in r.url.path)
    body = json.loads(put.content)
    assert body["properties"]["protectedParameters"] == [{"name": "Password", "value": "Hunter2-xyz!"}]
    assert "parameters" not in body["properties"]
    assert any(r.method == "DELETE" and "/runCommands/" in r.url.path for r in arm.requests)
    assert not any("/runCommands/" in k for k in arm.resources)


async def test_throttling_is_retried(provider, arm):
    arm.fail_next = [(429, {"error": {"code": "TooManyRequests", "message": "slow"}}, {"retry-after": "0"}),
                     (503, {"error": {"code": "ServiceUnavailable", "message": ""}}, {"retry-after": "0"})]
    await provider.create_instance(SPEC)  # succeeds after two retries


async def test_persistent_throttling_becomes_transient_error(arm):
    p = AzureProvider(cfg(), client=httpx.AsyncClient(transport=httpx.MockTransport(arm.handler)), poll_interval=0, max_retries=1)
    arm.fail_next = [(503, {}, {"retry-after": "0"})] * 5
    with pytest.raises(TransientProviderError):
        await p.get_power_state(__import__("app.cloud.base", fromlist=["InstanceRef"]).InstanceRef("/x/y"))
    await p.close()


async def test_capacity_errors_are_classified(provider, arm):
    arm.fail_next = [(409, {"error": {"code": "SkuNotAvailable", "message": "B2s unavailable in westeurope"}}, {})]
    with pytest.raises(CapacityError):
        await provider.create_instance(SPEC)


async def test_failed_long_running_operation(provider, arm):
    orig = arm._op
    arm._op = lambda final="Succeeded", error=None: orig("Failed", {"code": "AllocationFailed", "message": "no capacity"})
    with pytest.raises(CapacityError):
        await provider.create_instance(SPEC)


async def test_auth_failure_never_leaks_secret(arm):
    p = AzureProvider(cfg(client_secret="wrong-secret"), client=httpx.AsyncClient(transport=httpx.MockTransport(arm.handler)), poll_interval=0)
    with pytest.raises(ProviderError) as e:
        await p.validate()
    assert "wrong-secret" not in str(e.value) and "authentication failed" in str(e.value)
    assert "wrong-secret" not in repr(p.cfg)
    await p.close()


async def test_validate_checks_resource_group_and_subnet(provider, arm):
    await provider.validate()
    paths = [r.url.path for r in arm.requests if r.method == "GET"]
    assert any(re.search(f"/resourceGroups/{RG}$", x) for x in paths) and SUBNET in paths


async def test_price_lookup_picks_windows_payg(provider):
    from decimal import Decimal
    assert await provider.estimate_hourly_cost("Standard_B2s", "westeurope") == Decimal("0.0496")


def test_config_validation():
    with pytest.raises(ProviderError):
        cfg(subnet_id="")
    with pytest.raises(ProviderError):
        cfg(image="bad-image")
