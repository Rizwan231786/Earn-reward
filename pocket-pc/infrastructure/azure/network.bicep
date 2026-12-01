// Pocket PC private network for Azure (deploy once per region):
//   az deployment group create -g <network-rg> -f infrastructure/azure/network.bicep -p location=westeurope
//
//  10.20.1.0/24  gateway subnet : the Linux host running docker compose (api, worker, guacd, nginx)
//  10.20.2.0/22  vms subnet     : per-user Windows VMs, NO public IPs, RDP only from the gateway subnet
//
// NOTE: written against the documented Microsoft.Network schema; not deployed from the build sandbox.
param location string = resourceGroup().location
param vnetName string = 'pocketpc-vnet'

var gatewayPrefix = '10.20.1.0/24'
var vmsPrefix = '10.20.4.0/22'

resource vmsNsg 'Microsoft.Network/networkSecurityGroups@2024-05-01' = {
  name: 'pocketpc-vms-nsg'
  location: location
  properties: {
    securityRules: [
      {
        name: 'allow-rdp-from-gateway'
        properties: {
          priority: 100
          direction: 'Inbound'
          access: 'Allow'
          protocol: 'Tcp'
          sourceAddressPrefix: gatewayPrefix
          sourcePortRange: '*'
          destinationAddressPrefix: vmsPrefix
          destinationPortRange: '3389'
        }
      }
      {
        name: 'deny-all-other-inbound'
        properties: {
          priority: 4000
          direction: 'Inbound'
          access: 'Deny'
          protocol: '*'
          sourceAddressPrefix: '*'
          sourcePortRange: '*'
          destinationAddressPrefix: '*'
          destinationPortRange: '*'
        }
      }
      {
        // Stop users' VMs from scanning or attacking other users' VMs.
        name: 'deny-vm-to-vm'
        properties: {
          priority: 100
          direction: 'Outbound'
          access: 'Deny'
          protocol: '*'
          sourceAddressPrefix: vmsPrefix
          sourcePortRange: '*'
          destinationAddressPrefix: vmsPrefix
          destinationPortRange: '*'
        }
      }
    ]
  }
}

resource gatewayNsg 'Microsoft.Network/networkSecurityGroups@2024-05-01' = {
  name: 'pocketpc-gateway-nsg'
  location: location
  properties: {
    securityRules: [
      {
        name: 'allow-https'
        properties: {
          priority: 100
          direction: 'Inbound'
          access: 'Allow'
          protocol: 'Tcp'
          sourceAddressPrefix: 'Internet'
          sourcePortRange: '*'
          destinationAddressPrefix: gatewayPrefix
          destinationPortRanges: ['80', '443']
        }
      }
    ]
  }
}

resource vnet 'Microsoft.Network/virtualNetworks@2024-05-01' = {
  name: vnetName
  location: location
  properties: {
    addressSpace: { addressPrefixes: ['10.20.0.0/16'] }
    subnets: [
      {
        name: 'gateway'
        properties: { addressPrefix: gatewayPrefix, networkSecurityGroup: { id: gatewayNsg.id } }
      }
      {
        name: 'vms'
        properties: {
          addressPrefix: vmsPrefix
          networkSecurityGroup: { id: vmsNsg.id }
          defaultOutboundAccess: false
        }
      }
    ]
  }
}

output vmsSubnetId string = vnet.properties.subnets[1].id
output gatewaySubnetCidr string = gatewayPrefix
