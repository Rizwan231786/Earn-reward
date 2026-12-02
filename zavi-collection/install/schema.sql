-- =====================================================================
--  clothing_store_db  —  ZAVI COLLECTION complete schema
--  A brand-new, independent database. It never reads or writes the
--  old store's JSON data files or any other database.
--
--  Manual install (phpMyAdmin / mysql CLI):
--    1. CREATE DATABASE clothing_store_db CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
--    2. Import this file into clothing_store_db.
--    3. Open admin.php — it will ask you to create the first admin account.
--  (Or just open admin.php: the web installer runs this file for you.)
-- =====================================================================

SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS = 0;

CREATE TABLE IF NOT EXISTS admins (
  id            INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  name          VARCHAR(100) NOT NULL,
  email         VARCHAR(190) NOT NULL,
  password_hash VARCHAR(255) NOT NULL,
  role          ENUM('owner','staff') NOT NULL DEFAULT 'owner',
  is_active     TINYINT(1) NOT NULL DEFAULT 1,
  failed_logins SMALLINT UNSIGNED NOT NULL DEFAULT 0,
  locked_until  DATETIME NULL,
  last_login_at DATETIME NULL,
  created_at    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_admins_email (email)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS customers (
  id            INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  name          VARCHAR(120) NOT NULL,
  email         VARCHAR(190) NULL,
  phone         VARCHAR(30)  NOT NULL,
  password_hash VARCHAR(255) NULL,            -- NULL = legacy guest record (guests are no longer stored here)
  failed_logins SMALLINT UNSIGNED NOT NULL DEFAULT 0,
  locked_until  DATETIME NULL,
  last_login_at DATETIME NULL,
  created_at    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  last_order_at DATETIME NULL,
  UNIQUE KEY uq_customers_email (email),
  KEY idx_customers_phone (phone)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS addresses (
  id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  customer_id INT UNSIGNED NOT NULL,
  label       VARCHAR(40)  NULL,              -- e.g. Home, Office
  full_name   VARCHAR(120) NOT NULL,
  phone       VARCHAR(30)  NOT NULL,
  city        VARCHAR(80)  NOT NULL,
  address     VARCHAR(500) NOT NULL,
  is_default  TINYINT(1) NOT NULL DEFAULT 0,
  created_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_addresses_customer (customer_id),
  CONSTRAINT fk_addresses_customer FOREIGN KEY (customer_id) REFERENCES customers(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS categories (
  id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  parent_id   INT UNSIGNED NULL,
  name        VARCHAR(100) NOT NULL,
  slug        VARCHAR(120) NOT NULL,
  description VARCHAR(500) NULL,
  image       VARCHAR(255) NULL,
  sort_order  INT NOT NULL DEFAULT 0,
  is_active   TINYINT(1) NOT NULL DEFAULT 1,
  show_on_home TINYINT(1) NOT NULL DEFAULT 1,
  created_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_categories_slug (slug),
  KEY idx_categories_active (is_active, sort_order),
  CONSTRAINT fk_categories_parent FOREIGN KEY (parent_id) REFERENCES categories(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS products (
  id             INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  name           VARCHAR(180) NOT NULL,
  slug           VARCHAR(200) NOT NULL,
  sku            VARCHAR(64)  NOT NULL,
  gender         ENUM('women','men','unisex') NOT NULL DEFAULT 'unisex',
  short_description VARCHAR(400) NULL,
  description    TEXT NULL,
  fabric         VARCHAR(400) NULL,           -- material & fabric details
  care           VARCHAR(400) NULL,
  fit            VARCHAR(200) NULL,
  specifications TEXT NULL,                    -- one "Label: value" per line
  price          DECIMAL(10,2) NULL,           -- original/regular price (PKR). NULL until the admin confirms it (drafts only)
  sale_price     DECIMAL(10,2) NULL,           -- when set and lower than price, product is on sale
  price_confirmed     TINYINT(1) NOT NULL DEFAULT 0,  -- admin confirmed the prices; required to publish
  inventory_confirmed TINYINT(1) NOT NULL DEFAULT 0,  -- admin confirmed sizes/colours/stock
  attributes     MEDIUMTEXT NULL,              -- JSON: clothing type, style, occasion, season, highlights, selling points…
  tags           VARCHAR(500) NULL,            -- comma separated collection tags
  meta_keywords  VARCHAR(500) NULL,
  ai_fields      TEXT NULL,                    -- JSON list of fields whose value is AI-written and not yet edited by the admin
  ai_suggestions MEDIUMTEXT NULL,              -- JSON: last AI output (suggested sizes/colours/price range/fields to confirm)
  ai_model       VARCHAR(120) NULL,
  ai_brief       TEXT NULL,                    -- owner's Roman-Urdu/English brief, used as context for AI generation
  ai_generated_at DATETIME NULL,
  is_published   TINYINT(1) NOT NULL DEFAULT 1,
  is_featured    TINYINT(1) NOT NULL DEFAULT 0,
  is_new         TINYINT(1) NOT NULL DEFAULT 0,
  is_bestseller  TINYINT(1) NOT NULL DEFAULT 0,
  sold_count     INT UNSIGNED NOT NULL DEFAULT 0,
  meta_title     VARCHAR(180) NULL,
  meta_description VARCHAR(300) NULL,
  created_at     DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at     DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uq_products_slug (slug),
  UNIQUE KEY uq_products_sku (sku),
  KEY idx_products_pub (is_published, created_at),
  KEY idx_products_flags (is_featured, is_new, is_bestseller),
  KEY idx_products_sold (sold_count),
  FULLTEXT KEY ft_products_search (name, short_description)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS product_categories (
  product_id  INT UNSIGNED NOT NULL,
  category_id INT UNSIGNED NOT NULL,
  PRIMARY KEY (product_id, category_id),
  KEY idx_pc_category (category_id),
  CONSTRAINT fk_pc_product  FOREIGN KEY (product_id)  REFERENCES products(id)   ON DELETE CASCADE,
  CONSTRAINT fk_pc_category FOREIGN KEY (category_id) REFERENCES categories(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS product_images (
  id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  product_id  INT UNSIGNED NOT NULL,
  path        VARCHAR(255) NOT NULL,          -- relative to app root, e.g. uploads/products/2026/11/ab12.jpg
  alt         VARCHAR(200) NULL,
  color_id    INT UNSIGNED NULL,              -- optional: image belongs to a colour
  is_primary  TINYINT(1) NOT NULL DEFAULT 0,
  sort_order  INT NOT NULL DEFAULT 0,
  created_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_pi_product (product_id, is_primary, sort_order),
  CONSTRAINT fk_pi_product FOREIGN KEY (product_id) REFERENCES products(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS product_sizes (
  id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  product_id  INT UNSIGNED NOT NULL,
  name        VARCHAR(30) NOT NULL,
  sort_order  INT NOT NULL DEFAULT 0,
  UNIQUE KEY uq_ps (product_id, name),
  CONSTRAINT fk_ps_product FOREIGN KEY (product_id) REFERENCES products(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS product_colors (
  id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  product_id  INT UNSIGNED NOT NULL,
  name        VARCHAR(50) NOT NULL,
  hex         CHAR(7) NOT NULL DEFAULT '#000000',
  sort_order  INT NOT NULL DEFAULT 0,
  UNIQUE KEY uq_pcol (product_id, name),
  CONSTRAINT fk_pcol_product FOREIGN KEY (product_id) REFERENCES products(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- One row per purchasable size/colour combination. Stock lives here.
-- A product with no sizes/colours still gets one variant (size_id & color_id NULL).
CREATE TABLE IF NOT EXISTS product_variants (
  id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  product_id  INT UNSIGNED NOT NULL,
  size_id     INT UNSIGNED NULL,
  color_id    INT UNSIGNED NULL,
  sku         VARCHAR(80) NOT NULL,
  stock       INT NOT NULL DEFAULT 0,
  low_stock_threshold INT NOT NULL DEFAULT 3,
  is_active   TINYINT(1) NOT NULL DEFAULT 1,
  UNIQUE KEY uq_variant_combo (product_id, size_id, color_id),
  UNIQUE KEY uq_variant_sku (sku),
  KEY idx_variant_stock (stock),
  CONSTRAINT fk_pv_product FOREIGN KEY (product_id) REFERENCES products(id)       ON DELETE CASCADE,
  CONSTRAINT fk_pv_size    FOREIGN KEY (size_id)    REFERENCES product_sizes(id)  ON DELETE CASCADE,
  CONSTRAINT fk_pv_color   FOREIGN KEY (color_id)   REFERENCES product_colors(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Inventory ledger: every stock movement (manual adjust, sale, cancellation restock).
CREATE TABLE IF NOT EXISTS inventory (
  id          BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  variant_id  INT UNSIGNED NULL,
  product_id  INT UNSIGNED NULL,
  change_qty  INT NOT NULL,
  stock_after INT NOT NULL,
  reason      ENUM('initial','adjustment','sale','cancel_restock','return_restock') NOT NULL,
  order_id    INT UNSIGNED NULL,
  admin_id    INT UNSIGNED NULL,
  note        VARCHAR(255) NULL,
  created_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_inv_variant (variant_id, created_at),
  KEY idx_inv_order (order_id),
  CONSTRAINT fk_inv_variant FOREIGN KEY (variant_id) REFERENCES product_variants(id) ON DELETE SET NULL,
  CONSTRAINT fk_inv_product FOREIGN KEY (product_id) REFERENCES products(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS coupons (
  id            INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  code          VARCHAR(40) NOT NULL,
  type          ENUM('percent','fixed') NOT NULL DEFAULT 'percent',
  value         DECIMAL(10,2) NOT NULL,
  min_subtotal  DECIMAL(10,2) NOT NULL DEFAULT 0,
  max_discount  DECIMAL(10,2) NULL,
  usage_limit   INT UNSIGNED NULL,            -- NULL = unlimited
  used_count    INT UNSIGNED NOT NULL DEFAULT 0,
  starts_at     DATETIME NULL,
  expires_at    DATETIME NULL,
  is_active     TINYINT(1) NOT NULL DEFAULT 1,
  created_at    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_coupon_code (code)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS carts (
  id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  token       CHAR(48) NOT NULL,
  customer_id INT UNSIGNED NULL,
  coupon_code VARCHAR(40) NULL,
  created_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uq_cart_token (token),
  KEY idx_cart_customer (customer_id),
  CONSTRAINT fk_cart_customer FOREIGN KEY (customer_id) REFERENCES customers(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS cart_items (
  id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  cart_id     INT UNSIGNED NOT NULL,
  variant_id  INT UNSIGNED NOT NULL,
  quantity    INT UNSIGNED NOT NULL DEFAULT 1,
  added_at    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_cart_variant (cart_id, variant_id),
  CONSTRAINT fk_ci_cart    FOREIGN KEY (cart_id)    REFERENCES carts(id)            ON DELETE CASCADE,
  CONSTRAINT fk_ci_variant FOREIGN KEY (variant_id) REFERENCES product_variants(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS orders (
  id              INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  order_number    VARCHAR(24) NOT NULL,
  access_token    CHAR(32) NOT NULL,           -- lets a guest view their confirmation page
  customer_id     INT UNSIGNED NULL,
  customer_name   VARCHAR(120) NOT NULL,
  phone           VARCHAR(30)  NOT NULL,
  email           VARCHAR(190) NULL,
  city            VARCHAR(80)  NOT NULL,
  address         VARCHAR(500) NOT NULL,
  notes           VARCHAR(1000) NULL,
  payment_method  ENUM('cod','bank_transfer') NOT NULL DEFAULT 'cod',
  payment_status  ENUM('unpaid','paid','refunded') NOT NULL DEFAULT 'unpaid',
  status          ENUM('pending','confirmed','processing','shipped','delivered','cancelled','returned') NOT NULL DEFAULT 'pending',
  subtotal        DECIMAL(12,2) NOT NULL,
  discount        DECIMAL(12,2) NOT NULL DEFAULT 0,
  shipping_fee    DECIMAL(12,2) NOT NULL DEFAULT 0,
  total           DECIMAL(12,2) NOT NULL,
  coupon_code     VARCHAR(40) NULL,
  checkout_type   ENUM('guest','account') NOT NULL DEFAULT 'guest',
  stock_restored  TINYINT(1) NOT NULL DEFAULT 0,
  tracking_number VARCHAR(80) NULL,
  admin_note      VARCHAR(1000) NULL,
  ip_address      VARCHAR(45) NULL,
  created_at      DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at      DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uq_order_number (order_number),
  KEY idx_orders_status (status, created_at),
  KEY idx_orders_created (created_at),
  KEY idx_orders_customer (customer_id),
  KEY idx_orders_phone (phone),
  CONSTRAINT fk_orders_customer FOREIGN KEY (customer_id) REFERENCES customers(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Order lines keep a snapshot (name, size, colour, price) so history survives product edits/deletes.
CREATE TABLE IF NOT EXISTS order_items (
  id           INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  order_id     INT UNSIGNED NOT NULL,
  product_id   INT UNSIGNED NULL,
  variant_id   INT UNSIGNED NULL,
  product_name VARCHAR(180) NOT NULL,
  sku          VARCHAR(80)  NOT NULL,
  size_name    VARCHAR(30)  NULL,
  color_name   VARCHAR(50)  NULL,
  image        VARCHAR(255) NULL,
  unit_price   DECIMAL(10,2) NOT NULL,
  quantity     INT UNSIGNED NOT NULL,
  line_total   DECIMAL(12,2) NOT NULL,
  KEY idx_oi_order (order_id),
  KEY idx_oi_product (product_id),
  CONSTRAINT fk_oi_order   FOREIGN KEY (order_id)   REFERENCES orders(id)           ON DELETE CASCADE,
  CONSTRAINT fk_oi_product FOREIGN KEY (product_id) REFERENCES products(id)         ON DELETE SET NULL,
  CONSTRAINT fk_oi_variant FOREIGN KEY (variant_id) REFERENCES product_variants(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS order_status_history (
  id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  order_id    INT UNSIGNED NOT NULL,
  from_status VARCHAR(20) NULL,
  to_status   VARCHAR(20) NOT NULL,
  note        VARCHAR(500) NULL,
  admin_id    INT UNSIGNED NULL,
  created_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_osh_order (order_id),
  CONSTRAINT fk_osh_order FOREIGN KEY (order_id) REFERENCES orders(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS reviews (
  id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  product_id  INT UNSIGNED NOT NULL,
  customer_id INT UNSIGNED NULL,
  name        VARCHAR(100) NOT NULL,
  rating      TINYINT UNSIGNED NOT NULL,
  title       VARCHAR(150) NULL,
  body        TEXT NOT NULL,
  is_approved TINYINT(1) NOT NULL DEFAULT 0,
  created_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_reviews_product (product_id, is_approved),
  CONSTRAINT fk_reviews_product  FOREIGN KEY (product_id)  REFERENCES products(id)  ON DELETE CASCADE,
  CONSTRAINT fk_reviews_customer FOREIGN KEY (customer_id) REFERENCES customers(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS store_settings (
  skey       VARCHAR(80) NOT NULL PRIMARY KEY,
  svalue     MEDIUMTEXT NULL,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS banners (
  id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  placement   ENUM('hero','campaign','story') NOT NULL,
  eyebrow     VARCHAR(80)  NULL,
  title       VARCHAR(160) NOT NULL,
  subtitle    VARCHAR(400) NULL,
  image       VARCHAR(255) NULL,
  image_mobile VARCHAR(255) NULL,
  cta_text    VARCHAR(60)  NULL,
  cta_link    VARCHAR(255) NULL,
  cta2_text   VARCHAR(60)  NULL,
  cta2_link   VARCHAR(255) NULL,
  focal_point VARCHAR(20)  NOT NULL DEFAULT 'center',
  is_active   TINYINT(1) NOT NULL DEFAULT 1,
  sort_order  INT NOT NULL DEFAULT 0,
  created_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_banners_place (placement, is_active, sort_order)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS wishlists (
  id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  owner_key   VARCHAR(64) NOT NULL,            -- 'c:<customer id>' or 'g:<cart token>' for guests
  product_id  INT UNSIGNED NOT NULL,
  created_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_wish (owner_key, product_id),
  CONSTRAINT fk_wish_product FOREIGN KEY (product_id) REFERENCES products(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS newsletter_subscribers (
  id         INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  email      VARCHAR(190) NOT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_news_email (email)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Customer password recovery: only a SHA-256 hash of the emailed token is stored.
CREATE TABLE IF NOT EXISTS password_resets (
  id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  customer_id INT UNSIGNED NOT NULL,
  token_hash  CHAR(64) NOT NULL,
  expires_at  DATETIME NOT NULL,
  used_at     DATETIME NULL,
  ip_address  VARCHAR(45) NULL,
  created_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_pr_token (token_hash),
  KEY idx_pr_customer (customer_id),
  CONSTRAINT fk_pr_customer FOREIGN KEY (customer_id) REFERENCES customers(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Snapshot of product fields taken before each AI change, so "Undo AI changes" can restore them.
CREATE TABLE IF NOT EXISTS product_ai_history (
  id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  product_id  INT UNSIGNED NOT NULL,
  action      VARCHAR(40) NOT NULL,
  snapshot    MEDIUMTEXT NOT NULL,             -- JSON of the previous values of the fields the AI changed
  admin_id    INT UNSIGNED NULL,
  undone      TINYINT(1) NOT NULL DEFAULT 0,
  created_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_aih_product (product_id, id),
  CONSTRAINT fk_aih_product FOREIGN KEY (product_id) REFERENCES products(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Simple fixed-window rate limits (customer login, password reset, order tracking).
CREATE TABLE IF NOT EXISTS rate_limits (
  rkey         VARCHAR(160) NOT NULL PRIMARY KEY,
  hits         INT UNSIGNED NOT NULL DEFAULT 0,
  window_start DATETIME NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Every email the store tries to send (order confirmations, password resets), with the result.
CREATE TABLE IF NOT EXISTS email_log (
  id         INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  recipient  VARCHAR(190) NOT NULL,
  subject    VARCHAR(255) NOT NULL,
  template   VARCHAR(40) NOT NULL,
  status     ENUM('sent','failed','logged') NOT NULL,
  error      VARCHAR(500) NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_email_created (created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

SET FOREIGN_KEY_CHECKS = 1;
