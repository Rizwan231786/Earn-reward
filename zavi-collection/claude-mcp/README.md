# ZAVI COLLECTION × Claude Desktop (MCP)

Claude Desktop ko apne store se connect karein. Phir aap sirf itna likhein:

> **"inbox ki lawn-suit photos se product bana do: Premium Embroidered Lawn 3-Piece Suit"**

Claude khud photos **dekhta** hai, saari details likhta hai (title, description, highlights, category, embroidery, SEO, tags…), aur store mein **draft** bana deta hai. Price, sizes, colours aur stock woh **aap se poochta** hai — khud nahi banata. Publish sirf aap ke kehne par hota hai.

Ye aap ki **Claude subscription** se chalta hai — koi API key ya alag bill nahi.

```
Claude Desktop ──MCP──► zavi_mcp (aap ke PC par) ──HTTPS + token──► store/api.php ──► clothing_store_db
                         photos: Documents\ZAVI_Store\inbox
```

---

## Setup (Windows, ek dafa)

1. **Store par** `api.php` upload hona chahiye (naye zip mein shamil hai) aur store **https://** par ho.
2. Store admin mein: **Settings → Claude Desktop (MCP) → Create connection token**. Token copy karein (sirf ek dafa dikhta hai).
3. Is `claude-mcp` folder ko PC par kisi pakki jagah rakhein, e.g. `C:\Tools\ZAVI_Claude`.
4. **`install.bat`** double-click karein. Python 3.10+ chahiye (na ho to: `winget install -e --id Python.Python.3.12`).
   Ye install karke poochega *"Connect to your store now?"* → **Y** → store address aur token paste karein.
   Connection test hota hai, phir Claude Desktop ki config mein entry add hoti hai (pehle backup banta hai, aap se pooch kar).
5. Claude Desktop ko **poori tarah band** karein (tray icon → Quit) aur dobara kholein. 🔨 tools menu mein *zavi-collection* nazar aayega.

Baad mein token badalna ho to sirf **`connect.bat`** chalayein.

## Roz ka istemal

1. Product ki photos `Documents\ZAVI_Store\inbox\<product-name>\` mein save karein (front, back, close-up).
   > Claude chat mein attach ki hui photos disk par save **nahi** hotin — inbox folder use karein.
2. Claude Desktop mein likhein, misal ke taur par:
   - *"inbox ke lawn-suit folder se product bana do: Premium Embroidered Lawn 3-Piece Suit"*
   - Claude draft bana kar summary dikhayega aur poochega: *price? sale price? sizes? colours? stock?*
   - Aap jawab dein: *"Price 8500, sale 7900, sizes S M L, colour Red, har size ka stock 5"*
   - *"Publish kar do"* → product live.
3. Aur bhi:
   - *"Aaj ke pending orders dikhao"* · *"Order ZC-261130-04821 ki details"* · *"Is order ko confirmed kar do"*
   - *"Product 25 ka description thora chhota kar do"* · *"Last AI change undo kar do"*
   - *"Jo products draft mein hain unki list"*

## Safety (store khud enforce karta hai)

- AI **kabhi** price, stock, sizes ya colours nahi likh sakta. Ye sirf `owner_confirmed=true` ke saath aur aap ki di hui values se set hotay hain.
- Aap ka likha hua text (jaise aap ka title) AI overwrite nahi karta — Claude pehle aap se poochta hai.
- Description mein ghalat price, "100% cotton" jaisi composition, measurements ya "made in…" claims khud hi nikal diye jaate hain.
- Publish tabhi hota hai jab price confirm, stock confirm aur kam az kam ek photo ho. Order status badalna bhi aap ki ijazat se.
- Token sirf hash ki shakal mein store mein save hota hai. **Disconnect** button se foran band ho jata hai. Token PC par `Documents\ZAVI_Store\connection.json` mein hai — ise share na karein.

## Tools (Claude ke liye)

`store_status`, `list_inbox`, `view_photos`, `list_categories`, `create_product_draft`, `view_product_photos`, `write_product_content`, `get_product`, `list_products`, `update_product_section`, `set_pricing`, `set_sizes_colors`, `set_stock`, `publish_product`, `undo_ai_changes`, `set_main_photo_order`, `list_orders`, `get_order`, `update_order_status`, `get_writing_guide`.

## Manual Claude Desktop config

`%APPDATA%\Claude\claude_desktop_config.json` (Microsoft Store build: `%LOCALAPPDATA%\Packages\Claude_*\LocalCache\Roaming\Claude\`):

```json
{
  "mcpServers": {
    "zavi-collection": {
      "command": "C:\\Tools\\ZAVI_Claude\\.venv\\Scripts\\python.exe",
      "args": ["-m", "zavi_mcp.server"],
      "env": { "PYTHONIOENCODING": "utf-8", "PYTHONUTF8": "1" }
    }
  }
}
```

## Masla ho to

- `.venv\Scripts\python.exe -m zavi_mcp.server --check` — connection test (store name aur products count dikhata hai).
- "Invalid or revoked token" → admin mein naya token banayein, `connect.bat` chalayein.
- "Use https://" → cPanel mein SSL (AutoSSL / Let's Encrypt) on karein.
- HTTP 404 → store address ghalat hai ya `api.php` upload nahi hua.
- Log: `Documents\ZAVI_Store\logs\zavi_mcp.log`.

## Tests

`ZAVI_TEST_STORE_URL=… ZAVI_TEST_TOKEN=… python -m pytest tests` — real stdio session (bilkul Claude Desktop ki tarah) chala kar draft → photos → content → price/stock → publish → orders check karta hai.
