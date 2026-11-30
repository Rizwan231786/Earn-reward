"""End-to-end test: Claude Desktop's view of the store.

Starts the MCP server over stdio exactly as Claude Desktop does, then plays Claude's part:
photos -> draft -> look at photos -> write content -> owner's prices/sizes/stock -> publish -> orders.
Needs a running store:  ZAVI_TEST_STORE_URL=http://127.0.0.1:8080/  ZAVI_TEST_TOKEN=zvc_...
"""
from __future__ import annotations

import json
import os
import shutil
import sys
from pathlib import Path

import anyio
import pytest

ROOT = Path(__file__).resolve().parents[1]
URL = os.environ.get("ZAVI_TEST_STORE_URL")
TOKEN = os.environ.get("ZAVI_TEST_TOKEN")
SEED = ROOT.parent / "assets" / "seed"
pytestmark = pytest.mark.skipif(not (URL and TOKEN), reason="set ZAVI_TEST_STORE_URL and ZAVI_TEST_TOKEN")


def j(res):
    return json.loads(res.content[0].text)


def test_claude_desktop_flow(tmp_path):
    from mcp import ClientSession, StdioServerParameters
    from mcp.client.stdio import stdio_client

    home = tmp_path / "ZAVI_Store"
    (home / "inbox" / "lawn-suit").mkdir(parents=True)
    for i, name in enumerate(["p-floral-dress.jpg", "p-red-maxi.jpg"]):
        shutil.copy(SEED / name, home / "inbox" / "lawn-suit" / f"{i + 1}-{name}")

    async def run():
        env = {**os.environ, "ZAVI_HOME": str(home), "ZAVI_STORE_URL": URL, "ZAVI_STORE_TOKEN": TOKEN}
        params = StdioServerParameters(command=sys.executable, args=["-m", "zavi_mcp.server"], cwd=str(ROOT), env=env)
        async with stdio_client(params) as (r, w):
            async with ClientSession(r, w) as s:
                init = await s.initialize()
                assert "ACCURACY RULES" in init.instructions and "owner_confirmed" in init.instructions
                names = {t.name for t in (await s.list_tools()).tools}
                assert {"store_status", "list_inbox", "create_product_draft", "write_product_content", "set_pricing", "set_sizes_colors",
                        "set_stock", "publish_product", "list_orders", "get_order", "update_order_status", "undo_ai_changes"} <= names

                st = j(await s.call_tool("store_status", {}))
                assert st["ok"] and st["store"] == "ZAVI COLLECTION"
                inbox = j(await s.call_tool("list_inbox", {}))
                photos = inbox["folders"]["lawn-suit"]
                assert len(photos) == 2

                # 1. draft from title + photos; the photos come back as images for Claude to look at
                res = await s.call_tool("create_product_draft", {"title": "Premium Embroidered Lawn 3-Piece Suit", "photo_paths": photos})
                info = j(res)
                assert info["ok"] and info["photos_uploaded"] and not info["photos_failed"]
                assert sum(1 for c in res.content if c.type == "image") == 2
                pid = info["product_id"]

                # 2. Claude writes the content (including things the store must refuse or clean)
                bad = j(await s.call_tool("write_product_content", {"product_id": pid, "saw_photos": True, "content": {"title": "X", "price": 5000}}))
                assert bad["ok"] is False and "cannot be written by AI" in bad["error"]
                content = {
                    "title": "Premium Embroidered Lawn Three-Piece Suit", "category": "Dresses", "gender": "women",
                    "short_description": "An embroidered three-piece suit with a printed dupatta.",
                    "description": "Tonal embroidery runs along the neckline.\n\nIt is 100% cotton and costs Rs. 4,999 today.\n\nPair it with block heels.",
                    "highlights": ["Embroidered neckline", "Printed dupatta"], "clothing_type": "3-piece suit", "occasion": "Eid",
                    "fabric": "Lawn", "fabric_confidence": "stated_in_title", "care": "Gentle hand wash",
                    "seo_title": "Embroidered Lawn 3-Piece Suit", "meta_description": "Shop the embroidered lawn three-piece suit with a printed dupatta.",
                    "keywords": ["lawn suit", "eid suit"], "image_alt": ["Front view", "Back view"], "tags": ["Lawn Collection"],
                    "suggested_sizes": ["S", "M", "L"], "suggested_colors": [{"name": "Red", "hex": "#C0392B"}], "needs_confirmation": ["Confirm dupatta fabric"],
                }
                w = j(await s.call_tool("write_product_content", {"product_id": pid, "content": content, "saw_photos": True}))
                assert w["ok"]
                assert any(k["field"] == "name" for k in w["kept_owner_text"]), "owner's own title must be kept unless agreed"
                assert any("removed automatically" in n for n in w["safety_notes"])
                p = j(await s.call_tool("get_product", {"product_id": pid}))["product"]
                assert p["title"] == "Premium Embroidered Lawn 3-Piece Suit"            # owner's title kept
                assert "Rs." not in p["description"] and "100%" not in p["description"]
                assert p["fabric"] == "Lawn" and p["categories"] and p["price"] is None and p["sizes"] == []
                assert p["status"] == "draft" and p["images"][0]["alt"] == "Front view"
                # owner agrees to the improved title
                w2 = j(await s.call_tool("write_product_content", {"product_id": pid, "content": {"title": content["title"]}, "saw_photos": True, "replace_owner_text": ["name"]}))
                assert "Title" in w2["saved_fields"]

                # 3. publishing is refused without owner confirmation, then blocked until prices/stock are confirmed
                assert j(await s.call_tool("publish_product", {"product_id": pid, "owner_confirmed": False}))["ok"] is False
                blk = j(await s.call_tool("publish_product", {"product_id": pid, "owner_confirmed": True}))
                assert blk["ok"] is False and "price" in blk["error"].lower()
                assert j(await s.call_tool("set_pricing", {"product_id": pid, "price": 8500, "owner_confirmed": False}))["ok"] is False
                assert j(await s.call_tool("set_pricing", {"product_id": pid, "price": 8500, "sale_price": 7900, "owner_confirmed": True}))["ok"]
                sc = j(await s.call_tool("set_sizes_colors", {"product_id": pid, "sizes": ["S", "M", "L"], "colors": [{"name": "Red", "hex": "#C0392B"}], "owner_confirmed": True}))
                assert len(sc["product"]["variants"]) == 3
                stk = j(await s.call_tool("set_stock", {"product_id": pid, "stock": {"M": 7}, "all_variants": 4, "owner_confirmed": True}))
                assert {v["label"]: v["stock"] for v in stk["product"]["variants"]} == {"Red / S": 4, "Red / M": 7, "Red / L": 4}
                pub = j(await s.call_tool("publish_product", {"product_id": pid, "owner_confirmed": True}))
                assert pub["ok"] and pub["product"]["status"] == "published"

                # 4. undo + section edit
                ed = j(await s.call_tool("update_product_section", {"product_id": pid, "section": "description", "values": {"promo_text": "Eid edit"}}))
                assert ed["ok"] and "Promotional text" in ed["changed"]

                # 5. orders
                orders = j(await s.call_tool("list_orders", {"limit": 5}))
                assert orders["ok"]
                if orders["orders"]:
                    o = j(await s.call_tool("get_order", {"order_number": orders["orders"][0]["number"]}))
                    assert o["ok"] and o["order"]["items"]
                    assert j(await s.call_tool("update_order_status", {"order_number": o["order"]["number"], "status": "confirmed", "owner_confirmed": False}))["ok"] is False

                # 6. photos stored on the store can be viewed again
                vp = await s.call_tool("view_product_photos", {"product_id": pid})
                assert sum(1 for c in vp.content if c.type == "image") == 2
    anyio.run(run)


def test_bad_token(tmp_path):
    from zavi_mcp.client import StoreClient, StoreError
    with pytest.raises(StoreError, match="Invalid or revoked token"):
        StoreClient(URL, "zvc_wrong").call("status")
