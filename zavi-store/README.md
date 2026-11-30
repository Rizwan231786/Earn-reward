# ZAVI COLLECTION

Two parts, two different looks:

| Part | File | Looks like |
|---|---|---|
| **Admin panel** | `admin.php` (+ `live-edit.php`) | Your original Germanyshop admin: same login, sidebar, New Post, All Posts, Orders, Reviews, Homepage, Visitors, Users, AI settings, live editor. Only the brand (ZAVI COLLECTION) and the product fields (clothing) changed. |
| **Customer website** | `index.php` | The junaidjamshed.com mobile storefront layout: category bar, MENU / centred logo / Search-Wishlist-Bag header, hero, Shop by Category slider, video campaign, Trending (with tabs), promo banners, Trending Fits, store/brand banner, newsletter, footer. |

## Install
1. Upload the whole `zavi-store` folder (admin.php, live-edit.php, index.php, `store/`, `assets/`, `uploads/`).
2. Create a MySQL database **`clothing_store_db`** (cPanel > MySQL Databases) and a user for it.
3. Put the database user/password in `store/config.php` — or, safer, copy that file **one folder above**
   your website folder as `zavi-config.php` (outside public_html); that copy is used automatically.
   Tables (prefixed `zv_`) are created on the first visit. Germanyshop data is never read or written.
4. Open `admin.php`, log in (`admin` / `admin123`) and **change `$ADMIN_PASS` and `$STAFF_PASS`** at the top of admin.php.
5. *Free AI Settings*: add your Groq (free) or Gemini/Claude key. Revoke the old Groq key that used to be in the file.
6. *Homepage* > **ZAVI Website**: upload your own banners, category photos and campaign video, set contact
   details, delivery charges and footer links, then **Save Website**.

## Adding a product (same workflow as Germanyshop)
1. **New Post** > type the **title** and choose the **photos**.
2. Press **AI Fill** (or write a Roman Urdu note and press *AI Se Karo Fill*). The AI now looks at the photos and fills
   title, description, details, clothing specs, features, highlights, category / sub-category, fabric (only if you
   named it), design, embroidery, care, SEO and tags.
3. AI never fills **price, stock, sizes or colours** — it only suggests colours it saw and usual sizes; click a
   suggestion to accept it. Prices or discounts the AI writes into text are removed automatically.
4. In **Clothing Details** choose sizes (stock per size optional, 0 = sold out), colours, SKU, *New In* / *Trending*.
5. Set the price in **Pricing**, then **Create Post**. The product appears on index.php immediately.

## How the data flows
- Products are saved by admin.php exactly as before (`data/posts.json`) and copied into `clothing_store_db`
  automatically whenever that file changes (`store/lib.php` > `zv_sync_products`). The website reads the database.
- Customers, wishlists, website orders, newsletter sign-ups and all homepage content live in `clothing_store_db`.
- A website order is **also** written to the admin's Orders list (one row per item, payment "cash"), so staff confirm
  it in *Orders* as usual. The status tag staff set there is what the customer sees in *Track My Order*.
- Stock goes down when an order is placed; a sold-out size cannot be ordered.

## Customer website features
Guest checkout (no login needed, Cash on Delivery, city list), optional account (register / login with email or
mobile / password reset by email / order history), wishlist, live search, collection pages with size / colour /
price / category / availability filters and sorting, product page (gallery, sizes, colours, size guide, quantity,
Add to Bag, Buy Now, fabric & details, delivery info), bag drawer, quick add from product cards, Track My Order,
editable info pages (About, Delivery, Returns, Payment, Privacy, Terms, Careers).

Password-reset emails use PHP `mail()`; most hosting supports it — if yours doesn't, the reset link cannot be emailed.

## Safety changes kept from the cleanup
- No card number / CVV collection anywhere (it was payment phishing). Payments: Cash on Delivery, JazzCash/Easypaisa transfer on the order page.
- Old passwords, API key, wallet numbers, real staff names/emails and the default payment account were removed.
- `store/`, `tests/` are blocked from the web by `.htaccess`; `uploads/` cannot run scripts.

## Tests (developer)
```
php tests/seed-demo.php            # demo products (refuses to overwrite real products)
node tests/mock-ai.js 8097 &       # fake AI for the admin test
ZV_GROQ_URL=http://127.0.0.1:8097/groq php -S 127.0.0.1:8095 &
node tests/e2e-storefront.js       # 28 checks: menu, search, wishlist, bag, guest checkout, stock, tracking, accounts, filters
node tests/e2e-admin.js            # 28 checks: Germanyshop New Post + AI Fill with photo -> clothing fields -> website
node tests/e2e-admin-store.js      # 12 checks: Homepage > ZAVI Website editor -> index.php
```
Demo photos in `assets/demo/` are from Unsplash (Unsplash License) — replace them with your own photography.
