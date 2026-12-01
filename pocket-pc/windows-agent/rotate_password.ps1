# Sets a fresh random password for the end-user account before each session.
# The password arrives as a protected parameter, is never written to disk, and is only ever used by
# the server-side RDP gateway (guacd). The user's phone never sees it.
param(
    [Parameter(Mandatory = $true)][string]$Username,
    [Parameter(Mandatory = $true)][string]$Password
)
$ErrorActionPreference = 'Stop'
$secure = ConvertTo-SecureString $Password -AsPlainText -Force
$user = Get-LocalUser -Name $Username -ErrorAction SilentlyContinue
if (-not $user) {
    New-LocalUser -Name $Username -Password $secure -FullName 'Pocket PC' -PasswordNeverExpires -AccountNeverExpires | Out-Null
} else {
    $user | Set-LocalUser -Password $secure
    Enable-LocalUser -Name $Username
}
# Each user owns their isolated VM and may install software, so they are a local administrator.
foreach ($g in 'Administrators', 'Remote Desktop Users') {
    if (-not (Get-LocalGroupMember -Group $g -Member $Username -ErrorAction SilentlyContinue)) {
        Add-LocalGroupMember -Group $g -Member $Username
    }
}
Write-Output 'POCKETPC_PASSWORD_OK'
