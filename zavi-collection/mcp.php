<?php
// =====================================================================
//  mcp.php — ZAVI COLLECTION connector for Claude (Model Context Protocol)
//
//  Runs entirely on the website: nothing to install on your computer.
//  In Claude: Settings → Connectors → Add custom connector → paste the
//  connector URL from Admin → Settings → Claude (it contains a private key).
//
//  Transport: MCP Streamable HTTP (JSON responses), classic initialize
//  handshake (protocol 2024-11-05 … 2025-11-25). Newer clients that first
//  probe "server/discover" get "method not found" and fall back to it.
//
//  Claude looks at the product photos that are stored on the website,
//  writes the content and saves it. Prices, sizes, colours, stock,
//  publishing and order changes need owner_confirmed = true, and the
//  store's safety rules (app/store-api.php) apply to everything.
// =====================================================================
require __DIR__ . '/app/core.php';
require __DIR__ . '/live-edit.php';
require __DIR__ . '/app/store-api.php';

const MCP_VERSIONS = ['2025-11-25', '2025-06-18', '2025-03-26', '2024-11-05'];
header('X-Robots-Tag: noindex');
header('Cache-Control: no-store');

function mcp_http($code, $body = null) {
    http_response_code($code);
    if ($body !== null) { header('Content-Type: application/json'); echo json_encode($body, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE); }
    exit;
}

// ---------------------------------------------------------------- transport checks
$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
if ($method === 'OPTIONS') { header('Allow: POST, OPTIONS'); mcp_http(204); }
if ($method === 'GET' && !isset($_GET['key']) && empty($_SERVER['PATH_INFO'])) {
    header('Content-Type: text/plain; charset=utf-8');
    exit("ZAVI COLLECTION connector for Claude.\nAdd the connector URL from Admin → Settings → Claude in Claude → Settings → Connectors.\n");
}
if ($method !== 'POST') { header('Allow: POST, OPTIONS'); mcp_http(405, ['jsonrpc' => '2.0', 'error' => ['code' => -32000, 'message' => 'Use POST (MCP Streamable HTTP).'], 'id' => null]); }
if (cs_install_state() !== 'ok') mcp_http(503, ['jsonrpc' => '2.0', 'error' => ['code' => -32000, 'message' => 'The store is not installed yet.'], 'id' => null]);
$host = strtolower(preg_replace('/:\d+$/', '', $_SERVER['HTTP_HOST'] ?? ''));
if (!cs_is_https() && !in_array($host, ['localhost', '127.0.0.1', '::1'], true)) mcp_http(403, ['jsonrpc' => '2.0', 'error' => ['code' => -32000, 'message' => 'The connector only works over https://. Turn on SSL for your domain.'], 'id' => null]);

// key: ?key=…  or  mcp.php/<key>  or  Authorization: Bearer …
$key = (string)($_GET['key'] ?? '');
if ($key === '' && !empty($_SERVER['PATH_INFO'])) $key = trim($_SERVER['PATH_INFO'], '/');
if ($key === '') $key = preg_replace('/^Bearer\s+/i', '', (string)($_SERVER['HTTP_AUTHORIZATION'] ?? ($_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ?? '')));
try { $ADMIN = store_api_auth($key); }
catch (StoreApiError $e) { mcp_http($e->getCode() === 429 ? 429 : 401, ['jsonrpc' => '2.0', 'error' => ['code' => -32001, 'message' => $e->getMessage()], 'id' => null]); }

$raw = file_get_contents('php://input');
$msg = json_decode((string)$raw, true);
if (!is_array($msg)) mcp_http(400, ['jsonrpc' => '2.0', 'error' => ['code' => -32700, 'message' => 'Parse error'], 'id' => null]);

// ---------------------------------------------------------------- instructions & tools
const MCP_RULES = "ACCURACY RULES (the store enforces them too):
- Describe only what the title states or what you can plainly see in the photos. Never claim you saw photos you did not view.
- Never invent: exact fabric composition (\"100% cotton\"), measurements, stock, available sizes or colours, brand authenticity, country of origin, or any price. Never put a price or discount inside text.
- fabric: only when the owner's title or message names it (fabric_confidence = \"stated_in_title\"). If the photos only suggest a fabric, leave it out and add a note to needs_confirmation.
- care: only general advice for a fabric the owner confirmed. Embroidery/print/colour/design: only what is visible.
- You never write prices, sizes, colours or stock yourself. Ask the owner, then call set_pricing / set_sizes_colors / set_stock with owner_confirmed=true and exactly the owner's values.
- If unsure, leave it out and add a short note to needs_confirmation.
STYLE: polished British English for an international fashion brand in Pakistan (PKR). Confident, specific, no hype, no emojis.";
const MCP_KEYS = "write_product_content \"content\" keys (send only what you can fill accurately):
title (max 90 chars, keep the fabric/piece count the owner gave), slug, category + subcategory (exact names from list_categories), gender (women|men|unisex),
short_description (1-2 sentences), description (2-4 short paragraphs, blank line between), highlights / selling_points / features (lists of 3-6 short items), promo_text,
clothing_type, style, fabric, fabric_confidence, color_info, design_details, embroidery_print, occasion, season, fit, care,
seo_title (<=60 chars), meta_description (140-160 chars), keywords (list), image_alt (list, one per photo in order), tags (list), labels (suggest: New Arrival / Featured / Best Seller),
suggested_sizes (list), suggested_colors (list of {name, hex}) and price_min / price_max / price_note — shown to the owner as suggestions only,
needs_confirmation (list of notes for the owner), image_observations (1-2 sentences on what you saw).";

function mcp_instructions() {
    return "You manage the ZAVI COLLECTION online clothing store (" . store_base() . ") for its owner.

ADD OR COMPLETE A PRODUCT (no long prompt needed):
 1. Photos live on the website. If the owner says they added a product in the admin (Products -> Add New Product), find it with list_products(needs_content=true) or by name.
    If the owner gives a title and photo LINKS instead, call create_product_draft(title, photo_urls). Photos attached in this chat cannot be uploaded by you:
    ask the owner to add them in Admin -> Products -> Add New Product (title + photos -> Create manually), or to give direct image links.
 2. get_product_photos(product_id) and LOOK at every photo. Call list_categories once.
 3. write_product_content(product_id, content, saw_photos=true) with every field you can fill accurately. The store keeps any text the owner wrote unless you pass
    replace_owner_text with the owner's agreement, and tells you what it kept or removed.
 4. Show the owner a short summary and the store's notes, then ASK for price (and sale price), sizes, colours and stock (offer your size/colour ideas as suggestions).
 5. With the owner's answers: set_pricing, set_sizes_colors, set_stock (owner_confirmed=true). Share preview_url / editor_url.
 6. publish_product(owner_confirmed=true) only when the owner says so. Explain any publish_blockers.
Other: update_product_section for the owner's own wording, undo_ai_changes, list_orders / get_order / update_order_status (owner_confirmed=true only when asked).

" . MCP_RULES . "\n\n" . MCP_KEYS;
}

function mcp_tools() {
    $int = ['type' => 'integer']; $str = ['type' => 'string']; $bool = ['type' => 'boolean']; $num = ['type' => 'number'];
    $strs = ['type' => 'array', 'items' => $str];
    $pid = ['product_id' => $int + ['description' => 'Product id (from list_products or get_product).']];
    $conf = ['owner_confirmed' => $bool + ['description' => 'true only when the store owner gave or approved these exact values in this conversation.']];
    $t = function ($name, $desc, array $props = [], array $req = [], $readOnly = false, $title = '') {
        return ['name' => $name, 'title' => $title ?: ucfirst(str_replace('_', ' ', $name)), 'description' => $desc,
                'inputSchema' => ['type' => 'object', 'properties' => (object)$props, 'required' => $req],
                'annotations' => ['readOnlyHint' => $readOnly, 'destructiveHint' => false, 'openWorldHint' => false]];
    };
    return [
        $t('store_status', 'Check the connection to the ZAVI COLLECTION store: products, drafts, pending orders. Call first in a conversation.', [], [], true),
        $t('list_categories', 'The store categories. Use these exact names for category/subcategory.', [], [], true),
        $t('list_products', 'List products. Use needs_content=true to find drafts the owner created that still need their content written.',
            ['status' => $str + ['enum' => ['', 'draft', 'published']], 'search' => $str, 'needs_content' => $bool, 'page' => $int], [], true),
        $t('get_product', 'Full details of a product: content, photos, sizes/colours, stock per variant, prices, publish blockers and links.', $pid, ['product_id'], true),
        $t('get_product_photos', "Shows you the product's photos stored on the website (up to 6) so you can describe the garment accurately.", $pid, ['product_id'], true),
        $t('create_product_draft', 'Create a DRAFT product from a title, optionally with direct image links (photo_urls) that the website downloads. Not visible to customers until published.',
            ['title' => $str, 'photo_urls' => $strs + ['description' => 'Direct links to JPG/PNG/WebP photos, first = main photo.']], ['title']),
        $t('add_photos_from_links', 'Add photos to a product from direct image links (JPG/PNG/WebP, up to the upload limit).', $pid + ['urls' => $strs], ['product_id', 'urls']),
        $t('write_product_content', "Save the product content you wrote (see the content keys in the instructions). saw_photos: true only if you viewed this product's photos with get_product_photos. replace_owner_text: field keys the OWNER agreed you may overwrite (e.g. [\"name\"]). Prices, stock, sizes and colours are refused here.",
            $pid + ['content' => ['type' => 'object', 'description' => 'Product content keys -> values.'], 'saw_photos' => $bool, 'replace_owner_text' => $strs], ['product_id', 'content', 'saw_photos']),
        $t('update_product_section', "Change text exactly as the owner asks (it becomes the owner's text). section: basic {title, slug, sku, gender, clothing_type, style} | description {short_description, description, highlights, selling_points, features, promo_text} | specs {fabric, care, fit, specifications, color_info, design_details, embroidery_print, occasion, season} | seo {seo_title, meta_description, keywords} | organization {categories, tags, labels}. Only keys you send change.",
            $pid + ['section' => $str + ['enum' => ['basic', 'description', 'specs', 'seo', 'organization']], 'values' => ['type' => 'object']], ['product_id', 'section', 'values']),
        $t('set_pricing', 'Set the original price and optional sale price in PKR — only values the owner gave.', $pid + ['price' => $num, 'sale_price' => $num] + $conf, ['product_id', 'price', 'owner_confirmed']),
        $t('set_sizes_colors', 'Set the sizes and colours the owner confirmed; every size x colour becomes a variant. colors: [{"name":"Red","hex":"#C0392B"}] (empty = no colour choice).',
            $pid + ['sizes' => $strs, 'colors' => ['type' => 'array', 'items' => ['type' => 'object', 'properties' => (object)['name' => $str, 'hex' => $str]]], 'starting_stock' => $int] + $conf, ['product_id', 'sizes', 'colors', 'owner_confirmed']),
        $t('set_stock', 'Set stock the owner gave: stock {"Red / M": 5, "L": 3} (variant label or size) and/or all_variants (one number for every other variant). Marks inventory as confirmed.',
            $pid + ['stock' => ['type' => 'object'], 'all_variants' => $int] + $conf, ['product_id', 'owner_confirmed']),
        $t('publish_product', 'Publish (publish=true) or unpublish a product, only when the owner asks. The store refuses until prices and stock are confirmed and a photo exists.',
            $pid + ['publish' => $bool] + $conf, ['product_id', 'owner_confirmed']),
        $t('undo_ai_changes', 'Undo the most recent AI content write on this product.', $pid, ['product_id']),
        $t('set_photo_order', 'Reorder photos; the first image id becomes the main photo (ids from get_product).', $pid + ['image_ids' => ['type' => 'array', 'items' => $int]], ['product_id', 'image_ids']),
        $t('list_orders', 'Recent orders, optionally filtered by status.', ['status' => $str + ['enum' => array_merge([''], array_keys(ORDER_STATUSES))], 'limit' => $int], [], true),
        $t('get_order', 'One order with items, customer details, totals and status history.', ['order_number' => $str], ['order_number'], true),
        $t('update_order_status', 'Change an order status when the owner asks (cancel/return restores stock; customers with an email are notified).',
            ['order_number' => $str, 'status' => $str + ['enum' => array_keys(ORDER_STATUSES)], 'note' => $str] + $conf, ['order_number', 'status', 'owner_confirmed']),
        $t('get_writing_guide', 'The accuracy rules and the content keys for write_product_content.', [], [], true),
    ];
}

/** Runs a tool and returns MCP content blocks. */
function mcp_call_tool($name, array $a, array $admin) {
    $txt = function ($data) { return ['type' => 'text', 'text' => json_encode($data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT)]; };
    $pid = (int)($a['product_id'] ?? 0);
    switch ($name) {
        case 'store_status': return [$txt(store_api_call('status', [], $admin))];
        case 'list_categories': return [$txt(store_api_call('categories', [], $admin))];
        case 'list_products': return [$txt(store_api_call('products', ['status' => $a['status'] ?? '', 'q' => $a['search'] ?? '', 'needs_content' => !empty($a['needs_content']), 'page' => $a['page'] ?? 1], $admin))];
        case 'get_product': return [$txt(store_api_call('product', ['id' => $pid], $admin))];
        case 'get_product_photos':
            $p = pe_product($pid);
            if (!$p) api_fail('Product not found. Use list_products.');
            if (!$p['images']) return [$txt(['ok' => true, 'product_id' => $pid, 'photos' => 0, 'note' => 'This product has no photos yet. Ask the owner to add them in the admin (Product Images section) or give image links for add_photos_from_links.'])];
            $imgs = ai_load_images(array_column($p['images'], 'path'), 6);
            $out = [$txt(['ok' => true, 'product_id' => $pid, 'title' => $p['name'], 'photos' => count($imgs), 'image_ids_in_order' => array_map('intval', array_column($p['images'], 'id')),
                          'next' => 'Describe only what you see. Then write_product_content(product_id, content, saw_photos=true).'])];
            foreach ($imgs as $img) $out[] = ['type' => 'image', 'data' => $img[1], 'mimeType' => $img[0]];
            return $out;
        case 'create_product_draft':
            $d = store_api_call('draft_create', ['title' => $a['title'] ?? ''], $admin);
            $res = ['ok' => true, 'product_id' => $d['id'], 'editor_url' => $d['editor_url']];
            if (!empty($a['photo_urls'])) $res['photos'] = store_api_call('image_from_url', ['id' => $d['id'], 'urls' => (array)$a['photo_urls']], $admin);
            $res['next'] = !empty($res['photos']['added']) ? 'Call get_product_photos and look at the photos.' : 'No photos yet: ask the owner to add photos in the admin editor or give direct image links.';
            return [$txt($res)];
        case 'add_photos_from_links': return [$txt(store_api_call('image_from_url', ['id' => $pid, 'urls' => (array)($a['urls'] ?? [])], $admin))];
        case 'write_product_content':
            $r = store_api_call('ai_fill', ['id' => $pid, 'fields' => (array)($a['content'] ?? []), 'saw_images' => !empty($a['saw_photos']), 'overwrite' => (array)($a['replace_owner_text'] ?? []), 'model' => 'Claude (connector)'], $admin);
            $p = $r['product'];
            return [$txt(['ok' => true, 'saved_fields' => $r['applied'], 'kept_owner_text' => $r['kept_owner_text'], 'safety_notes' => $r['safety_notes'],
                'still_needed_from_owner' => $p['publish_blockers'], 'suggestions_shown_to_owner' => $p['ai_suggestions'], 'preview_url' => $p['preview_url'], 'editor_url' => $p['editor_url'],
                'next' => 'Summarise for the owner, mention kept_owner_text if any, and ask for price, sizes, colours and stock.'])];
        case 'update_product_section': return [$txt(store_api_call('update_section', ['id' => $pid, 'section' => $a['section'] ?? '', 'values' => (array)($a['values'] ?? [])], $admin))];
        case 'set_pricing': return [$txt(store_api_call('set_pricing', ['id' => $pid, 'price' => $a['price'] ?? '', 'sale_price' => !empty($a['sale_price']) ? $a['sale_price'] : '', 'owner_confirmed' => !empty($a['owner_confirmed'])], $admin))];
        case 'set_sizes_colors': return [$txt(store_api_call('set_sizes_colors', ['id' => $pid, 'sizes' => (array)($a['sizes'] ?? []), 'colors' => (array)($a['colors'] ?? []), 'starting_stock' => (int)($a['starting_stock'] ?? 0), 'owner_confirmed' => !empty($a['owner_confirmed'])], $admin))];
        case 'set_stock': return [$txt(store_api_call('set_stock', ['id' => $pid, 'stock' => (array)($a['stock'] ?? []), 'all_variants' => $a['all_variants'] ?? null, 'owner_confirmed' => !empty($a['owner_confirmed'])], $admin))];
        case 'publish_product': return [$txt(store_api_call('publish', ['id' => $pid, 'publish' => !isset($a['publish']) || $a['publish'], 'owner_confirmed' => !empty($a['owner_confirmed'])], $admin))];
        case 'undo_ai_changes': return [$txt(store_api_call('ai_undo', ['id' => $pid], $admin))];
        case 'set_photo_order': return [$txt(store_api_call('images_order', ['id' => $pid, 'order' => (array)($a['image_ids'] ?? [])], $admin))];
        case 'list_orders': return [$txt(store_api_call('orders', ['status' => $a['status'] ?? '', 'limit' => $a['limit'] ?? 20], $admin))];
        case 'get_order': return [$txt(store_api_call('order', ['number' => $a['order_number'] ?? ''], $admin))];
        case 'update_order_status': return [$txt(store_api_call('order_status', ['number' => $a['order_number'] ?? '', 'status' => $a['status'] ?? '', 'note' => $a['note'] ?? '', 'owner_confirmed' => !empty($a['owner_confirmed'])], $admin))];
        case 'get_writing_guide': return [$txt(['ok' => true, 'rules' => MCP_RULES, 'content_keys' => MCP_KEYS])];
    }
    throw new InvalidArgumentException('Unknown tool: ' . $name);
}

// ---------------------------------------------------------------- JSON-RPC dispatch
function mcp_handle(array $m, array $admin) {
    $isReq = array_key_exists('id', $m) && isset($m['method']);
    $id = $m['id'] ?? null;
    $err = function ($code, $message) use ($id) { return ['jsonrpc' => '2.0', 'id' => $id, 'error' => ['code' => $code, 'message' => $message]]; };
    if (($m['jsonrpc'] ?? '') !== '2.0' || !isset($m['method'])) return $isReq ? $err(-32600, 'Invalid request') : null;
    if (!$isReq) return null; // notifications (initialized, cancelled, …) need no answer
    $p = is_array($m['params'] ?? null) ? $m['params'] : [];
    switch ($m['method']) {
        case 'initialize':
            $req = (string)($p['protocolVersion'] ?? '');
            return ['jsonrpc' => '2.0', 'id' => $id, 'result' => [
                'protocolVersion' => in_array($req, MCP_VERSIONS, true) ? $req : MCP_VERSIONS[0],
                'capabilities' => ['tools' => ['listChanged' => false]],
                'serverInfo' => ['name' => 'zavi-collection', 'title' => setting('store_name', CS_BRAND) . ' store', 'version' => CS_VERSION],
                'instructions' => mcp_instructions()]];
        case 'ping': return ['jsonrpc' => '2.0', 'id' => $id, 'result' => (object)[]];
        case 'tools/list': return ['jsonrpc' => '2.0', 'id' => $id, 'result' => ['tools' => mcp_tools()]];
        case 'resources/list': return ['jsonrpc' => '2.0', 'id' => $id, 'result' => ['resources' => []]];
        case 'resources/templates/list': return ['jsonrpc' => '2.0', 'id' => $id, 'result' => ['resourceTemplates' => []]];
        case 'prompts/list': return ['jsonrpc' => '2.0', 'id' => $id, 'result' => ['prompts' => []]];
        case 'logging/setLevel': return ['jsonrpc' => '2.0', 'id' => $id, 'result' => (object)[]];
        case 'tools/call':
            $name = (string)($p['name'] ?? '');
            if (!in_array($name, array_column(mcp_tools(), 'name'), true)) return $err(-32602, 'Unknown tool: ' . $name);
            try {
                $content = mcp_call_tool($name, is_array($p['arguments'] ?? null) ? $p['arguments'] : [], $admin);
                return ['jsonrpc' => '2.0', 'id' => $id, 'result' => ['content' => $content, 'isError' => false]];
            } catch (RuntimeException $e) {
                if (db()->inTransaction()) db()->rollBack();
                return ['jsonrpc' => '2.0', 'id' => $id, 'result' => ['content' => [['type' => 'text', 'text' => json_encode(['ok' => false, 'error' => $e->getMessage()], JSON_UNESCAPED_UNICODE)]], 'isError' => true]];
            } catch (Throwable $e) {
                if (db()->inTransaction()) db()->rollBack();
                error_log('[mcp] ' . $name . ': ' . $e->getMessage() . ' @ ' . $e->getFile() . ':' . $e->getLine());
                return ['jsonrpc' => '2.0', 'id' => $id, 'result' => ['content' => [['type' => 'text', 'text' => '{"ok":false,"error":"Server error — nothing was lost, please try again."}']], 'isError' => true]];
            }
    }
    return $err(-32601, 'Method not found: ' . $m['method']); // includes server/discover → client falls back to initialize
}

$batch = array_keys($msg) === range(0, count($msg) - 1);
$out = [];
foreach ($batch ? $msg : [$msg] as $m) { $r = is_array($m) ? mcp_handle($m, $ADMIN) : ['jsonrpc' => '2.0', 'id' => null, 'error' => ['code' => -32600, 'message' => 'Invalid request']]; if ($r !== null) $out[] = $r; }
if (!$out) mcp_http(202);
mcp_http(200, $batch ? $out : $out[0]);
