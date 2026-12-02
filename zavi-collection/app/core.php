<?php
// =====================================================================
//  app/core.php — shared engine used by index.php, admin.php and
//  live-edit.php. Database (PDO), security (sessions, CSRF, escaping,
//  uploads), settings, catalogue queries, cart, coupons and orders.
// =====================================================================
if (defined('CS_CORE')) return;
define('CS_CORE', 1);
define('CS_ROOT', dirname(__DIR__));
define('CS_VERSION', '2.0.0');
define('CS_SCHEMA_VERSION', 3);
define('CS_BRAND', 'ZAVI COLLECTION');

$GLOBALS['CS_CONFIG'] = require CS_ROOT . '/config/config.php';
// Database details saved by the web installer (admin.php) override config.php.
if (is_file(CS_ROOT . '/config/database.php')) {
    $csDb = include CS_ROOT . '/config/database.php';
    if (is_array($csDb)) $GLOBALS['CS_CONFIG']['db'] = array_merge($GLOBALS['CS_CONFIG']['db'], $csDb);
}
function cs_config($key = null, $default = null) {
    $c = $GLOBALS['CS_CONFIG'];
    if ($key === null) return $c;
    return array_key_exists($key, $c) ? $c[$key] : $default;
}

// ---------- errors: never leak details in production -----------------
if (cs_config('debug')) { ini_set('display_errors', '1'); error_reporting(E_ALL); }
else { ini_set('display_errors', '0'); error_reporting(E_ALL); }
ini_set('log_errors', '1');
date_default_timezone_set('Asia/Karachi');

// ---------- session ---------------------------------------------------
function cs_is_https() {
    return (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (isset($_SERVER['HTTP_X_FORWARDED_PROTO']) && $_SERVER['HTTP_X_FORWARDED_PROTO'] === 'https');
}
if (PHP_SAPI !== 'cli' && session_status() === PHP_SESSION_NONE) {
    ini_set('session.use_strict_mode', '1');
    ini_set('session.use_only_cookies', '1');
    session_name('cs_session');
    session_set_cookie_params(['lifetime' => 0, 'path' => '/', 'secure' => cs_is_https(), 'httponly' => true, 'samesite' => 'Lax']);
    session_start();
}
if (PHP_SAPI !== 'cli' && !headers_sent()) {
    header('X-Content-Type-Options: nosniff');
    header('Referrer-Policy: strict-origin-when-cross-origin');
    header('X-Frame-Options: SAMEORIGIN');
}

// ---------- database ----------------------------------------------------
function db() {
    static $pdo = null;
    if ($pdo) return $pdo;
    $c = cs_config('db');
    $dsn = "mysql:host={$c['host']};port={$c['port']};dbname={$c['name']};charset={$c['charset']}";
    try {
        $pdo = new PDO($dsn, $c['user'], $c['pass'], [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ]);
        $pdo->exec("SET time_zone = '+05:00'");
    } catch (PDOException $e) {
        error_log('[store] DB connection failed: ' . $e->getMessage());
        throw new RuntimeException('db_connect', 1049 === (int)$e->getCode() ? 1049 : 1);
    }
    return $pdo;
}
/** Connection without selecting a database — used only by the installer. */
function db_server() {
    $c = cs_config('db');
    return new PDO("mysql:host={$c['host']};port={$c['port']};charset={$c['charset']}", $c['user'], $c['pass'], [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
}
function q($sql, array $params = []) { $st = db()->prepare($sql); $st->execute($params); return $st; }
function q_all($sql, array $params = []) { return q($sql, $params)->fetchAll(); }
function q_one($sql, array $params = []) { $r = q($sql, $params)->fetch(); return $r === false ? null : $r; }
function q_val($sql, array $params = []) { $r = q($sql, $params)->fetchColumn(); return $r === false ? null : $r; }
function in_placeholders(array $ids) { return implode(',', array_fill(0, max(1, count($ids)), '?')); }

/** 'ok' | 'no_database' | 'no_tables' | 'no_admin' | 'connect_error' */
function cs_install_state() {
    static $state = null;
    if ($state !== null) return $state;
    try { db(); } catch (RuntimeException $e) {
        try { db_server(); return $state = 'no_database'; } catch (PDOException $e2) { return $state = 'connect_error'; }
    }
    try {
        $t = q_val("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name IN ('admins','products','orders','store_settings')");
        if ((int)$t < 4) return $state = 'no_tables';
        if ((int)q_val('SELECT COUNT(*) FROM admins') === 0) return $state = 'no_admin';
    } catch (PDOException $e) { return $state = 'no_tables'; }
    try { cs_migrate(); } catch (Throwable $e) { error_log('[store] migrate: ' . $e->getMessage()); }
    return $state = 'ok';
}

/**
 * Tests database details entered in the installer, creating the database when the user is allowed to,
 * and saves them to config/database.php. Returns null on success or a user-friendly error.
 */
function cs_save_db_config($host, $name, $user, $pass) {
    if (!preg_match('/^[A-Za-z0-9_]{1,64}$/', $name)) return 'The database name can only use letters, numbers and underscores.';
    if (!preg_match('/^[A-Za-z0-9_.:-]{1,100}$/', $host)) return 'Please enter a valid database host (usually localhost).';
    $opts = [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_TIMEOUT => 8];
    try {
        $srv = new PDO("mysql:host=$host;charset=utf8mb4", $user, $pass, $opts);
    } catch (PDOException $e) {
        error_log('[install] connect: ' . $e->getMessage());
        return 'Could not sign in to MySQL with this username and password. Check them in cPanel → Manage My Databases (the username includes your account prefix, e.g. ' . e(explode('_', $name)[0]) . '_store).';
    }
    try { $srv->exec('CREATE DATABASE IF NOT EXISTS `' . $name . '` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci'); } catch (PDOException $e) { /* shared hosting: database must already exist */ }
    try { $srv->exec('USE `' . $name . '`'); $srv->exec('CREATE TABLE IF NOT EXISTS cs_install_probe (id INT) ENGINE=InnoDB'); $srv->exec('DROP TABLE cs_install_probe'); }
    catch (PDOException $e) {
        error_log('[install] use db: ' . $e->getMessage());
        return 'Signed in to MySQL, but the database "' . e($name) . '" does not exist or this user has no access to it. In cPanel → Manage My Databases: create the database, then under "Add User To Database" add this user with ALL PRIVILEGES.';
    }
    $php = "<?php\n// Saved by the store installer. Database connection details.\nreturn " . var_export(['host' => $host, 'port' => 3306, 'name' => $name, 'user' => $user, 'pass' => $pass, 'charset' => 'utf8mb4'], true) . ";\n";
    if (@file_put_contents(CS_ROOT . '/config/database.php', $php, LOCK_EX) === false) return 'The details work, but config/database.php could not be written. Make the config folder writable (permissions 755) and try again.';
    @chmod(CS_ROOT . '/config/database.php', 0640);
    if (function_exists('opcache_invalidate')) @opcache_invalidate(CS_ROOT . '/config/database.php', true);
    return null;
}

/** Creates clothing_store_db (if needed) and every table from install/schema.sql. */
function cs_install_schema() {
    $c = cs_config('db');
    if (!preg_match('/^[A-Za-z0-9_]+$/', $c['name'])) throw new RuntimeException('Invalid database name in config.');
    try { $srv = db_server(); $srv->exec('CREATE DATABASE IF NOT EXISTS `' . $c['name'] . '` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci'); }
    catch (PDOException $e) { /* shared hosting: the database already exists and the user may not create databases */ }
    $sql = file_get_contents(CS_ROOT . '/install/schema.sql');
    $sql = preg_replace('/^\s*--.*$/m', '', $sql);
    $pdo = db();
    foreach (preg_split('/;\s*\n/', $sql) as $stmt) {
        $stmt = trim($stmt);
        if ($stmt !== '') $pdo->exec($stmt);
    }
}

function cs_fatal_page($title, $message, $code = 500) {
    if (!headers_sent()) http_response_code($code);
    echo '<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>' . e($title) . '</title>'
       . '<style>body{margin:0;min-height:100vh;display:grid;place-items:center;background:#F7F5F0;color:#191919;font:16px/1.6 system-ui,-apple-system,Segoe UI,sans-serif}'
       . '.b{max-width:520px;padding:48px 32px;text-align:center}h1{font:400 34px/1.2 Georgia,serif;margin:0 0 12px}p{color:#5d544e;margin:0 0 20px}a{color:#191919}</style></head>'
       . '<body><div class="b"><h1>' . e($title) . '</h1><p>' . $message . '</p></div></body></html>';
    exit;
}

// ---------- output / formatting helpers --------------------------------
function e($v) { return htmlspecialchars((string)$v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }
function money($amount) { return 'Rs. ' . number_format((float)$amount, 0, '.', ','); }
function nl2p($text) {
    $out = '';
    foreach (preg_split("/\n\s*\n/", trim((string)$text)) as $p) if (trim($p) !== '') $out .= '<p>' . nl2br(e(trim($p))) . '</p>';
    return $out;
}
function slugify($s) {
    $s = strtolower(trim((string)$s));
    $s = preg_replace('/[^a-z0-9]+/', '-', $s);
    return trim($s, '-') ?: 'item';
}
function unique_slug($table, $base, $ignoreId = 0) {
    if (!in_array($table, ['products', 'categories'], true)) throw new InvalidArgumentException('table');
    $slug = slugify($base); $try = $slug; $i = 2;
    while (q_val("SELECT id FROM $table WHERE slug = ? AND id <> ?", [$try, (int)$ignoreId])) { $try = $slug . '-' . $i++; }
    return $try;
}
function str_limit($s, $n) { $s = (string)$s; return mb_strlen($s) > $n ? rtrim(mb_substr($s, 0, $n - 1)) . '…' : $s; }
function post($k, $d = '') { return isset($_POST[$k]) && !is_array($_POST[$k]) ? trim((string)$_POST[$k]) : $d; }
function get($k, $d = '') { return isset($_GET[$k]) && !is_array($_GET[$k]) ? trim((string)$_GET[$k]) : $d; }
function client_ip() { return substr((string)($_SERVER['REMOTE_ADDR'] ?? ''), 0, 45); }
function time_ago($dt) {
    $d = time() - strtotime($dt);
    if ($d < 60) return 'just now';
    if ($d < 3600) return floor($d / 60) . ' min ago';
    if ($d < 86400) return floor($d / 3600) . ' h ago';
    if ($d < 86400 * 7) return floor($d / 86400) . ' d ago';
    return date('d M Y', strtotime($dt));
}

// ---------- URLs ------------------------------------------------------------
function base_path() {
    static $b = null;
    if ($b === null) { $b = rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '/')), '/'); }
    return $b;
}
function clean_urls() {
    $m = cs_config('clean_urls', 'auto');
    if ($m === 'auto') return getenv('CS_REWRITE') === '1' || getenv('REDIRECT_CS_REWRITE') === '1' || !empty($_SERVER['CS_REWRITE']) || !empty($_SERVER['REDIRECT_CS_REWRITE']);
    return (bool)$m;
}
function asset($path) {
    $path = (string)$path;
    if ($path === '') return '';
    if (preg_match('~^https?://~i', $path)) return $path;
    return base_path() . '/' . ltrim($path, '/');
}
/** Storefront URL: route('product', ['slug'=>'x']) → /product/x or index.php?route=product&slug=x */
function route($name = 'home', array $params = []) {
    $b = base_path();
    if (clean_urls()) {
        $path = '';
        switch ($name) {
            case 'home': $path = ''; break;
            case 'product': $path = 'product/' . rawurlencode($params['slug']); unset($params['slug']); break;
            case 'category': $path = 'collections/' . rawurlencode($params['slug']); unset($params['slug']); break;
            case 'page': $path = 'pages/' . rawurlencode($params['slug']); unset($params['slug']); break;
            default: $path = $name;
        }
        return $b . '/' . $path . ($params ? '?' . http_build_query($params) : '');
    }
    if ($name === 'home' && !$params) return $b . '/index.php';
    return $b . '/index.php?' . http_build_query(array_merge(['route' => $name], $params));
}
function redirect($url, $code = 302) { header('Location: ' . $url, true, $code); exit; }
function json_out($data, $code = 200) {
    if (!headers_sent()) { http_response_code($code); header('Content-Type: application/json; charset=utf-8'); header('Cache-Control: no-store'); }
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

// ---------- CSRF ---------------------------------------------------------
function csrf_token() {
    if (empty($_SESSION['csrf'])) $_SESSION['csrf'] = bin2hex(random_bytes(32));
    return $_SESSION['csrf'];
}
function csrf_field() { return '<input type="hidden" name="_csrf" value="' . e(csrf_token()) . '">'; }
function csrf_valid() {
    $t = $_POST['_csrf'] ?? ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? '');
    return is_string($t) && !empty($_SESSION['csrf']) && hash_equals($_SESSION['csrf'], $t);
}
function csrf_require($json = false) {
    if (csrf_valid()) return;
    if ($json) json_out(['ok' => false, 'error' => 'Your session expired. Please refresh the page and try again.'], 419);
    http_response_code(419);
    cs_fatal_page('Session expired', 'Please go back, refresh the page and try again.', 419);
}

// ---------- flash messages -------------------------------------------------
function flash($type, $msg) { $_SESSION['flash'][] = ['type' => $type, 'msg' => $msg]; }
function flashes() { $f = $_SESSION['flash'] ?? []; unset($_SESSION['flash']); return $f; }

// ---------- settings ---------------------------------------------------------
function cs_default_settings() {
    return [
        'store_name' => CS_BRAND,
        'store_tagline' => 'Modern classics for women and men.',
        'logo' => '',
        'favicon' => '',
        'announcements' => "Free delivery on orders above Rs. 5,000\nThe new season edit — now in store\nEasy 7-day exchanges, nationwide",
        'contact_email' => 'care@zavicollection.com',
        'mail_from_email' => '',
        'mail_from_name' => CS_BRAND,
        'mail_transport' => 'mail',
        'smtp_host' => '', 'smtp_port' => '587', 'smtp_user' => '', 'smtp_secure' => 'tls',
        'notify_admin_orders' => '1',
        'contact_phone' => '+92 300 0000000',
        'contact_whatsapp' => '+92 300 0000000',
        'contact_address' => 'Studio 4, MM Alam Road, Gulberg III, Lahore',
        'contact_hours' => 'Mon – Sat, 10am – 7pm',
        'social_instagram' => 'https://instagram.com/',
        'social_facebook' => 'https://facebook.com/',
        'social_tiktok' => '',
        'social_pinterest' => '',
        'shipping_fee' => '250',
        'free_shipping_threshold' => '5000',
        'delivery_time' => '2–4 working days in major cities, 4–6 days elsewhere.',
        'payment_cod' => '1',
        'payment_bank' => '0',
        'bank_details' => "Bank: \nAccount title: \nAccount number / IBAN: ",
        'order_prefix' => 'ZC',
        'low_stock_threshold' => '3',
        'meta_title' => 'ZAVI COLLECTION — Fashion for Women & Men',
        'meta_description' => 'Shop ZAVI COLLECTION: dresses, suits, shirts, trousers and outerwear for women and men. Delivered across Pakistan with cash on delivery and easy exchanges.',
        'home_sections' => json_encode(['announcement' => 1, 'hero' => 1, 'categories' => 1, 'featured' => 1, 'new' => 1, 'bestsellers' => 1, 'campaign' => 1, 'story' => 1, 'newsletter' => 1]),
        'home_title_categories' => 'Shop by category',
        'home_title_featured' => 'The edit',
        'home_sub_featured' => 'Pieces we keep reaching for this season.',
        'home_title_new' => 'New arrivals',
        'home_title_bestsellers' => 'Best sellers',
        'newsletter_title' => 'Letters from the studio',
        'newsletter_text' => 'New collections, restocks and the occasional note on how things are made. No noise.',
        'footer_about' => 'ZAVI COLLECTION makes modern, well-cut clothing for women and men — designed to be worn often and kept for years.',
        'size_guide' => "Size | Chest (in) | Waist (in) | Hip (in)\nXS | 32–33 | 25–26 | 34–35\nS | 34–35 | 27–28 | 36–37\nM | 37–39 | 29–31 | 38–40\nL | 40–42 | 32–34 | 41–43\nXL | 43–45 | 35–37 | 44–46",
        'policy_shipping' => "We deliver to every city in Pakistan through our courier partners.\n\nOrders placed before 2pm on working days are dispatched the same day. Delivery usually takes 2–4 working days to major cities and 4–6 working days elsewhere.\n\nDelivery is free on orders above Rs. 5,000. A flat fee of Rs. 250 applies to smaller orders.",
        'policy_returns' => "If something isn't right, you can exchange it within 7 days of delivery.\n\nItems must be unworn, unwashed and returned with their original tags and packaging. Sale items can be exchanged for a different size only.\n\nTo start an exchange, message us on WhatsApp or email with your order number. If an item arrives damaged or incorrect, we cover the return delivery.",
        'policy_privacy' => "We collect only what we need to process and deliver your order: your name, phone number, email and address.\n\nWe never sell your information. It is shared only with our delivery partners to complete your order.\n\nYou can ask us to update or delete your details at any time by contacting us.",
        'policy_terms' => "By placing an order you agree to provide accurate delivery details and to be available to receive the parcel.\n\nPrices are in Pakistani Rupees and include applicable taxes. We may cancel orders affected by pricing errors or stock issues; you will be informed immediately.\n\nProduct colours may vary slightly due to screen settings.",
        'about_text' => "ZAVI COLLECTION began in a small studio with a simple idea: clothing should be made well enough to keep.\n\nWe work with mills in Faisalabad and Karachi to source cotton, linen and wool blends, and every piece is cut and finished by a small team of tailors we know by name.\n\nWe design in small runs, avoid trends that expire in a season, and price fairly — so the pieces you buy from us earn their place in your wardrobe.",
        'theme' => json_encode([]),
    ];
}
function settings_all($refresh = false) {
    static $cache = null;
    if ($cache !== null && !$refresh) return $cache;
    $cache = cs_default_settings();
    try { foreach (q_all('SELECT skey, svalue FROM store_settings') as $r) $cache[$r['skey']] = $r['svalue']; } catch (Throwable $e) {}
    return $cache;
}
function setting($key, $default = '') { $s = settings_all(); return array_key_exists($key, $s) && $s[$key] !== null ? $s[$key] : $default; }
function setting_json($key) { $v = json_decode((string)setting($key, '[]'), true); return is_array($v) ? $v : []; }
function setting_set($key, $value) {
    q('INSERT INTO store_settings (skey, svalue) VALUES (?, ?) ON DUPLICATE KEY UPDATE svalue = VALUES(svalue)', [$key, (string)$value]);
    settings_all(true);
}
function home_section_on($key) { $s = setting_json('home_sections'); return !isset($s[$key]) || (int)$s[$key] === 1; }

// ---------- images & uploads -------------------------------------------------
function img_url($path, $size = 'lg') {
    if (!$path) return '';
    if ($size === 'sm') {
        $sm = preg_replace('/\.(jpe?g|png|webp)$/i', '-sm.$1', $path);
        if ($sm !== $path && is_file(CS_ROOT . '/' . $sm)) return asset($sm);
    }
    return asset($path);
}
function img_srcset($path) {
    if (!$path) return '';
    $sm = preg_replace('/\.(jpe?g|png|webp)$/i', '-sm.$1', $path);
    if ($sm !== $path && is_file(CS_ROOT . '/' . $sm)) return e(asset($sm)) . ' 600w, ' . e(asset($path)) . ' 1200w';
    return '';
}
/** Normalises a multi-file input (name="images[]") into a list of single-file arrays. */
function files_list($field) {
    if (empty($_FILES[$field]) || !is_array($_FILES[$field]['name'])) return empty($_FILES[$field]['name']) ? [] : [$_FILES[$field]];
    $out = [];
    foreach ($_FILES[$field]['name'] as $i => $n) {
        if ($n === '' || $_FILES[$field]['error'][$i] === UPLOAD_ERR_NO_FILE) continue;
        $out[] = ['name' => $n, 'type' => $_FILES[$field]['type'][$i], 'tmp_name' => $_FILES[$field]['tmp_name'][$i], 'error' => $_FILES[$field]['error'][$i], 'size' => $_FILES[$field]['size'][$i]];
    }
    return $out;
}
/**
 * Validates and stores an uploaded image. Returns the relative path, e.g. uploads/products/2026/11/9f1c….jpg
 * Throws RuntimeException with a user-friendly message on failure.
 */
function upload_image(array $file, $folder, $serverFile = false) {
    if (!in_array($folder, ['products', 'categories', 'banners', 'site'], true)) throw new RuntimeException('Invalid upload folder.');
    if (!isset($file['error']) || is_array($file['error'])) throw new RuntimeException('Invalid upload.');
    $errs = [UPLOAD_ERR_INI_SIZE => 'The image is larger than the server allows.', UPLOAD_ERR_FORM_SIZE => 'The image is too large.', UPLOAD_ERR_PARTIAL => 'The upload was interrupted. Please try again.', UPLOAD_ERR_NO_FILE => 'No file was selected.'];
    if ($file['error'] !== UPLOAD_ERR_OK) throw new RuntimeException($errs[$file['error']] ?? 'Upload failed (code ' . (int)$file['error'] . ').');
    $max = (int)cs_config('max_upload_mb', 5) * 1024 * 1024;
    if ($file['size'] > $max) throw new RuntimeException('Each image must be under ' . (int)cs_config('max_upload_mb', 5) . ' MB.');
    if (!$serverFile && !is_uploaded_file($file['tmp_name'])) throw new RuntimeException('Invalid upload.');
    if ($serverFile && (!is_file($file['tmp_name']) || strpos(realpath($file['tmp_name']), realpath(sys_get_temp_dir())) !== 0)) throw new RuntimeException('Invalid upload.');
    $mime = (new finfo(FILEINFO_MIME_TYPE))->file($file['tmp_name']);
    $map = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];
    if (!isset($map[$mime])) throw new RuntimeException('Only JPG, PNG or WebP images are allowed.');
    $info = @getimagesize($file['tmp_name']);
    if (!$info || $info[0] < 50 || $info[1] < 50 || $info[0] > 12000 || $info[1] > 12000) throw new RuntimeException('This file is not a valid image.');
    $ext = $map[$mime];
    $rel = 'uploads/' . $folder . '/' . date('Y/m');
    $dir = CS_ROOT . '/' . $rel;
    if (!is_dir($dir) && !@mkdir($dir, 0755, true)) throw new RuntimeException('The uploads folder is not writable. Check folder permissions.');
    $name = bin2hex(random_bytes(12));
    $dest = $dir . '/' . $name . '.' . $ext;
    // Re-encode through GD when available: strips metadata and any payload hidden in the file.
    if (function_exists('imagecreatefromstring')) {
        $src = @imagecreatefromstring(file_get_contents($file['tmp_name']));
        if (!$src) throw new RuntimeException('This image could not be read.');
        if (!image_save_resized($src, $dest, $ext, 1800)) throw new RuntimeException('Could not save the image.');
        image_save_resized($src, $dir . '/' . $name . '-sm.' . $ext, $ext, 640);
        imagedestroy($src);
    } else {
        if (!($serverFile ? rename($file['tmp_name'], $dest) : move_uploaded_file($file['tmp_name'], $dest))) throw new RuntimeException('Could not save the image.');
    }
    @chmod($dest, 0644);
    return $rel . '/' . $name . '.' . $ext;
}
function image_save_resized($src, $dest, $ext, $maxW) {
    $w = imagesx($src); $h = imagesy($src);
    $nw = min($w, $maxW); $nh = (int)round($h * $nw / $w);
    $dst = imagecreatetruecolor($nw, $nh);
    if ($ext !== 'jpg') { imagealphablending($dst, false); imagesavealpha($dst, true); }
    imagecopyresampled($dst, $src, 0, 0, 0, 0, $nw, $nh, $w, $h);
    $ok = $ext === 'jpg' ? imagejpeg($dst, $dest, 84) : ($ext === 'png' ? imagepng($dst, $dest, 6) : imagewebp($dst, $dest, 84));
    imagedestroy($dst);
    return $ok;
}
/** Deletes an uploaded file (and its -sm copy). Only touches files inside uploads/. */
function delete_upload($path) {
    $path = (string)$path;
    if (strpos($path, 'uploads/') !== 0 || strpos($path, '..') !== false) return;
    foreach ([$path, preg_replace('/\.(jpe?g|png|webp)$/i', '-sm.$1', $path)] as $p) { $f = CS_ROOT . '/' . $p; if (is_file($f)) @unlink($f); }
}

// ---------- catalogue ---------------------------------------------------------
function effective_price(array $p) {
    return ($p['sale_price'] !== null && $p['sale_price'] !== '' && (float)$p['sale_price'] > 0 && (float)$p['sale_price'] < (float)$p['price']) ? (float)$p['sale_price'] : (float)$p['price'];
}
function on_sale(array $p) { return effective_price($p) < (float)$p['price']; }
function discount_pct(array $p) { return on_sale($p) ? (int)round(100 - effective_price($p) / (float)$p['price'] * 100) : 0; }
const SQL_EFFECTIVE_PRICE = '(CASE WHEN p.sale_price IS NOT NULL AND p.sale_price > 0 AND p.sale_price < p.price THEN p.sale_price ELSE p.price END)';

function categories_active() {
    static $c = null;
    if ($c === null) $c = q_all('SELECT * FROM categories WHERE is_active = 1 ORDER BY sort_order, name');
    return $c;
}
function category_by_slug($slug) { return q_one('SELECT * FROM categories WHERE slug = ? AND is_active = 1', [$slug]); }
function category_descendant_ids($id) {
    $ids = [(int)$id]; $frontier = [(int)$id];
    for ($depth = 0; $frontier && $depth < 5; $depth++) {
        $kids = array_map('intval', q('SELECT id FROM categories WHERE parent_id IN (' . in_placeholders($frontier) . ')', $frontier)->fetchAll(PDO::FETCH_COLUMN));
        $kids = array_diff($kids, $ids); $ids = array_merge($ids, $kids); $frontier = $kids;
    }
    return $ids;
}

/**
 * Product listing with filters. $o keys: category (slug), gender, q, sale, new, featured, bestseller,
 * sizes[], colors[], min, max, sort, limit, offset, exclude, ids.  Returns [rows, total].
 */
function products_query(array $o = []) {
    $where = ['p.is_published = 1']; $params = [];
    if (!empty($o['category'])) {
        $cat = is_array($o['category']) ? $o['category'] : category_by_slug($o['category']);
        if (!$cat) return [[], 0];
        $ids = category_descendant_ids($cat['id']);
        $where[] = 'EXISTS (SELECT 1 FROM product_categories pc WHERE pc.product_id = p.id AND pc.category_id IN (' . in_placeholders($ids) . '))';
        $params = array_merge($params, $ids);
    }
    if (!empty($o['gender']) && in_array($o['gender'], ['women', 'men'], true)) { $where[] = "(p.gender = ? OR p.gender = 'unisex')"; $params[] = $o['gender']; }
    if (!empty($o['q'])) {
        $where[] = '(p.name LIKE ? OR p.sku LIKE ? OR p.short_description LIKE ? OR EXISTS (SELECT 1 FROM product_categories pc2 JOIN categories c2 ON c2.id = pc2.category_id WHERE pc2.product_id = p.id AND c2.name LIKE ?))';
        $like = '%' . str_replace(['\\', '%', '_'], ['\\\\', '\%', '\_'], $o['q']) . '%';
        array_push($params, $like, $like, $like, $like);
    }
    if (!empty($o['sale'])) $where[] = 'p.sale_price IS NOT NULL AND p.sale_price > 0 AND p.sale_price < p.price';
    if (!empty($o['new'])) $where[] = 'p.is_new = 1';
    if (!empty($o['featured'])) $where[] = 'p.is_featured = 1';
    if (!empty($o['bestseller'])) $where[] = '(p.is_bestseller = 1 OR p.sold_count > 0)';
    if (!empty($o['sizes'])) {
        $where[] = 'EXISTS (SELECT 1 FROM product_variants v JOIN product_sizes s ON s.id = v.size_id WHERE v.product_id = p.id AND v.is_active = 1 AND v.stock > 0 AND s.name IN (' . in_placeholders($o['sizes']) . '))';
        $params = array_merge($params, array_values($o['sizes']));
    }
    if (!empty($o['colors'])) {
        $where[] = 'EXISTS (SELECT 1 FROM product_colors c WHERE c.product_id = p.id AND c.name IN (' . in_placeholders($o['colors']) . '))';
        $params = array_merge($params, array_values($o['colors']));
    }
    if (isset($o['min']) && $o['min'] !== '' && is_numeric($o['min'])) { $where[] = SQL_EFFECTIVE_PRICE . ' >= ?'; $params[] = (float)$o['min']; }
    if (isset($o['max']) && $o['max'] !== '' && is_numeric($o['max'])) { $where[] = SQL_EFFECTIVE_PRICE . ' <= ?'; $params[] = (float)$o['max']; }
    if (!empty($o['exclude'])) { $where[] = 'p.id <> ?'; $params[] = (int)$o['exclude']; }
    if (!empty($o['ids'])) { $where[] = 'p.id IN (' . in_placeholders($o['ids']) . ')'; $params = array_merge($params, array_map('intval', $o['ids'])); }
    $sorts = [
        'newest' => 'p.created_at DESC, p.id DESC',
        'price_asc' => SQL_EFFECTIVE_PRICE . ' ASC',
        'price_desc' => SQL_EFFECTIVE_PRICE . ' DESC',
        'bestselling' => 'p.is_bestseller DESC, p.sold_count DESC, p.id DESC',
        'featured' => 'p.is_featured DESC, p.created_at DESC',
    ];
    $order = $sorts[$o['sort'] ?? 'featured'] ?? $sorts['featured'];
    $w = implode(' AND ', $where);
    $total = (int)q_val("SELECT COUNT(*) FROM products p WHERE $w", $params);
    $limit = max(1, min(96, (int)($o['limit'] ?? 24))); $offset = max(0, (int)($o['offset'] ?? 0));
    $rows = q_all("SELECT p.* FROM products p WHERE $w ORDER BY $order LIMIT $limit OFFSET $offset", $params);
    return [products_enrich($rows), $total];
}
/** Adds images, colours, sizes and stock info to product rows in 4 batched queries. */
function products_enrich(array $rows) {
    if (!$rows) return [];
    $ids = array_map(function ($r) { return (int)$r['id']; }, $rows);
    $ph = in_placeholders($ids);
    $imgs = []; foreach (q_all("SELECT product_id, path, alt FROM product_images WHERE product_id IN ($ph) ORDER BY is_primary DESC, sort_order, id", $ids) as $r) $imgs[$r['product_id']][] = $r;
    $cols = []; foreach (q_all("SELECT product_id, name, hex FROM product_colors WHERE product_id IN ($ph) ORDER BY sort_order, id", $ids) as $r) $cols[$r['product_id']][] = $r;
    $sizes = []; foreach (q_all("SELECT s.product_id, s.name, COALESCE(SUM(CASE WHEN v.is_active = 1 THEN v.stock ELSE 0 END),0) AS stock FROM product_sizes s LEFT JOIN product_variants v ON v.size_id = s.id WHERE s.product_id IN ($ph) GROUP BY s.id ORDER BY s.sort_order, s.id", $ids) as $r) $sizes[$r['product_id']][] = $r;
    $stock = []; foreach (q_all("SELECT product_id, SUM(stock) AS s FROM product_variants WHERE is_active = 1 AND product_id IN ($ph) GROUP BY product_id", $ids) as $r) $stock[$r['product_id']] = (int)$r['s'];
    foreach ($rows as &$r) {
        $id = (int)$r['id'];
        $r['images'] = $imgs[$id] ?? [];
        $r['image'] = $r['images'][0]['path'] ?? '';
        $r['image2'] = $r['images'][1]['path'] ?? '';
        $r['colors'] = $cols[$id] ?? [];
        $r['sizes'] = $sizes[$id] ?? [];
        $r['stock'] = $stock[$id] ?? 0;
        $r['effective_price'] = effective_price($r);
    }
    return $rows;
}
function product_full($slugOrId, $publishedOnly = true) {
    $col = is_int($slugOrId) ? 'id' : 'slug';
    $p = q_one("SELECT * FROM products WHERE $col = ?" . ($publishedOnly ? ' AND is_published = 1' : ''), [$slugOrId]);
    if (!$p) return null;
    $id = (int)$p['id'];
    $p['images'] = q_all('SELECT * FROM product_images WHERE product_id = ? ORDER BY is_primary DESC, sort_order, id', [$id]);
    $p['sizes'] = q_all('SELECT * FROM product_sizes WHERE product_id = ? ORDER BY sort_order, id', [$id]);
    $p['colors'] = q_all('SELECT * FROM product_colors WHERE product_id = ? ORDER BY sort_order, id', [$id]);
    $p['variants'] = q_all('SELECT v.* FROM product_variants v LEFT JOIN product_colors c ON c.id = v.color_id LEFT JOIN product_sizes s ON s.id = v.size_id WHERE v.product_id = ? ORDER BY c.sort_order, s.sort_order, v.id', [$id]);
    $p['categories'] = q_all('SELECT c.* FROM categories c JOIN product_categories pc ON pc.category_id = c.id WHERE pc.product_id = ? ORDER BY c.parent_id IS NOT NULL, c.sort_order', [$id]);
    $p['effective_price'] = effective_price($p);
    $p['rating'] = q_one('SELECT COUNT(*) AS n, COALESCE(AVG(rating),0) AS avg FROM reviews WHERE product_id = ? AND is_approved = 1', [$id]);
    $p['stock'] = array_sum(array_map(function ($v) { return $v['is_active'] ? (int)$v['stock'] : 0; }, $p['variants']));
    return $p;
}

/** Rebuilds the variant matrix (size × colour) for a product, keeping existing stock. */
function sync_variants($productId, $adminId = null) {
    $p = q_one('SELECT id, sku FROM products WHERE id = ?', [$productId]);
    $sizes = q_all('SELECT id, name FROM product_sizes WHERE product_id = ? ORDER BY sort_order, id', [$productId]);
    $colors = q_all('SELECT id, name FROM product_colors WHERE product_id = ? ORDER BY sort_order, id', [$productId]);
    $sizeOpts = $sizes ?: [null]; $colorOpts = $colors ?: [null];
    $keep = [];
    foreach ($sizeOpts as $s) foreach ($colorOpts as $c) {
        $sid = $s ? (int)$s['id'] : null; $cid = $c ? (int)$c['id'] : null;
        $v = q_one('SELECT id FROM product_variants WHERE product_id = ? AND size_id <=> ? AND color_id <=> ?', [$productId, $sid, $cid]);
        if ($v) { $keep[] = (int)$v['id']; continue; }
        $sku = strtoupper($p['sku'] . ($c ? '-' . substr(slugify($c['name']), 0, 6) : '') . ($s ? '-' . slugify($s['name']) : ''));
        $base = $sku; $n = 2;
        while (q_val('SELECT id FROM product_variants WHERE sku = ?', [$sku])) $sku = $base . '-' . $n++;
        q('INSERT INTO product_variants (product_id, size_id, color_id, sku, stock, low_stock_threshold) VALUES (?,?,?,?,0,?)', [$productId, $sid, $cid, $sku, (int)setting('low_stock_threshold', 3)]);
        $keep[] = (int)db()->lastInsertId();
    }
    // Variants for removed sizes/colours are deleted by FK cascade; drop the "no size/colour" placeholder once real options exist.
    q('DELETE FROM product_variants WHERE product_id = ? AND id NOT IN (' . in_placeholders($keep) . ')', array_merge([$productId], $keep));
}
function variant_label(array $v) { return trim(implode(' / ', array_filter([$v['color_name'] ?? '', $v['size_name'] ?? '']))); }

// ---------- customers -----------------------------------------------------------
function customer_current() {
    static $c = false;
    if ($c !== false) return $c;
    $c = null;
    if (!empty($_SESSION['customer_id'])) $c = q_one('SELECT id, name, email, phone, created_at FROM customers WHERE id = ? AND password_hash IS NOT NULL', [(int)$_SESSION['customer_id']]);
    return $c;
}
function customer_login_session($id) {
    session_regenerate_id(true);
    $_SESSION['customer_id'] = (int)$id;
    $cart = cart_get(false);
    if ($cart) q('UPDATE carts SET customer_id = ? WHERE id = ?', [(int)$id, $cart['id']]);
    // Move guest wishlist to the account
    $tok = cart_token(false);
    if ($tok) q("UPDATE IGNORE wishlists SET owner_key = ? WHERE owner_key = ?", ['c:' . (int)$id, 'g:' . $tok]);
}
function wishlist_key() { $c = customer_current(); return $c ? 'c:' . $c['id'] : 'g:' . cart_token(true); }
function wishlist_ids() {
    $c = customer_current(); $tok = cart_token(false);
    if (!$c && !$tok) return [];
    return array_map('intval', q('SELECT product_id FROM wishlists WHERE owner_key = ?', [$c ? 'c:' . $c['id'] : 'g:' . $tok])->fetchAll(PDO::FETCH_COLUMN));
}

// ---------- cart -------------------------------------------------------------------
function cart_token($create = true) {
    $t = $_COOKIE['cs_cart'] ?? '';
    if (is_string($t) && preg_match('/^[a-f0-9]{48}$/', $t)) return $t;
    if (!empty($_SESSION['cart_token'])) return $_SESSION['cart_token'];
    if (!$create) return '';
    $t = bin2hex(random_bytes(24));
    $_SESSION['cart_token'] = $t;
    if (!headers_sent()) setcookie('cs_cart', $t, ['expires' => time() + 86400 * 60, 'path' => '/', 'secure' => cs_is_https(), 'httponly' => true, 'samesite' => 'Lax']);
    $_COOKIE['cs_cart'] = $t;
    return $t;
}
function cart_get($create = true) {
    $tok = cart_token($create);
    if (!$tok) return null;
    $cart = q_one('SELECT * FROM carts WHERE token = ?', [$tok]);
    if (!$cart && $create) {
        $cust = customer_current();
        q('INSERT INTO carts (token, customer_id) VALUES (?, ?)', [$tok, $cust['id'] ?? null]);
        $cart = q_one('SELECT * FROM carts WHERE token = ?', [$tok]);
    }
    return $cart;
}
function cart_items($cartId = null) {
    if ($cartId === null) { $c = cart_get(false); if (!$c) return []; $cartId = $c['id']; }
    $rows = q_all('SELECT ci.id AS item_id, ci.quantity, v.id AS variant_id, v.sku, v.stock, v.is_active AS variant_active,
                          p.id AS product_id, p.name, p.slug, p.price, p.sale_price, p.is_published,
                          s.name AS size_name, s.id AS size_id, c.name AS color_name, c.hex AS color_hex, c.id AS color_id
                   FROM cart_items ci
                   JOIN product_variants v ON v.id = ci.variant_id
                   JOIN products p ON p.id = v.product_id
                   LEFT JOIN product_sizes s ON s.id = v.size_id
                   LEFT JOIN product_colors c ON c.id = v.color_id
                   WHERE ci.cart_id = ? ORDER BY ci.id', [$cartId]);
    if (!$rows) return [];
    $pids = array_values(array_unique(array_map(function ($r) { return (int)$r['product_id']; }, $rows)));
    $imgs = []; foreach (q_all('SELECT product_id, path, color_id FROM product_images WHERE product_id IN (' . in_placeholders($pids) . ') ORDER BY is_primary DESC, sort_order, id', $pids) as $i) $imgs[$i['product_id']][] = $i;
    foreach ($rows as &$r) {
        $r['unit_price'] = effective_price($r);
        $r['line_total'] = $r['unit_price'] * (int)$r['quantity'];
        $r['available'] = $r['is_published'] && $r['variant_active'] && (int)$r['stock'] >= (int)$r['quantity'];
        $list = $imgs[$r['product_id']] ?? []; $r['image'] = $list[0]['path'] ?? '';
        foreach ($list as $i) if ($r['color_id'] && (int)$i['color_id'] === (int)$r['color_id']) { $r['image'] = $i['path']; break; }
    }
    return $rows;
}
function cart_count() { $c = cart_get(false); return $c ? (int)q_val('SELECT COALESCE(SUM(quantity),0) FROM cart_items WHERE cart_id = ?', [$c['id']]) : 0; }

/** Finds the variant for a product + size + colour choice. */
function variant_find($productId, $sizeId, $colorId) {
    return q_one('SELECT v.*, p.is_published FROM product_variants v JOIN products p ON p.id = v.product_id
                  WHERE v.product_id = ? AND v.size_id <=> ? AND v.color_id <=> ?', [(int)$productId, $sizeId ? (int)$sizeId : null, $colorId ? (int)$colorId : null]);
}
function cart_add($variantId, $qty) {
    $qty = max(1, min(20, (int)$qty));
    $v = q_one('SELECT v.*, p.is_published, p.name FROM product_variants v JOIN products p ON p.id = v.product_id WHERE v.id = ?', [(int)$variantId]);
    if (!$v || !$v['is_published'] || !$v['is_active']) throw new RuntimeException('This item is no longer available.');
    $cart = cart_get(true);
    $existing = (int)q_val('SELECT quantity FROM cart_items WHERE cart_id = ? AND variant_id = ?', [$cart['id'], $v['id']]);
    if ((int)$v['stock'] <= 0) throw new RuntimeException('Sorry, this size/colour is sold out.');
    if ($existing + $qty > (int)$v['stock']) throw new RuntimeException('Only ' . (int)$v['stock'] . ' left in this size/colour' . ($existing ? ' (you already have ' . $existing . ' in your bag)' : '') . '.');
    q('INSERT INTO cart_items (cart_id, variant_id, quantity) VALUES (?,?,?) ON DUPLICATE KEY UPDATE quantity = quantity + VALUES(quantity)', [$cart['id'], $v['id'], $qty]);
    q('UPDATE carts SET updated_at = NOW() WHERE id = ?', [$cart['id']]);
}
function cart_item_owned($itemId) {
    $cart = cart_get(false);
    if (!$cart) return null;
    return q_one('SELECT ci.*, v.stock, v.product_id FROM cart_items ci JOIN product_variants v ON v.id = ci.variant_id WHERE ci.id = ? AND ci.cart_id = ?', [(int)$itemId, $cart['id']]);
}
function cart_update($itemId, $qty) {
    $it = cart_item_owned($itemId);
    if (!$it) throw new RuntimeException('Item not found in your bag.');
    $qty = (int)$qty;
    if ($qty <= 0) { q('DELETE FROM cart_items WHERE id = ?', [$it['id']]); return; }
    $qty = min(20, $qty);
    if ($qty > (int)$it['stock']) throw new RuntimeException('Only ' . (int)$it['stock'] . ' available in this size/colour.');
    q('UPDATE cart_items SET quantity = ? WHERE id = ?', [$qty, $it['id']]);
}
function cart_change_variant($itemId, $sizeId, $colorId) {
    $it = cart_item_owned($itemId);
    if (!$it) throw new RuntimeException('Item not found in your bag.');
    $v = variant_find($it['product_id'], $sizeId, $colorId);
    if (!$v || !$v['is_active']) throw new RuntimeException('That combination is not available.');
    if ((int)$v['id'] === (int)$it['variant_id']) return;
    $qty = (int)$it['quantity'];
    $other = q_one('SELECT id, quantity FROM cart_items WHERE cart_id = ? AND variant_id = ?', [$it['cart_id'], $v['id']]);
    $newQty = $qty + ($other ? (int)$other['quantity'] : 0);
    if ($newQty > (int)$v['stock']) throw new RuntimeException((int)$v['stock'] > 0 ? 'Only ' . (int)$v['stock'] . ' available in that size/colour.' : 'That size/colour is sold out.');
    db()->beginTransaction();
    if ($other) { q('UPDATE cart_items SET quantity = ? WHERE id = ?', [$newQty, $other['id']]); q('DELETE FROM cart_items WHERE id = ?', [$it['id']]); }
    else q('UPDATE cart_items SET variant_id = ? WHERE id = ?', [$v['id'], $it['id']]);
    db()->commit();
}

// ---------- coupons & totals ----------------------------------------------------------
/** Returns [coupon row, null] when usable, or [null, 'reason']. */
function coupon_check($code, $subtotal) {
    $code = strtoupper(trim((string)$code));
    if ($code === '') return [null, 'Enter a code.'];
    $c = q_one('SELECT * FROM coupons WHERE code = ?', [$code]);
    if (!$c || !$c['is_active']) return [null, 'This code is not valid.'];
    $now = time();
    if ($c['starts_at'] && strtotime($c['starts_at']) > $now) return [null, 'This code is not active yet.'];
    if ($c['expires_at'] && strtotime($c['expires_at']) < $now) return [null, 'This code has expired.'];
    if ($c['usage_limit'] !== null && (int)$c['used_count'] >= (int)$c['usage_limit']) return [null, 'This code has reached its usage limit.'];
    if ($subtotal < (float)$c['min_subtotal']) return [null, 'Spend ' . money($c['min_subtotal']) . ' or more to use this code.'];
    return [$c, null];
}
function coupon_discount(array $c, $subtotal) {
    $d = $c['type'] === 'percent' ? $subtotal * (float)$c['value'] / 100 : (float)$c['value'];
    if ($c['max_discount'] !== null && (float)$c['max_discount'] > 0) $d = min($d, (float)$c['max_discount']);
    return round(min($d, $subtotal));
}
function shipping_for($subtotalAfterDiscount, $hasItems = true) {
    if (!$hasItems) return 0;
    $thr = (float)setting('free_shipping_threshold', 0);
    if ($thr > 0 && $subtotalAfterDiscount >= $thr) return 0;
    return (float)setting('shipping_fee', 0);
}
function cart_totals(array $items, $couponCode = null) {
    $subtotal = 0; $count = 0;
    foreach ($items as $i) { $subtotal += $i['line_total']; $count += (int)$i['quantity']; }
    $discount = 0; $coupon = null; $couponError = null;
    if ($couponCode) { [$coupon, $couponError] = coupon_check($couponCode, $subtotal); if ($coupon) $discount = coupon_discount($coupon, $subtotal); }
    $shipping = shipping_for($subtotal - $discount, $count > 0);
    $thr = (float)setting('free_shipping_threshold', 0);
    return ['subtotal' => $subtotal, 'discount' => $discount, 'shipping' => $shipping, 'total' => max(0, $subtotal - $discount + $shipping),
            'count' => $count, 'coupon' => $coupon ? $coupon['code'] : null, 'coupon_error' => $couponError,
            'free_shipping_remaining' => ($thr > 0 && $count > 0) ? max(0, $thr - ($subtotal - $discount)) : 0, 'free_shipping_threshold' => $thr];
}

// ---------- orders ------------------------------------------------------------------------
const ORDER_STATUSES = ['pending' => 'Pending', 'confirmed' => 'Confirmed', 'processing' => 'Processing', 'shipped' => 'Shipped', 'delivered' => 'Delivered', 'cancelled' => 'Cancelled', 'returned' => 'Returned'];
function payment_methods_enabled() {
    $m = [];
    if (setting('payment_cod', '1') === '1') $m['cod'] = 'Cash on Delivery';
    if (setting('payment_bank', '0') === '1' && trim(setting('bank_details')) !== '') $m['bank_transfer'] = 'Bank Transfer';
    if (!$m) $m['cod'] = 'Cash on Delivery';
    return $m;
}
/**
 * Creates an order from the current cart inside one transaction:
 * locks each variant row, re-checks stock, writes order + lines, deducts stock,
 * logs inventory movements, counts coupon use and empties the cart.
 */
function order_create(array $d) {
    $cart = cart_get(false);
    if (!$cart) throw new RuntimeException('Your bag is empty.');
    $pdo = db();
    $pdo->beginTransaction();
    try {
        $items = q_all('SELECT ci.variant_id, ci.quantity FROM cart_items ci WHERE ci.cart_id = ? ORDER BY ci.variant_id FOR UPDATE', [$cart['id']]);
        if (!$items) throw new RuntimeException('Your bag is empty.');
        $lines = []; $subtotal = 0;
        foreach ($items as $it) {
            $v = q_one('SELECT v.*, p.name, p.price, p.sale_price, p.is_published, s.name AS size_name, c.name AS color_name
                        FROM product_variants v JOIN products p ON p.id = v.product_id
                        LEFT JOIN product_sizes s ON s.id = v.size_id LEFT JOIN product_colors c ON c.id = v.color_id
                        WHERE v.id = ? FOR UPDATE', [$it['variant_id']]);
            if (!$v || !$v['is_published'] || !$v['is_active']) throw new RuntimeException('An item in your bag is no longer available. Please review your bag.');
            if ((int)$v['stock'] < (int)$it['quantity']) {
                $lbl = $v['name'] . (variant_label($v) ? ' (' . variant_label($v) . ')' : '');
                throw new RuntimeException((int)$v['stock'] > 0 ? "Only {$v['stock']} left of $lbl. Please update your bag." : "$lbl just sold out. Please update your bag.");
            }
            $unit = effective_price($v);
            $img = q_val('SELECT path FROM product_images WHERE product_id = ? ORDER BY (color_id <=> ?) DESC, is_primary DESC, sort_order, id LIMIT 1', [$v['product_id'], $v['color_id']]);
            $lines[] = ['v' => $v, 'qty' => (int)$it['quantity'], 'unit' => $unit, 'img' => $img];
            $subtotal += $unit * (int)$it['quantity'];
        }
        $discount = 0; $couponCode = null;
        if (!empty($cart['coupon_code'])) {
            $c = q_one('SELECT * FROM coupons WHERE code = ? FOR UPDATE', [$cart['coupon_code']]);
            [$ok, $err] = coupon_check($cart['coupon_code'], $subtotal);
            if ($ok && $c) {
                $discount = coupon_discount($ok, $subtotal); $couponCode = $ok['code'];
                q('UPDATE coupons SET used_count = used_count + 1 WHERE id = ?', [$ok['id']]);
            }
        }
        $shipping = shipping_for($subtotal - $discount);
        $total = $subtotal - $discount + $shipping;

        // Logged-in customer: the order belongs to the account. Guest: customer_id stays NULL and the
        // guest's details live on the order itself (name, phone, email, address).
        $cust = customer_current();
        $customerId = $cust['id'] ?? null;
        $prefix = preg_replace('/[^A-Z0-9]/', '', strtoupper(setting('order_prefix', 'ZC'))) ?: 'ZC';
        do { $num = $prefix . '-' . date('ymd') . '-' . str_pad((string)random_int(0, 99999), 5, '0', STR_PAD_LEFT); } while (q_val('SELECT id FROM orders WHERE order_number = ?', [$num]));
        $token = bin2hex(random_bytes(16));
        q('INSERT INTO orders (order_number, access_token, customer_id, checkout_type, customer_name, phone, email, city, address, notes, payment_method, subtotal, discount, shipping_fee, total, coupon_code, ip_address)
           VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)',
          [$num, $token, $customerId, $customerId ? 'account' : 'guest', $d['name'], $d['phone'], $d['email'] !== '' ? $d['email'] : null, $d['city'], $d['address'], $d['notes'] !== '' ? $d['notes'] : null, $d['payment'], $subtotal, $discount, $shipping, $total, $couponCode, client_ip()]);
        $orderId = (int)$pdo->lastInsertId();
        foreach ($lines as $l) {
            $v = $l['v'];
            q('INSERT INTO order_items (order_id, product_id, variant_id, product_name, sku, size_name, color_name, image, unit_price, quantity, line_total) VALUES (?,?,?,?,?,?,?,?,?,?,?)',
              [$orderId, $v['product_id'], $v['id'], $v['name'], $v['sku'], $v['size_name'], $v['color_name'], $l['img'] ?: null, $l['unit'], $l['qty'], $l['unit'] * $l['qty']]);
            q('UPDATE product_variants SET stock = stock - ? WHERE id = ?', [$l['qty'], $v['id']]);
            q('UPDATE products SET sold_count = sold_count + ? WHERE id = ?', [$l['qty'], $v['product_id']]);
            q('INSERT INTO inventory (variant_id, product_id, change_qty, stock_after, reason, order_id) VALUES (?,?,?,?,?,?)',
              [$v['id'], $v['product_id'], -$l['qty'], (int)$v['stock'] - $l['qty'], 'sale', $orderId]);
        }
        q('INSERT INTO order_status_history (order_id, from_status, to_status, note) VALUES (?,?,?,?)', [$orderId, null, 'pending', 'Order placed online']);
        if ($cust) {
            q('UPDATE customers SET last_order_at = NOW() WHERE id = ?', [$customerId]);
            $hasAddr = q_val('SELECT id FROM addresses WHERE customer_id = ? AND city = ? AND address = ?', [$customerId, $d['city'], $d['address']]);
            if (!$hasAddr) q('INSERT INTO addresses (customer_id, full_name, phone, city, address, is_default) VALUES (?,?,?,?,?,?)', [$customerId, $d['name'], $d['phone'], $d['city'], $d['address'], (int)!q_val('SELECT COUNT(*) FROM addresses WHERE customer_id = ?', [$customerId])]);
        }
        q('DELETE FROM cart_items WHERE cart_id = ?', [$cart['id']]);
        q('UPDATE carts SET coupon_code = NULL WHERE id = ?', [$cart['id']]);
        $pdo->commit();
        try { if (function_exists('mail_order_placed')) mail_order_placed($orderId); } catch (Throwable $e) { error_log('[store] order mail: ' . $e->getMessage()); }
        return ['id' => $orderId, 'number' => $num, 'token' => $token];
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        throw $e;
    }
}
/**
 * Changes an order's status and keeps inventory consistent:
 * moving to cancelled/returned puts stock back once; moving back to an active status takes it again.
 */
function order_set_status($orderId, $status, $adminId = null, $note = '') {
    if (!isset(ORDER_STATUSES[$status])) throw new RuntimeException('Unknown status.');
    $pdo = db();
    $pdo->beginTransaction();
    try {
        $o = q_one('SELECT * FROM orders WHERE id = ? FOR UPDATE', [(int)$orderId]);
        if (!$o) throw new RuntimeException('Order not found.');
        if ($o['status'] === $status) { $pdo->commit(); return; }
        $releases = in_array($status, ['cancelled', 'returned'], true);
        $items = q_all('SELECT * FROM order_items WHERE order_id = ?', [$o['id']]);
        if ($releases && !$o['stock_restored']) {
            foreach ($items as $it) {
                if (!$it['variant_id']) continue;
                q('UPDATE product_variants SET stock = stock + ? WHERE id = ?', [$it['quantity'], $it['variant_id']]);
                if ($it['product_id']) q('UPDATE products SET sold_count = GREATEST(0, CAST(sold_count AS SIGNED) - ?) WHERE id = ?', [$it['quantity'], $it['product_id']]);
                $after = (int)q_val('SELECT stock FROM product_variants WHERE id = ?', [$it['variant_id']]);
                q('INSERT INTO inventory (variant_id, product_id, change_qty, stock_after, reason, order_id, admin_id) VALUES (?,?,?,?,?,?,?)',
                  [$it['variant_id'], $it['product_id'], (int)$it['quantity'], $after, $status === 'cancelled' ? 'cancel_restock' : 'return_restock', $o['id'], $adminId]);
            }
            q('UPDATE orders SET stock_restored = 1 WHERE id = ?', [$o['id']]);
        } elseif (!$releases && $o['stock_restored']) {
            foreach ($items as $it) {
                if (!$it['variant_id']) continue;
                $stock = (int)q_val('SELECT stock FROM product_variants WHERE id = ? FOR UPDATE', [$it['variant_id']]);
                if ($stock < (int)$it['quantity']) throw new RuntimeException('Not enough stock to re-open this order (' . $it['product_name'] . ' ' . trim($it['color_name'] . ' ' . $it['size_name']) . ' has ' . $stock . ').');
                q('UPDATE product_variants SET stock = stock - ? WHERE id = ?', [$it['quantity'], $it['variant_id']]);
                if ($it['product_id']) q('UPDATE products SET sold_count = sold_count + ? WHERE id = ?', [$it['quantity'], $it['product_id']]);
                q('INSERT INTO inventory (variant_id, product_id, change_qty, stock_after, reason, order_id, admin_id, note) VALUES (?,?,?,?,?,?,?,?)',
                  [$it['variant_id'], $it['product_id'], -(int)$it['quantity'], $stock - (int)$it['quantity'], 'sale', $o['id'], $adminId, 'Order re-opened']);
            }
            q('UPDATE orders SET stock_restored = 0 WHERE id = ?', [$o['id']]);
        }
        $pay = $o['payment_status'];
        if ($status === 'delivered' && $o['payment_method'] === 'cod') $pay = 'paid';
        q('UPDATE orders SET status = ?, payment_status = ? WHERE id = ?', [$status, $pay, $o['id']]);
        q('INSERT INTO order_status_history (order_id, from_status, to_status, note, admin_id) VALUES (?,?,?,?,?)', [$o['id'], $o['status'], $status, $note !== '' ? $note : null, $adminId]);
        $pdo->commit();
    } catch (Throwable $e) { if ($pdo->inTransaction()) $pdo->rollBack(); throw $e; }
    try { mail_order_status($o['id'], $status); } catch (Throwable $e) { error_log('[store] status mail: ' . $e->getMessage()); }
}

// ---------- admin auth ------------------------------------------------------------------
function admin_current() {
    static $a = false;
    if ($a !== false) return $a;
    $a = null;
    if (!empty($_SESSION['admin_id'])) {
        // Session hardening: bind to user agent, expire after 8h idle.
        if (($_SESSION['admin_ua'] ?? '') !== hash('sha256', $_SERVER['HTTP_USER_AGENT'] ?? '') || (time() - ($_SESSION['admin_seen'] ?? 0)) > 8 * 3600) {
            unset($_SESSION['admin_id']); return $a = null;
        }
        $_SESSION['admin_seen'] = time();
        $a = q_one('SELECT id, name, email, role FROM admins WHERE id = ? AND is_active = 1', [(int)$_SESSION['admin_id']]);
    }
    return $a;
}
function admin_attempt_login($email, $password) {
    $a = q_one('SELECT * FROM admins WHERE email = ?', [strtolower(trim($email))]);
    if ($a && $a['locked_until'] && strtotime($a['locked_until']) > time()) return 'Too many attempts. Try again in a few minutes.';
    if (!$a || !$a['is_active'] || !password_verify($password, $a['password_hash'])) {
        if ($a) q('UPDATE admins SET failed_logins = failed_logins + 1, locked_until = IF(failed_logins + 1 >= 5, DATE_ADD(NOW(), INTERVAL 15 MINUTE), NULL) WHERE id = ?', [$a['id']]);
        usleep(400000);
        return 'Incorrect email or password.';
    }
    if (password_needs_rehash($a['password_hash'], PASSWORD_DEFAULT)) q('UPDATE admins SET password_hash = ? WHERE id = ?', [password_hash($password, PASSWORD_DEFAULT), $a['id']]);
    q('UPDATE admins SET failed_logins = 0, locked_until = NULL, last_login_at = NOW() WHERE id = ?', [$a['id']]);
    session_regenerate_id(true);
    $_SESSION['admin_id'] = (int)$a['id'];
    $_SESSION['admin_ua'] = hash('sha256', $_SERVER['HTTP_USER_AGENT'] ?? '');
    $_SESSION['admin_seen'] = time();
    unset($_SESSION['csrf']);
    return true;
}

/** Turns an admin-entered link ("shop?sale=1", "collections/men", "pages/about", "https://…") into a URL. */
function link_to($link) {
    $link = trim((string)$link);
    if ($link === '') return route('home');
    if (preg_match('~^(https?:)?//~i', $link) || $link[0] === '#') return $link;
    if ($link[0] === '/') return $link;
    $parts = parse_url($link);
    $path = trim($parts['path'] ?? '', '/');
    parse_str($parts['query'] ?? '', $qs);
    if (preg_match('~^(product|collections|pages)/([a-z0-9-]+)$~', $path, $m)) {
        $map = ['product' => 'product', 'collections' => 'category', 'pages' => 'page'];
        return route($map[$m[1]], ['slug' => $m[2]] + $qs);
    }
    if (in_array($path, ['', 'home'], true)) return route('home', $qs);
    if (preg_match('/^[a-z-]+$/', $path)) return route($path, $qs);
    return route('home');
}

// =====================================================================
//  ZAVI COLLECTION additions (v2): migrations, private secrets,
//  rate limits, customer accounts, password recovery.
// =====================================================================

/** Brings an older clothing_store_db up to the current schema. Idempotent; runs once per schema version. */
function cs_migrate() {
    static $done = false;
    if ($done) return; $done = true;
    $v = (int)q_val("SELECT svalue FROM store_settings WHERE skey = 'schema_version'");
    if ($v >= CS_SCHEMA_VERSION) return;
    cs_install_schema(); // CREATE TABLE IF NOT EXISTS for any new tables
    $cols = [
        'customers' => ['failed_logins' => 'SMALLINT UNSIGNED NOT NULL DEFAULT 0', 'locked_until' => 'DATETIME NULL', 'last_login_at' => 'DATETIME NULL',
                        'updated_at' => 'DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP'],
        'addresses' => ['label' => 'VARCHAR(40) NULL AFTER customer_id'],
        'products'  => ['price_confirmed' => 'TINYINT(1) NOT NULL DEFAULT 0', 'inventory_confirmed' => 'TINYINT(1) NOT NULL DEFAULT 0', 'attributes' => 'MEDIUMTEXT NULL',
                        'tags' => 'VARCHAR(500) NULL', 'meta_keywords' => 'VARCHAR(500) NULL', 'ai_fields' => 'TEXT NULL', 'ai_suggestions' => 'MEDIUMTEXT NULL',
                        'ai_model' => 'VARCHAR(120) NULL', 'ai_generated_at' => 'DATETIME NULL', 'ai_brief' => 'TEXT NULL'],
        'orders'    => ['checkout_type' => "ENUM('guest','account') NOT NULL DEFAULT 'guest' AFTER customer_id"],
    ];
    foreach ($cols as $t => $list) foreach ($list as $c => $ddl) {
        $has = q_val('SELECT COUNT(*) FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = ? AND column_name = ?', [$t, $c]);
        if (!$has) db()->exec("ALTER TABLE `$t` ADD COLUMN `$c` $ddl");
    }
    db()->exec('ALTER TABLE products MODIFY price DECIMAL(10,2) NULL');
    // Products that existed before v2 were created with a confirmed price and stock.
    if ($v < 2) {
        q('UPDATE products SET price_confirmed = 1, inventory_confirmed = 1 WHERE price IS NOT NULL AND price > 0');
        q("UPDATE orders o JOIN customers c ON c.id = o.customer_id SET o.checkout_type = IF(c.password_hash IS NULL, 'guest', 'account')");
    }
    q("INSERT INTO store_settings (skey, svalue) VALUES ('schema_version', ?) ON DUPLICATE KEY UPDATE svalue = VALUES(svalue)", [(string)CS_SCHEMA_VERSION]);
    settings_all(true);
}

// ---------- private storage (API keys, SMTP password) --------------------
/**
 * Directory for secrets. Prefers a folder OUTSIDE the web root:
 *   1. config 'private_dir' or env ZAVI_PRIVATE_DIR
 *   2. <account home>/zavi-private-<hash>   (on cPanel the home folder sits above public_html)
 *   3. fallback: storage/private inside the app, locked by .htaccess (a warning is shown in admin)
 */
function cs_private_dir() {
    static $dir = null;
    if ($dir !== null) return $dir;
    $cands = [];
    if ($c = cs_config('private_dir')) $cands[] = $c;
    if ($c = getenv('ZAVI_PRIVATE_DIR')) $cands[] = $c;
    $home = getenv('HOME') ?: (function_exists('posix_getpwuid') && function_exists('posix_geteuid') ? (posix_getpwuid(posix_geteuid())['dir'] ?? '') : '');
    if ($home && is_dir($home)) $cands[] = rtrim($home, '/') . '/zavi-private-' . substr(sha1(CS_ROOT), 0, 10);
    foreach ($cands as $d) {
        if ((is_dir($d) || @mkdir($d, 0700, true)) && is_writable($d) && !cs_path_in_webroot($d)) return $dir = rtrim($d, '/');
    }
    $d = CS_ROOT . '/storage/private';
    if (!is_dir($d)) @mkdir($d, 0700, true);
    if (!is_file(CS_ROOT . '/storage/.htaccess')) @file_put_contents(CS_ROOT . '/storage/.htaccess', "Require all denied\n");
    return $dir = $d;
}
function cs_path_in_webroot($path) {
    $root = realpath($_SERVER['DOCUMENT_ROOT'] ?? '') ?: '';
    $real = realpath($path) ?: $path;
    if (strpos($real, CS_ROOT) === 0) return true;
    return $root !== '' && $root !== '/' && strpos($real, $root) === 0;
}
function cs_private_dir_is_safe() { return !cs_path_in_webroot(cs_private_dir()); }
function secrets_all() {
    $f = cs_private_dir() . '/secrets.php';
    $s = is_file($f) ? include $f : [];
    return is_array($s) ? $s : [];
}
function secret_get($name) { $s = secrets_all(); return isset($s[$name]) ? (string)$s[$name] : ''; }
function secret_set($name, $value) {
    $s = secrets_all();
    if ($value === null || $value === '') unset($s[$name]); else $s[$name] = (string)$value;
    $f = cs_private_dir() . '/secrets.php';
    $php = "<?php\n// ZAVI COLLECTION secrets. Never commit or share this file.\nreturn " . var_export($s, true) . ";\n";
    if (@file_put_contents($f, $php, LOCK_EX) === false) throw new RuntimeException('Could not write the private settings file. Check that ' . cs_private_dir() . ' is writable.');
    @chmod($f, 0600);
    if (function_exists('opcache_invalidate')) @opcache_invalidate($f, true);
}
function secret_mask($v) { $v = (string)$v; return $v === '' ? '' : str_repeat('•', 8) . substr($v, -4); }

// ---------- rate limiting ---------------------------------------------------
/** Counts a hit for $key; returns false when more than $max hits happened inside $seconds. */
function rate_hit($key, $max, $seconds) {
    $key = substr($key, 0, 160);
    $row = q_one('SELECT hits, window_start FROM rate_limits WHERE rkey = ?', [$key]);
    if (!$row || strtotime($row['window_start']) < time() - $seconds) {
        q('INSERT INTO rate_limits (rkey, hits, window_start) VALUES (?, 1, NOW()) ON DUPLICATE KEY UPDATE hits = 1, window_start = NOW()', [$key]);
        return true;
    }
    q('UPDATE rate_limits SET hits = hits + 1 WHERE rkey = ?', [$key]);
    return (int)$row['hits'] + 1 <= $max;
}
function rate_clear($key) { q('DELETE FROM rate_limits WHERE rkey = ?', [substr($key, 0, 160)]); }

// ---------- customers ----------------------------------------------------------
/** Normalises a Pakistani mobile number to 03XXXXXXXXX, or '' when invalid. */
function pk_phone($raw) {
    $d = preg_replace('/\D/', '', (string)$raw);
    if (preg_match('/^923\d{9}$/', $d)) $d = '0' . substr($d, 2);
    if (preg_match('/^3\d{9}$/', $d)) $d = '0' . $d;
    return preg_match('/^03\d{9}$/', $d) ? $d : '';
}
/** Finds a registered account by email or mobile number. */
function customer_by_login($identifier) {
    $identifier = trim((string)$identifier);
    if ($identifier === '') return null;
    if (strpos($identifier, '@') !== false) return q_one('SELECT * FROM customers WHERE email = ? AND password_hash IS NOT NULL', [strtolower($identifier)]);
    $ph = pk_phone($identifier);
    return $ph === '' ? null : q_one('SELECT * FROM customers WHERE phone = ? AND password_hash IS NOT NULL ORDER BY id LIMIT 1', [$ph]);
}
/** Returns true on success or an error message. Locks the account for 15 minutes after 6 failed attempts. */
function customer_attempt_login($identifier, $password) {
    if (!rate_hit('login:' . client_ip(), 20, 900)) return 'Too many sign-in attempts from this connection. Please wait 15 minutes and try again.';
    $c = customer_by_login($identifier);
    if ($c && $c['locked_until'] && strtotime($c['locked_until']) > time()) return 'This account is temporarily locked after several wrong passwords. Try again in 15 minutes or reset your password.';
    if (!$c || !password_verify((string)$password, $c['password_hash'])) {
        if ($c) q('UPDATE customers SET failed_logins = failed_logins + 1, locked_until = IF(failed_logins + 1 >= 6, DATE_ADD(NOW(), INTERVAL 15 MINUTE), NULL) WHERE id = ?', [$c['id']]);
        usleep(250000);
        return 'The email/mobile number or password is incorrect.';
    }
    if (password_needs_rehash($c['password_hash'], PASSWORD_DEFAULT)) q('UPDATE customers SET password_hash = ? WHERE id = ?', [password_hash($password, PASSWORD_DEFAULT), $c['id']]);
    q('UPDATE customers SET failed_logins = 0, locked_until = NULL, last_login_at = NOW() WHERE id = ?', [$c['id']]);
    customer_login_session($c['id']);
    return true;
}
function customer_logout() {
    unset($_SESSION['customer_id']);
    session_regenerate_id(true);
    unset($_SESSION['csrf']);
}
/** Validates registration/profile data. Returns [clean data, errors]. */
function customer_validate(array $in, $ignoreId = 0, $needPassword = true) {
    $d = ['name' => mb_substr(trim((string)($in['name'] ?? '')), 0, 120), 'email' => strtolower(trim((string)($in['email'] ?? ''))), 'phone' => pk_phone($in['phone'] ?? '')];
    $err = [];
    if (mb_strlen($d['name']) < 2) $err['name'] = 'Please enter your full name.';
    if (!filter_var($d['email'], FILTER_VALIDATE_EMAIL) || strlen($d['email']) > 190) $err['email'] = 'Please enter a valid email address.';
    elseif (q_val('SELECT id FROM customers WHERE email = ? AND password_hash IS NOT NULL AND id <> ?', [$d['email'], (int)$ignoreId])) $err['email'] = 'An account with this email already exists. Please sign in instead.';
    if ($d['phone'] === '') $err['phone'] = 'Enter a valid Pakistani mobile number, e.g. 0300 1234567.';
    elseif (q_val('SELECT id FROM customers WHERE phone = ? AND password_hash IS NOT NULL AND id <> ?', [$d['phone'], (int)$ignoreId])) $err['phone'] = 'This mobile number is already registered. Please sign in instead.';
    if ($needPassword) {
        $pw = (string)($in['password'] ?? '');
        if (strlen($pw) < 8) $err['password'] = 'Your password must be at least 8 characters.';
        elseif (strlen($pw) > 200) $err['password'] = 'Please choose a shorter password.';
        elseif (isset($in['password2']) && $pw !== $in['password2']) $err['password2'] = 'The two passwords do not match.';
    }
    return [$d, $err];
}
function customer_register(array $in) {
    [$d, $err] = customer_validate($in);
    if ($err) return [null, $err];
    // Older guest-only rows that used this email are detached, never merged (their orders stay private).
    q('UPDATE customers SET email = NULL WHERE email = ? AND password_hash IS NULL', [$d['email']]);
    q('INSERT INTO customers (name, email, phone, password_hash) VALUES (?,?,?,?)', [$d['name'], $d['email'], $d['phone'], password_hash((string)$in['password'], PASSWORD_DEFAULT)]);
    $id = (int)db()->lastInsertId();
    customer_login_session($id);
    return [$id, []];
}

// ---------- password recovery ----------------------------------------------------
/** Creates a reset token and emails the link. Always behaves the same whether or not the account exists. */
function password_reset_request($identifier) {
    if (!rate_hit('reset:' . client_ip(), 6, 3600)) return false;
    $c = customer_by_login($identifier);
    if (!$c || !$c['email']) return true;
    if (!rate_hit('reset-acc:' . $c['id'], 3, 3600)) return true;
    $token = bin2hex(random_bytes(32));
    q('INSERT INTO password_resets (customer_id, token_hash, expires_at, ip_address) VALUES (?,?,DATE_ADD(NOW(), INTERVAL 60 MINUTE),?)', [$c['id'], hash('sha256', $token), client_ip()]);
    mail_password_reset($c, $token);
    return true;
}
function password_reset_find($token) {
    if (!is_string($token) || !preg_match('/^[a-f0-9]{64}$/', $token)) return null;
    return q_one('SELECT r.*, c.email, c.name FROM password_resets r JOIN customers c ON c.id = r.customer_id WHERE r.token_hash = ? AND r.used_at IS NULL AND r.expires_at > NOW()', [hash('sha256', $token)]);
}
function password_reset_complete($token, $password) {
    $r = password_reset_find($token);
    if (!$r) throw new RuntimeException('This reset link has expired or was already used. Please request a new one.');
    if (strlen($password) < 8) throw new RuntimeException('Your password must be at least 8 characters.');
    q('UPDATE customers SET password_hash = ?, failed_logins = 0, locked_until = NULL WHERE id = ?', [password_hash($password, PASSWORD_DEFAULT), $r['customer_id']]);
    q('UPDATE password_resets SET used_at = NOW() WHERE customer_id = ? AND used_at IS NULL', [$r['customer_id']]);
    customer_login_session($r['customer_id']);
}

/** Absolute URL for links in emails. */
function absolute_url($path) {
    if (preg_match('~^https?://~', $path)) return $path;
    $base = rtrim((string)setting('site_url'), '/');
    if ($base === '') $base = (cs_is_https() ? 'https' : 'http') . '://' . ($_SERVER['HTTP_HOST'] ?? 'localhost');
    else $base = preg_replace('~^(https?://[^/]+).*$~', '$1', $base);
    return $base . $path;
}

require_once __DIR__ . '/mail.php';
require_once __DIR__ . '/ai.php';

/**
 * Downloads a product photo from a public http(s) URL into a temp file (for the Claude connector).
 * Refuses private/loopback addresses, non-images and files over the upload limit.
 */
function fetch_remote_image($url) {
    $url = trim((string)$url);
    $u = parse_url($url);
    if (!$u || !in_array(strtolower($u['scheme'] ?? ''), ['http', 'https'], true) || empty($u['host'])) throw new RuntimeException('Photo links must start with http:// or https://');
    $ips = gethostbynamel($u['host']) ?: [];
    if (!$ips) throw new RuntimeException('Could not find the website for ' . $u['host'] . '.');
    foreach ($ips as $ip) if (!filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) throw new RuntimeException('That photo address is not allowed.');
    $max = (int)cs_config('max_upload_mb', 5) * 1024 * 1024;
    if (!function_exists('curl_init')) throw new RuntimeException('The PHP cURL extension is needed to download photos from links.');
    $tmp = tempnam(sys_get_temp_dir(), 'zimg');
    $fh = fopen($tmp, 'wb'); $size = 0;
    $ch = curl_init($url);
    curl_setopt_array($ch, [CURLOPT_FOLLOWLOCATION => false, CURLOPT_TIMEOUT => 30, CURLOPT_CONNECTTIMEOUT => 10, CURLOPT_USERAGENT => 'ZAVI-COLLECTION-store/1.0',
        CURLOPT_RESOLVE => [$u['host'] . ':' . ($u['port'] ?? (strtolower($u['scheme']) === 'https' ? 443 : 80)) . ':' . $ips[0]],
        CURLOPT_WRITEFUNCTION => function ($c, $data) use ($fh, &$size, $max) { $size += strlen($data); if ($size > $max) return 0; return fwrite($fh, $data); }]);
    $ok = curl_exec($ch); $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE); curl_close($ch); fclose($fh);
    if ($size > $max) { @unlink($tmp); throw new RuntimeException('That photo is larger than ' . (int)cs_config('max_upload_mb', 5) . ' MB.'); }
    if (!$ok || $code !== 200) { @unlink($tmp); throw new RuntimeException('Could not download the photo (HTTP ' . $code . '). Use a direct link to the image file.'); }
    return ['name' => basename($u['path'] ?? 'photo.jpg') ?: 'photo.jpg', 'type' => '', 'tmp_name' => $tmp, 'error' => UPLOAD_ERR_OK, 'size' => $size];
}
