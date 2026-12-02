#!/usr/bin/env bash
# Pocket PC — one-command personal setup on Azure. Run it in Azure Cloud Shell (Bash):
#
#   curl -fsSL https://raw.githubusercontent.com/Rizwan231786/Earn-reward/main/pocket-pc/infrastructure/azure/quickstart.sh | bash
#
# Optional overrides (put before `bash`):  LOCATION=uaenorth  REF=<git branch>
#
# Creates, in your subscription:
#   * resource group  pocketpc-core : virtual network, gateway subnet, the Pocket PC server VM (Ubuntu, Standard_B2s)
#                                     with a free *.cloudapp.azure.com address + Let's Encrypt HTTPS
#   * resource group  pocketpc-vms  : where Pocket PC creates your Windows PCs (private network only, no public RDP)
#   * service principal pocketpc-provisioner with "Virtual Machine Contributor" on pocketpc-vms only
# Then installs the Pocket PC backend (docker compose), creates an admin account and enables START PC.
#
# This is meant for YOU to test your own Windows cloud PC. Before letting other people use it, put Windows
# licensing in place (docs/LICENSING.md) and follow docs/DEPLOYMENT.md.
set -euo pipefail

LOCATION=${LOCATION:-centralindia}
REF=${REF:-main}
REPO=${REPO:-https://github.com/Rizwan231786/Earn-reward.git}
CORE_RG=pocketpc-core
VMS_RG=pocketpc-vms
VNET=pocketpc-vnet
GW_VM=pocketpc-server
GW_SIZE=${GW_SIZE:-Standard_B2s}

say() { printf '\n\033[1;34m==> %s\033[0m\n' "$*"; }
die() { printf '\n\033[1;31mERROR: %s\033[0m\n' "$*" >&2; exit 1; }

command -v az >/dev/null || die "Run this in Azure Cloud Shell (Bash)."
SUB_ID=$(az account show --query id -o tsv) || die "Not signed in to Azure."
TENANT_ID=$(az account show --query tenantId -o tsv)
say "Subscription: $(az account show --query name -o tsv)  ·  Region: $LOCATION"

# A stable, unique DNS label for this subscription.
SUFFIX=$(printf '%s' "$SUB_ID" | sha256sum | cut -c1-8)
DNS_LABEL="pocketpc-$SUFFIX"
FQDN="$DNS_LABEL.$LOCATION.cloudapp.azure.com"

say "Registering resource providers (first time can take a few minutes)"
for ns in Microsoft.Compute Microsoft.Network; do
  az provider register -n "$ns" --wait >/dev/null
done

say "Resource groups"
az group create -n "$CORE_RG" -l "$LOCATION" -o none
az group create -n "$VMS_RG" -l "$LOCATION" -o none

say "Network: gateway subnet + private subnet for Windows PCs"
az network nsg create -g "$CORE_RG" -n pocketpc-gateway-nsg -o none
az network nsg rule create -g "$CORE_RG" --nsg-name pocketpc-gateway-nsg -n allow-web --priority 100 \
  --direction Inbound --access Allow --protocol Tcp --source-address-prefixes Internet \
  --destination-port-ranges 80 443 -o none
az network nsg create -g "$CORE_RG" -n pocketpc-vms-nsg -o none
az network nsg rule create -g "$CORE_RG" --nsg-name pocketpc-vms-nsg -n allow-rdp-from-gateway --priority 100 \
  --direction Inbound --access Allow --protocol Tcp --source-address-prefixes 10.20.1.0/24 \
  --destination-port-ranges 3389 -o none
az network nsg rule create -g "$CORE_RG" --nsg-name pocketpc-vms-nsg -n deny-other-inbound --priority 4000 \
  --direction Inbound --access Deny --protocol '*' --source-address-prefixes '*' --destination-port-ranges '*' -o none
az network nsg rule create -g "$CORE_RG" --nsg-name pocketpc-vms-nsg -n deny-vm-to-vm --priority 100 \
  --direction Outbound --access Deny --protocol '*' --source-address-prefixes 10.20.4.0/22 \
  --destination-address-prefixes 10.20.4.0/22 --destination-port-ranges '*' -o none
az network vnet create -g "$CORE_RG" -n "$VNET" --address-prefixes 10.20.0.0/16 \
  --subnet-name gateway --subnet-prefixes 10.20.1.0/24 --network-security-group pocketpc-gateway-nsg -o none
# Windows PCs need outbound internet (browsing, Windows Update, the Pocket PC agent). Default outbound access
# keeps this test setup cheap; for production put a NAT gateway on this subnet instead.
az network vnet subnet create -g "$CORE_RG" --vnet-name "$VNET" -n vms --address-prefixes 10.20.4.0/22 \
  --network-security-group pocketpc-vms-nsg --default-outbound-access true -o none
VMS_SUBNET_ID=$(az network vnet subnet show -g "$CORE_RG" --vnet-name "$VNET" -n vms --query id -o tsv)

say "Service principal (can only manage VMs in $VMS_RG)"
SP_JSON=$(az ad sp create-for-rbac -n pocketpc-provisioner --role "Virtual Machine Contributor" \
  --scopes "/subscriptions/$SUB_ID/resourceGroups/$VMS_RG" -o json)
SP_APP_ID=$(printf '%s' "$SP_JSON" | python3 -c 'import json,sys;print(json.load(sys.stdin)["appId"])')
SP_SECRET=$(printf '%s' "$SP_JSON" | python3 -c 'import json,sys;print(json.load(sys.stdin)["password"])')
unset SP_JSON
# Allow attaching NICs to the vms subnet (network lives in the core group).
for i in 1 2 3 4 5 6; do
  az role assignment create --assignee "$SP_APP_ID" --role "Virtual Machine Contributor" --scope "$VMS_SUBNET_ID" -o none 2>/dev/null && break
  sleep 10  # the new principal can take a moment to replicate
done

say "Pocket PC server VM ($GW_SIZE, Ubuntu 24.04) at https://$FQDN"
if ! az vm show -g "$CORE_RG" -n "$GW_VM" -o none 2>/dev/null; then
  az vm create -g "$CORE_RG" -n "$GW_VM" --image Ubuntu2404 --size "$GW_SIZE" \
    --vnet-name "$VNET" --subnet gateway --nsg "" --public-ip-sku Standard \
    --public-ip-address-dns-name "$DNS_LABEL" --admin-username pocketpc --generate-ssh-keys \
    --os-disk-size-gb 64 -o none
fi

ADMIN_PASSWORD="Ppc-$(openssl rand -base64 18 | tr -dc 'A-Za-z0-9' | cut -c1-16)!"
SETUP=$(mktemp)
cat > "$SETUP" <<EOF
#!/usr/bin/env bash
set -euo pipefail
export DEBIAN_FRONTEND=noninteractive
apt-get update -qq
apt-get install -y -qq docker.io docker-compose-v2 certbot git openssl >/dev/null
systemctl enable --now docker
if [ ! -d /opt/pocketpc ]; then git clone --depth 1 -b "$REF" "$REPO" /opt/pocketpc; else git -C /opt/pocketpc pull -q; fi
cd /opt/pocketpc/pocket-pc
if [ ! -f .env ]; then
  umask 077
  cat > .env <<ENV
ENVIRONMENT=production
POSTGRES_USER=pocketpc
POSTGRES_PASSWORD=\$(openssl rand -hex 24)
POSTGRES_DB=pocketpc
JWT_SECRET=\$(openssl rand -base64 48 | tr -d '\n')
CREDENTIALS_ENCRYPTION_KEYS=\$(openssl rand -base64 32 | tr '+/' '-_' | tr -d '\n')
CLOUD_PROVIDER=azure
# Set for personal testing of your own PC; revisit before offering the service to others (docs/LICENSING.md).
LICENSING_ACKNOWLEDGED=true
AZURE_TENANT_ID=$TENANT_ID
AZURE_CLIENT_ID=$SP_APP_ID
AZURE_CLIENT_SECRET=$SP_SECRET
AZURE_SUBSCRIPTION_ID=$SUB_ID
AZURE_RESOURCE_GROUP=$VMS_RG
AZURE_REGION=$LOCATION
AZURE_SUBNET_ID=$VMS_SUBNET_ID
AGENT_API_BASE_URL=https://$FQDN
GATEWAY_CIDR=10.20.1.0/24
PLAY_RTDN_SECRET=\$(openssl rand -hex 24)
ENV
fi
# Re-runs rotate the service principal secret; keep the server in sync.
sed -i "s|^AZURE_CLIENT_SECRET=.*|AZURE_CLIENT_SECRET=$SP_SECRET|" .env
if [ ! -f infrastructure/nginx/certs/fullchain.pem ]; then
  certbot certonly --standalone -d "$FQDN" --agree-tos --register-unsafely-without-email --non-interactive -q
  cp -L /etc/letsencrypt/live/$FQDN/fullchain.pem /etc/letsencrypt/live/$FQDN/privkey.pem infrastructure/nginx/certs/
fi
cat > /etc/cron.d/pocketpc-cert <<CRON
17 3 * * * root certbot renew -q --pre-hook "docker compose -f /opt/pocketpc/pocket-pc/docker-compose.yml stop nginx" --post-hook "cp -L /etc/letsencrypt/live/$FQDN/*.pem /opt/pocketpc/pocket-pc/infrastructure/nginx/certs/ && docker compose -f /opt/pocketpc/pocket-pc/docker-compose.yml start nginx"
CRON
docker compose up -d --build
for i in \$(seq 1 60); do
  docker compose exec -T api python -c "import urllib.request;urllib.request.urlopen('http://localhost:8000/ready')" 2>/dev/null && break
  sleep 5
done
docker compose exec -T -e POCKETPC_ADMIN_PASSWORD='$ADMIN_PASSWORD' api python -m app.cli create-admin --email "admin@$FQDN" --role superadmin
docker compose exec -T postgres psql -q -U pocketpc pocketpc -c \
  "INSERT INTO system_settings(key, value, description) VALUES ('provisioning_enabled', 'true'::jsonb, 'Master switch') ON CONFLICT (key) DO UPDATE SET value = 'true'::jsonb"
docker compose ps --format '{{.Service}}: {{.State}}'
EOF
unset SP_SECRET

say "Installing Pocket PC on the server (10–20 minutes the first time — please wait)"
az vm run-command invoke -g "$CORE_RG" -n "$GW_VM" --command-id RunShellScript --scripts @"$SETUP" \
  --query 'value[0].message' -o tsv | tail -n 25
rm -f "$SETUP"

say "Checking https://$FQDN/ready"
for i in $(seq 1 30); do
  if curl -fsS "https://$FQDN/ready" >/dev/null 2>&1; then OK=1; break; fi
  sleep 10
done
[ "${OK:-0}" = 1 ] || die "Server did not become ready. Re-run this script; it is safe to run again."

cat <<DONE

$(printf '\033[1;32m')Pocket PC is running.$(printf '\033[0m')

  API address : https://$FQDN
  Admin panel : https://$FQDN/admin/
  Admin login : admin@$FQDN
  Password    : $ADMIN_PASSWORD      <-- save this now, it is not shown again

Next: send the API address above to Claude so it can build your phone APK.
DONE
