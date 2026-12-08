<?php
if (PHP_VERSION_ID < 70300) { http_response_code(500); exit('<h1 style="font-family:sans-serif">PHP ' . PHP_VERSION . ' is too old</h1><p style="font-family:sans-serif">This store needs PHP 7.3 or newer (8.1+ recommended). In cPanel open <b>Select PHP Version</b> or <b>MultiPHP Manager</b> and choose PHP 8.1 or higher.</p>'); }
// =====================================================================
//  index.php — Storefront
//  Home · Shop/collections · Product · Bag · Checkout · Confirmation ·
//  Account · Wishlist · Policy pages · AJAX (cart, wishlist, reviews…)
//  Data: clothing_store_db via app/core.php. Editable content markers
//  and saved design styles come from live-edit.php.
// =====================================================================
require __DIR__ . '/app/core.php';
require __DIR__ . '/live-edit.php';

$install = cs_install_state();
if ($install !== 'ok') {
    // Not set up yet: send the visitor (the owner, at this stage) to the setup wizard.
    if (in_array($install, ['connect_error', 'no_database', 'no_tables', 'no_admin'], true) && !is_file(CS_ROOT . '/config/.installed')) redirect(base_path() . '/admin.php');
    cs_fatal_page('Opening soon', $install === 'connect_error'
        ? 'The store cannot reach its database right now. If you are the owner, check <code>config/config.php</code> and that MySQL is running.'
        : 'This store is being set up. If you are the owner, <a href="admin.php">open the admin panel</a> to finish installation.', 503);
}

$route = preg_replace('/[^a-z_-]/', '', get('route', 'home')) ?: 'home';
$isAjax = ($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') === 'fetch';

// =====================================================================
//  POST actions
// =====================================================================
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = post('action');
    if ($isAjax) {
        csrf_require(true);
        try {
            switch ($action) {
                case 'cart_add':
                    $pid = (int)post('product_id');
                    $v = variant_find($pid, post('size_id') !== '' ? (int)post('size_id') : null, post('color_id') !== '' ? (int)post('color_id') : null);
                    if (!$v) throw new RuntimeException('Please choose a size and colour.');
                    cart_add($v['id'], (int)post('qty', '1'));
                    json_out(['ok' => true, 'count' => cart_count(), 'drawer' => cart_drawer_html(), 'message' => 'Added to your bag']);
                case 'cart_update':
                    cart_update((int)post('item_id'), (int)post('qty'));
                    json_out(['ok' => true, 'count' => cart_count(), 'drawer' => cart_drawer_html()]);
                case 'cart_remove':
                    cart_update((int)post('item_id'), 0);
                    json_out(['ok' => true, 'count' => cart_count(), 'drawer' => cart_drawer_html()]);
                case 'cart_variant':
                    cart_change_variant((int)post('item_id'), post('size_id') !== '' ? (int)post('size_id') : null, post('color_id') !== '' ? (int)post('color_id') : null);
                    json_out(['ok' => true, 'count' => cart_count(), 'drawer' => cart_drawer_html()]);
                case 'coupon_apply':
                    $cart = cart_get(true);
                    $t = cart_totals(cart_items($cart['id']), post('code'));
                    if (!$t['coupon']) throw new RuntimeException($t['coupon_error'] ?: 'This code is not valid.');
                    q('UPDATE carts SET coupon_code = ? WHERE id = ?', [$t['coupon'], $cart['id']]);
                    json_out(['ok' => true, 'message' => 'Code ' . $t['coupon'] . ' applied.', 'drawer' => cart_drawer_html()]);
                case 'coupon_remove':
                    if ($c = cart_get(false)) q('UPDATE carts SET coupon_code = NULL WHERE id = ?', [$c['id']]);
                    json_out(['ok' => true, 'drawer' => cart_drawer_html()]);
                case 'wishlist_toggle':
                    $pid = (int)post('product_id');
                    if (!q_val('SELECT id FROM products WHERE id = ? AND is_published = 1', [$pid])) throw new RuntimeException('Product not found.');
                    $key = wishlist_key();
                    $has = q_val('SELECT id FROM wishlists WHERE owner_key = ? AND product_id = ?', [$key, $pid]);
                    if ($has) q('DELETE FROM wishlists WHERE id = ?', [$has]); else q('INSERT IGNORE INTO wishlists (owner_key, product_id) VALUES (?,?)', [$key, $pid]);
                    json_out(['ok' => true, 'saved' => !$has, 'count' => count(wishlist_ids())]);
                case 'newsletter':
                    $email = filter_var(post('email'), FILTER_VALIDATE_EMAIL);
                    if (!$email || strlen($email) > 190) throw new RuntimeException('Please enter a valid email address.');
                    q('INSERT IGNORE INTO newsletter_subscribers (email) VALUES (?)', [strtolower($email)]);
                    json_out(['ok' => true, 'message' => 'Thank you — you\'re on the list.']);
                case 'review':
                    $pid = (int)post('product_id'); $rating = (int)post('rating');
                    $name = mb_substr(post('name'), 0, 100); $body = mb_substr(post('body'), 0, 2000); $title = mb_substr(post('title'), 0, 150);
                    if (!q_val('SELECT id FROM products WHERE id = ? AND is_published = 1', [$pid])) throw new RuntimeException('Product not found.');
                    if ($rating < 1 || $rating > 5) throw new RuntimeException('Please choose a star rating.');
                    if (mb_strlen($name) < 2 || mb_strlen($body) < 10) throw new RuntimeException('Please add your name and a few words about the product.');
                    if (!empty($_SESSION['review_' . $pid])) throw new RuntimeException('You have already reviewed this product.');
                    $cust = customer_current();
                    q('INSERT INTO reviews (product_id, customer_id, name, rating, title, body) VALUES (?,?,?,?,?,?)', [$pid, $cust['id'] ?? null, $name, $rating, $title ?: null, $body]);
                    $_SESSION['review_' . $pid] = 1;
                    json_out(['ok' => true, 'message' => 'Thank you. Your review will appear once it has been checked.']);
            }
            json_out(['ok' => false, 'error' => 'Unknown action.'], 400);
        } catch (RuntimeException $e) {
            json_out(['ok' => false, 'error' => $e->getMessage(), 'count' => cart_count()], 422);
        } catch (Throwable $e) {
            error_log('[store] ' . $e->getMessage());
            json_out(['ok' => false, 'error' => 'Something went wrong. Please try again.'], 500);
        }
    }

    // ---- regular form posts ----
    csrf_require();
    if ($action === 'place_order') {
        $d = ['name' => mb_substr(post('name'), 0, 120), 'phone' => pk_phone(post('phone')) ?: preg_replace('/[^0-9+]/', '', post('phone')), 'email' => strtolower(mb_substr(post('email'), 0, 190)),
              'city' => mb_substr(post('city'), 0, 80), 'address' => mb_substr(post('address'), 0, 500), 'notes' => mb_substr(post('notes'), 0, 1000), 'payment' => post('payment', 'cod')];
        $errors = [];
        if (mb_strlen($d['name']) < 2) $errors['name'] = 'Please enter your full name.';
        if (pk_phone($d['phone']) === '') $errors['phone'] = 'Enter a valid Pakistani mobile number, e.g. 0300 1234567.';
        if ($d['email'] !== '' && !filter_var($d['email'], FILTER_VALIDATE_EMAIL)) $errors['email'] = 'Enter a valid email address or leave it blank.';
        if (mb_strlen($d['city']) < 2) $errors['city'] = 'Please enter your city.';
        if (mb_strlen($d['address']) < 10) $errors['address'] = 'Please enter your complete address (house, street, area).';
        if (!isset(payment_methods_enabled()[$d['payment']])) $errors['payment'] = 'Please choose a payment method.';
        if (!$errors) {
            try {
                $o = order_create($d);
                $_SESSION['last_order'] = $o['number'];
                redirect(route('order', ['n' => $o['number'], 't' => $o['token']]));
            } catch (RuntimeException $e) { $errors['form'] = $e->getMessage(); }
            catch (Throwable $e) { error_log('[store] order: ' . $e->getMessage()); $errors['form'] = 'We could not place your order. Please try again.'; }
        }
        $GLOBALS['checkout_errors'] = $errors; $GLOBALS['checkout_old'] = $d; $route = 'checkout';
    } elseif ($action === 'login') {
        $next = post('next') === 'checkout' ? 'checkout' : '';
        $r = customer_attempt_login(post('identifier', post('email')), (string)($_POST['password'] ?? ''));
        if ($r === true) redirect($next === 'checkout' ? route('checkout') : route('account'));
        flash('error', $r); $_SESSION['login_old'] = post('identifier', post('email'));
        redirect(route($next === 'checkout' ? 'checkout' : 'account', $next === 'checkout' ? ['login' => 1] : []) . ($next === 'checkout' ? '#login' : ''));
    } elseif ($action === 'register') {
        $next = post('next') === 'checkout' ? 'checkout' : '';
        if (!rate_hit('register:' . client_ip(), 10, 3600)) { flash('error', 'Too many new accounts from this connection. Please try again later.'); redirect(route('account', ['tab' => 'register'])); }
        [$id, $errs] = customer_register(['name' => post('name'), 'email' => post('email'), 'phone' => post('phone'), 'password' => (string)($_POST['password'] ?? ''), 'password2' => (string)($_POST['password2'] ?? ($_POST['password'] ?? ''))]);
        if ($id) {
            $c = q_one('SELECT * FROM customers WHERE id = ?', [$id]);
            try { mail_welcome($c); } catch (Throwable $e) { error_log('[mail] welcome: ' . $e->getMessage()); }
            flash('success', 'Welcome, ' . strtok($c['name'], ' ') . '. Your account is ready.');
            redirect($next === 'checkout' ? route('checkout') : route('account'));
        }
        $_SESSION['reg_old'] = ['name' => post('name'), 'email' => post('email'), 'phone' => post('phone')]; $_SESSION['reg_err'] = $errs;
        redirect(route('account', ['tab' => 'register'] + ($next ? ['next' => $next] : [])) . '#register');
    } elseif ($action === 'logout') {
        customer_logout();
        flash('success', 'You have signed out.');
        redirect(route('home'));
    } elseif ($action === 'forgot') {
        if (!password_reset_request(post('identifier'))) flash('error', 'Too many reset requests. Please try again in an hour.');
        else flash('success', 'If an account matches those details, we have emailed a link to reset your password. The link expires in 60 minutes.');
        redirect(route('forgot'));
    } elseif ($action === 'reset') {
        $pw = (string)($_POST['password'] ?? '');
        if ($pw !== (string)($_POST['password2'] ?? '')) { flash('error', 'The two passwords do not match.'); redirect(route('reset', ['t' => post('t')])); }
        try { password_reset_complete(post('t'), $pw); flash('success', 'Your password has been changed and you are signed in.'); redirect(route('account')); }
        catch (RuntimeException $e) { flash('error', $e->getMessage()); redirect(route('reset', ['t' => post('t')])); }
    } elseif ($action === 'track') {
        $num = strtoupper(preg_replace('/[^A-Za-z0-9-]/', '', post('order_number'))); $ph = pk_phone(post('phone'));
        if (!rate_hit('track:' . client_ip(), 15, 900)) { flash('error', 'Too many tracking attempts. Please wait 15 minutes and try again.'); redirect(route('track')); }
        $o = ($num !== '' && $ph !== '') ? q_one('SELECT order_number, access_token, phone FROM orders WHERE order_number = ?', [$num]) : null;
        if ($o && pk_phone($o['phone']) === $ph) redirect(route('order', ['n' => $o['order_number'], 't' => $o['access_token']]));
        flash('error', 'We could not find an order with that order number and mobile number. Please check both and try again.');
        $_SESSION['track_old'] = ['order_number' => $num, 'phone' => post('phone')];
        redirect(route('track'));
    } elseif (in_array($action, ['profile_save', 'password_change', 'address_save', 'address_delete', 'address_default'], true)) {
        $cust = customer_current();
        if (!$cust) { flash('error', 'Please sign in first.'); redirect(route('account')); }
        $cid = (int)$cust['id'];
        if ($action === 'profile_save') {
            [$d, $errs] = customer_validate(['name' => post('name'), 'email' => post('email'), 'phone' => post('phone')], $cid, false);
            if ($errs) { flash('error', implode(' ', $errs)); redirect(route('account', ['tab' => 'profile'])); }
            q('UPDATE customers SET name = ?, email = ?, phone = ? WHERE id = ?', [$d['name'], $d['email'], $d['phone'], $cid]);
            flash('success', 'Your details have been updated.'); redirect(route('account', ['tab' => 'profile']));
        }
        if ($action === 'password_change') {
            $row = q_one('SELECT password_hash FROM customers WHERE id = ?', [$cid]);
            $new = (string)($_POST['new_password'] ?? '');
            if (!password_verify((string)($_POST['current_password'] ?? ''), $row['password_hash'])) flash('error', 'Your current password is not correct.');
            elseif (strlen($new) < 8) flash('error', 'Your new password must be at least 8 characters.');
            elseif ($new !== (string)($_POST['new_password2'] ?? '')) flash('error', 'The two new passwords do not match.');
            else { q('UPDATE customers SET password_hash = ? WHERE id = ?', [password_hash($new, PASSWORD_DEFAULT), $cid]); session_regenerate_id(true); flash('success', 'Your password has been changed.'); }
            redirect(route('account', ['tab' => 'profile']));
        }
        if ($action === 'address_save') {
            $aid = (int)post('id');
            $a = ['label' => mb_substr(post('label'), 0, 40), 'full_name' => mb_substr(post('full_name'), 0, 120), 'phone' => pk_phone(post('phone')), 'city' => mb_substr(post('city'), 0, 80), 'address' => mb_substr(post('address'), 0, 500)];
            if (mb_strlen($a['full_name']) < 2 || $a['phone'] === '' || mb_strlen($a['city']) < 2 || mb_strlen($a['address']) < 10) { flash('error', 'Please enter a name, a valid mobile number, the city and the complete address.'); redirect(route('account', ['tab' => 'addresses', 'edit' => $aid ?: 'new'])); }
            if ($aid && q_val('SELECT id FROM addresses WHERE id = ? AND customer_id = ?', [$aid, $cid])) q('UPDATE addresses SET label=?, full_name=?, phone=?, city=?, address=? WHERE id = ?', [$a['label'] ?: null, $a['full_name'], $a['phone'], $a['city'], $a['address'], $aid]);
            else { q('INSERT INTO addresses (customer_id, label, full_name, phone, city, address, is_default) VALUES (?,?,?,?,?,?,?)', [$cid, $a['label'] ?: null, $a['full_name'], $a['phone'], $a['city'], $a['address'], (int)!q_val('SELECT COUNT(*) FROM addresses WHERE customer_id = ?', [$cid])]); $aid = (int)db()->lastInsertId(); }
            if (post('is_default')) { q('UPDATE addresses SET is_default = 0 WHERE customer_id = ?', [$cid]); q('UPDATE addresses SET is_default = 1 WHERE id = ? AND customer_id = ?', [$aid, $cid]); }
            flash('success', 'Address saved.'); redirect(route('account', ['tab' => 'addresses']));
        }
        if ($action === 'address_delete') {
            q('DELETE FROM addresses WHERE id = ? AND customer_id = ?', [(int)post('id'), $cid]);
            if (!q_val('SELECT id FROM addresses WHERE customer_id = ? AND is_default = 1', [$cid])) q('UPDATE addresses SET is_default = 1 WHERE customer_id = ? ORDER BY id DESC LIMIT 1', [$cid]);
            flash('success', 'Address removed.'); redirect(route('account', ['tab' => 'addresses']));
        }
        if ($action === 'address_default') {
            if (q_val('SELECT id FROM addresses WHERE id = ? AND customer_id = ?', [(int)post('id'), $cid])) { q('UPDATE addresses SET is_default = 0 WHERE customer_id = ?', [$cid]); q('UPDATE addresses SET is_default = 1 WHERE id = ?', [(int)post('id')]); }
            redirect(route('account', ['tab' => 'addresses']));
        }
    }
}

// =====================================================================
//  Partials
// =====================================================================
function icon($name, $size = 20) {
    static $p = [
        'search' => '<circle cx="11" cy="11" r="6.5"/><path d="M20 20l-4.2-4.2"/>',
        'user' => '<circle cx="12" cy="8.5" r="3.8"/><path d="M4.5 20c1.2-3.6 4-5.3 7.5-5.3s6.3 1.7 7.5 5.3"/>',
        'heart' => '<path d="M12 20s-7.5-4.6-7.5-10.1A4.1 4.1 0 0 1 12 7.6a4.1 4.1 0 0 1 7.5 2.3C19.5 15.4 12 20 12 20z"/>',
        'bag' => '<path d="M5.5 8h13l-1 12h-11z"/><path d="M9 8V6.5a3 3 0 0 1 6 0V8"/>',
        'menu' => '<path d="M3.5 7h17M3.5 12h17M3.5 17h17"/>',
        'close' => '<path d="M6 6l12 12M18 6L6 18"/>',
        'arrow' => '<path d="M4 12h15M14 7l5 5-5 5"/>',
        'chev' => '<path d="M9 6l6 6-6 6"/>',
        'chevd' => '<path d="M6 9l6 6 6-6"/>',
        'minus' => '<path d="M6 12h12"/>', 'plus' => '<path d="M12 6v12M6 12h12"/>',
        'truck' => '<path d="M3 6h11v9H3zM14 9h4l3 3v3h-7"/><circle cx="7" cy="17.5" r="1.6"/><circle cx="17" cy="17.5" r="1.6"/>',
        'return' => '<path d="M9 14l-5-5 5-5"/><path d="M4 9h10a6 6 0 0 1 0 12h-3"/>',
        'shield' => '<path d="M12 3l7 3v5c0 4.5-3 8.3-7 10-4-1.7-7-5.5-7-10V6z"/>',
        'filter' => '<path d="M4 7h10M18 7h2M4 17h4M12 17h8"/><circle cx="16" cy="7" r="2"/><circle cx="10" cy="17" r="2"/>',
        'star' => '<path d="M12 3.5l2.6 5.4 5.9.8-4.3 4.1 1 5.8L12 16.9l-5.2 2.7 1-5.8L3.5 9.7l5.9-.8z"/>',
        'instagram' => '<rect x="4" y="4" width="16" height="16" rx="4.5"/><circle cx="12" cy="12" r="3.6"/><circle cx="17" cy="7" r=".6" fill="currentColor"/>',
        'facebook' => '<path d="M14 8.5h2.5V5H14a3.5 3.5 0 0 0-3.5 3.5V11H8v3.5h2.5V21H14v-6.5h2.5l.5-3.5h-3V9a.5.5 0 0 1 .5-.5z"/>',
        'tiktok' => '<path d="M14 4v10.5a3.5 3.5 0 1 1-3.5-3.5"/><path d="M14 4c.5 2.5 2.3 4 5 4.2"/>',
        'pinterest' => '<circle cx="12" cy="12" r="8.5"/><path d="M11 9.5c.5-1.5 4-1.6 4 1.3 0 2.2-1.6 3.4-3 2.7M11.6 10.5L9.5 19.5"/>',
        'whatsapp' => '<path d="M5 19l1.1-3.6A7.5 7.5 0 1 1 9 18.3z"/><path d="M9.5 9.5c0 2.5 2.5 5 5 5l1-1.2-1.8-.8-.8.8c-.9-.4-1.6-1.1-2-2l.8-.8-.8-1.8z"/>',
        'zoom' => '<circle cx="11" cy="11" r="6.5"/><path d="M20 20l-4.2-4.2M11 8.5v5M8.5 11h5"/>',
        'check' => '<path d="M5 12.5l4.5 4.5L19 7.5"/>',
        'ruler' => '<path d="M3 15.5L15.5 3 21 8.5 8.5 21z"/><path d="M7 11.5l2 2M10 8.5l1.5 1.5M13 5.5l2 2"/>',
    ];
    $fill = $name === 'star' ? 'currentColor' : 'none';
    return '<svg class="i i-' . $name . '" width="' . $size . '" height="' . $size . '" viewBox="0 0 24 24" fill="' . $fill . '" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' . ($p[$name] ?? '') . '</svg>';
}
function price_html(array $p) {
    if (on_sale($p)) return '<span class="price"><span class="price-now sale">' . money(effective_price($p)) . '</span><s class="price-was">' . money($p['price']) . '</s></span>';
    return '<span class="price"><span class="price-now">' . money($p['price']) . '</span></span>';
}
function stars($avg, $size = 14) {
    $out = '<span class="stars" aria-label="' . number_format($avg, 1) . ' out of 5">';
    for ($i = 1; $i <= 5; $i++) $out .= '<span class="' . ($avg >= $i - 0.25 ? 'on' : '') . '">' . icon('star', $size) . '</span>';
    return $out . '</span>';
}
function product_card(array $p, array $wish = [], $eager = false) {
    $url = route('product', ['slug' => $p['slug']]);
    $sold = (int)$p['stock'] <= 0;
    $h = '<article class="card' . ($sold ? ' is-sold' : '') . '">';
    $h .= '<div class="card-media"><a href="' . e($url) . '" class="card-img" tabindex="-1" aria-hidden="true">';
    if ($p['image']) {
        $h .= '<img src="' . e(img_url($p['image'], 'sm')) . '" ' . ($p['image'] && img_srcset($p['image']) ? 'srcset="' . img_srcset($p['image']) . '" sizes="(max-width:640px) 50vw, (max-width:1024px) 33vw, 25vw" ' : '') . 'alt="' . e($p['name']) . '" width="600" height="800"' . ($eager ? '' : ' loading="lazy"') . ' decoding="async">';
        if ($p['image2']) $h .= '<img class="alt" src="' . e(img_url($p['image2'], 'sm')) . '" alt="" width="600" height="800" loading="lazy" decoding="async">';
    } else $h .= '<span class="card-noimg">' . e(setting('store_name')) . '</span>';
    $h .= '</a>';
    if ($sold) $h .= '<span class="tag">Sold out</span>';
    elseif (on_sale($p)) $h .= '<span class="tag tag-sale">−' . discount_pct($p) . '%</span>';
    elseif ($p['is_new']) $h .= '<span class="tag">New</span>';
    $saved = in_array((int)$p['id'], $wish, true);
    $h .= '<button type="button" class="wish' . ($saved ? ' on' : '') . '" data-wish="' . (int)$p['id'] . '" aria-pressed="' . ($saved ? 'true' : 'false') . '" aria-label="Save ' . e($p['name']) . ' to wishlist">' . icon('heart', 18) . '</button>';
    if (!$sold) $h .= '<button type="button" class="quick" data-quick="' . e($p['slug']) . '">Quick add<span class="quick-plus">' . icon('plus', 16) . '</span></button>';
    $h .= '</div><div class="card-body"><h3 class="card-title"><a href="' . e($url) . '">' . e($p['name']) . '</a></h3>' . price_html($p);
    if (count($p['colors']) > 1 || (count($p['colors']) === 1 && $p['colors'][0]['name'] !== '')) {
        $h .= '<div class="swatches" aria-label="Available colours">';
        foreach (array_slice($p['colors'], 0, 5) as $c) $h .= '<span class="dot" style="--c:' . e($c['hex']) . '" title="' . e($c['name']) . '"></span>';
        if (count($p['colors']) > 5) $h .= '<span class="more">+' . (count($p['colors']) - 5) . '</span>';
        $h .= '</div>';
    }
    if (!$sold && (int)$p['stock'] <= 3) $h .= '<p class="card-low">Only a few left</p>';
    return $h . '</div></article>';
}
/** Size/colour/qty selector + add-to-bag. Used on the product page and in quick view. */
function variant_picker(array $p, $mode = 'full') {
    $variants = array_map(function ($v) { return ['id' => (int)$v['id'], 's' => $v['size_id'] ? (int)$v['size_id'] : null, 'c' => $v['color_id'] ? (int)$v['color_id'] : null, 'q' => $v['is_active'] ? (int)$v['stock'] : 0]; }, $p['variants']);
    $colorImgs = [];
    foreach ($p['images'] as $i => $img) if ($img['color_id'] && !isset($colorImgs[$img['color_id']])) $colorImgs[$img['color_id']] = $i;
    $one = function ($list) { return count($list) === 1 ? (int)$list[0]['id'] : ''; };
    ob_start(); ?>
    <form class="picker" data-picker data-variants='<?= e(json_encode($variants)) ?>' data-color-images='<?= e(json_encode((object)$colorImgs)) ?>' novalidate>
      <input type="hidden" name="product_id" value="<?= (int)$p['id'] ?>">
      <input type="hidden" name="color_id" value="<?= $one($p['colors']) ?>">
      <input type="hidden" name="size_id" value="<?= $one($p['sizes']) ?>">
      <?php if ($p['colors']): ?>
      <fieldset class="opt">
        <legend>Colour <span class="opt-val" data-color-name><?= count($p['colors']) === 1 ? e($p['colors'][0]['name']) : '' ?></span></legend>
        <div class="opt-colors">
          <?php foreach ($p['colors'] as $c): ?>
          <button type="button" class="opt-color<?= count($p['colors']) === 1 ? ' on' : '' ?>" data-color="<?= (int)$c['id'] ?>" data-name="<?= e($c['name']) ?>" style="--c:<?= e($c['hex']) ?>" aria-label="<?= e($c['name']) ?>" aria-pressed="<?= count($p['colors']) === 1 ? 'true' : 'false' ?>"><span></span></button>
          <?php endforeach; ?>
        </div>
      </fieldset>
      <?php endif; ?>
      <?php if ($p['sizes']): ?>
      <fieldset class="opt">
        <legend>Size <span class="opt-val" data-size-name><?= count($p['sizes']) === 1 ? e($p['sizes'][0]['name']) : '' ?></span>
          <?php if ($mode === 'full'): ?><button type="button" class="link-btn size-guide-btn" data-open="sizeGuide"><?= icon('ruler', 16) ?> Size guide</button><?php endif; ?>
        </legend>
        <div class="opt-sizes">
          <?php foreach ($p['sizes'] as $s): ?>
          <button type="button" class="opt-size<?= count($p['sizes']) === 1 ? ' on' : '' ?>" data-size="<?= (int)$s['id'] ?>" data-name="<?= e($s['name']) ?>" aria-pressed="<?= count($p['sizes']) === 1 ? 'true' : 'false' ?>"><?= e($s['name']) ?></button>
          <?php endforeach; ?>
        </div>
      </fieldset>
      <?php endif; ?>
      <p class="stock-msg" data-stock-msg aria-live="polite"></p>
      <div class="buy-row">
        <div class="qty" data-qty>
          <button type="button" data-step="-1" aria-label="Decrease quantity"><?= icon('minus', 16) ?></button>
          <input type="number" name="qty" value="1" min="1" max="20" inputmode="numeric" aria-label="Quantity">
          <button type="button" data-step="1" aria-label="Increase quantity"><?= icon('plus', 16) ?></button>
        </div>
        <button type="submit" class="btn btn-dark btn-block" data-add>Add to bag</button>
      </div>
      <?php if ($mode === 'full'): ?><button type="button" class="btn btn-outline btn-block" data-buy-now>Buy it now</button><?php endif; ?>
      <p class="form-error" data-picker-error role="alert"></p>
    </form>
    <?php return ob_get_clean();
}
function cart_drawer_html() {
    $cart = cart_get(false);
    $items = $cart ? cart_items($cart['id']) : [];
    $t = cart_totals($items, $cart['coupon_code'] ?? null);
    ob_start(); ?>
    <div class="drawer-head"><h2>Your bag <span class="muted">(<?= $t['count'] ?>)</span></h2><button type="button" class="icon-btn" data-close-drawer aria-label="Close bag"><?= icon('close') ?></button></div>
    <?php if (!$items): ?>
      <div class="drawer-empty"><p class="display-sm">Your bag is empty.</p><p class="muted">Take a look at what's new this season.</p><a class="btn btn-dark" href="<?= e(route('shop', ['new' => 1])) ?>">Shop new arrivals</a></div>
    <?php else: ?>
      <?php if ($t['free_shipping_threshold'] > 0): $pct = min(100, round(100 - $t['free_shipping_remaining'] / $t['free_shipping_threshold'] * 100)); ?>
      <div class="ship-meter"><p><?= $t['free_shipping_remaining'] > 0 ? 'You are <strong>' . money($t['free_shipping_remaining']) . '</strong> away from free delivery.' : 'Your order ships <strong>free</strong>.' ?></p><span class="bar"><span style="width:<?= $pct ?>%"></span></span></div>
      <?php endif; ?>
      <ul class="drawer-items">
        <?php foreach ($items as $it): ?>
        <li class="line<?= $it['available'] ? '' : ' line-warn' ?>">
          <a class="line-img" href="<?= e(route('product', ['slug' => $it['slug']])) ?>"><?php if ($it['image']): ?><img src="<?= e(img_url($it['image'], 'sm')) ?>" alt="" loading="lazy"><?php endif; ?></a>
          <div class="line-info">
            <a class="line-name" href="<?= e(route('product', ['slug' => $it['slug']])) ?>"><?= e($it['name']) ?></a>
            <p class="line-var"><?= e(variant_label($it)) ?></p>
            <?php if (!$it['available']): ?><p class="line-alert"><?= (int)$it['stock'] > 0 ? 'Only ' . (int)$it['stock'] . ' available' : 'Sold out — please remove' ?></p><?php endif; ?>
            <div class="line-foot">
              <div class="qty qty-sm" data-line-qty="<?= (int)$it['item_id'] ?>">
                <button type="button" data-step="-1" aria-label="Decrease"><?= icon('minus', 14) ?></button>
                <input type="number" value="<?= (int)$it['quantity'] ?>" min="0" max="20" aria-label="Quantity">
                <button type="button" data-step="1" aria-label="Increase"><?= icon('plus', 14) ?></button>
              </div>
              <span class="line-price"><?= money($it['line_total']) ?></span>
            </div>
            <button type="button" class="link-btn line-remove" data-remove="<?= (int)$it['item_id'] ?>">Remove</button>
          </div>
        </li>
        <?php endforeach; ?>
      </ul>
      <div class="drawer-foot">
        <dl class="sum">
          <div><dt>Subtotal</dt><dd><?= money($t['subtotal']) ?></dd></div>
          <?php if ($t['discount'] > 0): ?><div class="sum-disc"><dt>Discount (<?= e($t['coupon']) ?>)</dt><dd>−<?= money($t['discount']) ?></dd></div><?php endif; ?>
          <div><dt>Delivery</dt><dd><?= $t['shipping'] > 0 ? money($t['shipping']) : 'Free' ?></dd></div>
          <div class="sum-total"><dt>Total</dt><dd><?= money($t['total']) ?></dd></div>
        </dl>
        <a class="btn btn-dark btn-block" href="<?= e(route('checkout')) ?>">Checkout</a>
        <a class="btn btn-link btn-block" href="<?= e(route('cart')) ?>">View bag &amp; apply a code</a>
      </div>
    <?php endif;
    return ob_get_clean();
}

function render_head($title, $desc = '', array $o = []) {
    $store = setting('store_name');
    $fullTitle = $title ? $title . ' — ' . $store : setting('meta_title', $store);
    $desc = $desc ?: setting('meta_description');
    $scheme = cs_is_https() ? 'https' : 'http';
    $canonical = $scheme . '://' . ($_SERVER['HTTP_HOST'] ?? 'localhost') . strtok($_SERVER['REQUEST_URI'] ?? '/', '#');
    $pixel = preg_replace('/\D/', '', setting('fb_pixel_id'));
    ?><!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<title><?= e($fullTitle) ?></title>
<meta name="description" content="<?= e(str_limit($desc, 300)) ?>">
<?php if (!empty($o['keywords'])): ?><meta name="keywords" content="<?= e($o['keywords']) ?>"><?php endif; ?>
<?php if (!empty($o['noindex']) || le_preview()): ?><meta name="robots" content="noindex"><?php endif; ?>
<link rel="canonical" href="<?= e($o['canonical'] ?? $canonical) ?>">
<meta property="og:site_name" content="<?= e($store) ?>">
<meta property="og:title" content="<?= e($fullTitle) ?>">
<meta property="og:description" content="<?= e(str_limit($desc, 300)) ?>">
<meta property="og:type" content="<?= e($o['og_type'] ?? 'website') ?>">
<?php if (!empty($o['image'])): ?><meta property="og:image" content="<?= e($scheme . '://' . ($_SERVER['HTTP_HOST'] ?? 'localhost') . asset($o['image'])) ?>"><?php endif; ?>
<meta name="theme-color" content="#F7F5F0">
<meta name="csrf-token" content="<?= e(csrf_token()) ?>">
<?php if (setting('favicon')): ?><link rel="icon" href="<?= e(asset(setting('favicon'))) ?>"><?php else: ?><link rel="icon" href="data:image/svg+xml,<?= rawurlencode('<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 64 64"><rect width="64" height="64" fill="#191919"/><text x="32" y="44" font-family="Georgia,serif" font-size="34" text-anchor="middle" fill="#F7F5F0">' . e(mb_substr($store, 0, 1)) . '</text></svg>') ?>"><?php endif; ?>
<link rel="preconnect" href="https://fonts.googleapis.com"><link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link rel="stylesheet" href="<?= e(le_fonts_url()) ?>">
<link rel="stylesheet" href="<?= e(asset('assets/css/store.css')) ?>?v=<?= CS_VERSION ?>">
<?= le_head_css() ?>
<?php if (le_preview()): ?><style>[data-le-hidden]{display:none!important}</style><?php endif; ?>
<?php if (!empty($o['jsonld'])): ?><script type="application/ld+json"><?= json_encode($o['jsonld'], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) ?></script><?php endif; ?>
<?php if ($pixel && !le_preview()): ?>
<script>!function(f,b,e,v,n,t,s){if(f.fbq)return;n=f.fbq=function(){n.callMethod?n.callMethod.apply(n,arguments):n.queue.push(arguments)};if(!f._fbq)f._fbq=n;n.push=n;n.loaded=!0;n.version='2.0';n.queue=[];t=b.createElement(e);t.async=!0;t.src=v;s=b.getElementsByTagName(e)[0];s.parentNode.insertBefore(t,s)}(window,document,'script','https://connect.facebook.net/en_US/fbevents.js');fbq('init','<?= $pixel ?>');fbq('track','PageView');<?= $o['pixel'] ?? '' ?></script>
<?php endif; ?>
</head>
<body class="<?= e($o['body_class'] ?? '') ?>">
<a class="skip" href="#main">Skip to content</a>
<?php render_header();
}

function render_header() {
    $store = setting('store_name');
    $ann = array_values(array_filter(array_map('trim', explode("\n", setting('announcements')))));
    $depts = []; $types = [];
    foreach (categories_active() as $c) { if (in_array($c['slug'], ['women', 'men'], true)) $depts[$c['slug']] = $c; elseif (!$c['parent_id']) $types[] = $c; }
    $count = cart_count();
    $wishCount = count(wishlist_ids());
    $cust = customer_current();
    if ($ann && le_show('announcement')): ?>
<div class="announce"<?= le_sec('announcement') ?>>
  <div class="announce-track"<?= le_attr('s.announcements', 'text', 'Announcements (one per line)') ?>>
    <?php foreach ($ann as $i => $a): ?><p class="announce-item<?= $i === 0 ? ' on' : '' ?>"><?= e($a) ?></p><?php endforeach; ?>
  </div>
</div>
<?php endif; ?>
<header class="site-header" id="siteHeader"<?= le_attr('x.header', 'block', 'Header') ?>>
  <div class="hdr">
    <button type="button" class="icon-btn hdr-menu" id="menuButton" data-open-menu aria-label="Open menu" aria-controls="mobileNavPanel" aria-expanded="false"><?= icon('menu', 22) ?></button>
    <nav class="hdr-nav" aria-label="Main">
      <a href="<?= e(route('shop', ['new' => 1])) ?>">New Arrivals</a>
      <?php foreach ($depts as $d): ?><a href="<?= e(route('category', ['slug' => $d['slug']])) ?>"><?= e($d['name']) ?></a><?php endforeach; ?>
      <div class="has-menu">
        <button type="button" class="hdr-link" aria-expanded="false" aria-haspopup="true">Clothing <?= icon('chevd', 14) ?></button>
        <div class="mega" role="menu">
          <div class="mega-inner">
            <div class="mega-col">
              <p class="eyebrow">Categories</p>
              <ul><?php foreach ($types as $c): ?><li><a role="menuitem" href="<?= e(route('category', ['slug' => $c['slug']])) ?>"><?= e($c['name']) ?></a></li><?php endforeach; ?>
              <li><a role="menuitem" href="<?= e(route('shop')) ?>">Shop all</a></li></ul>
            </div>
            <?php foreach (array_slice($types, 0, 2) as $c): if (!$c['image']) continue; ?>
            <a class="mega-feature" href="<?= e(route('category', ['slug' => $c['slug']])) ?>"><img src="<?= e(img_url($c['image'], 'sm')) ?>" alt="" loading="lazy"><span><?= e($c['name']) ?></span></a>
            <?php endforeach; ?>
          </div>
        </div>
      </div>
      <a href="<?= e(route('shop', ['sale' => 1])) ?>" class="nav-sale">Sale</a>
    </nav>
    <a class="logo" href="<?= e(route('home')) ?>" aria-label="<?= e($store) ?> home"<?= le_attr('s.store_name', 'text', 'Store name') ?>>
      <?php if (setting('logo')): ?><img src="<?= e(asset(setting('logo'))) ?>" alt="<?= e($store) ?>" height="36"><?php else: ?><?= e($store) ?><?php endif; ?>
    </a>
    <div class="hdr-icons">
      <button type="button" class="icon-btn" data-open-search aria-label="Search"><?= icon('search') ?></button>
      <a class="icon-btn hide-sm" href="<?= e(route('account')) ?>" aria-label="<?= $cust ? 'My account' : 'Sign in' ?>"><?= icon('user') ?></a>
      <a class="icon-btn hide-sm" href="<?= e(route('wishlist')) ?>" aria-label="Wishlist"><?= icon('heart') ?><span class="badge" data-wish-count<?= $wishCount ? '' : ' hidden' ?>><?= $wishCount ?></span></a>
      <a class="icon-btn" href="<?= e(route('cart')) ?>" data-open-drawer aria-label="Shopping bag"><?= icon('bag') ?><span class="badge" data-cart-count<?= $count ? '' : ' hidden' ?>><?= $count ?></span></a>
    </div>
  </div>
</header>
<div class="search-panel" id="searchPanel" hidden>
  <form action="<?= e(route('shop')) ?>" method="get" role="search" class="search-form">
    <?php if (!clean_urls()): ?><input type="hidden" name="route" value="shop"><?php endif; ?>
    <?= icon('search', 22) ?><input type="search" name="q" placeholder="Search for shirts, dresses, denim…" aria-label="Search products" autocomplete="off">
    <button type="button" class="icon-btn" data-close-search aria-label="Close search"><?= icon('close') ?></button>
  </form>
  <div class="search-suggest"><span class="muted">Popular:</span> <?php foreach (array_slice($types, 0, 5) as $c): ?><a href="<?= e(route('category', ['slug' => $c['slug']])) ?>"><?= e($c['name']) ?></a><?php endforeach; ?></div>
</div>
<div class="mnav" id="mobileNav" aria-hidden="true">
  <div class="mnav-backdrop" data-close-menu aria-hidden="true"></div>
  <div class="mnav-panel" id="mobileNavPanel" role="dialog" aria-modal="true" aria-label="Main menu" tabindex="-1">
    <div class="mnav-head">
      <a class="logo logo-sm" href="<?= e(route('home')) ?>" data-mnav-link><?= e($store) ?></a>
      <button type="button" class="icon-btn mnav-close" data-close-menu aria-label="Close menu"><?= icon('close', 22) ?></button>
    </div>
    <nav class="mnav-links" aria-label="Mobile">
      <a href="<?= e(route('home')) ?>" data-mnav-link>Home <?= icon('chev', 16) ?></a>
      <a href="<?= e(route('shop', ['new' => 1])) ?>" data-mnav-link>New Arrivals <?= icon('chev', 16) ?></a>
      <a href="<?= e(isset($depts['men']) ? route('category', ['slug' => 'men']) : route('shop', ['gender' => 'men'])) ?>" data-mnav-link>Men <?= icon('chev', 16) ?></a>
      <a href="<?= e(isset($depts['women']) ? route('category', ['slug' => 'women']) : route('shop', ['gender' => 'women'])) ?>" data-mnav-link>Women <?= icon('chev', 16) ?></a>
      <div class="mnav-group">
        <button type="button" class="mnav-toggle" aria-expanded="false" aria-controls="mnavCats" data-mnav-toggle>Categories <?= icon('chevd', 16) ?></button>
        <div class="mnav-sub" id="mnavCats" hidden>
          <?php foreach ($types as $c): ?><a href="<?= e(route('category', ['slug' => $c['slug']])) ?>" data-mnav-link><?= e($c['name']) ?></a><?php endforeach; ?>
          <a href="<?= e(route('shop')) ?>" data-mnav-link>Shop all</a>
        </div>
      </div>
      <a href="<?= e(route('shop', ['sale' => 1])) ?>" class="nav-sale" data-mnav-link>Sale <?= icon('chev', 16) ?></a>
    </nav>
    <div class="mnav-foot">
      <a href="<?= e(route('account')) ?>" data-mnav-link><?= icon('user', 18) ?> <span><?= $cust ? 'My Account' : 'My Account · Sign in' ?></span></a>
      <a href="<?= e(route('wishlist')) ?>" data-mnav-link><?= icon('heart', 18) ?> <span>Wishlist</span><span class="mnav-count" data-wish-count<?= $wishCount ? '' : ' hidden' ?>><?= $wishCount ?></span></a>
      <a href="<?= e(route('cart')) ?>" data-mnav-link><?= icon('bag', 18) ?> <span>Cart</span><span class="mnav-count" data-cart-count<?= $count ? '' : ' hidden' ?>><?= $count ?></span></a>
      <a href="<?= e(route('track')) ?>" data-mnav-link class="muted"><?= icon('truck', 18) ?> <span>Track an order</span></a>
    </div>
  </div>
</div>
<aside class="drawer" id="cartDrawer" aria-label="Shopping bag" hidden><div class="drawer-panel" id="cartDrawerInner"><?= cart_drawer_html() ?></div></aside>
<div class="modal" id="quickView" hidden><div class="modal-box modal-wide" role="dialog" aria-modal="true" aria-label="Quick view"><button type="button" class="icon-btn modal-x" data-close-modal aria-label="Close"><?= icon('close') ?></button><div class="modal-body" id="quickViewBody"></div></div></div>
<main id="main">
<?php
    foreach (flashes() as $f) echo '<div class="flash flash-' . e($f['type']) . '" role="status"><div class="wrap">' . e($f['msg']) . '</div></div>';
}

function render_footer() {
    $store = setting('store_name');
    $socials = ['instagram' => 'Instagram', 'facebook' => 'Facebook', 'tiktok' => 'TikTok', 'pinterest' => 'Pinterest'];
    $wa = preg_replace('/\D/', '', setting('contact_whatsapp'));
    ?>
</main>
<footer class="site-footer"<?= le_attr('x.footer', 'block', 'Footer') ?>>
  <div class="wrap">
    <div class="foot-top">
      <div class="foot-brand">
        <a class="logo" href="<?= e(route('home')) ?>"><?php if (setting('logo')): ?><img src="<?= e(asset(setting('logo'))) ?>" alt="<?= e($store) ?>" height="34"><?php else: ?><?= e($store) ?><?php endif; ?></a>
        <p<?= le_attr('s.footer_about', 'text', 'Footer about text') ?>><?= e(setting('footer_about')) ?></p>
        <div class="socials">
          <?php foreach ($socials as $k => $label): $u = setting('social_' . $k); if (!$u) continue; ?>
          <a href="<?= e($u) ?>" target="_blank" rel="noopener" aria-label="<?= e($label) ?>"><?= icon($k, 20) ?></a>
          <?php endforeach; ?>
        </div>
      </div>
      <div class="foot-col">
        <h3>Shop</h3>
        <ul>
          <li><a href="<?= e(route('shop', ['new' => 1])) ?>">New arrivals</a></li>
          <li><a href="<?= e(route('category', ['slug' => 'women'])) ?>">Women</a></li>
          <li><a href="<?= e(route('category', ['slug' => 'men'])) ?>">Men</a></li>
          <li><a href="<?= e(route('shop', ['sale' => 1])) ?>">Sale</a></li>
        </ul>
      </div>
      <div class="foot-col">
        <h3>Customer care</h3>
        <ul>
          <li><a href="<?= e(route('page', ['slug' => 'contact'])) ?>">Contact us</a></li>
          <li><a href="<?= e(route('page', ['slug' => 'shipping'])) ?>">Shipping policy</a></li>
          <li><a href="<?= e(route('page', ['slug' => 'returns'])) ?>">Returns &amp; exchanges</a></li>
          <li><a href="<?= e(route('track')) ?>">Track your order</a></li>
          <li><a href="<?= e(route('account')) ?>">My account</a></li>
        </ul>
      </div>
      <div class="foot-col">
        <h3>Company</h3>
        <ul>
          <li><a href="<?= e(route('page', ['slug' => 'about'])) ?>">About us</a></li>
          <li><a href="<?= e(route('page', ['slug' => 'privacy'])) ?>">Privacy policy</a></li>
          <li><a href="<?= e(route('page', ['slug' => 'terms'])) ?>">Terms &amp; conditions</a></li>
        </ul>
      </div>
      <div class="foot-col foot-contact">
        <h3>Get in touch</h3>
        <ul>
          <?php if (setting('contact_phone')): ?><li><a href="tel:<?= e(preg_replace('/[^0-9+]/', '', setting('contact_phone'))) ?>"><?= e(setting('contact_phone')) ?></a></li><?php endif; ?>
          <?php if ($wa): ?><li><a href="https://wa.me/<?= e($wa) ?>" target="_blank" rel="noopener">WhatsApp us</a></li><?php endif; ?>
          <?php if (setting('contact_email')): ?><li><a href="mailto:<?= e(setting('contact_email')) ?>"><?= e(setting('contact_email')) ?></a></li><?php endif; ?>
          <?php if (setting('contact_hours')): ?><li class="muted"><?= e(setting('contact_hours')) ?></li><?php endif; ?>
        </ul>
        <form class="foot-news" data-newsletter novalidate>
          <label for="footNews" class="sr">Email for newsletter</label>
          <input id="footNews" type="email" name="email" placeholder="Email for news &amp; restocks" required>
          <button type="submit" aria-label="Subscribe"><?= icon('arrow', 18) ?></button>
          <p class="form-msg" role="status"></p>
        </form>
      </div>
    </div>
    <div class="foot-bottom">
      <p>© <?= date('Y') ?> <?= e($store) ?>. All rights reserved.</p>
      <p class="pay-note">Cash on delivery available nationwide<?= isset(payment_methods_enabled()['bank_transfer']) ? ' · Bank transfer' : '' ?></p>
    </div>
  </div>
</footer>
<div class="toast" id="toast" role="status" aria-live="polite"></div>
<script>window.STORE = { routes: { quick: <?= json_encode(route('quick')) ?>, checkout: <?= json_encode(route('checkout')) ?>, ajax: <?= json_encode(base_path() . '/index.php') ?> }, pixel: <?= setting('fb_pixel_id') && !le_preview() ? 'true' : 'false' ?> };</script>
<script src="<?= e(asset('assets/js/store.js')) ?>?v=<?= CS_VERSION ?>" defer></script>
</body>
</html>
<?php }

function not_found() {
    http_response_code(404);
    render_head('Page not found', '', ['noindex' => true]); ?>
    <section class="wrap page-empty"><p class="eyebrow">404</p><h1 class="display">This page has moved on.</h1><p class="muted">The link may be old, or the piece may no longer be available.</p><a class="btn btn-dark" href="<?= e(route('shop')) ?>">Continue shopping</a></section>
    <?php render_footer(); exit;
}
function pk_cities_datalist() {
    $o = '<datalist id="pkCities">';
    foreach (['Karachi', 'Lahore', 'Islamabad', 'Rawalpindi', 'Faisalabad', 'Multan', 'Peshawar', 'Quetta', 'Sialkot', 'Gujranwala', 'Hyderabad', 'Bahawalpur', 'Sargodha', 'Abbottabad', 'Sukkur', 'Gujrat', 'Sahiwal', 'Mardan'] as $c) $o .= '<option value="' . $c . '">';
    return $o . '</datalist>';
}
function section_head($title, $titleKey, $link = null, $linkText = 'View all', $sub = '', $subKey = '') { ?>
    <div class="sec-head">
      <div><h2 class="display"<?= $titleKey ? le_attr($titleKey, 'text', 'Section title') : '' ?>><?= e($title) ?></h2><?php if ($sub !== ''): ?><p class="muted"<?= $subKey ? le_attr($subKey, 'text', 'Section subtitle') : '' ?>><?= e($sub) ?></p><?php endif; ?></div>
      <?php if ($link): ?><a class="arrow-link" href="<?= e($link) ?>"><?= e($linkText) ?> <?= icon('arrow', 16) ?></a><?php endif; ?>
    </div>
<?php }
function product_grid(array $products, array $wish, $class = '') {
    echo '<div class="grid ' . e($class) . '">';
    foreach ($products as $i => $p) echo product_card($p, $wish, $i < 4);
    echo '</div>';
}

// =====================================================================
//  Routes
// =====================================================================
switch ($route) {

// ---------------------------------------------------------------- home
case 'home':
    $wish = wishlist_ids();
    $heroes = q_all("SELECT * FROM banners WHERE placement = 'hero' AND is_active = 1 ORDER BY sort_order, id");
    $hero = $heroes[0] ?? null;
    $campaign = q_one("SELECT * FROM banners WHERE placement = 'campaign' AND is_active = 1 ORDER BY sort_order, id LIMIT 1");
    $story = q_one("SELECT * FROM banners WHERE placement = 'story' AND is_active = 1 ORDER BY sort_order, id LIMIT 1");
    [$featured] = products_query(['featured' => 1, 'sort' => 'featured', 'limit' => 8]);
    if (!$featured) [$featured] = products_query(['sort' => 'newest', 'limit' => 8]);
    [$newIn] = products_query(['new' => 1, 'sort' => 'newest', 'limit' => 8]);
    [$best] = products_query(['bestseller' => 1, 'sort' => 'bestselling', 'limit' => 4]);
    $cats = array_values(array_filter(categories_active(), function ($c) { return $c['show_on_home'] && !$c['parent_id']; }));
    render_head('', '', ['image' => $hero['image'] ?? null, 'body_class' => 'is-home']);

    if ($hero && le_show('hero')): $multi = count($heroes) > 1; ?>
    <section class="hero<?= $multi ? ' hero-slider' : '' ?>"<?= le_sec('hero') ?> data-hero<?= $multi ? ' data-autoplay="6000"' : '' ?> aria-roledescription="carousel" aria-label="Featured">
      <div class="hero-track" data-hero-track>
      <?php foreach ($heroes as $i => $hb): ?>
        <div class="hero-slide<?= $i === 0 ? ' on' : '' ?>" data-hero-slide role="group" aria-roledescription="slide" aria-label="<?= ($i + 1) . ' of ' . count($heroes) ?>"<?= $i ? ' aria-hidden="true"' : '' ?>>
          <picture class="hero-media">
            <?php if ($hb['image_mobile']): ?><source media="(max-width:640px)" srcset="<?= e(asset($hb['image_mobile'])) ?>"><?php endif; ?>
            <img src="<?= e(asset($hb['image'])) ?>" alt=""<?= $i === 0 ? ' fetchpriority="high"' : ' loading="lazy"' ?> style="object-position:<?= e($hb['focal_point']) ?>"<?= le_attr('b.' . $hb['id'] . '.image', 'image', 'Hero image') ?>>
          </picture>
          <div class="hero-inner wrap">
            <div class="hero-copy">
              <?php if ($hb['eyebrow']): ?><p class="eyebrow"<?= le_attr('b.' . $hb['id'] . '.eyebrow', 'text', 'Hero eyebrow') ?>><?= e($hb['eyebrow']) ?></p><?php endif; ?>
              <h1 class="hero-title"<?= le_attr('b.' . $hb['id'] . '.title', 'text', 'Hero heading') ?>><?= e($hb['title']) ?></h1>
              <?php if ($hb['subtitle']): ?><p class="hero-sub"<?= le_attr('b.' . $hb['id'] . '.subtitle', 'text', 'Hero text') ?>><?= e($hb['subtitle']) ?></p><?php endif; ?>
              <div class="hero-ctas">
                <?php if ($hb['cta_text']): ?><a class="btn btn-light" href="<?= e(link_to($hb['cta_link'])) ?>"<?= le_attr('b.' . $hb['id'] . '.cta_text', 'text', 'Hero button') ?>><?= e($hb['cta_text']) ?></a><?php endif; ?>
                <?php if ($hb['cta2_text']): ?><a class="btn btn-ghost-light" href="<?= e(link_to($hb['cta2_link'])) ?>"<?= le_attr('b.' . $hb['id'] . '.cta2_text', 'text', 'Hero second button') ?>><?= e($hb['cta2_text']) ?></a><?php endif; ?>
              </div>
            </div>
          </div>
        </div>
      <?php endforeach; ?>
      </div>
      <?php if ($multi): ?>
      <button type="button" class="hero-arrow hero-prev" data-hero-prev aria-label="Previous slide"><?= icon('chev', 22) ?></button>
      <button type="button" class="hero-arrow hero-next" data-hero-next aria-label="Next slide"><?= icon('chev', 22) ?></button>
      <div class="hero-dots" data-hero-dots role="tablist" aria-label="Choose slide"><?php foreach ($heroes as $i => $hb): ?><button type="button" class="<?= $i === 0 ? 'on' : '' ?>" data-hero-dot="<?= $i ?>" role="tab" aria-label="Slide <?= $i + 1 ?>"<?= $i === 0 ? ' aria-selected="true"' : '' ?>></button><?php endforeach; ?></div>
      <?php endif; ?>
    </section>
    <?php endif; ?>

    <?php if ($cats && le_show('categories')): ?>
    <section class="sec wrap"<?= le_sec('categories') ?>>
      <?php section_head(setting('home_title_categories'), 's.home_title_categories', route('shop'), 'Shop all'); ?>
      <div class="cat-row">
        <?php foreach (array_slice($cats, 0, 7) as $i => $c): ?>
        <a class="cat" href="<?= e(route('category', ['slug' => $c['slug']])) ?>">
          <span class="cat-img"><?php if ($c['image']): ?><img src="<?= e(img_url($c['image'], 'sm')) ?>" alt="" loading="lazy" width="600" height="800"><?php endif; ?></span>
          <span class="cat-name"><?= e($c['name']) ?></span>
        </a>
        <?php endforeach; ?>
        <a class="cat" href="<?= e(route('shop', ['new' => 1])) ?>">
          <span class="cat-img"><img src="<?= e(img_url('assets/seed/cat-new.jpg', 'sm')) ?>" alt="" loading="lazy" width="600" height="800"></span>
          <span class="cat-name">New Arrivals</span>
        </a>
      </div>
    </section>
    <?php endif; ?>

    <?php if ($featured && le_show('featured')): ?>
    <section class="sec wrap"<?= le_sec('featured') ?>>
      <?php section_head(setting('home_title_featured'), 's.home_title_featured', route('shop'), 'View all', setting('home_sub_featured'), 's.home_sub_featured'); ?>
      <?php product_grid($featured, $wish); ?>
    </section>
    <?php endif; ?>

    <?php if ($campaign && le_show('campaign')): ?>
    <section class="campaign"<?= le_sec('campaign') ?>>
      <img class="campaign-img" src="<?= e(asset($campaign['image'])) ?>" alt="" loading="lazy" style="object-position:<?= e($campaign['focal_point']) ?>"<?= le_attr('b.' . $campaign['id'] . '.image', 'image', 'Campaign image') ?>>
      <div class="wrap campaign-inner">
        <div class="campaign-copy">
          <?php if ($campaign['eyebrow']): ?><p class="eyebrow"<?= le_attr('b.' . $campaign['id'] . '.eyebrow', 'text', 'Campaign eyebrow') ?>><?= e($campaign['eyebrow']) ?></p><?php endif; ?>
          <h2 class="display-lg"<?= le_attr('b.' . $campaign['id'] . '.title', 'text', 'Campaign heading') ?>><?= e($campaign['title']) ?></h2>
          <?php if ($campaign['subtitle']): ?><p<?= le_attr('b.' . $campaign['id'] . '.subtitle', 'text', 'Campaign text') ?>><?= e($campaign['subtitle']) ?></p><?php endif; ?>
          <?php if ($campaign['cta_text']): ?><a class="btn btn-light" href="<?= e(link_to($campaign['cta_link'])) ?>"<?= le_attr('b.' . $campaign['id'] . '.cta_text', 'text', 'Campaign button') ?>><?= e($campaign['cta_text']) ?></a><?php endif; ?>
        </div>
      </div>
    </section>
    <?php endif; ?>

    <?php if ($newIn && le_show('new')): ?>
    <section class="sec wrap"<?= le_sec('new') ?>>
      <?php section_head(setting('home_title_new'), 's.home_title_new', route('shop', ['new' => 1])); ?>
      <?php product_grid($newIn, $wish, 'grid-scroll'); ?>
    </section>
    <?php endif; ?>

    <?php if ($story && le_show('story')): ?>
    <section class="story"<?= le_sec('story') ?>>
      <div class="wrap story-inner">
        <div class="story-img"><img src="<?= e(asset($story['image'])) ?>" alt="" loading="lazy"<?= le_attr('b.' . $story['id'] . '.image', 'image', 'Story image') ?>></div>
        <div class="story-copy">
          <?php if ($story['eyebrow']): ?><p class="eyebrow"<?= le_attr('b.' . $story['id'] . '.eyebrow', 'text', 'Story eyebrow') ?>><?= e($story['eyebrow']) ?></p><?php endif; ?>
          <h2 class="display-lg"<?= le_attr('b.' . $story['id'] . '.title', 'text', 'Story heading') ?>><?= e($story['title']) ?></h2>
          <?php if ($story['subtitle']): ?><p class="lead"<?= le_attr('b.' . $story['id'] . '.subtitle', 'text', 'Story text') ?>><?= e($story['subtitle']) ?></p><?php endif; ?>
          <ul class="values">
            <li><?= icon('truck', 22) ?><span><strong>Nationwide delivery</strong>Cash on delivery to every city</span></li>
            <li><?= icon('return', 22) ?><span><strong>7-day exchanges</strong>Simple, no-fuss size swaps</span></li>
            <li><?= icon('shield', 22) ?><span><strong>Made to last</strong>Natural fabrics, careful finishing</span></li>
          </ul>
          <?php if ($story['cta_text']): ?><a class="btn btn-outline" href="<?= e(link_to($story['cta_link'])) ?>"<?= le_attr('b.' . $story['id'] . '.cta_text', 'text', 'Story button') ?>><?= e($story['cta_text']) ?></a><?php endif; ?>
        </div>
      </div>
    </section>
    <?php endif; ?>

    <?php if ($best && le_show('bestsellers')): ?>
    <section class="sec wrap"<?= le_sec('bestsellers') ?>>
      <?php section_head(setting('home_title_bestsellers'), 's.home_title_bestsellers', route('shop', ['sort' => 'bestselling'])); ?>
      <?php product_grid($best, $wish); ?>
    </section>
    <?php endif; ?>

    <?php if (le_show('newsletter')): ?>
    <section class="newsletter"<?= le_sec('newsletter') ?>>
      <div class="wrap newsletter-inner">
        <h2 class="display-lg"<?= le_attr('s.newsletter_title', 'text', 'Newsletter heading') ?>><?= e(setting('newsletter_title')) ?></h2>
        <p<?= le_attr('s.newsletter_text', 'text', 'Newsletter text') ?>><?= e(setting('newsletter_text')) ?></p>
        <form class="news-form" data-newsletter novalidate>
          <label for="newsEmail" class="sr">Email address</label>
          <input id="newsEmail" type="email" name="email" placeholder="Your email address" autocomplete="email" required>
          <button type="submit" class="btn btn-light">Subscribe</button>
          <p class="form-msg" role="status"></p>
        </form>
      </div>
    </section>
    <?php endif;
    render_footer();
    break;

// ---------------------------------------------------------------- shop / category
case 'shop':
case 'category':
    $cat = null;
    if ($route === 'category') { $cat = category_by_slug(get('slug')); if (!$cat) not_found(); }
    $f = [
        'q' => mb_substr(get('q'), 0, 80), 'sale' => get('sale') === '1', 'new' => get('new') === '1', 'gender' => get('gender'),
        'sizes' => array_values(array_filter(array_map('strval', (array)($_GET['size'] ?? [])), function ($s) { return $s !== '' && strlen($s) <= 30; })),
        'colors' => array_values(array_filter(array_map('strval', (array)($_GET['color'] ?? [])), function ($s) { return $s !== '' && strlen($s) <= 50; })),
        'min' => get('min'), 'max' => get('max'), 'sort' => get('sort', 'featured'),
    ];
    $page = max(1, (int)get('page', '1')); $per = 12;
    [$products, $total] = products_query($f + ['category' => $cat, 'limit' => $per, 'offset' => ($page - 1) * $per]);
    $pages = max(1, (int)ceil($total / $per));
    $title = $cat ? $cat['name'] : ($f['q'] !== '' ? 'Search: ' . $f['q'] : ($f['sale'] ? 'Sale' : ($f['new'] ? 'New arrivals' : ($f['gender'] === 'women' ? 'Women' : ($f['gender'] === 'men' ? 'Men' : 'Shop all')))));
    $intro = $cat['description'] ?? ($f['sale'] ? 'Selected pieces at reduced prices — while sizes last.' : ($f['new'] ? 'The latest additions to the collection.' : ''));
    // filter options (from the whole published catalogue in this scope)
    $scopeIds = $cat ? category_descendant_ids($cat['id']) : null;
    $scopeSql = $scopeIds ? ' AND EXISTS (SELECT 1 FROM product_categories pc WHERE pc.product_id = p.id AND pc.category_id IN (' . in_placeholders($scopeIds) . '))' : '';
    $sizeOpts = q('SELECT DISTINCT s.name FROM product_sizes s JOIN products p ON p.id = s.product_id WHERE p.is_published = 1' . $scopeSql . ' ORDER BY FIELD(s.name,"XS","S","M","L","XL","XXL","One Size"), LENGTH(s.name), s.name', $scopeIds ?: [])->fetchAll(PDO::FETCH_COLUMN);
    $colorOpts = q_all('SELECT c.name, MIN(c.hex) AS hex FROM product_colors c JOIN products p ON p.id = c.product_id WHERE p.is_published = 1' . $scopeSql . ' GROUP BY c.name ORDER BY c.name', $scopeIds ?: []);
    $wish = wishlist_ids();
    $base = $cat ? ['slug' => $cat['slug']] : [];
    $qs = array_filter(['q' => $f['q'], 'sale' => $f['sale'] ? 1 : null, 'new' => $f['new'] ? 1 : null, 'gender' => $f['gender'] ?: null, 'size' => $f['sizes'] ?: null, 'color' => $f['colors'] ?: null, 'min' => $f['min'] ?: null, 'max' => $f['max'] ?: null, 'sort' => $f['sort'] !== 'featured' ? $f['sort'] : null]);
    render_head($title, $intro ?: '', ['noindex' => $f['q'] !== '' || $page > 1, 'image' => $cat['image'] ?? null]);
    $active = count($f['sizes']) + count($f['colors']) + ($f['min'] !== '' || $f['max'] !== '' ? 1 : 0); ?>
    <section class="listing wrap">
      <nav class="crumbs" aria-label="Breadcrumb"><a href="<?= e(route('home')) ?>">Home</a><span>/</span><?php if ($cat && $cat['parent_id'] && ($par = q_one('SELECT name, slug FROM categories WHERE id = ?', [$cat['parent_id']]))): ?><a href="<?= e(route('category', ['slug' => $par['slug']])) ?>"><?= e($par['name']) ?></a><span>/</span><?php endif; ?><span aria-current="page"><?= e($title) ?></span></nav>
      <header class="listing-head">
        <h1 class="display-lg"><?= e($title) ?></h1>
        <?php if ($intro): ?><p class="muted"><?= e($intro) ?></p><?php endif; ?>
      </header>
      <form class="listing-bar" method="get" action="<?= e($cat ? route('category', ['slug' => $cat['slug']]) : route('shop')) ?>" id="filterForm">
        <?php if (!clean_urls()): ?><input type="hidden" name="route" value="<?= e($route) ?>"><?php if ($cat): ?><input type="hidden" name="slug" value="<?= e($cat['slug']) ?>"><?php endif; endif; ?>
        <?php foreach (['q' => $f['q'], 'sale' => $f['sale'] ? '1' : '', 'new' => $f['new'] ? '1' : '', 'gender' => $f['gender']] as $k => $v) if ($v !== '') echo '<input type="hidden" name="' . e($k) . '" value="' . e($v) . '">'; ?>
        <button type="button" class="btn btn-outline btn-sm" data-open-filters><?= icon('filter', 18) ?> Filter<?= $active ? ' (' . $active . ')' : '' ?></button>
        <p class="listing-count"><?= $total ?> <?= $total === 1 ? 'piece' : 'pieces' ?></p>
        <label class="sort"><span class="sr">Sort by</span>
          <select name="sort" data-autosubmit>
            <?php foreach (['featured' => 'Featured', 'newest' => 'Newest', 'bestselling' => 'Best selling', 'price_asc' => 'Price: low to high', 'price_desc' => 'Price: high to low'] as $k => $l): ?>
            <option value="<?= e($k) ?>"<?= $f['sort'] === $k ? ' selected' : '' ?>><?= e($l) ?></option>
            <?php endforeach; ?>
          </select>
        </label>
        <div class="filters" id="filters" hidden>
          <div class="filters-panel" role="dialog" aria-modal="true" aria-label="Filters">
            <div class="filters-head"><h2>Filter</h2><button type="button" class="icon-btn" data-close-filters aria-label="Close filters"><?= icon('close') ?></button></div>
            <div class="filters-body">
              <?php if (!$cat): ?>
              <fieldset><legend>Category</legend><div class="filter-links"><?php foreach (categories_active() as $c): ?><a href="<?= e(route('category', ['slug' => $c['slug']])) ?>"><?= e($c['name']) ?></a><?php endforeach; ?></div></fieldset>
              <?php endif; ?>
              <?php if ($sizeOpts): ?>
              <fieldset><legend>Size</legend><div class="chips"><?php foreach ($sizeOpts as $s): ?><label class="chip"><input type="checkbox" name="size[]" value="<?= e($s) ?>"<?= in_array($s, $f['sizes'], true) ? ' checked' : '' ?>><span><?= e($s) ?></span></label><?php endforeach; ?></div></fieldset>
              <?php endif; ?>
              <?php if ($colorOpts): ?>
              <fieldset><legend>Colour</legend><div class="chips"><?php foreach ($colorOpts as $c): ?><label class="chip chip-color"><input type="checkbox" name="color[]" value="<?= e($c['name']) ?>"<?= in_array($c['name'], $f['colors'], true) ? ' checked' : '' ?>><span><i style="--c:<?= e($c['hex']) ?>"></i><?= e($c['name']) ?></span></label><?php endforeach; ?></div></fieldset>
              <?php endif; ?>
              <fieldset><legend>Price (Rs.)</legend><div class="price-range"><input type="number" name="min" placeholder="Min" min="0" step="100" value="<?= e($f['min']) ?>" aria-label="Minimum price"><span>–</span><input type="number" name="max" placeholder="Max" min="0" step="100" value="<?= e($f['max']) ?>" aria-label="Maximum price"></div></fieldset>
            </div>
            <div class="filters-foot">
              <a class="btn btn-outline" href="<?= e($cat ? route('category', ['slug' => $cat['slug']]) : route('shop', array_filter(['q' => $f['q'], 'sale' => $f['sale'] ? 1 : null, 'new' => $f['new'] ? 1 : null]))) ?>">Clear</a>
              <button type="submit" class="btn btn-dark">Show results</button>
            </div>
          </div>
        </div>
      </form>
      <?php if ($products): product_grid($products, $wish); else: ?>
        <div class="page-empty"><p class="display-sm">Nothing matches just yet.</p><p class="muted">Try removing a filter or browse the full collection.</p><a class="btn btn-dark" href="<?= e(route('shop')) ?>">Shop all</a></div>
      <?php endif; ?>
      <?php if ($pages > 1): ?>
      <nav class="pager" aria-label="Pagination">
        <?php for ($i = 1; $i <= $pages; $i++): ?>
          <a href="<?= e(route($route, $base + $qs + ['page' => $i])) ?>"<?= $i === $page ? ' aria-current="page" class="on"' : '' ?>><?= $i ?></a>
        <?php endfor; ?>
      </nav>
      <?php endif; ?>
    </section>
    <?php render_footer();
    break;

// ---------------------------------------------------------------- product
case 'product':
    $isPreview = get('preview') === '1' && admin_current() !== null;
    $p = product_full(get('slug'), !$isPreview);
    if (!$p) not_found();
    $attrs = json_decode((string)($p['attributes'] ?? ''), true) ?: [];
    $wish = wishlist_ids();
    $reviews = q_all('SELECT name, rating, title, body, created_at FROM reviews WHERE product_id = ? AND is_approved = 1 ORDER BY created_at DESC LIMIT 20', [$p['id']]);
    $catIds = array_map(function ($c) { return (int)$c['id']; }, $p['categories']);
    $related = [];
    if ($catIds) {
        $typeCats = array_values(array_filter($p['categories'], function ($c) { return !in_array($c['slug'], ['women', 'men'], true); }));
        [$related] = products_query(['category' => $typeCats[0] ?? $p['categories'][0], 'exclude' => $p['id'], 'limit' => 4, 'sort' => 'bestselling']);
        if (count($related) < 4) { [$more] = products_query(['gender' => $p['gender'] !== 'unisex' ? $p['gender'] : '', 'exclude' => $p['id'], 'limit' => 8, 'sort' => 'featured']); foreach ($more as $m) { if (count($related) >= 4) break; if (!in_array($m['id'], array_column($related, 'id'))) $related[] = $m; } }
    }
    $scheme = cs_is_https() ? 'https' : 'http'; $host = $scheme . '://' . ($_SERVER['HTTP_HOST'] ?? 'localhost');
    $ld = ['@context' => 'https://schema.org', '@type' => 'Product', 'name' => $p['name'], 'sku' => $p['sku'], 'description' => $p['short_description'] ?: str_limit($p['description'], 300),
           'image' => array_map(function ($i) use ($host) { return $host . asset($i['path']); }, $p['images']), 'brand' => ['@type' => 'Brand', 'name' => setting('store_name')],
           'offers' => ['@type' => 'Offer', 'priceCurrency' => 'PKR', 'price' => number_format($p['effective_price'], 2, '.', ''), 'availability' => $p['stock'] > 0 ? 'https://schema.org/InStock' : 'https://schema.org/OutOfStock', 'url' => $host . route('product', ['slug' => $p['slug']])]];
    if ($p['rating']['n'] > 0) $ld['aggregateRating'] = ['@type' => 'AggregateRating', 'ratingValue' => round($p['rating']['avg'], 1), 'reviewCount' => (int)$p['rating']['n']];
    $px = "fbq('track','ViewContent',{content_ids:['" . e($p['sku']) . "'],content_type:'product',value:" . (float)$p['effective_price'] . ",currency:'PKR'});";
    render_head($p['meta_title'] ?: $p['name'], $p['meta_description'] ?: ($p['short_description'] ?: str_limit($p['description'], 160)), ['og_type' => 'product', 'image' => $p['images'][0]['path'] ?? null, 'jsonld' => $isPreview ? null : $ld, 'pixel' => $isPreview ? '' : $px, 'noindex' => $isPreview, 'keywords' => $p['meta_keywords'] ?? '']);
    if ($isPreview): ?><div class="preview-bar" role="status"><div class="wrap"><strong>Preview</strong> — <?= $p['is_published'] ? 'this product is live.' : 'this product is a draft and is not visible to customers.' ?> <a href="admin.php?p=product&amp;id=<?= (int)$p['id'] ?>">Back to editor</a></div></div><?php endif;
    $specs = array_filter(array_map(function ($l) { return array_map('trim', explode(':', $l, 2)); }, preg_split('/\r?\n/', (string)$p['specifications'])), function ($r) { return count($r) === 2 && $r[0] !== ''; }); ?>
    <div class="wrap">
      <nav class="crumbs" aria-label="Breadcrumb"><a href="<?= e(route('home')) ?>">Home</a><span>/</span><?php if ($p['categories']): $c0 = $p['categories'][0]; ?><a href="<?= e(route('category', ['slug' => $c0['slug']])) ?>"><?= e($c0['name']) ?></a><span>/</span><?php endif; ?><span aria-current="page"><?= e($p['name']) ?></span></nav>
    </div>
    <section class="pdp wrap" data-pdp>
      <div class="gallery" data-gallery>
        <div class="gallery-thumbs" role="tablist" aria-label="Product images">
          <?php foreach ($p['images'] as $i => $img): ?>
          <button type="button" class="thumb<?= $i === 0 ? ' on' : '' ?>" data-thumb="<?= $i ?>" aria-label="Image <?= $i + 1 ?>"><img src="<?= e(img_url($img['path'], 'sm')) ?>" alt="" loading="lazy"></button>
          <?php endforeach; ?>
        </div>
        <div class="gallery-main" data-track>
          <?php foreach ($p['images'] as $i => $img): ?>
          <figure class="slide" data-slide="<?= $i ?>">
            <button type="button" class="zoom" data-zoom="<?= e(asset($img['path'])) ?>" aria-label="Zoom image">
              <img src="<?= e(asset($img['path'])) ?>" alt="<?= e($img['alt'] ?: $p['name']) ?>" width="900" height="1200"<?= $i ? ' loading="lazy"' : ' fetchpriority="high"' ?>>
            </button>
          </figure>
          <?php endforeach; ?>
          <?php if (!$p['images']): ?><figure class="slide"><span class="card-noimg"><?= e(setting('store_name')) ?></span></figure><?php endif; ?>
        </div>
        <?php if (count($p['images']) > 1): ?><div class="gallery-dots" aria-hidden="true"><?php foreach ($p['images'] as $i => $img): ?><span class="<?= $i === 0 ? 'on' : '' ?>"></span><?php endforeach; ?></div><?php endif; ?>
      </div>
      <div class="pdp-info">
        <div class="pdp-sticky">
          <?php if (on_sale($p)): ?><p class="eyebrow eyebrow-sale">Sale · <?= discount_pct($p) ?>% off</p><?php elseif ($p['is_new']): ?><p class="eyebrow">New in</p><?php endif; ?>
          <h1 class="pdp-title"><?= e($p['name']) ?></h1>
          <div class="pdp-price"><?= price_html($p) ?></div>
          <?php if ($p['rating']['n'] > 0): ?><a href="#reviews" class="pdp-rating"><?= stars($p['rating']['avg']) ?> <span><?= (int)$p['rating']['n'] ?> review<?= $p['rating']['n'] > 1 ? 's' : '' ?></span></a><?php endif; ?>
          <?php if ($p['short_description']): ?><p class="pdp-lead"><?= e($p['short_description']) ?></p><?php endif; ?>
          <?php if (!empty($attrs['highlights'])): ?><ul class="pdp-highlights"><?php foreach (array_slice($attrs['highlights'], 0, 6) as $h): ?><li><?= icon('check', 16) ?> <?= e($h) ?></li><?php endforeach; ?></ul><?php endif; ?>
          <?php if ($p['price'] === null || (float)$p['price'] <= 0): ?><p class="soldout-note">Price not set yet.</p><?php elseif ($p['stock'] > 0): echo variant_picker($p); else: ?>
            <p class="soldout-note">This piece is currently sold out.</p>
          <?php endif; ?>
          <button type="button" class="pdp-wish wish-inline<?= in_array((int)$p['id'], $wish, true) ? ' on' : '' ?>" data-wish="<?= (int)$p['id'] ?>" aria-pressed="<?= in_array((int)$p['id'], $wish, true) ? 'true' : 'false' ?>"><?= icon('heart', 18) ?> <span>Save to wishlist</span></button>
          <ul class="pdp-perks">
            <li><?= icon('truck', 20) ?> <?= (float)setting('free_shipping_threshold') > 0 ? 'Free delivery over ' . money(setting('free_shipping_threshold')) : 'Nationwide delivery' ?> · Cash on delivery</li>
            <li><?= icon('return', 20) ?> Easy 7-day exchanges</li>
          </ul>
          <p class="pdp-sku">SKU <?= e($p['sku']) ?></p>
          <div class="accordion">
            <details open><summary>Description <?= icon('plus', 16) ?></summary><div class="acc-body"><?= nl2p($p['description']) ?></div></details>
            <?php if ($p['fabric'] || $p['care']): ?><details><summary>Fabric &amp; care <?= icon('plus', 16) ?></summary><div class="acc-body"><?php if ($p['fabric']): ?><p><strong>Composition.</strong> <?= e($p['fabric']) ?></p><?php endif; ?><?php if ($p['care']): ?><p><strong>Care.</strong> <?= e($p['care']) ?></p><?php endif; ?></div></details><?php endif; ?>
            <?php $det = array_filter(['Type' => $attrs['clothing_type'] ?? '', 'Style' => $attrs['style'] ?? '', 'Colour' => $attrs['color_info'] ?? '', 'Design' => $attrs['design_details'] ?? '', 'Embroidery / print' => $attrs['embroidery_print'] ?? '', 'Occasion' => $attrs['occasion'] ?? '', 'Season' => $attrs['season'] ?? '', 'Fit' => $p['fit'] ?? '']);
            if ($det || !empty($attrs['features'])): ?><details><summary>Product details <?= icon('plus', 16) ?></summary><div class="acc-body"><?php if ($det): ?><dl class="specs"><?php foreach ($det as $k => $v): ?><div><dt><?= e($k) ?></dt><dd><?= e($v) ?></dd></div><?php endforeach; ?></dl><?php endif; ?><?php if (!empty($attrs['features'])): ?><ul class="pdp-features"><?php foreach ($attrs['features'] as $f): ?><li><?= e($f) ?></li><?php endforeach; ?></ul><?php endif; ?></div></details><?php endif; ?>
            <?php if ($specs): ?><details><summary>Specifications <?= icon('plus', 16) ?></summary><div class="acc-body"><dl class="specs"><?php foreach ($specs as $s): ?><div><dt><?= e($s[0]) ?></dt><dd><?= e($s[1]) ?></dd></div><?php endforeach; ?></dl></div></details><?php endif; ?>
            <details><summary>Delivery <?= icon('plus', 16) ?></summary><div class="acc-body"><p><?= e(setting('delivery_time')) ?></p><p>Delivery fee <?= money(setting('shipping_fee')) ?><?= (float)setting('free_shipping_threshold') > 0 ? ', free on orders over ' . money(setting('free_shipping_threshold')) : '' ?>.</p></div></details>
            <details><summary>Returns &amp; exchanges <?= icon('plus', 16) ?></summary><div class="acc-body"><?= nl2p(str_limit(setting('policy_returns'), 420)) ?><p><a href="<?= e(route('page', ['slug' => 'returns'])) ?>">Read the full policy</a></p></div></details>
          </div>
        </div>
      </div>
    </section>

    <section class="reviews wrap" id="reviews">
      <div class="reviews-head">
        <div>
          <h2 class="display">Reviews</h2>
          <?php if ($p['rating']['n'] > 0): ?><p class="reviews-score"><span class="display-sm"><?= number_format($p['rating']['avg'], 1) ?></span> <?= stars($p['rating']['avg'], 16) ?> <span class="muted">based on <?= (int)$p['rating']['n'] ?> review<?= $p['rating']['n'] > 1 ? 's' : '' ?></span></p><?php else: ?><p class="muted">No reviews yet. Be the first to share your thoughts.</p><?php endif; ?>
        </div>
        <button type="button" class="btn btn-outline btn-sm" data-open="reviewModal">Write a review</button>
      </div>
      <?php if ($reviews): ?>
      <ul class="review-list">
        <?php foreach ($reviews as $r): ?>
        <li><div class="review-top"><?= stars($r['rating']) ?><span class="muted"><?= e(date('d M Y', strtotime($r['created_at']))) ?></span></div>
          <?php if ($r['title']): ?><h3><?= e($r['title']) ?></h3><?php endif; ?><p><?= nl2br(e($r['body'])) ?></p><p class="review-by"><?= e($r['name']) ?> · Verified buyer</p></li>
        <?php endforeach; ?>
      </ul>
      <?php endif; ?>
    </section>

    <?php if ($related): ?>
    <section class="sec wrap"><?php section_head('You may also like', ''); product_grid($related, $wish); ?></section>
    <?php endif; ?>

    <div class="modal" id="sizeGuide" hidden><div class="modal-box" role="dialog" aria-modal="true" aria-labelledby="sgTitle"><button type="button" class="icon-btn modal-x" data-close-modal aria-label="Close"><?= icon('close') ?></button>
      <div class="modal-body"><h2 class="display-sm" id="sgTitle">Size guide</h2><p class="muted">Body measurements in inches. Between sizes? Choose the larger size for a relaxed fit.</p>
      <?php $rows = array_values(array_filter(array_map(function ($l) { return array_map('trim', explode('|', $l)); }, preg_split('/\r?\n/', setting('size_guide'))), function ($r) { return count($r) > 1; })); if ($rows): ?>
      <div class="table-scroll"><table class="size-table"><thead><tr><?php foreach ($rows[0] as $h): ?><th><?= e($h) ?></th><?php endforeach; ?></tr></thead><tbody><?php foreach (array_slice($rows, 1) as $r): ?><tr><?php foreach ($r as $c): ?><td><?= e($c) ?></td><?php endforeach; ?></tr><?php endforeach; ?></tbody></table></div>
      <?php endif; ?>
      <?php if ($p['fit']): ?><p><strong>This piece:</strong> <?= e($p['fit']) ?></p><?php endif; ?></div></div></div>
    <div class="modal" id="reviewModal" hidden><div class="modal-box" role="dialog" aria-modal="true" aria-labelledby="rvTitle"><button type="button" class="icon-btn modal-x" data-close-modal aria-label="Close"><?= icon('close') ?></button>
      <form class="modal-body form" data-review novalidate>
        <h2 class="display-sm" id="rvTitle">Review <?= e($p['name']) ?></h2>
        <input type="hidden" name="product_id" value="<?= (int)$p['id'] ?>">
        <fieldset class="rate"><legend>Your rating</legend><div class="rate-stars"><?php for ($i = 5; $i >= 1; $i--): ?><input type="radio" id="r<?= $i ?>" name="rating" value="<?= $i ?>"><label for="r<?= $i ?>" title="<?= $i ?> star<?= $i > 1 ? 's' : '' ?>"><?= icon('star', 26) ?></label><?php endfor; ?></div></fieldset>
        <label class="field"><span>Name</span><input name="name" required maxlength="100" value="<?= e(customer_current()['name'] ?? '') ?>"></label>
        <label class="field"><span>Title <em>(optional)</em></span><input name="title" maxlength="150"></label>
        <label class="field"><span>Review</span><textarea name="body" rows="4" required maxlength="2000"></textarea></label>
        <button type="submit" class="btn btn-dark btn-block">Submit review</button>
        <p class="form-msg" role="status"></p>
      </form></div></div>
    <div class="lightbox" id="lightbox" hidden><button type="button" class="icon-btn lb-x" data-close-lightbox aria-label="Close"><?= icon('close', 24) ?></button><img alt=""></div>
    <?php render_footer();
    break;

// ---------------------------------------------------------------- quick view (fragment)
case 'quick':
    $p = product_full(get('slug'));
    if (!$p) { http_response_code(404); echo '<p>Product not found.</p>'; exit; }
    header('Cache-Control: no-store'); ?>
    <div class="qv">
      <div class="qv-img"><?php if ($p['images']): ?><img src="<?= e(img_url($p['images'][0]['path'], 'sm')) ?>" alt="<?= e($p['name']) ?>" data-qv-img data-images='<?= e(json_encode(array_map(function ($i) { return img_url($i['path'], 'sm'); }, $p['images']))) ?>'><?php endif; ?></div>
      <div class="qv-info">
        <h2 class="pdp-title"><?= e($p['name']) ?></h2>
        <div class="pdp-price"><?= price_html($p) ?></div>
        <?= $p['stock'] > 0 ? variant_picker($p, 'quick') : '<p class="soldout-note">Sold out</p>' ?>
        <a class="arrow-link" href="<?= e(route('product', ['slug' => $p['slug']])) ?>">View full details <?= icon('arrow', 16) ?></a>
      </div>
    </div>
    <?php exit;

// ---------------------------------------------------------------- bag
case 'cart':
    $cart = cart_get(false);
    $items = $cart ? cart_items($cart['id']) : [];
    $t = cart_totals($items, $cart['coupon_code'] ?? null);
    render_head('Your bag', '', ['noindex' => true]); ?>
    <section class="wrap cart-page">
      <h1 class="display-lg">Your bag</h1>
      <?php if (!$items): ?>
        <div class="page-empty"><p class="display-sm">Your bag is empty.</p><a class="btn btn-dark" href="<?= e(route('shop')) ?>">Continue shopping</a></div>
      <?php else: ?>
      <div class="cart-layout">
        <ul class="cart-lines">
          <?php foreach ($items as $it):
            $sizes = q_all('SELECT id, name FROM product_sizes WHERE product_id = ? ORDER BY sort_order, id', [$it['product_id']]);
            $colors = q_all('SELECT id, name FROM product_colors WHERE product_id = ? ORDER BY sort_order, id', [$it['product_id']]); ?>
          <li class="cline<?= $it['available'] ? '' : ' line-warn' ?>">
            <a class="cline-img" href="<?= e(route('product', ['slug' => $it['slug']])) ?>"><?php if ($it['image']): ?><img src="<?= e(img_url($it['image'], 'sm')) ?>" alt="<?= e($it['name']) ?>" loading="lazy"><?php endif; ?></a>
            <div class="cline-info">
              <div class="cline-top"><a class="line-name" href="<?= e(route('product', ['slug' => $it['slug']])) ?>"><?= e($it['name']) ?></a><span class="line-price"><?= money($it['line_total']) ?></span></div>
              <p class="muted small"><?= money($it['unit_price']) ?> each · SKU <?= e($it['sku']) ?></p>
              <?php if (!$it['available']): ?><p class="line-alert"><?= (int)$it['stock'] > 0 ? 'Only ' . (int)$it['stock'] . ' available — please reduce the quantity.' : 'This size/colour has sold out. Please choose another or remove it.' ?></p><?php endif; ?>
              <div class="cline-opts" data-line-variant="<?= (int)$it['item_id'] ?>">
                <?php if (count($colors) > 1): ?><label>Colour<select name="color_id"><?php foreach ($colors as $c): ?><option value="<?= (int)$c['id'] ?>"<?= (int)$c['id'] === (int)$it['color_id'] ? ' selected' : '' ?>><?= e($c['name']) ?></option><?php endforeach; ?></select></label><?php elseif ($colors): ?><input type="hidden" name="color_id" value="<?= (int)$colors[0]['id'] ?>"><span class="cline-fixed">Colour: <?= e($colors[0]['name']) ?></span><?php endif; ?>
                <?php if (count($sizes) > 1): ?><label>Size<select name="size_id"><?php foreach ($sizes as $s): ?><option value="<?= (int)$s['id'] ?>"<?= (int)$s['id'] === (int)$it['size_id'] ? ' selected' : '' ?>><?= e($s['name']) ?></option><?php endforeach; ?></select></label><?php elseif ($sizes): ?><input type="hidden" name="size_id" value="<?= (int)$sizes[0]['id'] ?>"><span class="cline-fixed">Size: <?= e($sizes[0]['name']) ?></span><?php endif; ?>
                <div class="qty qty-sm" data-line-qty="<?= (int)$it['item_id'] ?>">
                  <button type="button" data-step="-1" aria-label="Decrease"><?= icon('minus', 14) ?></button>
                  <input type="number" value="<?= (int)$it['quantity'] ?>" min="0" max="20" aria-label="Quantity">
                  <button type="button" data-step="1" aria-label="Increase"><?= icon('plus', 14) ?></button>
                </div>
              </div>
              <button type="button" class="link-btn line-remove" data-remove="<?= (int)$it['item_id'] ?>">Remove</button>
            </div>
          </li>
          <?php endforeach; ?>
        </ul>
        <aside class="summary">
          <h2 class="summary-title">Order summary</h2>
          <form class="coupon" data-coupon novalidate>
            <?php if ($t['coupon']): ?>
              <p class="coupon-on"><?= icon('check', 16) ?> <strong><?= e($t['coupon']) ?></strong> applied <button type="button" class="link-btn" data-coupon-remove>Remove</button></p>
            <?php else: ?>
              <label for="couponCode" class="sr">Discount code</label>
              <input id="couponCode" name="code" placeholder="Discount code" autocomplete="off" maxlength="40">
              <button type="submit" class="btn btn-outline btn-sm">Apply</button>
            <?php endif; ?>
            <p class="form-msg" role="status"><?= $cart['coupon_code'] && !$t['coupon'] ? e($t['coupon_error']) : '' ?></p>
          </form>
          <dl class="sum">
            <div><dt>Subtotal</dt><dd><?= money($t['subtotal']) ?></dd></div>
            <?php if ($t['discount'] > 0): ?><div class="sum-disc"><dt>Discount</dt><dd>−<?= money($t['discount']) ?></dd></div><?php endif; ?>
            <div><dt>Delivery</dt><dd><?= $t['shipping'] > 0 ? money($t['shipping']) : 'Free' ?></dd></div>
            <div class="sum-total"><dt>Total</dt><dd><?= money($t['total']) ?></dd></div>
          </dl>
          <?php if ($t['free_shipping_remaining'] > 0): ?><p class="muted small">Add <?= money($t['free_shipping_remaining']) ?> more for free delivery.</p><?php endif; ?>
          <a class="btn btn-dark btn-block" href="<?= e(route('checkout')) ?>">Checkout</a>
          <p class="summary-note"><?= icon('shield', 16) ?> Cash on delivery · 7-day exchanges</p>
        </aside>
      </div>
      <?php endif; ?>
    </section>
    <?php render_footer();
    break;

// ---------------------------------------------------------------- checkout
case 'checkout':
    $cart = cart_get(false);
    $items = $cart ? cart_items($cart['id']) : [];
    if (!$items) { flash('info', 'Your bag is empty.'); redirect(route('cart')); }
    $t = cart_totals($items, $cart['coupon_code'] ?? null);
    $err = $GLOBALS['checkout_errors'] ?? [];
    $cust = customer_current();
    $addr = $cust ? q_one('SELECT * FROM addresses WHERE customer_id = ? ORDER BY is_default DESC, id DESC LIMIT 1', [$cust['id']]) : null;
    $old = $GLOBALS['checkout_old'] ?? ['name' => $addr['full_name'] ?? ($cust['name'] ?? ''), 'phone' => $addr['phone'] ?? ($cust['phone'] ?? ''), 'email' => $cust['email'] ?? '', 'city' => $addr['city'] ?? '', 'address' => $addr['address'] ?? '', 'notes' => '', 'payment' => 'cod'];
    $methods = payment_methods_enabled();
    $unavailable = array_filter($items, function ($i) { return !$i['available']; });
    $px = "fbq('track','InitiateCheckout',{value:" . (float)$t['total'] . ",currency:'PKR',num_items:" . (int)$t['count'] . "});";
    render_head('Checkout', '', ['noindex' => true, 'body_class' => 'is-checkout', 'pixel' => $px]);
    $fe = function ($k) use ($err) { return isset($err[$k]) ? '<span class="field-err">' . e($err[$k]) . '</span>' : ''; }; ?>
    <section class="wrap checkout">
      <h1 class="display-lg">Checkout</h1>
      <?php if (!$cust): $showLogin = get('login') === '1'; ?>
      <div class="co-choice" data-co-choice>
        <div class="co-options" role="group" aria-label="How would you like to check out?">
          <button type="button" class="co-opt<?= $showLogin ? '' : ' on' ?>" data-co-mode="guest" aria-pressed="<?= $showLogin ? 'false' : 'true' ?>"><strong>Continue as Guest</strong><small>No account needed — just your name, mobile and address.</small></button>
          <button type="button" class="co-opt<?= $showLogin ? ' on' : '' ?>" data-co-mode="login" aria-pressed="<?= $showLogin ? 'true' : 'false' ?>"><strong>Login to Your Account</strong><small>Use your saved details and keep this order in your history.</small></button>
        </div>
        <div class="co-login" id="login" data-co-login<?= $showLogin ? '' : ' hidden' ?>>
          <form method="post" class="form" novalidate action="<?= e(route('checkout')) ?>">
            <?= csrf_field() ?><input type="hidden" name="action" value="login"><input type="hidden" name="next" value="checkout">
            <div class="row2">
              <label class="field"><span>Email or mobile number</span><input name="identifier" autocomplete="username" required value="<?= e($_SESSION['login_old'] ?? '') ?>"></label>
              <label class="field"><span>Password</span><input type="password" name="password" autocomplete="current-password" required></label>
            </div>
            <div class="btn-row"><button class="btn btn-dark">Sign in &amp; continue</button><a class="link-btn" href="<?= e(route('forgot')) ?>">Forgot password?</a><a class="link-btn" href="<?= e(route('account', ['tab' => 'register', 'next' => 'checkout'])) ?>">Create an account</a></div>
          </form>
        </div>
      </div>
      <?php unset($_SESSION['login_old']); else: $saved = q_all('SELECT * FROM addresses WHERE customer_id = ? ORDER BY is_default DESC, id DESC', [$cust['id']]); ?>
      <p class="co-signed"><?= icon('user', 18) ?> Signed in as <strong><?= e($cust['name']) ?></strong> — this order will be saved to your account.</p>
      <?php endif; ?>
      <?php if (!empty($err['form'])): ?><div class="alert alert-error" role="alert"><?= e($err['form']) ?> <a href="<?= e(route('cart')) ?>">Review bag</a></div><?php endif; ?>
      <?php if ($unavailable): ?><div class="alert alert-error" role="alert">Some items in your bag are no longer available in the quantity selected. <a href="<?= e(route('cart')) ?>">Update your bag</a> to continue.</div><?php endif; ?>
      <div class="checkout-layout">
        <form method="post" class="form checkout-form" novalidate id="checkoutForm">
          <?= csrf_field() ?><input type="hidden" name="action" value="place_order">
          <fieldset><legend class="step"><span>1</span> Contact</legend>
            <div class="row2">
              <label class="field<?= isset($err['name']) ? ' has-err' : '' ?>"><span>Full name</span><input name="name" required autocomplete="name" value="<?= e($old['name']) ?>"><?= $fe('name') ?></label>
              <label class="field<?= isset($err['phone']) ? ' has-err' : '' ?>"><span>Mobile number</span><input name="phone" type="tel" required autocomplete="tel" inputmode="tel" placeholder="03XX XXXXXXX" value="<?= e($old['phone']) ?>"><?= $fe('phone') ?></label>
            </div>
            <label class="field<?= isset($err['email']) ? ' has-err' : '' ?>"><span>Email <em>(for your order confirmation — optional)</em></span><input name="email" type="email" autocomplete="email" value="<?= e($old['email']) ?>"><?= $fe('email') ?></label>
          </fieldset>
          <fieldset><legend class="step"><span>2</span> Delivery</legend>
            <?php if (!empty($saved) && count($saved) > 0): ?>
            <div class="saved-addr" data-saved-addr><p class="field-label">Saved addresses</p>
              <?php foreach ($saved as $i => $sa): ?><label class="saved-opt"><input type="radio" name="saved_address" value="<?= (int)$sa['id'] ?>" data-name="<?= e($sa['full_name']) ?>" data-phone="<?= e($sa['phone']) ?>" data-city="<?= e($sa['city']) ?>" data-address="<?= e($sa['address']) ?>"<?= $i === 0 && !isset($GLOBALS['checkout_old']) ? ' checked' : '' ?>><span><strong><?= e($sa['label'] ?: $sa['full_name']) ?></strong> <?= e(str_limit($sa['address'], 60)) ?>, <?= e($sa['city']) ?></span></label><?php endforeach; ?>
              <label class="saved-opt"><input type="radio" name="saved_address" value=""><span>Use a different address</span></label>
            </div>
            <?php endif; ?>
            <label class="field<?= isset($err['city']) ? ' has-err' : '' ?>"><span>City</span><input name="city" required list="pkCities" autocomplete="address-level2" value="<?= e($old['city']) ?>"><?= $fe('city') ?></label>
            <?= pk_cities_datalist() ?>
            <label class="field<?= isset($err['address']) ? ' has-err' : '' ?>"><span>Complete address</span><textarea name="address" rows="3" required autocomplete="street-address" placeholder="House / flat, street, area, nearest landmark"><?= e($old['address']) ?></textarea><?= $fe('address') ?></label>
            <label class="field"><span>Order notes <em>(optional)</em></span><textarea name="notes" rows="2" maxlength="1000" placeholder="Delivery instructions, preferred time…"><?= e($old['notes']) ?></textarea></label>
            <p class="muted small"><?= e(setting('delivery_time')) ?></p>
          </fieldset>
          <fieldset><legend class="step"><span>3</span> Payment</legend>
            <div class="pay-opts">
              <?php foreach ($methods as $k => $label): ?>
              <label class="pay-opt"><input type="radio" name="payment" value="<?= e($k) ?>"<?= ($old['payment'] === $k || count($methods) === 1) ? ' checked' : '' ?>>
                <span><strong><?= e($label) ?></strong><small><?= $k === 'cod' ? 'Pay in cash when your parcel arrives.' : 'Transfer the total to our account; we dispatch once payment is confirmed.' ?></small></span></label>
              <?php if ($k === 'bank_transfer'): ?><div class="bank-box" data-bank hidden><pre><?= e(setting('bank_details')) ?></pre><p class="muted small">Please use your order number as the payment reference and send the receipt on WhatsApp.</p></div><?php endif; ?>
              <?php endforeach; ?>
            </div>
            <?= $fe('payment') ?>
          </fieldset>
          <button type="submit" class="btn btn-dark btn-block btn-lg"<?= $unavailable ? ' disabled' : '' ?>>Place order · <?= money($t['total']) ?></button>
          <p class="muted small center">By placing your order you agree to our <a href="<?= e(route('page', ['slug' => 'terms'])) ?>">terms</a> and <a href="<?= e(route('page', ['slug' => 'privacy'])) ?>">privacy policy</a>.</p>
        </form>
        <aside class="summary">
          <h2 class="summary-title">Your order (<?= $t['count'] ?>)</h2>
          <ul class="mini-lines">
            <?php foreach ($items as $it): ?>
            <li><span class="mini-img"><?php if ($it['image']): ?><img src="<?= e(img_url($it['image'], 'sm')) ?>" alt="" loading="lazy"><?php endif; ?><b><?= (int)$it['quantity'] ?></b></span><span class="mini-name"><?= e($it['name']) ?><small><?= e(variant_label($it)) ?></small></span><span><?= money($it['line_total']) ?></span></li>
            <?php endforeach; ?>
          </ul>
          <form class="coupon" data-coupon novalidate>
            <?php if ($t['coupon']): ?><p class="coupon-on"><?= icon('check', 16) ?> <strong><?= e($t['coupon']) ?></strong> applied <button type="button" class="link-btn" data-coupon-remove>Remove</button></p>
            <?php else: ?><label for="couponCode2" class="sr">Discount code</label><input id="couponCode2" name="code" placeholder="Discount code" autocomplete="off" maxlength="40"><button type="submit" class="btn btn-outline btn-sm">Apply</button><?php endif; ?>
            <p class="form-msg" role="status"></p>
          </form>
          <dl class="sum">
            <div><dt>Subtotal</dt><dd><?= money($t['subtotal']) ?></dd></div>
            <?php if ($t['discount'] > 0): ?><div class="sum-disc"><dt>Discount (<?= e($t['coupon']) ?>)</dt><dd>−<?= money($t['discount']) ?></dd></div><?php endif; ?>
            <div><dt>Delivery</dt><dd><?= $t['shipping'] > 0 ? money($t['shipping']) : 'Free' ?></dd></div>
            <div class="sum-total"><dt>Total</dt><dd><?= money($t['total']) ?></dd></div>
          </dl>
        </aside>
      </div>
    </section>
    <?php render_footer();
    break;

// ---------------------------------------------------------------- order confirmation
case 'order':
    $o = q_one('SELECT * FROM orders WHERE order_number = ?', [get('n')]);
    $cust = customer_current();
    if (!$o || !(hash_equals($o['access_token'], get('t')) || ($cust && (int)$o['customer_id'] === (int)$cust['id']))) not_found();
    $items = q_all('SELECT * FROM order_items WHERE order_id = ?', [$o['id']]);
    $fresh = ($_SESSION['last_order'] ?? '') === $o['order_number'];
    $px = $fresh ? "fbq('track','Purchase',{value:" . (float)$o['total'] . ",currency:'PKR'});" : '';
    unset($_SESSION['last_order']);
    $wa = preg_replace('/\D/', '', setting('contact_whatsapp'));
    render_head('Order ' . $o['order_number'], '', ['noindex' => true, 'pixel' => $px]); ?>
    <section class="wrap confirm">
      <div class="confirm-head">
        <span class="confirm-check"><?= icon('check', 28) ?></span>
        <p class="eyebrow"><?= $fresh ? 'Thank you, ' . e(strtok($o['customer_name'], ' ')) : 'Order details' ?></p>
        <h1 class="display-lg"><?= $fresh ? 'Your order is confirmed.' : 'Order ' . e($o['order_number']) ?></h1>
        <p class="muted">Order number <strong class="ink"><?= e($o['order_number']) ?></strong> · placed <?= e(date('d M Y, g:i a', strtotime($o['created_at']))) ?></p>
        <p class="status-pill status-<?= e($o['status']) ?>"><?= e(ORDER_STATUSES[$o['status']]) ?></p>
      </div>
      <div class="confirm-grid">
        <div class="confirm-box">
          <h2 class="summary-title">What happens next</h2>
          <ol class="steps-list">
            <li>We'll call or WhatsApp you on <strong><?= e($o['phone']) ?></strong> to confirm your order.</li>
            <li>Your parcel is dispatched — <?= e(setting('delivery_time')) ?></li>
            <li><?= $o['payment_method'] === 'cod' ? 'Pay ' . money($o['total']) . ' in cash when it arrives.' : 'Transfer ' . money($o['total']) . ' using the details below; we dispatch once received.' ?></li>
          </ol>
          <?php if ($o['payment_method'] === 'bank_transfer'): ?><div class="bank-box"><pre><?= e(setting('bank_details')) ?></pre><p class="muted small">Reference: <?= e($o['order_number']) ?></p></div><?php endif; ?>
          <?php $hist = q_all('SELECT to_status, created_at FROM order_status_history WHERE order_id = ? ORDER BY id', [$o['id']]);
                $flow = ['pending' => 'Order placed', 'confirmed' => 'Confirmed', 'processing' => 'Being prepared', 'shipped' => 'Shipped', 'delivered' => 'Delivered'];
                $reached = []; foreach ($hist as $h) $reached[$h['to_status']] = $h['created_at'];
                $stopped = in_array($o['status'], ['cancelled', 'returned'], true);
                $curIdx = array_search($o['status'], array_keys($flow), true); ?>
          <h3 class="confirm-sub">Order status</h3>
          <ol class="track-line<?= $stopped ? ' is-stopped' : '' ?>" data-track-status="<?= e($o['status']) ?>">
            <?php $i = 0; foreach ($flow as $k => $label): $done = !$stopped && $curIdx !== false && $i <= $curIdx; ?>
            <li class="<?= $done ? 'done' : '' ?><?= !$stopped && $i === $curIdx ? ' current' : '' ?>"><span class="dot"></span><span><strong><?= e($label) ?></strong><?php if (isset($reached[$k])): ?><small><?= e(date('d M, g:i a', strtotime($reached[$k]))) ?></small><?php endif; ?></span></li>
            <?php $i++; endforeach; ?>
            <?php if ($stopped): ?><li class="done stop"><span class="dot"></span><span><strong><?= e(ORDER_STATUSES[$o['status']]) ?></strong><?php if (isset($reached[$o['status']])): ?><small><?= e(date('d M, g:i a', strtotime($reached[$o['status']]))) ?></small><?php endif; ?></span></li><?php endif; ?>
          </ol>
          <?php if ($o['tracking_number']): ?><p class="small">Courier tracking number: <strong><?= e($o['tracking_number']) ?></strong></p><?php endif; ?>
          <h3 class="confirm-sub">Delivering to</h3>
          <p><?= e($o['customer_name']) ?><br><?= nl2br(e($o['address'])) ?><br><?= e($o['city']) ?></p>
          <?php if ($wa): ?><a class="btn btn-outline" href="https://wa.me/<?= e($wa) ?>?text=<?= rawurlencode('Hello, I have a question about order ' . $o['order_number']) ?>" target="_blank" rel="noopener"><?= icon('whatsapp', 18) ?> Questions? WhatsApp us</a><?php endif; ?>
        </div>
        <aside class="summary">
          <h2 class="summary-title">Summary</h2>
          <ul class="mini-lines">
            <?php foreach ($items as $it): ?>
            <li><span class="mini-img"><?php if ($it['image']): ?><img src="<?= e(img_url($it['image'], 'sm')) ?>" alt="" loading="lazy"><?php endif; ?><b><?= (int)$it['quantity'] ?></b></span><span class="mini-name"><?= e($it['product_name']) ?><small><?= e(trim($it['color_name'] . ' / ' . $it['size_name'], ' /')) ?></small></span><span><?= money($it['line_total']) ?></span></li>
            <?php endforeach; ?>
          </ul>
          <dl class="sum">
            <div><dt>Subtotal</dt><dd><?= money($o['subtotal']) ?></dd></div>
            <?php if ($o['discount'] > 0): ?><div class="sum-disc"><dt>Discount<?= $o['coupon_code'] ? ' (' . e($o['coupon_code']) . ')' : '' ?></dt><dd>−<?= money($o['discount']) ?></dd></div><?php endif; ?>
            <div><dt>Delivery</dt><dd><?= $o['shipping_fee'] > 0 ? money($o['shipping_fee']) : 'Free' ?></dd></div>
            <div class="sum-total"><dt>Total</dt><dd><?= money($o['total']) ?></dd></div>
            <div><dt>Payment</dt><dd><?= $o['payment_method'] === 'cod' ? 'Cash on delivery' : 'Bank transfer' ?></dd></div>
          </dl>
          <a class="btn btn-dark btn-block" href="<?= e(route('shop')) ?>">Continue shopping</a>
          <?php if (!$o['customer_id']): ?><p class="muted small center" data-guest-order>Checked out as a guest. Keep your order number — you can <a href="<?= e(route('track', ['n' => $o['order_number']])) ?>">track this order</a> any time with your mobile number.</p><?php endif; ?>
        </aside>
      </div>
    </section>
    <?php render_footer();
    break;

// ---------------------------------------------------------------- account
case 'account':
    $cust = customer_current();
    $tab = get('tab', $cust ? 'overview' : 'login');
    render_head($cust ? 'My account' : ($tab === 'register' ? 'Create an account' : 'Sign in'), '', ['noindex' => true, 'body_class' => 'is-account']);
    if (!$cust):
        $ro = $_SESSION['reg_old'] ?? ['name' => '', 'email' => '', 'phone' => '']; $re = $_SESSION['reg_err'] ?? []; unset($_SESSION['reg_old'], $_SESSION['reg_err']);
        $lo = $_SESSION['login_old'] ?? ''; unset($_SESSION['login_old']);
        $next = get('next') === 'checkout' ? 'checkout' : '';
        $fe = function ($k) use ($re) { return isset($re[$k]) ? '<span class="field-err">' . e($re[$k]) . '</span>' : ''; }; ?>
    <section class="wrap auth" data-auth>
      <div class="auth-tabs" role="tablist" aria-label="Sign in or register">
        <a href="<?= e(route('account', $next ? ['next' => $next] : [])) ?>" role="tab" aria-selected="<?= $tab !== 'register' ? 'true' : 'false' ?>" class="<?= $tab !== 'register' ? 'on' : '' ?>">Sign in</a>
        <a href="<?= e(route('account', ['tab' => 'register'] + ($next ? ['next' => $next] : []))) ?>" role="tab" aria-selected="<?= $tab === 'register' ? 'true' : 'false' ?>" class="<?= $tab === 'register' ? 'on' : '' ?>">Create account</a>
      </div>
      <div class="auth-col<?= $tab === 'register' ? ' auth-col-muted' : '' ?>" id="login">
        <h1 class="display">Sign in</h1>
        <p class="muted">Track orders, save addresses and check out faster. An account is optional — you can always <a href="<?= e(route('shop')) ?>">shop as a guest</a>.</p>
        <form method="post" class="form" novalidate action="<?= e(route('account')) ?>">
          <?= csrf_field() ?><input type="hidden" name="action" value="login"><input type="hidden" name="next" value="<?= e($next) ?>">
          <label class="field"><span>Email or mobile number</span><input name="identifier" required autocomplete="username" value="<?= e($lo) ?>" placeholder="you@example.com or 03XX XXXXXXX"></label>
          <label class="field"><span>Password</span><input type="password" name="password" required autocomplete="current-password"></label>
          <button class="btn btn-dark btn-block">Sign in</button>
          <p class="small center"><a class="link-btn" href="<?= e(route('forgot')) ?>">Forgot your password?</a></p>
        </form>
      </div>
      <div class="auth-col<?= $tab !== 'register' ? ' auth-col-muted' : '' ?>" id="register">
        <h2 class="display">Create an account</h2>
        <p class="muted">Save your details and follow every order in one place.</p>
        <form method="post" class="form" novalidate action="<?= e(route('account')) ?>">
          <?= csrf_field() ?><input type="hidden" name="action" value="register"><input type="hidden" name="next" value="<?= e($next) ?>">
          <label class="field<?= isset($re['name']) ? ' has-err' : '' ?>"><span>Full name</span><input name="name" required autocomplete="name" value="<?= e($ro['name']) ?>"><?= $fe('name') ?></label>
          <label class="field<?= isset($re['phone']) ? ' has-err' : '' ?>"><span>Mobile number</span><input type="tel" name="phone" required autocomplete="tel" inputmode="tel" placeholder="03XX XXXXXXX" value="<?= e($ro['phone']) ?>"><?= $fe('phone') ?></label>
          <label class="field<?= isset($re['email']) ? ' has-err' : '' ?>"><span>Email</span><input type="email" name="email" required autocomplete="email" value="<?= e($ro['email']) ?>"><?= $fe('email') ?></label>
          <label class="field<?= isset($re['password']) ? ' has-err' : '' ?>"><span>Password <em>(8+ characters)</em></span><input type="password" name="password" required minlength="8" autocomplete="new-password"><?= $fe('password') ?></label>
          <label class="field<?= isset($re['password2']) ? ' has-err' : '' ?>"><span>Confirm password</span><input type="password" name="password2" required minlength="8" autocomplete="new-password"><?= $fe('password2') ?></label>
          <button class="btn btn-outline btn-block">Create account</button>
        </form>
      </div>
    </section>
    <?php else:
        $orders = q_all('SELECT * FROM orders WHERE customer_id = ? ORDER BY created_at DESC', [$cust['id']]);
        $addrs = q_all('SELECT * FROM addresses WHERE customer_id = ? ORDER BY is_default DESC, id DESC', [$cust['id']]);
        $wishN = count(wishlist_ids());
        $tabs = ['overview' => 'Overview', 'orders' => 'Orders', 'addresses' => 'Addresses', 'profile' => 'Account details', 'wishlist' => 'Wishlist'];
        if (!isset($tabs[$tab])) $tab = 'overview'; ?>
    <section class="wrap account">
      <div class="account-head"><div><p class="eyebrow">My account</p><h1 class="display-lg">Hello, <?= e(strtok($cust['name'], ' ')) ?></h1><p class="muted"><?= e($cust['email']) ?> · <?= e($cust['phone']) ?></p></div>
        <form method="post" action="<?= e(route('account')) ?>"><?= csrf_field() ?><input type="hidden" name="action" value="logout"><button class="btn btn-outline btn-sm" data-logout>Sign out</button></form></div>
      <div class="account-layout">
        <nav class="account-nav" aria-label="Account">
          <?php foreach ($tabs as $k => $l): ?><a href="<?= e($k === 'wishlist' ? route('wishlist') : route('account', ['tab' => $k])) ?>" class="<?= $tab === $k ? 'on' : '' ?>"<?= $tab === $k ? ' aria-current="page"' : '' ?>><?= e($l) ?><?= $k === 'orders' && $orders ? ' <span class="muted">(' . count($orders) . ')</span>' : '' ?><?= $k === 'wishlist' && $wishN ? ' <span class="muted">(' . $wishN . ')</span>' : '' ?></a><?php endforeach; ?>
        </nav>
        <div class="account-body">
        <?php if ($tab === 'overview'): $last = $orders[0] ?? null; ?>
          <div class="acc-cards">
            <div class="acc-card"><p class="eyebrow">Latest order</p><?php if ($last): ?><p class="display-sm"><?= e($last['order_number']) ?></p><p><span class="status-pill status-<?= e($last['status']) ?>"><?= e(ORDER_STATUSES[$last['status']]) ?></span></p><a class="arrow-link" href="<?= e(route('order', ['n' => $last['order_number'], 't' => $last['access_token']])) ?>">Track this order <?= icon('arrow', 16) ?></a><?php else: ?><p class="muted">No orders yet.</p><a class="arrow-link" href="<?= e(route('shop', ['new' => 1])) ?>">Shop new arrivals <?= icon('arrow', 16) ?></a><?php endif; ?></div>
            <div class="acc-card"><p class="eyebrow">Default address</p><?php $da = $addrs[0] ?? null; if ($da): ?><p><?= e($da['full_name']) ?><br><?= nl2br(e($da['address'])) ?><br><?= e($da['city']) ?></p><?php else: ?><p class="muted">Add an address to check out faster.</p><?php endif; ?><a class="arrow-link" href="<?= e(route('account', ['tab' => 'addresses'])) ?>">Manage addresses <?= icon('arrow', 16) ?></a></div>
            <div class="acc-card"><p class="eyebrow">Wishlist</p><p class="display-sm"><?= $wishN ?> saved</p><a class="arrow-link" href="<?= e(route('wishlist')) ?>">View wishlist <?= icon('arrow', 16) ?></a></div>
          </div>
        <?php elseif ($tab === 'orders'): ?>
          <h2 class="summary-title">Order history</h2>
          <?php if (!$orders): ?><p class="muted">You haven't placed an order yet.</p><a class="btn btn-dark" href="<?= e(route('shop')) ?>">Start shopping</a>
          <?php else: ?>
          <ul class="order-cards">
            <?php foreach ($orders as $o): $n = (int)q_val('SELECT COALESCE(SUM(quantity),0) FROM order_items WHERE order_id = ?', [$o['id']]); ?>
            <li class="order-card"><div><p class="order-card-num"><?= e($o['order_number']) ?></p><p class="muted small"><?= e(date('d M Y', strtotime($o['created_at']))) ?> · <?= $n ?> item<?= $n === 1 ? '' : 's' ?> · <?= money($o['total']) ?></p></div>
              <span class="status-pill status-<?= e($o['status']) ?>"><?= e(ORDER_STATUSES[$o['status']]) ?></span>
              <a class="btn btn-outline btn-sm" href="<?= e(route('order', ['n' => $o['order_number'], 't' => $o['access_token']])) ?>">Details &amp; tracking</a></li>
            <?php endforeach; ?>
          </ul>
          <?php endif; ?>
        <?php elseif ($tab === 'addresses'): $edit = get('edit'); $ea = $edit && ctype_digit($edit) ? q_one('SELECT * FROM addresses WHERE id = ? AND customer_id = ?', [(int)$edit, $cust['id']]) : null; ?>
          <div class="acc-row"><h2 class="summary-title">Delivery addresses</h2><a class="btn btn-outline btn-sm" href="<?= e(route('account', ['tab' => 'addresses', 'edit' => 'new'])) ?>#addrForm">Add address</a></div>
          <?php if (!$addrs && !$edit): ?><p class="muted">No saved addresses yet. Addresses you use at checkout are saved here automatically.</p><?php endif; ?>
          <ul class="addr-list">
            <?php foreach ($addrs as $a): ?>
            <li class="addr<?= $a['is_default'] ? ' is-default' : '' ?>"><p><strong><?= e($a['label'] ?: $a['full_name']) ?></strong><?= $a['is_default'] ? ' <span class="status-pill">Default</span>' : '' ?></p><p><?= e($a['full_name']) ?> · <?= e($a['phone']) ?><br><?= nl2br(e($a['address'])) ?><br><?= e($a['city']) ?></p>
              <div class="addr-actions"><a class="link-btn" href="<?= e(route('account', ['tab' => 'addresses', 'edit' => $a['id']])) ?>#addrForm">Edit</a>
              <?php if (!$a['is_default']): ?><form method="post" action="<?= e(route('account')) ?>" class="inline"><?= csrf_field() ?><input type="hidden" name="action" value="address_default"><input type="hidden" name="id" value="<?= (int)$a['id'] ?>"><button class="link-btn">Make default</button></form><?php endif; ?>
              <form method="post" action="<?= e(route('account')) ?>" class="inline" onsubmit="return confirm('Remove this address?')"><?= csrf_field() ?><input type="hidden" name="action" value="address_delete"><input type="hidden" name="id" value="<?= (int)$a['id'] ?>"><button class="link-btn">Remove</button></form></div></li>
            <?php endforeach; ?>
          </ul>
          <?php if ($edit): ?>
          <form method="post" action="<?= e(route('account')) ?>" class="form addr-form" id="addrForm" novalidate>
            <?= csrf_field() ?><input type="hidden" name="action" value="address_save"><input type="hidden" name="id" value="<?= (int)($ea['id'] ?? 0) ?>">
            <h3 class="confirm-sub"><?= $ea ? 'Edit address' : 'New address' ?></h3>
            <div class="row2"><label class="field"><span>Label <em>(optional)</em></span><input name="label" maxlength="40" placeholder="Home, Office…" value="<?= e($ea['label'] ?? '') ?>"></label>
              <label class="field"><span>Full name</span><input name="full_name" required autocomplete="name" value="<?= e($ea['full_name'] ?? $cust['name']) ?>"></label></div>
            <div class="row2"><label class="field"><span>Mobile number</span><input name="phone" type="tel" required inputmode="tel" value="<?= e($ea['phone'] ?? $cust['phone']) ?>"></label>
              <label class="field"><span>City</span><input name="city" required list="pkCities" value="<?= e($ea['city'] ?? '') ?>"></label></div>
            <label class="field"><span>Complete address</span><textarea name="address" rows="3" required placeholder="House / flat, street, area, nearest landmark"><?= e($ea['address'] ?? '') ?></textarea></label>
            <label class="check-line"><input type="checkbox" name="is_default" value="1"<?= !$addrs || !empty($ea['is_default']) ? ' checked' : '' ?>> Use as my default address</label>
            <div class="btn-row"><button class="btn btn-dark">Save address</button><a class="btn btn-link" href="<?= e(route('account', ['tab' => 'addresses'])) ?>">Cancel</a></div>
          </form>
          <?php echo pk_cities_datalist(); endif; ?>
        <?php elseif ($tab === 'profile'): ?>
          <div class="acc-two">
            <form method="post" action="<?= e(route('account')) ?>" class="form" novalidate>
              <h2 class="summary-title">Account details</h2>
              <?= csrf_field() ?><input type="hidden" name="action" value="profile_save">
              <label class="field"><span>Full name</span><input name="name" required autocomplete="name" value="<?= e($cust['name']) ?>"></label>
              <label class="field"><span>Mobile number</span><input name="phone" type="tel" required autocomplete="tel" value="<?= e($cust['phone']) ?>"></label>
              <label class="field"><span>Email</span><input name="email" type="email" required autocomplete="email" value="<?= e($cust['email']) ?>"></label>
              <button class="btn btn-dark">Save details</button>
            </form>
            <form method="post" action="<?= e(route('account')) ?>" class="form" novalidate>
              <h2 class="summary-title">Change password</h2>
              <?= csrf_field() ?><input type="hidden" name="action" value="password_change">
              <label class="field"><span>Current password</span><input type="password" name="current_password" required autocomplete="current-password"></label>
              <label class="field"><span>New password <em>(8+ characters)</em></span><input type="password" name="new_password" required minlength="8" autocomplete="new-password"></label>
              <label class="field"><span>Repeat new password</span><input type="password" name="new_password2" required minlength="8" autocomplete="new-password"></label>
              <button class="btn btn-outline">Change password</button>
            </form>
          </div>
        <?php endif; ?>
        </div>
      </div>
    </section>
    <?php endif;
    render_footer();
    break;

// ---------------------------------------------------------------- forgot / reset password
case 'forgot':
    if (customer_current()) redirect(route('account'));
    render_head('Reset your password', '', ['noindex' => true]); ?>
    <section class="wrap auth auth-single">
      <div class="auth-col">
        <h1 class="display">Forgot your password?</h1>
        <p class="muted">Enter the email or mobile number on your account. We'll email you a secure link to choose a new password.</p>
        <form method="post" class="form" novalidate action="<?= e(route('forgot')) ?>">
          <?= csrf_field() ?><input type="hidden" name="action" value="forgot">
          <label class="field"><span>Email or mobile number</span><input name="identifier" required autocomplete="username"></label>
          <button class="btn btn-dark btn-block">Email me a reset link</button>
          <p class="small center"><a class="link-btn" href="<?= e(route('account')) ?>">Back to sign in</a></p>
        </form>
      </div>
    </section>
    <?php render_footer();
    break;
case 'reset':
    $tok = get('t'); $r = password_reset_find($tok);
    render_head('Choose a new password', '', ['noindex' => true]); ?>
    <section class="wrap auth auth-single">
      <div class="auth-col">
        <?php if (!$r): ?>
        <h1 class="display">This link has expired</h1>
        <p class="muted">Reset links work once and expire after 60 minutes.</p>
        <a class="btn btn-dark" href="<?= e(route('forgot')) ?>">Request a new link</a>
        <?php else: ?>
        <h1 class="display">Choose a new password</h1>
        <p class="muted">For <?= e($r['email']) ?></p>
        <form method="post" class="form" novalidate action="<?= e(route('reset')) ?>">
          <?= csrf_field() ?><input type="hidden" name="action" value="reset"><input type="hidden" name="t" value="<?= e($tok) ?>">
          <label class="field"><span>New password <em>(8+ characters)</em></span><input type="password" name="password" required minlength="8" autocomplete="new-password"></label>
          <label class="field"><span>Repeat new password</span><input type="password" name="password2" required minlength="8" autocomplete="new-password"></label>
          <button class="btn btn-dark btn-block">Save new password</button>
        </form>
        <?php endif; ?>
      </div>
    </section>
    <?php render_footer();
    break;

// ---------------------------------------------------------------- order tracking (guests and customers)
case 'track':
    $to = $_SESSION['track_old'] ?? ['order_number' => get('n'), 'phone' => '']; unset($_SESSION['track_old']);
    render_head('Track your order', 'Track your ' . setting('store_name') . ' order with your order number and mobile number.', ['noindex' => true]); ?>
    <section class="wrap auth auth-single">
      <div class="auth-col">
        <p class="eyebrow">Order tracking</p>
        <h1 class="display">Track your order</h1>
        <p class="muted">Enter your order number (from your confirmation page or email) and the mobile number used at checkout. No account needed.</p>
        <form method="post" class="form" novalidate action="<?= e(route('track')) ?>">
          <?= csrf_field() ?><input type="hidden" name="action" value="track">
          <label class="field"><span>Order number</span><input name="order_number" required placeholder="e.g. ZC-261130-01234" value="<?= e($to['order_number']) ?>" autocapitalize="characters"></label>
          <label class="field"><span>Mobile number</span><input name="phone" type="tel" required inputmode="tel" placeholder="03XX XXXXXXX" value="<?= e($to['phone']) ?>"></label>
          <button class="btn btn-dark btn-block">Track order</button>
        </form>
        <?php if (!customer_current()): ?><p class="small muted center">Have an account? <a href="<?= e(route('account')) ?>">Sign in</a> to see all your orders.</p><?php endif; ?>
      </div>
    </section>
    <?php render_footer();
    break;

// ---------------------------------------------------------------- wishlist
case 'wishlist':
    $ids = wishlist_ids();
    [$products] = $ids ? products_query(['ids' => $ids, 'limit' => 96, 'sort' => 'newest']) : [[], 0];
    render_head('Wishlist', '', ['noindex' => true]); ?>
    <section class="wrap listing">
      <header class="listing-head"><h1 class="display-lg">Wishlist</h1><p class="muted"><?= customer_current() ? 'Saved to your account.' : 'Saved on this device. <a href="' . e(route('account')) . '">Sign in</a> to keep it with your account.' ?></p></header>
      <?php if ($products): product_grid($products, $ids); else: ?>
      <div class="page-empty"><p class="display-sm">Nothing saved yet.</p><p class="muted">Tap the heart on any piece to keep it here.</p><a class="btn btn-dark" href="<?= e(route('shop')) ?>">Browse the collection</a></div>
      <?php endif; ?>
    </section>
    <?php render_footer();
    break;

// ---------------------------------------------------------------- content pages
case 'page':
    $pages = ['about' => ['About us', 'about_text'], 'shipping' => ['Shipping policy', 'policy_shipping'], 'returns' => ['Returns & exchanges', 'policy_returns'],
              'privacy' => ['Privacy policy', 'policy_privacy'], 'terms' => ['Terms & conditions', 'policy_terms'], 'contact' => ['Contact us', null]];
    $slug = get('slug');
    if (!isset($pages[$slug])) not_found();
    [$title, $key] = $pages[$slug];
    $wa = preg_replace('/\D/', '', setting('contact_whatsapp'));
    render_head($title, $key ? str_limit(setting($key), 155) : 'Contact ' . setting('store_name') . ' customer care.'); ?>
    <section class="wrap prose-page">
      <nav class="crumbs" aria-label="Breadcrumb"><a href="<?= e(route('home')) ?>">Home</a><span>/</span><span aria-current="page"><?= e($title) ?></span></nav>
      <h1 class="display-lg"><?= e($title) ?></h1>
      <?php if ($key): ?><div class="prose"><?= nl2p(setting($key)) ?></div>
      <?php else: ?>
      <div class="contact-grid">
        <div class="prose"><p>We're here to help with sizing, orders and exchanges. The fastest way to reach us is WhatsApp.</p></div>
        <ul class="contact-list">
          <?php if ($wa): ?><li><span class="eyebrow">WhatsApp</span><a href="https://wa.me/<?= e($wa) ?>" target="_blank" rel="noopener"><?= e(setting('contact_whatsapp')) ?></a></li><?php endif; ?>
          <?php if (setting('contact_phone')): ?><li><span class="eyebrow">Phone</span><a href="tel:<?= e(preg_replace('/[^0-9+]/', '', setting('contact_phone'))) ?>"><?= e(setting('contact_phone')) ?></a></li><?php endif; ?>
          <?php if (setting('contact_email')): ?><li><span class="eyebrow">Email</span><a href="mailto:<?= e(setting('contact_email')) ?>"><?= e(setting('contact_email')) ?></a></li><?php endif; ?>
          <?php if (setting('contact_address')): ?><li><span class="eyebrow">Studio</span><span><?= e(setting('contact_address')) ?></span></li><?php endif; ?>
          <?php if (setting('contact_hours')): ?><li><span class="eyebrow">Hours</span><span><?= e(setting('contact_hours')) ?></span></li><?php endif; ?>
        </ul>
      </div>
      <?php endif; ?>
      <nav class="policy-nav" aria-label="Customer care pages"><?php foreach ($pages as $k => $pg): if ($k === $slug) continue; ?><a href="<?= e(route('page', ['slug' => $k])) ?>"><?= e($pg[0]) ?></a><?php endforeach; ?></nav>
    </section>
    <?php render_footer();
    break;

case 'drawer':
    header('Cache-Control: no-store');
    echo cart_drawer_html(); exit;

default:
    not_found();
}
