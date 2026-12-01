# Pocket PC first-boot bootstrap. Executed once per VM by the backend through Azure managed Run Command.
# All values arrive as (protected) script parameters; nothing secret is embedded in this file.
param(
    [Parameter(Mandatory = $true)][string]$AgentToken,
    [Parameter(Mandatory = $true)][string]$ApiBase,
    [Parameter(Mandatory = $true)][string]$GatewayCidr,
    [Parameter(Mandatory = $true)][string]$AgentScript   # base64 of agent.ps1
)
$ErrorActionPreference = 'Stop'

# 1. Persistent data disk -> P: "PocketPC Files" (only initialises RAW disks, never wipes data).
Get-Disk | Where-Object PartitionStyle -eq 'RAW' | ForEach-Object {
    Initialize-Disk -Number $_.Number -PartitionStyle GPT -PassThru |
        New-Partition -DriveLetter P -UseMaximumSize |
        Format-Volume -FileSystem NTFS -NewFileSystemLabel 'PocketPC Files' -Confirm:$false | Out-Null
}
if (Test-Path 'P:\') { New-Item -ItemType Directory -Force -Path 'P:\My Files' | Out-Null }

# 2. Remote Desktop on, NLA required, reachable ONLY from the gateway subnet.
Set-ItemProperty 'HKLM:\System\CurrentControlSet\Control\Terminal Server' -Name fDenyTSConnections -Value 0
Set-ItemProperty 'HKLM:\System\CurrentControlSet\Control\Terminal Server\WinStations\RDP-Tcp' -Name UserAuthentication -Value 1
Enable-NetFirewallRule -DisplayGroup 'Remote Desktop'
Get-NetFirewallRule -DisplayGroup 'Remote Desktop' | Set-NetFirewallRule -RemoteAddress $GatewayCidr
# Drive redirection is used for file transfer (Phase 5); keep clipboard enabled.
Set-ItemProperty 'HKLM:\System\CurrentControlSet\Control\Terminal Server\WinStations\RDP-Tcp' -Name fDisableCdm -Value 0

# 3. Install the Pocket PC agent (heartbeat + idle reporting) as a SYSTEM scheduled task.
$dir = 'C:\ProgramData\PocketPC'
New-Item -ItemType Directory -Force -Path $dir | Out-Null
$acl = New-Object System.Security.AccessControl.DirectorySecurity
$acl.SetAccessRuleProtection($true, $false)
foreach ($id in 'SYSTEM', 'BUILTIN\Administrators') {
    $acl.AddAccessRule((New-Object System.Security.AccessControl.FileSystemAccessRule($id, 'FullControl', 'ContainerInherit,ObjectInherit', 'None', 'Allow')))
}
Set-Acl -Path $dir -AclObject $acl
@{ api_base = $ApiBase; token = $AgentToken } | ConvertTo-Json | Set-Content -Path "$dir\agent.json" -Encoding UTF8
[IO.File]::WriteAllBytes("$dir\agent.ps1", [Convert]::FromBase64String($AgentScript))

$action = New-ScheduledTaskAction -Execute 'powershell.exe' -Argument "-NoProfile -ExecutionPolicy Bypass -File `"$dir\agent.ps1`""
$trigger = New-ScheduledTaskTrigger -Once -At (Get-Date) -RepetitionInterval (New-TimeSpan -Minutes 1)
$principal = New-ScheduledTaskPrincipal -UserId 'SYSTEM' -RunLevel Highest
Register-ScheduledTask -TaskName 'PocketPC Agent' -Action $action -Trigger $trigger -Principal $principal -Force | Out-Null
$boot = New-ScheduledTaskTrigger -AtStartup
Register-ScheduledTask -TaskName 'PocketPC Agent (boot)' -Action $action -Trigger $boot -Principal $principal -Force | Out-Null

Write-Output 'POCKETPC_BOOTSTRAP_OK'
