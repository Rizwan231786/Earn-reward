# Windows guest scripts

These run **inside each user's Windows Server VM**. The backend sends them through Azure *managed* Run Command
(`app/services/guest_scripts.py`), passing secrets only as `protectedParameters`.

| Script | When | What |
|---|---|---|
| `bootstrap.ps1` | once, after the VM is first created | formats the persistent data disk as `P:`, enables RDP with NLA, restricts the RDP firewall rule to the gateway subnet, installs the agent |
| `readiness.ps1` | every start/restart | confirms `TermService` is running and 3389 is listening |
| `rotate_password.ps1` | every start/restart | sets a new random password for the `pocketpc` user (local admin of their own VM) |
| `agent.ps1` | every minute (scheduled task, SYSTEM) | heartbeat to `POST /api/v1/agent/heartbeat` with CPU, RAM, disk and RDP idle time |

The agent authenticates with a per-VM random token (stored hashed in the database). Idle time drives
automatic shutdown (`idle_timeout_minutes` of the user's plan).
