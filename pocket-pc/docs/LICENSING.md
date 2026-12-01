# Windows licensing prerequisites

Pocket PC must never bypass Windows licensing. Before enabling commercial provisioning the operator must confirm,
with qualified licensing/legal advice:

1. **OS license** — Pocket PC provisions *Windows Server (Desktop Experience)* using cloud **license-included** images
   (Azure pay-as-you-go / AWS license-included). The Windows Server license cost is part of the VM price.
2. **End-user remote access** — giving members of the public interactive desktops on Windows Server normally
   requires **Remote Desktop Services Subscriber Access Licenses (RDS SALs)**, reported monthly through a
   **Microsoft SPLA** (Services Provider License Agreement) reseller. The 2 built-in "administrative" RDP sessions
   are not licensed for this use.
3. **Windows 10/11 client** — not offered. Multi-tenant hosting of Windows client OS for arbitrary consumers is only
   possible through Microsoft's own programmes (Azure Virtual Desktop / Windows 365) with per-user entitlements.
4. **Microsoft Office or other software** — never pre-installed unless licensed for SPLA; users install their own
   software under their own licenses.

The backend enforces an explicit gate: real-provider provisioning (Phase 3) refuses to run until
`LICENSING_ACKNOWLEDGED=true` is set by the operator, and the development provider is refused in production.
