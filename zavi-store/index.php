<?php
// ============================================================
//  ZAVI COLLECTION - customer storefront
//  Layout follows the junaidjamshed.com mobile storefront:
//  category bar, MENU / logo / search-wishlist-bag header, hero,
//  shop-by-category slider, video campaign, trending, promo banners,
//  trending fits, store/brand banner, newsletter, footer.
//  Every section's text/images is edited in admin.php > Homepage.
//  Products come from admin.php > New Post (synced to clothing_store_db).
// ============================================================
require __DIR__ . '/store/lib.php';
require __DIR__ . '/store/installer.php';
zv_session();
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: strict-origin-when-cross-origin');

function zv_simple_page($title, $html) {
    echo '<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="robots" content="noindex"><title>ZAVI COLLECTION</title></head>'
       . '<body style="margin:0;font-family:Arial,sans-serif;color:#111"><div style="max-width:520px;margin:18vh auto;padding:0 20px;text-align:center">'
       . '<div style="font-family:Georgia,serif;font-size:34px;letter-spacing:.25em;font-weight:700">ZAVI</div><div style="font-size:10px;letter-spacing:.45em;margin-bottom:26px">COLLECTION</div>'
       . '<h1 style="font-size:17px;font-weight:600;margin:0 0 10px">' . $title . '</h1>' . $html . '</div></body></html>';
    exit;
}
$zvIsAdmin = !empty($_SESSION['gs_admin']);
if (!zv_installed()) {
    http_response_code(503);
    zv_simple_page('Our new website is opening soon.', $zvIsAdmin ? '<p>Setup abhi baqi hai: <a href="admin.php">admin.php</a> kholein aur database details likhein.</p>' : '<p style="color:#555">Please visit us again shortly.</p>');
}
try {
    zv_db();
    zv_sync_products();
} catch (Exception $e) {
    http_response_code(503);
    error_log('ZAVI storefront DB error: ' . $e->getMessage());
    zv_simple_page('We are updating the store. Please check back in a few minutes.',
        $zvIsAdmin ? '<p style="text-align:left;background:#fef2f2;border:1px solid #fecaca;padding:12px;border-radius:8px;font-size:13px"><b>Admin ke liye:</b> database se connect nahi ho saka.<br>' . htmlspecialchars($e->getMessage(), ENT_QUOTES, 'UTF-8')
            . '<br><br>store/config.local.php mein details check karein, ya woh file delete karke admin.php dobara kholein (setup dobara chalega).</p>' : '');
}

$C = zv_content();

// ---------------------------------------------------------------- helpers
function zv_url(array $q = array()) { $q = array_filter($q, function ($v) { return $v !== '' && $v !== null && $v !== array(); }); return $q ? '?' . http_build_query($q) : './'; }
function zv_safe_url($u) {
    $u = trim((string)$u);
    if ($u === '') return '#';
    if (preg_match('~^(https?:)?//~i', $u) || preg_match('~^[?#]~', $u)) return $u;
    // relative paths such as assets/demo/x.jpg, uploads/store/x.mp4, data/posts/slug/img/1.jpg, ./
    if (strpos($u, '..') === false && preg_match('~^(\./|/)?[a-z0-9_-][a-z0-9_./%-]*([?#].*)?$~i', $u)) return $u;
    if ($u === './' || $u === '/') return $u;
    if (preg_match('~^(mailto|tel):~i', $u)) return $u;
    return '#';
}
function zv_img($u) { $u = trim((string)$u); if ($u === '') return ''; return zv_safe_url($u) === '#' ? '' : $u; }
function zv_base_url() {
    $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || (isset($_SERVER['HTTP_X_FORWARDED_PROTO']) && $_SERVER['HTTP_X_FORWARDED_PROTO'] === 'https');
    $host = isset($_SERVER['HTTP_HOST']) ? preg_replace('/[^a-z0-9.:-]/i', '', $_SERVER['HTTP_HOST']) : 'localhost';
    $path = strtok(isset($_SERVER['REQUEST_URI']) ? $_SERVER['REQUEST_URI'] : '/', '?');
    return ($https ? 'https' : 'http') . '://' . $host . $path;
}
function zv_flash($msg = null, $type = 'ok') {
    if ($msg !== null) { $_SESSION['zv_flash'] = array($msg, $type); return null; }
    $f = isset($_SESSION['zv_flash']) ? $_SESSION['zv_flash'] : null; unset($_SESSION['zv_flash']); return $f;
}
function zv_redirect($u) { header('Location: ' . $u, true, 303); exit; }
function zv_json_out($a) { header('Content-Type: application/json; charset=utf-8'); header('Cache-Control: no-store'); echo json_encode($a); exit; }
function zv_post($k, $d = '') { return isset($_POST[$k]) && is_string($_POST[$k]) ? $_POST[$k] : $d; }
function zv_get($k, $d = '') { return isset($_GET[$k]) && is_string($_GET[$k]) ? $_GET[$k] : $d; }

// src grammar used by admin: new | trending | sale | all | c:<category> | g:<gender>
function zv_src_url($src) {
    if ($src === 'all' || $src === '') return '?c=all';
    if (strpos($src, 'g:') === 0) return '?g=' . rawurlencode(substr($src, 2));
    if (strpos($src, 'c:') === 0) return '?c=' . rawurlencode(zv_slugify(substr($src, 2)));
    return '?c=' . rawurlencode($src);
}

function zv_icon($n, $s = 22) {
    $p = array(
        'menu'   => '<path d="M3 6h18M3 12h18M3 18h18"/>',
        'search' => '<circle cx="10.5" cy="10.5" r="6.5"/><path d="M15.5 15.5 21 21"/>',
        'heart'  => '<path d="M12 20.5s-7.5-4.6-9.2-9.3C1.6 7.8 3.9 4.5 7.3 4.5c2 0 3.6 1.1 4.7 2.7 1.1-1.6 2.7-2.7 4.7-2.7 3.4 0 5.7 3.3 4.5 6.7-1.7 4.7-9.2 9.3-9.2 9.3z"/>',
        'bag'    => '<path d="M5 8h14l-1 13H6L5 8z"/><path d="M9 8V6.5a3 3 0 0 1 6 0V8"/>',
        'bagplus'=> '<path d="M5 8h14l-1 13H6L5 8z"/><path d="M9 8V6.5a3 3 0 0 1 6 0V8"/><path d="M12 12v5M9.5 14.5h5"/>',
        'close'  => '<path d="M5 5l14 14M19 5 5 19"/>',
        'user'   => '<circle cx="12" cy="8" r="4"/><path d="M4 21c1.5-4 4.5-6 8-6s6.5 2 8 6"/>',
        'phone'  => '<path d="M6.6 3.5 9 3l2 4.5-2.2 1.6a12 12 0 0 0 6 6l1.6-2.2L21 15l-.5 2.4A2.5 2.5 0 0 1 18 19.5C10 19.5 4.5 14 4.5 6A2.5 2.5 0 0 1 6.6 3.5z"/>',
        'mail'   => '<rect x="3" y="5.5" width="18" height="13" rx="1"/><path d="m3.5 6.5 8.5 6.5 8.5-6.5"/>',
        'arrow'  => '<path d="M4 12h15M14 6l6 6-6 6"/>',
        'chev'   => '<path d="m9 5 7 7-7 7"/>',
        'filter' => '<path d="M4 6h16M7 12h10M10 18h4"/>',
        'mute'   => '<path d="M4 9.5h3.5L12 5.5v13l-4.5-4H4z"/><path d="m16 9.5 5 5M21 9.5l-5 5"/>',
        'sound'  => '<path d="M4 9.5h3.5L12 5.5v13l-4.5-4H4z"/><path d="M16 8.5a5 5 0 0 1 0 7M18.5 6a8.5 8.5 0 0 1 0 12"/>',
        'truck'  => '<path d="M3 6.5h11v10H3zM14 10h4l3 3v3.5h-7"/><circle cx="7" cy="17.5" r="1.7"/><circle cx="17" cy="17.5" r="1.7"/>',
        'minus'  => '<path d="M5 12h14"/>', 'plus' => '<path d="M12 5v14M5 12h14"/>',
    );
    return '<svg class="ic" width="' . $s . '" height="' . $s . '" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' . (isset($p[$n]) ? $p[$n] : '') . '</svg>';
}

function zv_price_html(array $p) {
    $h = '<span class="pr-now' . ($p['compare_price'] ? ' sale' : '') . '">' . zv_money($p['price']) . '</span>';
    if ($p['compare_price']) $h = '<s class="pr-was">' . zv_money($p['compare_price']) . '</s> ' . $h . ' <span class="pr-off">-' . (int)round(100 - $p['price'] * 100 / $p['compare_price']) . '%</span>';
    return $h;
}

function zv_card(array $p, array $wish, $cls = '') {
    $img = isset($p['images'][0]) ? $p['images'][0] : '';
    $img2 = isset($p['images'][1]) ? $p['images'][1] : '';
    $on = in_array((int)$p['id'], $wish, true);
    $label = !$p['in_stock'] ? '<span class="tag tag-out">SOLD OUT</span>' : (zv_is_new_row($p) ? '<span class="tag">NEW IN</span>' : ($p['compare_price'] ? '<span class="tag tag-sale">SALE</span>' : ''));
    ob_start(); ?>
<article class="card <?= $cls ?>">
  <div class="card-media">
  <a class="card-img" href="<?= zv_h(zv_url(array('p' => $p['slug']))) ?>">
    <?php if ($img): ?><img src="<?= zv_h($img) ?>" alt="<?= zv_h($p['title']) ?>" loading="lazy" decoding="async"><?php if ($img2): ?><img class="alt" src="<?= zv_h($img2) ?>" alt="" loading="lazy" decoding="async"><?php endif; ?>
    <?php else: ?><span class="noimg">ZAVI</span><?php endif; ?>
    <?= $label ?>
  </a>
  <button type="button" class="card-wish<?= $on ? ' on' : '' ?>" data-wish="<?= (int)$p['id'] ?>" aria-pressed="<?= $on ? 'true' : 'false' ?>" aria-label="Add <?= zv_h($p['title']) ?> to wishlist"><?= zv_icon('heart', 20) ?></button>
  <?php if ($p['in_stock']): ?><button type="button" class="card-add" data-quick="<?= (int)$p['id'] ?>" aria-label="Quick add <?= zv_h($p['title']) ?>"><?= zv_icon('bagplus', 17) ?></button><?php endif; ?>
  </div>
  <a class="card-b" href="<?= zv_h(zv_url(array('p' => $p['slug']))) ?>">
    <h3 class="card-t"><?= zv_h($p['title']) ?></h3>
    <div class="card-p"><?= zv_price_html($p) ?></div>
  </a>
</article>
<?php return ob_get_clean();
}

// Bag drawer body (also returned by the API)
function zv_bag_html() {
    $b = zv_cart_lines();
    ob_start();
    if (!$b['lines']): ?>
  <div class="bag-empty"><?= zv_icon('bag', 40) ?><p>Your bag is empty.</p><a class="btn" href="<?= zv_h(zv_url(array('c' => 'new'))) ?>">SHOP NEW IN</a></div>
<?php else: ?>
  <ul class="bag-list">
  <?php foreach ($b['lines'] as $l): $p = $l['p']; ?>
    <li class="bag-it">
      <a href="<?= zv_h(zv_url(array('p' => $p['slug']))) ?>" class="bag-img"><?php if (!empty($p['images'][0])): ?><img src="<?= zv_h($p['images'][0]) ?>" alt="" loading="lazy"><?php endif; ?></a>
      <div class="bag-info">
        <a class="bag-t" href="<?= zv_h(zv_url(array('p' => $p['slug']))) ?>"><?= zv_h($p['title']) ?></a>
        <div class="bag-v"><?= zv_h(implode(' · ', array_filter(array($l['variant'], $l['size'] !== '' ? 'Size: ' . $l['size'] : '', $l['color'] !== '' ? 'Colour: ' . $l['color'] : '')))) ?></div>
        <div class="bag-p"><?php if ($l['disc']): ?><s><?= zv_money($l['base']) ?></s> <span class="sale"><?= zv_money($l['line']) ?></span><?php else: ?><?= zv_money($l['line']) ?><?php endif; ?></div>
        <?php if ($l['tier_pct'] || $l['coupon_pct']): ?><div class="bag-save"><?= $l['tier_pct'] ? 'Quantity discount ' . zv_h($l['tier_pct']) . '%' : '' ?><?= $l['tier_pct'] && $l['coupon_pct'] ? ' + ' : '' ?><?= $l['coupon_pct'] ? 'Code ' . zv_h($b['coupon']) . ' ' . (int)$l['coupon_pct'] . '%' : '' ?></div><?php endif; ?>
        <?php if ($l['problem']): ?><div class="bag-warn"><?= zv_h($l['problem']) ?></div><?php endif; ?>
        <div class="bag-row">
          <div class="qty" data-key="<?= zv_h($l['key']) ?>">
            <button type="button" data-q="-1" aria-label="Decrease quantity"><?= zv_icon('minus', 14) ?></button><span><?= (int)$l['qty'] ?></span><button type="button" data-q="1" aria-label="Increase quantity"><?= zv_icon('plus', 14) ?></button>
          </div>
          <button type="button" class="bag-rm" data-rm="<?= zv_h($l['key']) ?>">REMOVE</button>
        </div>
      </div>
    </li>
  <?php endforeach; ?>
  </ul>
  <div class="bag-foot">
    <?php if ($b['discount']): ?><div class="bag-sum bag-disc"><span>YOU SAVE</span><b>-<?= zv_money($b['discount']) ?></b></div><?php endif; ?>
    <div class="bag-sum"><span>SUBTOTAL</span><b><?= zv_money($b['subtotal'] - $b['discount']) ?></b></div>
    <div class="bag-note"><?= $b['delivery'] ? 'Delivery ' . zv_money($b['delivery']) . ' added at checkout.' : 'Free delivery &middot; Cash on Delivery' ?></div>
    <a class="btn btn-block" href="<?= zv_h(zv_url(array('checkout' => 1))) ?>">CHECKOUT</a>
  </div>
<?php endif;
    return ob_get_clean();
}

// ---------------------------------------------------------------- JSON API
if (isset($_GET['api'])) {
    $api = zv_get('api');
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $tok = isset($_SERVER['HTTP_X_ZV_CSRF']) ? $_SERVER['HTTP_X_ZV_CSRF'] : zv_post('csrf');
        if (!zv_csrf_ok($tok)) zv_json_out(array('ok' => false, 'msg' => 'Your session expired. Please refresh the page.'));
    }
    $counts = function () { return array('bag' => zv_cart_count(), 'wish' => count(zv_wish_ids())); };
    switch ($api) {
        case 'bag':
            zv_json_out(array('ok' => true, 'html' => zv_bag_html(), 'counts' => $counts()));
        case 'cart_add':
            $r = zv_cart_add((int)zv_post('pid'), zv_post('size'), zv_post('color'), (int)zv_post('qty', '1'), zv_post('variant'));
            zv_json_out(array('ok' => $r === true, 'msg' => $r === true ? 'Added to bag' : $r, 'html' => $r === true ? zv_bag_html() : '', 'counts' => $counts()));
        case 'cart_set':
            $r = zv_cart_set(zv_post('key'), (int)zv_post('qty'));
            zv_json_out(array('ok' => $r === true, 'msg' => $r === true ? '' : $r, 'html' => zv_bag_html(), 'counts' => $counts()));
        case 'coupon':
            $r = zv_coupon_set(zv_post('code'));
            zv_json_out(array('ok' => $r === true, 'msg' => $r === true ? (zv_post('code') === '' ? 'Code removed' : 'Code applied') : $r));
        case 'wish':
            $on = zv_wish_toggle((int)zv_post('pid'));
            zv_json_out(array('ok' => $on !== null, 'on' => (bool)$on, 'msg' => $on === null ? 'Product not found' : ($on ? 'Saved to wishlist' : 'Removed from wishlist'), 'counts' => $counts()));
        case 'quick':
            $p = zv_product_by_id((int)zv_get('id'));
            if (!$p) zv_json_out(array('ok' => false, 'msg' => 'Product not found'));
            $sizes = array(); foreach ($p['sizes'] as $s) { $av = zv_avail($p, $s); $sizes[] = array('name' => $s, 'out' => $av !== null && $av <= 0); }
            zv_json_out(array('ok' => true, 'id' => (int)$p['id'], 'title' => $p['title'], 'price' => zv_price_html($p), 'img' => isset($p['images'][0]) ? $p['images'][0] : '',
                'url' => zv_url(array('p' => $p['slug'])), 'sizes' => $sizes, 'colors' => $p['colors'], 'out' => !$p['in_stock'],
                'variants' => array_map(function ($v) use ($p) { return array('name' => $v['name'], 'price' => zv_money($v['price'] > 0 ? $v['price'] : $p['price'])); }, $p['extra']['variants'])));
        case 'search':
            $q = trim(zv_get('q'));
            if (mb_strlen($q) < 2) zv_json_out(array('ok' => true, 'items' => array()));
            $r = zv_products(array('q' => $q, 'limit' => 6));
            $items = array(); foreach ($r['items'] as $p) $items[] = array('t' => $p['title'], 'u' => zv_url(array('p' => $p['slug'])), 'i' => isset($p['images'][0]) ? $p['images'][0] : '', 'p' => zv_money($p['price']));
            zv_json_out(array('ok' => true, 'items' => $items, 'total' => $r['total'], 'all' => zv_url(array('q' => $q))));
        case 'newsletter':
            $r = zv_newsletter_add(zv_post('email'));
            zv_json_out(array('ok' => $r === true, 'msg' => $r === true ? 'Thank you for subscribing.' : $r));
    }
    zv_json_out(array('ok' => false, 'msg' => 'Unknown request'));
}

// ---------------------------------------------------------------- form posts (PRG)
$formErr = array(); $formVal = array();
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['do'])) {
    $do = zv_post('do');
    if (!zv_csrf_ok(zv_post('csrf'))) { zv_flash('Your session expired. Please try again.', 'err'); zv_redirect(isset($_SERVER['REQUEST_URI']) ? $_SERVER['REQUEST_URI'] : './'); }
    if ($do === 'checkout') {
        if (zv_post('city') === '__other') $_POST['city'] = trim(zv_post('city_other'));
        $r = zv_place_order($_POST);
        if (!empty($r['ok'])) zv_redirect(zv_url(array('order' => $r['order_no'])));
        $formErr = isset($r['errors']) ? $r['errors'] : array('form' => $r['error']);
        $formVal = $_POST;
        $_GET = array('checkout' => '1');
    } elseif ($do === 'login') {
        $r = zv_login(zv_post('id'), zv_post('password'));
        if ($r === true) { $next = zv_post('next'); zv_redirect($next === 'checkout' ? zv_url(array('checkout' => 1)) : zv_url(array('account' => 'me'))); }
        $formErr = array('login' => $r); $formVal = $_POST; $_GET = array('account' => 'login');
    } elseif ($do === 'register') {
        $r = zv_register(zv_post('name'), zv_post('phone'), zv_post('email'), zv_post('password'));
        if ($r === true) { zv_flash('Welcome to ZAVI COLLECTION! Your account is ready.'); zv_redirect(zv_post('next') === 'checkout' ? zv_url(array('checkout' => 1)) : zv_url(array('account' => 'me'))); }
        $formErr = array('register' => $r); $formVal = $_POST; $_GET = array('account' => 'register');
    } elseif ($do === 'logout') {
        zv_logout(); zv_flash('You have been logged out.'); zv_redirect('./');
    } elseif ($do === 'forgot') {
        zv_reset_request(zv_post('email'), strtok(zv_base_url(), '?'));
        zv_flash('If an account exists for that email, we have sent a link to reset your password.');
        zv_redirect(zv_url(array('account' => 'login')));
    } elseif ($do === 'reset') {
        $r = zv_reset_do(zv_post('token'), zv_post('password'));
        if ($r === true) { zv_flash('Your password has been updated.'); zv_redirect(zv_url(array('account' => 'me'))); }
        $formErr = array('reset' => $r); $_GET = array('account' => 'reset', 'token' => zv_post('token'));
    } elseif ($do === 'track') {
        $o = zv_order_lookup(zv_post('order_no'), zv_post('phone'));
        if ($o) { $_SESSION['zv_track'] = $o['order_no']; zv_redirect(zv_url(array('track' => $o['order_no']))); }
        $formErr = array('track' => 'We could not find an order with that number and phone. Please check and try again.'); $formVal = $_POST; $_GET = array('track' => '1');
    }
}

// ---------------------------------------------------------------- route + page data
$cust = zv_customer();
$wish = zv_wish_ids();
$bagCount = zv_cart_count();
$view = 'home'; $title = 'ZAVI COLLECTION | Women & Men Clothing in Pakistan';
$metaDesc = 'ZAVI COLLECTION - ready to wear, unstitched and western clothing for women and men. Cash on delivery all over Pakistan.';
$listing = null; $product = null; $page = null; $order = null;

if (zv_get('p') !== '') {
    $product = zv_product(zv_get('p'));
    if ($product) {
        $view = 'product';
        $title = ($product['meta_title'] !== '' ? $product['meta_title'] : $product['title']) . ' | ZAVI COLLECTION';
        if ($product['meta_desc'] !== '') $metaDesc = $product['meta_desc']; elseif ($product['short_desc'] !== '') $metaDesc = mb_substr($product['short_desc'], 0, 160);
    } else { $view = '404'; http_response_code(404); $title = 'Not found | ZAVI COLLECTION'; }
} elseif (isset($_GET['c']) || isset($_GET['g']) || isset($_GET['q']) || isset($_GET['wishlist'])) {
    $view = 'list';
    $o = array('sort' => zv_get('sort', 'featured'), 'limit' => 24);
    $pg = max(1, (int)zv_get('page', '1')); $o['offset'] = ($pg - 1) * 24; $o['limit'] = 24;
    $c = zv_get('c'); $g = strtolower(zv_get('g')); $q = trim(zv_get('q'));
    $heading = 'ALL PRODUCTS'; $banner = '';
    if (isset($_GET['wishlist'])) { $heading = 'WISHLIST'; }
    if (in_array($c, array('new', 'trending', 'sale'), true)) { $o['src'] = $c; $heading = array('new' => 'NEW ARRIVALS', 'trending' => 'TRENDING', 'sale' => 'SALE')[$c]; if ($o['sort'] === 'featured' && $c === 'new') $o['sort'] = 'new'; }
    elseif ($c !== '' && $c !== 'all') { $o['cat'] = $c; $heading = strtoupper(str_replace('-', ' ', $c)); foreach (zv_categories() as $cat) if ($cat['slug'] === zv_slugify($c)) { $heading = strtoupper($cat['name']); $o['cat'] = $cat['name']; } }
    if (zv_get('sub') !== '') $o['sub'] = zv_get('sub');
    if ($g !== '') { $o['gender'] = $g; $heading = strtoupper($g) . ($c !== '' && $c !== 'all' ? ' - ' . $heading : ''); }
    if ($q !== '') { $o['q'] = mb_substr($q, 0, 80); $heading = 'SEARCH: "' . strtoupper($q) . '"'; }
    $o['sizes'] = array_values(array_filter(array_map('strval', isset($_GET['size']) && is_array($_GET['size']) ? $_GET['size'] : array())));
    $o['colors'] = array_values(array_filter(array_map('strval', isset($_GET['color']) && is_array($_GET['color']) ? $_GET['color'] : array())));
    if (zv_get('min') !== '') $o['min'] = (int)zv_get('min');
    if (zv_get('max') !== '') $o['max'] = (int)zv_get('max');
    if (zv_get('instock') !== '') $o['instock'] = 1;
    // banner: an admin category tile / promo with the same link
    foreach (array_merge($C['cats'], $C['promo2'], $C['promo3']) as $t) {
        $u = isset($t['url']) ? $t['url'] : '';
        if ($u !== '' && ($u === '?' . http_build_query(array_intersect_key($_GET, array('c' => 1, 'g' => 1, 'q' => 1))))) { $banner = isset($t['img']) ? $t['img'] : ''; break; }
    }
    if (isset($_GET['wishlist'])) {
        $items = array();
        foreach ($wish as $id) { $p = zv_product_by_id($id); if ($p) $items[] = $p; }
        $listing = array('items' => $items, 'total' => count($items), 'facets' => null);
    } else {
        $listing = zv_products($o);
        $listing['facets'] = zv_facets($o);
    }
    $listing['o'] = $o; $listing['heading'] = $heading; $listing['page'] = $pg; $listing['banner'] = $banner;
    $title = ucwords(strtolower($heading)) . ' | ZAVI COLLECTION';
} elseif (isset($_GET['checkout'])) {
    $view = 'checkout'; $title = 'Checkout | ZAVI COLLECTION';
} elseif (zv_get('order') !== '') {
    $no = zv_get('order');
    $order = zv_order_by_no($no);
    $mine = $order && ((isset($_SESSION['zv_last_order']) && $_SESSION['zv_last_order'] === $no) || ($cust && (int)$order['customer_id'] === (int)$cust['id']));
    if (!$mine) $order = null;
    $view = $order ? 'done' : '404'; $title = 'Thank you | ZAVI COLLECTION';
} elseif (isset($_GET['account'])) {
    $a = zv_get('account');
    if ($a === 'reset') $view = 'reset';
    elseif ($a === 'forgot') $view = 'forgot';
    elseif ($cust && $a !== 'login' && $a !== 'register') $view = 'account';
    else $view = 'login';
    $title = 'My Account | ZAVI COLLECTION';
} elseif (isset($_GET['track'])) {
    $view = 'track'; $title = 'Track My Order | ZAVI COLLECTION';
    $t = zv_get('track');
    if ($t !== '' && $t !== '1' && isset($_SESSION['zv_track']) && $_SESSION['zv_track'] === $t) $order = zv_order_by_no($t);
} elseif (isset($_GET['bag'])) {
    $view = 'bag'; $title = 'Shopping Bag | ZAVI COLLECTION';
} elseif (zv_get('page') !== '' && isset($C['pages'][zv_get('page')])) {
    $view = 'page'; $page = $C['pages'][zv_get('page')]; $page['key'] = zv_get('page'); $title = $page['title'] . ' | ZAVI COLLECTION';
} elseif (count($_GET) && !isset($_GET['fbclid']) && !isset($_GET['utm_source']) && !isset($_GET['srsltid'])) {
    $view = '404'; http_response_code(404); $title = 'Not found | ZAVI COLLECTION';
}
$flash = zv_flash();
$csrf = zv_csrf();
$v = filemtime(__DIR__ . '/assets/store.css') . filemtime(__DIR__ . '/assets/store.js');
?><!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<title><?= zv_h($title) ?></title>
<meta name="description" content="<?= zv_h($metaDesc) ?>">
<meta name="csrf" content="<?= zv_h($csrf) ?>">
<meta name="theme-color" content="#ffffff">
<?php if ($view === 'product'): ?>
<meta property="og:title" content="<?= zv_h($product['title']) ?>"><meta property="og:type" content="product">
<?php if (!empty($product['images'][0])): ?><meta property="og:image" content="<?= zv_h($product['images'][0]) ?>"><?php endif; ?>
<?php endif; ?>
<?php if (in_array($view, array('checkout', 'done', 'account', 'login', 'reset', 'forgot', 'track', 'bag'), true)): ?><meta name="robots" content="noindex"><?php endif; ?>
<link rel="icon" href="imgs/fav.png">
<link rel="preconnect" href="https://fonts.googleapis.com"><link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Cormorant+Garamond:wght@500;600;700&family=Great+Vibes&display=swap" rel="stylesheet">
<link rel="stylesheet" href="assets/store.css?v=<?= $v ?>">
</head>
<body class="v-<?= zv_h($view) ?>">
<a class="skip" href="#main">Skip to content</a>

<?php // ---------------------------------------------------------------- utility bar, category bar, header (junaidjamshed layout)
$curQ = isset($_SERVER['QUERY_STRING']) ? '?' . $_SERVER['QUERY_STRING'] : '';
$navLink = function ($n, $extra = '') use ($curQ) {
    $u = zv_safe_url($n['url']); $on = $curQ !== '' && $curQ === $u;
    return '<a href="' . zv_h($u) . '"' . ($on ? ' class="on" aria-current="page"' : '') . '>' . zv_h($n['label']) . $extra . '</a>';
};
$flag = '<svg width="20" height="14" viewBox="0 0 30 20" aria-hidden="true"><rect width="30" height="20" fill="#01411c"/><rect width="7.5" height="20" fill="#fff"/><circle cx="19" cy="10" r="5.2" fill="#fff"/><circle cx="20.6" cy="8.9" r="4.6" fill="#01411c"/><path d="m22.4 5.6.5 1.6 1.6-.1-1.3 1 .6 1.5-1.4-.9-1.2 1.1.4-1.6-1.4-.8 1.7-.1z" fill="#fff"/></svg>';
$logoHtml = zv_img($C['logo_img']) !== '' ? '<img src="' . zv_h($C['logo_img']) . '" alt="ZAVI COLLECTION">'
    : '<b>' . zv_h($C['logo_text']) . '</b>' . ($C['logo_sub'] !== '' ? '<small>' . zv_h($C['logo_sub']) . '</small>' : ''); ?>
<div class="util"><div class="util-in">
  <?php if ($cust): ?><a href="?account=me">MY ACCOUNT</a><?php else: ?><a href="?account=login">SIGN IN</a><?php endif; ?>
  <a href="?track=1">TRACK ORDER</a>
</div></div>
<nav class="catbar" aria-label="Shop for"><div class="catbar-in"><?php foreach ($C['topnav'] as $n) echo $navLink($n); ?></div></nav>
<header class="hdr" id="hdr">
  <div class="hdr-in">
    <div class="hdr-l">
      <button type="button" class="hbtn hbtn-menu" data-open="menu" aria-label="Open menu" aria-controls="menu" aria-expanded="false"><?= zv_icon('menu', 24) ?><span>MENU</span></button>
      <nav class="gnav" aria-label="Shop for"><?php foreach ($C['topnav'] as $n) echo $navLink($n); ?></nav>
    </div>
    <a href="./" class="logo" aria-label="ZAVI COLLECTION home"><?= $logoHtml ?></a>
    <div class="hdr-r">
      <button type="button" class="hbtn" data-open="search" aria-label="Search" aria-controls="search" aria-expanded="false"><?= zv_icon('search', 23) ?><span>SEARCH</span></button>
      <a class="hbtn hbtn-wish" href="?wishlist=1" aria-label="Wishlist"><?= zv_icon('heart', 23) ?><span>WISHLIST</span><i class="cnt" data-count="wish"><?= count($wish) ?></i></a>
      <button type="button" class="hbtn" data-open="bag" aria-label="Shopping bag" aria-controls="bag" aria-expanded="false"><?= zv_icon('bag', 23) ?><span>BAG</span><i class="cnt" data-count="bag"><?= (int)$bagCount ?></i></button>
    </div>
  </div>
  <?php if ($C['catnav']): ?>
  <nav class="cnav" aria-label="Categories"><span class="cnav-loc"><?= $flag ?> PAK</span><div class="cnav-in"><?php foreach ($C['catnav'] as $n) echo $navLink($n); ?></div></nav>
  <?php endif; ?>
  <div class="search" id="search" hidden>
    <form class="search-f" action="./" method="get" role="search">
      <?= zv_icon('search', 20) ?>
      <input type="search" name="q" id="searchInput" placeholder="Search for kurta, co-ords, lawn..." autocomplete="off" aria-label="Search products" value="<?= zv_h(zv_get('q')) ?>">
      <button type="button" class="search-x" data-close="search" aria-label="Close search"><?= zv_icon('close', 20) ?></button>
    </form>
    <div class="search-res" id="searchRes" aria-live="polite"></div>
    <div class="search-pop">
      <span>POPULAR</span>
      <?php foreach (array_slice($C['cats'], 0, 6) as $t): ?><a href="<?= zv_h(zv_safe_url($t['url'])) ?>"><?= zv_h($t['title']) ?></a><?php endforeach; ?>
    </div>
  </div>
</header>

<?php // ---------------------------------------------------------------- full-screen menu (mobile) / drawers ?>
<div class="scrim" id="scrim" hidden></div>
<aside class="drawer drawer-l menu" id="menu" aria-label="Menu" hidden>
  <div class="menu-h"><a href="./" class="logo"><?= $logoHtml ?></a><button type="button" data-close="menu" aria-label="Close menu"><?= zv_icon('close', 24) ?></button></div>
  <nav class="menu-g" aria-label="Shop for"><?php foreach ($C['topnav'] as $n) echo $navLink($n); ?></nav>
  <?php if ($C['cats']): ?>
  <div class="menu-tiles"><?php foreach ($C['cats'] as $t): ?><a href="<?= zv_h(zv_safe_url($t['url'])) ?>"><span class="mt-img"><?php if (zv_img($t['img']) !== ''): ?><img src="<?= zv_h($t['img']) ?>" alt="" loading="lazy"><?php endif; ?></span><span class="mt-t"><?= zv_h($t['title']) ?></span></a><?php endforeach; ?></div>
  <?php endif; ?>
  <nav class="menu-nav" aria-label="Categories">
    <?php foreach ($C['catnav'] as $n) echo $navLink($n, zv_icon('chev', 16)); ?>
    <?php $cats = zv_categories(); $catsOn = array_filter($cats, function ($c) { return $c['product_count'] > 0; }); if ($catsOn): ?>
    <details class="menu-sub"><summary>ALL CATEGORIES<?= zv_icon('plus', 16) ?></summary>
      <?php foreach ($catsOn as $cat): ?><a href="<?= zv_h(zv_url(array('c' => $cat['slug']))) ?>"><?= zv_h($cat['name']) ?></a><?php endforeach; ?>
      <a href="?c=all">View all</a>
    </details>
    <?php endif; ?>
  </nav>
  <div class="menu-acc">
    <b><?= $cust ? 'HELLO, ' . zv_h(mb_strtoupper(explode(' ', $cust['name'])[0])) : 'SIGN UP/LOG IN ACCOUNT' ?></b>
    <a href="?wishlist=1">WISHLIST</a>
    <a href="<?= $cust ? '?account=me' : '?account=login' ?>">ACCOUNT</a>
    <a href="?track=1">TRACK MY ORDER</a>
  </div>
  <?php if ($C['contact']['phone'] !== ''): ?><div class="menu-help"><b>NEED HELP?</b><span>CALL US: <a href="tel:<?= zv_h(preg_replace('/[^0-9+]/', '', $C['contact']['phone'])) ?>"><?= zv_h($C['contact']['phone']) ?></a></span></div><?php endif; ?>
</aside>
<aside class="drawer drawer-r" id="bag" aria-label="Shopping bag" hidden>
  <div class="drawer-h"><b>SHOPPING BAG (<span data-count="bag"><?= (int)$bagCount ?></span>)</b><button type="button" data-close="bag" aria-label="Close bag"><?= zv_icon('close', 22) ?></button></div>
  <div class="bag-body" id="bagBody"><div class="spin"></div></div>
</aside>
<div class="sheet" id="quick" role="dialog" aria-modal="true" aria-label="Quick add" hidden></div>
<div class="toast" id="toast" role="status" aria-live="polite"></div>

<main id="main">
<?php if ($flash): ?><div class="flash flash-<?= zv_h($flash[1]) ?>" role="status"><?= zv_h($flash[0]) ?></div><?php endif; ?>

<?php
// ================================================================ HOME
if ($view === 'home'):
    $all = zv_products(array('limit' => 1));
    $hasProducts = $all['total'] > 0;
    foreach ($C['sections'] as $sec):
        if (in_array($sec, $C['hidden'], true)) continue;

        if ($sec === 'hero'): $h = $C['hero']; if (zv_img($h['img']) === '' && zv_img($h['img_m']) === '') continue; ?>
<section class="hero hero-<?= zv_h($h['pos']) ?>">
  <a href="<?= zv_h(zv_safe_url($h['url'])) ?>" class="hero-a">
    <picture>
      <?php if (zv_img($h['img_m']) !== ''): ?><source media="(max-width: 767px)" srcset="<?= zv_h($h['img_m']) ?>"><?php endif; ?>
      <img src="<?= zv_h(zv_img($h['img']) !== '' ? $h['img'] : $h['img_m']) ?>" alt="<?= zv_h(trim($h['script'] . ' ' . $h['title'])) ?>" fetchpriority="high">
    </picture>
    <div class="hero-txt">
      <?php if ($h['script'] !== ''): ?><span class="hero-script"><?= zv_h($h['script']) ?></span><?php endif; ?>
      <?php if ($h['title'] !== ''): ?><span class="hero-title"><?= zv_h($h['title']) ?></span><?php endif; ?>
      <?php if ($h['text'] !== ''): ?><span class="hero-text"><?= zv_h($h['text']) ?></span><?php endif; ?>
      <span class="hero-orn" aria-hidden="true">&#10045;</span>
      <?php if ($h['btn'] !== ''): ?><span class="hero-btn"><?= zv_h($h['btn']) ?></span><?php endif; ?>
    </div>
  </a>
</section>

<?php elseif ($sec === 'cats' && $C['cats']): ?>
<section class="sec sec-cats">
  <h2 class="sec-t"><?= zv_h($C['cats_title']) ?></h2>
  <div class="slider cat-slider" data-slider>
    <?php foreach ($C['cats'] as $t): ?>
    <a class="cat" href="<?= zv_h(zv_safe_url($t['url'])) ?>">
      <span class="cat-img"><?php if (zv_img($t['img']) !== ''): ?><img src="<?= zv_h($t['img']) ?>" alt="" loading="lazy" decoding="async"><?php endif; ?></span>
      <span class="cat-t"><?= zv_h($t['title']) ?></span>
    </a>
    <?php endforeach; ?>
  </div>
  <div class="dots" aria-hidden="true"></div>
</section>

<?php elseif ($sec === 'video'): $vd = $C['video']; if (zv_img($vd['src']) === '' && zv_img($vd['poster']) === '') continue; ?>
<section class="vid">
  <?php if (zv_img($vd['src']) !== ''): ?>
  <video class="vid-m" autoplay muted loop playsinline preload="metadata" poster="<?= zv_h(zv_img($vd['poster'])) ?>"><source src="<?= zv_h($vd['src']) ?>"></video>
  <button type="button" class="vid-snd" aria-label="Turn sound on" aria-pressed="false"><?= zv_icon('mute', 22) ?></button>
  <?php else: ?><img class="vid-m" src="<?= zv_h($vd['poster']) ?>" alt="" loading="lazy"><?php endif; ?>
  <a class="vid-txt" href="<?= zv_h(zv_safe_url($vd['url'])) ?>">
    <?php if ($vd['kicker'] !== ''): ?><span class="vid-k"><?= zv_h($vd['kicker']) ?></span><?php endif; ?>
    <span class="vid-t"><?= zv_h($vd['title']) ?></span>
    <?php if ($vd['btn'] !== ''): ?><span class="vid-b"><?= zv_h($vd['btn']) ?></span><?php endif; ?>
  </a>
</section>

<?php elseif ($sec === 'trending' && $hasProducts):
        $tabs = array();
        foreach ($C['trending_tabs'] as $tb) { $r = zv_products(array('src' => $tb['src'], 'limit' => 9, 'sort' => $tb['src'] === 'new' ? 'new' : 'featured')); if ($r['items']) $tabs[] = array('t' => $tb, 'items' => $r['items']); }
        if (!$tabs) { $r = zv_products(array('limit' => 9, 'sort' => 'new')); $tabs[] = array('t' => array('label' => 'New In', 'src' => 'all'), 'items' => $r['items']); } ?>
<section class="sec sec-prod">
  <div class="sec-h">
    <h2 class="sec-t"><?= zv_h($C['trending_title']) ?></h2>
    <?php if (count($tabs) > 1): ?><div class="tabs" role="tablist">
      <?php foreach ($tabs as $i => $tb): ?><button type="button" role="tab" id="tt<?= $i ?>" aria-controls="tp<?= $i ?>" aria-selected="<?= $i ? 'false' : 'true' ?>"<?= $i ? '' : ' class="on"' ?>><?= zv_h($tb['t']['label']) ?></button><?php endforeach; ?>
    </div><?php endif; ?>
    <a class="see-top" href="<?= zv_h(zv_src_url($tabs[0]['t']['src'])) ?>" data-see>SEE ALL</a>
  </div>
  <?php foreach ($tabs as $i => $tb): ?>
  <div class="tabp" role="tabpanel" id="tp<?= $i ?>" aria-labelledby="tt<?= $i ?>"<?= $i ? ' hidden' : '' ?>>
    <div class="slider prod-row" data-slider><?php foreach ($tb['items'] as $p) echo zv_card($p, $wish); ?></div>
    <div class="dots" aria-hidden="true"></div>
    <div class="see"><a href="<?= zv_h(zv_src_url($tb['t']['src'])) ?>">SEE ALL</a></div>
  </div>
  <?php endforeach; ?>
</section>

<?php elseif (($sec === 'promo2' || $sec === 'promo3') && $C[$sec]): ?>
<section class="promo promo-<?= $sec === 'promo2' ? '2' : '3' ?>">
  <?php foreach ($C[$sec] as $t): ?>
  <a class="promo-it" href="<?= zv_h(zv_safe_url($t['url'])) ?>">
    <?php if (zv_img($t['img']) !== ''): ?><img src="<?= zv_h($t['img']) ?>" alt="" loading="lazy" decoding="async"><?php endif; ?>
    <span class="promo-txt"><b><?= zv_h($t['title']) ?></b><?php if (!empty($t['sub'])): ?><em><?= zv_h($t['sub']) ?></em><?php endif; ?><span>SHOP NOW</span></span>
  </a>
  <?php endforeach; ?>
</section>

<?php elseif ($sec === 'fits' && $hasProducts):
        $r = zv_products(array('src' => $C['fits_src'], 'limit' => 9));
        if (!$r['items']) $r = zv_products(array('limit' => 9, 'sort' => 'featured'));
        if (!$r['items']) continue; ?>
<section class="sec sec-prod">
  <div class="sec-h"><h2 class="sec-t"><?= zv_h($C['fits_title']) ?></h2><a class="see-top" href="<?= zv_h(zv_src_url($C['fits_src'])) ?>">SEE ALL</a></div>
  <div class="slider prod-row" data-slider><?php foreach ($r['items'] as $p) echo zv_card($p, $wish); ?></div>
  <div class="dots" aria-hidden="true"></div>
  <div class="see"><a href="<?= zv_h(zv_src_url($C['fits_src'])) ?>">SEE ALL</a></div>
</section>

<?php elseif ($sec === 'locator'): $lc = $C['locator']; if ($lc['mode'] === 'off') continue; ?>
<section class="loc">
  <a href="<?= zv_h(zv_safe_url($lc['url'])) ?>">
    <?php if (zv_img($lc['img']) !== ''): ?><img src="<?= zv_h($lc['img']) ?>" alt="" loading="lazy"><?php endif; ?>
    <span class="loc-txt"><b><?= zv_h($lc['title']) ?></b><?php if ($lc['text'] !== ''): ?><em><?= zv_h($lc['text']) ?></em><?php endif; ?></span>
  </a>
</section>

<?php elseif ($sec === 'newsletter'): /* rendered with the footer below */ endif;
    endforeach;
    if (!$hasProducts): ?>
<section class="sec empty-note"><p>New styles are on their way. Products added in the admin panel will appear here automatically.</p></section>
<?php endif;

// ================================================================ LISTING
elseif ($view === 'list'):
    $L = $listing; $o = $L['o']; $f = $L['facets'];
    $keep = array_intersect_key($_GET, array('c' => 1, 'g' => 1, 'q' => 1, 'sub' => 1, 'wishlist' => 1));
    $active = count($o['sizes']) + count($o['colors']) + (isset($o['min']) ? 1 : 0) + (isset($o['max']) ? 1 : 0) + (!empty($o['instock']) ? 1 : 0); ?>
<?php if (zv_img($L['banner']) !== ''): ?><div class="list-ban"><img src="<?= zv_h($L['banner']) ?>" alt=""><h1><?= zv_h($L['heading']) ?></h1></div><?php endif; ?>
<section class="list">
  <div class="list-h">
    <?php if (zv_img($L['banner']) === ''): ?><h1 class="list-t"><?= zv_h($L['heading']) ?></h1><?php endif; ?>
    <p class="list-n"><?= (int)$L['total'] ?> <?= $L['total'] === 1 ? 'item' : 'items' ?></p>
  </div>
  <?php if ($f): ?>
  <form class="tools" method="get" action="./" id="sortForm">
    <?php foreach ($keep as $k => $val) if (is_string($val)) echo '<input type="hidden" name="' . zv_h($k) . '" value="' . zv_h($val) . '">'; ?>
    <?php foreach ($o['sizes'] as $s) echo '<input type="hidden" name="size[]" value="' . zv_h($s) . '">'; foreach ($o['colors'] as $s) echo '<input type="hidden" name="color[]" value="' . zv_h($s) . '">'; ?>
    <?php foreach (array('min', 'max', 'instock') as $k) if (zv_get($k) !== '') echo '<input type="hidden" name="' . $k . '" value="' . zv_h(zv_get($k)) . '">'; ?>
    <button type="button" class="tool-btn" data-open="filters" aria-controls="filters" aria-expanded="false"><?= zv_icon('filter', 18) ?> FILTER<?= $active ? ' (' . $active . ')' : '' ?></button>
    <label class="tool-sort"><span class="sr">Sort by</span>
      <select name="sort" onchange="this.form.submit()">
        <?php foreach (array('featured' => 'Featured', 'new' => 'Newest', 'price_asc' => 'Price: Low to High', 'price_desc' => 'Price: High to Low', 'name' => 'Name A-Z') as $k => $lbl): ?>
        <option value="<?= $k ?>"<?= $o['sort'] === $k ? ' selected' : '' ?>><?= $lbl ?></option><?php endforeach; ?>
      </select>
    </label>
  </form>
  <?php endif; ?>
  <?php if ($L['items']): ?>
  <div class="grid"><?php foreach ($L['items'] as $p) echo zv_card($p, $wish); ?></div>
  <?php if ($f && $L['total'] > $L['page'] * 24): ?><div class="more"><a class="btn btn-o" href="<?= zv_h(zv_url(array_merge($_GET, array('page' => $L['page'] + 1)))) ?>">LOAD MORE</a></div><?php endif; ?>
  <?php else: ?>
  <div class="none"><p><?= isset($_GET['wishlist']) ? 'Your wishlist is empty. Tap the heart on any product to save it here.' : 'No products match your selection.' ?></p>
    <a class="btn" href="<?= $active ? zv_h(zv_url($keep)) : '?c=new' ?>"><?= $active ? 'CLEAR FILTERS' : 'SHOP NEW IN' ?></a></div>
  <?php endif; ?>
</section>
<?php if ($f): ?>
<aside class="drawer drawer-r" id="filters" aria-label="Filters" hidden>
  <div class="drawer-h"><b>FILTER</b><button type="button" data-close="filters" aria-label="Close filters"><?= zv_icon('close', 22) ?></button></div>
  <form method="get" action="./" class="filt">
    <?php foreach ($keep as $k => $val) if (is_string($val) && $k !== 'c') echo '<input type="hidden" name="' . zv_h($k) . '" value="' . zv_h($val) . '">'; ?>
    <input type="hidden" name="sort" value="<?= zv_h($o['sort']) ?>">
    <?php if ($f['cats']): ?>
    <details open><summary>CATEGORY</summary><div class="filt-opts">
      <label class="chip"><input type="radio" name="c" value="<?= zv_h(in_array(zv_get('c'), array('new', 'sale', 'trending'), true) ? zv_get('c') : 'all') ?>"<?= empty($o['cat']) ? ' checked' : '' ?>><span>All</span></label>
      <?php foreach ($f['cats'] as $ct): ?><label class="chip"><input type="radio" name="c" value="<?= zv_h(zv_slugify($ct['category'])) ?>"<?= !empty($o['cat']) && strcasecmp($o['cat'], $ct['category']) === 0 ? ' checked' : '' ?>><span><?= zv_h($ct['category']) ?> (<?= (int)$ct['n'] ?>)</span></label><?php endforeach; ?>
    </div></details>
    <?php elseif (isset($keep['c'])): ?><input type="hidden" name="c" value="<?= zv_h($keep['c']) ?>"><?php endif; ?>
    <?php if ($f['sizes']): ?>
    <details open><summary>SIZE</summary><div class="filt-opts">
      <?php foreach ($f['sizes'] as $s): ?><label class="chip"><input type="checkbox" name="size[]" value="<?= zv_h($s) ?>"<?= in_array($s, $o['sizes'], true) ? ' checked' : '' ?>><span><?= zv_h($s) ?></span></label><?php endforeach; ?>
    </div></details>
    <?php endif; ?>
    <?php if ($f['colors']): ?>
    <details open><summary>COLOUR</summary><div class="filt-opts">
      <?php foreach ($f['colors'] as $n => $hx): ?><label class="chip chip-c"><input type="checkbox" name="color[]" value="<?= zv_h($n) ?>"<?= in_array($n, $o['colors'], true) ? ' checked' : '' ?>><span><i style="background:<?= zv_h($hx) ?>"></i><?= zv_h($n) ?></span></label><?php endforeach; ?>
    </div></details>
    <?php endif; ?>
    <details open><summary>PRICE (PKR)</summary><div class="filt-price">
      <label>Min<input type="number" name="min" inputmode="numeric" min="0" placeholder="<?= (int)$f['min'] ?>" value="<?= zv_h(zv_get('min')) ?>"></label>
      <label>Max<input type="number" name="max" inputmode="numeric" min="0" placeholder="<?= (int)$f['max'] ?>" value="<?= zv_h(zv_get('max')) ?>"></label>
    </div></details>
    <details open><summary>AVAILABILITY</summary><div class="filt-opts">
      <label class="chip"><input type="checkbox" name="instock" value="1"<?= !empty($o['instock']) ? ' checked' : '' ?>><span>In stock only</span></label>
    </div></details>
    <div class="filt-act"><a class="btn btn-o" href="<?= zv_h(zv_url($keep)) ?>">CLEAR</a><button class="btn" type="submit">APPLY</button></div>
  </form>
</aside>
<?php endif;

// ================================================================ PRODUCT
// Everything the admin set in admin.php > New Post is shown here (JJ-style layout):
// variants, quantity discounts, promo codes / offer, WhatsApp order, rich description + images,
// key features, specifications, highlights, legal note, related products and reviews.
elseif ($view === 'product'):
    $p = $product; $X = $p['extra']; $on = in_array((int)$p['id'], $wish, true);
    $colors = $p['colors']; $oneColor = count($colors) === 1;
    $vars = $X['variants']; $oneVar = count($vars) === 1;
    $promos = zv_live_promos($p);
    $rv = zv_reviews($p['slug']);
    $relItems = array(); $relIds = array((int)$p['id'] => 1);
    foreach ($X['related'] as $rs) { $rp = zv_product($rs); if ($rp && !isset($relIds[(int)$rp['id']])) { $relItems[] = $rp; $relIds[(int)$rp['id']] = 1; } }
    foreach (array(array('cat' => $p['category'] !== '' ? $p['category'] : null), array('sort' => 'new')) as $ro) {
        if (count($relItems) >= 8) break;
        $r2 = zv_products($ro + array('exclude' => $p['id'], 'limit' => 12));
        foreach ($r2['items'] as $rp) { if (count($relItems) >= 8) break; if (!isset($relIds[(int)$rp['id']])) { $relItems[] = $rp; $relIds[(int)$rp['id']] = 1; } }
    }
    $waText = rawurlencode('Assalam o Alaikum, I would like to order: ' . $p['title'] . ' (' . zv_money($p['price']) . ') ' . strtok(zv_base_url(), '?') . '?p=' . $p['slug']);
    $waUrl = $X['whatsapp'];
    if ($waUrl !== '' && preg_match('/^\+?[0-9][0-9 -]{7,}$/', $waUrl)) $waUrl = 'https://wa.me/' . preg_replace('/\D/', '', $waUrl) . '?text=' . $waText;
    if ($waUrl === '' && preg_replace('/\D/', '', $C['contact']['whatsapp']) !== '') $waUrl = 'https://wa.me/' . preg_replace('/\D/', '', $C['contact']['whatsapp']) . '?text=' . $waText;
    if ($waUrl !== '' && !preg_match('~^https://(wa\.me|api\.whatsapp\.com|chat\.whatsapp\.com|web\.whatsapp\.com)/~i', $waUrl)) $waUrl = '';
    $stars = function ($r) { $w = max(0, min(100, $r * 20)); return '<span class="stars" role="img" aria-label="' . zv_h(number_format($r, 1)) . ' out of 5"><span style="width:' . $w . '%">&#9733;&#9733;&#9733;&#9733;&#9733;</span>&#9733;&#9733;&#9733;&#9733;&#9733;</span>'; };
    // description + detail images, placed where the admin chose (top / inline / bottom)
    $detail = $X['detail_html']; $imgs = array();
    foreach ($X['detail_images'] as $i => $di) $imgs[] = '<figure class="dimg"><img src="' . zv_h($di) . '" alt="' . zv_h($p['title']) . ' - detail ' . ($i + 1) . '" loading="lazy"></figure>';
    if ($imgs) {
        if ($X['detail_img_pos'] === 'top') $detail = implode('', $imgs) . $detail;
        elseif ($X['detail_img_pos'] === 'inline' && substr_count(strtolower($detail), '</p>') > 1) {
            $parts = preg_split('~(</p>)~i', $detail, -1, PREG_SPLIT_DELIM_CAPTURE); $chunks = array(); $buf = '';
            foreach ($parts as $pt) { $buf .= $pt; if (strtolower($pt) === '</p>') { $chunks[] = $buf; $buf = ''; } }
            if ($buf !== '') $chunks[] = $buf;
            $step = max(1, (int)floor(count($chunks) / count($imgs))); $detail = ''; $k = 0;
            foreach ($chunks as $ci => $ch) { $detail .= $ch; if (($ci + 1) % $step === 0 && $k < count($imgs)) $detail .= $imgs[$k++]; }
            while ($k < count($imgs)) $detail .= $imgs[$k++];
        } else $detail .= implode('', $imgs);
    }
    $legal = array('ecommerce' => 'This product is intended for lawful use only. Product images are for illustration purposes. Actual product may vary slightly. ZAVI COLLECTION is not liable for any misuse. Returns are subject to our return policy. All prices include applicable taxes.',
        'electric' => 'This product is intended for legal use only. Users are responsible for complying with all local laws and regulations. Product images are for illustration purposes.',
        'medicine' => 'Please consult a qualified professional before use. Product images are for illustration purposes.');
    $legalText = isset($legal[$X['legal']]) ? $legal[$X['legal']] : ''; ?>
<nav class="crumbs" aria-label="Breadcrumb"><a href="./">Home</a><?php if ($p['category'] !== ''): ?> / <a href="<?= zv_h(zv_url(array('c' => zv_slugify($p['category'])))) ?>"><?= zv_h($p['category']) ?></a><?php endif; ?> / <span><?= zv_h($p['title']) ?></span></nav>
<?php if ($X['offer']): ?><div class="offer-bar"><?= zv_h($X['offer']['text']) ?><?php if ($X['offer']['code'] !== ''): ?> &middot; CODE <b><?= zv_h($X['offer']['code']) ?></b><?php endif; ?></div><?php endif; ?>
<?php if ($promos): $tp = $promos[0]; ?>
<div class="deal" data-deal="<?= (int)$tp['expires'] ?>">USE CODE <b><?= zv_h($tp['code']) ?></b> FOR <?= (int)$tp['percent'] ?>% OFF AT CHECKOUT<?php if ($tp['expires']): ?> <span class="deal-t">&middot; ENDS IN <b data-left>--:--:--</b></span><?php endif; ?></div>
<?php endif; ?>
<section class="pdp">
  <div class="gal<?= count($p['images']) > 1 ? '' : ' gal-one' ?>" data-gallery>
    <div class="gal-main slider" data-slider>
      <?php if ($p['images']): foreach ($p['images'] as $i => $im): ?>
      <figure class="gal-it"><img src="<?= zv_h($im) ?>" alt="<?= zv_h($p['title']) ?> - photo <?= $i + 1 ?>"<?= $i ? ' loading="lazy"' : ' fetchpriority="high"' ?> decoding="async"></figure>
      <?php endforeach; else: ?><figure class="gal-it"><span class="noimg">ZAVI</span></figure><?php endif; ?>
    </div>
    <?php if (count($p['images']) > 1): ?>
    <div class="dots" aria-hidden="true"></div>
    <div class="gal-thumbs"><?php foreach ($p['images'] as $i => $im): ?><button type="button" data-go="<?= $i ?>" aria-label="Show photo <?= $i + 1 ?>"<?= $i ? '' : ' class="on"' ?>><img src="<?= zv_h($im) ?>" alt="" loading="lazy"></button><?php endforeach; ?></div>
    <?php endif; ?>
  </div>
  <div class="pi">
    <div class="pi-tags"><?php if (zv_is_new_row($p) && $p['in_stock']): ?><span class="pi-tag">NEW IN</span><?php endif; ?><?php if ($X['badge'] !== ''): ?><span class="pi-tag pi-badge"><?= zv_h($X['badge']) ?></span><?php endif; ?></div>
    <h1 class="pi-t"><?= zv_h($p['title']) ?></h1>
    <?php if ($rv['count']): ?><a class="pi-rate" href="#reviews"><?= $stars($rv['avg']) ?> <b><?= zv_h(number_format($rv['avg'], 1)) ?></b> (<?= (int)$rv['count'] ?> <?= $rv['count'] === 1 ? 'review' : 'reviews' ?>)</a><?php endif; ?>
    <?php if ($p['sku'] !== ''): ?><p class="pi-sku">SKU: <?= zv_h($p['sku']) ?></p><?php endif; ?>
    <div class="pi-p" id="piPrice"><?= zv_price_html($p) ?></div>
    <p class="pi-tax">Price includes all taxes. Free delivery &middot; Cash on Delivery.</p>
    <form class="buy" id="buyForm" data-pid="<?= (int)$p['id'] ?>" data-tiers="<?= zv_h(zv_json($X['tiers'])) ?>" data-base="<?= (int)$p['price'] ?>" onsubmit="return false">
      <?php if ($vars): ?>
      <fieldset class="opt"><legend>SELECT OPTION: <b id="varName"><?= $oneVar ? zv_h($vars[0]['name']) : 'Select' ?></b></legend>
        <div class="vr"><?php foreach ($vars as $vi => $v): $vp = $v['price'] > 0 ? $v['price'] : (int)$p['price']; ?>
          <label><input type="radio" name="variant" value="<?= zv_h($v['name']) ?>" data-price="<?= (int)$vp ?>" data-old="<?= (int)$v['old_price'] ?>" data-img="<?= zv_h($v['preview'] !== '' ? $v['preview'] : $v['image']) ?>"<?= $oneVar ? ' checked' : '' ?>>
            <span><?php if ($v['image'] !== ''): ?><img src="<?= zv_h($v['image']) ?>" alt="" loading="lazy"><?php endif; ?><em><?= zv_h($v['name']) ?></em><small><?= zv_money($vp) ?></small></span></label>
        <?php endforeach; ?></div>
      </fieldset>
      <?php endif; ?>
      <?php if ($colors): ?>
      <fieldset class="opt"><legend>COLOUR: <b id="colName"><?= $oneColor ? zv_h($colors[0]['name']) : 'Select' ?></b></legend>
        <div class="sw"><?php foreach ($colors as $c): ?><label><input type="radio" name="color" value="<?= zv_h($c['name']) ?>"<?= $oneColor ? ' checked' : '' ?>><span style="background:<?= zv_h($c['hex']) ?>" title="<?= zv_h($c['name']) ?>"></span><i class="sr"><?= zv_h($c['name']) ?></i></label><?php endforeach; ?></div>
      </fieldset>
      <?php endif; ?>
      <?php if ($p['sizes']): ?>
      <fieldset class="opt"><legend>SIZE: <b id="sizeName">Select</b></legend>
        <button type="button" class="sg-link" data-open="sizeguide" aria-controls="sizeguide" aria-expanded="false">SIZE GUIDE</button>
        <div class="sz"><?php foreach ($p['sizes'] as $s): $av = zv_avail($p, $s); $out = $av !== null && $av <= 0; ?>
          <label class="<?= $out ? 'out' : '' ?>"><input type="radio" name="size" value="<?= zv_h($s) ?>"<?= $out ? ' disabled' : '' ?>><span><?= zv_h($s) ?></span></label><?php endforeach; ?></div>
        <?php foreach ($p['sizes'] as $s) { $av = zv_avail($p, $s); if ($av !== null && $av > 0 && $av <= 3) { echo '<p class="low" data-low="' . zv_h($s) . '" hidden>Only ' . (int)$av . ' left in ' . zv_h($s) . '</p>'; } } ?>
      </fieldset>
      <?php endif; ?>
      <?php if ($X['tiers']): ?>
      <fieldset class="opt"><legend>BUY MORE, SAVE MORE</legend>
        <div class="tiers"><button type="button" data-tq="1"><b>1 PIECE</b><small>Regular price</small></button><?php foreach ($X['tiers'] as $t): ?><button type="button" data-tq="<?= (int)$t['count'] ?>"><b><?= (int)$t['count'] ?> PIECES</b><small>SAVE <?= zv_h(rtrim(rtrim(number_format($t['discount'], 1), '0'), '.')) ?>%</small></button><?php endforeach; ?></div>
      </fieldset>
      <?php endif; ?>
      <div class="buy-row">
        <div class="qty qty-l"><button type="button" data-step="-1" aria-label="Decrease quantity"><?= zv_icon('minus', 14) ?></button><input type="number" name="qty" value="1" min="1" max="10" inputmode="numeric" aria-label="Quantity"><button type="button" data-step="1" aria-label="Increase quantity"><?= zv_icon('plus', 14) ?></button></div>
        <button type="button" class="pi-wish<?= $on ? ' on' : '' ?>" data-wish="<?= (int)$p['id'] ?>" aria-pressed="<?= $on ? 'true' : 'false' ?>" aria-label="Add to wishlist"><?= zv_icon('heart', 22) ?></button>
      </div>
      <p class="tier-note" id="tierNote" hidden></p>
      <p class="buy-err" id="buyErr" role="alert"></p>
      <?php if ($p['in_stock']): ?>
      <button type="button" class="btn btn-block" data-buy="bag">ADD TO BAG</button>
      <button type="button" class="btn btn-o btn-block" data-buy="now">BUY NOW</button>
      <?php else: ?><button type="button" class="btn btn-block" disabled>SOLD OUT</button><?php endif; ?>
      <?php if ($waUrl !== ''): ?><a class="btn btn-wa btn-block" href="<?= zv_h($waUrl) ?>" target="_blank" rel="noopener"><svg width="18" height="18" viewBox="0 0 24 24" aria-hidden="true"><path fill="currentColor" d="M12 2a10 10 0 0 0-8.6 15.1L2 22l5-1.3A10 10 0 1 0 12 2zm0 18.2a8.2 8.2 0 0 1-4.2-1.1l-.3-.2-3 .8.8-2.9-.2-.3A8.2 8.2 0 1 1 12 20.2zm4.5-6.1c-.2-.1-1.5-.7-1.7-.8s-.4-.1-.6.1l-.8 1c-.1.2-.3.2-.5.1a6.7 6.7 0 0 1-3.3-2.9c-.2-.4.2-.4.7-1.3.1-.2 0-.3 0-.4l-.8-1.8c-.2-.5-.4-.4-.6-.4h-.5a1 1 0 0 0-.7.3 3 3 0 0 0-.9 2.2 5.2 5.2 0 0 0 1.1 2.7 11.8 11.8 0 0 0 4.5 4c1.7.7 2.3.8 3.2.6.5-.1 1.5-.6 1.7-1.2s.2-1.1.1-1.2l-.5-.3z"/></svg> ORDER ON WHATSAPP</a><?php endif; ?>
    </form>
    <div class="pi-del"><?= zv_icon('truck', 20) ?><div><b>Delivery all over Pakistan</b><span>Usually <?= zv_h($C['delivery']['eta']) ?>. Pay cash when your parcel arrives.</span></div></div>
    <div class="acc">
      <?php if ($p['short_desc'] !== '' || $detail !== ''): ?>
      <details open><summary>DESCRIPTION</summary><div class="acc-b rte">
        <?php if ($p['short_desc'] !== ''): ?><p class="lead"><?= nl2br(zv_h($p['short_desc'])) ?></p><?php endif; ?>
        <?= $detail ?>
      </div></details>
      <?php endif; ?>
      <?php if ($p['features']): ?>
      <details open><summary>KEY FEATURES</summary><div class="acc-b"><ul class="feat"><?php foreach ($p['features'] as $ft) echo '<li>' . zv_h($ft) . '</li>'; ?></ul></div></details>
      <?php endif; ?>
      <?php if ($p['fabric'] !== '' || $p['embroidery'] !== '' || $p['design'] !== '' || $p['care'] !== '' || $p['specs']): ?>
      <details open><summary>SPECIFICATIONS</summary><div class="acc-b"><table class="spec">
        <?php foreach (array('Fabric' => $p['fabric'], 'Design' => $p['design'], 'Embroidery / Print' => $p['embroidery'], 'Care' => $p['care']) as $k => $val) if ($val !== '') echo '<tr><th>' . $k . '</th><td>' . zv_h($val) . '</td></tr>'; ?>
        <?php foreach ($p['specs'] as $s) echo '<tr><th>' . zv_h($s['key']) . '</th><td>' . zv_h($s['value']) . '</td></tr>'; ?>
      </table></div></details>
      <?php endif; ?>
      <?php if ($p['highlights']): ?>
      <details open><summary>PRODUCT HIGHLIGHTS</summary><div class="acc-b"><div class="hl"><?php foreach ($p['highlights'] as $hl): ?><div class="hl-it"><b><?= zv_h($hl['title']) ?></b><?php if ($hl['desc'] !== ''): ?><span><?= zv_h($hl['desc']) ?></span><?php endif; ?></div><?php endforeach; ?></div></div></details>
      <?php endif; ?>
      <details><summary>DELIVERY &amp; EXCHANGE</summary><div class="acc-b">
        <p><?= nl2br(zv_h($C['pages']['delivery']['body'])) ?></p><p><?= nl2br(zv_h($C['pages']['returns']['body'])) ?></p>
      </div></details>
      <?php if ($legalText !== ''): ?><details><summary>PLEASE NOTE</summary><div class="acc-b"><p><?= zv_h($legalText) ?></p></div></details><?php endif; ?>
    </div>
  </div>
</section>

<section class="rev" id="reviews">
  <div class="rev-h"><h2 class="sec-t">CUSTOMER REVIEWS</h2><button type="button" class="btn btn-o" data-open="revform" aria-controls="revform" aria-expanded="false">WRITE A REVIEW</button></div>
  <?php if ($rv['count']): ?>
  <div class="rev-sum">
    <div class="rev-avg"><b><?= zv_h(number_format($rv['avg'], 1)) ?></b><?= $stars($rv['avg']) ?><span>Based on <?= (int)$rv['count'] ?> <?= $rv['count'] === 1 ? 'review' : 'reviews' ?></span></div>
    <div class="rev-dist"><?php foreach ($rv['dist'] as $n => $c): ?><div><span><?= $n ?> &#9733;</span><i><em style="width:<?= $rv['count'] ? round($c * 100 / $rv['count']) : 0 ?>%"></em></i><span><?= (int)$c ?></span></div><?php endforeach; ?></div>
  </div>
  <div class="rev-list">
    <?php foreach ($rv['list'] as $ri => $r): ?>
    <article class="rv-it"<?= $ri >= 6 ? ' hidden data-more' : '' ?>>
      <div class="rv-top"><b><?= zv_h($r['name']) ?></b><?= $stars($r['rating']) ?><?php if ($r['date'] !== '' && strtotime($r['date'])): ?><time><?= zv_h(date('d M Y', strtotime($r['date']))) ?></time><?php endif; ?></div>
      <?php if ($r['text'] !== ''): ?><p><?= nl2br(zv_h($r['text'])) ?></p><?php endif; ?>
      <?php if ($r['images']): ?><div class="rv-imgs"><?php foreach ($r['images'] as $im): ?><a href="<?= zv_h($im) ?>" target="_blank" rel="noopener"><img src="<?= zv_h($im) ?>" alt="Photo from <?= zv_h($r['name']) ?>" loading="lazy"></a><?php endforeach; ?></div><?php endif; ?>
      <?php foreach ($r['replies'] as $rep): if ($rep['text'] === '') continue; ?><div class="rv-rep"><b><?= zv_h($rep['name']) ?></b><p><?= nl2br(zv_h($rep['text'])) ?></p></div><?php endforeach; ?>
    </article>
    <?php endforeach; ?>
  </div>
  <?php if ($rv['count'] > 6): ?><div class="more"><button type="button" class="btn btn-o" data-rev-more>SHOW MORE REVIEWS</button></div><?php endif; ?>
  <?php else: ?><p class="rev-none">No reviews yet. Be the first to review this product.</p><?php endif; ?>
</section>
<div class="modal" id="revform" role="dialog" aria-modal="true" aria-label="Write a review" hidden>
  <form class="modal-b rev-f" data-review="<?= zv_h($p['slug']) ?>">
    <div class="drawer-h"><b>WRITE A REVIEW</b><button type="button" data-close="revform" aria-label="Close"><?= zv_icon('close', 22) ?></button></div>
    <div class="rev-fb">
      <fieldset class="rate-in"><legend>YOUR RATING</legend><?php for ($i = 5; $i >= 1; $i--): ?><input type="radio" id="rt<?= $i ?>" name="rating" value="<?= $i ?>"<?= $i === 5 ? ' checked' : '' ?>><label for="rt<?= $i ?>" title="<?= $i ?> stars">&#9733;</label><?php endfor; ?></fieldset>
      <label class="fl">Your name<input name="name" required maxlength="60" autocomplete="name" value="<?= $cust ? zv_h($cust['name']) : '' ?>"></label>
      <label class="fl">Your review<textarea name="text" rows="4" required maxlength="1200"></textarea></label>
      <label class="fl">Photos (optional, up to 3)<input type="file" name="images[]" accept="image/*" multiple></label>
      <p class="buy-err" role="alert"></p>
      <button class="btn btn-block" type="submit">SUBMIT REVIEW</button>
      <p class="co-small">Reviews appear after a quick check by our team.</p>
    </div>
  </form>
</div>
<?php if ($relItems): ?>
<section class="sec sec-prod"><div class="sec-h"><h2 class="sec-t">YOU MAY ALSO LIKE</h2></div>
  <div class="slider prod-row" data-slider><?php foreach ($relItems as $rp) echo zv_card($rp, $wish); ?></div><div class="dots" aria-hidden="true"></div></section>
<?php endif; ?>
<div class="modal" id="sizeguide" role="dialog" aria-modal="true" aria-label="Size guide" hidden>
  <div class="modal-b"><div class="drawer-h"><b>SIZE GUIDE (INCHES)</b><button type="button" data-close="sizeguide" aria-label="Close size guide"><?= zv_icon('close', 22) ?></button></div>
  <table class="sg"><?php foreach (explode("\n", trim($C['size_guide'])) as $i => $row) { $cells = array_map('trim', explode('|', $row)); echo '<tr>'; foreach ($cells as $cell) echo $i ? '<td>' . zv_h($cell) . '</td>' : '<th>' . zv_h($cell) . '</th>'; echo '</tr>'; } ?></table>
  <p class="sg-n">Measurements are of the garment. If you are between sizes, choose the larger size.</p></div>
</div>
<?php $ld = array('@context' => 'https://schema.org', '@type' => 'Product', 'name' => $p['title'], 'image' => $p['images'], 'description' => $p['short_desc'], 'sku' => $p['sku'],
    'offers' => array('@type' => 'Offer', 'priceCurrency' => 'PKR', 'price' => $p['price'], 'availability' => $p['in_stock'] ? 'https://schema.org/InStock' : 'https://schema.org/OutOfStock'));
if ($rv['count']) $ld['aggregateRating'] = array('@type' => 'AggregateRating', 'ratingValue' => $rv['avg'], 'reviewCount' => $rv['count']); ?>
<script type="application/ld+json"><?= json_encode($ld, JSON_UNESCAPED_SLASHES | JSON_HEX_TAG) ?></script>
<?php

// ================================================================ BAG (full page fallback)
elseif ($view === 'bag'): ?>
<section class="narrow"><h1 class="page-t">SHOPPING BAG</h1><div class="bag-page"><?= zv_bag_html() ?></div></section>
<?php

// ================================================================ CHECKOUT
elseif ($view === 'checkout'):
    $b = zv_cart_lines(); $val = $formVal ?: ($cust ? array('name' => $cust['name'], 'phone' => $cust['phone'], 'email' => $cust['email'], 'address' => $cust['address'], 'city' => $cust['city']) : array());
    $fv = function ($k) use ($val) { return zv_h(isset($val[$k]) && is_string($val[$k]) ? $val[$k] : ''); };
    $fe = function ($k) use ($formErr) { return isset($formErr[$k]) ? '<span class="ferr" id="e-' . $k . '">' . zv_h($formErr[$k]) . '</span>' : ''; };
    $cities = zv_cities(); $curCity = isset($val['city']) && is_string($val['city']) ? $val['city'] : ''; ?>
<section class="co">
  <h1 class="page-t">CHECKOUT</h1>
  <?php if (!$b['lines']): ?>
  <div class="none"><p>Your bag is empty.</p><a class="btn" href="?c=new">CONTINUE SHOPPING</a></div>
  <?php else: ?>
  <?php if (!$cust): ?><p class="co-login">Have an account? <a href="?account=login&amp;next=checkout">Log in</a> for faster checkout &mdash; or simply continue as a guest.</p><?php endif; ?>
  <?php if (isset($formErr['form'])): ?><div class="flash flash-err" role="alert"><?= zv_h($formErr['form']) ?></div><?php endif; ?>
  <?php if (isset($formErr['bag'])): ?><div class="flash flash-err" role="alert"><?= zv_h($formErr['bag']) ?> <a href="?bag=1">Open bag</a></div><?php endif; ?>
  <div class="co-grid">
    <form class="co-form" method="post" action="?checkout=1" novalidate>
      <input type="hidden" name="do" value="checkout"><input type="hidden" name="csrf" value="<?= zv_h($csrf) ?>">
      <h2>DELIVERY DETAILS</h2>
      <label class="fl">Full name *<input name="name" autocomplete="name" required maxlength="120" value="<?= $fv('name') ?>"<?= isset($formErr['name']) ? ' aria-invalid="true" aria-describedby="e-name"' : '' ?>><?= $fe('name') ?></label>
      <label class="fl">Mobile number *<input name="phone" type="tel" inputmode="tel" autocomplete="tel" placeholder="03001234567" required maxlength="20" value="<?= $fv('phone') ?>"<?= isset($formErr['phone']) ? ' aria-invalid="true" aria-describedby="e-phone"' : '' ?>><?= $fe('phone') ?></label>
      <label class="fl">Email (optional, for order updates)<input name="email" type="email" autocomplete="email" maxlength="190" value="<?= $fv('email') ?>"<?= isset($formErr['email']) ? ' aria-invalid="true" aria-describedby="e-email"' : '' ?>><?= $fe('email') ?></label>
      <label class="fl">City *
        <select name="city" required<?= isset($formErr['city']) ? ' aria-invalid="true" aria-describedby="e-city"' : '' ?> data-city>
          <option value="">Select your city</option>
          <?php $inList = false; foreach ($cities as $ct): if ($ct === $curCity) $inList = true; ?><option<?= $ct === $curCity ? ' selected' : '' ?>><?= zv_h($ct) ?></option><?php endforeach; ?>
          <option value="__other"<?= $curCity !== '' && !$inList ? ' selected' : '' ?>>Other city</option>
        </select><?= $fe('city') ?></label>
      <label class="fl" data-other-city<?= $curCity !== '' && !$inList ? '' : ' hidden' ?>>Your city *<input name="city_other" maxlength="80" value="<?= $curCity !== '' && !$inList ? zv_h($curCity) : '' ?>"></label>
      <label class="fl">Full address *<textarea name="address" rows="3" autocomplete="street-address" required maxlength="500" placeholder="House #, street, area, nearest landmark"<?= isset($formErr['address']) ? ' aria-invalid="true" aria-describedby="e-address"' : '' ?>><?= $fv('address') ?></textarea><?= $fe('address') ?></label>
      <label class="fl">Order note (optional)<input name="notes" maxlength="500" value="<?= $fv('notes') ?>"></label>
      <h2>PAYMENT</h2>
      <label class="pay"><input type="radio" name="payment" value="cod" checked><span><b>Cash on Delivery</b><em>Pay in cash when your order arrives. No card details needed.</em></span></label>
      <button type="submit" class="btn btn-block co-btn">PLACE ORDER &middot; <?= zv_money($b['total']) ?></button>
      <p class="co-small">By placing your order you agree to our <a href="?page=terms">Terms</a> and <a href="?page=privacy">Privacy Policy</a>. Our team may call to confirm your order.</p>
    </form>
    <aside class="co-sum">
      <h2>ORDER SUMMARY (<?= (int)$b['count'] ?>)</h2>
      <ul><?php foreach ($b['lines'] as $l): ?><li>
        <span class="co-img"><?php if (!empty($l['p']['images'][0])): ?><img src="<?= zv_h($l['p']['images'][0]) ?>" alt=""><?php endif; ?><i><?= (int)$l['qty'] ?></i></span>
        <span class="co-it"><b><?= zv_h($l['p']['title']) ?></b><em><?= zv_h(implode(' / ', array_filter(array($l['variant'], $l['size'] !== '' ? 'Size ' . $l['size'] : '', $l['color'])))) ?></em><?php if ($l['problem']): ?><em class="bag-warn"><?= zv_h($l['problem']) ?></em><?php endif; ?></span>
        <span class="co-pr"><?= zv_money($l['line']) ?></span></li><?php endforeach; ?></ul>
      <form class="coupon" data-coupon><label class="sr" for="cpn">Discount code</label><input id="cpn" name="code" placeholder="Discount code" value="<?= zv_h($b['coupon']) ?>" autocomplete="off"><button type="submit" class="btn btn-o"><?= $b['coupon'] !== '' ? 'REMOVE' : 'APPLY' ?></button></form>
      <dl><dt>Subtotal</dt><dd><?= zv_money($b['subtotal']) ?></dd><?php if ($b['discount']): ?><dt>Discount<?= $b['coupon'] !== '' ? ' (' . zv_h($b['coupon']) . ')' : '' ?></dt><dd class="sale">-<?= zv_money($b['discount']) ?></dd><?php endif; ?><dt>Delivery</dt><dd><?= $b['delivery'] ? zv_money($b['delivery']) : 'FREE' ?></dd><dt class="tot">Total</dt><dd class="tot"><?= zv_money($b['total']) ?></dd></dl>
      <a class="co-edit" href="?bag=1">Edit bag</a>
    </aside>
  </div>
  <?php endif; ?>
</section>
<?php

// ================================================================ ORDER PLACED
elseif ($view === 'done'): $od = $order; ?>
<section class="narrow done">
  <div class="done-ic"><?= zv_icon('bag', 34) ?></div>
  <h1 class="page-t">THANK YOU, <?= zv_h(mb_strtoupper(explode(' ', $od['name'])[0])) ?></h1>
  <p>Your order <b><?= zv_h($od['order_no']) ?></b> has been placed. Our team will contact you on <b><?= zv_h($od['phone']) ?></b> to confirm it.</p>
  <div class="ord-box">
    <?php foreach ($od['items'] as $it): ?><div class="ord-it"><span><?= zv_h($it['title']) ?><?= $it['variant'] !== '' ? ' &middot; ' . zv_h($it['variant']) : '' ?><?= $it['size'] !== '' ? ' &middot; ' . zv_h($it['size']) : '' ?><?= $it['color'] !== '' ? ' &middot; ' . zv_h($it['color']) : '' ?> &times; <?= (int)$it['qty'] ?></span><b><?= zv_money($it['line_total']) ?></b></div><?php endforeach; ?>
    <?php if ((int)$od['discount']): ?><div class="ord-it"><span>Discount<?= $od['coupon'] !== '' ? ' (' . zv_h($od['coupon']) . ')' : '' ?> &mdash; already applied</span><b class="sale">-<?= zv_money($od['discount']) ?></b></div><?php endif; ?>
    <div class="ord-it"><span>Delivery</span><b><?= $od['delivery_fee'] ? zv_money($od['delivery_fee']) : 'FREE' ?></b></div>
    <div class="ord-it ord-tot"><span>Total (Cash on Delivery)</span><b><?= zv_money($od['total']) ?></b></div>
    <p class="ord-addr"><?= zv_h($od['address']) ?>, <?= zv_h($od['city']) ?></p>
  </div>
  <div class="done-act"><a class="btn" href="./">CONTINUE SHOPPING</a><a class="btn btn-o" href="?track=1">TRACK MY ORDER</a></div>
  <?php if (!$cust): ?><p class="co-small">Want to see your orders in one place? <a href="?account=register">Create an account</a> with the same phone number.</p><?php endif; ?>
</section>
<?php

// ================================================================ ACCOUNT
elseif ($view === 'login'): $next = zv_get('next') === 'checkout' ? 'checkout' : (zv_post('next') === 'checkout' ? 'checkout' : '');
    $reg = zv_get('account') === 'register'; ?>
<section class="narrow acct">
  <h1 class="page-t">MY ACCOUNT</h1>
  <div class="acct-tabs" role="tablist"><a role="tab" href="?account=login<?= $next ? '&amp;next=checkout' : '' ?>"<?= $reg ? '' : ' class="on" aria-selected="true"' ?>>LOGIN</a><a role="tab" href="?account=register<?= $next ? '&amp;next=checkout' : '' ?>"<?= $reg ? ' class="on" aria-selected="true"' : '' ?>>REGISTER</a></div>
  <?php if (!$reg): ?>
  <form method="post" action="?account=login" class="af">
    <input type="hidden" name="do" value="login"><input type="hidden" name="csrf" value="<?= zv_h($csrf) ?>"><input type="hidden" name="next" value="<?= zv_h($next) ?>">
    <?php if (isset($formErr['login'])): ?><div class="flash flash-err" role="alert"><?= zv_h($formErr['login']) ?></div><?php endif; ?>
    <label class="fl">Email or mobile number<input name="id" autocomplete="username" required value="<?= zv_h(isset($formVal['id']) ? $formVal['id'] : '') ?>"></label>
    <label class="fl">Password<input name="password" type="password" autocomplete="current-password" required></label>
    <button class="btn btn-block" type="submit">LOGIN</button>
    <a class="af-link" href="?account=forgot">Forgot your password?</a>
  </form>
  <?php else: ?>
  <form method="post" action="?account=register" class="af">
    <input type="hidden" name="do" value="register"><input type="hidden" name="csrf" value="<?= zv_h($csrf) ?>"><input type="hidden" name="next" value="<?= zv_h($next) ?>">
    <?php if (isset($formErr['register'])): ?><div class="flash flash-err" role="alert"><?= zv_h($formErr['register']) ?></div><?php endif; ?>
    <label class="fl">Full name<input name="name" autocomplete="name" required maxlength="120" value="<?= zv_h(isset($formVal['name']) ? $formVal['name'] : '') ?>"></label>
    <label class="fl">Mobile number<input name="phone" type="tel" inputmode="tel" autocomplete="tel" placeholder="03001234567" required value="<?= zv_h(isset($formVal['phone']) ? $formVal['phone'] : '') ?>"></label>
    <label class="fl">Email<input name="email" type="email" autocomplete="email" required value="<?= zv_h(isset($formVal['email']) ? $formVal['email'] : '') ?>"></label>
    <label class="fl">Password (min. 8 characters)<input name="password" type="password" autocomplete="new-password" minlength="8" required></label>
    <button class="btn btn-block" type="submit">CREATE ACCOUNT</button>
  </form>
  <?php endif; ?>
  <p class="co-small">An account is optional &mdash; you can always check out as a guest.</p>
</section>
<?php
elseif ($view === 'forgot'): ?>
<section class="narrow acct"><h1 class="page-t">RESET PASSWORD</h1>
  <form method="post" action="?account=forgot" class="af"><input type="hidden" name="do" value="forgot"><input type="hidden" name="csrf" value="<?= zv_h($csrf) ?>">
    <p>Enter the email of your account and we will send you a link to set a new password.</p>
    <label class="fl">Email<input name="email" type="email" autocomplete="email" required></label>
    <button class="btn btn-block" type="submit">SEND RESET LINK</button><a class="af-link" href="?account=login">Back to login</a></form></section>
<?php
elseif ($view === 'reset'): $tok = zv_get('token'); $okTok = zv_reset_check($tok); ?>
<section class="narrow acct"><h1 class="page-t">SET A NEW PASSWORD</h1>
  <?php if (isset($formErr['reset'])): ?><div class="flash flash-err" role="alert"><?= zv_h($formErr['reset']) ?></div><?php endif; ?>
  <?php if ($okTok): ?>
  <form method="post" action="?account=reset" class="af"><input type="hidden" name="do" value="reset"><input type="hidden" name="csrf" value="<?= zv_h($csrf) ?>"><input type="hidden" name="token" value="<?= zv_h($tok) ?>">
    <label class="fl">New password (min. 8 characters)<input name="password" type="password" autocomplete="new-password" minlength="8" required></label>
    <button class="btn btn-block" type="submit">SAVE PASSWORD</button></form>
  <?php else: ?><p>This reset link is invalid or has expired.</p><a class="btn" href="?account=forgot">REQUEST A NEW LINK</a><?php endif; ?>
</section>
<?php
elseif ($view === 'account'): $orders = zv_customer_orders($cust['id']); ?>
<section class="narrow acct">
  <h1 class="page-t">HELLO, <?= zv_h(mb_strtoupper(explode(' ', $cust['name'])[0])) ?></h1>
  <div class="acct-card"><p><b><?= zv_h($cust['name']) ?></b><br><?= zv_h($cust['email']) ?><br><?= zv_h($cust['phone']) ?></p>
    <form method="post" action="./"><input type="hidden" name="do" value="logout"><input type="hidden" name="csrf" value="<?= zv_h($csrf) ?>"><button class="btn btn-o" type="submit">LOGOUT</button></form></div>
  <h2 class="sub-t">MY ORDERS</h2>
  <?php if (!$orders): ?><p>You have not placed any orders yet.</p><a class="btn" href="?c=new">START SHOPPING</a>
  <?php else: foreach ($orders as $od): ?>
  <div class="ord-box"><div class="ord-h"><b><?= zv_h($od['order_no']) ?></b><span class="st st-<?= zv_h($od['status_tag']) ?>"><?= zv_h($od['status']) ?></span></div>
    <p class="ord-d"><?= zv_h(date('d M Y', strtotime($od['created_at']))) ?> &middot; <?= zv_money($od['total']) ?> &middot; Cash on Delivery</p>
    <?php foreach ($od['items'] as $it): ?><div class="ord-it"><span><?= zv_h($it['title']) ?><?= $it['variant'] !== '' ? ' &middot; ' . zv_h($it['variant']) : '' ?><?= $it['size'] !== '' ? ' &middot; ' . zv_h($it['size']) : '' ?> &times; <?= (int)$it['qty'] ?></span><b><?= zv_money($it['line_total']) ?></b></div><?php endforeach; ?></div>
  <?php endforeach; endif; ?>
  <p class="co-small"><a href="?wishlist=1">View my wishlist</a></p>
</section>
<?php

// ================================================================ TRACK
elseif ($view === 'track'): ?>
<section class="narrow acct"><h1 class="page-t">TRACK MY ORDER</h1>
<?php if ($order):
    $steps = array('Order received', 'Confirmed', 'Packed - ready to dispatch', 'Dispatched'); $cur = array_search($order['status'], $steps, true); ?>
  <div class="ord-box"><div class="ord-h"><b><?= zv_h($order['order_no']) ?></b><span class="st st-<?= zv_h($order['status_tag']) ?>"><?= zv_h($order['status']) ?></span></div>
    <?php if ($order['status_tag'] !== 'order_cancel'): ?><ol class="steps"><?php foreach ($steps as $i => $s): ?><li class="<?= $cur !== false && $i <= $cur ? 'done' : '' ?>"><?= zv_h($s) ?></li><?php endforeach; ?></ol><?php endif; ?>
    <?php foreach ($order['items'] as $it): ?><div class="ord-it"><span><?= zv_h($it['title']) ?> &times; <?= (int)$it['qty'] ?></span><b><?= zv_money($it['line_total']) ?></b></div><?php endforeach; ?>
    <div class="ord-it ord-tot"><span>Total</span><b><?= zv_money($order['total']) ?></b></div></div>
  <a class="af-link" href="?track=1">Track another order</a>
<?php else: ?>
  <form method="post" action="?track=1" class="af"><input type="hidden" name="do" value="track"><input type="hidden" name="csrf" value="<?= zv_h($csrf) ?>">
    <?php if (isset($formErr['track'])): ?><div class="flash flash-err" role="alert"><?= zv_h($formErr['track']) ?></div><?php endif; ?>
    <label class="fl">Order number<input name="order_no" placeholder="e.g. ZV261130ABCDE" required value="<?= zv_h(isset($formVal['order_no']) ? $formVal['order_no'] : '') ?>"></label>
    <label class="fl">Mobile number used for the order<input name="phone" type="tel" inputmode="tel" required value="<?= zv_h(isset($formVal['phone']) ? $formVal['phone'] : '') ?>"></label>
    <button class="btn btn-block" type="submit">TRACK</button></form>
<?php endif; ?>
</section>
<?php

// ================================================================ INFO PAGES
elseif ($view === 'page'): ?>
<section class="narrow info"><h1 class="page-t"><?= zv_h(mb_strtoupper($page['title'])) ?></h1>
  <?php foreach (preg_split('/\n\s*\n/', trim($page['body'])) as $para) echo '<p>' . nl2br(zv_h(trim($para))) . '</p>'; ?>
  <?php if ($page['key'] === 'contact'): ?><p><a class="btn" href="tel:<?= zv_h(preg_replace('/[^0-9+]/', '', $C['contact']['phone'])) ?>">CALL US</a></p><?php endif; ?>
</section>
<?php

// ================================================================ 404
else: ?>
<section class="narrow none"><h1 class="page-t">PAGE NOT FOUND</h1><p>Sorry, we could not find that page or product.</p><a class="btn" href="./">BACK TO HOME</a></section>
<?php endif; ?>
</main>

<?php // ---------------------------------------------------------------- newsletter + footer (mobile: band + accordions, desktop: 5 columns)
$showNews = in_array('newsletter', $C['sections'], true) && !in_array('newsletter', $C['hidden'], true);
$newsForm = function ($id) use ($C) { ob_start(); ?>
  <form class="news-f" data-news>
    <label class="sr" for="<?= $id ?>">Email address</label>
    <input id="<?= $id ?>" type="email" name="email" placeholder="EMAIL ADDRESS" autocomplete="email" required>
    <button type="submit" aria-label="Subscribe"><?= zv_icon('arrow', 22) ?></button>
  </form>
  <p class="news-n"><?= zv_h($C['newsletter']['note']) ?> <a href="?page=privacy">Privacy Policy</a> and <a href="?page=terms">Terms</a></p>
<?php return ob_get_clean(); };
$payHtml = '<div class="ftr-pay">' . implode('', array_map(function ($pm) { return '<span>' . zv_h($pm) . '</span>'; }, $C['payments'])) . '</div>';
$tel = preg_replace('/[^0-9+]/', '', $C['contact']['phone']); ?>
<?php if ($showNews): ?>
<section class="news news-m"><h2><?= zv_h($C['newsletter']['title']) ?></h2><?= $newsForm('newsEmailM') ?></section>
<?php endif; ?>
<footer class="ftr">
  <div class="ftr-grid">
    <details class="fcol" open><summary>CONTACT</summary><div class="fcol-b ftr-c">
      <?php if ($C['contact']['phone'] !== ''): ?><p><?= zv_icon('phone', 18) ?><a href="tel:<?= zv_h($tel) ?>"><?= zv_h($C['contact']['phone']) ?></a></p><?php endif; ?>
      <?php if ($C['contact']['hours'] !== ''): ?><p class="ftr-h"><?= zv_h($C['contact']['hours']) ?></p><?php endif; ?>
      <?php if ($C['contact']['email'] !== ''): ?><p><?= zv_icon('mail', 18) ?><a href="mailto:<?= zv_h($C['contact']['email']) ?>"><?= zv_h($C['contact']['email']) ?></a></p><?php endif; ?>
    </div></details>
    <details class="fcol"><summary>COMPANY</summary><div class="fcol-b"><a href="?page=about">ABOUT US</a><a href="?page=careers">CAREERS</a><a href="?page=privacy">PRIVACY POLICY</a><a href="?page=terms">TERMS &amp; CONDITIONS</a></div></details>
    <details class="fcol"><summary>CUSTOMER SUPPORT</summary><div class="fcol-b"><a href="?page=contact">CONTACT US</a><a href="?page=delivery">DELIVERY &amp; ORDERS</a><a href="?page=returns">RETURNS &amp; EXCHANGES</a><a href="?track=1">TRACK MY ORDER</a><a href="?page=payment">PAYMENT GUIDE</a></div></details>
    <details class="fcol"><summary>CONNECT</summary><div class="fcol-b">
      <?php $any = false; foreach (array('facebook' => 'FACEBOOK', 'instagram' => 'INSTAGRAM', 'youtube' => 'YOUTUBE', 'tiktok' => 'TIKTOK') as $k => $lbl): if (trim($C['social'][$k]) === '') continue; $any = true; ?>
      <a href="<?= zv_h(zv_safe_url($C['social'][$k])) ?>" target="_blank" rel="noopener"><?= $lbl ?></a><?php endforeach; ?>
      <?php if ($C['contact']['whatsapp'] !== ''): $any = true; ?><a href="https://wa.me/<?= zv_h(preg_replace('/\D/', '', $C['contact']['whatsapp'])) ?>" target="_blank" rel="noopener">WHATSAPP</a><?php endif; ?>
      <?php if (!$any): ?><a href="?page=contact">CONTACT US</a><?php endif; ?>
    </div></details>
    <div class="fcol fnews">
      <?php if ($showNews): ?><h3><?= zv_h($C['newsletter']['title']) ?></h3><?= $newsForm('newsEmailD') ?><?php endif; ?>
      <?= $payHtml ?>
    </div>
  </div>
  <div class="ftr-pay-m"><?= $payHtml ?></div>
  <div class="ftr-legal"><a href="?page=terms">TERMS &amp; CONDITIONS</a><a href="?page=privacy">PRIVACY POLICY</a></div>
  <p class="ftr-copy">&copy; <?= date('Y') ?> ZAVI COLLECTION. All Rights Reserved.</p>
</footer>
<script src="assets/store.js?v=<?= $v ?>" defer></script>
</body>
</html>
