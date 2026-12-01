# Readiness probe: Windows has booted far enough that Remote Desktop accepts connections.
$svc = Get-Service -Name TermService -ErrorAction SilentlyContinue
$listening = Get-NetTCPConnection -LocalPort 3389 -State Listen -ErrorAction SilentlyContinue
$state = if ($svc) { $svc.Status } else { 'Missing' }
if ($svc -and $svc.Status -eq 'Running' -and $listening) {
    Write-Output "POCKETPC_READY TermService=$state Port3389=Listening"
    exit 0
}
Write-Output "POCKETPC_NOT_READY TermService=$state Port3389=$([bool]$listening)"
exit 1
