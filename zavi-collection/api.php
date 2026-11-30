<?php
// =====================================================================
//  api.php — private JSON API for the "Claude Desktop" connection (MCP)
//
//  Used only by the ZAVI COLLECTION MCP server running on the owner's PC
//  (folder claude-mcp/). Claude Desktop looks at the product photos itself
//  (with the owner's Claude subscription) and sends the content here.
//
//  Security
//   - Every request needs "Authorization: Bearer <token>". The token is
//     created in Admin → Settings → Claude Desktop and only its SHA-256
//     hash is stored. Revoking it there disconnects Claude immediately.
//   - HTTPS is required (except on localhost).
//   - The same rules as the web editor apply: AI text never overwrites the
//     admin's own text unless asked, sentences with invented prices /
//     composition are removed, and publishing still needs confirmed prices,
//     confirmed stock and a photo.
// =====================================================================
require __DIR__ . '/app/core.php';
require __DIR__ . '/live-edit.php';
require __DIR__ . '/app/admin-products.php';

header('X-Robots-Tag: noindex');
function api_fail($msg, $code = 422) { json_out(['ok' => false, 'error' => $msg], $code); }

if (cs_install_state() !== 'ok') api_fail('The store is not installed yet.', 503);
$host = strtolower(preg_replace('/:\d+$/', '', $_SERVER['HTTP_HOST'] ?? ''));
if (!cs_is_https() && !in_array($host, ['localhost', '127.0.0.1', '::1'], true)) api_fail('Use https:// for the store address. The Claude connection only works over HTTPS.', 403);

// ---------------------------------------------------------------- auth
$auth = $_SERVER['HTTP_AUTHORIZATION'] ?? ($_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ?? ($_SERVER['HTTP_X_ZAVI_TOKEN'] ?? ''));
$tok = trim(preg_replace('/^Bearer\s+/i', '', (string)$auth));
$hash = setting('claude_token_hash', '');
if (!rate_hit('api-auth:' . client_ip(), 60, 300)) api_fail('Too many requests. Wait a few minutes.', 429);
if ($hash === '' || $tok === '' || !hash_equals($hash, hash('sha256', $tok))) { usleep(300000); api_fail('Invalid or revoked token. Create a new one in Admin → Settings → Claude Desktop.', 401); }
$admin = q_one("SELECT id, name, email, role FROM admins WHERE id = ? AND is_active = 1 AND role = 'owner'", [(int)setting('claude_token_admin', '0')]);
if (!$admin) api_fail('The owner account that created this token is no longer active. Create a new token.', 401);
$aid = (int)$admin['id'];
rate_clear('api-auth:' . client_ip());
setting_set('claude_token_last_used', date('Y-m-d H:i:s'));

// ---------------------------------------------------------------- input
$in = $_POST;
if (stripos($_SERVER['CONTENT_TYPE'] ?? '', 'application/json') !== false) { $j = json_decode(file_get_contents('php://input'), true); if (is_array($j)) $in = $j; }
$in += $_GET;
$action = preg_replace('/[^a-z_]/', '', (string)($in['action'] ?? ''));
$base = absolute_url(base_path() . '/');
function api_admin_url($id) { global $base; return $base . 'admin.php?p=product&id=' . (int)$id; }
function api_img($path) { return $path ? absolute_url(asset($path)) : null; }

function api_product(array $p) {
    $sizeById = array_column($p['sizes'], 'name', 'id'); $colorById = array_column($p['colors'], 'name', 'id');
    [$block, $warn] = pe_publish_check($p);
    return [
        'id' => (int)$p['id'], 'status' => $p['is_published'] ? 'published' : 'draft',
        'title' => $p['name'], 'slug' => $p['slug'], 'sku' => $p['sku'], 'gender' => $p['gender'],
        'short_description' => (string)$p['short_description'], 'description' => (string)$p['description'],
        'attributes' => (object)$p['attrs'],
        'fabric' => (string)$p['fabric'], 'care' => (string)$p['care'], 'fit' => (string)$p['fit'], 'specifications' => (string)$p['specifications'],
        'seo_title' => (string)$p['meta_title'], 'meta_description' => (string)$p['meta_description'], 'keywords' => (string)$p['meta_keywords'], 'tags' => (string)$p['tags'],
        'categories' => array_map(function ($c) { return $c['name']; }, $p['categories']),
        'labels' => array_keys(array_filter(['New Arrival' => (int)$p['is_new'], 'Featured' => (int)$p['is_featured'], 'Best Seller' => (int)$p['is_bestseller']])),
        'price' => $p['price'] !== null ? (float)$p['price'] : null, 'sale_price' => $p['sale_price'] !== null ? (float)$p['sale_price'] : null,
        'price_confirmed' => (bool)$p['price_confirmed'], 'inventory_confirmed' => (bool)$p['inventory_confirmed'],
        'images' => array_map(function ($i) { return ['id' => (int)$i['id'], 'url' => api_img($i['path']), 'alt' => (string)$i['alt'], 'main' => (bool)$i['is_primary']]; }, $p['images']),
        'sizes' => array_values($sizeById), 'colors' => array_map(function ($c) { return ['name' => $c['name'], 'hex' => $c['hex']]; }, $p['colors']),
        'variants' => array_map(function ($v) use ($sizeById, $colorById) { return ['id' => (int)$v['id'], 'label' => trim(($colorById[$v['color_id']] ?? '') . ' / ' . ($sizeById[$v['size_id']] ?? ''), ' /') ?: 'Default', 'sku' => $v['sku'], 'stock' => (int)$v['stock'], 'selling' => (bool)$v['is_active']]; }, $p['variants']),
        'total_stock' => (int)$p['stock'], 'sold' => (int)$p['sold_count'],
        'ai_draft_fields' => array_values(array_map(function ($k) { return PE_FIELD_LABELS[$k] ?? $k; }, $p['ai_owned'])),
        'ai_suggestions' => (object)array_intersect_key($p['ai'], array_flip(['suggested_sizes', 'suggested_colors', 'price_min', 'price_max', 'price_note', 'labels', 'needs_confirmation'])),
        'sections' => array_map(function ($s) { return $s['state']; }, pe_status($p)),
        'can_publish' => !$block, 'publish_blockers' => $block, 'publish_warnings' => $warn,
        'editor_url' => api_admin_url($p['id']),
        'store_url' => absolute_url(route('product', ['slug' => $p['slug']]) ),
        'preview_url' => absolute_url(route('product', ['slug' => $p['slug'], 'preview' => 1])),
    ];
}
function api_need_product($in) { $p = pe_product((int)($in['id'] ?? 0)); if (!$p) api_fail('Product not found. Use list_products to find the id.', 404); return $p; }
/** Builds a full section form from the current product, then overlays only the values Claude sent. */
function api_section_input(array $p, $section, array $g) {
    $A = $p['attrs'];
    $lines = function ($v) { return is_array($v) ? implode("\n", $v) : (string)$v; };
    $csv = function ($v) { return is_array($v) ? implode(', ', $v) : (string)$v; };
    switch ($section) {
        case 'basic':
            $base = ['name' => $p['name'], 'slug' => $p['slug'], 'sku' => $p['sku'], 'gender' => $p['gender'], 'clothing_type' => $A['clothing_type'] ?? '', 'style' => $A['style'] ?? ''];
            if (isset($g['title'])) $g['name'] = $g['title'];
            return array_merge($base, array_intersect_key($g, $base));
        case 'description':
            $base = ['short_description' => $p['short_description'], 'description' => $p['description'], 'promo_text' => $A['promo_text'] ?? '', 'highlights' => $lines($A['highlights'] ?? []), 'selling_points' => $lines($A['selling_points'] ?? []), 'features' => $lines($A['features'] ?? [])];
            foreach (['highlights', 'selling_points', 'features'] as $k) if (isset($g[$k])) $g[$k] = $lines($g[$k]);
            return array_merge($base, array_intersect_key($g, $base));
        case 'specs':
            $base = ['fabric' => $p['fabric'], 'care' => $p['care'], 'fit' => $p['fit'], 'specifications' => $p['specifications']];
            foreach (['color_info', 'design_details', 'embroidery_print', 'occasion', 'season'] as $k) $base[$k] = $A[$k] ?? '';
            return array_merge($base, array_intersect_key($g, $base));
        case 'seo':
            $base = ['meta_title' => $p['meta_title'], 'meta_description' => $p['meta_description'], 'meta_keywords' => $p['meta_keywords']];
            if (isset($g['seo_title'])) $g['meta_title'] = $g['seo_title'];
            if (isset($g['keywords'])) $g['meta_keywords'] = $csv($g['keywords']);
            return array_merge($base, array_intersect_key($g, $base));
        case 'organization':
            $ids = $p['category_ids'];
            if (isset($g['categories'])) {
                $ids = [];
                foreach ((array)$g['categories'] as $c) { $cid = is_numeric($c) ? (int)$c : (int)q_val('SELECT id FROM categories WHERE LOWER(name) = LOWER(?) OR slug = ? LIMIT 1', [(string)$c, slugify($c)]); if (!$cid) api_fail('Unknown category "' . $c . '". Use list_categories.'); $ids[] = $cid; }
            }
            $lab = isset($g['labels']) ? (array)$g['labels'] : null;
            return ['categories' => $ids, 'tags' => isset($g['tags']) ? $csv($g['tags']) : $p['tags'],
                    'is_new' => $lab !== null ? in_array('New Arrival', $lab, true) : (int)$p['is_new'], 'is_featured' => $lab !== null ? in_array('Featured', $lab, true) : (int)$p['is_featured'], 'is_bestseller' => $lab !== null ? in_array('Best Seller', $lab, true) : (int)$p['is_bestseller']];
    }
    api_fail('Unknown section.');
}

// ---------------------------------------------------------------- actions
try {
    switch ($action) {
    case 'status':
        json_out(['ok' => true, 'store' => setting('store_name'), 'version' => CS_VERSION, 'admin' => $admin['name'], 'store_url' => $base,
            'products' => (int)q_val('SELECT COUNT(*) FROM products'), 'drafts' => (int)q_val('SELECT COUNT(*) FROM products WHERE is_published = 0'),
            'pending_orders' => (int)q_val("SELECT COUNT(*) FROM orders WHERE status = 'pending'"), 'currency' => 'PKR', 'max_upload_mb' => (int)cs_config('max_upload_mb', 5)]);
    case 'categories':
        json_out(['ok' => true, 'categories' => array_map(function ($c) { return ['id' => (int)$c['id'], 'name' => $c['name'], 'parent' => $c['parent'], 'visible' => (bool)$c['is_active']]; },
            q_all('SELECT c.id, c.name, c.is_active, p.name AS parent FROM categories c LEFT JOIN categories p ON p.id = c.parent_id ORDER BY COALESCE(c.parent_id, c.id), c.sort_order, c.name'))]);
    case 'products':
        $w = []; $pr = [];
        if (($q = trim((string)($in['q'] ?? ''))) !== '') { $w[] = '(p.name LIKE ? OR p.sku LIKE ?)'; $pr[] = "%$q%"; $pr[] = "%$q%"; }
        if (($in['status'] ?? '') === 'draft') $w[] = 'p.is_published = 0'; elseif (($in['status'] ?? '') === 'published') $w[] = 'p.is_published = 1';
        $lim = max(1, min(50, (int)($in['limit'] ?? 20))); $off = max(0, ((int)($in['page'] ?? 1) - 1) * $lim);
        $rows = q_all('SELECT p.id, p.name, p.is_published, p.price, p.sale_price, p.created_at, p.ai_fields, (SELECT COALESCE(SUM(stock),0) FROM product_variants WHERE product_id = p.id AND is_active = 1) stock FROM products p ' . ($w ? 'WHERE ' . implode(' AND ', $w) : '') . " ORDER BY p.created_at DESC, p.id DESC LIMIT $lim OFFSET $off", $pr);
        json_out(['ok' => true, 'products' => array_map(function ($r) { return ['id' => (int)$r['id'], 'title' => $r['name'], 'status' => $r['is_published'] ? 'published' : 'draft', 'price' => $r['price'] !== null ? (float)$r['price'] : null, 'sale_price' => $r['sale_price'] !== null ? (float)$r['sale_price'] : null, 'stock' => (int)$r['stock'], 'ai_fields_to_review' => count(json_decode((string)$r['ai_fields'], true) ?: []), 'added' => $r['created_at'], 'editor_url' => api_admin_url($r['id'])]; }, $rows)]);
    case 'product':
        json_out(['ok' => true, 'product' => api_product(api_need_product($in))]);
    case 'draft_create':
        $id = pe_draft_create((string)($in['title'] ?? ''), $aid);
        json_out(['ok' => true, 'id' => $id, 'editor_url' => api_admin_url($id)]);
    case 'image_upload':
        $p = api_need_product($in);
        if (empty($_FILES['image'])) api_fail('No image received (the server allows up to ' . ini_get('upload_max_filesize') . ').');
        $iid = pe_image_upload((int)$p['id'], $_FILES['image'], (int)($in['replace_id'] ?? 0));
        json_out(['ok' => true, 'image_id' => $iid, 'images' => count(pe_product((int)$p['id'])['images'])]);
    case 'images_order':
        $p = api_need_product($in);
        $order = array_map('intval', (array)($in['order'] ?? []));
        pe_images_save((int)$p['id'], $order, [], array_column(array_map(function ($i) { return ['id' => (int)$i['id'], 'c' => $i['color_id']]; }, $p['images']), 'c', 'id'));
        json_out(['ok' => true, 'product' => api_product(pe_product((int)$p['id']))]);
    case 'ai_fill':
        $p = api_need_product($in);
        $raw = $in['fields'] ?? [];
        if (is_string($raw)) $raw = json_decode($raw, true);
        if (!is_array($raw) || !$raw) api_fail('Send the product content in "fields".');
        foreach (['price', 'sale_price', 'stock', 'sizes', 'colors'] as $no) if (isset($raw[$no])) api_fail('"' . $no . '" cannot be written by AI. Ask the owner, then use set_pricing / set_sizes_colors / set_stock.');
        $saw = !empty($in['saw_images']) && $p['images'];
        $clean = ai_sanitize($raw, 'all', $saw, $p['fabric']);
        // keep only what Claude actually sent (plus notes added by the safety filter)
        $keep = array_flip(array_keys($raw)); $keep['needs_confirmation'] = 1;
        if (isset($raw['fabric'])) $keep['fabric_confidence'] = 1;
        if (isset($raw['category'])) $keep['subcategory'] = 1;
        $clean = array_intersect_key($clean, $keep);
        $meta = ['model' => mb_substr((string)($in['model'] ?? 'Claude (Claude Desktop)'), 0, 80), 'provider' => 'claude_desktop', 'analyzed_images' => (bool)$saw, 'image_count' => $saw ? count($p['images']) : 0, 'scope' => 'claude_desktop'];
        $r = pe_ai_store_result((int)$p['id'], 'claude_desktop', $clean, $meta, array_map('strval', (array)($in['overwrite'] ?? [])), $aid);
        $lab = function ($k) { return PE_FIELD_LABELS[$k] ?? $k; };
        $conf = [];
        foreach ($r['conflicts'] as $k => $v) $conf[] = ['field' => $k, 'label' => $lab($k), 'owner_text' => $v];
        json_out(['ok' => true, 'applied' => array_map($lab, $r['applied']), 'kept_owner_text' => $conf,
            'safety_notes' => $clean['needs_confirmation'] ?? [], 'product' => api_product(pe_product((int)$p['id']))]);
    case 'ai_undo':
        $p = api_need_product($in);
        $keys = pe_ai_undo((int)$p['id']);
        json_out(['ok' => true, 'restored' => array_map(function ($k) { return PE_FIELD_LABELS[$k] ?? $k; }, $keys)]);
    case 'update_section':
        $p = api_need_product($in);
        $sec = (string)($in['section'] ?? '');
        if (!in_array($sec, ['basic', 'description', 'specs', 'seo', 'organization'], true)) api_fail('section must be one of: basic, description, specs, seo, organization.');
        $g = $in['values'] ?? []; if (is_string($g)) $g = json_decode($g, true);
        if (!is_array($g) || !$g) api_fail('Send the values to change in "values".');
        $changed = pe_section_save((int)$p['id'], $sec, api_section_input($p, $sec, $g), $aid);
        json_out(['ok' => true, 'changed' => array_map(function ($k) { return PE_FIELD_LABELS[$k] ?? $k; }, $changed), 'product' => api_product(pe_product((int)$p['id']))]);
    case 'set_pricing':
        $p = api_need_product($in);
        if (empty($in['owner_confirmed'])) api_fail('Prices must come from the store owner. Ask them, then call again with owner_confirmed = true.');
        pe_section_save((int)$p['id'], 'pricing', ['price' => $in['price'] ?? '', 'sale_price' => $in['sale_price'] ?? '', 'price_confirmed' => 1], $aid);
        json_out(['ok' => true, 'product' => api_product(pe_product((int)$p['id']))]);
    case 'set_sizes_colors':
        $p = api_need_product($in);
        if (empty($in['owner_confirmed'])) api_fail('Sizes and colours must come from the store owner. Ask them, then call again with owner_confirmed = true.');
        $existing = array_column($p['colors'], 'id', 'name');
        $ids = []; $names = []; $hex = [];
        foreach ((array)($in['colors'] ?? []) as $c) { $n = is_array($c) ? (string)($c['name'] ?? '') : (string)$c; $ids[] = $existing[$n] ?? ''; $names[] = $n; $hex[] = is_array($c) ? (string)($c['hex'] ?? '#A99B8C') : '#A99B8C'; }
        $sizes = is_array($in['sizes'] ?? null) ? implode(', ', $in['sizes']) : (string)($in['sizes'] ?? '');
        pe_variants_save((int)$p['id'], $sizes, $ids, $names, $hex, max(0, (int)($in['starting_stock'] ?? 0)), $aid);
        json_out(['ok' => true, 'product' => api_product(pe_product((int)$p['id']))]);
    case 'set_stock':
        $p = api_need_product($in);
        if (empty($in['owner_confirmed'])) api_fail('Stock quantities must come from the store owner. Ask them, then call again with owner_confirmed = true.');
        $form = ['inventory_confirmed' => 1, 'stock' => [], 'paused' => []];
        $map = []; foreach ((array)($in['stock'] ?? []) as $k => $v) { if (is_array($v)) $map[(string)($v['variant'] ?? $v['variant_id'] ?? '')] = (int)($v['stock'] ?? 0); else $map[(string)$k] = (int)$v; }
        $sizeById = array_column($p['sizes'], 'name', 'id'); $colorById = array_column($p['colors'], 'name', 'id');
        foreach ($p['variants'] as $v) {
            $label = trim(($colorById[$v['color_id']] ?? '') . ' / ' . ($sizeById[$v['size_id']] ?? ''), ' /') ?: 'Default';
            $val = $map[(string)$v['id']] ?? ($map[$label] ?? ($map[$sizeById[$v['size_id']] ?? '-'] ?? ($in['all_variants'] ?? null)));
            if ($val !== null && $val !== '') $form['stock'][$v['id']] = max(0, (int)$val);
            if (!$v['is_active']) $form['paused'][$v['id']] = 1;
        }
        pe_section_save((int)$p['id'], 'inventory', $form, $aid);
        json_out(['ok' => true, 'product' => api_product(pe_product((int)$p['id']))]);
    case 'publish':
        $p = api_need_product($in);
        $pub = !isset($in['publish']) || filter_var($in['publish'], FILTER_VALIDATE_BOOLEAN);
        if ($pub && empty($in['owner_confirmed'])) api_fail('Publishing makes the product visible to customers. Ask the owner, then call again with owner_confirmed = true.');
        pe_publish((int)$p['id'], $pub);
        json_out(['ok' => true, 'product' => api_product(pe_product((int)$p['id']))]);
    case 'orders':
        $w = []; $pr = [];
        if (($s = (string)($in['status'] ?? '')) !== '' && isset(ORDER_STATUSES[$s])) { $w[] = 'status = ?'; $pr[] = $s; }
        $lim = max(1, min(50, (int)($in['limit'] ?? 20)));
        json_out(['ok' => true, 'orders' => array_map(function ($o) { return ['number' => $o['order_number'], 'date' => $o['created_at'], 'status' => $o['status'], 'customer' => $o['customer_name'], 'phone' => $o['phone'], 'city' => $o['city'], 'total' => (float)$o['total'], 'payment' => $o['payment_method'], 'type' => $o['checkout_type']]; },
            q_all('SELECT * FROM orders ' . ($w ? 'WHERE ' . implode(' AND ', $w) : '') . " ORDER BY created_at DESC LIMIT $lim", $pr))]);
    case 'order':
        $o = q_one('SELECT * FROM orders WHERE order_number = ?', [strtoupper((string)($in['number'] ?? ''))]);
        if (!$o) api_fail('Order not found.', 404);
        json_out(['ok' => true, 'order' => ['number' => $o['order_number'], 'status' => $o['status'], 'date' => $o['created_at'], 'type' => $o['checkout_type'], 'customer' => $o['customer_name'], 'phone' => $o['phone'], 'email' => $o['email'], 'city' => $o['city'], 'address' => $o['address'], 'notes' => $o['notes'],
            'payment' => $o['payment_method'], 'payment_status' => $o['payment_status'], 'subtotal' => (float)$o['subtotal'], 'discount' => (float)$o['discount'], 'delivery' => (float)$o['shipping_fee'], 'total' => (float)$o['total'], 'tracking_number' => $o['tracking_number'],
            'items' => array_map(function ($i) { return ['product' => $i['product_name'], 'size' => $i['size_name'], 'colour' => $i['color_name'], 'qty' => (int)$i['quantity'], 'line_total' => (float)$i['line_total']]; }, q_all('SELECT * FROM order_items WHERE order_id = ?', [$o['id']])),
            'history' => q_all('SELECT to_status AS status, note, created_at FROM order_status_history WHERE order_id = ? ORDER BY id', [$o['id']]),
            'admin_url' => $base . 'admin.php?p=order&id=' . (int)$o['id']]]);
    case 'order_status':
        $o = q_one('SELECT id FROM orders WHERE order_number = ?', [strtoupper((string)($in['number'] ?? ''))]);
        if (!$o) api_fail('Order not found.', 404);
        if (empty($in['owner_confirmed'])) api_fail('Changing an order status affects the customer and stock. Ask the owner, then call again with owner_confirmed = true.');
        order_set_status((int)$o['id'], (string)($in['status'] ?? ''), $aid, mb_substr('Via Claude Desktop' . (($in['note'] ?? '') !== '' ? ': ' . $in['note'] : ''), 0, 500));
        json_out(['ok' => true, 'status' => q_val('SELECT status FROM orders WHERE id = ?', [$o['id']])]);
    }
    api_fail('Unknown action.', 400);
} catch (RuntimeException $e) {
    if (db()->inTransaction()) db()->rollBack();
    api_fail($e->getMessage());
} catch (Throwable $e) {
    if (db()->inTransaction()) db()->rollBack();
    error_log('[api] ' . $e->getMessage() . ' @ ' . $e->getFile() . ':' . $e->getLine());
    api_fail('Server error. Nothing was lost — please try again.', 500);
}
