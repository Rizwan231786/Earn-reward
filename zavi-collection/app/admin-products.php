<?php
// =====================================================================
//  app/admin-products.php — product creation workflow for admin.php
//
//  TITLE + IMAGES → AI GENERATE → AUTO-FILLED SECTIONS → REVIEW → PUBLISH
//
//  - "Add New Product" asks only for a title and photos. A draft is
//    created straight away and the photos are stored against it, so
//    nothing is lost if the AI call fails.
//  - The editor shows 10 independent sections. Each saves on its own.
//  - AI output is applied only to empty fields or fields the AI wrote
//    earlier and the admin has not edited. Anything the admin wrote is
//    replaced only after the admin ticks it in a confirmation dialog.
//    Every AI change is snapshotted for "Undo AI changes".
//  - Prices, stock, sizes and colours are never set by the AI.
//    Publishing requires confirmed prices, confirmed inventory and a photo.
// =====================================================================
if (!defined('CS_CORE')) exit;

const PE_SECTIONS = ['basic' => 'Basic Information', 'description' => 'Product Description', 'pricing' => 'Pricing', 'images' => 'Product Images',
    'variants' => 'Colors & Sizes', 'inventory' => 'Inventory', 'specs' => 'Product Specifications', 'seo' => 'SEO Settings',
    'organization' => 'Product Organization', 'publishing' => 'Publishing Settings'];
const PE_ATTRS = ['clothing_type', 'style', 'highlights', 'selling_points', 'features', 'promo_text', 'color_info', 'design_details', 'embroidery_print', 'occasion', 'season'];
const PE_LIST_ATTRS = ['highlights', 'selling_points', 'features'];
/** field key => section. "a.*" keys live in products.attributes (JSON). */
const PE_FIELDS = [
    'name' => 'basic', 'slug' => 'basic', 'sku' => 'basic', 'gender' => 'basic', 'a.clothing_type' => 'basic', 'a.style' => 'basic',
    'short_description' => 'description', 'description' => 'description', 'a.highlights' => 'description', 'a.selling_points' => 'description', 'a.features' => 'description', 'a.promo_text' => 'description',
    'fabric' => 'specs', 'care' => 'specs', 'fit' => 'specs', 'specifications' => 'specs', 'a.color_info' => 'specs', 'a.design_details' => 'specs', 'a.embroidery_print' => 'specs', 'a.occasion' => 'specs', 'a.season' => 'specs',
    'meta_title' => 'seo', 'meta_description' => 'seo', 'meta_keywords' => 'seo', 'image_alt' => 'seo',
    'categories' => 'organization', 'tags' => 'organization',
];
const PE_FIELD_LABELS = ['name' => 'Title', 'slug' => 'URL handle', 'gender' => 'Department', 'a.clothing_type' => 'Clothing type', 'a.style' => 'Style', 'short_description' => 'Short description',
    'description' => 'Detailed description', 'a.highlights' => 'Highlights', 'a.selling_points' => 'Key selling points', 'a.features' => 'Features', 'a.promo_text' => 'Promotional text',
    'fabric' => 'Fabric / material', 'care' => 'Care instructions', 'fit' => 'Fit', 'a.color_info' => 'Colour information', 'a.design_details' => 'Design details', 'a.embroidery_print' => 'Embroidery / print',
    'a.occasion' => 'Occasion', 'a.season' => 'Season', 'meta_title' => 'SEO title', 'meta_description' => 'Meta description', 'meta_keywords' => 'Keywords', 'image_alt' => 'Image alt text',
    'categories' => 'Categories', 'tags' => 'Collection tags', 'specifications' => 'Specifications'];

// ---------------------------------------------------------------- read
function pe_product($id) {
    $p = product_full((int)$id, false);
    if (!$p) return null;
    $p['attrs'] = json_decode((string)$p['attributes'], true) ?: [];
    $p['ai_owned'] = json_decode((string)$p['ai_fields'], true) ?: [];
    $p['ai'] = json_decode((string)$p['ai_suggestions'], true) ?: [];
    $p['category_ids'] = array_map('intval', array_column($p['categories'], 'id'));
    return $p;
}
/** Current value of a field as a comparable scalar/array. */
function pe_value(array $p, $key) {
    if (strpos($key, 'a.') === 0) { $k = substr($key, 2); $v = $p['attrs'][$k] ?? (in_array($k, PE_LIST_ATTRS, true) ? [] : ''); return $v; }
    if ($key === 'categories') return $p['category_ids'];
    if ($key === 'image_alt') { $o = []; foreach ($p['images'] as $i) $o[(int)$i['id']] = (string)$i['alt']; return $o; }
    return (string)($p[$key] ?? '');
}
function pe_is_empty($v) { return is_array($v) ? !array_filter($v, function ($x) { return trim((string)$x) !== ''; }) : trim((string)$v) === ''; }
function pe_same($a, $b) {
    if (is_array($a) || is_array($b)) { $a = (array)$a; $b = (array)$b; return json_encode(array_values(array_map('strval', $a))) === json_encode(array_values(array_map('strval', $b))) && array_keys($a) == array_keys($b); }
    return trim(str_replace("\r", '', (string)$a)) === trim(str_replace("\r", '', (string)$b));
}
function pe_lines($text, $max = 10, $len = 200) {
    $o = [];
    foreach (preg_split('/\r?\n/', (string)$text) as $l) { $l = mb_substr(trim(ltrim(trim($l), "-•* ")), 0, $len); if ($l !== '' && !in_array($l, $o, true)) $o[] = $l; }
    return array_slice($o, 0, $max);
}
function pe_csv($text, $max = 20, $len = 60) {
    $o = [];
    foreach (preg_split('/[,\n]/', (string)$text) as $l) { $l = mb_substr(trim($l), 0, $len); if ($l !== '' && !in_array(mb_strtolower($l), array_map('mb_strtolower', $o), true)) $o[] = $l; }
    return array_slice($o, 0, $max);
}

// ---------------------------------------------------------------- write helpers
/** Writes field values. $values: key => value. Returns the list of keys whose value actually changed. */
function pe_write($id, array $p, array $values) {
    $cols = []; $attrs = $p['attrs']; $attrsChanged = false; $changed = [];
    foreach ($values as $key => $val) {
        if (pe_same(pe_value($p, $key), $val)) continue;
        $changed[] = $key;
        if (strpos($key, 'a.') === 0) { $attrs[substr($key, 2)] = $val; $attrsChanged = true; }
        elseif ($key === 'categories') {
            q('DELETE FROM product_categories WHERE product_id = ?', [$id]);
            foreach (array_unique(array_map('intval', (array)$val)) as $cid) if ($cid > 0) q('INSERT IGNORE INTO product_categories (product_id, category_id) SELECT ?, id FROM categories WHERE id = ?', [$id, $cid]);
        } elseif ($key === 'image_alt') {
            foreach ((array)$val as $iid => $alt) q('UPDATE product_images SET alt = ? WHERE id = ? AND product_id = ?', [mb_substr((string)$alt, 0, 200) ?: null, (int)$iid, $id]);
        } else $cols[$key] = $val;
    }
    if ($attrsChanged) $cols['attributes'] = json_encode($attrs, JSON_UNESCAPED_UNICODE);
    if ($cols) {
        $set = implode(', ', array_map(function ($c) { return "`$c` = ?"; }, array_keys($cols)));
        q("UPDATE products SET $set WHERE id = ?", array_merge(array_map(function ($v) { return $v === '' ? null : $v; }, array_values($cols)), [$id]));
    }
    return $changed;
}
function pe_set_ai_owned($id, array $owned) { q('UPDATE products SET ai_fields = ? WHERE id = ?', [json_encode(array_values(array_unique($owned))), (int)$id]); }

// ---------------------------------------------------------------- create draft
function pe_draft_create($title, $adminId, $brief = '') {
    $title = mb_substr(trim(preg_replace('/\s+/', ' ', (string)$title)), 0, 180);
    if (mb_strlen($title) < 3) throw new RuntimeException('Please enter a product title (at least 3 characters).');
    $brief = mb_substr(trim((string)$brief), 0, 2000);
    do { $sku = 'ZC-' . strtoupper(substr(bin2hex(random_bytes(3)), 0, 5)); } while (q_val('SELECT id FROM products WHERE sku = ?', [$sku]));
    q('INSERT INTO products (name, slug, sku, gender, price, is_published, is_new, ai_brief) VALUES (?,?,?,?,NULL,0,1,?)', [$title, unique_slug('products', $title), $sku, 'unisex', $brief !== '' ? $brief : null]);
    $id = (int)db()->lastInsertId();
    sync_variants($id, $adminId);
    return $id;
}

// ---------------------------------------------------------------- images
function pe_images_json($id) {
    return array_map(function ($i) { return ['id' => (int)$i['id'], 'url' => img_url($i['path'], 'sm'), 'full' => asset($i['path']), 'alt' => (string)$i['alt'], 'primary' => (bool)$i['is_primary'], 'color_id' => $i['color_id'] ? (int)$i['color_id'] : null]; },
        q_all('SELECT * FROM product_images WHERE product_id = ? ORDER BY is_primary DESC, sort_order, id', [(int)$id]));
}
function pe_image_upload($id, array $file, $replaceId = 0, $serverFile = false) {
    $p = q_one('SELECT id, name FROM products WHERE id = ?', [(int)$id]);
    if (!$p) throw new RuntimeException('Product not found.');
    $path = upload_image($file, 'products', $serverFile);
    if ($replaceId) {
        $old = q_one('SELECT * FROM product_images WHERE id = ? AND product_id = ?', [(int)$replaceId, $id]);
        if (!$old) { delete_upload($path); throw new RuntimeException('Image not found.'); }
        q('UPDATE product_images SET path = ? WHERE id = ?', [$path, $old['id']]);
        if (!q_val('SELECT id FROM product_images WHERE path = ?', [$old['path']])) delete_upload($old['path']);
        return (int)$old['id'];
    }
    $sort = (int)q_val('SELECT COALESCE(MAX(sort_order), -1) + 1 FROM product_images WHERE product_id = ?', [$id]);
    $isFirst = !q_val('SELECT id FROM product_images WHERE product_id = ?', [$id]);
    q('INSERT INTO product_images (product_id, path, alt, is_primary, sort_order) VALUES (?,?,?,?,?)', [$id, $path, null, (int)$isFirst, $sort]);
    return (int)db()->lastInsertId();
}
function pe_image_delete($id, $imgId) {
    $img = q_one('SELECT * FROM product_images WHERE id = ? AND product_id = ?', [(int)$imgId, (int)$id]);
    if (!$img) throw new RuntimeException('Image not found.');
    q('DELETE FROM product_images WHERE id = ?', [$img['id']]);
    if (!q_val('SELECT id FROM product_images WHERE path = ?', [$img['path']])) delete_upload($img['path']);
    if ($img['is_primary']) q('UPDATE product_images SET is_primary = 1 WHERE product_id = ? ORDER BY sort_order, id LIMIT 1', [$id]);
}
/** Saves order (list of ids, first = main), colour links and alt texts. */
function pe_images_save($id, array $order, array $alts, array $colors) {
    $mine = array_map('intval', q('SELECT id FROM product_images WHERE product_id = ?', [$id])->fetchAll(PDO::FETCH_COLUMN));
    $order = array_values(array_intersect(array_map('intval', $order), $mine));
    foreach (array_diff($mine, $order) as $left) $order[] = $left;
    $colorIds = array_map('intval', q('SELECT id FROM product_colors WHERE product_id = ?', [$id])->fetchAll(PDO::FETCH_COLUMN));
    foreach ($order as $pos => $iid) {
        $c = (int)($colors[$iid] ?? 0);
        q('UPDATE product_images SET sort_order = ?, is_primary = ?, color_id = ? WHERE id = ?', [$pos, (int)($pos === 0), in_array($c, $colorIds, true) ? $c : null, $iid]);
    }
    $p = pe_product($id);
    $altVals = [];
    foreach ($order as $iid) if (array_key_exists($iid, $alts)) $altVals[$iid] = mb_substr(trim((string)$alts[$iid]), 0, 200); else $altVals[$iid] = (string)(pe_value($p, 'image_alt')[$iid] ?? '');
    return pe_write($id, $p, ['image_alt' => $altVals]) ? ['image_alt'] : [];
}

// ---------------------------------------------------------------- variants & inventory
function pe_variants_save($id, $sizesText, array $colorIds, array $colorNames, array $colorHex, $defaultStock, $adminId) {
    $sizes = [];
    foreach (preg_split('/[,\n]/', (string)$sizesText) as $s) { $s = mb_substr(trim($s), 0, 30); if ($s !== '' && !in_array(mb_strtolower($s), array_map('mb_strtolower', $sizes), true)) $sizes[] = $s; }
    $existing = q_all('SELECT id, name FROM product_sizes WHERE product_id = ?', [$id]);
    $lower = array_map('mb_strtolower', $sizes);
    foreach ($existing as $ex) { $pos = array_search(mb_strtolower($ex['name']), $lower, true); if ($pos === false) q('DELETE FROM product_sizes WHERE id = ?', [$ex['id']]); else q('UPDATE product_sizes SET sort_order = ?, name = ? WHERE id = ?', [$pos, $sizes[$pos], $ex['id']]); }
    $have = array_map('mb_strtolower', array_column($existing, 'name'));
    foreach ($sizes as $pos => $s) if (!in_array(mb_strtolower($s), $have, true)) q('INSERT INTO product_sizes (product_id, name, sort_order) VALUES (?,?,?)', [$id, $s, $pos]);
    $keep = []; $seen = [];
    foreach ($colorNames as $i => $cn) {
        $cn = mb_substr(trim((string)$cn), 0, 50); if ($cn === '' || isset($seen[mb_strtolower($cn)])) continue;
        $seen[mb_strtolower($cn)] = 1;
        $hex = preg_match('/^#[0-9a-fA-F]{6}$/', (string)($colorHex[$i] ?? '')) ? strtoupper($colorHex[$i]) : '#000000';
        $cid = (int)($colorIds[$i] ?? 0);
        if ($cid && q_val('SELECT id FROM product_colors WHERE id = ? AND product_id = ?', [$cid, $id])) { q('UPDATE product_colors SET name = ?, hex = ?, sort_order = ? WHERE id = ?', ['__tmp' . $cid, $hex, $i, $cid]); $keep[$cid] = $cn; }
        else { q('INSERT INTO product_colors (product_id, name, hex, sort_order) VALUES (?,?,?,?)', [$id, '__new' . $i . bin2hex(random_bytes(3)), $hex, $i]); $keep[(int)db()->lastInsertId()] = $cn; }
    }
    q('DELETE FROM product_colors WHERE product_id = ?' . ($keep ? ' AND id NOT IN (' . in_placeholders(array_keys($keep)) . ')' : ''), array_merge([$id], array_keys($keep)));
    foreach ($keep as $cid => $cn) q('UPDATE product_colors SET name = ? WHERE id = ?', [$cn, $cid]);
    $before = array_map('intval', q('SELECT id FROM product_variants WHERE product_id = ?', [$id])->fetchAll(PDO::FETCH_COLUMN));
    sync_variants($id, $adminId);
    $new = array_diff(array_map('intval', q('SELECT id FROM product_variants WHERE product_id = ?', [$id])->fetchAll(PDO::FETCH_COLUMN)), $before);
    if ($new) {
        if ($defaultStock > 0) foreach ($new as $vid) pe_set_stock($vid, $defaultStock, $adminId, 'Initial stock');
        q('UPDATE products SET inventory_confirmed = 0 WHERE id = ?', [$id]); // new combinations need their stock confirmed
    }
}
function pe_set_stock($vid, $stock, $adminId, $note = '') {
    $v = q_one('SELECT id, product_id, stock FROM product_variants WHERE id = ?', [$vid]);
    if (!$v || (int)$v['stock'] === (int)$stock) return;
    q('UPDATE product_variants SET stock = ? WHERE id = ?', [(int)$stock, $vid]);
    q("INSERT INTO inventory (variant_id, product_id, change_qty, stock_after, reason, admin_id, note) VALUES (?,?,?,?, 'adjustment', ?, ?)", [$vid, $v['product_id'], (int)$stock - (int)$v['stock'], (int)$stock, $adminId, $note ?: null]);
}

// ---------------------------------------------------------------- section save
/** Saves one section. $in is the posted form. Returns the list of changed field keys. */
function pe_section_save($id, $section, array $in, $adminId) {
    $p = pe_product($id);
    if (!$p) throw new RuntimeException('Product not found.');
    $str = function ($k, $max) use ($in) { return mb_substr(trim(str_replace("\r", '', (string)($in[$k] ?? ''))), 0, $max); };
    $changed = []; $vals = [];
    switch ($section) {
        case 'basic':
            $name = $str('name', 180);
            if (mb_strlen($name) < 2) throw new RuntimeException('Please enter a product title.');
            $sku = strtoupper(preg_replace('/[^A-Za-z0-9-]/', '', $str('sku', 64)));
            if ($sku === '') $sku = $p['sku'];
            if (q_val('SELECT id FROM products WHERE sku = ? AND id <> ?', [$sku, $id])) throw new RuntimeException("The SKU $sku is already used by another product.");
            $slugIn = $str('slug', 200);
            $vals = ['name' => $name, 'slug' => unique_slug('products', $slugIn !== '' ? $slugIn : $name, $id), 'sku' => $sku,
                     'gender' => in_array($in['gender'] ?? '', ['women', 'men', 'unisex'], true) ? $in['gender'] : 'unisex',
                     'a.clothing_type' => $str('clothing_type', 80), 'a.style' => $str('style', 120)];
            break;
        case 'description':
            $vals = ['short_description' => $str('short_description', 400), 'description' => $str('description', 8000), 'a.promo_text' => $str('promo_text', 300),
                     'a.highlights' => pe_lines($in['highlights'] ?? '', 8, 160), 'a.selling_points' => pe_lines($in['selling_points'] ?? '', 8, 160), 'a.features' => pe_lines($in['features'] ?? '', 10, 160)];
            break;
        case 'specs':
            $vals = ['fabric' => $str('fabric', 400), 'care' => $str('care', 400), 'fit' => $str('fit', 200), 'specifications' => $str('specifications', 3000)];
            foreach (['color_info' => 200, 'design_details' => 400, 'embroidery_print' => 400, 'occasion' => 120, 'season' => 60] as $k => $m) $vals['a.' . $k] = $str($k, $m);
            break;
        case 'seo':
            $vals = ['meta_title' => $str('meta_title', 180), 'meta_description' => $str('meta_description', 300), 'meta_keywords' => implode(', ', pe_csv($in['meta_keywords'] ?? '', 20, 60))];
            break;
        case 'organization':
            $vals = ['categories' => array_values(array_unique(array_filter(array_map('intval', (array)($in['categories'] ?? []))))), 'tags' => implode(', ', pe_csv($in['tags'] ?? '', 12, 60))];
            q('UPDATE products SET is_new = ?, is_featured = ?, is_bestseller = ? WHERE id = ?', [!empty($in['is_new']) ? 1 : 0, !empty($in['is_featured']) ? 1 : 0, !empty($in['is_bestseller']) ? 1 : 0, $id]);
            break;
        case 'pricing':
            $price = trim((string)($in['price'] ?? '')) === '' ? null : (float)$in['price'];
            $sale = trim((string)($in['sale_price'] ?? '')) === '' ? null : (float)$in['sale_price'];
            if ($price !== null && $price <= 0) throw new RuntimeException('The original price must be greater than zero.');
            if ($sale !== null && ($price === null || $sale <= 0 || $sale >= $price)) throw new RuntimeException('The sale price must be lower than the original price (or leave it empty).');
            if ($price === null && $p['is_published']) throw new RuntimeException('A published product needs a price. Unpublish it first if you want to clear the price.');
            $confirmed = !empty($in['price_confirmed']) && $price !== null ? 1 : 0;
            if ($p['is_published'] && !$confirmed) throw new RuntimeException('A published product must keep confirmed prices. Tick "I confirm these prices", or unpublish it first.');
            q('UPDATE products SET price = ?, sale_price = ?, price_confirmed = ? WHERE id = ?', [$price, $sale, $confirmed, $id]);
            return ['price'];
        case 'images':
            $order = array_filter(array_map('intval', explode(',', (string)($in['order'] ?? ''))));
            return pe_images_save($id, $order, (array)($in['alt'] ?? []), (array)($in['img_color'] ?? []));
        case 'variants':
            pe_variants_save($id, (string)($in['sizes'] ?? ''), (array)($in['color_id'] ?? []), (array)($in['color_name'] ?? []), (array)($in['color_hex'] ?? []), max(0, (int)($in['default_stock'] ?? 0)), $adminId);
            return ['variants'];
        case 'inventory':
            foreach (q_all('SELECT id FROM product_variants WHERE product_id = ?', [$id]) as $v) {
                $vid = (int)$v['id'];
                if (isset($in['stock'][$vid]) && $in['stock'][$vid] !== '') pe_set_stock($vid, max(0, min(100000, (int)$in['stock'][$vid])), $adminId, 'Product editor');
                if (isset($in['threshold'][$vid]) && $in['threshold'][$vid] !== '') q('UPDATE product_variants SET low_stock_threshold = ? WHERE id = ?', [max(0, (int)$in['threshold'][$vid]), $vid]);
                q('UPDATE product_variants SET is_active = ? WHERE id = ?', [empty($in['paused'][$vid]) ? 1 : 0, $vid]);
            }
            $conf = !empty($in['inventory_confirmed']) ? 1 : 0;
            if ($p['is_published'] && !$conf) throw new RuntimeException('A published product must keep confirmed inventory. Tick "I confirm the stock", or unpublish it first.');
            q('UPDATE products SET inventory_confirmed = ? WHERE id = ?', [$conf, $id]);
            return ['inventory'];
        default:
            throw new RuntimeException('Unknown section.');
    }
    $changed = pe_write($id, $p, $vals);
    // Fields the admin changed are now the admin's: AI will never overwrite them without asking.
    if ($changed) pe_set_ai_owned($id, array_diff($p['ai_owned'], $changed));
    return $changed;
}

// ---------------------------------------------------------------- AI
/** Maps sanitised AI output to editor field values. */
function pe_ai_map(array $f, array $p) {
    $m = [];
    $set = function ($k, $v) use (&$m) { if (!pe_is_empty($v)) $m[$k] = $v; };
    if (isset($f['title'])) $set('name', $f['title']);
    if (isset($f['slug']) && !$p['is_published']) $set('slug', $f['slug']); // never change the URL of a live product
    if (!empty($f['gender'])) $set('gender', $f['gender']);
    foreach (['short_description', 'description', 'fabric', 'care', 'fit', 'meta_description'] as $k) if (isset($f[$k])) $set($k, $f[$k]);
    if (isset($f['seo_title'])) $set('meta_title', $f['seo_title']);
    if (isset($f['keywords'])) $set('meta_keywords', implode(', ', $f['keywords']));
    if (isset($f['tags'])) $set('tags', implode(', ', $f['tags']));
    foreach (PE_ATTRS as $a) if (isset($f[$a])) $set('a.' . $a, $f[$a]);
    if (isset($f['category']) || isset($f['subcategory'])) {
        $ids = [];
        foreach ([$f['category'] ?? '', $f['subcategory'] ?? ''] as $cn) if ($cn !== '' && ($cid = q_val('SELECT id FROM categories WHERE LOWER(name) = LOWER(?) LIMIT 1', [$cn]))) $ids[] = (int)$cid;
        if (!empty($f['gender']) && in_array($f['gender'], ['women', 'men'], true) && ($cid = q_val('SELECT id FROM categories WHERE slug = ?', [$f['gender']]))) $ids[] = (int)$cid;
        if ($ids) $m['categories'] = array_values(array_unique($ids));
    }
    if (!empty($f['image_alt'])) {
        $alts = pe_value($p, 'image_alt'); $i = 0; $new = [];
        foreach ($alts as $iid => $cur) { $new[$iid] = $f['image_alt'][$i] ?? $cur; $i++; }
        if ($new) $m['image_alt'] = $new;
    }
    return $m;
}
/** A field may be filled by AI without asking when it is empty or still holds earlier AI text. */
function pe_ai_conflicts(array $p, array $mapped) {
    $c = [];
    foreach ($mapped as $k => $v) {
        $cur = pe_value($p, $k);
        if ($k === 'image_alt') { $own = in_array('image_alt', $p['ai_owned'], true); foreach ($cur as $iid => $alt) if (!$own && trim($alt) !== '' && trim($alt) !== trim($p['name'])) { $c[$k] = implode(' | ', $cur); break; } continue; }
        if ($k === 'slug' && strpos((string)$cur, slugify($p['name'])) === 0) continue;   // still the automatic handle
        if ($k === 'gender' && $cur === 'unisex') continue;                                 // still the default
        if (!pe_is_empty($cur) && !in_array($k, $p['ai_owned'], true) && !pe_same($cur, $v)) $c[$k] = $cur;
    }
    return $c;
}
/** Runs the AI and keeps the result in the session until the admin applies it. */
function pe_ai_run($id, $scope) {
    $p = pe_product($id);
    if (!$p) throw new RuntimeException('Product not found.');
    $brief = trim((string)($p['ai_brief'] ?? ''));
    if (!$p['images'] && $brief === '' && $scope === 'all') throw new RuntimeException('Add at least one product photo, or write a short description for the AI, first.');
    $cur = ['short_description' => $p['short_description'], 'description' => $p['description'], 'fabric' => in_array('fabric', $p['ai_owned'], true) ? '' : $p['fabric'],
            'gender' => $p['gender'] !== 'unisex' ? $p['gender'] : '', 'clothing_type' => $p['attrs']['clothing_type'] ?? '', 'owner_brief' => $brief];
    $res = ai_generate($p['name'], array_column($p['images'], 'path'), $scope, $cur);
    $mapped = pe_ai_map($res['fields'], $p);
    // The admin's own title counts as theirs: it is offered for replacement, never replaced silently.
    $conf = pe_ai_conflicts($p, $mapped);
    $token = bin2hex(random_bytes(8));
    $_SESSION['pe_ai'] = [$id => ['token' => $token, 'scope' => $scope, 'mapped' => $mapped, 'fields' => $res['fields'], 'meta' => $res['meta'], 'time' => time()]];
    $preview = [];
    foreach ($mapped as $k => $v) $preview[$k] = ['label' => PE_FIELD_LABELS[$k] ?? $k, 'section' => PE_FIELDS[$k] ?? '', 'value' => $k === 'gender' ? ucfirst($v) : (is_array($v) ? ($k === 'categories' ? implode(', ', array_map(function ($c) { return (string)q_val('SELECT name FROM categories WHERE id = ?', [$c]); }, $v)) : implode(' · ', $v)) : $v),
        'current' => isset($conf[$k]) ? (is_array($conf[$k]) ? implode(', ', $conf[$k]) : $conf[$k]) : null];
    return ['token' => $token, 'fields' => $preview, 'conflicts' => array_keys($conf), 'meta' => $res['meta'],
            'suggestions' => array_intersect_key($res['fields'], array_flip(['suggested_sizes', 'suggested_colors', 'price_min', 'price_max', 'price_note', 'labels', 'needs_confirmation', 'image_observations']))];
}
/** Applies the stored AI result. $overwrite = admin-confirmed conflicting fields. Returns [applied keys, skipped keys]. */
function pe_ai_apply($id, $token, array $overwrite, $adminId) {
    $run = $_SESSION['pe_ai'][$id] ?? null;
    if (!$run || !hash_equals($run['token'], (string)$token)) throw new RuntimeException('This AI result has expired. Please generate again.');
    $r = pe_ai_store_result($id, $run['scope'], $run['fields'], $run['meta'], $overwrite, $adminId);
    unset($_SESSION['pe_ai'][$id]);
    return [$r['applied'], $r['skipped']];
}
/**
 * Applies sanitised AI fields to a product (used by the web editor and by Claude Desktop through api.php).
 * Empty fields and earlier AI text are filled; admin-written fields only when listed in $overwrite.
 * Returns ['applied' => keys, 'skipped' => keys kept as the admin wrote them, 'conflicts' => [key => current value]].
 */
function pe_ai_store_result($id, $scope, array $fields, array $meta, array $overwrite, $adminId) {
    $p = pe_product($id);
    if (!$p) throw new RuntimeException('Product not found.');
    $mapped = pe_ai_map($fields, $p);
    $conf = pe_ai_conflicts($p, $mapped);
    $apply = []; $skipped = [];
    foreach ($mapped as $k => $v) { if (isset($conf[$k]) && !in_array($k, $overwrite, true)) { $skipped[] = $k; continue; } $apply[$k] = $v; }
    // The AI's slug could collide with another product — make it unique before writing.
    if (isset($apply['slug'])) $apply['slug'] = unique_slug('products', (string)$apply['slug'] !== '' ? $apply['slug'] : $p['name'], $id);
    $snap = []; foreach ($apply as $k => $v) $snap[$k] = pe_value($p, $k);
    $db = db(); $db->beginTransaction();
    try {
        $changed = pe_write($id, $p, $apply);
        if ($changed) {
            q('INSERT INTO product_ai_history (product_id, action, snapshot, admin_id) VALUES (?,?,?,?)', [$id, $scope, json_encode(['values' => array_intersect_key($snap, array_flip($changed)), 'ai_fields' => $p['ai_owned'], 'ai_suggestions' => $p['ai']], JSON_UNESCAPED_UNICODE), $adminId]);
        }
        $sug = $p['ai']; $f = $fields;
        foreach (['suggested_sizes', 'suggested_colors', 'price_min', 'price_max', 'price_note', 'labels', 'image_observations', 'fabric_confidence'] as $k) if (array_key_exists($k, $f)) $sug[$k] = $f[$k];
        if (array_key_exists('needs_confirmation', $f)) $sug['needs_confirmation'] = $f['needs_confirmation'];
        $sug['meta'] = $meta + ['at' => date('Y-m-d H:i:s')];
        q('UPDATE products SET ai_suggestions = ?, ai_model = ?, ai_generated_at = NOW() WHERE id = ?', [json_encode($sug, JSON_UNESCAPED_UNICODE), mb_substr((string)($meta['model'] ?? ''), 0, 120), $id]);
        pe_set_ai_owned($id, array_merge($p['ai_owned'], $changed));
        $db->commit();
    } catch (Throwable $e) { if ($db->inTransaction()) $db->rollBack(); throw $e; }
    $cv = [];
    foreach ($skipped as $k) $cv[$k] = is_array($conf[$k]) ? $conf[$k] : (string)$conf[$k];
    return ['applied' => $changed, 'skipped' => $skipped, 'conflicts' => $cv];
}
function pe_ai_undo($id) {
    $h = q_one('SELECT * FROM product_ai_history WHERE product_id = ? AND undone = 0 ORDER BY id DESC LIMIT 1', [$id]);
    if (!$h) throw new RuntimeException('There are no AI changes to undo.');
    $snap = json_decode($h['snapshot'], true) ?: [];
    $p = pe_product($id);
    $db = db(); $db->beginTransaction();
    try {
        pe_write($id, $p, $snap['values'] ?? []);
        q('UPDATE products SET ai_fields = ?, ai_suggestions = ? WHERE id = ?', [json_encode($snap['ai_fields'] ?? []), json_encode($snap['ai_suggestions'] ?? (object)[], JSON_UNESCAPED_UNICODE), $id]);
        q('UPDATE product_ai_history SET undone = 1 WHERE id = ?', [$h['id']]);
        $db->commit();
    } catch (Throwable $e) { if ($db->inTransaction()) $db->rollBack(); throw $e; }
    return array_keys($snap['values'] ?? []);
}

// ---------------------------------------------------------------- status & publishing
function pe_status(array $p) {
    $ai = function ($sec) use ($p) { return count(array_filter($p['ai_owned'], function ($k) use ($sec) { return (PE_FIELDS[$k] ?? '') === $sec; })); };
    $hasVar = (bool)$p['variants'];
    $st = [
        'basic' => trim($p['name']) !== '' && $p['sku'] !== '',
        'description' => trim((string)$p['short_description']) !== '' && trim((string)$p['description']) !== '',
        'pricing' => (float)$p['price'] > 0 && (int)$p['price_confirmed'] === 1,
        'images' => count($p['images']) > 0,
        'variants' => $hasVar && ($p['sizes'] || $p['colors'] || (int)$p['inventory_confirmed'] === 1),
        'inventory' => (int)$p['inventory_confirmed'] === 1,
        'specs' => trim((string)$p['fabric']) !== '',
        'seo' => trim((string)$p['meta_title']) !== '' && trim((string)$p['meta_description']) !== '',
        'organization' => count($p['category_ids']) > 0,
        'publishing' => (int)$p['is_published'] === 1,
    ];
    $out = [];
    foreach ($st as $k => $done) { $n = $ai($k); $out[$k] = ['done' => $done, 'ai' => $n, 'state' => $done ? ($n ? 'review' : 'done') : 'todo']; }
    return $out;
}
/** [blocking problems, warnings] for publishing. */
function pe_publish_check(array $p) {
    $b = []; $w = [];
    if (mb_strlen(trim($p['name'])) < 2) $b[] = 'Add a product title.';
    if ((float)$p['price'] <= 0) $b[] = 'Set the original price (Pricing).';
    elseif (!(int)$p['price_confirmed']) $b[] = 'Confirm the prices — tick "I confirm these prices" in Pricing.';
    if (!$p['images']) $b[] = 'Add at least one product photo.';
    if (!$p['variants'] || !array_filter($p['variants'], function ($v) { return (int)$v['is_active'] === 1; })) $b[] = 'Add at least one size/colour to sell (Colors & Sizes).';
    if (!(int)$p['inventory_confirmed']) $b[] = 'Confirm the stock quantities — tick "I confirm the stock" in Inventory.';
    if ($p['ai_owned']) $w[] = count($p['ai_owned']) . ' AI-written field' . (count($p['ai_owned']) === 1 ? ' has' : 's have') . ' not been reviewed (marked "AI draft").';
    if (!$p['category_ids']) $w[] = 'No category is selected, so the product will only appear in search and "Shop all".';
    if (trim((string)$p['fabric']) === '') $w[] = 'Fabric/material is not confirmed.';
    if ((int)$p['stock'] <= 0) $w[] = 'Total stock is 0 — the product will show as sold out.';
    foreach (array_slice((array)($p['ai']['needs_confirmation'] ?? []), 0, 4) as $n) $w[] = 'AI note: ' . $n;
    return [$b, $w];
}
function pe_publish($id, $publish) {
    $p = pe_product($id);
    if (!$p) throw new RuntimeException('Product not found.');
    if ($publish) { [$b] = pe_publish_check($p); if ($b) throw new RuntimeException("This product can't be published yet:\n• " . implode("\n• ", $b)); }
    q('UPDATE products SET is_published = ? WHERE id = ?', [$publish ? 1 : 0, $id]);
}

// ---------------------------------------------------------------- AJAX dispatcher
/** Handles do=pe_* requests from assets/js/admin-product.js. Always ends with JSON. */
function pe_ajax($do, $adminId) {
    csrf_require(true);
    $id = (int)post('id');
    try {
        switch ($do) {
            case 'pe_draft_create':
                $id = pe_draft_create(post('title'), $adminId, post('brief'));
                json_out(['ok' => true, 'id' => $id, 'editor' => 'admin.php?p=product&id=' . $id]);
            case 'pe_image_upload':
                if (empty($_FILES['image'])) throw new RuntimeException('No image received. The file may be larger than the server allows (' . ini_get('upload_max_filesize') . ').');
                $iid = pe_image_upload($id, $_FILES['image'], (int)post('replace_id'));
                json_out(['ok' => true, 'image_id' => $iid, 'images' => pe_images_json($id)]);
            case 'pe_image_delete':
                pe_image_delete($id, (int)post('image_id'));
                json_out(['ok' => true, 'images' => pe_images_json($id)]);
            case 'pe_section_save':
                $sec = post('section');
                if (!isset(PE_SECTIONS[$sec])) throw new RuntimeException('Unknown section.');
                $changed = pe_section_save($id, $sec, $_POST, $adminId);
                $p = pe_product($id);
                json_out(['ok' => true, 'changed' => $changed, 'status' => pe_status($p), 'ai_owned' => $p['ai_owned'], 'message' => PE_SECTIONS[$sec] . ' saved.', 'reload' => in_array($sec, ['variants', 'basic'], true)]);
            case 'pe_ai':
                $scope = post('scope', 'all');
                $r = pe_ai_run($id, $scope);
                json_out(['ok' => true] + $r);
            case 'pe_ai_apply':
                [$applied, $skipped] = pe_ai_apply($id, post('token'), array_map('strval', (array)($_POST['overwrite'] ?? [])), $adminId);
                json_out(['ok' => true, 'applied' => $applied, 'skipped' => $skipped, 'message' => count($applied) . ' field' . (count($applied) === 1 ? '' : 's') . ' filled by AI' . ($skipped ? ' · ' . count($skipped) . ' kept as you wrote them' : '') . '. Review the sections marked "AI draft".']);
            case 'pe_ai_undo':
                $keys = pe_ai_undo($id);
                json_out(['ok' => true, 'restored' => $keys, 'message' => 'AI changes undone (' . count($keys) . ' field' . (count($keys) === 1 ? '' : 's') . ' restored).']);
            case 'pe_publish':
                pe_publish($id, post('publish') === '1');
                $p = pe_product($id);
                json_out(['ok' => true, 'published' => (bool)$p['is_published'], 'status' => pe_status($p), 'message' => $p['is_published'] ? 'Published — the product is now live in your store.' : 'Saved as a draft. It is not visible to customers.']);
            case 'pe_check':
                $p = pe_product($id); [$b, $w] = pe_publish_check($p);
                json_out(['ok' => true, 'blocking' => $b, 'warnings' => $w]);
            case 'cp_send':
                $admin = q_one('SELECT id, name, email, role FROM admins WHERE id = ?', [$adminId]);
                json_out(['ok' => true] + cp_step($admin, post('message'), post('context')));
            case 'cp_continue':
                $admin = q_one('SELECT id, name, email, role FROM admins WHERE id = ?', [$adminId]);
                json_out(['ok' => true] + cp_step($admin, null));
            case 'cp_history':
                json_out(['ok' => true] + cp_history(['id' => $adminId]));
            case 'cp_reset':
                cp_reset($adminId);
                json_out(['ok' => true]);
            case 'pe_stamp':
                json_out(['ok' => true, 'stamp' => (string)q_val("SELECT CONCAT(updated_at, '|', COALESCE(ai_generated_at, ''), '|', (SELECT COUNT(*) FROM product_images WHERE product_id = ?)) FROM products WHERE id = ?", [$id, $id])]);
            case 'ai_test':
                json_out(['ok' => true, 'message' => ai_test_connection()]);
        }
        json_out(['ok' => false, 'error' => 'Unknown action.'], 400);
    } catch (RuntimeException $e) {
        if (db()->inTransaction()) db()->rollBack();
        json_out(['ok' => false, 'error' => $e->getMessage()], 422);
    } catch (Throwable $e) {
        if (db()->inTransaction()) db()->rollBack();
        error_log('[admin-products] ' . $e->getMessage() . ' @ ' . $e->getFile() . ':' . $e->getLine());
        json_out(['ok' => false, 'error' => 'Something went wrong. Your saved work is safe — please try again.'], 500);
    }
}

// =====================================================================
//  Screens
// =====================================================================
function pe_ai_notice_setup($productId = 0) {
    if (setting('claude_token_hash', '') !== '' && (!ai_ready() || $productId)) {
        return '<div class="alert alert-info pe-note pe-claude-note"><strong>Claude connector is on.</strong> ' . ($productId
            ? 'In Claude, type: <code class="token-box">product #' . (int)$productId . ' complete karo</code> — Claude looks at the photos, fills every section and then asks you for price, sizes and stock.'
            : 'Add the title and photos, click <strong>Create manually</strong>, then tell Claude: <em>"product #ID complete karo"</em> (the editor shows the ID).') . '</div>';
    }
    if (ai_ready()) return '';
    return '<div class="alert alert-info pe-note">AI is not set up yet, so you can create this product manually. To use <strong>AI Generate</strong>, add an API key in <a href="admin.php?p=settings#ai">Settings → AI</a>.</div>';
}
/** Products → Add New Product: just a title and photos. */
function pe_render_new() {
    $max = (int)cs_config('max_upload_mb', 5);
    admin_shell_start('Add new product'); ?>
    <div class="pn-wrap">
      <div class="page-head"><div><a class="crumb" href="admin.php?p=products">← Products</a><h1>Add new product</h1><p class="muted">Title + photos do, ya Roman Urdu mein likho — AI baaki sab bhar dega. Aap review kar ke save karein.</p></div></div>
      <?= pe_ai_notice_setup() ?>
      <section class="card pn-card" id="pnCard" data-ai-ready="<?= ai_ready() ? '1' : '0' ?>" data-vision="<?= ai_vision() ? '1' : '0' ?>" data-max-mb="<?= $max ?>">
        <div class="pn-brief">
          <div class="pn-brief-head"><span aria-hidden="true">✦</span> Roman Urdu mein likho — AI baaki sab fill karega <em>(optional)</em></div>
          <textarea id="pnBrief" class="pn-brief-ta" rows="3" maxlength="2000" placeholder="Yahan Roman Urdu mein product describe karo…&#10;Misaal: ye embroidered lawn ka 3-piece suit hai, shirt par heavy front work, printed dupatta, summer ke liye. Fabric lawn hai."></textarea>
          <div class="pn-chips"><span class="muted">Examples:</span>
            <?php foreach ([['Embroidered Lawn 3-Piece Suit', 'Ye embroidered lawn ka 3-piece suit hai (shirt, trouser, dupatta). Shirt par front embroidery, printed dupatta. Fabric lawn. Eid/summer ke liye.'],
                            ['Men Formal Shirt', 'Men ki formal cotton shirt, slim fit, full sleeves, office aur casual dono ke liye. Fabric cotton.'],
                            ['Chiffon Party Wear', 'Women ka chiffon party-wear 3-piece, embroidered front, sequin work, shaadi function ke liye.'],
                            ['Unstitched Khaddar', 'Winter khaddar unstitched 2-piece (shirt + trouser), warm fabric, plain + thori embroidery.']] as $ex): ?>
            <button type="button" class="chip" data-brief="<?= e($ex[1]) ?>"><?= e($ex[0]) ?></button>
            <?php endforeach; ?>
          </div>
        </div>
        <div class="pn-step"><span class="pn-num">1</span><label for="pnTitle">Product title</label></div>
        <input id="pnTitle" class="pn-title" maxlength="180" placeholder="e.g. Premium Embroidered Lawn 3-Piece Suit" autocomplete="off" enterkeyhint="next">
        <div class="pn-step"><span class="pn-num">2</span><label for="pnFiles">Product images</label><span class="muted small">Front, back and close-up details · JPG, PNG or WebP · up to <?= $max ?> MB each</span></div>
        <label class="pn-drop" id="pnDrop" for="pnFiles">
          <input type="file" id="pnFiles" accept="image/jpeg,image/png,image/webp" multiple>
          <span class="pn-drop-icon" aria-hidden="true"><svg width="28" height="28" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6"><rect x="3" y="5" width="18" height="15" rx="2"/><circle cx="9" cy="11" r="2"/><path d="M21 17l-5-5-8 8"/></svg></span>
          <strong class="pn-drop-desk">Drop photos here or <u>browse</u></strong><strong class="pn-drop-mob">Tap to add photos</strong>
          <small>The first photo is the main image. Drag to reorder.</small>
        </label>
        <ul class="pn-thumbs" id="pnThumbs" aria-label="Selected photos"></ul>
        <div class="pn-actions">
          <button type="button" class="btn btn-ai btn-lg" id="pnGenerate" disabled><span aria-hidden="true">✦</span> AI GENERATE PRODUCT</button>
          <button type="button" class="btn btn-ghost" id="pnManual" disabled>Create manually</button>
        </div>
        <p class="pn-hint muted small" id="pnHint" aria-live="polite">Add a title and at least one photo to continue.</p>
        <?php if (ai_ready() && !ai_vision()): ?><p class="pn-hint small text-warn">Your selected AI model cannot read photos, so it will work from the title only. Choose an image-capable model in Settings → AI for photo analysis.</p><?php endif; ?>
        <div class="pn-progress" id="pnProgress" hidden><div class="pn-bar"><span></span></div><p></p></div>
      </section>
    </div>
    <script src="<?= e(asset('assets/js/admin-product.js')) ?>?v=<?= CS_VERSION ?>" defer></script>
    <?php admin_shell_end();
}

function pe_badge(array $p, $key) { return in_array($key, $p['ai_owned'], true) ? ' <span class="ai-badge" title="Written by AI. Review it — saving your own edit makes it yours.">AI draft</span>' : ''; }
function pe_field($p, $key, $label, $input, $hint = '') {
    return '<div class="fld pe-fld" data-field="' . e($key) . '"><span>' . $label . pe_badge($p, $key) . ($hint !== '' ? ' <em>' . $hint . '</em>' : '') . '</span>' . $input . '</div>';
}
function pe_sec_open(array $p, $key, $n, array $status, array $aiButtons = [], $open = false) {
    $st = $status[$key]; $label = ['done' => 'Complete', 'review' => 'Review AI', 'todo' => $key === 'publishing' ? 'Draft' : 'Incomplete'][$st['state']];
    $ai = ai_ready(); ?>
    <section class="pe-sec<?= $open ? ' open' : '' ?>" id="sec-<?= e($key) ?>" data-section="<?= e($key) ?>">
      <button type="button" class="pe-sec-head" aria-expanded="<?= $open ? 'true' : 'false' ?>" aria-controls="secb-<?= e($key) ?>">
        <span class="pe-sec-num st-<?= e($st['state']) ?>" aria-hidden="true"><?= $st['state'] === 'todo' ? (int)$n : '✓' ?></span>
        <span class="pe-sec-title"><?= e(PE_SECTIONS[$key]) ?></span>
        <span class="pe-pill st-<?= e($st['state']) ?>" data-pill><?= e($label) ?><?= $st['ai'] ? ' · ' . (int)$st['ai'] . ' AI' : '' ?></span>
        <span class="pe-chev" aria-hidden="true"></span>
      </button>
      <div class="pe-sec-body" id="secb-<?= e($key) ?>"<?= $open ? '' : ' hidden' ?>>
      <form class="pe-form stack" data-section="<?= e($key) ?>" novalidate onsubmit="return false">
        <?php if ($aiButtons): ?><div class="pe-ai-row"><?php foreach ($aiButtons as $scope => $txt): ?><button type="button" class="btn btn-sm btn-ai-ghost" data-ai="<?= e($scope) ?>"<?= $ai ? '' : ' disabled title="Set up AI in Settings → AI"' ?>><span aria-hidden="true">✦</span> <?= e($txt) ?></button><?php endforeach; ?></div><?php endif; ?>
<?php }
function pe_sec_close($saveLabel = 'Save section') { ?>
        <div class="pe-sec-foot"><span class="pe-saved muted small" data-saved aria-live="polite"></span><button type="button" class="btn btn-primary" data-save><?= e($saveLabel) ?></button></div>
      </form>
      </div>
    </section>
<?php }

/** The section-by-section product editor. */
function pe_render_editor(array $p) {
    $id = (int)$p['id'];
    $status = pe_status($p);
    $cats = q_all('SELECT c.*, pc.name AS parent_name FROM categories c LEFT JOIN categories pc ON pc.id = c.parent_id ORDER BY COALESCE(c.parent_id, c.id), c.parent_id IS NOT NULL, c.sort_order, c.name');
    $done = count(array_filter($status, function ($s) { return $s['done']; }));
    $A = $p['attrs']; $sug = $p['ai']; $meta = $sug['meta'] ?? null;
    $hasHistory = (bool)q_val('SELECT id FROM product_ai_history WHERE product_id = ? AND undone = 0 LIMIT 1', [$id]);
    [$block, $warn] = pe_publish_check($p);
    $open = preg_replace('/[^a-z]/', '', get('open'));
    $previewUrl = route('product', ['slug' => $p['slug'], 'preview' => 1]);
    $sizeById = array_column($p['sizes'], 'name', 'id'); $colorById = array_column($p['colors'], null, 'id');
    $txt = function ($k, $max = 0) use ($p) { return e((string)($p[$k] ?? '')); };
    admin_shell_start($p['name']); ?>
    <div class="pe" id="pe" data-id="<?= $id ?>" data-ai-ready="<?= ai_ready() ? '1' : '0' ?>" data-preview="<?= e($previewUrl) ?>" data-max-mb="<?= (int)cs_config('max_upload_mb', 5) ?>">
      <div class="pe-top">
        <div class="pe-top-main">
          <a class="crumb" href="admin.php?p=products">← Products</a>
          <h1 class="pe-h1"><?= e($p['name']) ?></h1>
          <p class="pe-sub"><span class="badge <?= $p['is_published'] ? 'st-delivered' : 'st-muted' ?>" data-pub-badge><?= $p['is_published'] ? 'Published' : 'Draft' ?></span>
            <span class="muted small">Product #<?= $id ?> · <span data-done-count><?= $done ?></span>/10 sections complete · SKU <?= e($p['sku']) ?></span></p>
          <div class="pe-progress" aria-hidden="true"><span style="width:<?= $done * 10 ?>%" data-progress></span></div>
        </div>
        <div class="pe-actions">
          <button type="button" class="btn btn-ai" data-ai="all"<?= ai_ready() ? '' : ' disabled title="Set up AI in Settings → AI"' ?>><span aria-hidden="true">✦</span> <?= $meta ? 'Regenerate all' : 'AI generate' ?></button>
          <button type="button" class="btn btn-ghost" data-ai-undo<?= $hasHistory ? '' : ' disabled' ?>>Undo AI changes</button>
          <a class="btn btn-ghost" href="<?= e($previewUrl) ?>" target="_blank" rel="noopener" data-preview-btn>Preview</a>
          <button type="button" class="btn" data-publish="0">Save as draft</button>
          <button type="button" class="btn btn-primary" data-publish="1"><?= $p['is_published'] ? 'Update live product' : 'Publish product' ?></button>
        </div>
      </div>
      <?= pe_ai_notice_setup($meta ? 0 : $id) ?>
      <?php if ($meta): ?>
      <div class="pe-ai-info<?= empty($meta['analyzed_images']) ? ' warn' : '' ?>">
        <p><strong>✦ AI draft</strong> — generated with <?= e($meta['model'] ?? '') ?><?= !empty($meta['at']) ? ' · ' . e(time_ago($meta['at'])) : '' ?>.
          <?= !empty($meta['analyzed_images']) ? 'The model analysed ' . (int)$meta['image_count'] . ' photo' . ((int)$meta['image_count'] === 1 ? '' : 's') . '.' : '<strong>The model did not see the photos</strong> — it worked from the title only.' ?>
          Fields marked <span class="ai-badge">AI draft</span> are suggestions until you review and save them.</p>
        <?php if (!empty($sug['image_observations']) && !empty($meta['analyzed_images'])): ?><p class="muted small">What the AI saw: <?= e($sug['image_observations']) ?></p><?php endif; ?>
        <?php if (!empty($sug['needs_confirmation'])): ?><details class="pe-confirm-list" open><summary>Please confirm (<?= count($sug['needs_confirmation']) ?>)</summary><ul><?php foreach ($sug['needs_confirmation'] as $n): ?><li><?= e($n) ?></li><?php endforeach; ?></ul></details><?php endif; ?>
      </div>
      <?php endif; ?>

      <div class="pe-sections">
      <?php // 1 ---------------------------------------------------------------- Basic
      pe_sec_open($p, 'basic', 1, $status, ['title' => 'Regenerate title'], $open === 'basic' || !$open); ?>
        <?= pe_field($p, 'name', 'Product title', '<input name="name" required maxlength="180" value="' . $txt('name') . '">') ?>
        <div class="grid2">
          <?= pe_field($p, 'slug', 'URL handle', '<input name="slug" maxlength="200" value="' . $txt('slug') . '">', $p['is_published'] ? 'changing it breaks old links' : 'auto from title') ?>
          <?= pe_field($p, 'sku', 'SKU', '<input name="sku" maxlength="64" value="' . $txt('sku') . '">') ?>
        </div>
        <div class="grid3">
          <?= pe_field($p, 'gender', 'Gender category', '<select name="gender">' . implode('', array_map(function ($k, $l) use ($p) { return '<option value="' . $k . '"' . ($p['gender'] === $k ? ' selected' : '') . '>' . $l . '</option>'; }, ['women', 'men', 'unisex'], ['Women', 'Men', 'Unisex'])) . '</select>') ?>
          <?= pe_field($p, 'a.clothing_type', 'Clothing type', '<input name="clothing_type" maxlength="80" value="' . e($A['clothing_type'] ?? '') . '" placeholder="e.g. 3-piece suit">') ?>
          <?= pe_field($p, 'a.style', 'Style', '<input name="style" maxlength="120" value="' . e($A['style'] ?? '') . '" placeholder="e.g. Formal, festive">') ?>
        </div>
      <?php pe_sec_close();
      // 2 ---------------------------------------------------------------- Description
      pe_sec_open($p, 'description', 2, $status, ['description' => 'Improve description', 'highlights' => 'Generate product highlights'], $open === 'description'); ?>
        <?= pe_field($p, 'short_description', 'Short description', '<textarea name="short_description" rows="2" maxlength="400">' . $txt('short_description') . '</textarea>', 'shown under the price') ?>
        <?= pe_field($p, 'description', 'Detailed description', '<textarea name="description" rows="8">' . $txt('description') . '</textarea>', 'separate paragraphs with a blank line') ?>
        <div class="grid2">
          <?= pe_field($p, 'a.highlights', 'Product highlights', '<textarea name="highlights" rows="5">' . e(implode("\n", $A['highlights'] ?? [])) . '</textarea>', 'one per line') ?>
          <?= pe_field($p, 'a.selling_points', 'Key selling points', '<textarea name="selling_points" rows="5">' . e(implode("\n", $A['selling_points'] ?? [])) . '</textarea>', 'one per line') ?>
        </div>
        <?= pe_field($p, 'a.features', 'Product features', '<textarea name="features" rows="4">' . e(implode("\n", $A['features'] ?? [])) . '</textarea>', 'one per line') ?>
        <?= pe_field($p, 'a.promo_text', 'Short promotional text', '<input name="promo_text" maxlength="300" value="' . e($A['promo_text'] ?? '') . '">', 'for banners & social posts') ?>
      <?php pe_sec_close();
      // 3 ---------------------------------------------------------------- Pricing
      pe_sec_open($p, 'pricing', 3, $status, [], $open === 'pricing'); ?>
        <p class="muted small">Prices are business data: only you can set them. The AI never fills these fields.</p>
        <div class="grid3">
          <label class="fld"><span>Original price (Rs.)</span><input type="number" name="price" min="1" step="1" inputmode="numeric" value="<?= $p['price'] !== null ? (int)$p['price'] : '' ?>" data-price></label>
          <label class="fld"><span>Sale price (Rs.) <em>optional</em></span><input type="number" name="sale_price" min="1" step="1" inputmode="numeric" value="<?= $p['sale_price'] !== null ? (int)$p['sale_price'] : '' ?>" data-sale></label>
          <div class="fld"><span>Customer pays</span><output class="pe-pay" data-pay><?= $p['price'] !== null ? e(money(effective_price($p))) : '—' ?></output></div>
        </div>
        <?php if (!empty($sug['price_min'])): ?><div class="pe-suggest"><span class="pe-suggest-tag">AI suggestion — not applied</span> Similar products often sell for <strong><?= e(money($sug['price_min'])) ?> – <?= e(money($sug['price_max'])) ?></strong>.<?= !empty($sug['price_note']) ? ' <span class="muted">' . e($sug['price_note']) . '</span>' : '' ?></div><?php endif; ?>
        <label class="check pe-confirm"><input type="checkbox" name="price_confirmed" value="1"<?= $p['price_confirmed'] ? ' checked' : '' ?>> <span><strong>I confirm these prices are correct.</strong> Required before publishing.</span></label>
      <?php pe_sec_close('Save pricing');
      // 4 ---------------------------------------------------------------- Images
      pe_sec_open($p, 'images', 4, $status, [], $open === 'images'); ?>
        <p class="muted small">Drag to reorder (or use the arrows). The first photo is the main image on the storefront. Original photos are kept exactly as uploaded — the AI never replaces them.</p>
        <input type="hidden" name="order" value="<?= e(implode(',', array_column($p['images'], 'id'))) ?>" data-img-order>
        <ul class="pe-imgs" data-imgs>
          <?php foreach ($p['images'] as $i => $img): ?>
          <li class="pe-img" draggable="true" data-img="<?= (int)$img['id'] ?>">
            <div class="pe-img-media"><img src="<?= e(img_url($img['path'], 'sm')) ?>" alt=""><span class="pe-main-tag">Main</span></div>
            <div class="pe-img-tools">
              <button type="button" class="icon-btn" data-img-move="-1" aria-label="Move left">‹</button>
              <button type="button" class="icon-btn" data-img-move="1" aria-label="Move right">›</button>
              <button type="button" class="btn btn-sm btn-ghost" data-img-main>Set main</button>
              <label class="btn btn-sm btn-ghost">Replace<input type="file" accept="image/jpeg,image/png,image/webp" data-img-replace hidden></label>
              <button type="button" class="btn btn-sm btn-danger-ghost" data-img-delete>Delete</button>
            </div>
            <input name="alt[<?= (int)$img['id'] ?>]" value="<?= e($img['alt']) ?>" placeholder="Alt text (describe the photo)" aria-label="Alt text" class="pe-img-alt">
            <?php if ($p['colors']): ?><select name="img_color[<?= (int)$img['id'] ?>]" aria-label="Colour for this photo"><option value="">Any colour</option><?php foreach ($p['colors'] as $c): ?><option value="<?= (int)$c['id'] ?>"<?= (int)$img['color_id'] === (int)$c['id'] ? ' selected' : '' ?>>Photo of: <?= e($c['name']) ?></option><?php endforeach; ?></select><?php endif; ?>
          </li>
          <?php endforeach; ?>
        </ul>
        <label class="pn-drop pn-drop-sm" data-img-drop><input type="file" accept="image/jpeg,image/png,image/webp" multiple data-img-add><strong class="pn-drop-desk">Drop more photos or <u>browse</u></strong><strong class="pn-drop-mob">Tap to add photos</strong></label>
        <p class="small muted" data-img-status aria-live="polite"></p>
        <?= in_array('image_alt', $p['ai_owned'], true) ? '<p class="small"><span class="ai-badge">AI draft</span> Alt texts were written by AI — review them.</p>' : '' ?>
      <?php pe_sec_close('Save order & alt text');
      // 5 ---------------------------------------------------------------- Colors & sizes
      pe_sec_open($p, 'variants', 5, $status, [], $open === 'variants'); ?>
        <?php if (!empty($sug['suggested_sizes']) || !empty($sug['suggested_colors'])): ?>
        <div class="pe-suggest"><span class="pe-suggest-tag">AI suggestions — not confirmed</span> Tap to add. Nothing is available to customers until you save.
          <?php if (!empty($sug['suggested_sizes'])): ?><div class="chips">Sizes: <?php foreach ($sug['suggested_sizes'] as $sz): ?><button type="button" class="chip" data-add-size="<?= e($sz) ?>">+ <?= e($sz) ?></button><?php endforeach; ?></div><?php endif; ?>
          <?php if (!empty($sug['suggested_colors'])): ?><div class="chips">Colours: <?php foreach ($sug['suggested_colors'] as $c): ?><button type="button" class="chip" data-add-color="<?= e($c['name']) ?>" data-hex="<?= e($c['hex']) ?>"><i class="sw" style="background:<?= e($c['hex']) ?>"></i> <?= e($c['name']) ?></button><?php endforeach; ?></div><?php endif; ?>
        </div>
        <?php endif; ?>
        <label class="fld"><span>Available sizes <em>comma separated, in display order</em></span><input name="sizes" data-sizes-input value="<?= e(implode(', ', array_column($p['sizes'], 'name'))) ?>" placeholder="S, M, L, XL"></label>
        <div class="presets">Presets: <button type="button" class="link" data-sizes="XS, S, M, L, XL">XS–XL</button><button type="button" class="link" data-sizes="S, M, L, XL, XXL">S–XXL</button><button type="button" class="link" data-sizes="Small, Medium, Large, XL, XXL">Small–XXL</button><button type="button" class="link" data-sizes="28, 30, 32, 34, 36">Waist 28–36</button><button type="button" class="link" data-sizes="Unstitched">Unstitched</button><button type="button" class="link" data-sizes="One Size">One size</button><button type="button" class="link" data-sizes="">None</button></div>
        <div class="fld"><span>Available colours</span>
          <div class="color-rows" data-color-rows>
            <?php foreach ($p['colors'] as $c): ?><div class="color-row"><input type="hidden" name="color_id[]" value="<?= (int)$c['id'] ?>"><input type="color" name="color_hex[]" value="<?= e($c['hex']) ?>" aria-label="Colour swatch"><input name="color_name[]" value="<?= e($c['name']) ?>" maxlength="50" aria-label="Colour name"><button type="button" class="icon-btn" data-remove-row aria-label="Remove colour">×</button></div><?php endforeach; ?>
          </div>
          <button type="button" class="btn btn-sm" data-add-color-row>+ Add colour</button>
        </div>
        <label class="fld narrow"><span>Starting stock for new combinations</span><input type="number" name="default_stock" min="0" value="0" inputmode="numeric"></label>
        <p class="muted small">Each size × colour becomes its own variant with its own stock (set in Inventory).</p>
        <template data-color-tpl><div class="color-row"><input type="hidden" name="color_id[]" value=""><input type="color" name="color_hex[]" value="#A99B8C" aria-label="Colour swatch"><input name="color_name[]" placeholder="Colour name" maxlength="50" aria-label="Colour name"><button type="button" class="icon-btn" data-remove-row aria-label="Remove colour">×</button></div></template>
      <?php pe_sec_close('Save sizes & colours');
      // 6 ---------------------------------------------------------------- Inventory
      pe_sec_open($p, 'inventory', 6, $status, [], $open === 'inventory'); ?>
        <div class="pe-bulk"><label class="fld narrow"><span>Set every variant to</span><input type="number" min="0" data-bulk-stock inputmode="numeric" placeholder="e.g. 10"></label><button type="button" class="btn btn-sm" data-bulk-apply>Apply</button></div>
        <div class="table-wrap"><table class="tbl tbl-compact pe-inv">
          <thead><tr><th>Variant</th><th>SKU</th><th class="r">Stock</th><th class="r">Low-stock alert</th><th class="r">Pause</th></tr></thead>
          <tbody><?php foreach ($p['variants'] as $v): $label = trim(($v['color_id'] ? ($colorById[$v['color_id']]['name'] ?? '') : '') . ' / ' . ($v['size_id'] ? ($sizeById[$v['size_id']] ?? '') : ''), ' /') ?: 'Default (no size/colour)'; ?>
            <tr data-variant="<?= (int)$v['id'] ?>"><td><?php if ($v['color_id'] && isset($colorById[$v['color_id']])): ?><i class="sw" style="background:<?= e($colorById[$v['color_id']]['hex']) ?>"></i><?php endif; ?><?= e($label) ?></td><td class="muted small"><?= e($v['sku']) ?></td>
              <td class="r"><input type="number" class="stock-in" name="stock[<?= (int)$v['id'] ?>]" value="<?= (int)$v['stock'] ?>" min="0" inputmode="numeric" aria-label="Stock for <?= e($label) ?>"></td>
              <td class="r"><input type="number" class="stock-in" name="threshold[<?= (int)$v['id'] ?>]" value="<?= (int)$v['low_stock_threshold'] ?>" min="0" aria-label="Low-stock alert for <?= e($label) ?>"></td>
              <td class="r"><input type="checkbox" name="paused[<?= (int)$v['id'] ?>]" value="1"<?= $v['is_active'] ? '' : ' checked' ?> aria-label="Pause <?= e($label) ?>"></td></tr>
          <?php endforeach; ?></tbody>
        </table></div>
        <p class="muted small">Total in stock: <strong><?= (int)$p['stock'] ?></strong> · <?= (int)$p['sold_count'] ?> sold. Stock goes down automatically when an order is placed and back up if it is cancelled.</p>
        <label class="check pe-confirm"><input type="checkbox" name="inventory_confirmed" value="1"<?= $p['inventory_confirmed'] ? ' checked' : '' ?>> <span><strong>I confirm the stock quantities above.</strong> Required before publishing.</span></label>
      <?php pe_sec_close('Save inventory');
      // 7 ---------------------------------------------------------------- Specifications
      $fabHint = '';
      foreach ((array)($sug['needs_confirmation'] ?? []) as $n) if (stripos($n, 'fabric') !== false) { $fabHint = $n; break; }
      pe_sec_open($p, 'specs', 7, $status, ['specs' => 'Improve specifications'], $open === 'specs'); ?>
        <?= pe_field($p, 'fabric', 'Fabric / material', '<input name="fabric" maxlength="400" value="' . $txt('fabric') . '" placeholder="Enter the confirmed fabric, e.g. Lawn, Cotton, Chiffon">', 'confirmed by you — never guessed') ?>
        <?php if ($fabHint && trim((string)$p['fabric']) === ''): ?><p class="pe-suggest small"><span class="pe-suggest-tag">Needs confirmation</span> <?= e($fabHint) ?></p><?php endif; ?>
        <div class="grid2">
          <?= pe_field($p, 'a.color_info', 'Colour information', '<input name="color_info" maxlength="200" value="' . e($A['color_info'] ?? '') . '">') ?>
          <?= pe_field($p, 'fit', 'Fit', '<input name="fit" maxlength="200" value="' . $txt('fit') . '" placeholder="e.g. Regular fit">') ?>
        </div>
        <?= pe_field($p, 'a.design_details', 'Design details', '<textarea name="design_details" rows="2" maxlength="400">' . e($A['design_details'] ?? '') . '</textarea>') ?>
        <?= pe_field($p, 'a.embroidery_print', 'Embroidery / print details', '<textarea name="embroidery_print" rows="2" maxlength="400">' . e($A['embroidery_print'] ?? '') . '</textarea>', 'only what is visible') ?>
        <div class="grid2">
          <?= pe_field($p, 'a.occasion', 'Occasion', '<input name="occasion" maxlength="120" value="' . e($A['occasion'] ?? '') . '" placeholder="e.g. Eid, wedding guest, everyday">') ?>
          <?= pe_field($p, 'a.season', 'Season', '<input name="season" maxlength="60" value="' . e($A['season'] ?? '') . '" placeholder="e.g. Summer">') ?>
        </div>
        <?= pe_field($p, 'care', 'Care instructions', '<input name="care" maxlength="400" value="' . $txt('care') . '">', 'only when known') ?>
        <?= pe_field($p, 'specifications', 'Measurements & other specifications', '<textarea name="specifications" rows="3" placeholder="Shirt length: …&#10;Dupatta: …">' . $txt('specifications') . '</textarea>', 'one "Label: value" per line — measured by you') ?>
      <?php pe_sec_close();
      // 8 ---------------------------------------------------------------- SEO
      pe_sec_open($p, 'seo', 8, $status, ['seo' => 'Generate SEO'], $open === 'seo'); ?>
        <?= pe_field($p, 'meta_title', 'SEO title', '<input name="meta_title" maxlength="180" value="' . $txt('meta_title') . '" data-count="60">', '≈60 characters') ?>
        <?= pe_field($p, 'meta_description', 'Meta description', '<textarea name="meta_description" rows="3" maxlength="300" data-count="160">' . $txt('meta_description') . '</textarea>', '140–160 characters') ?>
        <?= pe_field($p, 'meta_keywords', 'Keywords', '<input name="meta_keywords" maxlength="500" value="' . $txt('meta_keywords') . '">', 'comma separated') ?>
        <div class="serp" aria-label="Search result preview"><p class="serp-t"><?= e($p['meta_title'] ?: $p['name']) ?> — <?= e(setting('store_name')) ?></p><p class="serp-u"><?= e(absolute_url(route('product', ['slug' => $p['slug']]))) ?></p><p class="serp-d"><?= e(str_limit($p['meta_description'] ?: $p['short_description'], 160)) ?></p></div>
        <p class="muted small">Image alt text is edited in Product Images. "Generate SEO" also drafts alt text for each photo.</p>
      <?php pe_sec_close();
      // 9 ---------------------------------------------------------------- Organization
      pe_sec_open($p, 'organization', 9, $status, ['tags' => 'Suggest tags'], $open === 'organization'); ?>
        <div class="fld pe-fld" data-field="categories"><span>Category &amp; subcategory<?= pe_badge($p, 'categories') ?></span>
          <div class="check-list pe-cats"><?php foreach ($cats as $c): ?><label class="check<?= $c['parent_id'] ? ' sub' : '' ?>"><input type="checkbox" name="categories[]" value="<?= (int)$c['id'] ?>"<?= in_array((int)$c['id'], $p['category_ids'], true) ? ' checked' : '' ?>> <?= e($c['name']) ?><?= $c['is_active'] ? '' : ' <small class="muted">(hidden)</small>' ?></label><?php endforeach; ?></div>
          <?php if (!$cats): ?><p class="muted small"><a href="admin.php?p=categories">Create categories</a> first.</p><?php endif; ?></div>
        <?= pe_field($p, 'tags', 'Collection tags', '<input name="tags" maxlength="500" value="' . $txt('tags') . '" placeholder="e.g. Lawn Collection, Eid Edit">', 'comma separated') ?>
        <div class="fld"><span>Labels</span>
          <?php $lab = (array)($sug['labels'] ?? []); ?>
          <label class="check"><input type="checkbox" name="is_new" value="1"<?= $p['is_new'] ? ' checked' : '' ?>> New Arrival<?= in_array('New Arrival', $lab, true) ? ' <span class="pe-suggest-tag">AI suggests</span>' : '' ?></label>
          <label class="check"><input type="checkbox" name="is_featured" value="1"<?= $p['is_featured'] ? ' checked' : '' ?>> Featured on homepage<?= in_array('Featured', $lab, true) ? ' <span class="pe-suggest-tag">AI suggests</span>' : '' ?></label>
          <label class="check"><input type="checkbox" name="is_bestseller" value="1"<?= $p['is_bestseller'] ? ' checked' : '' ?>> Best Seller<?= in_array('Best Seller', $lab, true) ? ' <span class="pe-suggest-tag">AI suggests</span>' : '' ?></label>
        </div>
      <?php pe_sec_close();
      // 10 --------------------------------------------------------------- Publishing
      pe_sec_open($p, 'publishing', 10, $status, [], $open === 'publishing'); ?>
        <p>Status: <strong data-pub-text><?= $p['is_published'] ? 'Published — visible in your store' : 'Draft — not visible to customers' ?></strong></p>
        <div class="pe-checklist" data-checklist>
          <?php if ($block): ?><p class="small"><strong>Before publishing:</strong></p><ul class="pe-block"><?php foreach ($block as $b): ?><li><?= e($b) ?></li><?php endforeach; ?></ul><?php else: ?><p class="small text-ok">✓ Everything required for publishing is in place.</p><?php endif; ?>
          <?php if ($warn): ?><ul class="pe-warn"><?php foreach ($warn as $w): ?><li><?= e($w) ?></li><?php endforeach; ?></ul><?php endif; ?>
        </div>
        <div class="btn-row">
          <a class="btn btn-ghost" href="<?= e($previewUrl) ?>" target="_blank" rel="noopener">Preview product</a>
          <button type="button" class="btn" data-publish="0">Save as draft</button>
          <button type="button" class="btn btn-primary" data-publish="1"><?= $p['is_published'] ? 'Update live product' : 'Publish product' ?></button>
        </div>
        </form></div></section>
      </div>
      <div class="danger-zone">
        <form method="post" class="inline"><?= csrf_field() ?><input type="hidden" name="do" value="product_duplicate"><input type="hidden" name="id" value="<?= $id ?>"><button class="btn">Duplicate product</button></form>
        <?= del_form('product_delete', $id, 'Delete product', 'Delete "' . $p['name'] . '"? This cannot be undone. Past orders keep their details.', 'btn btn-danger') ?>
      </div>
      <div class="pe-mobile-bar"><button type="button" class="btn" data-publish="0">Save draft</button><button type="button" class="btn btn-primary" data-publish="1"><?= $p['is_published'] ? 'Update' : 'Publish' ?></button></div>
    </div>
    <div class="pe-modal" id="peModal" hidden><div class="pe-modal-box" role="dialog" aria-modal="true" aria-labelledby="peModalTitle"><h2 id="peModalTitle"></h2><div class="pe-modal-body"></div><div class="pe-modal-foot"></div></div></div>
    <div class="pe-busy" id="peBusy" hidden><div class="pe-busy-box"><span class="pe-spin" aria-hidden="true"></span><p>AI is analysing your product…</p><small class="muted">This usually takes 10–40 seconds. Your saved work is safe.</small></div></div>
    <div class="pe-toast" id="peToast" role="status" aria-live="polite"></div>
    <script src="<?= e(asset('assets/js/admin-product.js')) ?>?v=<?= CS_VERSION ?>" defer></script>
    <?php admin_shell_end();
}
