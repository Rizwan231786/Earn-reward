<#
.SYNOPSIS
  Turns a Windows Server VPS (no cloud API) into a Pocket PC host: verifies Windows, creates the Pocket PC
  Windows account, installs the Pocket PC server inside WSL (Ubuntu) on the same machine and starts it at boot.

.DESCRIPTION
  Run in an elevated PowerShell on the VPS (connect once with the Microsoft "Remote Desktop" app):

    powershell -ExecutionPolicy Bypass -File Setup-PocketPCVps.ps1 -OwnerEmail you@gmail.com

  Remote Desktop traffic from Pocket PC never leaves the machine (the gateway connects to 127.0.0.1:3389);
  only HTTPS (443) and HTTP (80, certificate renewal) are opened to the internet.
  Safe to run again (e.g. after a reboot the script asks for, or to rotate the Pocket PC Windows password).

.PARAMETER OwnerEmail      Your Pocket PC login. Only this account may use the single Windows desktop on this VPS.
.PARAMETER Fqdn            Public name for HTTPS. Default: <your-ip>.sslip.io (free DNS that maps to your IP).
.PARAMETER StandardUser    Create the Pocket PC Windows account WITHOUT administrator rights (you can't install apps then).
.PARAMETER LockDownRdp     Block Remote Desktop from the internet afterwards. Pocket PC keeps working; you then reach the
                           desktop through Pocket PC (or your provider's web console). Recommended once everything works.
.PARAMETER Ref             Git branch of Pocket PC to install (default: main).
#>
#Requires -RunAsAdministrator
[CmdletBinding()]
param(
    [Parameter(Mandatory = $true)][string]$OwnerEmail,
    [string]$Fqdn,
    [switch]$StandardUser,
    [switch]$LockDownRdp,
    [string]$Ref = 'main',
    [string]$Distro = 'Ubuntu-24.04'
)
$ErrorActionPreference = 'Stop'
$ProgressPreference = 'SilentlyContinue'
function Step($m) { Write-Host "`n==> $m" -ForegroundColor Cyan }
function Warn($m) { Write-Host "WARNING: $m" -ForegroundColor Yellow }
function Stop-Setup($m) { Write-Host "`nSTOPPED: $m" -ForegroundColor Red; exit 1 }
$Data = 'C:\ProgramData\PocketPC'

# ---------------------------------------------------------------------------------------------------- 1. Windows
Step '1/7  Checking Windows (edition, version, activation)'
$os = Get-CimInstance Win32_OperatingSystem
Write-Host "  $($os.Caption)  (build $($os.BuildNumber))"
if ($os.ProductType -eq 1) { Stop-Setup 'This is a desktop edition of Windows, not Windows Server.' }
if ([int]$os.BuildNumber -lt 26100) { Warn 'This is not Windows Server 2025 (build 26100+). Pocket PC also works on 2019/2022.' }

$lic = Get-CimInstance SoftwareLicensingProduct -Filter "PartialProductKey IS NOT NULL" |
    Where-Object { $_.ApplicationID -eq '55c92734-d682-4d71-983e-d6ec3f16059f' -and $_.Name -like 'Windows*' } |
    Select-Object -First 1
$states = @{ 0 = 'Unlicensed'; 1 = 'Licensed (activated)'; 2 = 'Initial grace period'; 3 = 'Additional grace period';
             4 = 'Non-genuine grace period'; 5 = 'Notification mode (not activated)'; 6 = 'Extended grace period' }
if (-not $lic) { Stop-Setup 'No Windows product key found. Ask your VPS provider to license Windows.' }
Write-Host "  Licence: $($states[[int]$lic.LicenseStatus])  —  $($lic.Description)"
$isEval = $lic.Description -match 'EVAL|TIMEBASED'
if ([int]$lic.LicenseStatus -ne 1) {
    Stop-Setup ("Windows is not activated. Ask your VPS provider to activate it (or enter a valid key with " +
                "'slmgr /ipk <key>' then 'slmgr /ato'), then run this script again.")
}
if ($isEval) {
    $days = [math]::Floor($lic.GracePeriodRemaining / 1440)
    Warn "This is an EVALUATION licence ($days days left). It is meant for testing only and the server will shut down hourly after it expires."
}

# ---------------------------------------------------------------------------------------------------- 2. RDP
Step '2/7  Remote Desktop'
$ts = 'HKLM:\System\CurrentControlSet\Control\Terminal Server'
if ((Get-ItemProperty $ts).fDenyTSConnections -ne 0) { Set-ItemProperty $ts -Name fDenyTSConnections -Value 0; Write-Host '  enabled' }
Set-ItemProperty "$ts\WinStations\RDP-Tcp" -Name UserAuthentication -Value 1   # require NLA
Set-Service TermService -StartupType Automatic; Start-Service TermService
Start-Sleep 2
if (-not (Get-NetTCPConnection -LocalPort 3389 -State Listen -ErrorAction SilentlyContinue)) {
    Stop-Setup 'Remote Desktop is not listening on port 3389.'
}
Write-Host '  TermService running, port 3389 listening, Network Level Authentication required'

# ---------------------------------------------------------------------------------------------------- 3. Account
Step '3/7  Pocket PC Windows account'
$UserName = 'pocketpc'
# Random 24-char password with all four character classes; it is never displayed.
$sets = @('ABCDEFGHJKLMNPQRSTUVWXYZ', 'abcdefghijkmnopqrstuvwxyz', '23456789', '!#%+-=?@_')
$rng = [System.Security.Cryptography.RandomNumberGenerator]::Create()
function Pick([string]$s) { $b = [byte[]]::new(4); $rng.GetBytes($b); $s[[BitConverter]::ToUInt32($b, 0) % $s.Length] }
$chars = foreach ($i in 0..23) { Pick $sets[$i % 4] }
$Password = -join ($chars | Sort-Object { Get-Random })
$secure = ConvertTo-SecureString $Password -AsPlainText -Force
if (Get-LocalUser -Name $UserName -ErrorAction SilentlyContinue) {
    Set-LocalUser -Name $UserName -Password $secure -PasswordNeverExpires $true; Enable-LocalUser -Name $UserName
    Write-Host "  '$UserName' exists — password rotated"
} else {
    New-LocalUser -Name $UserName -Password $secure -FullName 'Pocket PC' -PasswordNeverExpires -AccountNeverExpires | Out-Null
    Write-Host "  '$UserName' created"
}
$groups = @('Remote Desktop Users'); if (-not $StandardUser) { $groups += 'Administrators' }
foreach ($g in $groups) {
    if (-not (Get-LocalGroupMember -Group $g -Member $UserName -ErrorAction SilentlyContinue)) { Add-LocalGroupMember -Group $g -Member $UserName }
}
Write-Host "  groups: $($groups -join ', ')"

# Hand the credentials to the installer in an admin-only file; the installer deletes it after storing them encrypted.
New-Item -ItemType Directory -Force -Path $Data | Out-Null
$acl = New-Object System.Security.AccessControl.DirectorySecurity
$acl.SetAccessRuleProtection($true, $false)
foreach ($id in 'SYSTEM', 'BUILTIN\Administrators') {
    $acl.AddAccessRule((New-Object System.Security.AccessControl.FileSystemAccessRule($id, 'FullControl', 'ContainerInherit,ObjectInherit', 'None', 'Allow')))
}
Set-Acl -Path $Data -AclObject $acl
$cs = Get-CimInstance Win32_ComputerSystem
$disk = Get-CimInstance Win32_LogicalDisk -Filter "DeviceID='C:'"
@(
    "STATIC_HOST_USERNAME=$UserName"
    "STATIC_HOST_PASSWORD=$Password"
    "STATIC_HOST_LABEL=$($os.Caption)"
    "STATIC_HOST_VCPUS=$($cs.NumberOfLogicalProcessors)"
    "STATIC_HOST_RAM_MB=$([math]::Floor($cs.TotalPhysicalMemory / 1MB))"
    "STATIC_HOST_STORAGE_GB=$([math]::Floor($disk.Size / 1GB))"
) | Set-Content -Path "$Data\vps-secrets.env" -Encoding ascii
$Password = $null; $secure = $null

# ---------------------------------------------------------------------------------------------------- 4. WSL
Step "4/7  WSL + $Distro (Linux side of Pocket PC: gateway, API, database)"
$wslFeature = Get-WindowsOptionalFeature -Online -FeatureName Microsoft-Windows-Subsystem-Linux
if ($wslFeature.State -ne 'Enabled') {
    $r = Enable-WindowsOptionalFeature -Online -FeatureName Microsoft-Windows-Subsystem-Linux -NoRestart
    if ($r.RestartNeeded) {
        Remove-Item "$Data\vps-secrets.env" -Force
        Write-Host "`nWSL was enabled. RESTART the VPS, connect again and run this same command once more." -ForegroundColor Green
        exit 0
    }
}
& wsl.exe --set-default-version 1 2>$null | Out-Null   # WSL 1: works on VPSes without nested virtualisation
$installed = (& wsl.exe -l -q 2>$null) -replace "`0", '' | Where-Object { $_.Trim() -eq $Distro }
if (-not $installed) {
    & wsl.exe --install -d $Distro --web-download --no-launch
    if ($LASTEXITCODE -ne 0) { Stop-Setup "Could not install $Distro (wsl exit code $LASTEXITCODE). Run 'wsl --update' and try again." }
}
& wsl.exe -d $Distro -u root -- true 2>$null
if ($LASTEXITCODE -ne 0) {
    $launcher = ($Distro -replace '[-.]', '').ToLower() + '.exe'   # e.g. ubuntu2404.exe
    & $launcher install --root
    if ($LASTEXITCODE -ne 0) { Stop-Setup "$Distro is installed but could not be initialised. Open it once from the Start menu, then rerun." }
}
& wsl.exe --set-version $Distro 1 2>$null | Out-Null
Write-Host "  $Distro ready"

# ---------------------------------------------------------------------------------------------------- 5. Firewall + name
Step '5/7  Firewall (HTTPS only) and public name'
foreach ($p in 80, 443) {
    $n = "Pocket PC TCP $p"
    if (-not (Get-NetFirewallRule -DisplayName $n -ErrorAction SilentlyContinue)) {
        New-NetFirewallRule -DisplayName $n -Direction Inbound -Protocol TCP -LocalPort $p -Action Allow | Out-Null
    }
}
if (-not $Fqdn) {
    $ip = (Invoke-RestMethod -Uri 'https://api.ipify.org' -TimeoutSec 20).Trim()
    $Fqdn = ($ip -replace '\.', '-') + '.sslip.io'
}
Write-Host "  https://$Fqdn"

# ---------------------------------------------------------------------------------------------------- 6. Install
Step '6/7  Installing the Pocket PC server inside WSL (10–20 minutes)'
$secretsWsl = '/mnt/c/ProgramData/PocketPC/vps-secrets.env'
$url = "https://raw.githubusercontent.com/Rizwan231786/Earn-reward/$Ref/pocket-pc/infrastructure/vps/install-native.sh"
& wsl.exe -d $Distro -u root -- bash -c "curl -fsSL '$url' -o /root/install-native.sh && bash /root/install-native.sh --fqdn '$Fqdn' --owner-email '$OwnerEmail' --secrets-file '$secretsWsl' --ref '$Ref' --licensing-acknowledged"
$code = $LASTEXITCODE
if (Test-Path "$Data\vps-secrets.env") { Remove-Item "$Data\vps-secrets.env" -Force }
if ($code -ne 0) { Stop-Setup 'The Linux installer failed (see the messages above). Fix the problem and run this script again.' }

# ---------------------------------------------------------------------------------------------------- 7. Autostart
Step '7/7  Start Pocket PC automatically when the VPS boots'
Write-Host "  Windows needs YOUR account's password to run Pocket PC at boot (WSL belongs to your user)."
$me = "$env:USERDOMAIN\$env:USERNAME"
$cred = Get-Credential -UserName $me -Message 'Password of this administrator account (used only for the startup task)'
$action = New-ScheduledTaskAction -Execute 'wsl.exe' -Argument "-d $Distro -u root -- /opt/pocketpc/start-all.sh"
$trigger = New-ScheduledTaskTrigger -AtStartup
$settings = New-ScheduledTaskSettingsSet -ExecutionTimeLimit ([TimeSpan]::Zero) -RestartCount 3 -RestartInterval (New-TimeSpan -Minutes 1)
Register-ScheduledTask -TaskName 'Pocket PC Services' -Action $action -Trigger $trigger -Settings $settings -RunLevel Highest `
    -User $cred.UserName -Password $cred.GetNetworkCredential().Password -Force | Out-Null
Write-Host '  scheduled task "Pocket PC Services" registered'

if ($LockDownRdp) {
    Disable-NetFirewallRule -DisplayGroup 'Remote Desktop'
    Warn 'Remote Desktop is now blocked from the internet. Use Pocket PC (or your provider console) to reach this desktop.'
}

# ---------------------------------------------------------------------------------------------------- Verify
Step 'Verifying from the outside'
try {
    $ready = Invoke-RestMethod -Uri "https://$Fqdn/ready" -TimeoutSec 30
    Write-Host "  /ready: $($ready.status) — database $($ready.checks.database), redis $($ready.checks.redis), provider $($ready.cloud_provider)" -ForegroundColor Green
} catch { Warn "Could not reach https://$Fqdn/ready yet: $($_.Exception.Message)" }
Write-Host "`nDone. Put this server address in the Pocket PC app (Sign in -> Server): https://$Fqdn" -ForegroundColor Green
Write-Host 'Sign in with your owner email and the password printed above, then press START PC.'
if (-not $LockDownRdp) { Write-Host 'When everything works, re-run with -LockDownRdp to close Remote Desktop to the internet.' -ForegroundColor Yellow }
