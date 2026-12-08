"""The website connector (mcp.php) tested with the official MCP Python SDK client over Streamable HTTP.

Runs the whole "Claude completes a product" flow, in both connection modes a client may use:
  auto   - newer clients: probe server/discover first, then fall back to the initialize handshake
  legacy - initialize handshake directly
Needs a running store and a connector link:  ZAVI_CONNECTOR_URL=http://127.0.0.1:8080/mcp.php?key=zvc_...
"""
from __future__ import annotations

import json
import os
import urllib.parse
import urllib.request
import uuid
from pathlib import Path

import anyio
import pytest

URL = os.environ.get("ZAVI_CONNECTOR_URL", "")
SEED = Path(__file__).resolve().parents[1] / "assets" / "seed"
pytestmark = pytest.mark.skipif(not URL, reason="set ZAVI_CONNECTOR_URL")


def j(res):
    assert res.content and res.content[0].type == "text", res
    return json.loads(res.content[0].text)


def upload_like_admin(pid: int, path: Path) -> None:
    """Simulates the owner adding a photo in the admin (via api.php with the same key)."""
    base = URL.split("mcp.php")[0]
    key = urllib.parse.parse_qs(urllib.parse.urlparse(URL).query)["key"][0]
    b = "b" + uuid.uuid4().hex
    body = (f"--{b}\r\nContent-Disposition: form-data; name=\"action\"\r\n\r\nimage_upload\r\n--{b}\r\nContent-Disposition: form-data; name=\"id\"\r\n\r\n{pid}\r\n"
            f"--{b}\r\nContent-Disposition: form-data; name=\"image\"; filename=\"{path.name}\"\r\nContent-Type: image/jpeg\r\n\r\n").encode() + path.read_bytes() + f"\r\n--{b}--\r\n".encode()
    req = urllib.request.Request(base + "api.php", data=body, method="POST", headers={"Authorization": f"Bearer {key}", "Content-Type": f"multipart/form-data; boundary={b}"})
    assert json.loads(urllib.request.urlopen(req).read())["ok"]


@pytest.mark.parametrize("mode", ["auto", "legacy"])
def test_connector_flow(mode):
    from mcp import Client

    async def run():
        async with Client(URL, mode=mode) as c:
            assert "ACCURACY RULES" in (c.instructions or "")
            names = {t.name for t in (await c.list_tools()).tools}
            assert {"store_status", "list_products", "get_product_photos", "create_product_draft", "write_product_content", "set_pricing",
                    "set_sizes_colors", "set_stock", "publish_product", "list_orders", "update_order_status"} <= names

            st = j(await c.call_tool("store_status", {}))
            assert st["ok"] and st["store"] == "ZAVI COLLECTION"

            # owner created a draft with title + photos in the admin (we simulate that)
            d = j(await c.call_tool("create_product_draft", {"title": f"Premium Embroidered Lawn 3-Piece Suit {mode}"}))
            pid = d["product_id"]
            for name in ("p-floral-dress.jpg", "p-red-maxi.jpg"):
                upload_like_admin(pid, SEED / name)
            drafts = j(await c.call_tool("list_products", {"needs_content": True}))
            assert any(p["id"] == pid for p in drafts["products"])

            # Claude looks at the photos stored on the website
            ph = await c.call_tool("get_product_photos", {"product_id": pid})
            assert sum(1 for x in ph.content if x.type == "image") == 2

            # links to private addresses are refused (SSRF protection)
            bad = j(await c.call_tool("add_photos_from_links", {"product_id": pid, "urls": ["http://127.0.0.1/secret.jpg"]}))
            assert bad["added"] == 0 and "not allowed" in bad["failed"][0]

            # prices can never be written as AI content
            r = await c.call_tool("write_product_content", {"product_id": pid, "content": {"price": 100}, "saw_photos": True})
            assert r.is_error and "cannot be written by AI" in r.content[0].text

            w = j(await c.call_tool("write_product_content", {"product_id": pid, "saw_photos": True, "content": {
                "title": "Premium Embroidered Lawn Three-Piece Suit", "category": "Dresses", "gender": "women",
                "short_description": "An embroidered three-piece suit with a printed dupatta.",
                "description": "Tonal embroidery runs along the neckline.\n\nOnly Rs. 4,999 this week.\n\nPair it with block heels.",
                "highlights": ["Embroidered neckline", "Printed dupatta"], "fabric": "Lawn", "fabric_confidence": "stated_in_title",
                "seo_title": "Embroidered Lawn 3-Piece Suit", "meta_description": "Shop the embroidered lawn three-piece suit with a printed dupatta.",
                "image_alt": ["Front view", "Back view"], "suggested_sizes": ["S", "M", "L"]}}))
            assert w["ok"] and any(k["field"] == "name" for k in w["kept_owner_text"])      # owner's title kept
            assert any("removed automatically" in n for n in w["safety_notes"])            # invented price removed
            p = j(await c.call_tool("get_product", {"product_id": pid}))["product"]
            assert "Rs." not in p["description"] and p["fabric"] == "Lawn" and p["price"] is None and p["status"] == "draft"

            # owner's answers
            assert (await c.call_tool("set_pricing", {"product_id": pid, "price": 8500, "owner_confirmed": False})).is_error
            assert (await c.call_tool("publish_product", {"product_id": pid, "owner_confirmed": True})).is_error   # blocked: no price/stock yet
            j(await c.call_tool("set_pricing", {"product_id": pid, "price": 8500, "sale_price": 7900, "owner_confirmed": True}))
            j(await c.call_tool("set_sizes_colors", {"product_id": pid, "sizes": ["S", "M", "L"], "colors": [{"name": "Red", "hex": "#C0392B"}], "owner_confirmed": True}))
            stk = j(await c.call_tool("set_stock", {"product_id": pid, "stock": {"M": 7}, "all_variants": 4, "owner_confirmed": True}))
            assert {v["label"]: v["stock"] for v in stk["product"]["variants"]} == {"Red / S": 4, "Red / M": 7, "Red / L": 4}
            pub = j(await c.call_tool("publish_product", {"product_id": pid, "owner_confirmed": True}))
            assert pub["product"]["status"] == "published"

            assert j(await c.call_tool("list_orders", {"limit": 3}))["ok"]
    anyio.run(run)


def test_wrong_key_is_refused():
    bad = URL.split("key=")[0] + "key=zvc_wrong"
    req = urllib.request.Request(bad, data=json.dumps({"jsonrpc": "2.0", "id": 1, "method": "tools/list"}).encode(), method="POST",
                                 headers={"Content-Type": "application/json", "Accept": "application/json, text/event-stream"})
    with pytest.raises(urllib.error.HTTPError) as e:
        urllib.request.urlopen(req)
    assert e.value.code == 401
