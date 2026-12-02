<?php
// ============================================================
//  ZAVI COLLECTION - storefront library (used by index.php and
//  by the admin "Homepage" panel).
//
//  Database: clothing_store_db, tables prefixed zv_ .
//  Products are created in admin.php exactly as before (New Post);
//  they are copied into the database automatically whenever the
//  admin's product file changes. Customers, wishlists, bag orders,
//  newsletter sign-ups and homepage content live in the database.
//  Website orders are ALSO written into the admin's Orders list so
//  they appear in admin.php > Orders like every other order.
// ============================================================
if (defined('ZV_LIB')) return;
define('ZV_LIB', 1);
define('ZV_SCHEMA', 2);
if (!defined('GS_DATA_DIR')) define('GS_DATA_DIR', dirname(__DIR__) . '/data');
define('ZV_ROOT', dirname(__DIR__));

// ---------------------------------------------------------------- config / db
function zv_cfg() {
    static $c = null;
    if ($c !== null) return $c;
    // 1) ../zavi-config.php (outside the website)  2) store/config.local.php (written by the installer)  3) store/config.php defaults
    $c = require __DIR__ . '/config.php';
    foreach (array(dirname(ZV_ROOT) . '/zavi-config.php', __DIR__ . '/config.local.php') as $f) {
        if (is_file($f)) { $x = require $f; if (is_array($x)) $c = array_merge($c, $x); break; }
    }
    return $c;
}

function zv_db() {
    static $pdo = null;
    if ($pdo) return $pdo;
    $c = zv_cfg();
    $opt = array(PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC, PDO::ATTR_EMULATE_PREPARES => false);
    $dsn = 'mysql:host=' . $c['db_host'] . ';port=' . (int)$c['db_port'] . ';charset=utf8mb4';
    try {
        $pdo = new PDO($dsn . ';dbname=' . $c['db_name'], $c['db_user'], $c['db_pass'], $opt);
    } catch (PDOException $e) {
        if (empty($c['auto_create_db']) || strpos($e->getMessage(), 'Unknown database') === false) throw $e;
        $tmp = new PDO($dsn, $c['db_user'], $c['db_pass'], $opt);
        $tmp->exec('CREATE DATABASE IF NOT EXISTS `' . str_replace('`', '', $c['db_name']) . '` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
        $pdo = new PDO($dsn . ';dbname=' . $c['db_name'], $c['db_user'], $c['db_pass'], $opt);
    }
    zv_schema($pdo);
    return $pdo;
}

function zv_meta_get($k, $def = null) {
    $s = zv_db()->prepare('SELECT v FROM zv_meta WHERE k=?'); $s->execute(array($k));
    $v = $s->fetchColumn(); return $v === false ? $def : $v;
}
function zv_meta_set($k, $v) {
    zv_db()->prepare('INSERT INTO zv_meta (k,v) VALUES (?,?) ON DUPLICATE KEY UPDATE v=VALUES(v)')->execute(array($k, (string)$v));
}

function zv_schema(PDO $db) {
    $db->exec('CREATE TABLE IF NOT EXISTS zv_meta (k VARCHAR(64) PRIMARY KEY, v MEDIUMTEXT) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
    $ver = (int)$db->query("SELECT v FROM zv_meta WHERE k='schema'")->fetchColumn();
    if ($ver >= ZV_SCHEMA) return;
    $T = ' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci';
    $db->exec('CREATE TABLE IF NOT EXISTS zv_products (
        id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        slug VARCHAR(160) NOT NULL UNIQUE,
        title VARCHAR(255) NOT NULL,
        category VARCHAR(120) NOT NULL DEFAULT "", subcategory VARCHAR(120) NOT NULL DEFAULT "",
        gender VARCHAR(20) NOT NULL DEFAULT "",
        price INT NOT NULL DEFAULT 0, compare_price INT NULL, currency VARCHAR(12) NOT NULL DEFAULT "PKR",
        short_desc TEXT, description MEDIUMTEXT,
        fabric VARCHAR(160) NOT NULL DEFAULT "", design VARCHAR(255) NOT NULL DEFAULT "",
        embroidery VARCHAR(255) NOT NULL DEFAULT "", care VARCHAR(255) NOT NULL DEFAULT "",
        colors TEXT, sizes TEXT, size_stock TEXT, stock INT NULL, sku VARCHAR(80) NOT NULL DEFAULT "",
        tags VARCHAR(500) NOT NULL DEFAULT "",
        is_new TINYINT(1) NOT NULL DEFAULT 0, is_trending TINYINT(1) NOT NULL DEFAULT 0,
        in_stock TINYINT(1) NOT NULL DEFAULT 1,
        specs MEDIUMTEXT, features MEDIUMTEXT, highlights MEDIUMTEXT,
        meta_title VARCHAR(255) NOT NULL DEFAULT "", meta_desc VARCHAR(500) NOT NULL DEFAULT "",
        img_dir VARCHAR(255) NOT NULL DEFAULT "",
        sort_order INT NOT NULL DEFAULT 0, active TINYINT(1) NOT NULL DEFAULT 1,
        created_at DATETIME NULL, updated_at DATETIME NULL,
        KEY k_cat (category), KEY k_gender (gender), KEY k_active (active)
    )' . $T);
    $db->exec('CREATE TABLE IF NOT EXISTS zv_product_images (
        id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, product_id INT UNSIGNED NOT NULL,
        path VARCHAR(255) NOT NULL, sort_order INT NOT NULL DEFAULT 0,
        KEY k_p (product_id), CONSTRAINT fk_img_p FOREIGN KEY (product_id) REFERENCES zv_products(id) ON DELETE CASCADE
    )' . $T);
    $db->exec('CREATE TABLE IF NOT EXISTS zv_variants (
        id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, product_id INT UNSIGNED NOT NULL,
        size VARCHAR(40) NOT NULL DEFAULT "", color VARCHAR(60) NOT NULL DEFAULT "", stock INT NULL,
        KEY k_p (product_id), CONSTRAINT fk_var_p FOREIGN KEY (product_id) REFERENCES zv_products(id) ON DELETE CASCADE
    )' . $T);
    $db->exec('CREATE TABLE IF NOT EXISTS zv_categories (
        id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, name VARCHAR(120) NOT NULL, slug VARCHAR(140) NOT NULL UNIQUE,
        sort_order INT NOT NULL DEFAULT 0, product_count INT NOT NULL DEFAULT 0
    )' . $T);
    $db->exec('CREATE TABLE IF NOT EXISTS zv_customers (
        id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, name VARCHAR(120) NOT NULL, phone VARCHAR(30) NOT NULL,
        email VARCHAR(190) NOT NULL UNIQUE, pass_hash VARCHAR(255) NOT NULL,
        address VARCHAR(500) NOT NULL DEFAULT "", city VARCHAR(80) NOT NULL DEFAULT "",
        reset_hash CHAR(64) NULL, reset_expires DATETIME NULL,
        created_at DATETIME NOT NULL, last_login DATETIME NULL, KEY k_phone (phone)
    )' . $T);
    $db->exec('CREATE TABLE IF NOT EXISTS zv_orders (
        id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, order_no VARCHAR(24) NOT NULL UNIQUE,
        customer_id INT UNSIGNED NULL,
        name VARCHAR(120) NOT NULL, phone VARCHAR(30) NOT NULL, email VARCHAR(190) NOT NULL DEFAULT "",
        address VARCHAR(500) NOT NULL, city VARCHAR(80) NOT NULL, notes VARCHAR(500) NOT NULL DEFAULT "",
        payment_method VARCHAR(20) NOT NULL DEFAULT "cod",
        subtotal INT NOT NULL, delivery_fee INT NOT NULL DEFAULT 0, total INT NOT NULL,
        status VARCHAR(30) NOT NULL DEFAULT "new", created_at DATETIME NOT NULL,
        KEY k_cust (customer_id), KEY k_phone (phone),
        CONSTRAINT fk_ord_c FOREIGN KEY (customer_id) REFERENCES zv_customers(id) ON DELETE SET NULL
    )' . $T);
    $db->exec('CREATE TABLE IF NOT EXISTS zv_order_items (
        id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, order_id INT UNSIGNED NOT NULL, product_id INT UNSIGNED NULL,
        slug VARCHAR(160) NOT NULL, title VARCHAR(255) NOT NULL, size VARCHAR(40) NOT NULL DEFAULT "",
        color VARCHAR(60) NOT NULL DEFAULT "", qty INT NOT NULL, unit_price INT NOT NULL, line_total INT NOT NULL,
        image VARCHAR(255) NOT NULL DEFAULT "", admin_order_id VARCHAR(40) NOT NULL DEFAULT "",
        KEY k_o (order_id),
        CONSTRAINT fk_it_o FOREIGN KEY (order_id) REFERENCES zv_orders(id) ON DELETE CASCADE,
        CONSTRAINT fk_it_p FOREIGN KEY (product_id) REFERENCES zv_products(id) ON DELETE SET NULL
    )' . $T);
    $db->exec('CREATE TABLE IF NOT EXISTS zv_wishlist (
        customer_id INT UNSIGNED NOT NULL, product_id INT UNSIGNED NOT NULL, created_at DATETIME NOT NULL,
        PRIMARY KEY (customer_id, product_id),
        CONSTRAINT fk_w_c FOREIGN KEY (customer_id) REFERENCES zv_customers(id) ON DELETE CASCADE,
        CONSTRAINT fk_w_p FOREIGN KEY (product_id) REFERENCES zv_products(id) ON DELETE CASCADE
    )' . $T);
    $db->exec('CREATE TABLE IF NOT EXISTS zv_newsletter (
        id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, email VARCHAR(190) NOT NULL UNIQUE, created_at DATETIME NOT NULL
    )' . $T);
    $db->exec('CREATE TABLE IF NOT EXISTS zv_content (
        k VARCHAR(64) PRIMARY KEY, v MEDIUMTEXT NOT NULL, updated_at DATETIME NOT NULL
    )' . $T);
    // v2: everything else the admin sets on a post (WhatsApp, variants, quantity discounts, promo codes,
    // offer, rich detail, legal notice, related), plus discounts/coupons/variants on orders
    zv_add_col($db, 'zv_products', 'extra', 'MEDIUMTEXT NULL');
    zv_add_col($db, 'zv_orders', 'discount', 'INT NOT NULL DEFAULT 0');
    zv_add_col($db, 'zv_orders', 'coupon', 'VARCHAR(40) NOT NULL DEFAULT ""');
    zv_add_col($db, 'zv_order_items', 'variant', 'VARCHAR(120) NOT NULL DEFAULT ""');
    $db->prepare("INSERT INTO zv_meta (k,v) VALUES ('schema',?) ON DUPLICATE KEY UPDATE v=VALUES(v)")->execute(array(ZV_SCHEMA));
    $db->exec("DELETE FROM zv_meta WHERE k='posts_sig'");      // re-sync products into the new columns
}
// ADD COLUMN only when missing (works on MySQL and MariaDB)
function zv_add_col(PDO $db, $table, $col, $def) {
    $s = $db->prepare('SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?');
    $s->execute(array($table, $col));
    if (!(int)$s->fetchColumn()) $db->exec("ALTER TABLE `$table` ADD COLUMN `$col` $def");
}

// ---------------------------------------------------------------- small helpers
function zv_h($s) { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }
function zv_num($v) { $n = preg_replace('/[^0-9.]/', '', (string)$v); return $n === '' ? 0 : (int)round((float)$n); }
function zv_money($n, $cur = 'PKR') { return ($cur === '' ? 'PKR' : rtrim($cur, '. ')) . '.' . number_format((int)$n); }
function zv_slugify($s) {
    $s = strtolower(trim((string)$s));
    $s = preg_replace('/[^a-z0-9]+/', '-', $s);
    return trim($s, '-');
}
function zv_now() { return date('Y-m-d H:i:s'); }
function zv_json($v) { return json_encode($v, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES); }
function zv_arr($json) { $a = json_decode((string)$json, true); return is_array($a) ? $a : array(); }

// Same lookup the admin uses for a product folder (gsPostWeb)
function zv_post_web($slug) {
    if (is_dir(GS_DATA_DIR . '/posts/' . $slug)) return 'data/posts/' . $slug;
    if (is_dir(ZV_ROOT . '/posts/' . $slug))     return 'posts/' . $slug;
    return 'data/posts/' . $slug;
}
function zv_admin_settings() {
    $f = GS_DATA_DIR . '/settings.json';
    $a = is_file($f) ? json_decode((string)@file_get_contents($f), true) : null;
    return is_array($a) ? $a : array();
}

// "Black, Maroon:#7a1f2b" or array -> [{name,hex}]
function zv_parse_colors($v) {
    $out = array();
    $list = is_array($v) ? $v : preg_split('/[,\n]+/', (string)$v);
    foreach ($list as $c) {
        if (is_array($c)) { $n = isset($c['name']) ? $c['name'] : ''; $hx = isset($c['hex']) ? $c['hex'] : ''; }
        else { $parts = explode(':', (string)$c, 2); $n = $parts[0]; $hx = isset($parts[1]) ? $parts[1] : ''; }
        $n = trim($n); $hx = trim($hx);
        if ($n === '') continue;
        if (!preg_match('/^#[0-9a-f]{3,8}$/i', $hx)) $hx = zv_color_guess($n);
        $out[] = array('name' => $n, 'hex' => $hx);
    }
    return $out;
}
function zv_color_guess($name) {
    $m = array('black'=>'#111111','white'=>'#ffffff','off white'=>'#f4efe6','ivory'=>'#f6f1e7','cream'=>'#f1e6cf','beige'=>'#d9c7a7',
        'skin'=>'#e8c9a8','brown'=>'#6b4a33','camel'=>'#b58a5a','grey'=>'#8a8a8a','gray'=>'#8a8a8a','navy'=>'#1f2a44','blue'=>'#2f5fa7',
        'sky blue'=>'#8ec5e8','teal'=>'#1f7a7a','turquoise'=>'#3cc5b8','green'=>'#3f7a3f','olive'=>'#6b6b32','mint'=>'#a8e0c8',
        'maroon'=>'#6e1f2b','red'=>'#b3202a','pink'=>'#e58fae','peach'=>'#f2b48f','orange'=>'#e07a2e','mustard'=>'#d1a12a',
        'yellow'=>'#e8c93a','gold'=>'#c9a14a','purple'=>'#6a3b8f','lilac'=>'#b9a2d6','lavender'=>'#c7b8e6','plum'=>'#6b2a4f',
        'rust'=>'#a5502a','silver'=>'#c0c0c0','multi'=>'linear-gradient(135deg,#d9534f,#f0ad4e,#5cb85c,#5bc0de)');
    $k = strtolower(trim($name));
    if (isset($m[$k])) return $m[$k];
    foreach ($m as $word => $hex) if (strpos($k, $word) !== false) return $hex;
    return '#cccccc';
}
function zv_size_order($s) {
    $o = array('XXS'=>1,'XS'=>2,'S'=>3,'M'=>4,'L'=>5,'XL'=>6,'XXL'=>7,'2XL'=>7,'3XL'=>8,'4XL'=>9,'FREE SIZE'=>20,'UNSTITCHED'=>21);
    $k = strtoupper(trim($s));
    return isset($o[$k]) ? $o[$k] : (is_numeric($k) ? 30 + (int)$k : 50);
}

// ---------------------------------------------------------------- product sync (admin posts.json -> DB)
function zv_sync_products($force = false) {
    $db = zv_db();
    $pf = GS_DATA_DIR . '/posts.json';
    $sf = GS_DATA_DIR . '/settings.json';
    clearstatcache();
    $sig = (is_file($pf) ? filemtime($pf) . ':' . filesize($pf) : '0') . '|' . (is_file($sf) ? filemtime($sf) . ':' . filesize($sf) : '0');
    if (!$force && zv_meta_get('posts_sig') === $sig) return false;

    $posts = is_file($pf) ? json_decode((string)@file_get_contents($pf), true) : array();
    if (!is_array($posts)) return false;           // unreadable mid-write: try next request
    $set = zv_admin_settings();
    $hidden = isset($set['hidden_posts']) && is_array($set['hidden_posts']) ? array_flip(array_map('strval', $set['hidden_posts'])) : array();
    $order  = isset($set['post_order']) && is_array($set['post_order']) ? array_flip(array_map('strval', $set['post_order'])) : array();

    $db->beginTransaction();
    try {
        $seen = array();
        $up = $db->prepare('INSERT INTO zv_products (slug,title,category,subcategory,gender,price,compare_price,currency,short_desc,description,
            fabric,design,embroidery,care,colors,sizes,size_stock,stock,sku,tags,is_new,is_trending,in_stock,specs,features,highlights,
            meta_title,meta_desc,img_dir,sort_order,active,created_at,updated_at,extra)
            VALUES (:slug,:title,:category,:subcategory,:gender,:price,:compare_price,:currency,:short_desc,:description,
            :fabric,:design,:embroidery,:care,:colors,:sizes,:size_stock,:stock,:sku,:tags,:is_new,:is_trending,:in_stock,:specs,:features,:highlights,
            :meta_title,:meta_desc,:img_dir,:sort_order,:active,:created_at,:updated_at,:extra)
            ON DUPLICATE KEY UPDATE title=VALUES(title),category=VALUES(category),subcategory=VALUES(subcategory),gender=VALUES(gender),
            price=VALUES(price),compare_price=VALUES(compare_price),currency=VALUES(currency),short_desc=VALUES(short_desc),description=VALUES(description),
            fabric=VALUES(fabric),design=VALUES(design),embroidery=VALUES(embroidery),care=VALUES(care),colors=VALUES(colors),sizes=VALUES(sizes),
            size_stock=VALUES(size_stock),stock=VALUES(stock),sku=VALUES(sku),tags=VALUES(tags),is_new=VALUES(is_new),is_trending=VALUES(is_trending),
            in_stock=VALUES(in_stock),specs=VALUES(specs),features=VALUES(features),highlights=VALUES(highlights),meta_title=VALUES(meta_title),
            meta_desc=VALUES(meta_desc),img_dir=VALUES(img_dir),sort_order=VALUES(sort_order),active=VALUES(active),created_at=VALUES(created_at),
            updated_at=VALUES(updated_at),extra=VALUES(extra)');
        $getId = $db->prepare('SELECT id FROM zv_products WHERE slug=?');
        $delImg = $db->prepare('DELETE FROM zv_product_images WHERE product_id=?');
        $insImg = $db->prepare('INSERT INTO zv_product_images (product_id,path,sort_order) VALUES (?,?,?)');
        $delVar = $db->prepare('DELETE FROM zv_variants WHERE product_id=?');
        $insVar = $db->prepare('INSERT INTO zv_variants (product_id,size,color,stock) VALUES (?,?,?,?)');
        $cats = array();
        foreach ($posts as $i => $p) {
            if (!is_array($p) || empty($p['slug']) || !isset($p['title'])) continue;
            $slug = (string)$p['slug'];
            if (!preg_match('/^[a-z0-9][a-z0-9_-]*$/', $slug)) continue;
            $seen[] = $slug;
            $price = !empty($p['base_price']) ? (int)round((float)$p['base_price']) : zv_num(isset($p['price']) ? $p['price'] : 0);
            $cmp = zv_num(isset($p['orig_price']) ? $p['orig_price'] : 0);
            $web = zv_post_web($slug);
            $extra = zv_build_extra($p, $web, $set);
            if ($price <= 0 && $extra['variants']) { $vp = array(); foreach ($extra['variants'] as $vv) if ($vv['price'] > 0) $vp[] = $vv['price']; if ($vp) $price = min($vp); }
            $sizes = array();
            if (!empty($p['sizes']) && is_array($p['sizes'])) foreach ($p['sizes'] as $sz) { $sz = trim((string)$sz); if ($sz !== '') $sizes[] = $sz; }
            usort($sizes, function ($a, $b) { return zv_size_order($a) - zv_size_order($b); });
            $sizeStock = array();
            if (!empty($p['size_stock']) && is_array($p['size_stock'])) foreach ($p['size_stock'] as $k => $v) { if ($v !== '' && $v !== null && is_numeric($v)) $sizeStock[(string)$k] = max(0, (int)$v); }
            $stock = (isset($p['stock']) && $p['stock'] !== '' && is_numeric($p['stock'])) ? max(0, (int)$p['stock']) : null;
            $colors = zv_parse_colors(isset($p['colors']) ? $p['colors'] : '');
            $inStock = 1;
            if ($sizes && $sizeStock) {
                $inStock = 0;
                foreach ($sizes as $sz) { if (!isset($sizeStock[$sz]) || $sizeStock[$sz] > 0) { $inStock = 1; break; } }
            } elseif ($stock !== null) $inStock = $stock > 0 ? 1 : 0;
            $highlights = array();
            if (!empty($p['benefits']) && is_array($p['benefits'])) foreach ($p['benefits'] as $b) {
                if (!is_array($b)) continue; $t = trim(isset($b['title']) ? $b['title'] : ''); $d = trim(isset($b['desc']) ? $b['desc'] : '');
                if ($t !== '' || $d !== '') $highlights[] = array('title' => $t, 'desc' => $d);
            }
            $features = array();
            if (!empty($p['features']) && is_array($p['features'])) foreach ($p['features'] as $f) { $t = trim(is_array($f) ? (isset($f['text']) ? $f['text'] : '') : (string)$f); if ($t !== '') $features[] = $t; }
            $specs = array();
            if (!empty($p['specs']) && is_array($p['specs'])) foreach ($p['specs'] as $s) { if (!is_array($s)) continue; $k = trim(isset($s['key']) ? $s['key'] : ''); $v = trim(isset($s['value']) ? $s['value'] : ''); if ($k !== '' && $v !== '') $specs[] = array('key' => $k, 'value' => $v); }
            $created = !empty($p['created_at']) ? strtotime((string)$p['created_at']) : false;
            $created = $created ? date('Y-m-d H:i:s', $created) : null;
            $cat = trim(isset($p['category']) ? (string)$p['category'] : '');
            $row = array(
                'slug' => $slug, 'title' => trim((string)$p['title']), 'category' => $cat,
                'subcategory' => trim(isset($p['subcat']) ? (string)$p['subcat'] : ''),
                'gender' => strtolower(trim(isset($p['gender']) ? (string)$p['gender'] : '')),
                'price' => $price, 'compare_price' => ($cmp > $price && $price > 0) ? $cmp : null,
                'currency' => 'PKR',
                'short_desc' => trim(isset($p['description']) ? (string)$p['description'] : ''),
                'description' => trim(isset($p['detail']) ? (string)$p['detail'] : ''),
                'fabric' => trim(isset($p['fabric']) ? (string)$p['fabric'] : ''),
                'design' => trim(isset($p['design']) ? (string)$p['design'] : ''),
                'embroidery' => trim(isset($p['embroidery']) ? (string)$p['embroidery'] : ''),
                'care' => trim(isset($p['care']) ? (string)$p['care'] : ''),
                'colors' => zv_json($colors), 'sizes' => zv_json($sizes), 'size_stock' => zv_json((object)$sizeStock),
                'stock' => $stock, 'sku' => trim(isset($p['sku']) ? (string)$p['sku'] : ''),
                'tags' => trim(isset($p['tags']) ? (is_array($p['tags']) ? implode(', ', $p['tags']) : (string)$p['tags']) : ''),
                'is_new' => !empty($p['is_new']) ? 1 : 0, 'is_trending' => !empty($p['is_trending']) ? 1 : 0, 'in_stock' => $inStock,
                'specs' => zv_json($specs), 'features' => zv_json($features), 'highlights' => zv_json($highlights),
                'meta_title' => trim(isset($p['meta_title']) ? (string)$p['meta_title'] : ''),
                'meta_desc' => trim(isset($p['meta_desc']) ? (string)$p['meta_desc'] : ''),
                'img_dir' => $web,
                'sort_order' => isset($order[$slug]) ? (int)$order[$slug] : 100000 + (int)$i,
                'active' => (isset($hidden[$slug]) || $price <= 0) ? 0 : 1,
                'created_at' => $created, 'updated_at' => zv_now(), 'extra' => zv_json($extra),
            );
            $up->execute($row);
            $getId->execute(array($slug)); $pid = (int)$getId->fetchColumn();
            $delImg->execute(array($pid));
            $n = 0;
            if (!empty($p['images']) && is_array($p['images'])) foreach ($p['images'] as $fn) {
                $fn = basename((string)$fn); if ($fn === '') continue;
                $insImg->execute(array($pid, $web . '/img/' . $fn, $n++));
            }
            $delVar->execute(array($pid));
            $colorNames = array(); foreach ($colors as $c) $colorNames[] = $c['name'];
            foreach ($sizes ?: array('') as $sz) foreach ($colorNames ?: array('') as $cn) {
                if ($sz === '' && $cn === '') continue;
                $insVar->execute(array($pid, $sz, $cn, isset($sizeStock[$sz]) ? $sizeStock[$sz] : $stock));
            }
            if ($cat !== '' && $row['active']) $cats[$cat] = isset($cats[$cat]) ? $cats[$cat] + 1 : 1;
        }
        if ($seen) {
            $in = implode(',', array_fill(0, count($seen), '?'));
            $db->prepare("UPDATE zv_products SET active=0 WHERE slug NOT IN ($in)")->execute($seen);
        } else {
            $db->exec('UPDATE zv_products SET active=0');
        }
        // categories: admin's Homepage category list first, then any others used by products
        $db->exec('DELETE FROM zv_categories');
        $insC = $db->prepare('INSERT INTO zv_categories (name,slug,sort_order,product_count) VALUES (?,?,?,?) ON DUPLICATE KEY UPDATE product_count=VALUES(product_count)');
        $k = 0; $done = array();
        $adminCats = isset($set['categories']) && is_array($set['categories']) ? $set['categories'] : array();
        foreach (array_merge($adminCats, array_keys($cats)) as $c) {
            $c = trim((string)$c); $s = zv_slugify($c); if ($s === '' || isset($done[$s])) continue; $done[$s] = 1;
            $insC->execute(array($c, $s, $k++, isset($cats[$c]) ? $cats[$c] : 0));
        }
        $db->commit();
    } catch (Exception $e) {
        $db->rollBack();
        throw $e;
    }
    zv_meta_set('posts_sig', $sig);
    return true;
}

// Everything else the admin sets on a post, in storefront-ready form (stored in zv_products.extra)
function zv_build_extra(array $p, $web, array $set) {
    $img = function ($fn) use ($web) { $fn = basename(trim((string)$fn)); return $fn === '' ? '' : $web . '/img/' . $fn; };
    $variants = array();
    if (!empty($p['variants']) && is_array($p['variants'])) foreach ($p['variants'] as $v) {
        if (!is_array($v) || trim(isset($v['name']) ? $v['name'] : '') === '') continue;
        $variants[] = array('name' => mb_substr(trim($v['name']), 0, 120), 'price' => (int)round((float)(isset($v['price']) ? $v['price'] : 0)),
            'old_price' => (int)round((float)(isset($v['old_price']) ? $v['old_price'] : 0)),
            'image' => $img(isset($v['image']) ? $v['image'] : ''), 'preview' => $img(isset($v['preview']) ? $v['preview'] : ''));
    }
    $tiers = array();
    $mode = isset($p['qty_mode']) ? $p['qty_mode'] : '';
    if ($mode !== 'simple' && !empty($p['qty_opts']) && is_array($p['qty_opts'])) foreach ($p['qty_opts'] as $q) {
        $c = (int)(isset($q['count']) ? $q['count'] : 0); $d = (float)(isset($q['discount']) ? $q['discount'] : 0);
        if ($c >= 2 && $d > 0 && $d < 90) $tiers[] = array('count' => $c, 'discount' => $d);
    }
    usort($tiers, function ($a, $b) { return $a['count'] - $b['count']; });
    $promos = array();
    if (!empty($p['promo_codes']) && is_array($p['promo_codes'])) foreach ($p['promo_codes'] as $pr) {
        $code = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', isset($pr['code']) ? $pr['code'] : ''));
        $pct = (int)(isset($pr['percent']) ? $pr['percent'] : 0);
        if ($code !== '' && $pct > 0 && $pct < 90) $promos[] = array('code' => $code, 'percent' => $pct, 'expires' => (int)(isset($pr['expires']) ? $pr['expires'] : 0));
    }
    $offer = null;
    if (!empty($p['offer_id']) && !empty($set['offers']) && is_array($set['offers'])) foreach ($set['offers'] as $o) {
        if (isset($o['id']) && (string)$o['id'] === (string)$p['offer_id'] && trim(isset($o['text']) ? $o['text'] : '') !== '') $offer = array('text' => trim($o['text']), 'code' => trim(isset($o['code']) ? $o['code'] : ''));
    }
    $dimgs = array();
    if (!empty($p['detail_images']) && is_array($p['detail_images'])) foreach ($p['detail_images'] as $fn) { $u = $img($fn); if ($u !== '') $dimgs[] = $u; }
    $related = array();
    if (!empty($p['related_slugs']) && is_array($p['related_slugs'])) foreach ($p['related_slugs'] as $rs) if (preg_match('/^[a-z0-9][a-z0-9_-]*$/', (string)$rs)) $related[] = (string)$rs;
    return array(
        'whatsapp' => trim(isset($p['whatsapp']) ? (string)$p['whatsapp'] : ''),
        'badge' => mb_substr(trim(isset($p['discount']) ? (string)$p['discount'] : ''), 0, 30),
        'variants' => $variants, 'tiers' => $tiers, 'promos' => $promos, 'offer' => $offer,
        'detail_html' => zv_detail_html(isset($p['detail']) ? (string)$p['detail'] : '', $web),
        'detail_images' => $dimgs, 'detail_img_pos' => in_array(isset($p['detail_img_pos']) ? $p['detail_img_pos'] : '', array('top', 'inline', 'bottom'), true) ? $p['detail_img_pos'] : 'bottom',
        'legal' => isset($p['legal_type']) ? (string)$p['legal_type'] : 'ecommerce',
        'related' => array_slice($related, 0, 12),
    );
}

// Product detail from the admin editor: plain text -> paragraphs; HTML -> allow-list sanitiser (DOM based)
function zv_detail_html($detail, $web) {
    $detail = trim((string)$detail);
    if ($detail === '') return '';
    if (!preg_match('/<\s*[a-zA-Z][^>]*>/', $detail)) {
        $out = '';
        foreach (preg_split('/\r?\n/', $detail) as $line) { $line = trim($line); if ($line !== '') $out .= '<p>' . zv_h($line) . '</p>'; }
        return $out;
    }
    if (!class_exists('DOMDocument')) return '<p>' . nl2br(zv_h(strip_tags($detail))) . '</p>';
    $allowed = array('p', 'br', 'b', 'strong', 'i', 'em', 'u', 's', 'h2', 'h3', 'h4', 'h5', 'ul', 'ol', 'li', 'blockquote', 'span', 'div', 'a', 'img',
        'figure', 'figcaption', 'table', 'thead', 'tbody', 'tr', 'th', 'td', 'hr', 'small', 'sub', 'sup');
    $cssOk = array('text-align', 'color', 'background-color', 'font-weight', 'font-style', 'text-decoration', 'width', 'max-width', 'height',
        'margin', 'margin-top', 'margin-bottom', 'margin-left', 'margin-right', 'padding', 'border-radius', 'float', 'display', 'font-size', 'line-height');
    $doc = new DOMDocument();
    $prev = libxml_use_internal_errors(true);
    $doc->loadHTML('<?xml encoding="utf-8"?><div id="zvroot">' . $detail . '</div>', LIBXML_NONET);
    libxml_clear_errors(); libxml_use_internal_errors($prev);
    $root = $doc->getElementById('zvroot');
    if (!$root) return '';
    $walk = function ($node) use (&$walk, $allowed, $cssOk, $web, $doc) {
        for ($i = $node->childNodes->length - 1; $i >= 0; $i--) {
            $c = $node->childNodes->item($i);
            if ($c->nodeType === XML_COMMENT_NODE) { $node->removeChild($c); continue; }
            if ($c->nodeType !== XML_ELEMENT_NODE) continue;
            $tag = strtolower($c->nodeName);
            if (in_array($tag, array('script', 'style', 'iframe', 'object', 'embed', 'form', 'input', 'button', 'textarea', 'select', 'link', 'meta', 'base', 'svg', 'math', 'video', 'audio', 'frame', 'frameset'), true)) { $node->removeChild($c); continue; }
            $walk($c);
            if (!in_array($tag, $allowed, true)) {                       // unknown tag: keep its children
                while ($c->firstChild) $node->insertBefore($c->firstChild, $c);
                $node->removeChild($c); continue;
            }
            $keep = array();
            foreach (iterator_to_array($c->attributes) as $a) {
                $n = strtolower($a->name); $v = trim($a->value);
                if ($n === 'style') {
                    $css = array();
                    foreach (explode(';', $v) as $decl) {
                        $kv = explode(':', $decl, 2); if (count($kv) < 2) continue;
                        $k = strtolower(trim($kv[0])); $val = trim($kv[1]);
                        if (in_array($k, $cssOk, true) && !preg_match('/url\s*\(|expression|javascript|[<>"\\\\]/i', $val)) $css[] = $k . ':' . $val;
                    }
                    if ($css) $keep['style'] = implode(';', $css);
                } elseif ($tag === 'a' && $n === 'href') {
                    if (preg_match('~^(https?://|mailto:|tel:|#|\?)~i', $v)) $keep['href'] = $v;
                } elseif ($tag === 'img' && $n === 'src') {
                    if (preg_match('~^https?://~i', $v) || preg_match('~^data:image/(png|jpe?g|gif|webp);base64,~i', $v)) $keep['src'] = $v;
                    elseif (strpos($v, '..') === false && preg_match('~^[a-z0-9_./-]+$~i', $v)) $keep['src'] = $web . '/img/' . basename($v);
                } elseif (in_array($n, array('alt', 'title', 'colspan', 'rowspan'), true) || ($tag === 'img' && in_array($n, array('width', 'height'), true))) {
                    $keep[$n] = mb_substr($v, 0, 200);
                }
            }
            while ($c->attributes->length) $c->removeAttribute($c->attributes->item(0)->name);
            foreach ($keep as $n => $v) $c->setAttribute($n, $v);
            if ($tag === 'a') { $c->setAttribute('rel', 'nofollow noopener'); $c->setAttribute('target', '_blank'); }
            if ($tag === 'img') $c->setAttribute('loading', 'lazy');
        }
    };
    $walk($root);
    $html = '';
    foreach ($root->childNodes as $ch) $html .= $doc->saveHTML($ch);
    return $html;
}

// Reviews written in admin.php (Reviews panel) and approved customer reviews - data/posts/<slug>/reviews.json
function zv_reviews($slug) {
    $web = zv_post_web($slug);
    $all = json_decode((string)@file_get_contents(ZV_ROOT . '/' . $web . '/reviews.json'), true);
    $out = array('list' => array(), 'count' => 0, 'avg' => 0, 'dist' => array(5 => 0, 4 => 0, 3 => 0, 2 => 0, 1 => 0));
    if (!is_array($all)) return $out;
    $map = array(); $order = array();
    foreach ($all as $r) {
        if (!is_array($r) || !empty($r['parent_id']) || (isset($r['approved']) && $r['approved'] === false)) continue;
        $id = isset($r['id']) ? (string)$r['id'] : uniqid();
        $imgs = array(); foreach ((isset($r['images']) && is_array($r['images']) ? $r['images'] : array()) as $fn) { $fn = basename((string)$fn); if ($fn !== '') $imgs[] = $web . '/img/' . $fn; }
        $map[$id] = array('name' => trim(isset($r['name']) ? (string)$r['name'] : '') ?: 'Customer', 'rating' => max(1, min(5, (int)(isset($r['rating']) ? $r['rating'] : 5))),
            'text' => trim(isset($r['text']) ? (string)$r['text'] : ''), 'date' => isset($r['date']) ? (string)$r['date'] : '', 'images' => $imgs, 'replies' => array());
        $order[] = $id;
    }
    foreach ($all as $r) {
        if (!is_array($r) || empty($r['parent_id']) || !isset($map[$r['parent_id']])) continue;
        if (isset($r['approved']) && $r['approved'] === false) continue;
        $map[$r['parent_id']]['replies'][] = array('admin' => !empty($r['is_admin']), 'name' => !empty($r['is_admin']) ? 'ZAVI COLLECTION' : (string)(isset($r['name']) ? $r['name'] : ''), 'text' => trim(isset($r['text']) ? (string)$r['text'] : ''), 'date' => isset($r['date']) ? (string)$r['date'] : '');
    }
    $sum = 0;
    foreach ($order as $id) { $out['list'][] = $map[$id]; $sum += $map[$id]['rating']; $out['dist'][$map[$id]['rating']]++; }
    $out['count'] = count($out['list']);
    $out['avg'] = $out['count'] ? round($sum / $out['count'], 1) : 0;
    return $out;
}

// ---------------------------------------------------------------- product queries
function zv_hydrate(array $r) {
    $r['colors'] = zv_arr($r['colors']); $r['sizes'] = zv_arr($r['sizes']); $r['size_stock'] = zv_arr($r['size_stock']);
    $r['specs'] = zv_arr($r['specs']); $r['features'] = zv_arr($r['features']); $r['highlights'] = zv_arr($r['highlights']);
    $r['images'] = array();
    $x = zv_arr(isset($r['extra']) ? $r['extra'] : '');
    $r['extra'] = $x + array('whatsapp' => '', 'badge' => '', 'variants' => array(), 'tiers' => array(), 'promos' => array(), 'offer' => null,
        'detail_html' => '', 'detail_images' => array(), 'detail_img_pos' => 'bottom', 'legal' => 'ecommerce', 'related' => array());
    return $r;
}
function zv_attach_images(array &$rows, $all = false) {
    if (!$rows) return;
    $ids = array(); foreach ($rows as $r) $ids[] = (int)$r['id'];
    $in = implode(',', $ids);
    $q = zv_db()->query("SELECT product_id,path FROM zv_product_images WHERE product_id IN ($in) ORDER BY product_id, sort_order");
    $map = array();
    foreach ($q as $im) { $pid = (int)$im['product_id']; if (!$all && isset($map[$pid]) && count($map[$pid]) >= 2) continue; $map[$pid][] = $im['path']; }
    foreach ($rows as &$r) $r['images'] = isset($map[(int)$r['id']]) ? $map[(int)$r['id']] : array();
}
function zv_is_new_row($r) {
    if (!empty($r['is_new'])) return true;
    return !empty($r['created_at']) && strtotime($r['created_at']) > time() - 21 * 86400;
}

// Build WHERE for listing. $o keys: src, cat, sub, gender, q, sizes[], colors[], min, max, instock, exclude
function zv_where(array $o, array &$args) {
    $w = array('p.active=1');
    $src = isset($o['src']) ? (string)$o['src'] : '';
    if ($src === 'new') { $w[] = '(p.is_new=1 OR p.created_at > ?)'; $args[] = date('Y-m-d H:i:s', time() - 21 * 86400); }
    elseif ($src === 'trending') $w[] = 'p.is_trending=1';
    elseif ($src === 'sale') $w[] = 'p.compare_price IS NOT NULL AND p.compare_price > p.price';
    elseif (strpos($src, 'c:') === 0) { $o['cat'] = substr($src, 2); }
    elseif (strpos($src, 'g:') === 0) { $o['gender'] = substr($src, 2); }
    if (!empty($o['cat'])) { $w[] = '(LOWER(p.category)=LOWER(?) OR LOWER(REPLACE(p.category," ","-"))=LOWER(?) OR LOWER(p.subcategory)=LOWER(?))'; array_push($args, $o['cat'], $o['cat'], $o['cat']); }
    if (!empty($o['sub'])) { $w[] = 'LOWER(p.subcategory)=LOWER(?)'; $args[] = $o['sub']; }
    if (!empty($o['gender'])) { $w[] = '(p.gender=? OR p.gender="unisex")'; $args[] = strtolower($o['gender']); }
    if (!empty($o['q'])) {
        foreach (preg_split('/\s+/', trim($o['q'])) as $word) {
            if ($word === '') continue;
            $w[] = '(p.title LIKE ? OR p.category LIKE ? OR p.subcategory LIKE ? OR p.fabric LIKE ? OR p.tags LIKE ? OR p.design LIKE ? OR p.colors LIKE ?)';
            $lk = '%' . $word . '%'; array_push($args, $lk, $lk, $lk, $lk, $lk, $lk, $lk);
        }
    }
    if (!empty($o['sizes'])) {
        $in = implode(',', array_fill(0, count($o['sizes']), '?'));
        $w[] = "EXISTS (SELECT 1 FROM zv_variants v WHERE v.product_id=p.id AND v.size IN ($in) AND (v.stock IS NULL OR v.stock>0))";
        foreach ($o['sizes'] as $s) $args[] = $s;
    }
    if (!empty($o['colors'])) {
        $in = implode(',', array_fill(0, count($o['colors']), '?'));
        $w[] = "EXISTS (SELECT 1 FROM zv_variants v WHERE v.product_id=p.id AND v.color IN ($in))";
        foreach ($o['colors'] as $c) $args[] = $c;
    }
    if (isset($o['min']) && $o['min'] !== '' && $o['min'] !== null) { $w[] = 'p.price >= ?'; $args[] = (int)$o['min']; }
    if (isset($o['max']) && $o['max'] !== '' && $o['max'] !== null) { $w[] = 'p.price <= ?'; $args[] = (int)$o['max']; }
    if (!empty($o['instock'])) $w[] = 'p.in_stock=1';
    if (!empty($o['exclude'])) { $w[] = 'p.id <> ?'; $args[] = (int)$o['exclude']; }
    return implode(' AND ', $w);
}
function zv_products(array $o = array()) {
    $args = array();
    $where = zv_where($o, $args);
    $sorts = array('new' => 'COALESCE(p.created_at,"1970-01-01") DESC, p.id DESC', 'price_asc' => 'p.price ASC', 'price_desc' => 'p.price DESC',
        'name' => 'p.title ASC', 'featured' => 'p.sort_order ASC, p.id DESC');
    $sort = isset($o['sort'], $sorts[$o['sort']]) ? $sorts[$o['sort']] : $sorts['featured'];
    $limit = isset($o['limit']) ? max(1, min(200, (int)$o['limit'])) : 48;
    $offset = isset($o['offset']) ? max(0, (int)$o['offset']) : 0;
    $db = zv_db();
    $c = $db->prepare("SELECT COUNT(*) FROM zv_products p WHERE $where"); $c->execute($args);
    $total = (int)$c->fetchColumn();
    $s = $db->prepare("SELECT p.* FROM zv_products p WHERE $where ORDER BY $sort LIMIT $limit OFFSET $offset"); $s->execute($args);
    $rows = array_map('zv_hydrate', $s->fetchAll());
    zv_attach_images($rows);
    return array('items' => $rows, 'total' => $total);
}
function zv_product($slug) {
    $s = zv_db()->prepare('SELECT * FROM zv_products WHERE slug=? AND active=1'); $s->execute(array((string)$slug));
    $r = $s->fetch(); if (!$r) return null;
    $rows = array(zv_hydrate($r)); zv_attach_images($rows, true); return $rows[0];
}
function zv_product_by_id($id) {
    $s = zv_db()->prepare('SELECT * FROM zv_products WHERE id=? AND active=1'); $s->execute(array((int)$id));
    $r = $s->fetch(); if (!$r) return null;
    $rows = array(zv_hydrate($r)); zv_attach_images($rows); return $rows[0];
}
// Filter choices for a listing (sizes, colours, categories, price range) - computed without the size/colour/price filters
function zv_facets(array $o) {
    unset($o['sizes'], $o['colors'], $o['min'], $o['max'], $o['instock']);
    $args = array(); $where = zv_where($o, $args); $db = zv_db();
    $sz = $db->prepare("SELECT DISTINCT v.size FROM zv_variants v JOIN zv_products p ON p.id=v.product_id WHERE $where AND v.size<>''"); $sz->execute($args);
    $sizes = $sz->fetchAll(PDO::FETCH_COLUMN); usort($sizes, function ($a, $b) { return zv_size_order($a) - zv_size_order($b); });
    $cl = $db->prepare("SELECT p.colors FROM zv_products p WHERE $where"); $cl->execute($args);
    $colors = array();
    foreach ($cl->fetchAll(PDO::FETCH_COLUMN) as $j) foreach (zv_arr($j) as $c) $colors[$c['name']] = $c['hex'];
    ksort($colors);
    $pr = $db->prepare("SELECT MIN(p.price) mn, MAX(p.price) mx FROM zv_products p WHERE $where"); $pr->execute($args);
    $range = $pr->fetch();
    unset($o['cat'], $o['sub']); $a2 = array(); $w2 = zv_where($o, $a2);
    $ct = $db->prepare("SELECT p.category, COUNT(*) n FROM zv_products p WHERE $w2 AND p.category<>'' GROUP BY p.category ORDER BY p.category"); $ct->execute($a2);
    return array('sizes' => $sizes, 'colors' => $colors, 'min' => (int)$range['mn'], 'max' => (int)$range['mx'], 'cats' => $ct->fetchAll());
}
function zv_categories() { return zv_db()->query('SELECT * FROM zv_categories ORDER BY sort_order')->fetchAll(); }

// ---------------------------------------------------------------- storefront content (admin > Homepage)
function zv_content_defaults() {
    $d = 'assets/demo/';
    return array(
        'announcement' => 'FREE DELIVERY ALL OVER PAKISTAN  |  CASH ON DELIVERY',
        // gender links: mobile top bar + desktop header left (like WOMAN | MAN | TEENS)
        'topnav' => array(
            array('label' => 'WOMEN', 'url' => '?g=women'), array('label' => 'MEN', 'url' => '?g=men'),
            array('label' => 'TEENS', 'url' => '?g=teens'),
        ),
        // category row: desktop second header row + mobile menu list (like NEW IN | READY TO WEAR | ...)
        'catnav' => array(
            array('label' => 'NEW IN', 'url' => '?c=new'), array('label' => 'READY TO WEAR', 'url' => '?q=ready'),
            array('label' => 'UNSTITCHED', 'url' => '?q=unstitched'), array('label' => 'FORMALS', 'url' => '?q=formal'),
            array('label' => 'DRESSES', 'url' => '?q=dress'), array('label' => 'OUTERWEAR', 'url' => '?q=coat'),
            array('label' => 'SALE', 'url' => '?c=sale'),
        ),
        'logo_text' => 'ZAVI', 'logo_sub' => 'COLLECTION', 'logo_img' => '',
        'sections' => array('hero', 'cats', 'video', 'trending', 'promo2', 'fits', 'promo3', 'locator', 'newsletter'),
        'hidden' => array(),
        'hero' => array('img' => $d . 'hero-camel-coat.jpg', 'img_m' => $d . 'hero-camel-coat.jpg', 'script' => 'Curated', 'title' => 'Winter Edit',
            'text' => 'Refined layers for the new season', 'btn' => 'SHOP NOW', 'url' => '?c=new', 'pos' => 'right'),
        'cats_title' => 'SHOP BY CATEGORY',
        'cats' => array(
            array('title' => 'NEW ARRIVALS', 'img' => $d . 'cat-new.jpg', 'url' => '?c=new'),
            array('title' => 'WOMEN', 'img' => $d . 'cat-women.jpg', 'url' => '?g=women'),
            array('title' => 'DRESSES', 'img' => $d . 'cat-dresses.jpg', 'url' => '?q=dress'),
            array('title' => 'OUTERWEAR', 'img' => $d . 'cat-outerwear.jpg', 'url' => '?q=coat'),
            array('title' => 'MEN', 'img' => $d . 'cat-men.jpg', 'url' => '?g=men'),
            array('title' => 'SHIRTS', 'img' => $d . 'cat-shirts.jpg', 'url' => '?q=shirt'),
        ),
        'video' => array('src' => '', 'poster' => $d . 'campaign-knit.jpg', 'kicker' => "The season's must-have.", 'title' => 'WINTER COLLECTION',
            'btn' => 'SHOP NOW', 'url' => '?c=new'),
        'trending_title' => 'TRENDING',
        'trending_tabs' => array(array('label' => 'New In', 'src' => 'new'), array('label' => 'Women', 'src' => 'g:women'), array('label' => 'Men', 'src' => 'g:men')),
        'promo2' => array(
            array('title' => 'CO-ORDS', 'sub' => 'READY TO WEAR', 'img' => $d . 'p-knit-poncho.jpg', 'url' => '?q=co-ord'),
            array('title' => 'FORMALS', 'sub' => 'EVENING EDIT', 'img' => $d . 'p-plum-gown.jpg', 'url' => '?q=formal'),
        ),
        'fits_title' => 'TRENDING FITS', 'fits_src' => 'trending',
        'promo3' => array(
            array('title' => 'DRESSES', 'img' => $d . 'p-floral-dress.jpg', 'url' => '?q=dress'),
            array('title' => 'COATS', 'img' => $d . 'p-camel-coat.jpg', 'url' => '?q=coat'),
            array('title' => 'BLAZERS', 'img' => $d . 'p-navy-blazer.jpg', 'url' => '?q=blazer'),
        ),
        'locator' => array('mode' => 'story', 'img' => $d . 'story-rack.jpg', 'title' => 'OUR STORY', 'text' => 'Thoughtfully made clothing, finished by hand in Pakistan.', 'url' => '?page=about'),
        'newsletter' => array('title' => 'SIGN UP FOR OUR NEWSLETTER', 'note' => 'By providing your email, you agree to receive marketing email from ZAVI COLLECTION and accept our Privacy Policy and Terms.'),
        'contact' => array('phone' => '+92 300 1234567', 'hours' => '(MON - SUN: 9:00AM - 11:00PM)', 'email' => 'info@zavicollection.pk', 'whatsapp' => ''),
        'social' => array('facebook' => '', 'instagram' => '', 'youtube' => '', 'tiktok' => ''),
        'payments' => array('Cash on Delivery'),
        'delivery' => array('fee' => 0, 'free_over' => 0, 'eta' => '3-5 working days'),
        'cities' => 'Karachi, Lahore, Islamabad, Rawalpindi, Faisalabad, Multan, Peshawar, Quetta, Sialkot, Gujranwala, Hyderabad, Bahawalpur, Sargodha, Abbottabad, Sukkur',
        'size_guide' => "Size | Chest | Length | Shoulder\nXS | 34 | 38 | 13.5\nS | 36 | 39 | 14\nM | 38 | 40 | 14.5\nL | 40 | 41 | 15\nXL | 42 | 42 | 15.5",
        'pages' => array(
            'about' => array('title' => 'About Us', 'body' => "ZAVI COLLECTION makes modern clothing for women and men in Pakistan.\n\nWe focus on good fabric, careful finishing and fair prices, and we deliver all over Pakistan with cash on delivery."),
            'contact' => array('title' => 'Contact Us', 'body' => "Call or WhatsApp us 7 days a week, 9AM to 11PM.\n\nPhone: +92 300 1234567\nEmail: info@zavicollection.pk"),
            'delivery' => array('title' => 'Delivery & Orders', 'body' => "We deliver all over Pakistan. Orders usually arrive in 3-5 working days.\n\nYou pay in cash when the parcel reaches you. Our team may call to confirm your order before dispatch."),
            'returns' => array('title' => 'Returns & Exchanges', 'body' => "Exchange within 7 days of delivery for a different size or colour (subject to availability).\n\nItems must be unworn and unwashed, with original tags. Contact us to start an exchange or return."),
            'payment' => array('title' => 'Payment Guide', 'body' => "Pay with Cash on Delivery: pay the rider when your parcel arrives. No card details are ever needed on this website."),
            'privacy' => array('title' => 'Privacy Policy', 'body' => "We only collect what is needed to deliver your order: name, phone, email and address. We never sell your data; it is shared only with the courier delivering your order. Ask us any time to see, correct or delete your information."),
            'terms' => array('title' => 'Terms & Conditions', 'body' => "Prices are in Pakistani Rupees. Orders are confirmed by our team before dispatch. Colours may look slightly different on different screens."),
            'careers' => array('title' => 'Careers', 'body' => "We are always happy to hear from people who love fashion. Email your CV to info@zavicollection.pk."),
        ),
    );
}
function zv_content() {
    static $c = null;
    if ($c !== null) return $c;
    $def = zv_content_defaults();
    $s = zv_db()->prepare('SELECT v FROM zv_content WHERE k=?'); $s->execute(array('storefront'));
    $saved = zv_arr($s->fetchColumn());
    $c = $def;
    foreach ($saved as $k => $v) {
        if (!array_key_exists($k, $def)) continue;
        if (is_array($def[$k]) && is_array($v) && array_keys($def[$k]) !== range(0, count($def[$k]) - 1)) {
            $c[$k] = array_merge($def[$k], $v);            // associative: merge keys
        } else {
            $c[$k] = $v;                                    // lists / scalars: replace
        }
    }
    if (isset($saved['pages']) && is_array($saved['pages'])) {
        $c['pages'] = $def['pages'];
        foreach ($saved['pages'] as $k => $pg) if (isset($def['pages'][$k]) && is_array($pg)) $c['pages'][$k] = array_merge($def['pages'][$k], $pg);
    }
    return $c;
}
function zv_content_save(array $data) {
    zv_db()->prepare('INSERT INTO zv_content (k,v,updated_at) VALUES (?,?,?) ON DUPLICATE KEY UPDATE v=VALUES(v), updated_at=VALUES(updated_at)')
        ->execute(array('storefront', zv_json($data), zv_now()));
}

// ---------------------------------------------------------------- session / csrf / customer
function zv_session() { if (session_status() !== PHP_SESSION_ACTIVE) session_start(); }
function zv_csrf() {
    zv_session();
    if (empty($_SESSION['zv_csrf'])) $_SESSION['zv_csrf'] = bin2hex(random_bytes(16));
    return $_SESSION['zv_csrf'];
}
function zv_csrf_ok($t) { zv_session(); return is_string($t) && !empty($_SESSION['zv_csrf']) && hash_equals($_SESSION['zv_csrf'], $t); }

function zv_customer() {
    static $c = false;
    if ($c !== false) return $c;
    zv_session();
    $c = null;
    if (!empty($_SESSION['zv_cid'])) {
        $s = zv_db()->prepare('SELECT id,name,phone,email,address,city FROM zv_customers WHERE id=?'); $s->execute(array((int)$_SESSION['zv_cid']));
        $c = $s->fetch() ?: null;
        if (!$c) unset($_SESSION['zv_cid']);
    }
    return $c;
}
function zv_norm_phone($p) {
    $d = preg_replace('/\D+/', '', (string)$p);
    if (strpos($d, '92') === 0 && strlen($d) === 12) $d = '0' . substr($d, 2);
    return $d;
}
function zv_valid_phone($p) { return (bool)preg_match('/^0\d{9,10}$/', zv_norm_phone($p)); }

function zv_register($name, $phone, $email, $pass) {
    $name = trim($name); $email = strtolower(trim($email)); $phone = zv_norm_phone($phone);
    if (mb_strlen($name) < 2) return 'Please enter your name.';
    if (!zv_valid_phone($phone)) return 'Please enter a valid mobile number, e.g. 03001234567.';
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) return 'Please enter a valid email address.';
    if (strlen($pass) < 8) return 'Password must be at least 8 characters.';
    $db = zv_db();
    $s = $db->prepare('SELECT id FROM zv_customers WHERE email=?'); $s->execute(array($email));
    if ($s->fetchColumn()) return 'An account with this email already exists. Please log in.';
    $db->prepare('INSERT INTO zv_customers (name,phone,email,pass_hash,created_at,last_login) VALUES (?,?,?,?,?,?)')
       ->execute(array($name, $phone, $email, password_hash($pass, PASSWORD_DEFAULT), zv_now(), zv_now()));
    zv_login_as((int)$db->lastInsertId());
    return true;
}
function zv_login($id, $pass) {
    zv_session();
    $now = time();
    $_SESSION['zv_fail'] = array_values(array_filter(isset($_SESSION['zv_fail']) ? $_SESSION['zv_fail'] : array(), function ($t) use ($now) { return $t > $now - 900; }));
    if (count($_SESSION['zv_fail']) >= 8) return 'Too many attempts. Please wait 15 minutes and try again.';
    $id = trim($id); $db = zv_db();
    if (strpos($id, '@') !== false) { $s = $db->prepare('SELECT id,pass_hash FROM zv_customers WHERE email=?'); $s->execute(array(strtolower($id))); }
    else { $s = $db->prepare('SELECT id,pass_hash FROM zv_customers WHERE phone=? ORDER BY id LIMIT 1'); $s->execute(array(zv_norm_phone($id))); }
    $r = $s->fetch();
    if (!$r || !password_verify($pass, $r['pass_hash'])) { $_SESSION['zv_fail'][] = $now; return 'Email/phone or password is incorrect.'; }
    if (password_needs_rehash($r['pass_hash'], PASSWORD_DEFAULT)) $db->prepare('UPDATE zv_customers SET pass_hash=? WHERE id=?')->execute(array(password_hash($pass, PASSWORD_DEFAULT), $r['id']));
    $db->prepare('UPDATE zv_customers SET last_login=? WHERE id=?')->execute(array(zv_now(), $r['id']));
    zv_login_as((int)$r['id']);
    return true;
}
function zv_login_as($id) {
    zv_session(); session_regenerate_id(true);
    $_SESSION['zv_cid'] = $id; $_SESSION['zv_fail'] = array();
    // move guest wishlist into the account
    $ids = isset($_SESSION['zv_wish']) ? $_SESSION['zv_wish'] : array();
    $ins = zv_db()->prepare('INSERT IGNORE INTO zv_wishlist (customer_id,product_id,created_at) SELECT ?,id,? FROM zv_products WHERE id=?');
    foreach ($ids as $pid) $ins->execute(array($id, zv_now(), (int)$pid));
    $_SESSION['zv_wish'] = array();
}
function zv_logout() { zv_session(); unset($_SESSION['zv_cid']); session_regenerate_id(true); }

// Returns the reset link token (sent by email); always behaves the same whether or not the email exists.
function zv_reset_request($email, $baseUrl) {
    $email = strtolower(trim($email));
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) return false;
    $s = zv_db()->prepare('SELECT id,name FROM zv_customers WHERE email=?'); $s->execute(array($email));
    $r = $s->fetch(); if (!$r) return false;
    $tok = bin2hex(random_bytes(24));
    zv_db()->prepare('UPDATE zv_customers SET reset_hash=?, reset_expires=? WHERE id=?')->execute(array(hash('sha256', $tok), date('Y-m-d H:i:s', time() + 3600), $r['id']));
    $link = $baseUrl . '?account=reset&token=' . $tok;
    $body = "Hi " . $r['name'] . ",\n\nUse this link within 1 hour to set a new password:\n" . $link . "\n\nIf you did not ask for this, ignore this email.\n\nZAVI COLLECTION";
    @mail($email, 'Reset your ZAVI COLLECTION password', $body, 'From: no-reply@' . preg_replace('/^www\./', '', isset($_SERVER['HTTP_HOST']) ? $_SERVER['HTTP_HOST'] : 'localhost'));
    return $tok;
}
function zv_reset_check($tok) {
    if (!preg_match('/^[a-f0-9]{48}$/', (string)$tok)) return null;
    $s = zv_db()->prepare('SELECT id FROM zv_customers WHERE reset_hash=? AND reset_expires > ?'); $s->execute(array(hash('sha256', $tok), zv_now()));
    $id = $s->fetchColumn(); return $id ? (int)$id : null;
}
function zv_reset_do($tok, $pass) {
    $id = zv_reset_check($tok);
    if (!$id) return 'This reset link is invalid or has expired. Please request a new one.';
    if (strlen($pass) < 8) return 'Password must be at least 8 characters.';
    zv_db()->prepare('UPDATE zv_customers SET pass_hash=?, reset_hash=NULL, reset_expires=NULL WHERE id=?')->execute(array(password_hash($pass, PASSWORD_DEFAULT), $id));
    zv_login_as($id);
    return true;
}

// ---------------------------------------------------------------- wishlist
function zv_wish_ids() {
    zv_session(); $c = zv_customer();
    if ($c) { $s = zv_db()->prepare('SELECT product_id FROM zv_wishlist WHERE customer_id=? ORDER BY created_at DESC'); $s->execute(array($c['id'])); return array_map('intval', $s->fetchAll(PDO::FETCH_COLUMN)); }
    return array_map('intval', isset($_SESSION['zv_wish']) ? $_SESSION['zv_wish'] : array());
}
function zv_wish_toggle($pid) {
    $pid = (int)$pid; if (!zv_product_by_id($pid)) return null;
    $c = zv_customer(); $on = in_array($pid, zv_wish_ids(), true);
    if ($c) {
        if ($on) zv_db()->prepare('DELETE FROM zv_wishlist WHERE customer_id=? AND product_id=?')->execute(array($c['id'], $pid));
        else zv_db()->prepare('INSERT IGNORE INTO zv_wishlist (customer_id,product_id,created_at) VALUES (?,?,?)')->execute(array($c['id'], $pid, zv_now()));
    } else {
        $l = isset($_SESSION['zv_wish']) ? $_SESSION['zv_wish'] : array();
        $l = $on ? array_values(array_diff($l, array($pid))) : array_merge(array($pid), $l);
        $_SESSION['zv_wish'] = array_slice($l, 0, 100);
    }
    return !$on;
}

// ---------------------------------------------------------------- bag (session)
function zv_cart() { zv_session(); return isset($_SESSION['zv_cart']) && is_array($_SESSION['zv_cart']) ? $_SESSION['zv_cart'] : array(); }
function zv_cart_save($c) { zv_session(); $_SESSION['zv_cart'] = $c; }
// stock available for a size (null = not tracked)
function zv_avail(array $p, $size) {
    if ($size !== '' && isset($p['size_stock'][$size]) && is_numeric($p['size_stock'][$size])) return (int)$p['size_stock'][$size];
    if ($p['stock'] !== null && $p['stock'] !== '') return (int)$p['stock'];
    return null;
}
function zv_validate_choice(array $p, $size, $color, $variant = '') {
    if ($p['sizes'] && !in_array($size, $p['sizes'], true)) return 'Please select a size.';
    $names = array(); foreach ($p['colors'] as $c) $names[] = $c['name'];
    if (count($names) > 1 && !in_array($color, $names, true)) return 'Please select a colour.';
    if ($p['extra']['variants'] && !zv_variant($p, $variant)) return 'Please select an option.';
    return true;
}
function zv_variant(array $p, $name) {
    foreach ($p['extra']['variants'] as $v) if ($v['name'] === $name) return $v;
    return null;
}
// price of one piece (variant price when the admin set one)
function zv_unit_price(array $p, $variant) {
    $v = $variant !== '' ? zv_variant($p, $variant) : null;
    return ($v && $v['price'] > 0) ? $v['price'] : (int)$p['price'];
}
// quantity discount % from the admin's "qty_opts" tiers (e.g. 2 pcs = 13%, 3 pcs = 18%)
function zv_tier_pct(array $p, $qty) {
    $pct = 0; foreach ($p['extra']['tiers'] as $t) if ($qty >= $t['count']) $pct = $t['discount'];
    return $pct;
}
function zv_live_promos(array $p) {
    $out = array(); foreach ($p['extra']['promos'] as $pr) if (!$pr['expires'] || $pr['expires'] > time()) $out[] = $pr;
    usort($out, function ($a, $b) { return $b['percent'] - $a['percent']; });
    return $out;
}
function zv_cart_add($pid, $size, $color, $qty, $variant = '') {
    $p = zv_product_by_id($pid); if (!$p) return 'This product is no longer available.';
    $size = trim((string)$size); $color = trim((string)$color); $variant = trim((string)$variant);
    if (count($p['colors']) === 1 && $color === '') $color = $p['colors'][0]['name'];
    if (count($p['extra']['variants']) === 1 && $variant === '') $variant = $p['extra']['variants'][0]['name'];
    if (!$p['sizes']) $size = '';
    if (!$p['extra']['variants']) $variant = '';
    $ok = zv_validate_choice($p, $size, $color, $variant); if ($ok !== true) return $ok;
    $qty = max(1, min(10, (int)$qty));
    $cart = zv_cart(); $key = $p['id'] . '|' . $size . '|' . $color . '|' . $variant;
    $have = isset($cart[$key]) ? $cart[$key]['qty'] : 0;
    $av = zv_avail($p, $size);
    if ($av !== null && $have + $qty > $av) return $av <= 0 ? 'Sorry, this ' . ($size !== '' ? 'size' : 'item') . ' is sold out.' : 'Only ' . $av . ' left in stock.';
    $cart[$key] = array('pid' => (int)$p['id'], 'size' => $size, 'color' => $color, 'variant' => $variant, 'qty' => min(10, $have + $qty));
    zv_cart_save($cart);
    return true;
}
function zv_cart_set($key, $qty) {
    $cart = zv_cart(); if (!isset($cart[$key])) return 'Item not found in bag.';
    $qty = (int)$qty;
    if ($qty <= 0) { unset($cart[$key]); zv_cart_save($cart); return true; }
    $p = zv_product_by_id($cart[$key]['pid']); if (!$p) { unset($cart[$key]); zv_cart_save($cart); return 'This product is no longer available.'; }
    $av = zv_avail($p, $cart[$key]['size']);
    if ($av !== null && $qty > $av) return 'Only ' . max(0, $av) . ' left in stock.';
    $cart[$key]['qty'] = min(10, $qty); zv_cart_save($cart); return true;
}
// coupon = one of the admin's per-product promo codes; applies to the products that have it
function zv_coupon_set($code) {
    zv_session();
    $code = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', (string)$code));
    if ($code === '') { unset($_SESSION['zv_coupon']); return true; }
    foreach (zv_cart() as $it) {
        $p = zv_product_by_id($it['pid']); if (!$p) continue;
        foreach (zv_live_promos($p) as $pr) if ($pr['code'] === $code) { $_SESSION['zv_coupon'] = $code; return true; }
    }
    return 'This code is not valid for the items in your bag (or it has expired).';
}
function zv_cart_lines() {
    zv_session();
    $lines = array(); $sub = 0; $disc = 0; $count = 0; $cart = zv_cart(); $changed = false;
    $coupon = isset($_SESSION['zv_coupon']) ? $_SESSION['zv_coupon'] : ''; $couponUsed = false;
    $prods = array(); $perProductQty = array();
    foreach ($cart as $key => $it) {
        $p = zv_product_by_id($it['pid']);
        if (!$p) { unset($cart[$key]); $changed = true; continue; }
        $prods[$key] = $p; $perProductQty[$p['id']] = (isset($perProductQty[$p['id']]) ? $perProductQty[$p['id']] : 0) + $it['qty'];
    }
    foreach ($prods as $key => $p) {
        $it = $cart[$key]; $variant = isset($it['variant']) ? $it['variant'] : '';
        $av = zv_avail($p, $it['size']);
        $unit = zv_unit_price($p, $variant);
        $base = $unit * $it['qty'];
        $tierPct = zv_tier_pct($p, $perProductQty[$p['id']]);
        $tierDisc = (int)round($base * $tierPct / 100);
        $cPct = 0;
        if ($coupon !== '') foreach (zv_live_promos($p) as $pr) if ($pr['code'] === $coupon) { $cPct = $pr['percent']; break; }
        if ($cPct) $couponUsed = true;
        $cDisc = (int)round(($base - $tierDisc) * $cPct / 100);
        $line = $base - $tierDisc - $cDisc;
        $lines[] = array('key' => $key, 'p' => $p, 'size' => $it['size'], 'color' => $it['color'], 'variant' => $variant, 'qty' => $it['qty'],
            'unit' => $unit, 'base' => $base, 'tier_pct' => $tierPct, 'coupon_pct' => $cPct, 'disc' => $tierDisc + $cDisc, 'line' => $line,
            'avail' => $av, 'problem' => ($av !== null && $it['qty'] > $av) ? ($av <= 0 ? 'Sold out' : 'Only ' . $av . ' left') : '');
        $sub += $base; $disc += $tierDisc + $cDisc; $count += $it['qty'];
    }
    if ($changed) zv_cart_save($cart);
    if ($coupon !== '' && !$couponUsed) { unset($_SESSION['zv_coupon']); $coupon = ''; }
    $d = zv_content(); $fee = (int)$d['delivery']['fee']; $free = (int)$d['delivery']['free_over'];
    $after = $sub - $disc;
    $delivery = ($count === 0 || ($free > 0 && $after >= $free)) ? 0 : $fee;
    return array('lines' => $lines, 'subtotal' => $sub, 'discount' => $disc, 'coupon' => $coupon, 'delivery' => $delivery, 'total' => $after + $delivery, 'count' => $count);
}
function zv_cart_count() { $n = 0; foreach (zv_cart() as $it) $n += (int)$it['qty']; return $n; }

// ---------------------------------------------------------------- orders
function zv_cities() { $l = array(); foreach (explode(',', zv_content()['cities']) as $c) { $c = trim($c); if ($c !== '') $l[] = $c; } return $l; }

// Reduce stock in the admin product file (the source of truth) under a file lock.
function zv_posts_reduce_stock(array $lines) {
    $f = GS_DATA_DIR . '/posts.json';
    $need = false; foreach ($lines as $l) if ($l['avail'] !== null) $need = true;
    if (!$need || !is_file($f)) return;
    $fh = fopen($f, 'c+'); if (!$fh) throw new RuntimeException('Could not open product file.');
    try {
        flock($fh, LOCK_EX);
        $raw = stream_get_contents($fh); $posts = json_decode($raw, true);
        if (!is_array($posts)) throw new RuntimeException('Product file unreadable.');
        foreach ($lines as $l) {
            if ($l['avail'] === null) continue;
            foreach ($posts as &$p) {
                if (!isset($p['slug']) || $p['slug'] !== $l['p']['slug']) continue;
                $sz = $l['size'];
                if ($sz !== '' && isset($p['size_stock'][$sz]) && is_numeric($p['size_stock'][$sz])) {
                    if ((int)$p['size_stock'][$sz] < $l['qty']) throw new RuntimeException($l['p']['title'] . ' (' . $sz . ') just sold out.');
                    $p['size_stock'][$sz] = (int)$p['size_stock'][$sz] - $l['qty'];
                } elseif (isset($p['stock']) && $p['stock'] !== '' && is_numeric($p['stock'])) {
                    if ((int)$p['stock'] < $l['qty']) throw new RuntimeException($l['p']['title'] . ' just sold out.');
                    $p['stock'] = (int)$p['stock'] - $l['qty'];
                }
            }
            unset($p);
        }
        ftruncate($fh, 0); rewind($fh);
        fwrite($fh, json_encode(array_values($posts), JSON_PRETTY_PRINT));
        fflush($fh);
    } finally {
        flock($fh, LOCK_UN); fclose($fh);
    }
}

// Write one record per bag line in the admin's Orders format (admin.php > Orders shows them).
function zv_admin_order_records(array $order, array $lines) {
    $dir = GS_DATA_DIR . '/orders'; if (!is_dir($dir)) @mkdir($dir, 0755, true);
    $ids = array(); $recs = array();
    foreach ($lines as $i => $l) {
        $variant = array();
        if ($l['size'] !== '') $variant[] = 'Size: ' . $l['size'];
        if ($l['color'] !== '') $variant[] = 'Colour: ' . $l['color'];
        if ($l['variant'] !== '') $variant[] = 'Option: ' . $l['variant'];
        if ($l['tier_pct']) $variant[] = 'Qty discount ' . $l['tier_pct'] . '%';
        $id = uniqid(); $ids[$i] = $id;
        $recs[] = array(
            'id' => $id, 'slug' => $l['p']['slug'], 'product_title' => $l['p']['title'], 'variant' => implode(' | ', $variant),
            'coupon' => $l['coupon_pct'] ? $order['coupon'] : '', 'coupon_percent' => (int)$l['coupon_pct'], 'name' => $order['name'], 'city' => $order['city'], 'phone' => $order['phone'],
            'whatsapp' => '', 'address' => $order['address'] . ($order['notes'] !== '' ? ' (Note: ' . $order['notes'] . ')' : ''),
            'product_type' => $l['p']['slug'], 'quantity' => $l['qty'],
            'total_amount' => $l['line'] + ($i === 0 ? $order['delivery_fee'] : 0),
            'payment_method' => 'cash', 'supplier' => '', 'supplier_delivery' => 0, 'supplier_account' => '',
            'screenshot_filename' => '', 'order_date' => $order['created_at'],
            'source' => 'website', 'web_order_no' => $order['order_no'], 'email' => $order['email'],
        );
    }
    $listFile = $dir . '/orders_list.json';
    $fh = fopen($listFile, 'c+');
    if ($fh) {
        flock($fh, LOCK_EX);
        $all = json_decode(stream_get_contents($fh), true); if (!is_array($all)) $all = array();
        foreach ($recs as $r) $all[] = $r;
        ftruncate($fh, 0); rewind($fh); fwrite($fh, json_encode(array_values($all), JSON_PRETTY_PRINT)); fflush($fh);
        flock($fh, LOCK_UN); fclose($fh);
    }
    foreach ($recs as $r) {
        @file_put_contents($dir . '/order_' . $r['id'] . '.json', json_encode($r, JSON_PRETTY_PRINT), LOCK_EX);
        $pd = ZV_ROOT . '/' . zv_post_web($r['slug']);
        if (is_dir($pd)) {
            $pf = $pd . '/orders.json'; $arr = json_decode((string)@file_get_contents($pf), true); if (!is_array($arr)) $arr = array();
            $arr[] = $r; @file_put_contents($pf, json_encode($arr, JSON_PRETTY_PRINT), LOCK_EX);
        }
    }
    return $ids;
}

function zv_place_order(array $in) {
    $cart = zv_cart_lines();
    if (!$cart['lines']) return array('error' => 'Your bag is empty.');
    $name = trim(isset($in['name']) ? $in['name'] : ''); $phone = zv_norm_phone(isset($in['phone']) ? $in['phone'] : '');
    $email = strtolower(trim(isset($in['email']) ? $in['email'] : '')); $address = trim(isset($in['address']) ? $in['address'] : '');
    $city = trim(isset($in['city']) ? $in['city'] : ''); $notes = trim(isset($in['notes']) ? $in['notes'] : '');
    $err = array();
    if (mb_strlen($name) < 2) $err['name'] = 'Please enter your full name.';
    if (!zv_valid_phone($phone)) $err['phone'] = 'Please enter a valid mobile number, e.g. 03001234567.';
    if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) $err['email'] = 'Please enter a valid email or leave it empty.';
    if (mb_strlen($address) < 8) $err['address'] = 'Please enter your full address (house, street, area).';
    if ($city === '' || mb_strlen($city) > 80) $err['city'] = 'Please select your city.';
    foreach ($cart['lines'] as $l) if ($l['problem'] !== '') $err['bag'] = $l['p']['title'] . ': ' . $l['problem'] . '. Please update your bag.';
    if ($err) return array('errors' => $err);

    $c = zv_customer();
    $db = zv_db();
    $no = 'ZV' . date('ymd') . strtoupper(substr(bin2hex(random_bytes(3)), 0, 5));
    $order = array('order_no' => $no, 'name' => mb_substr($name, 0, 120), 'phone' => $phone, 'email' => mb_substr($email, 0, 190),
        'address' => mb_substr($address, 0, 500), 'city' => $city, 'notes' => mb_substr($notes, 0, 500),
        'subtotal' => $cart['subtotal'], 'discount' => $cart['discount'], 'coupon' => $cart['coupon'], 'delivery_fee' => $cart['delivery'], 'total' => $cart['total'], 'created_at' => zv_now());
    $db->beginTransaction();
    try {
        $db->prepare('INSERT INTO zv_orders (order_no,customer_id,name,phone,email,address,city,notes,payment_method,subtotal,discount,coupon,delivery_fee,total,status,created_at)
            VALUES (?,?,?,?,?,?,?,?,"cod",?,?,?,?,?,"new",?)')->execute(array($no, $c ? $c['id'] : null, $order['name'], $phone, $order['email'],
            $order['address'], $city, $order['notes'], $order['subtotal'], $order['discount'], $order['coupon'], $order['delivery_fee'], $order['total'], $order['created_at']));
        $oid = (int)$db->lastInsertId();
        zv_posts_reduce_stock($cart['lines']);                  // throws if something sold out meanwhile
        $adminIds = zv_admin_order_records($order, $cart['lines']);
        $it = $db->prepare('INSERT INTO zv_order_items (order_id,product_id,slug,title,size,color,variant,qty,unit_price,line_total,image,admin_order_id) VALUES (?,?,?,?,?,?,?,?,?,?,?,?)');
        foreach ($cart['lines'] as $i => $l) {
            $it->execute(array($oid, $l['p']['id'], $l['p']['slug'], $l['p']['title'], $l['size'], $l['color'], $l['variant'], $l['qty'], $l['unit'], $l['line'],
                isset($l['p']['images'][0]) ? $l['p']['images'][0] : '', $adminIds[$i]));
        }
        if ($c && ($c['address'] === '' || $c['city'] === '')) $db->prepare('UPDATE zv_customers SET address=?, city=? WHERE id=?')->execute(array($order['address'], $city, $c['id']));
        $db->commit();
    } catch (Exception $e) {
        $db->rollBack();
        return array('error' => $e instanceof RuntimeException ? $e->getMessage() : 'Sorry, we could not place your order. Please try again.');
    }
    try { zv_sync_products(true); } catch (Exception $e) { /* refreshed on next page view */ }
    zv_cart_save(array());
    zv_session(); $_SESSION['zv_last_order'] = $no; unset($_SESSION['zv_coupon']);
    return array('ok' => true, 'order_no' => $no);
}

// Live status: the admin's Orders page tags (staff_status) are the source of truth.
function zv_status_label($tag) {
    $m = array('new' => 'Order received', 'phone_not_responding' => 'We are trying to reach you', 'whatsapp_not_available' => 'We are trying to reach you',
        'customer_not_convince' => 'Awaiting your confirmation', 'advance_done' => 'Confirmed', 'order_confirmed' => 'Confirmed',
        'ready_send' => 'Packed - ready to dispatch', 'sent' => 'Dispatched', 'order_cancel' => 'Cancelled');
    return isset($m[$tag]) ? $m[$tag] : 'Order received';
}
function zv_order_full($row) {
    $s = zv_db()->prepare('SELECT * FROM zv_order_items WHERE order_id=?'); $s->execute(array($row['id']));
    $row['items'] = $s->fetchAll();
    $tag = 'new';
    $ids = array(); foreach ($row['items'] as $i) if ($i['admin_order_id'] !== '') $ids[$i['admin_order_id']] = 1;
    if ($ids) {
        $all = json_decode((string)@file_get_contents(GS_DATA_DIR . '/orders/orders_list.json'), true);
        $rank = array('order_cancel' => -1, 'new' => 0, 'phone_not_responding' => 1, 'whatsapp_not_available' => 1, 'customer_not_convince' => 1,
            'advance_done' => 2, 'order_confirmed' => 2, 'ready_send' => 3, 'sent' => 4);
        $found = false; $best = null;
        if (is_array($all)) foreach ($all as $o) {
            if (!isset($o['id'], $ids[$o['id']])) continue; $found = true;
            $t = !empty($o['staff_status']) ? $o['staff_status'] : 'new';
            if ($best === null || (isset($rank[$t]) ? $rank[$t] : 0) > (isset($rank[$best]) ? $rank[$best] : 0)) $best = $t;
        }
        if ($found && $best !== null) $tag = $best;
        elseif (!$found) $tag = 'order_cancel';         // removed from admin Orders
    }
    $row['status_tag'] = $tag; $row['status'] = zv_status_label($tag);
    return $row;
}
function zv_order_lookup($no, $phone) {
    $s = zv_db()->prepare('SELECT * FROM zv_orders WHERE order_no=? AND phone=?'); $s->execute(array(strtoupper(trim($no)), zv_norm_phone($phone)));
    $r = $s->fetch(); return $r ? zv_order_full($r) : null;
}
function zv_order_by_no($no) {
    $s = zv_db()->prepare('SELECT * FROM zv_orders WHERE order_no=?'); $s->execute(array($no));
    $r = $s->fetch(); return $r ? zv_order_full($r) : null;
}
function zv_customer_orders($cid) {
    $s = zv_db()->prepare('SELECT * FROM zv_orders WHERE customer_id=? ORDER BY id DESC LIMIT 50'); $s->execute(array((int)$cid));
    return array_map('zv_order_full', $s->fetchAll());
}

function zv_newsletter_add($email) {
    $email = strtolower(trim($email));
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) return 'Please enter a valid email address.';
    zv_db()->prepare('INSERT IGNORE INTO zv_newsletter (email,created_at) VALUES (?,?)')->execute(array($email, zv_now()));
    return true;
}
