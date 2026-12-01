# Azure setup (real Windows cloud PCs)

Pocket PC's first real provider is **Microsoft Azure** (`backend/app/cloud/azure.py`). This is what the operator
must create. **Read `docs/LICENSING.md` first**: the backend refuses Azure provisioning until
`LICENSING_ACKNOWLEDGED=true`.

## 1. Network (once per region)

```bash
az group create -n pocketpc-net -l westeurope
az deployment group create -g pocketpc-net -f infrastructure/azure/network.bicep -p location=westeurope
```

This creates a VNet with a **gateway** subnet (`10.20.1.0/24`) for the Linux host that runs `docker compose`
and a **vms** subnet (`10.20.4.0/22`, ~1000 VMs) whose NSG only allows TCP 3389 from the gateway subnet,
denies everything else inbound, and blocks VM-to-VM traffic. User VMs never get a public IP.

Deploy the compose host (any Linux VM, e.g. Standard_D2s_v5) **into the gateway subnet** so `guacd` and the
Celery worker can reach VMs on 3389. Set `GATEWAY_CIDR=10.20.1.0/24` and `AGENT_API_BASE_URL` to the URL VMs
use to reach the API (e.g. `https://api.yourdomain.com`).

## 2. Resource group for user VMs + least-privilege service principal

```bash
az group create -n pocketpc-vms -l westeurope
az role definition create --role-definition infrastructure/azure/pocketpc-provisioner-role.json   # edit <SUBSCRIPTION_ID> first
az ad sp create-for-rbac -n pocketpc-provisioner --role "Pocket PC Provisioner" \
   --scopes /subscriptions/<SUB>/resourceGroups/pocketpc-vms
# allow joining NICs to the vms subnet (network lives in another RG):
az role assignment create --assignee <appId> --role "Pocket PC Provisioner" \
   --scope /subscriptions/<SUB>/resourceGroups/pocketpc-net/providers/Microsoft.Network/virtualNetworks/pocketpc-vnet/subnets/vms
```

The principal can only manage VMs, disks, NICs and run commands **inside `pocketpc-vms`** and join the vms
subnet. It cannot read other resources, change networking rules or access billing.

## 3. Give the credentials to Pocket PC

Admin panel → **Cloud provider** → *Add Azure service principal* (superadmin only). Values are Fernet-encrypted at
rest and never displayed again. Fill `tenant_id`, `client_id`, `client_secret`, `subscription_id`,
`resource_group=pocketpc-vms`, `region`, and `subnet_id` (output `vmsSubnetId` of the Bicep deployment).
Press **Validate**: the backend calls ARM to read the resource group and subnet.

Then set `CLOUD_PROVIDER=azure`, `LICENSING_ACKNOWLEDGED=true` (only once licensing is in place) and turn on
**provisioning_enabled** in admin Settings.

## 4. Plans → VM sizes

Each plan maps to an Azure size in `instance_sizes.azure` (admin panel → Plans). Defaults:
Free `Standard_B2s` (2 vCPU / 4 GB), Premium 8 GB `Standard_B4ms`, Premium 16 GB `Standard_D4s_v5`.
Check regional availability and quota (`az vm list-usage -l westeurope`) before launch.

## What happens on START PC (Azure)

1. API validates plan, allowance and capacity, queues the session (premium plans first).
2. Worker creates `ppc-<user>` VM + private NIC + data disk on first use, otherwise `start`s the deallocated VM.
3. Waits for `PowerState/running`, then runs `readiness.ps1` via managed Run Command until Remote Desktop
   is listening, runs `bootstrap.ps1` once (data disk → `P:`, RDP firewall to gateway subnet, agent),
   TCP-probes 3389 from the gateway, and sets a fresh random password with `rotate_password.ps1`
   (passed as a *protected* parameter; stored only Fernet-encrypted for the gateway).
4. Session becomes **ready**; metering starts. STOP (or quota / max-session / idle) → **deallocate**
   (compute billing stops, disks persist), credentials are wiped.

Cost estimates come from the public Azure Retail Prices API (Windows pay-as-you-go, cached 24 h).
