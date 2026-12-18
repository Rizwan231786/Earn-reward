# SAHAR — Clothing Store (PHP + MySQL)

A complete clothing e-commerce store built from the original `index.php`, `admin.php` and `live-edit.php`.
It uses a **new, independent MySQL database (`clothing_store_db`)**. It never reads, migrates or changes the old Germanyshop JSON data (`data/`) or any other database.

| File | Role |
|---|---|
| `index.php` | Storefront: home, collections, search, product page, quick view, bag, checkout, order confirmation, account, wishlist, policy pages, AJAX (cart, coupon, wishlist, newsletter, reviews) |
| `admin.php` | Installer, admin login and dashboard: orders, products, categories, inventory, customers, discount codes, reviews, store content, settings, team |
| `live-edit.php` | Live visual editor. Like the original, it is both a library that `index.php` and `admin.php` include (`le_*()` helpers) and an editor page |

Supporting folders: `app/core.php` (shared engine), `config/config.php` (database credentials), `install/schema.sql` + `install/seed.php`, `assets/` (CSS, JS, demo photos) and `uploads/` (your images).

---

## 0. Install on cPanel hosting

1. Upload the zip into an empty folder inside `public_html` (e.g. `public_html/clothingstore`) and Extract it there.
2. Open `https://your-domain/clothingstore/`. Setup starts automatically.
3. **Step 1, Connect your database:** in cPanel → *Manage My Databases*, create a database, create a user, and add the user to the database with **ALL PRIVILEGES**. Enter those details in the form. They are tested, then saved to `config/database.php`.
4. **Step 2, Install:** create your owner account (and optionally load the demo collection).

If a page is blank or shows an error, open `https://your-domain/clothingstore/check.php`. It lists your PHP version, missing extensions, unwritable folders and the database status. Delete it once the store works.

Once installed, the database form is locked. It never appears again, even if MySQL is briefly down.

## 1. Run it locally with XAMPP

1. Install XAMPP, then start **Apache** and **MySQL** from the XAMPP Control Panel.
2. Copy the whole `clothing-store` folder to `C:\xampp\htdocs\clothing-store` (on macOS: `/Applications/XAMPP/htdocs/clothing-store`).
3. Open **http://localhost/clothing-store/admin.php**.
4. The installer creates the `clothing_store_db` database and all its tables. Enter your name, email and a password of at least 10 characters. This becomes the **owner** admin account. Leave "Add the demo collection" ticked if you want sample products.
5. You are signed in to the dashboard. The storefront is at **http://localhost/clothing-store/**.

The default `config/config.php` uses XAMPP's defaults: user `root` with an empty password on `127.0.0.1:3306`. If your MySQL is set up differently, edit `config/config.php`. This is the only file that holds credentials, and `.htaccess` blocks it from the web.

**Manual install (optional):** in phpMyAdmin, create `clothing_store_db` (utf8mb4), import `install/schema.sql`, then open `admin.php` to create the owner account.

**Clean URLs** (`/product/linen-shirt`, `/collections/men`) turn on automatically when Apache `mod_rewrite` is enabled, which is the XAMPP default. Without it, the store uses `index.php?route=…` links and still works.

**Uploads:** each image can be up to 5 MB. If uploads fail, raise `upload_max_filesize` and `post_max_size` in `php.ini`, or `max_upload_mb` in the config. The `uploads/` folder must be writable.

## 2. Admin accounts

- **Owner:** has full access. Created by the installer.
- **Staff:** can only see the dashboard, orders, customers and inventory. Add staff in *Settings → Team*.
- Passwords are stored with `password_hash()`. After 5 wrong attempts an account is locked for 15 minutes.

**Reset an admin password:** run this PHP one-liner to get a hash:
`php -r "echo password_hash('NewPassword123', PASSWORD_DEFAULT);"`
Then in phpMyAdmin run: `UPDATE admins SET password_hash='<hash>', failed_logins=0, locked_until=NULL WHERE email='you@example.com';`

## 3. Database schema (`install/schema.sql`)

`admins`, `customers`, `addresses`, `categories`, `products`, `product_categories`, `product_images`, `product_sizes`, `product_colors`, `product_variants` (one row per size × colour; **stock lives here**), `inventory` (a ledger of every stock movement), `carts`, `cart_items`, `orders`, `order_items` (snapshot of name, size, colour and price), `order_status_history`, `coupons`, `reviews`, `store_settings`, `banners`, `wishlists`, `newsletter_subscribers`.

All tables use InnoDB with foreign keys and indexes. Placing an order runs in one transaction: it locks each variant row, re-checks stock, writes the order, deducts stock, logs the movements, counts the coupon use and empties the bag. Marking an order Cancelled or Returned puts its stock back once. Re-opening the order takes the stock again.

## 4. Live editor

Go to *Admin → Live editor*, or open `live-edit.php` directly. You can click any outlined element in the preview:

- **Text:** headings, banner copy, announcements and footer text are saved to the real data (banners and settings).
- **Images:** replace the hero, campaign or story photo.
- **Style:** colour, background, size, weight, spacing, alignment, case and font. Styles are saved **per device**: desktop, tablet (≤1024px) or mobile (≤640px).
- **Sections tab:** show or hide homepage sections. This is the same setting as *Store content → Homepage sections*.
- **Theme tab:** choose heading and body fonts, colours and base size.
- **Undo/redo:** Ctrl+Z and Ctrl+Shift+Z. You can also discard unsaved changes, save with Ctrl+S, and reset all styles.

## 5. Security notes

PDO prepared statements are used everywhere. Every form and AJAX call has a CSRF token, and all output is escaped. Uploads are checked by MIME type, size limit and image validation, then re-encoded through GD with random file names, and the `uploads/` folder cannot execute scripts. Sessions are hardened with httponly, SameSite and ID regeneration on login. Guest orders are viewable only with a secret link token. Exported CSVs are protected against spreadsheet formula injection.

The old files contained plain-text admin passwords and a live Groq API key. **None of these were carried over. Revoke that Groq key** at console.groq.com.

## 6. Demo content

The demo photos in `assets/seed/` come from Unsplash (free to use under the Unsplash License). Replace them with your own product photography before going live. Demo coupons: `WELCOME10` (10% off over Rs. 3,000) and `FLAT500` (Rs. 500 off over Rs. 6,000).
