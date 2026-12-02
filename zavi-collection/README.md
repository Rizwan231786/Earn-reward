# ZAVI COLLECTION — Clothing Store (PHP + MySQL)

A complete fashion store with a Shopify-style admin and an AI product writer.
It uses its own independent MySQL database, **`clothing_store_db`**. It never reads or writes any older store's database or JSON files.

| File | Role |
|---|---|
| `index.php` | Storefront: home, collections, search, product page, quick view, bag, **guest or account checkout**, order confirmation, **order tracking**, **customer accounts** (dashboard, orders, addresses, profile, password reset), wishlist, policy pages |
| `admin.php` | Installer, admin login and dashboard: orders, **products (AI creation + section editor)**, categories, inventory, customers, discounts, reviews, store content, settings (**AI**, **email**), team |
| `live-edit.php` | Live visual editor (also a library used by `index.php` and `admin.php`) |

Supporting code: `app/core.php` (engine), `app/admin-products.php` (product workflow), `app/store-api.php` + `mcp.php` (Claude connector), `app/ai.php` (AI providers), `app/mail.php` (email), `config/config.php`, `install/schema.sql`, `assets/`, `uploads/`.

---

## 1. Install

**cPanel:** upload the zip into an empty folder in `public_html`, extract, open the site. Setup starts automatically: (1) enter the database details from cPanel → *Manage My Databases* (database + user with ALL PRIVILEGES), (2) create the owner account. If anything is blank, open `check.php`; delete it once the store works.

**XAMPP:** copy the folder to `htdocs/zavi-collection`, start Apache + MySQL, open `http://localhost/zavi-collection/admin.php`. The installer creates `clothing_store_db` and all tables.

Upgrading an older install of this store is automatic: new tables/columns are added the first time a page loads (`cs_migrate()`); existing products are marked as price/stock-confirmed.

## 2. AI product creation (Products → Add New Product)

**Title + photos → AI GENERATE PRODUCT → auto-filled sections → review → save/publish.**

1. The first screen asks only for a **product title** and **photos** (drag & drop, preview, reorder, choose the main photo, remove).
2. When both are present, **AI GENERATE PRODUCT** lights up. A draft is created and the photos are stored first, so nothing is lost if the AI call fails. (*Create manually* skips AI.)
3. The AI reads the title **and the photos** (when the chosen model supports images) and drafts: improved title, URL handle, category/subcategory, gender, short + detailed description, highlights, selling points, features, promo text, clothing type, style, colour, design, embroidery/print, occasion, season, fit, care (only when known), SEO title, meta description, keywords, image alt texts, collection tags, and suggestions for labels, sizes, colours and a price range.
4. The editor has 10 independent sections — Basic Information, Product Description, Pricing, Product Images, Colors & Sizes, Inventory, Product Specifications, SEO Settings, Product Organization, Publishing Settings — each with its own **Save**, a completion indicator and *AI draft* markers on AI-written fields.
5. Per-section AI actions: *Regenerate title*, *Improve description*, *Generate product highlights*, *Improve specifications*, *Generate SEO*, *Suggest tags*. Plus *Regenerate all*, *Undo AI changes*, *Preview*, *Save as draft*, *Publish*.

**Accuracy and safety rules (enforced in code, not just in the prompt):**
- AI never sets prices, stock, sizes or colours. Size/colour ideas appear as tap-to-add suggestions; a price range is shown as "AI suggestion — not applied".
- Fabric is filled only when the title states it; a visual guess becomes a "please confirm" note. Sentences mentioning prices, measurements, stock, origin, authenticity or fabric composition are removed automatically.
- AI only fills **empty fields or fields it wrote earlier**. Anything the admin typed is listed in a review dialog and replaced only if ticked. Every AI change is snapshotted for *Undo AI changes*.
- If the selected model cannot read images, only the title is sent and the editor says so ("The model did not see the photos").
- Publishing is blocked until the admin has **confirmed the prices**, **confirmed the stock**, added a photo and at least one sellable size/colour. AI content is never published automatically.
- Original photos are never replaced or altered by AI (no generative image editing is included).

## 3. AI settings (Settings → AI)

Providers: **Anthropic Claude** (default model `claude-opus-5-5`; Sonnet 5.5 / Haiku 5.5 for lower cost), **OpenAI** (a vision model such as `gpt-4o`), **Google Gemini** (`gemini-2.5-flash`), or any **OpenAI-compatible** endpoint (Groq, OpenRouter… — you state whether the model can read images). *Test connection* checks the key and reports whether the model can see photos.

**API keys are not stored in the database or the web folder.** They go to `secrets.php` (mode 0600) in a private folder: `private_dir` in `config/config.php` if set, otherwise `~/zavi-private-<id>` in your hosting account's home directory (above `public_html` on cPanel). If neither is writable the store falls back to `storage/private` with `.htaccess` protection and shows a warning. Keys are never echoed back (only the last 4 characters).

## 3a. Claude inside the admin (side panel)

Every admin page has a **✦ Claude** button (top right). It opens a chat panel next to the page — Claude works right there: *"is product ko complete karo"*, *"improve the description"*, *"pending orders dikhao"*. On a product it looks at the stored photos, fills every section, then asks you for price, sizes, colours and stock; the editor refreshes itself when Claude saves. Quick-action buttons cover the common jobs. Prices, stock, publishing and order changes always need your OK (same rules as everywhere).

It uses the Anthropic API key from **Settings → AI** (a website can only reach Claude through the API — claude.ai cannot be shown inside another website). Without a key the panel offers **Open Claude beside this page**: Claude opens in a window docked next to the admin with your request already written (uses your Claude subscription + the connector below), and the editor refreshes when Claude has changed the product.

The chat is stored per admin in the private folder; **New chat** starts over. Each request runs one Claude step, so it works within shared-hosting time limits.

## 3b. Claude connector (MCP) — runs inside the website, nothing to install

`mcp.php` is a Model Context Protocol server built into the store. Claude (claude.ai or Claude Desktop) connects to it with **one link** — no Python, no programs on your computer, and it uses your Claude plan instead of an API key.

**Connect (once):**
1. Admin → **Settings → Claude connector** → **Create connector link** → **Copy** (the link is shown only once; it contains a private key).
2. In Claude: **Settings → Connectors → Add custom connector** → name `ZAVI COLLECTION`, URL = the link → **Add** (leave the OAuth fields empty).
3. In a chat, make sure *ZAVI COLLECTION* is switched on in the tools menu. Try *"store status check karo"*.

**Add a product with Claude:** Products → Add New Product → title + photos → **Create manually**. Then tell Claude *"product #ID complete karo"* (or *"drafts ka content likh do"*). Claude views the photos stored on the website, writes every section, asks you for price, sizes, colours and stock, and publishes only when you say so. Claude can also add photos from direct image links. It can list orders and change a status after you ask.

**Safety:** the same rules as the web AI are enforced on the server (`app/store-api.php`): prices, sizes, colours, stock, publishing and order changes need your confirmation; your own text is never overwritten without your agreement; invented prices/composition are removed. HTTPS is required. Only a hash of the key is stored; **Disconnect** (or creating a new link) cancels the old link immediately. Photo links pointing to private/internal addresses are refused.

`api.php` exposes the same actions as a JSON API (Bearer key) for advanced use.

## 4. Customers, guest checkout and tracking

- Accounts are **optional**. Register with name, mobile, email and password; sign in with **email or mobile number**. Passwords use `password_hash()`; accounts lock for 15 minutes after 6 wrong passwords; logins and resets are rate-limited.
- **Forgot password** emails a single-use link valid for 60 minutes (only a SHA-256 hash of the token is stored).
- Account dashboard: overview, order history with status timeline, delivery addresses (add/edit/default/remove), account details, password change, wishlist.
- **Checkout** shows *Continue as Guest* and *Login to Your Account*. Guests never need an account.
- Guest orders are stored in the same `orders` table with `customer_id = NULL`, `checkout_type = 'guest'` and the guest's details on the order. Logged-in orders carry the customer's id.
- Order numbers look like `ZC-261130-04821`. Guests can track any time at **Track an order** with the order number **plus the mobile number used at checkout**.

## 5. Email (Settings → Email)

Branded ZAVI COLLECTION templates for order confirmation (customer + store), status updates (confirmed, shipped, delivered, cancelled), password reset and welcome. Transports: PHP `mail()` (most cPanel hosts), SMTP (STARTTLS/SSL, password kept in the private folder), or *Log only* (writes `.eml` files to the private `outbox` folder — for testing). Every attempt is listed in Settings → Email. Set **Store website address** so links in emails are correct.

## 6. Mobile navigation

The drawer opens from the hamburger and closes with the × button, a link tap, a tap outside, the Escape key, resizing to desktop, or the browser Back button. It locks background scrolling (iOS-safe), restores the scroll position, traps keyboard focus, sits above every other layer, and the code checks for every element so a missing element never causes a JavaScript error. Items: Home, New Arrivals, Men, Women, Categories (expandable), Sale, My Account, Wishlist, Cart (+ Track an order).

## 7. Database (`install/schema.sql`)

`admins`, `customers`, `addresses`, `categories`, `products`, `product_categories`, `product_images`, `product_sizes`, `product_colors`, `product_variants` (stock per size × colour), `inventory` (stock ledger), `carts`, `cart_items`, `orders`, `order_items`, `order_status_history`, `coupons`, `reviews`, `store_settings`, `banners`, `wishlists`, `newsletter_subscribers`, `password_resets`, `product_ai_history`, `rate_limits`, `email_log`. Placing an order locks each variant row, re-checks stock, deducts it and logs it in one transaction; cancelling/returning restores stock once.

## 8. Security notes

PDO prepared statements everywhere; CSRF tokens on every form and AJAX call; output escaping; uploads validated by MIME/size/dimensions and re-encoded through GD with random names; `uploads/` cannot execute scripts; hardened sessions; staff accounts can only use orders/customers/inventory (also enforced on POST actions); guest order pages need a secret token or order number + phone.

## 9. Automated tests

`tests/e2e.js` drives a real browser (Playwright/Chromium with iPhone, Pixel, Galaxy and iPad device profiles) and checks the database directly. `tests/mock-ai-server.js` stands in for the AI provider APIs during tests and records what the store sends (so the tests can prove photos are really attached). Not needed on your server — the `tests/` folder is excluded from the deploy zip.

```
node tests/mock-ai-server.js &          # port 9911
ZAVI_AI_ENDPOINT_ANTHROPIC=http://127.0.0.1:9911 php -S 127.0.0.1:8080   # in the store folder
BASE=http://127.0.0.1:8080 PRIVATE_DIR=<private dir> node tests/e2e.js
ZAVI_CONNECTOR_URL='http://127.0.0.1:8080/mcp.php?key=…' python -m pytest tests/test_mcp_connector.py   # official MCP SDK client
BASE=http://127.0.0.1:8080 MOCK_AI_LOG=… node tests/e2e-claude-panel.js     # admin Claude panel
```

## 10. Admin password reset

Another owner can disable/re-add an account in Settings → Team. Or generate a hash with `php -r "echo password_hash('NewPassword123', PASSWORD_DEFAULT);"` and run `UPDATE admins SET password_hash='<hash>', failed_logins=0, locked_until=NULL WHERE email='you@example.com';`

Demo photos in `assets/seed/` are from Unsplash (Unsplash License). Replace them with your own photography before going live. Demo codes: `WELCOME10`, `FLAT500`.
