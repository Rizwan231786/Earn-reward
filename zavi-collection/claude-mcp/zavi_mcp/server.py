"""ZAVI COLLECTION - MCP server for Claude Desktop.

Claude Desktop (your Claude subscription) looks at the product photos itself,
writes the product content and saves it to your store through api.php.

Run:  python -m zavi_mcp.server        (stdio; Claude Desktop starts it for you)
      python -m zavi_mcp.server --check (connection self-test)
"""
from __future__ import annotations

import base64
import functools
import io
import json
import sys
import traceback
from pathlib import Path
from typing import Any, Optional

import anyio

try:  # MCP Python SDK 2.x
    from mcp.server.mcpserver import MCPServer as _Server
except ImportError:  # MCP Python SDK 1.x
    from mcp.server.fastmcp import FastMCP as _Server  # type: ignore
from mcp.types import ImageContent, TextContent

from . import __version__
from .client import MAX_UPLOAD_BYTES, StoreClient, StoreError
from .config import IMAGE_EXT, ensure_dirs, home, inbox, setup_logging

log = setup_logging()

WRITING_RULES = """ACCURACY RULES (the store enforces them too):
- Describe only what the title states or what is plainly visible in the photos. Never pretend you saw a photo you were not shown.
- Never invent: exact fabric composition (e.g. "100% cotton"), measurements, stock, available sizes, available colours,
  brand authenticity, country of origin, or any price. Never put a price or discount inside text.
- "fabric": only when the owner's title or message names it. If the photos merely suggest a fabric, leave "fabric" out and add
  a note to needs_confirmation, e.g. "Fabric looks like lawn - please confirm".
- "care": only general advice that follows from a fabric the owner confirmed.
- Embroidery / print / colour / design details: only what is visible.
- Sizes, colours, stock and prices are NEVER written by you. Ask the owner, then use set_sizes_colors / set_stock / set_pricing
  with owner_confirmed=true and exactly the values the owner gave.
- If unsure, leave it out and add a short note to needs_confirmation.

STYLE: polished British English for an international fashion brand (Pakistan, PKR). Confident, specific, no hype, no emojis.
"""

CONTENT_KEYS = """write_product_content "content" keys (send only the ones you can fill accurately):
 title (improved product title, max 90 chars; keep fabric/piece count the owner gave) · slug
 category, subcategory (exact names from list_categories) · gender (women | men | unisex)
 short_description (1-2 sentences) · description (2-4 short paragraphs, blank line between)
 highlights, selling_points, features (lists of 3-6 short items) · promo_text (one line)
 clothing_type · style · fabric · fabric_confidence ("stated_in_title" when the owner named it) · color_info · design_details
 embroidery_print · occasion · season · fit · care
 seo_title (<=60 chars) · meta_description (140-160 chars) · keywords (list) · image_alt (list, one per photo in order)
 tags (collection tags, list) · labels (suggestions: "New Arrival", "Featured", "Best Seller")
 suggested_sizes (list) · suggested_colors (list of {name, hex}) - shown to the owner as suggestions only
 price_min, price_max, price_note - optional PKR range shown as a suggestion only (0 when unknown)
 needs_confirmation (list of short notes for the owner) · image_observations (1-2 sentences on what you saw)
"""

INSTRUCTIONS = f"""ZAVI COLLECTION store manager. You create and manage products and orders in the owner's online clothing store.

ADD A PRODUCT (the owner gives a title + photos; no long prompt needed):
 1. store_status (first time in a conversation). Find the photos: list_inbox (photos in Documents/ZAVI_Store/inbox) or full paths
    the owner gives. Photos attached in the Claude chat are NOT on disk - ask the owner to save them in the inbox.
 2. create_product_draft(title, photo_paths). It uploads the photos to the store and SHOWS THEM TO YOU. Look at every photo.
 3. Call list_categories if you have not, then write_product_content(product_id, content, saw_photos=true) with every field you can
    fill accurately (see the rules). The store never overwrites text the owner wrote unless you pass replace_owner_text with the
    owner's agreement; it reports kept fields.
 4. Show the owner a short summary (title, category, key highlights) plus the store's safety notes, and ASK for: price (and sale
    price), sizes, colours and stock. Offer your suggested sizes/colours as ideas only.
 5. With the owner's answers: set_pricing, set_sizes_colors, set_stock (owner_confirmed=true, the owner's exact values).
 6. Give the owner the editor_url / preview_url. Publish only when the owner says so: publish_product(owner_confirmed=true).
    If the store lists publish_blockers, explain them.

Edits: update_product_section for the owner's own wording; undo_ai_changes reverts the last AI write. Orders: list_orders,
get_order, update_order_status (owner_confirmed=true only after the owner asks for that change).

{WRITING_RULES}
{CONTENT_KEYS}"""

mcp = _Server("zavi-collection", instructions=INSTRUCTIONS)


def tool(fn):
    """Register a tool: runs blocking work in a thread and turns errors into a readable result."""
    @functools.wraps(fn)
    async def wrapper(*args, **kwargs):
        try:
            return await anyio.to_thread.run_sync(functools.partial(fn, *args, **kwargs))
        except (StoreError, ConnectionError, ValueError, FileNotFoundError, PermissionError) as e:
            return {"ok": False, "error": str(e)}
        except Exception as e:  # noqa: BLE001
            log.error("tool %s failed: %s\n%s", fn.__name__, e, traceback.format_exc())
            return {"ok": False, "error": f"{type(e).__name__}: {e}", "log": str(home() / "logs" / "zavi_mcp.log")}
    return mcp.tool()(wrapper)


def _client() -> StoreClient:
    return StoreClient()


# ---------------------------------------------------------------- images
def _resolve(path: str) -> Path:
    p = Path(path).expanduser()
    if not p.is_absolute():
        p = inbox() / p
    if not p.exists():
        raise FileNotFoundError(f"Photo not found: {p}. Use list_inbox to see the available photos.")
    if p.suffix.lower() not in IMAGE_EXT:
        raise ValueError(f"{p.name} is not a JPG, PNG or WebP photo.")
    return p


def _for_upload(p: Path) -> tuple[bytes, str]:
    """Original file when it fits the store's limit; otherwise a high-quality resized JPEG (same photo, no edits)."""
    raw = p.read_bytes()
    if len(raw) <= MAX_UPLOAD_BYTES:
        return raw, p.name
    from PIL import Image, ImageOps
    im = ImageOps.exif_transpose(Image.open(io.BytesIO(raw))).convert("RGB")
    for side, q in ((3000, 90), (2400, 88), (1800, 85)):
        im2 = im.copy(); im2.thumbnail((side, side))
        out = io.BytesIO(); im2.save(out, "JPEG", quality=q, optimize=True)
        if out.tell() <= MAX_UPLOAD_BYTES:
            return out.getvalue(), p.stem + ".jpg"
    return out.getvalue(), p.stem + ".jpg"


def _preview(data: bytes, side: int = 1024) -> ImageContent:
    """Downsized JPEG for Claude to look at."""
    from PIL import Image, ImageOps
    im = ImageOps.exif_transpose(Image.open(io.BytesIO(data))).convert("RGB")
    im.thumbnail((side, side))
    out = io.BytesIO(); im.save(out, "JPEG", quality=85)
    return ImageContent(type="image", data=base64.b64encode(out.getvalue()).decode(), mimeType="image/jpeg")


def _text(obj: Any) -> TextContent:
    return TextContent(type="text", text=json.dumps(obj, ensure_ascii=False, indent=1))


# ---------------------------------------------------------------- tools: setup
@tool
def store_status() -> dict:
    """Check the connection to the ZAVI COLLECTION store and show where to put product photos. Call first in a conversation."""
    ensure_dirs()
    s = _client().call("status")
    s.pop("ok", None)
    return {"ok": True, "connected": True, **s, "inbox": str(inbox()), "mcp_version": __version__,
            "tip": "Put each product's photos in its own folder inside the inbox, e.g. inbox/lawn-suit/front.jpg"}


@tool
def list_inbox() -> dict:
    """List product photos in the local inbox folder (Documents/ZAVI_Store/inbox), grouped by sub-folder."""
    ensure_dirs()
    groups: dict[str, list[str]] = {}
    for f in sorted(inbox().rglob("*")):
        if f.is_file() and f.suffix.lower() in IMAGE_EXT:
            rel = f.relative_to(inbox())
            groups.setdefault(str(rel.parent) if str(rel.parent) != "." else "(inbox)", []).append(str(f))
    return {"ok": True, "inbox": str(inbox()), "folders": groups,
            "note": "Empty? Ask the owner to save the product photos into this folder (chat attachments are not saved to disk)." if not groups else ""}


@tool
def view_photos(photo_paths: list[str]) -> list:
    """Look at local photos (up to 6) before creating a product. Paths may be absolute or relative to the inbox."""
    out: list = []
    for p in photo_paths[:6]:
        f = _resolve(p)
        out += [_text({"photo": str(f)}), _preview(f.read_bytes())]
    return out or [_text({"ok": False, "error": "No photos given."})]


@tool
def list_categories() -> dict:
    """The store's categories. Use these exact names for category/subcategory."""
    return _client().call("categories")


# ---------------------------------------------------------------- tools: products
@tool
def create_product_draft(title: str, photo_paths: list[str]) -> list:
    """Create a DRAFT product from a title and the product photos (front, back, details; first = main photo).
    Uploads the original photos to the store and returns them so you can look at them before writing the content.
    Nothing is visible to customers until the owner publishes."""
    files = [_resolve(p) for p in photo_paths]
    if not files:
        raise ValueError("Give at least one product photo (see list_inbox).")
    if len(files) > 12:
        raise ValueError("At most 12 photos per product.")
    c = _client()
    d = c.call("draft_create", title=title)
    pid = d["id"]
    uploaded, failed, previews = [], [], []
    for f in files:
        try:
            data, name = _for_upload(f)
            c.upload(pid, f, data, name)
            uploaded.append(f.name)
            previews.append(_preview(data))
        except StoreError as e:
            failed.append(f"{f.name}: {e}")
    cats = c.call("categories")["categories"]
    info = {"ok": True, "product_id": pid, "editor_url": d["editor_url"], "photos_uploaded": uploaded, "photos_failed": failed,
            "categories": [x["name"] + (f" (under {x['parent']})" if x["parent"] else "") for x in cats],
            "next": "Look at the photos below, then call write_product_content(product_id, content, saw_photos=true). Follow the accuracy rules."}
    return [_text(info), *previews]


@tool
def view_product_photos(product_id: int) -> list:
    """Show the photos already stored for a product (for example one created in the web admin)."""
    c = _client()
    p = c.call("product", id=product_id)["product"]
    out: list = [_text({"product_id": product_id, "title": p["title"], "photos": len(p["images"])})]
    for img in p["images"][:6]:
        out.append(_preview(c.download(img["url"])))
    return out


@tool
def write_product_content(product_id: int, content: dict, saw_photos: bool, replace_owner_text: Optional[list[str]] = None) -> dict:
    """Save the product content you wrote (see the content keys in the instructions).
    saw_photos: true only if you actually looked at this product's photos in this conversation.
    replace_owner_text: field keys (e.g. ["name", "short_description"]) the OWNER agreed you may overwrite; otherwise
    anything the owner wrote is kept and reported back. Prices, stock, sizes and colours are refused here."""
    r = _client().call("ai_fill", id=product_id, fields=content, saw_images=bool(saw_photos), overwrite=replace_owner_text or [],
                       model="Claude (Claude Desktop)")
    p = r["product"]
    return {"ok": True, "saved_fields": r["applied"], "kept_owner_text": r["kept_owner_text"], "safety_notes": r["safety_notes"],
            "still_needed_from_owner": p["publish_blockers"], "suggestions_shown_to_owner": p["ai_suggestions"],
            "editor_url": p["editor_url"], "preview_url": p["preview_url"],
            "next": "Summarise for the owner and ask for price, sizes, colours and stock. Mention kept_owner_text if not empty."}


@tool
def get_product(product_id: int) -> dict:
    """Full details of one product: content, photos, sizes/colours, stock per variant, prices, publish blockers and links."""
    return _client().call("product", id=product_id)


@tool
def list_products(status: str = "", search: str = "", page: int = 1) -> dict:
    """List products. status: "" (all) | "draft" | "published". search: words in the title or SKU."""
    return _client().call("products", status=status, q=search, page=page)


@tool
def update_product_section(product_id: int, section: str, values: dict) -> dict:
    """Change product text exactly as the owner asks (the owner's own wording - it becomes theirs and AI won't overwrite it).
    section: basic {title, slug, sku, gender, clothing_type, style} | description {short_description, description, highlights,
    selling_points, features, promo_text} | specs {fabric, care, fit, specifications, color_info, design_details,
    embroidery_print, occasion, season} | seo {seo_title, meta_description, keywords} | organization {categories, tags, labels}.
    Only the keys you send change."""
    return _client().call("update_section", id=product_id, section=section, values=values)


@tool
def set_pricing(product_id: int, price: float, owner_confirmed: bool, sale_price: Optional[float] = None) -> dict:
    """Set the original price and optional sale price in PKR - ONLY values the owner gave you. owner_confirmed must be true."""
    return _client().call("set_pricing", id=product_id, price=price, sale_price=sale_price if sale_price else "", owner_confirmed=owner_confirmed)


@tool
def set_sizes_colors(product_id: int, sizes: list[str], colors: list[dict], owner_confirmed: bool, starting_stock: int = 0) -> dict:
    """Set the sizes and colours the owner confirmed. colors: [{"name": "Mint", "hex": "#BFE3D0"}] (empty list = no colour choice).
    Every size x colour becomes a variant. starting_stock: stock for new variants if the owner gave one number."""
    return _client().call("set_sizes_colors", id=product_id, sizes=sizes, colors=colors, starting_stock=starting_stock, owner_confirmed=owner_confirmed)


@tool
def set_stock(product_id: int, owner_confirmed: bool, stock: Optional[dict] = None, all_variants: Optional[int] = None) -> dict:
    """Set stock the owner gave. stock: {"Mint / Medium": 5, "Large": 3} (variant label or size) or all_variants: one number for every
    variant. Marks the inventory as confirmed."""
    return _client().call("set_stock", id=product_id, stock=stock or {}, all_variants=all_variants, owner_confirmed=owner_confirmed)


@tool
def publish_product(product_id: int, owner_confirmed: bool, publish: bool = True) -> dict:
    """Publish (publish=true) or unpublish a product. Only when the owner asks. The store blocks publishing until prices and stock
    are confirmed and a photo exists, and returns what is missing."""
    return _client().call("publish", id=product_id, publish=publish, owner_confirmed=owner_confirmed)


@tool
def undo_ai_changes(product_id: int) -> dict:
    """Undo the most recent AI content write on this product (restores the previous values)."""
    return _client().call("ai_undo", id=product_id)


@tool
def set_main_photo_order(product_id: int, image_ids: list[int]) -> dict:
    """Reorder the product's photos; the first id becomes the main photo. Image ids come from get_product."""
    return _client().call("images_order", id=product_id, order=image_ids)


# ---------------------------------------------------------------- tools: orders
@tool
def list_orders(status: str = "", limit: int = 20) -> dict:
    """Recent orders. status: "" | pending | confirmed | processing | shipped | delivered | cancelled | returned."""
    return _client().call("orders", status=status, limit=limit)


@tool
def get_order(order_number: str) -> dict:
    """One order with items, customer details, totals and status history."""
    return _client().call("order", number=order_number)


@tool
def update_order_status(order_number: str, status: str, owner_confirmed: bool, note: str = "") -> dict:
    """Change an order's status when the owner asks (cancelling/returning puts stock back; customers with email are notified)."""
    return _client().call("order_status", number=order_number, status=status, note=note, owner_confirmed=owner_confirmed)


@tool
def get_writing_guide() -> dict:
    """The accuracy rules and the content keys for write_product_content."""
    return {"ok": True, "rules": WRITING_RULES, "content_keys": CONTENT_KEYS}


def main() -> None:
    ensure_dirs()
    if "--check" in sys.argv:
        try:
            s = StoreClient().call("status")
            print(json.dumps({"ok": True, "store": s.get("store"), "url": s.get("store_url"), "products": s.get("products"), "inbox": str(inbox())}))
            sys.exit(0)
        except (StoreError, ConnectionError) as e:
            print(json.dumps({"ok": False, "error": str(e)}))
            sys.exit(1)
    log.info("ZAVI COLLECTION MCP %s starting (home=%s)", __version__, home())
    mcp.run()


if __name__ == "__main__":
    main()
