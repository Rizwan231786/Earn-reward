# Pocket PC guest agent: reports a heartbeat, resource usage and user idle time every minute.
# Runs as SYSTEM via scheduled task. Configuration in C:\ProgramData\PocketPC\agent.json (admin-only ACL).
$ErrorActionPreference = 'Stop'
$cfg = Get-Content 'C:\ProgramData\PocketPC\agent.json' -Raw | ConvertFrom-Json

function Get-IdleSeconds {
    # Idle time of the active RDP session from `quser` (e.g. "none", ".", "5", "1:05", "1+02:03").
    try {
        $lines = (quser 2>$null) | Select-Object -Skip 1
    } catch { return $null }
    $active = $lines | Where-Object { $_ -match '\sActive\s' } | Select-Object -First 1
    if (-not $active) { return 86400 }  # nobody connected counts as idle
    $idle = ($active -split '\s{2,}')[-2].Trim()
    if ($idle -in @('none', '.')) { return 0 }
    $days = 0
    if ($idle -match '^(\d+)\+(.*)$') { $days = [int]$Matches[1]; $idle = $Matches[2] }
    if ($idle -match '^(\d+):(\d+)$') { return $days * 86400 + [int]$Matches[1] * 3600 + [int]$Matches[2] * 60 }
    if ($idle -match '^\d+$') { return $days * 86400 + [int]$idle * 60 }
    return $null
}

$os = Get-CimInstance Win32_OperatingSystem
$cpu = (Get-CimInstance Win32_Processor | Measure-Object -Property LoadPercentage -Average).Average
$disk = Get-PSDrive -Name P -ErrorAction SilentlyContinue
$body = @{
    agent_version = '1.0.0'
    cpu_percent   = [double]$cpu
    ram_used_mb   = [int](($os.TotalVisibleMemorySize - $os.FreePhysicalMemory) / 1024)
    disk_used_gb  = if ($disk) { [math]::Round($disk.Used / 1GB, 2) } else { $null }
    idle_seconds  = Get-IdleSeconds
} | ConvertTo-Json

Invoke-RestMethod -Method Post -Uri "$($cfg.api_base)/api/v1/agent/heartbeat" -Body $body `
    -ContentType 'application/json' -Headers @{ 'X-Agent-Token' = $cfg.token } -TimeoutSec 20 | Out-Null
