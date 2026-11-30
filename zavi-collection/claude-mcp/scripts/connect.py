"""Connect this computer to your ZAVI COLLECTION store, then register the tools in Claude Desktop.

1. In your store: Admin -> Settings -> Claude Desktop -> "Create connection token".
2. Run connect.bat and paste the store address and the token.
"""
from __future__ import annotations

import getpass
import sys
from pathlib import Path

sys.path.insert(0, str(Path(__file__).resolve().parents[1]))
from zavi_mcp.client import StoreClient, StoreError  # noqa: E402
from zavi_mcp.config import ensure_dirs, inbox, normalise_url, save_connection  # noqa: E402


def main() -> int:
    print("ZAVI COLLECTION - connect Claude Desktop to your store\n")
    url = normalise_url(input("Store address (e.g. https://www.zavicollection.com/): ").strip())
    tok = getpass.getpass("Connection token from Admin -> Settings -> Claude Desktop (input hidden): ").strip()
    if not url or not tok:
        print("Both are needed. Nothing was saved.")
        return 1
    print(f"Testing {url}api.php ...")
    try:
        s = StoreClient(url, tok).call("status")
    except StoreError as e:
        print(f"[X] {e}\nNothing was saved.")
        return 1
    f = save_connection(url, tok)
    ensure_dirs()
    print(f"[OK] Connected to {s['store']} ({s['products']} products, {s['pending_orders']} pending orders).")
    print(f"     Saved to {f} (readable only by you).")
    print(f"     Put product photos in: {inbox()}\n")
    from configure_claude_desktop import main as register  # same folder
    return register([])


if __name__ == "__main__":
    sys.exit(main())
