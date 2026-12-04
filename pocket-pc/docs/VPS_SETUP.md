# Pocket PC on a Windows VPS (no cloud API)

This is the low-cost first host: one manually installed **Windows Server** VPS (e.g. from freevps.info) runs both the
Windows desktop **and** the Pocket PC server (inside WSL/Ubuntu on the same machine). Pocket PC's gateway reaches
Remote Desktop over `127.0.0.1`, so RDP never has to be exposed to the internet; only HTTPS is.

```
Android app ──HTTPS/WSS 443──▶ VPS ┬─ WSL (Ubuntu): nginx → Pocket PC API/worker, PostgreSQL, Redis, guacd
                                   └─ Windows Server 2025 ◀── RDP via 127.0.0.1:3389 (from guacd)
```

## Before you start — security
* **Change the VPS administrator password now** (Ctrl+Alt+End → Change a password, or your provider's panel) if it was
  ever sent by email, chat or shared anywhere. Never put it in the app, GitHub or a chat.
* Pocket PC creates its own Windows account (`pocketpc`) with a random password that is **never displayed**; it is
  stored Fernet-encrypted in the server database and used only by the gateway. Phones never receive it.

## Limits of a single VPS (read this)
* **One Windows account = one desktop.** The host is reserved for the owner email you give the setup script; other
  Pocket PC users see “reserved for its owner” instead of sharing your desktop. Serving many users needs one machine
  (or one Windows account + RDS licensing) per user — that is what the cloud providers are for.
* **No management API:** Pocket PC cannot power the VPS on/off or reboot it. *Stop PC* ends the session (Windows keeps
  running; usage metering stops); *Restart* reconnects. Reboot from your provider's panel if Windows hangs.
* **Licensing:** the setup refuses to continue if Windows isn't activated. An *evaluation* licence is for testing only.
  Free VPS offers may be shared or short-lived — don't keep important files only there.

## Setup (≈30 minutes, can be done from an Android phone)
1. Install **Microsoft “Windows App”** (formerly Remote Desktop) from Google Play, add your VPS (IP + administrator
   user + password) and connect.
2. On the VPS: Start → right-click **Windows PowerShell** → **Run as administrator**, then run (one line):
   ```powershell
   irm https://raw.githubusercontent.com/Rizwan231786/Earn-reward/main/pocket-pc/windows-agent/vps/Setup-PocketPCVps.ps1 -OutFile $env:TEMP\ppc.ps1; powershell -ExecutionPolicy Bypass -File $env:TEMP\ppc.ps1 -OwnerEmail YOUR@EMAIL -Ref main
   ```
3. If it says **“RESTART the VPS”**: restart, reconnect, run the same line again.
4. At the end it prints the **server address** (`https://<your-ip>.sslip.io`), your login and a password — save them.
   It asks once for your Windows admin password to start Pocket PC automatically after reboots.
5. In the Pocket PC app: **Sign in → Server → enter the address → Check & save**, sign in, **START PC**, **OPEN DESKTOP**.
6. When it works, run the script again with `-LockDownRdp` to block RDP from the internet (use Pocket PC or your
   provider's console to reach the desktop afterwards).

What the script checks and reports: Windows Server edition and build, activation state (and evaluation days left),
Remote Desktop service/port/NLA, then `https://<name>/ready` from outside.

## Operating
| Task | How |
|---|---|
| Logs | in WSL: `/var/log/pocketpc/{api,worker,guacd}.log` |
| Restart services | `wsl -d Ubuntu-24.04 -u root -- /opt/pocketpc/start-all.sh --detach` |
| Update Pocket PC | rerun the setup line (it pulls the latest code and keeps your data and keys) |
| Rotate the Pocket PC Windows password | rerun the setup line |
| Change owner / add allowed users | admin panel → Cloud provider → Windows VPS host (save a new entry) |

## Moving to a paid cloud later (no APK rebuild)
The app only knows a **server address**; which machines run Windows is backend configuration.
* **Same server, new Windows host(s):** admin panel → Cloud provider → add the new host or Azure credentials, set
  `CLOUD_PROVIDER` (`static` → `azure`) in the server `.env`, restart services. Users keep their accounts, plans, files.
* **New server address:** users change it in the app (Sign in → Server), or publish a stable domain from the start
  (point a DNS name you own at the VPS instead of sslip.io, and move that name to the new server later).
* Per-user machines, auto start/stop and scaling come with `CLOUD_PROVIDER=azure` (see AZURE_SETUP.md).
