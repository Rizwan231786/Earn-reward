<?php
if (PHP_VERSION_ID < 70300) { http_response_code(500); exit('<h1 style="font-family:sans-serif">PHP ' . PHP_VERSION . ' is too old</h1><p style="font-family:sans-serif">This store needs PHP 7.3 or newer (8.1+ recommended). In cPanel open <b>Select PHP Version</b> or <b>MultiPHP Manager</b> and choose PHP 8.1 or higher.</p>'); }
// =====================================================================
//  admin.php — Store administration
//  Installer · Login · Dashboard · Orders · Products · Categories ·
//  Inventory · Customers · Coupons · Reviews · Store content · Settings
//  Uses the new clothing_store_db only (app/core.php). The live editor
//  (live-edit.php) shares the same homepage-section and theme settings.
// =====================================================================
require __DIR__ . '/app/core.php';
require __DIR__ . '/live-edit.php';
require __DIR__ . '/app/admin-products.php';
require __DIR__ . '/app/claude-panel.php';

// ---------------------------------------------------------------- installer
$install = cs_install_state();
if ($install !== 'ok') {
    $err = '';
    // ---- Step 1: database connection (when the saved details don't work yet) ----
    if (in_array($install, ['connect_error', 'no_database'], true) && is_file(CS_ROOT . '/config/.installed')) {
        // Already installed: never offer to change the database from the web — it's an outage, not a setup.
        cs_fatal_page('Database unavailable', 'The store cannot reach its database right now. Check that MySQL is running and that config/database.php (or config/config.php) is correct.', 503);
    }
    if (in_array($install, ['connect_error', 'no_database'], true)) {
        $dbc = cs_config('db');
        $f = ['host' => $dbc['host'] === '127.0.0.1' ? 'localhost' : $dbc['host'], 'name' => $dbc['name'], 'user' => $dbc['user'] === 'root' ? '' : $dbc['user']];
        if ($_SERVER['REQUEST_METHOD'] === 'POST' && post('do_db') === '1') {
            $f = ['host' => post('db_host', 'localhost'), 'name' => post('db_name'), 'user' => post('db_user')];
            if (!csrf_valid()) $err = 'Session expired. Please try again.';
            elseif ($f['name'] === '' || $f['user'] === '') $err = 'Please fill in the database name and username.';
            elseif (($r = cs_save_db_config($f['host'], $f['name'], $f['user'], (string)($_POST['db_pass'] ?? ''))) !== null) $err = $r;
            else redirect('admin.php');
        }
        admin_shell_start('Connect database', true); ?>
        <div class="auth-card wide">
          <p class="auth-brand">Store setup · step 1 of 2</p>
          <h1>Connect your database</h1>
          <p class="muted">The store keeps products, orders and settings in its own MySQL database. Enter its details below. They are checked and saved for you.</p>
          <?php if ($err): ?><div class="alert alert-error"><?= $err ?></div><?php endif; ?>
          <form method="post" class="stack" autocomplete="off">
            <?= csrf_field() ?><input type="hidden" name="do_db" value="1">
            <label class="fld"><span>Database name</span><input name="db_name" required value="<?= e($f['name']) ?>" placeholder="e.g. zavi_clothing"></label>
            <div class="grid2">
              <label class="fld"><span>Database username</span><input name="db_user" required value="<?= e($f['user']) ?>" placeholder="e.g. zavi_store"></label>
              <label class="fld"><span>Database password</span><input type="password" name="db_pass" autocomplete="new-password"></label>
            </div>
            <label class="fld"><span>Database host <em>almost always "localhost"</em></span><input name="db_host" required value="<?= e($f['host']) ?>"></label>
            <button class="btn btn-primary btn-block">Connect &amp; continue</button>
          </form>
          <details class="help"><summary>Where do I get these? (cPanel)</summary>
            <ol>
              <li>cPanel → <strong>Manage My Databases</strong> (MySQL® Databases).</li>
              <li><strong>Create New Database</strong>: type <code>clothing</code> → Create. The full name appears with your prefix, e.g. <code>zavi_clothing</code>.</li>
              <li><strong>Add New User</strong>: type <code>store</code> and a password → Create User (e.g. <code>zavi_store</code>).</li>
              <li><strong>Add User To Database</strong>: choose the user and database → Add → tick <strong>ALL PRIVILEGES</strong> → Make Changes.</li>
              <li>Enter those three values here. On XAMPP use username <code>root</code> with an empty password.</li>
            </ol>
          </details>
        </div>
        <?php admin_shell_end(true); exit;
    }
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && post('do_install') === '1') {
        // During installation there is no session yet; protect against cross-site posts with a per-session token.
        if (!csrf_valid()) $err = 'Session expired. Please try again.';
        else {
            $name = post('name'); $email = strtolower(post('email')); $pw = $_POST['password'] ?? '';
            if (mb_strlen($name) < 2 || !filter_var($email, FILTER_VALIDATE_EMAIL)) $err = 'Please enter your name and a valid email address.';
            elseif (strlen($pw) < 10) $err = 'Choose a password of at least 10 characters.';
            elseif ($pw !== ($_POST['password2'] ?? '')) $err = 'The two passwords do not match.';
            else {
                try {
                    if ($install !== 'no_admin') cs_install_schema();
                    if ((int)q_val('SELECT COUNT(*) FROM admins') === 0) {
                        q('INSERT INTO admins (name, email, password_hash, role) VALUES (?,?,?,?)', [$name, $email, password_hash($pw, PASSWORD_DEFAULT), 'owner']);
                    }
                    foreach (cs_default_settings() as $k => $v) q('INSERT IGNORE INTO store_settings (skey, svalue) VALUES (?,?)', [$k, $v]);
                    if (post('demo') === '1') { require CS_ROOT . '/install/seed.php'; cs_seed_demo(); }
                    @file_put_contents(CS_ROOT . '/config/.installed', date('c'));
                    admin_attempt_login($email, $pw);
                    flash('success', 'Your store is installed. Welcome!');
                    redirect('admin.php');
                } catch (Throwable $e) {
                    error_log('[install] ' . $e->getMessage());
                    $err = 'Installation failed: ' . (cs_config('debug') ? $e->getMessage() : 'check that the MySQL user can create databases and tables. Details are in the PHP error log.');
                }
            }
        }
    }
    admin_shell_start('Install', true); ?>
    <div class="auth-card wide">
      <p class="auth-brand">Store setup · step 2 of 2</p>
      <h1>Install your store</h1>
      <p class="muted">This creates a <strong>new, separate</strong> MySQL database named <code><?= e(cs_config('db')['name']) ?></code> with all tables, then your owner account. No existing database or file is touched.</p>
      <?php if ($err): ?><div class="alert alert-error"><?= e($err) ?></div><?php endif; ?>
      <form method="post" class="stack">
        <?= csrf_field() ?><input type="hidden" name="do_install" value="1">
        <label class="fld"><span>Your name</span><input name="name" required value="<?= e(post('name')) ?>"></label>
        <label class="fld"><span>Email (used to sign in)</span><input type="email" name="email" required value="<?= e(post('email')) ?>"></label>
        <div class="grid2">
          <label class="fld"><span>Password (10+ characters)</span><input type="password" name="password" required minlength="10" autocomplete="new-password"></label>
          <label class="fld"><span>Repeat password</span><input type="password" name="password2" required minlength="10" autocomplete="new-password"></label>
        </div>
        <label class="check"><input type="checkbox" name="demo" value="1" checked> Add the demo collection (21 products, 8 categories, banners, 2 coupons). You can edit or delete it later.</label>
        <button class="btn btn-primary btn-block">Install store</button>
      </form>
    </div>
    <?php admin_shell_end(true); exit;
}

// ---------------------------------------------------------------- login / logout
$admin = admin_current();
if (!$admin) {
    $err = '';
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && post('do_login') === '1') {
        if (!csrf_valid()) $err = 'Your session expired. Please try again.';
        else {
            $r = admin_attempt_login(post('email'), $_POST['password'] ?? '');
            if ($r === true) redirect(get('next') === 'live-edit' ? 'live-edit.php' : 'admin.php');
            $err = $r;
        }
    }
    admin_shell_start('Sign in', true); ?>
    <div class="auth-card">
      <p class="auth-brand"><?= e(setting('store_name')) ?> · Admin</p>
      <h1>Sign in</h1>
      <?php if ($err): ?><div class="alert alert-error"><?= e($err) ?></div><?php endif; ?>
      <form method="post" class="stack">
        <?= csrf_field() ?><input type="hidden" name="do_login" value="1">
        <label class="fld"><span>Email</span><input type="email" name="email" required autocomplete="username" autofocus value="<?= e(post('email')) ?>"></label>
        <label class="fld"><span>Password</span><input type="password" name="password" required autocomplete="current-password"></label>
        <button class="btn btn-primary btn-block">Sign in</button>
      </form>
      <p class="muted small center">Forgot your password? Another owner can reset it in Settings → Team, or see README → "Reset an admin password".</p>
    </div>
    <?php admin_shell_end(true); exit;
}
$isOwner = $admin['role'] === 'owner';
$aid = (int)$admin['id'];

$page = preg_replace('/[^a-z_]/', '', get('p', 'dashboard')) ?: 'dashboard';
$staffPages = ['dashboard', 'orders', 'order', 'customers', 'customer', 'inventory', 'account', 'export_orders'];
if (!$isOwner && !in_array($page, $staffPages, true)) { flash('error', 'Your staff account cannot open that section.'); redirect('admin.php'); }

function back($default = 'admin.php') { redirect($_POST['_back'] ?? $default); }
function admin_url(array $params = []) { return 'admin.php' . ($params ? '?' . http_build_query($params) : ''); }

// =====================================================================
//  POST handlers
// =====================================================================
if ($_SERVER['REQUEST_METHOD'] === 'POST' && (strpos(post('do'), 'pe_') === 0 || strpos(post('do'), 'cp_') === 0 || post('do') === 'ai_test')) {
    if (!$isOwner) json_out(['ok' => false, 'error' => 'Only the store owner can edit products.'], 403);
    pe_ajax(post('do'), $aid);
}
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_require();
    $do = post('do');
    if (!$isOwner && !in_array($do, ['logout', 'order_status', 'order_meta', 'inventory_save', 'password_change'], true)) { flash('error', 'Your staff account cannot do that.'); redirect('admin.php'); }
    try {
        switch ($do) {
        case 'logout':
            unset($_SESSION['admin_id'], $_SESSION['admin_ua'], $_SESSION['admin_seen']); session_regenerate_id(true);
            redirect('admin.php');

        // ------------------------------------------------ orders
        case 'order_status':
            order_set_status((int)post('id'), post('status'), $aid, mb_substr(post('note'), 0, 500));
            flash('success', 'Order status updated to ' . ORDER_STATUSES[post('status')] . '.');
            redirect(admin_url(['p' => 'order', 'id' => (int)post('id')]));
        case 'order_meta':
            q('UPDATE orders SET tracking_number = ?, admin_note = ?, payment_status = ? WHERE id = ?',
              [mb_substr(post('tracking_number'), 0, 80) ?: null, mb_substr(post('admin_note'), 0, 1000) ?: null, in_array(post('payment_status'), ['unpaid', 'paid', 'refunded'], true) ? post('payment_status') : 'unpaid', (int)post('id')]);
            flash('success', 'Order details saved.');
            redirect(admin_url(['p' => 'order', 'id' => (int)post('id')]));

        // ------------------------------------------------ products
        case 'product_save':
            $id = product_save_from_post($aid);
            flash('success', post('id') ? 'Product saved.' : 'Product created. Now set stock for each size and colour below.');
            redirect(admin_url(['p' => 'product', 'id' => $id]) . (post('id') ? '' : '#stock'));
        case 'product_delete':
            product_delete((int)post('id'));
            flash('success', 'Product deleted. Past orders keep their item details.');
            redirect(admin_url(['p' => 'products']));
        case 'product_duplicate':
            $nid = product_duplicate((int)post('id'));
            flash('success', 'Product duplicated as a draft.');
            redirect(admin_url(['p' => 'product', 'id' => $nid]));
        case 'product_toggle':
            $cur = (int)q_val('SELECT is_published FROM products WHERE id = ?', [(int)post('id')]);
            pe_publish((int)post('id'), !$cur);
            flash('success', $cur ? 'Product unpublished — it is now a draft.' : 'Product published.');
            back(admin_url(['p' => 'products']));

        // ------------------------------------------------ categories
        case 'category_save':
            $cid = (int)post('id');
            $name = mb_substr(post('name'), 0, 100);
            if ($name === '') throw new RuntimeException('Category name is required.');
            $slug = unique_slug('categories', post('slug') ?: $name, $cid);
            $parent = (int)post('parent_id') ?: null;
            if ($parent === $cid) $parent = null;
            $img = null;
            if (!empty($_FILES['image']['name'])) $img = upload_image($_FILES['image'], 'categories');
            $vals = [$name, $slug, $parent, mb_substr(post('description'), 0, 500) ?: null, (int)post('sort_order'), post('is_active') ? 1 : 0, post('show_on_home') ? 1 : 0];
            if ($cid) {
                if ($img) { $old = q_val('SELECT image FROM categories WHERE id = ?', [$cid]); delete_upload($old); }
                q('UPDATE categories SET name=?, slug=?, parent_id=?, description=?, sort_order=?, is_active=?, show_on_home=?' . ($img ? ', image=?' : '') . ' WHERE id=?', array_merge($vals, $img ? [$img] : [], [$cid]));
            } else {
                q('INSERT INTO categories (name, slug, parent_id, description, sort_order, is_active, show_on_home, image) VALUES (?,?,?,?,?,?,?,?)', array_merge($vals, [$img]));
            }
            flash('success', 'Category saved.');
            redirect(admin_url(['p' => 'categories']));
        case 'category_delete':
            $c = q_one('SELECT * FROM categories WHERE id = ?', [(int)post('id')]);
            if ($c) { q('DELETE FROM categories WHERE id = ?', [$c['id']]); delete_upload($c['image']); }
            flash('success', 'Category deleted. Its products were kept.');
            redirect(admin_url(['p' => 'categories']));

        // ------------------------------------------------ inventory
        case 'inventory_save':
            $n = 0;
            db()->beginTransaction();
            foreach ((array)($_POST['stock'] ?? []) as $vid => $val) {
                if ($val === '' || !is_numeric($val)) continue;
                $n += variant_set_stock((int)$vid, max(0, (int)$val), $aid, 'Inventory screen') ? 1 : 0;
            }
            db()->commit();
            flash('success', $n ? "Stock updated for $n variant" . ($n > 1 ? 's' : '') . '.' : 'No stock changes.');
            back(admin_url(['p' => 'inventory']));

        // ------------------------------------------------ coupons
        case 'coupon_save':
            $cid = (int)post('id');
            $code = strtoupper(preg_replace('/[^A-Za-z0-9_-]/', '', post('code')));
            if ($code === '' || strlen($code) > 40) throw new RuntimeException('Enter a code using letters and numbers.');
            $type = post('type') === 'fixed' ? 'fixed' : 'percent';
            $value = (float)post('value');
            if ($value <= 0 || ($type === 'percent' && $value > 90)) throw new RuntimeException('Enter a discount value (percentage up to 90%).');
            if (q_val('SELECT id FROM coupons WHERE code = ? AND id <> ?', [$code, $cid])) throw new RuntimeException('That code already exists.');
            $vals = [$code, $type, $value, max(0, (float)post('min_subtotal')), post('max_discount') !== '' ? (float)post('max_discount') : null, post('usage_limit') !== '' ? max(1, (int)post('usage_limit')) : null,
                     post('starts_at') ?: null, post('expires_at') ? post('expires_at') . ' 23:59:59' : null, post('is_active') ? 1 : 0];
            if ($cid) q('UPDATE coupons SET code=?, type=?, value=?, min_subtotal=?, max_discount=?, usage_limit=?, starts_at=?, expires_at=?, is_active=? WHERE id=?', array_merge($vals, [$cid]));
            else q('INSERT INTO coupons (code, type, value, min_subtotal, max_discount, usage_limit, starts_at, expires_at, is_active) VALUES (?,?,?,?,?,?,?,?,?)', $vals);
            flash('success', "Coupon $code saved.");
            redirect(admin_url(['p' => 'coupons']));
        case 'coupon_delete':
            q('DELETE FROM coupons WHERE id = ?', [(int)post('id')]);
            flash('success', 'Coupon deleted.'); redirect(admin_url(['p' => 'coupons']));
        case 'coupon_toggle':
            q('UPDATE coupons SET is_active = 1 - is_active WHERE id = ?', [(int)post('id')]); redirect(admin_url(['p' => 'coupons']));

        // ------------------------------------------------ reviews
        case 'review_approve':
            q('UPDATE reviews SET is_approved = 1 - is_approved WHERE id = ?', [(int)post('id')]); back(admin_url(['p' => 'reviews']));
        case 'review_delete':
            q('DELETE FROM reviews WHERE id = ?', [(int)post('id')]); flash('success', 'Review deleted.'); back(admin_url(['p' => 'reviews']));

        // ------------------------------------------------ store content
        case 'content_save':
            foreach (['store_name' => 60, 'store_tagline' => 160, 'announcements' => 600, 'home_title_categories' => 80, 'home_title_featured' => 80, 'home_sub_featured' => 200, 'home_title_new' => 80,
                      'home_title_bestsellers' => 80, 'newsletter_title' => 100, 'newsletter_text' => 300, 'footer_about' => 500, 'about_text' => 5000, 'policy_shipping' => 5000, 'policy_returns' => 5000,
                      'policy_privacy' => 8000, 'policy_terms' => 8000, 'size_guide' => 2000] as $k => $max) {
                if (isset($_POST[$k])) setting_set($k, mb_substr(str_replace("\r", '', (string)$_POST[$k]), 0, $max));
            }
            $sec = [];
            foreach (LE_SECTIONS as $k => $l) $sec[$k] = !empty($_POST['sections'][$k]) ? 1 : 0;
            setting_set('home_sections', json_encode($sec));
            foreach (['logo', 'favicon'] as $k) {
                if (!empty($_FILES[$k]['name'])) { $path = upload_image($_FILES[$k], 'site'); delete_upload(setting($k)); setting_set($k, $path); }
                if (post('remove_' . $k)) { delete_upload(setting($k)); setting_set($k, ''); }
            }
            flash('success', 'Store content saved.');
            redirect(admin_url(['p' => 'content']));
        case 'banner_save':
            $bid = (int)post('id');
            $b = q_one('SELECT * FROM banners WHERE id = ?', [$bid]);
            $placement = in_array(post('placement'), ['hero', 'campaign', 'story'], true) ? post('placement') : 'hero';
            $title = mb_substr(post('title'), 0, 160);
            if ($title === '') throw new RuntimeException('A banner needs a heading.');
            $img = $b['image'] ?? null; $imgM = $b['image_mobile'] ?? null;
            if (!empty($_FILES['image']['name'])) { $new = upload_image($_FILES['image'], 'banners'); delete_upload($img); $img = $new; }
            if (!empty($_FILES['image_mobile']['name'])) { $new = upload_image($_FILES['image_mobile'], 'banners'); delete_upload($imgM); $imgM = $new; }
            if (post('remove_mobile')) { delete_upload($imgM); $imgM = null; }
            if (!$img) throw new RuntimeException('Please upload an image for this banner.');
            $focal = in_array(post('focal_point'), ['center', 'center 30%', 'center top', 'center bottom', 'left center', 'right center'], true) ? post('focal_point') : 'center';
            $vals = [$placement, mb_substr(post('eyebrow'), 0, 80) ?: null, $title, mb_substr(post('subtitle'), 0, 400) ?: null, $img, $imgM, mb_substr(post('cta_text'), 0, 60) ?: null, mb_substr(post('cta_link'), 0, 255) ?: null,
                     mb_substr(post('cta2_text'), 0, 60) ?: null, mb_substr(post('cta2_link'), 0, 255) ?: null, $focal, post('is_active') ? 1 : 0, (int)post('sort_order')];
            if ($bid) q('UPDATE banners SET placement=?, eyebrow=?, title=?, subtitle=?, image=?, image_mobile=?, cta_text=?, cta_link=?, cta2_text=?, cta2_link=?, focal_point=?, is_active=?, sort_order=? WHERE id=?', array_merge($vals, [$bid]));
            else q('INSERT INTO banners (placement, eyebrow, title, subtitle, image, image_mobile, cta_text, cta_link, cta2_text, cta2_link, focal_point, is_active, sort_order) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?)', $vals);
            flash('success', 'Banner saved.');
            redirect(admin_url(['p' => 'content']) . '#banners');
        case 'banner_delete':
            $b = q_one('SELECT * FROM banners WHERE id = ?', [(int)post('id')]);
            if ($b) { q('DELETE FROM banners WHERE id = ?', [$b['id']]); delete_upload($b['image']); delete_upload($b['image_mobile']); }
            flash('success', 'Banner deleted.'); redirect(admin_url(['p' => 'content']) . '#banners');

        // ------------------------------------------------ settings
        case 'settings_save':
            $map = ['contact_email' => 190, 'contact_phone' => 40, 'contact_whatsapp' => 40, 'contact_address' => 300, 'contact_hours' => 100, 'social_instagram' => 255, 'social_facebook' => 255,
                    'social_tiktok' => 255, 'social_pinterest' => 255, 'delivery_time' => 200, 'bank_details' => 600, 'order_prefix' => 6, 'meta_title' => 180, 'meta_description' => 300, 'fb_pixel_id' => 20];
            foreach ($map as $k => $max) if (isset($_POST[$k])) setting_set($k, mb_substr(str_replace("\r", '', trim((string)$_POST[$k])), 0, $max));
            foreach (['social_instagram', 'social_facebook', 'social_tiktok', 'social_pinterest'] as $k) if (setting($k) !== '' && !preg_match('~^https?://~i', setting($k))) setting_set($k, '');
            setting_set('fb_pixel_id', preg_replace('/\D/', '', setting('fb_pixel_id')));
            setting_set('shipping_fee', (string)max(0, (float)post('shipping_fee')));
            setting_set('free_shipping_threshold', (string)max(0, (float)post('free_shipping_threshold')));
            setting_set('low_stock_threshold', (string)max(0, (int)post('low_stock_threshold')));
            setting_set('payment_cod', post('payment_cod') ? '1' : '0');
            setting_set('payment_bank', post('payment_bank') ? '1' : '0');
            if (!post('payment_cod') && (!post('payment_bank') || trim(setting('bank_details')) === '')) { setting_set('payment_cod', '1'); flash('info', 'Cash on Delivery was kept on — at least one payment method must be available.'); }
            flash('success', 'Settings saved.');
            redirect(admin_url(['p' => 'settings']));
        case 'ai_settings_save':
            $prov = post('ai_provider');
            if ($prov !== '' && !isset(AI_PROVIDERS[$prov])) throw new RuntimeException('Unknown AI provider.');
            setting_set('ai_provider', $prov);
            $model = preg_replace('/[^A-Za-z0-9._:\/@-]/', '', post('ai_model'));
            setting_set('ai_model', mb_substr($model, 0, 120));
            $url = trim(post('ai_base_url'));
            if ($url !== '' && !preg_match('~^https://[^\s<>"]+$~i', $url)) throw new RuntimeException('The API base URL must start with https://');
            setting_set('ai_base_url', $url);
            setting_set('ai_compatible_vision', post('ai_compatible_vision') ? '1' : '0');
            setting_set('ai_max_images', (string)max(1, min(6, (int)post('ai_max_images', '4'))));
            $key = trim((string)($_POST['ai_key'] ?? ''));
            if ($prov !== '' && $key !== '') secret_set('ai_key_' . $prov, mb_substr($key, 0, 400));
            if ($prov !== '' && post('ai_key_remove')) secret_set('ai_key_' . $prov, null);
            flash('success', 'AI settings saved.' . ($prov && !ai_key($prov) ? ' Add an API key to start using AI.' : ''));
            redirect(admin_url(['p' => 'settings']) . '#ai');
        case 'claude_token_create':
            $tok = 'zvc_' . bin2hex(random_bytes(24));
            setting_set('claude_token_hash', hash('sha256', $tok));
            setting_set('claude_token_admin', (string)$aid);
            setting_set('claude_token_created', date('Y-m-d H:i:s'));
            setting_set('claude_token_last_used', '');
            $_SESSION['claude_token_once'] = $tok;
            flash('success', 'Connector link created. Copy it now — it will not be shown again.');
            redirect(admin_url(['p' => 'settings']) . '#claude');
        case 'claude_token_revoke':
            setting_set('claude_token_hash', '');
            flash('success', 'Claude is disconnected. The old connector link no longer works.');
            redirect(admin_url(['p' => 'settings']) . '#claude');
        case 'mail_settings_save':
            setting_set('mail_transport', in_array(post('mail_transport'), ['mail', 'smtp', 'log'], true) ? post('mail_transport') : 'mail');
            $fe = strtolower(post('mail_from_email'));
            if ($fe !== '' && !filter_var($fe, FILTER_VALIDATE_EMAIL)) throw new RuntimeException('Enter a valid "from" email address.');
            setting_set('mail_from_email', $fe);
            setting_set('mail_from_name', mb_substr(post('mail_from_name'), 0, 80) ?: CS_BRAND);
            setting_set('site_url', preg_match('~^https?://~i', post('site_url')) ? rtrim(post('site_url'), '/') : '');
            setting_set('smtp_host', preg_replace('/[^A-Za-z0-9.-]/', '', post('smtp_host')));
            setting_set('smtp_port', (string)max(1, min(65535, (int)post('smtp_port', '587'))));
            setting_set('smtp_user', mb_substr(post('smtp_user'), 0, 190));
            setting_set('smtp_secure', in_array(post('smtp_secure'), ['tls', 'ssl', 'none'], true) ? post('smtp_secure') : 'tls');
            setting_set('notify_admin_orders', post('notify_admin_orders') ? '1' : '0');
            if (($pw = (string)($_POST['smtp_password'] ?? '')) !== '') secret_set('smtp_password', $pw);
            flash('success', 'Email settings saved.');
            redirect(admin_url(['p' => 'settings']) . '#email');
        case 'mail_test':
            $to = setting('contact_email') ?: $admin['email'];
            $ok = mail_send($to, 'Test email from ' . setting('store_name'), mail_layout('Email is working', '<p style="font-size:15px">This is a test message from your ' . e(setting('store_name')) . ' admin. Order confirmations and password resets will look like this.</p>'), 'test');
            $last = q_one('SELECT status, error FROM email_log ORDER BY id DESC LIMIT 1');
            if ($ok) flash('success', $last['status'] === 'logged' ? 'Test email saved to the outbox folder (transport is "Log only" — nothing was sent).' : 'Test email sent to ' . $to . '. Check the inbox (and spam folder).');
            else flash('error', 'The test email failed: ' . ($last['error'] ?? 'unknown error'));
            redirect(admin_url(['p' => 'settings']) . '#email');
        case 'staff_add':
            $email = strtolower(post('email')); $pw = $_POST['password'] ?? '';
            if (mb_strlen(post('name')) < 2 || !filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($pw) < 10) throw new RuntimeException('Enter a name, valid email and a password of 10+ characters.');
            if (q_val('SELECT id FROM admins WHERE email = ?', [$email])) throw new RuntimeException('An admin with that email already exists.');
            q('INSERT INTO admins (name, email, password_hash, role) VALUES (?,?,?,?)', [mb_substr(post('name'), 0, 100), $email, password_hash($pw, PASSWORD_DEFAULT), post('role') === 'owner' ? 'owner' : 'staff']);
            flash('success', 'Team member added.'); redirect(admin_url(['p' => 'settings']) . '#team');
        case 'staff_toggle':
            if ((int)post('id') === $aid) throw new RuntimeException('You cannot deactivate your own account.');
            q('UPDATE admins SET is_active = 1 - is_active WHERE id = ?', [(int)post('id')]);
            redirect(admin_url(['p' => 'settings']) . '#team');
        case 'password_change':
            $me = q_one('SELECT * FROM admins WHERE id = ?', [$aid]);
            if (!password_verify($_POST['current'] ?? '', $me['password_hash'])) throw new RuntimeException('Your current password is incorrect.');
            if (strlen($_POST['new'] ?? '') < 10) throw new RuntimeException('The new password must be at least 10 characters.');
            q('UPDATE admins SET password_hash = ? WHERE id = ?', [password_hash($_POST['new'], PASSWORD_DEFAULT), $aid]);
            session_regenerate_id(true);
            flash('success', 'Password changed.'); redirect(admin_url(['p' => 'account']));
        }
        flash('error', 'Unknown action.'); redirect('admin.php');
    } catch (RuntimeException $e) {
        if (db()->inTransaction()) db()->rollBack();
        flash('error', $e->getMessage());
        back($_SERVER['HTTP_REFERER'] ?? 'admin.php');
    } catch (Throwable $e) {
        if (db()->inTransaction()) db()->rollBack();
        error_log('[admin] ' . $e->getMessage() . ' @ ' . $e->getFile() . ':' . $e->getLine());
        flash('error', 'Something went wrong while saving.' . (cs_config('debug') ? ' ' . $e->getMessage() : ''));
        back($_SERVER['HTTP_REFERER'] ?? 'admin.php');
    }
}

// ---------------------------------------------------------------- CSV export (orders)
if ($page === 'export_orders') {
    [$where, $params] = orders_filter_sql();
    $rows = q_all("SELECT o.*, (SELECT GROUP_CONCAT(CONCAT(oi.quantity, ' x ', oi.product_name, IF(oi.color_name IS NULL AND oi.size_name IS NULL, '', CONCAT(' (', CONCAT_WS(' / ', oi.color_name, oi.size_name), ')'))) SEPARATOR '; ') FROM order_items oi WHERE oi.order_id = o.id) AS items FROM orders o $where ORDER BY o.created_at DESC", $params);
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="orders-' . date('Y-m-d') . '.csv"');
    $out = fopen('php://output', 'w');
    fwrite($out, "\xEF\xBB\xBF");
    fputcsv($out, ['Order', 'Date', 'Status', 'Payment', 'Payment status', 'Customer', 'Phone', 'Email', 'City', 'Address', 'Items', 'Subtotal', 'Discount', 'Delivery', 'Total', 'Coupon', 'Notes']);
    $safe = function ($v) { return preg_match('/^[=+\-@\t\r]/', (string)$v) ? "'" . $v : $v; }; // prevent spreadsheet formula injection
    foreach ($rows as $r) fputcsv($out, array_map($safe, [$r['order_number'], $r['created_at'], $r['status'], $r['payment_method'], $r['payment_status'], $r['customer_name'], $r['phone'], $r['email'], $r['city'], $r['address'], $r['items'], $r['subtotal'], $r['discount'], $r['shipping_fee'], $r['total'], $r['coupon_code'], $r['notes']]));
    exit;
}

// =====================================================================
//  Data helpers
// =====================================================================
function orders_filter_sql() {
    $w = []; $p = [];
    if (($s = get('status')) !== '' && isset(ORDER_STATUSES[$s])) { $w[] = 'o.status = ?'; $p[] = $s; }
    if (($q = get('q')) !== '') { $w[] = '(o.order_number LIKE ? OR o.customer_name LIKE ? OR o.phone LIKE ? OR o.email LIKE ? OR o.city LIKE ?)'; $l = '%' . $q . '%'; array_push($p, $l, $l, $l, $l, $l); }
    if (($f = get('from')) !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $f)) { $w[] = 'o.created_at >= ?'; $p[] = $f . ' 00:00:00'; }
    if (($t = get('to')) !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $t)) { $w[] = 'o.created_at <= ?'; $p[] = $t . ' 23:59:59'; }
    return [$w ? 'WHERE ' . implode(' AND ', $w) : '', $p];
}
function variant_set_stock($vid, $stock, $adminId, $note = '') {
    $v = q_one('SELECT id, product_id, stock FROM product_variants WHERE id = ? FOR UPDATE', [$vid]);
    if (!$v || (int)$v['stock'] === $stock) return false;
    q('UPDATE product_variants SET stock = ? WHERE id = ?', [$stock, $vid]);
    q("INSERT INTO inventory (variant_id, product_id, change_qty, stock_after, reason, admin_id, note) VALUES (?,?,?,?, 'adjustment', ?, ?)", [$vid, $v['product_id'], $stock - (int)$v['stock'], $stock, $adminId, $note ?: null]);
    return true;
}
function product_save_from_post($adminId) {
    $id = (int)post('id');
    $name = mb_substr(post('name'), 0, 180);
    if (mb_strlen($name) < 2) throw new RuntimeException('Please enter a product name.');
    $price = (float)post('price');
    if ($price <= 0) throw new RuntimeException('Please enter a price greater than zero.');
    $sale = post('sale_price') !== '' ? (float)post('sale_price') : null;
    if ($sale !== null && ($sale <= 0 || $sale >= $price)) throw new RuntimeException('The sale price must be lower than the regular price (or leave it empty).');
    $sku = strtoupper(preg_replace('/[^A-Za-z0-9-]/', '', post('sku')));
    if ($sku === '') $sku = 'SH-' . strtoupper(substr(bin2hex(random_bytes(3)), 0, 5));
    if (q_val('SELECT id FROM products WHERE sku = ? AND id <> ?', [$sku, $id])) throw new RuntimeException("The SKU $sku is already used by another product.");
    $slug = unique_slug('products', post('slug') ?: $name, $id);
    $gender = in_array(post('gender'), ['women', 'men', 'unisex'], true) ? post('gender') : 'unisex';

    // Upload new images first (validated); if anything later fails they are removed again.
    $uploaded = [];
    foreach (files_list('images') as $f) $uploaded[] = upload_image($f, 'products');

    $pdo = db();
    $pdo->beginTransaction();
    try {
        $vals = [$name, $slug, $sku, $gender, mb_substr(post('short_description'), 0, 400) ?: null, str_replace("\r", '', post('description')) ?: null, mb_substr(post('fabric'), 0, 400) ?: null,
                 mb_substr(post('care'), 0, 400) ?: null, mb_substr(post('fit'), 0, 200) ?: null, str_replace("\r", '', post('specifications')) ?: null, $price, $sale,
                 post('is_published') ? 1 : 0, post('is_featured') ? 1 : 0, post('is_new') ? 1 : 0, post('is_bestseller') ? 1 : 0, mb_substr(post('meta_title'), 0, 180) ?: null, mb_substr(post('meta_description'), 0, 300) ?: null];
        if ($id) {
            if (!q_val('SELECT id FROM products WHERE id = ?', [$id])) throw new RuntimeException('Product not found.');
            q('UPDATE products SET name=?, slug=?, sku=?, gender=?, short_description=?, description=?, fabric=?, care=?, fit=?, specifications=?, price=?, sale_price=?, is_published=?, is_featured=?, is_new=?, is_bestseller=?, meta_title=?, meta_description=? WHERE id=?', array_merge($vals, [$id]));
        } else {
            q('INSERT INTO products (name, slug, sku, gender, short_description, description, fabric, care, fit, specifications, price, sale_price, is_published, is_featured, is_new, is_bestseller, meta_title, meta_description) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)', $vals);
            $id = (int)$pdo->lastInsertId();
        }
        // categories
        q('DELETE FROM product_categories WHERE product_id = ?', [$id]);
        foreach (array_unique(array_map('intval', (array)($_POST['categories'] ?? []))) as $cid) if ($cid > 0) q('INSERT IGNORE INTO product_categories (product_id, category_id) SELECT ?, id FROM categories WHERE id = ?', [$id, $cid]);
        // sizes (comma separated, order preserved)
        $sizes = [];
        foreach (preg_split('/[,\n]/', post('sizes')) as $s) { $s = mb_substr(trim($s), 0, 30); if ($s !== '' && !in_array(mb_strtolower($s), array_map('mb_strtolower', $sizes), true)) $sizes[] = $s; }
        $existing = q_all('SELECT id, name FROM product_sizes WHERE product_id = ?', [$id]);
        foreach ($existing as $ex) { $pos = array_search(mb_strtolower($ex['name']), array_map('mb_strtolower', $sizes), true); if ($pos === false) q('DELETE FROM product_sizes WHERE id = ?', [$ex['id']]); else q('UPDATE product_sizes SET sort_order = ?, name = ? WHERE id = ?', [$pos, $sizes[$pos], $ex['id']]); }
        $have = array_map('mb_strtolower', array_column($existing, 'name'));
        foreach ($sizes as $pos => $s) if (!in_array(mb_strtolower($s), $have, true)) q('INSERT INTO product_sizes (product_id, name, sort_order) VALUES (?,?,?)', [$id, $s, $pos]);
        // colours (rows: color_id[], color_name[], color_hex[])
        $keepColors = [];
        $cIds = (array)($_POST['color_id'] ?? []); $cNames = (array)($_POST['color_name'] ?? []); $cHex = (array)($_POST['color_hex'] ?? []);
        $seen = [];
        foreach ($cNames as $i => $cn) {
            $cn = mb_substr(trim((string)$cn), 0, 50); if ($cn === '' || isset($seen[mb_strtolower($cn)])) continue;
            $seen[mb_strtolower($cn)] = 1;
            $hex = preg_match('/^#[0-9a-fA-F]{6}$/', (string)($cHex[$i] ?? '')) ? strtoupper($cHex[$i]) : '#000000';
            $cid = (int)($cIds[$i] ?? 0);
            if ($cid && q_val('SELECT id FROM product_colors WHERE id = ? AND product_id = ?', [$cid, $id])) { q('UPDATE product_colors SET name = ?, hex = ?, sort_order = ? WHERE id = ?', ['__tmp' . $cid, $hex, $i, $cid]); $keepColors[$cid] = $cn; }
            else { q('INSERT INTO product_colors (product_id, name, hex, sort_order) VALUES (?,?,?,?)', [$id, '__new' . $i . bin2hex(random_bytes(3)), $hex, $i]); $keepColors[(int)$pdo->lastInsertId()] = $cn; }
        }
        q('DELETE FROM product_colors WHERE product_id = ?' . ($keepColors ? ' AND id NOT IN (' . in_placeholders(array_keys($keepColors)) . ')' : ''), array_merge([$id], array_keys($keepColors)));
        foreach ($keepColors as $cid => $cn) q('UPDATE product_colors SET name = ? WHERE id = ?', [$cn, $cid]);
        // variants + stock
        $before = array_map('intval', q('SELECT id FROM product_variants WHERE product_id = ?', [$id])->fetchAll(PDO::FETCH_COLUMN));
        sync_variants($id, $adminId);
        $default = post('default_stock') !== '' ? max(0, (int)post('default_stock')) : 0;
        foreach (q_all('SELECT id FROM product_variants WHERE product_id = ?', [$id]) as $v) {
            $vid = (int)$v['id'];
            if (isset($_POST['stock'][$vid]) && $_POST['stock'][$vid] !== '' && in_array($vid, $before, true)) variant_set_stock($vid, max(0, (int)$_POST['stock'][$vid]), $adminId, 'Product editor');
            elseif (!in_array($vid, $before, true) && $default > 0) variant_set_stock($vid, $default, $adminId, 'Initial stock');
            if (in_array($vid, $before, true)) q('UPDATE product_variants SET is_active = ? WHERE id = ?', [empty($_POST['variant_off'][$vid]) ? 1 : 0, $vid]);
        }
        // existing images: alt, order, colour, delete
        $toDelete = [];
        foreach (q_all('SELECT * FROM product_images WHERE product_id = ?', [$id]) as $img) {
            $iid = (int)$img['id'];
            if (!empty($_POST['img_delete'][$iid])) { q('DELETE FROM product_images WHERE id = ?', [$iid]); $toDelete[] = $img['path']; continue; }
            $col = (int)($_POST['img_color'][$iid] ?? 0);
            q('UPDATE product_images SET alt = ?, sort_order = ?, color_id = ?, is_primary = 0 WHERE id = ?', [mb_substr((string)($_POST['img_alt'][$iid] ?? ''), 0, 200) ?: null, (int)($_POST['img_sort'][$iid] ?? 0), isset($keepColors[$col]) ? $col : null, $iid]);
        }
        $maxSort = (int)q_val('SELECT COALESCE(MAX(sort_order), 0) FROM product_images WHERE product_id = ?', [$id]);
        $newIds = [];
        foreach ($uploaded as $k => $path) { q('INSERT INTO product_images (product_id, path, alt, sort_order) VALUES (?,?,?,?)', [$id, $path, $name, $maxSort + $k + 1]); $newIds[] = (int)$pdo->lastInsertId(); }
        $primary = post('img_primary');
        $pid = 0;
        if (preg_match('/^new(\d+)$/', $primary, $m) && isset($newIds[(int)$m[1]])) $pid = $newIds[(int)$m[1]];
        elseif (ctype_digit($primary)) $pid = (int)q_val('SELECT id FROM product_images WHERE id = ? AND product_id = ?', [(int)$primary, $id]);
        if (!$pid) $pid = (int)q_val('SELECT id FROM product_images WHERE product_id = ? ORDER BY sort_order, id LIMIT 1', [$id]);
        if ($pid) q('UPDATE product_images SET is_primary = 1 WHERE id = ?', [$pid]);
        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        foreach ($uploaded as $u) delete_upload($u);
        throw $e;
    }
    foreach ($toDelete as $path) if (!q_val('SELECT id FROM product_images WHERE path = ?', [$path])) delete_upload($path);
    return $id;
}
function product_delete($id) {
    $paths = q('SELECT path FROM product_images WHERE product_id = ?', [$id])->fetchAll(PDO::FETCH_COLUMN);
    q('DELETE FROM products WHERE id = ?', [$id]);
    foreach ($paths as $p) if (!q_val('SELECT id FROM product_images WHERE path = ?', [$p])) delete_upload($p);
}
function product_duplicate($id) {
    $p = q_one('SELECT * FROM products WHERE id = ?', [$id]);
    if (!$p) throw new RuntimeException('Product not found.');
    $pdo = db(); $pdo->beginTransaction();
    try {
        $sku = $p['sku'] . '-C'; $n = 2; while (q_val('SELECT id FROM products WHERE sku = ?', [$sku])) $sku = $p['sku'] . '-C' . $n++;
        q('INSERT INTO products (name, slug, sku, gender, short_description, description, fabric, care, fit, specifications, price, sale_price, is_published, is_featured, is_new, is_bestseller, meta_title, meta_description, meta_keywords, tags, attributes, price_confirmed, inventory_confirmed)
           SELECT ?, ?, ?, gender, short_description, description, fabric, care, fit, specifications, price, sale_price, 0, is_featured, is_new, 0, meta_title, meta_description, meta_keywords, tags, attributes, price_confirmed, 0 FROM products WHERE id = ?',
          [$p['name'] . ' (copy)', unique_slug('products', $p['name'] . ' copy'), $sku, $id]);
        $nid = (int)$pdo->lastInsertId();
        q('INSERT INTO product_categories (product_id, category_id) SELECT ?, category_id FROM product_categories WHERE product_id = ?', [$nid, $id]);
        q('INSERT INTO product_sizes (product_id, name, sort_order) SELECT ?, name, sort_order FROM product_sizes WHERE product_id = ?', [$nid, $id]);
        $colorMap = [];
        foreach (q_all('SELECT * FROM product_colors WHERE product_id = ?', [$id]) as $c) { q('INSERT INTO product_colors (product_id, name, hex, sort_order) VALUES (?,?,?,?)', [$nid, $c['name'], $c['hex'], $c['sort_order']]); $colorMap[$c['id']] = (int)$pdo->lastInsertId(); }
        foreach (q_all('SELECT * FROM product_images WHERE product_id = ?', [$id]) as $i) q('INSERT INTO product_images (product_id, path, alt, color_id, is_primary, sort_order) VALUES (?,?,?,?,?,?)', [$nid, $i['path'], $i['alt'], $i['color_id'] ? ($colorMap[$i['color_id']] ?? null) : null, $i['is_primary'], $i['sort_order']]);
        sync_variants($nid);
        $pdo->commit();
        return $nid;
    } catch (Throwable $e) { if ($pdo->inTransaction()) $pdo->rollBack(); throw $e; }
}

// =====================================================================
//  Layout
// =====================================================================
function admin_icon($n) {
    $p = ['dashboard' => '<path d="M4 13h7V4H4zM13 20h7v-9h-7zM13 4v5h7V4zM4 20h7v-5H4z"/>', 'orders' => '<path d="M6 4h12l1 4H5z"/><path d="M5 8h14v12H5z"/><path d="M9 12h6"/>',
          'products' => '<path d="M8 3L4 6v3l3 1v11h10V10l3-1V6l-4-3c0 2-2 3-4 3S8 5 8 3z"/>', 'categories' => '<path d="M4 4h7v7H4zM13 4h7v7h-7zM4 13h7v7H4zM13 13h7v7h-7z"/>',
          'inventory' => '<path d="M3 7l9-4 9 4-9 4z"/><path d="M3 7v10l9 4 9-4V7M12 11v10"/>', 'customers' => '<circle cx="9" cy="8" r="3.5"/><path d="M2.5 20c.8-3.5 3.3-5.5 6.5-5.5s5.7 2 6.5 5.5"/><circle cx="17" cy="9" r="2.5"/><path d="M16 14.5c2.6 0 4.7 1.6 5.5 4.5"/>',
          'coupons' => '<path d="M3 8a2 2 0 0 0 0 4v4h18v-4a2 2 0 0 1 0-4V4H3z" transform="translate(0 2)"/><path d="M14 6v12" stroke-dasharray="2 2"/>', 'reviews' => '<path d="M12 3.5l2.6 5.4 5.9.8-4.3 4.1 1 5.8L12 16.9l-5.2 2.7 1-5.8L3.5 9.7l5.9-.8z"/>',
          'content' => '<rect x="3" y="4" width="18" height="16" rx="1"/><path d="M3 15l5-5 4 4 3-3 6 6"/><circle cx="15.5" cy="8.5" r="1.5"/>', 'live' => '<path d="M4 20l4-1L19 8l-3-3L5 16z"/><path d="M14 7l3 3"/>',
          'settings' => '<circle cx="12" cy="12" r="3"/><path d="M12 2v3M12 19v3M4.2 4.2l2.1 2.1M17.7 17.7l2.1 2.1M2 12h3M19 12h3M4.2 19.8l2.1-2.1M17.7 6.3l2.1-2.1"/>', 'store' => '<path d="M4 9l1.5-5h13L20 9"/><path d="M4 9h16v11H4z"/><path d="M9 20v-6h6v6"/>',
          'menu' => '<path d="M4 7h16M4 12h16M4 17h16"/>', 'plus' => '<circle cx="12" cy="12" r="8.5"/><path d="M12 8v8M8 12h8"/>', 'ai' => '<path d="M12 3l1.8 5.2L19 10l-5.2 1.8L12 17l-1.8-5.2L5 10l5.2-1.8z"/>', 'logout' => '<path d="M15 4h4v16h-4M10 8l-4 4 4 4M6 12h10"/>', 'search' => '<circle cx="11" cy="11" r="6.5"/><path d="M20 20l-4.2-4.2"/>'];
    return '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' . ($p[$n] ?? '') . '</svg>';
}
function admin_shell_start($title, $bare = false) {
    global $admin, $page, $isOwner;
    $pending = !$bare ? (int)q_val("SELECT COUNT(*) FROM orders WHERE status = 'pending'") : 0;
    $pendingReviews = !$bare && $isOwner ? (int)q_val('SELECT COUNT(*) FROM reviews WHERE is_approved = 0') : 0;
    ?><!doctype html>
<html lang="en">
<head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><meta name="robots" content="noindex,nofollow">
<meta name="csrf-token" content="<?= e(csrf_token()) ?>">
<title><?= e($title) ?> · <?= e(setting('store_name')) ?> Admin</title>
<link rel="icon" href="data:image/svg+xml,<?= rawurlencode('<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 64 64"><rect width="64" height="64" rx="12" fill="#191919"/><text x="32" y="44" font-family="Georgia,serif" font-size="34" text-anchor="middle" fill="#F7F5F0">Z</text></svg>') ?>">
<link rel="stylesheet" href="<?= e(asset('assets/css/admin.css')) ?>?v=<?= CS_VERSION ?>">
</head>
<body class="<?= $bare ? 'bare' : '' ?>">
<?php if ($bare): ?><main class="auth-wrap"><?php foreach (flashes() as $f) echo '<div class="alert alert-' . e($f['type']) . '">' . e($f['msg']) . '</div>'; return; endif;
    $nav = [['dashboard', 'Home', 'dashboard'], ['orders', 'Orders', 'orders', $pending], ['products', 'Products', 'products'], ['product_new', 'Add product', 'plus'], ['categories', 'Categories', 'categories'], ['inventory', 'Inventory', 'inventory'],
            ['customers', 'Customers', 'customers'], ['coupons', 'Discounts', 'coupons'], ['reviews', 'Reviews', 'reviews', $pendingReviews], ['content', 'Store content', 'content'], ['settings', 'Settings', 'settings']];
    $active = ['order' => 'orders', 'product' => 'products', 'product_new' => 'product_new', 'customer' => 'customers', 'account' => 'settings'][$page] ?? $page; ?>
<div class="app">
  <aside class="side" id="side">
    <div class="side-brand"><span class="mark"><?= e(mb_substr(setting('store_name'), 0, 1)) ?></span><span><?= e(setting('store_name')) ?></span></div>
    <nav class="side-nav">
      <?php foreach ($nav as $n): if (!$isOwner && !in_array($n[0], ['dashboard', 'orders', 'customers', 'inventory'], true)) continue; ?>
      <a href="<?= e(admin_url(['p' => $n[0]])) ?>" class="<?= $active === $n[0] ? 'on' : '' ?>"><?= admin_icon($n[2]) ?><span><?= e($n[1]) ?></span><?php if (!empty($n[3])): ?><b class="count"><?= (int)$n[3] ?></b><?php endif; ?></a>
      <?php endforeach; ?>
      <?php if ($isOwner): ?><div class="side-label">Sales channel</div><a href="live-edit.php"><?= admin_icon('live') ?><span>Live editor</span></a><?php endif; ?>
      <a href="<?= e(route('home')) ?>" target="_blank" rel="noopener"><?= admin_icon('store') ?><span>View store</span></a>
    </nav>
    <div class="side-foot">
      <a href="<?= e(admin_url(['p' => 'account'])) ?>" class="me"><span class="avatar"><?= e(mb_strtoupper(mb_substr($admin['name'], 0, 1))) ?></span><span><strong><?= e($admin['name']) ?></strong><span class="role-badge"><?= $isOwner ? 'Main Admin' : 'Staff' ?></span></span></a>
      <form method="post"><?= csrf_field() ?><input type="hidden" name="do" value="logout"><button class="icon-btn" title="Sign out" aria-label="Sign out"><?= admin_icon('logout') ?></button></form>
    </div>
  </aside>
  <div class="side-scrim" data-side-close></div>
  <div class="main">
    <header class="topbar">
      <button class="icon-btn menu-btn" data-side-open aria-label="Open menu"><?= admin_icon('menu') ?></button>
      <form class="top-search" action="admin.php" method="get"><input type="hidden" name="p" value="orders"><?= admin_icon('search') ?><input name="q" placeholder="Search orders by number, name or phone" aria-label="Search orders"></form>
      <?php if ($isOwner): ?><button type="button" class="btn btn-ai cp-toggle" data-cp-open aria-controls="claudePanel"><span aria-hidden="true">✦</span> Claude</button><?php endif; ?>
    </header>
    <div class="content">
      <?php foreach (flashes() as $f) echo '<div class="alert alert-' . e($f['type']) . '" role="status">' . e($f['msg']) . '</div>'; ?>
<?php }
function admin_shell_end($bare = false) {
    global $page, $isOwner;
    if ($bare) { echo '</main></body></html>'; return; }
    $ctx = ''; $label = '';
    if ($page === 'product' && (int)get('id')) { $ctx = 'product:' . (int)get('id'); $label = 'Product #' . (int)get('id'); }
    elseif ($page === 'order' && (int)get('id')) { $on = (string)q_val('SELECT order_number FROM orders WHERE id = ?', [(int)get('id')]); $ctx = 'order:' . $on; $label = 'Order ' . $on; }
    else { $ctx = 'page:' . $page; $label = ucfirst(str_replace('_', ' ', $page)); } ?>
    </div>
  </div>
</div>
<?php if ($isOwner): echo cp_panel_html($ctx, $label); ?><script src="<?= e(asset('assets/js/claude-panel.js')) ?>?v=<?= CS_VERSION ?>" defer></script><?php endif; ?>
<script src="<?= e(asset('assets/js/admin.js')) ?>?v=<?= CS_VERSION ?>"></script>
</body></html>
<?php }
function status_badge($s) { return '<span class="badge st-' . e($s) . '">' . e(ORDER_STATUSES[$s] ?? $s) . '</span>'; }
function thumb($path, $size = 44) { return $path ? '<img class="thumb" src="' . e(img_url($path, 'sm')) . '" alt="" width="' . $size . '" height="' . round($size * 4 / 3) . '" loading="lazy">' : '<span class="thumb thumb-empty" style="width:' . $size . 'px;height:' . round($size * 4 / 3) . 'px"></span>'; }
function del_form($do, $id, $label = 'Delete', $confirm = 'Delete this item? This cannot be undone.', $class = 'btn btn-danger-ghost btn-sm') {
    return '<form method="post" class="inline" data-confirm="' . e($confirm) . '">' . csrf_field() . '<input type="hidden" name="do" value="' . e($do) . '"><input type="hidden" name="id" value="' . (int)$id . '"><button class="' . e($class) . '">' . e($label) . '</button></form>';
}
function pager($total, $per, $cur, array $params) {
    $pages = (int)ceil($total / $per);
    if ($pages <= 1) return '';
    $h = '<nav class="pager"><span class="muted">' . (($cur - 1) * $per + 1) . '–' . min($total, $cur * $per) . ' of ' . $total . '</span>';
    if ($cur > 1) $h .= '<a class="btn btn-sm" href="' . e(admin_url($params + ['pg' => $cur - 1])) . '">← Prev</a>';
    if ($cur < $pages) $h .= '<a class="btn btn-sm" href="' . e(admin_url($params + ['pg' => $cur + 1])) . '">Next →</a>';
    return $h . '</nav>';
}

// =====================================================================
//  Pages
// =====================================================================
switch ($page) {

// ---------------------------------------------------------------- dashboard
case 'dashboard':
    $valid = "status NOT IN ('cancelled','returned')";
    $k = q_one("SELECT COALESCE(SUM(CASE WHEN $valid THEN total END),0) AS sales, COUNT(*) AS orders, SUM(status='pending') AS pending, SUM(status='delivered') AS delivered,
                COALESCE(SUM(CASE WHEN $valid AND created_at >= DATE_SUB(CURDATE(), INTERVAL 29 DAY) THEN total END),0) AS sales30,
                SUM(created_at >= DATE_SUB(CURDATE(), INTERVAL 29 DAY)) AS orders30 FROM orders");
    $products = (int)q_val('SELECT COUNT(*) FROM products');
    $published = (int)q_val('SELECT COUNT(*) FROM products WHERE is_published = 1');
    $customers = (int)q_val('SELECT COUNT(*) FROM customers');
    $low = (int)q_val('SELECT COUNT(*) FROM product_variants v JOIN products p ON p.id = v.product_id WHERE v.is_active = 1 AND v.stock <= v.low_stock_threshold');
    $series = [];
    for ($i = 29; $i >= 0; $i--) $series[date('Y-m-d', strtotime("-$i day"))] = ['total' => 0, 'n' => 0];
    foreach (q_all("SELECT DATE(created_at) d, SUM(total) t, COUNT(*) n FROM orders WHERE $valid AND created_at >= DATE_SUB(CURDATE(), INTERVAL 29 DAY) GROUP BY DATE(created_at)") as $r) if (isset($series[$r['d']])) $series[$r['d']] = ['total' => (float)$r['t'], 'n' => (int)$r['n']];
    $recent = q_all('SELECT * FROM orders ORDER BY created_at DESC LIMIT 8');
    $best = q_all("SELECT oi.product_id, oi.product_name, SUM(oi.quantity) qty, SUM(oi.line_total) revenue, (SELECT path FROM product_images WHERE product_id = oi.product_id ORDER BY is_primary DESC, sort_order LIMIT 1) img
                   FROM order_items oi JOIN orders o ON o.id = oi.order_id WHERE o.$valid GROUP BY oi.product_id, oi.product_name ORDER BY qty DESC LIMIT 5");
    $lowList = q_all('SELECT v.id, v.sku, v.stock, p.id pid, p.name, s.name size, c.name color FROM product_variants v JOIN products p ON p.id = v.product_id LEFT JOIN product_sizes s ON s.id = v.size_id LEFT JOIN product_colors c ON c.id = v.color_id
                      WHERE v.is_active = 1 AND v.stock <= v.low_stock_threshold ORDER BY v.stock, p.name LIMIT 6');
    admin_shell_start('Home'); ?>
    <div class="page-head"><div><h1><span data-greet>Welcome back</span>, <?= e(strtok($admin['name'], ' ')) ?></h1><script>(function(){var h=new Date().getHours(),g=document.querySelector('[data-greet]');if(g)g.textContent=h>=5&&h<12?'Good morning':(h>=12&&h<17?'Good afternoon':'Good evening');})();</script><p class="muted">Here's how <?= e(setting('store_name')) ?> is doing.</p></div>
      <?php if ($isOwner): ?><div class="head-actions"><a class="btn" href="live-edit.php">Customize store</a><a class="btn btn-primary" href="<?= e(admin_url(['p' => 'product'])) ?>">Add product</a></div><?php endif; ?></div>
    <div class="kpis">
      <div class="kpi"><span>Total sales</span><strong><?= money($k['sales']) ?></strong><small><?= money($k['sales30']) ?> in the last 30 days</small></div>
      <div class="kpi"><span>Orders</span><strong><?= (int)$k['orders'] ?></strong><small><?= (int)$k['orders30'] ?> in the last 30 days</small></div>
      <a class="kpi kpi-link" href="<?= e(admin_url(['p' => 'orders', 'status' => 'pending'])) ?>"><span>Pending orders</span><strong><?= (int)$k['pending'] ?></strong><small>Need confirmation</small></a>
      <div class="kpi"><span>Completed orders</span><strong><?= (int)$k['delivered'] ?></strong><small>Delivered</small></div>
      <div class="kpi"><span>Products</span><strong><?= $products ?></strong><small><?= $published ?> published</small></div>
      <div class="kpi"><span>Customers</span><strong><?= $customers ?></strong><small>All time</small></div>
      <a class="kpi kpi-link<?= $low ? ' kpi-warn' : '' ?>" href="<?= e(admin_url(['p' => 'inventory', 'low' => 1])) ?>"><span>Low stock</span><strong><?= $low ?></strong><small>Variants at or below threshold</small></a>
    </div>
    <div class="cols-2-1">
      <section class="card">
        <div class="card-head"><h2>Sales · last 30 days</h2><span class="muted small">Excludes cancelled &amp; returned</span></div>
        <?php $max = max(1, max(array_column($series, 'total'))); $niceMax = (function ($m) { $p = pow(10, floor(log10($m))); foreach ([1, 2, 2.5, 5, 10] as $s) if ($s * $p >= $m) return $s * $p; return 10 * $p; })($max);
              $W = 720; $H = 220; $padL = 56; $padB = 26; $padT = 10; $bw = ($W - $padL) / 30; ?>
        <?php if ($max <= 1): ?><p class="empty">No sales in the last 30 days yet. Your daily sales chart will appear here.</p><?php else: ?>
        <div class="chart" data-chart>
          <svg viewBox="0 0 <?= $W ?> <?= $H ?>" role="img" aria-label="Daily sales for the last 30 days, maximum <?= e(money($max)) ?>" >
            <?php for ($g = 0; $g <= 4; $g++): $y = $padT + ($H - $padT - $padB) * (1 - $g / 4); ?>
              <line x1="<?= $padL ?>" x2="<?= $W ?>" y1="<?= $y ?>" y2="<?= $y ?>" class="grid-line"/>
              <text x="<?= $padL - 8 ?>" y="<?= $y + 4 ?>" class="axis" text-anchor="end"><?= $niceMax * $g / 4 >= 1000 ? number_format($niceMax * $g / 4 / 1000, $niceMax / 4 < 1000 ? 1 : 0) . 'k' : (int)($niceMax * $g / 4) ?></text>
            <?php endfor; $i = 0; foreach ($series as $d => $v): $h = ($H - $padT - $padB) * $v['total'] / $niceMax; $x = $padL + $i * $bw + 2; $w = max(2, $bw - 4); $y = $H - $padB - $h; ?>
              <g class="bar" data-tip="<?= e(date('D d M', strtotime($d)) . ' · ' . money($v['total']) . ' · ' . $v['n'] . ' order' . ($v['n'] == 1 ? '' : 's')) ?>">
                <rect class="hit" x="<?= $padL + $i * $bw ?>" y="<?= $padT ?>" width="<?= $bw ?>" height="<?= $H - $padT - $padB ?>"/>
                <?php if ($h > 0): ?><path d="M<?= $x ?> <?= $H - $padB ?>V<?= $y + min(4, $h) ?>q0 -<?= min(4, $h) ?> <?= min(4, $w / 2) ?> -<?= min(4, $h) ?>H<?= $x + $w - min(4, $w / 2) ?>q<?= min(4, $w / 2) ?> 0 <?= min(4, $w / 2) ?> <?= min(4, $h) ?>V<?= $H - $padB ?>z" class="bar-fill"/><?php endif; ?>
              </g>
              <?php if (($i % 7 === 0 && $i <= 25) || $i === 29): ?><text x="<?= $padL + $i * $bw + $bw / 2 ?>" y="<?= $H - 8 ?>" class="axis" text-anchor="middle"><?= e(date('d M', strtotime($d))) ?></text><?php endif; ?>
            <?php $i++; endforeach; ?>
            <line x1="<?= $padL ?>" x2="<?= $W ?>" y1="<?= $H - $padB ?>" y2="<?= $H - $padB ?>" class="base-line"/>
          </svg>
          <div class="chart-tip" role="status"></div>
        </div>
        <details class="chart-table"><summary>View as table</summary><div class="table-wrap"><table class="tbl"><thead><tr><th>Date</th><th class="r">Orders</th><th class="r">Sales</th></tr></thead><tbody>
          <?php foreach (array_reverse($series, true) as $d => $v): if (!$v['n']) continue; ?><tr><td><?= e(date('D d M Y', strtotime($d))) ?></td><td class="r"><?= $v['n'] ?></td><td class="r"><?= money($v['total']) ?></td></tr><?php endforeach; ?>
        </tbody></table></div></details>
        <?php endif; ?>
      </section>
      <section class="card">
        <div class="card-head"><h2>Best sellers</h2></div>
        <?php if (!$best): ?><p class="empty">No sales yet. Best sellers appear after your first orders.</p><?php else: ?>
        <ul class="rank"><?php foreach ($best as $b): ?><li><?= thumb($b['img'], 36) ?><span class="grow"><?= $b['product_id'] ? '<a href="' . e(admin_url(['p' => 'product', 'id' => $b['product_id']])) . '">' . e($b['product_name']) . '</a>' : e($b['product_name']) ?><small class="muted"><?= (int)$b['qty'] ?> sold</small></span><strong><?= money($b['revenue']) ?></strong></li><?php endforeach; ?></ul>
        <?php endif; ?>
      </section>
    </div>
    <div class="cols-2-1">
      <section class="card">
        <div class="card-head"><h2>Recent orders</h2><a href="<?= e(admin_url(['p' => 'orders'])) ?>">View all</a></div>
        <?php if (!$recent): ?><p class="empty">No orders yet. Share your store link to get the first one.</p><?php else: ?>
        <div class="table-wrap"><table class="tbl tbl-click">
          <thead><tr><th>Order</th><th>Date</th><th>Customer</th><th>Status</th><th class="r">Total</th></tr></thead>
          <tbody><?php foreach ($recent as $o): ?><tr data-href="<?= e(admin_url(['p' => 'order', 'id' => $o['id']])) ?>"><td><a href="<?= e(admin_url(['p' => 'order', 'id' => $o['id']])) ?>"><strong><?= e($o['order_number']) ?></strong></a></td><td class="muted"><?= e(time_ago($o['created_at'])) ?></td><td><?= e($o['customer_name']) ?><small class="muted block"><?= e($o['city']) ?></small></td><td><?= status_badge($o['status']) ?></td><td class="r"><?= money($o['total']) ?></td></tr><?php endforeach; ?></tbody>
        </table></div>
        <?php endif; ?>
      </section>
      <section class="card">
        <div class="card-head"><h2>Low stock</h2><a href="<?= e(admin_url(['p' => 'inventory', 'low' => 1])) ?>">Manage</a></div>
        <?php if (!$lowList): ?><p class="empty">All variants are above their low-stock threshold.</p><?php else: ?>
        <ul class="rank"><?php foreach ($lowList as $l): ?><li><span class="grow"><a href="<?= e(admin_url(['p' => 'product', 'id' => $l['pid']])) ?>#stock"><?= e($l['name']) ?></a><small class="muted"><?= e(trim($l['color'] . ' / ' . $l['size'], ' /') ?: $l['sku']) ?></small></span><span class="badge <?= $l['stock'] <= 0 ? 'st-cancelled' : 'st-pending' ?>"><?= $l['stock'] <= 0 ? 'Out of stock' : (int)$l['stock'] . ' left' ?></span></li><?php endforeach; ?></ul>
        <?php endif; ?>
      </section>
    </div>
    <?php admin_shell_end(); break;

// ---------------------------------------------------------------- orders
case 'orders':
    [$where, $params] = orders_filter_sql();
    $per = 25; $pg = max(1, (int)get('pg', '1'));
    $total = (int)q_val("SELECT COUNT(*) FROM orders o $where", $params);
    $rows = q_all("SELECT o.*, (SELECT SUM(quantity) FROM order_items WHERE order_id = o.id) AS qty FROM orders o $where ORDER BY o.created_at DESC LIMIT $per OFFSET " . (($pg - 1) * $per), $params);
    $counts = []; foreach (q_all('SELECT status, COUNT(*) n FROM orders GROUP BY status') as $r) $counts[$r['status']] = (int)$r['n'];
    $filters = array_filter(['p' => 'orders', 'status' => get('status'), 'q' => get('q'), 'from' => get('from'), 'to' => get('to')]);
    admin_shell_start('Orders'); ?>
    <div class="page-head"><h1>Orders</h1><div class="head-actions"><a class="btn" href="<?= e(admin_url(array_merge($filters, ['p' => 'export_orders']))) ?>">Export CSV</a></div></div>
    <div class="card card-flush">
      <nav class="tabs">
        <a href="<?= e(admin_url(['p' => 'orders'])) ?>" class="<?= get('status') === '' ? 'on' : '' ?>">All <span><?= array_sum($counts) ?></span></a>
        <?php foreach (ORDER_STATUSES as $k => $l): ?><a href="<?= e(admin_url(['p' => 'orders', 'status' => $k])) ?>" class="<?= get('status') === $k ? 'on' : '' ?>"><?= e($l) ?> <span><?= $counts[$k] ?? 0 ?></span></a><?php endforeach; ?>
      </nav>
      <form class="filterbar" method="get">
        <input type="hidden" name="p" value="orders"><?php if (get('status')): ?><input type="hidden" name="status" value="<?= e(get('status')) ?>"><?php endif; ?>
        <input name="q" value="<?= e(get('q')) ?>" placeholder="Search number, name, phone, email, city" class="grow">
        <label class="inline-fld">From <input type="date" name="from" value="<?= e(get('from')) ?>"></label>
        <label class="inline-fld">To <input type="date" name="to" value="<?= e(get('to')) ?>"></label>
        <button class="btn">Filter</button><?php if (get('q') || get('from') || get('to')): ?><a class="btn btn-ghost" href="<?= e(admin_url(['p' => 'orders', 'status' => get('status')])) ?>">Clear</a><?php endif; ?>
      </form>
      <?php if (!$rows): ?><p class="empty">No orders match these filters.</p><?php else: ?>
      <div class="table-wrap"><table class="tbl tbl-click">
        <thead><tr><th>Order</th><th>Date</th><th>Customer</th><th>City</th><th>Payment</th><th>Status</th><th class="r">Items</th><th class="r">Total</th></tr></thead>
        <tbody><?php foreach ($rows as $o): ?>
          <tr data-href="<?= e(admin_url(['p' => 'order', 'id' => $o['id']])) ?>">
            <td><a href="<?= e(admin_url(['p' => 'order', 'id' => $o['id']])) ?>"><strong><?= e($o['order_number']) ?></strong></a></td>
            <td class="nowrap"><?= e(date('d M Y, H:i', strtotime($o['created_at']))) ?></td>
            <td><?= e($o['customer_name']) ?><small class="muted block"><?= e($o['phone']) ?></small></td>
            <td><?= e($o['city']) ?></td>
            <td><?= $o['payment_method'] === 'cod' ? 'COD' : 'Bank' ?> <span class="badge <?= $o['payment_status'] === 'paid' ? 'st-delivered' : 'st-muted' ?>"><?= e(ucfirst($o['payment_status'])) ?></span></td>
            <td><?= status_badge($o['status']) ?></td>
            <td class="r"><?= (int)$o['qty'] ?></td>
            <td class="r nowrap"><?= money($o['total']) ?></td>
          </tr>
        <?php endforeach; ?></tbody>
      </table></div>
      <?= pager($total, $per, $pg, $filters) ?>
      <?php endif; ?>
    </div>
    <?php admin_shell_end(); break;

case 'order':
    $o = q_one('SELECT * FROM orders WHERE id = ?', [(int)get('id')]);
    if (!$o) { flash('error', 'Order not found.'); redirect(admin_url(['p' => 'orders'])); }
    $items = q_all('SELECT oi.*, p.slug FROM order_items oi LEFT JOIN products p ON p.id = oi.product_id WHERE oi.order_id = ?', [$o['id']]);
    $hist = q_all('SELECT h.*, a.name admin_name FROM order_status_history h LEFT JOIN admins a ON a.id = h.admin_id WHERE h.order_id = ? ORDER BY h.created_at DESC, h.id DESC', [$o['id']]);
    $cust = $o['customer_id'] ? q_one('SELECT c.*, (SELECT COUNT(*) FROM orders WHERE customer_id = c.id) n FROM customers c WHERE c.id = ?', [$o['customer_id']]) : null;
    $wa = preg_replace('/\D/', '', $o['phone']); if (strpos($wa, '0') === 0) $wa = '92' . substr($wa, 1);
    admin_shell_start('Order ' . $o['order_number']); ?>
    <div class="page-head"><div><a class="crumb" href="<?= e(admin_url(['p' => 'orders'])) ?>">← Orders</a><h1><?= e($o['order_number']) ?> <?= status_badge($o['status']) ?></h1><p class="muted"><?= e(date('d M Y \a\t g:i a', strtotime($o['created_at']))) ?> · <?= $o['payment_method'] === 'cod' ? 'Cash on delivery' : 'Bank transfer' ?></p></div>
      <div class="head-actions"><button class="btn" data-print>Print</button><a class="btn" target="_blank" rel="noopener" href="https://wa.me/<?= e($wa) ?>?text=<?= rawurlencode('Assalam o Alaikum ' . $o['customer_name'] . ', this is ' . setting('store_name') . ' about your order ' . $o['order_number'] . '.') ?>">WhatsApp customer</a></div></div>
    <div class="cols-2-1">
      <div class="stack-lg">
        <section class="card">
          <div class="card-head"><h2>Items</h2></div>
          <div class="table-wrap"><table class="tbl">
            <thead><tr><th colspan="2">Product</th><th>Variant</th><th class="r">Price</th><th class="r">Qty</th><th class="r">Total</th></tr></thead>
            <tbody><?php foreach ($items as $it): ?><tr><td class="w-thumb"><?= thumb($it['image'], 40) ?></td><td><?= $it['product_id'] ? '<a href="' . e(admin_url(['p' => 'product', 'id' => $it['product_id']])) . '">' . e($it['product_name']) . '</a>' : e($it['product_name']) . ' <small class="muted">(deleted)</small>' ?><small class="muted block">SKU <?= e($it['sku']) ?></small></td>
              <td><?php if ($it['color_name']): ?><span class="pill">Colour: <?= e($it['color_name']) ?></span><?php endif; ?> <?php if ($it['size_name']): ?><span class="pill">Size: <?= e($it['size_name']) ?></span><?php endif; ?></td>
              <td class="r nowrap"><?= money($it['unit_price']) ?></td><td class="r"><?= (int)$it['quantity'] ?></td><td class="r nowrap"><?= money($it['line_total']) ?></td></tr><?php endforeach; ?></tbody>
          </table></div>
          <dl class="totals">
            <div><dt>Subtotal</dt><dd><?= money($o['subtotal']) ?></dd></div>
            <?php if ($o['discount'] > 0): ?><div><dt>Discount <?= $o['coupon_code'] ? '(' . e($o['coupon_code']) . ')' : '' ?></dt><dd>−<?= money($o['discount']) ?></dd></div><?php endif; ?>
            <div><dt>Delivery</dt><dd><?= $o['shipping_fee'] > 0 ? money($o['shipping_fee']) : 'Free' ?></dd></div>
            <div class="grand"><dt>Total</dt><dd><?= money($o['total']) ?></dd></div>
          </dl>
        </section>
        <section class="card no-print">
          <div class="card-head"><h2>Update status</h2></div>
          <form method="post" class="row-form">
            <?= csrf_field() ?><input type="hidden" name="do" value="order_status"><input type="hidden" name="id" value="<?= (int)$o['id'] ?>">
            <label class="fld"><span>Status</span><select name="status"><?php foreach (ORDER_STATUSES as $k => $l): ?><option value="<?= e($k) ?>"<?= $o['status'] === $k ? ' selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?></select></label>
            <label class="fld grow"><span>Note (optional)</span><input name="note" maxlength="500" placeholder="e.g. Confirmed on call, dispatched via TCS"></label>
            <button class="btn btn-primary">Update</button>
          </form>
          <p class="muted small">Cancelling or marking as returned puts the items back into stock automatically. Re-opening a cancelled order takes the stock again.</p>
        </section>
        <section class="card">
          <div class="card-head"><h2>Timeline</h2></div>
          <ol class="timeline"><?php foreach ($hist as $h): ?><li><span class="dot"></span><div><strong><?= $h['from_status'] ? e(ORDER_STATUSES[$h['from_status']] ?? $h['from_status']) . ' → ' : '' ?><?= e(ORDER_STATUSES[$h['to_status']] ?? $h['to_status']) ?></strong><?php if ($h['note']): ?> — <?= e($h['note']) ?><?php endif; ?><small class="muted block"><?= e(date('d M Y, g:i a', strtotime($h['created_at']))) ?><?= $h['admin_name'] ? ' · ' . e($h['admin_name']) : '' ?></small></div></li><?php endforeach; ?></ol>
        </section>
      </div>
      <div class="stack-lg">
        <section class="card">
          <div class="card-head"><h2>Customer</h2></div>
          <p><strong><?= e($o['customer_name']) ?></strong><?php if ($cust): ?><br><a href="<?= e(admin_url(['p' => 'customer', 'id' => $cust['id']])) ?>"><?= (int)$cust['n'] ?> order<?= $cust['n'] > 1 ? 's' : '' ?></a><?= $cust['password_hash'] ? ' · has account' : ' · guest' ?><?php endif; ?></p>
          <h3 class="sub">Contact</h3><p><a href="tel:<?= e($o['phone']) ?>"><?= e($o['phone']) ?></a><?php if ($o['email']): ?><br><a href="mailto:<?= e($o['email']) ?>"><?= e($o['email']) ?></a><?php endif; ?></p>
          <h3 class="sub">Delivery address</h3><p><?= nl2br(e($o['address'])) ?><br><strong><?= e($o['city']) ?></strong></p>
          <?php if ($o['notes']): ?><h3 class="sub">Customer note</h3><p class="note"><?= nl2br(e($o['notes'])) ?></p><?php endif; ?>
        </section>
        <section class="card no-print">
          <div class="card-head"><h2>Fulfilment &amp; payment</h2></div>
          <form method="post" class="stack">
            <?= csrf_field() ?><input type="hidden" name="do" value="order_meta"><input type="hidden" name="id" value="<?= (int)$o['id'] ?>">
            <label class="fld"><span>Payment status</span><select name="payment_status"><?php foreach (['unpaid' => 'Unpaid', 'paid' => 'Paid', 'refunded' => 'Refunded'] as $k => $l): ?><option value="<?= $k ?>"<?= $o['payment_status'] === $k ? ' selected' : '' ?>><?= $l ?></option><?php endforeach; ?></select></label>
            <label class="fld"><span>Tracking number</span><input name="tracking_number" value="<?= e($o['tracking_number']) ?>" maxlength="80"></label>
            <label class="fld"><span>Internal note</span><textarea name="admin_note" rows="3" maxlength="1000"><?= e($o['admin_note']) ?></textarea></label>
            <button class="btn">Save</button>
          </form>
        </section>
      </div>
    </div>
    <?php admin_shell_end(); break;

// ---------------------------------------------------------------- products
case 'products':
    $w = []; $pr = [];
    if (($s = get('q')) !== '') { $w[] = '(p.name LIKE ? OR p.sku LIKE ?)'; $pr[] = "%$s%"; $pr[] = "%$s%"; }
    if (($c = (int)get('cat')) > 0) { $w[] = 'EXISTS (SELECT 1 FROM product_categories pc WHERE pc.product_id = p.id AND pc.category_id = ?)'; $pr[] = $c; }
    if (get('status') === 'live') $w[] = 'p.is_published = 1'; elseif (get('status') === 'draft') $w[] = 'p.is_published = 0';
    if (get('status') === 'out') $w[] = 'NOT EXISTS (SELECT 1 FROM product_variants v WHERE v.product_id = p.id AND v.is_active = 1 AND v.stock > 0)';
    if (get('status') === 'low') $w[] = 'EXISTS (SELECT 1 FROM product_variants v WHERE v.product_id = p.id AND v.is_active = 1 AND v.stock > 0 AND v.stock <= v.low_stock_threshold)';
    if (get('status') === 'ai') $w[] = "p.ai_fields IS NOT NULL AND p.ai_fields NOT IN ('', '[]')";
    $sortSql = ['newest' => 'p.created_at DESC, p.id DESC', 'oldest' => 'p.created_at ASC, p.id ASC', 'name' => 'p.name ASC', 'price_desc' => 'p.price DESC', 'price_asc' => 'p.price IS NULL, p.price ASC', 'stock' => 'stock ASC'][get('sort', 'newest')] ?? 'p.created_at DESC, p.id DESC';
    $where = $w ? 'WHERE ' . implode(' AND ', $w) : '';
    $per = 30; $pg = max(1, (int)get('pg', '1'));
    $total = (int)q_val("SELECT COUNT(*) FROM products p $where", $pr);
    $rows = q_all("SELECT p.*, (SELECT path FROM product_images WHERE product_id = p.id ORDER BY is_primary DESC, sort_order, id LIMIT 1) img,
                   (SELECT COALESCE(SUM(stock),0) FROM product_variants WHERE product_id = p.id AND is_active = 1) stock,
                   (SELECT COUNT(*) FROM product_variants WHERE product_id = p.id) nvar,
                   (SELECT GROUP_CONCAT(c.name ORDER BY c.sort_order SEPARATOR ', ') FROM categories c JOIN product_categories pc ON pc.category_id = c.id WHERE pc.product_id = p.id) cats
                   FROM products p $where ORDER BY $sortSql LIMIT $per OFFSET " . (($pg - 1) * $per), $pr);
    $cats = q_all('SELECT id, name FROM categories ORDER BY sort_order, name');
    admin_shell_start('Products'); ?>
    <div class="page-head"><div><h1>Products</h1><p class="muted"><?= (int)q_val('SELECT COUNT(*) FROM products') ?> products · <?= (int)q_val('SELECT COUNT(*) FROM products WHERE is_published = 0') ?> drafts</p></div><div class="head-actions"><a class="btn btn-primary" href="<?= e(admin_url(['p' => 'product_new'])) ?>">+ Add New Product</a></div></div>
    <div class="card card-flush">
      <nav class="tabs"><?php foreach (['' => 'All', 'live' => 'Published', 'draft' => 'Drafts', 'ai' => 'AI to review', 'low' => 'Low stock', 'out' => 'Out of stock'] as $k => $l): ?><a href="<?= e(admin_url(array_filter(['p' => 'products', 'status' => $k, 'cat' => get('cat')]))) ?>" class="<?= get('status') === $k ? 'on' : '' ?>"><?= $l ?></a><?php endforeach; ?></nav>
      <form class="filterbar" method="get"><input type="hidden" name="p" value="products"><?php if (get('status')): ?><input type="hidden" name="status" value="<?= e(get('status')) ?>"><?php endif; ?>
        <input name="q" value="<?= e(get('q')) ?>" placeholder="Search by name or SKU" class="grow">
        <select name="sort" data-autosubmit aria-label="Sort"><?php foreach (['newest' => 'Newest first', 'oldest' => 'Oldest first', 'name' => 'Name A–Z', 'price_asc' => 'Price: low to high', 'price_desc' => 'Price: high to low', 'stock' => 'Lowest stock'] as $k => $l): ?><option value="<?= $k ?>"<?= get('sort', 'newest') === $k ? ' selected' : '' ?>><?= $l ?></option><?php endforeach; ?></select>
        <select name="cat" data-autosubmit aria-label="Category"><option value="">All categories</option><?php foreach ($cats as $c): ?><option value="<?= (int)$c['id'] ?>"<?= (int)get('cat') === (int)$c['id'] ? ' selected' : '' ?>><?= e($c['name']) ?></option><?php endforeach; ?></select>
        <button class="btn">Search</button></form>
      <?php if (!$rows): ?><p class="empty">No products found. <a href="<?= e(admin_url(['p' => 'product_new'])) ?>">Add your first product</a>.</p><?php else: ?>
      <div class="table-wrap"><table class="tbl tbl-click">
        <thead><tr><th colspan="2">Product</th><th>Status</th><th>Inventory</th><th>Category</th><th class="r">Price</th><th>Added</th><th class="r">Actions</th></tr></thead>
        <tbody><?php foreach ($rows as $p): ?>
          <tr data-href="<?= e(admin_url(['p' => 'product', 'id' => $p['id']])) ?>">
            <td class="w-thumb"><?= thumb($p['img']) ?></td>
            <td><a href="<?= e(admin_url(['p' => 'product', 'id' => $p['id']])) ?>"><strong><?= e($p['name']) ?></strong></a><small class="muted block">SKU <?= e($p['sku']) ?><?= $p['is_featured'] ? ' · Featured' : '' ?><?= $p['is_new'] ? ' · New' : '' ?><?= $p['is_bestseller'] ? ' · Best seller' : '' ?></small></td>
            <td><span class="badge <?= $p['is_published'] ? 'st-delivered' : 'st-muted' ?>"><?= $p['is_published'] ? 'Published' : 'Draft' ?></span><?php $own = json_decode((string)$p['ai_fields'], true); if ($own): ?><small class="block"><span class="ai-badge">AI · <?= count($own) ?> to review</span></small><?php endif; ?></td>
            <td class="<?= (int)$p['stock'] <= 0 ? 'text-danger' : '' ?>"><?= (int)$p['stock'] ?> in stock<small class="muted block"><?= (int)$p['nvar'] ?> variant<?= $p['nvar'] == 1 ? '' : 's' ?></small></td>
            <td class="muted"><?= e($p['cats'] ?: '—') ?></td>
            <td class="r nowrap"><?php if ($p['price'] === null): ?><span class="muted">Not set</span><?php elseif (on_sale($p)): ?><?= money($p['sale_price']) ?><small class="muted block"><s><?= money($p['price']) ?></s></small><?php else: ?><?= money($p['price']) ?><?php endif; ?><?php if ($p['price'] !== null && !$p['price_confirmed']): ?><small class="block text-warn">unconfirmed</small><?php endif; ?></td>
            <td class="muted nowrap small"><?= e(date('d M Y', strtotime($p['created_at']))) ?></td>
            <td class="r nowrap actions">
              <a class="btn btn-sm btn-ghost" href="<?= e(admin_url(['p' => 'product', 'id' => $p['id']])) ?>">Edit</a>
              <a class="btn btn-sm btn-ghost" href="<?= e(route('product', ['slug' => $p['slug'], 'preview' => 1])) ?>" target="_blank" rel="noopener" title="Preview in store">Preview</a>
              <form method="post" class="inline"><?= csrf_field() ?><input type="hidden" name="do" value="product_toggle"><input type="hidden" name="id" value="<?= (int)$p['id'] ?>"><input type="hidden" name="_back" value="<?= e($_SERVER['REQUEST_URI']) ?>"><button class="btn btn-sm btn-ghost"><?= $p['is_published'] ? 'Unpublish' : 'Publish' ?></button></form>
              <form method="post" class="inline"><?= csrf_field() ?><input type="hidden" name="do" value="product_duplicate"><input type="hidden" name="id" value="<?= (int)$p['id'] ?>"><button class="btn btn-sm btn-ghost">Duplicate</button></form>
              <?= del_form('product_delete', $p['id'], 'Delete', 'Delete "' . $p['name'] . '"? Its images and stock records will be removed. Past orders keep their details.') ?>
            </td>
          </tr>
        <?php endforeach; ?></tbody>
      </table></div>
      <?= pager($total, $per, $pg, array_filter(['p' => 'products', 'q' => get('q'), 'cat' => get('cat'), 'status' => get('status'), 'sort' => get('sort')])) ?>
      <?php endif; ?>
    </div>
    <?php admin_shell_end(); break;

case 'product_new':
    pe_render_new();
    break;

case 'product':
    $id = (int)get('id');
    if (!$id) redirect(admin_url(['p' => 'product_new']));
    $p = pe_product($id);
    if (!$p) { flash('error', 'Product not found.'); redirect(admin_url(['p' => 'products'])); }
    pe_render_editor($p);
    break;

// ---------------------------------------------------------------- categories
case 'categories':
    $rows = q_all('SELECT c.*, p.name parent_name, (SELECT COUNT(*) FROM product_categories WHERE category_id = c.id) n FROM categories c LEFT JOIN categories p ON p.id = c.parent_id ORDER BY c.sort_order, c.name');
    $edit = get('edit') ? q_one('SELECT * FROM categories WHERE id = ?', [(int)get('edit')]) : null;
    $c = $edit ?: ['id' => 0, 'name' => '', 'slug' => '', 'parent_id' => null, 'description' => '', 'image' => '', 'sort_order' => count($rows) + 1, 'is_active' => 1, 'show_on_home' => 1];
    admin_shell_start('Categories'); ?>
    <div class="page-head"><h1>Categories</h1></div>
    <div class="cols-2-1">
      <section class="card card-flush">
        <?php if (!$rows): ?><p class="empty">No categories yet.</p><?php else: ?>
        <div class="table-wrap"><table class="tbl">
          <thead><tr><th colspan="2">Category</th><th>Status</th><th class="r">Products</th><th class="r">Order</th><th class="r"></th></tr></thead>
          <tbody><?php foreach ($rows as $r): ?><tr>
            <td class="w-thumb"><?= thumb($r['image'], 40) ?></td>
            <td><strong><?= e($r['name']) ?></strong><small class="muted block">/<?= e($r['slug']) ?><?= $r['parent_name'] ? ' · in ' . e($r['parent_name']) : '' ?></small></td>
            <td><span class="badge <?= $r['is_active'] ? 'st-delivered' : 'st-muted' ?>"><?= $r['is_active'] ? 'Active' : 'Hidden' ?></span><?= $r['show_on_home'] ? ' <span class="badge st-muted">Home</span>' : '' ?></td>
            <td class="r"><a href="<?= e(admin_url(['p' => 'products', 'cat' => $r['id']])) ?>"><?= (int)$r['n'] ?></a></td>
            <td class="r"><?= (int)$r['sort_order'] ?></td>
            <td class="r nowrap"><a class="btn btn-sm btn-ghost" href="<?= e(admin_url(['p' => 'categories', 'edit' => $r['id']])) ?>">Edit</a><?= del_form('category_delete', $r['id'], 'Delete', 'Delete the "' . $r['name'] . '" category? Products in it are kept.') ?></td>
          </tr><?php endforeach; ?></tbody>
        </table></div>
        <?php endif; ?>
      </section>
      <section class="card">
        <div class="card-head"><h2><?= $edit ? 'Edit category' : 'Add category' ?></h2><?php if ($edit): ?><a href="<?= e(admin_url(['p' => 'categories'])) ?>">Cancel</a><?php endif; ?></div>
        <form method="post" enctype="multipart/form-data" class="stack">
          <?= csrf_field() ?><input type="hidden" name="do" value="category_save"><input type="hidden" name="id" value="<?= (int)$c['id'] ?>">
          <label class="fld"><span>Name</span><input name="name" required maxlength="100" value="<?= e($c['name']) ?>"></label>
          <label class="fld"><span>URL handle</span><input name="slug" value="<?= e($c['slug']) ?>" placeholder="auto"></label>
          <label class="fld"><span>Parent</span><select name="parent_id"><option value="">None (top level)</option><?php foreach ($rows as $r): if ((int)$r['id'] === (int)$c['id']) continue; ?><option value="<?= (int)$r['id'] ?>"<?= (int)$c['parent_id'] === (int)$r['id'] ? ' selected' : '' ?>><?= e($r['name']) ?></option><?php endforeach; ?></select></label>
          <label class="fld"><span>Description</span><textarea name="description" rows="2" maxlength="500"><?= e($c['description']) ?></textarea></label>
          <div class="fld"><span>Image <em>portrait 3:4</em></span><?php if ($c['image']): ?><img src="<?= e(img_url($c['image'], 'sm')) ?>" alt="" class="preview-sm"><?php endif; ?><input type="file" name="image" accept="image/jpeg,image/png,image/webp"></div>
          <label class="fld narrow"><span>Display order</span><input type="number" name="sort_order" value="<?= (int)$c['sort_order'] ?>"></label>
          <label class="check"><input type="checkbox" name="is_active" value="1"<?= $c['is_active'] ? ' checked' : '' ?>> Visible in store</label>
          <label class="check"><input type="checkbox" name="show_on_home" value="1"<?= $c['show_on_home'] ? ' checked' : '' ?>> Show in homepage category showcase</label>
          <button class="btn btn-primary">Save category</button>
        </form>
      </section>
    </div>
    <?php admin_shell_end(); break;

// ---------------------------------------------------------------- inventory
case 'inventory':
    $w = ['1=1']; $pr = [];
    if (get('low')) $w[] = 'v.stock <= v.low_stock_threshold AND v.is_active = 1';
    if (($s = get('q')) !== '') { $w[] = '(p.name LIKE ? OR v.sku LIKE ?)'; $pr[] = "%$s%"; $pr[] = "%$s%"; }
    $per = 60; $pg = max(1, (int)get('pg', '1'));
    $total = (int)q_val('SELECT COUNT(*) FROM product_variants v JOIN products p ON p.id = v.product_id WHERE ' . implode(' AND ', $w), $pr);
    $rows = q_all('SELECT v.*, p.name, p.id pid, s.name size, c.name color, c.hex, (SELECT path FROM product_images WHERE product_id = p.id ORDER BY is_primary DESC, sort_order LIMIT 1) img
                   FROM product_variants v JOIN products p ON p.id = v.product_id LEFT JOIN product_sizes s ON s.id = v.size_id LEFT JOIN product_colors c ON c.id = v.color_id
                   WHERE ' . implode(' AND ', $w) . " ORDER BY p.name, c.sort_order, s.sort_order LIMIT $per OFFSET " . (($pg - 1) * $per), $pr);
    $log = q_all('SELECT i.*, p.name, v.sku FROM inventory i LEFT JOIN products p ON p.id = i.product_id LEFT JOIN product_variants v ON v.id = i.variant_id ORDER BY i.id DESC LIMIT 12');
    admin_shell_start('Inventory'); ?>
    <div class="page-head"><h1>Inventory</h1></div>
    <div class="card card-flush">
      <nav class="tabs"><a href="<?= e(admin_url(['p' => 'inventory'])) ?>" class="<?= get('low') ? '' : 'on' ?>">All variants</a><a href="<?= e(admin_url(['p' => 'inventory', 'low' => 1])) ?>" class="<?= get('low') ? 'on' : '' ?>">Low stock</a></nav>
      <form class="filterbar" method="get"><input type="hidden" name="p" value="inventory"><?php if (get('low')): ?><input type="hidden" name="low" value="1"><?php endif; ?><input name="q" value="<?= e(get('q')) ?>" placeholder="Search product or SKU" class="grow"><button class="btn">Search</button></form>
      <?php if (!$rows): ?><p class="empty"><?= get('low') ? 'No low-stock variants. ' : 'No variants found.' ?></p><?php else: ?>
      <form method="post">
        <?= csrf_field() ?><input type="hidden" name="do" value="inventory_save"><input type="hidden" name="_back" value="<?= e($_SERVER['REQUEST_URI']) ?>">
        <div class="table-wrap"><table class="tbl">
          <thead><tr><th colspan="2">Product</th><th>Variant</th><th>SKU</th><th class="r">Available</th><th class="r">Set stock</th></tr></thead>
          <tbody><?php foreach ($rows as $r): ?><tr class="<?= $r['stock'] <= $r['low_stock_threshold'] ? 'row-warn' : '' ?>">
            <td class="w-thumb"><?= thumb($r['img'], 36) ?></td>
            <td><a href="<?= e(admin_url(['p' => 'product', 'id' => $r['pid']])) ?>#stock"><?= e($r['name']) ?></a><?= $r['is_active'] ? '' : ' <span class="badge st-muted">Paused</span>' ?></td>
            <td><?php if ($r['hex']): ?><i class="sw" style="background:<?= e($r['hex']) ?>"></i><?php endif; ?><?= e(trim($r['color'] . ' / ' . $r['size'], ' /') ?: 'Default') ?></td>
            <td class="muted"><?= e($r['sku']) ?></td>
            <td class="r <?= $r['stock'] <= 0 ? 'text-danger' : '' ?>"><?= (int)$r['stock'] ?></td>
            <td class="r"><input type="number" class="stock-in" name="stock[<?= (int)$r['id'] ?>]" min="0" placeholder="<?= (int)$r['stock'] ?>" aria-label="New stock"></td>
          </tr><?php endforeach; ?></tbody>
        </table></div>
        <div class="card-foot"><?= pager($total, $per, $pg, array_filter(['p' => 'inventory', 'low' => get('low'), 'q' => get('q')])) ?><button class="btn btn-primary">Save stock changes</button></div>
      </form>
      <?php endif; ?>
    </div>
    <section class="card">
      <div class="card-head"><h2>Recent stock movements</h2></div>
      <?php if (!$log): ?><p class="empty">No movements yet.</p><?php else: ?>
      <div class="table-wrap"><table class="tbl tbl-compact"><thead><tr><th>When</th><th>Product</th><th>Reason</th><th class="r">Change</th><th class="r">After</th></tr></thead><tbody>
        <?php foreach ($log as $l): ?><tr><td class="muted nowrap"><?= e(time_ago($l['created_at'])) ?></td><td><?= e($l['name'] ?? '(deleted)') ?> <small class="muted"><?= e($l['sku']) ?></small></td><td><?= e(['initial' => 'Opening stock', 'adjustment' => 'Manual adjustment', 'sale' => 'Sale', 'cancel_restock' => 'Cancelled – restocked', 'return_restock' => 'Returned – restocked'][$l['reason']]) ?><?= $l['order_id'] ? ' · <a href="' . e(admin_url(['p' => 'order', 'id' => $l['order_id']])) . '">order</a>' : '' ?></td><td class="r <?= $l['change_qty'] < 0 ? 'text-danger' : 'text-ok' ?>"><?= $l['change_qty'] > 0 ? '+' : '' ?><?= (int)$l['change_qty'] ?></td><td class="r"><?= (int)$l['stock_after'] ?></td></tr><?php endforeach; ?>
      </tbody></table></div>
      <?php endif; ?>
    </section>
    <?php admin_shell_end(); break;

// ---------------------------------------------------------------- customers
case 'customers':
    $w = ''; $pr = [];
    if (($s = get('q')) !== '') { $w = 'WHERE c.name LIKE ? OR c.email LIKE ? OR c.phone LIKE ?'; $pr = ["%$s%", "%$s%", "%$s%"]; }
    $per = 30; $pg = max(1, (int)get('pg', '1'));
    $total = (int)q_val("SELECT COUNT(*) FROM customers c $w", $pr);
    $rows = q_all("SELECT c.*, COUNT(o.id) n, COALESCE(SUM(CASE WHEN o.status NOT IN ('cancelled','returned') THEN o.total END),0) spent, MAX(o.city) city FROM customers c LEFT JOIN orders o ON o.customer_id = c.id $w GROUP BY c.id ORDER BY COALESCE(c.last_order_at, c.created_at) DESC LIMIT $per OFFSET " . (($pg - 1) * $per), $pr);
    $subs = (int)q_val('SELECT COUNT(*) FROM newsletter_subscribers');
    if (get('export') === 'subscribers' && $isOwner) {
        header('Content-Type: text/csv; charset=utf-8'); header('Content-Disposition: attachment; filename="subscribers-' . date('Y-m-d') . '.csv"');
        $o = fopen('php://output', 'w'); fputcsv($o, ['Email', 'Subscribed']); foreach (q_all('SELECT email, created_at FROM newsletter_subscribers ORDER BY id DESC') as $r) fputcsv($o, [$r['email'], $r['created_at']]); exit;
    }
    admin_shell_start('Customers'); ?>
    <div class="page-head"><h1>Customers</h1><?php if ($isOwner): ?><div class="head-actions"><a class="btn" href="<?= e(admin_url(['p' => 'customers', 'export' => 'subscribers'])) ?>">Export <?= $subs ?> newsletter subscriber<?= $subs === 1 ? '' : 's' ?></a></div><?php endif; ?></div>
    <div class="card card-flush">
      <form class="filterbar" method="get"><input type="hidden" name="p" value="customers"><input name="q" value="<?= e(get('q')) ?>" placeholder="Search name, email or phone" class="grow"><button class="btn">Search</button></form>
      <?php if (!$rows): ?><p class="empty">No customers yet.</p><?php else: ?>
      <div class="table-wrap"><table class="tbl tbl-click"><thead><tr><th>Name</th><th>Contact</th><th>City</th><th>Type</th><th class="r">Orders</th><th class="r">Spent</th></tr></thead><tbody>
        <?php foreach ($rows as $c): ?><tr data-href="<?= e(admin_url(['p' => 'customer', 'id' => $c['id']])) ?>"><td><a href="<?= e(admin_url(['p' => 'customer', 'id' => $c['id']])) ?>"><strong><?= e($c['name']) ?></strong></a></td><td><?= e($c['phone']) ?><small class="muted block"><?= e($c['email'] ?: '—') ?></small></td><td><?= e($c['city'] ?: '—') ?></td><td><span class="badge <?= $c['password_hash'] ? 'st-confirmed' : 'st-muted' ?>"><?= $c['password_hash'] ? 'Account' : 'Guest' ?></span></td><td class="r"><?= (int)$c['n'] ?></td><td class="r nowrap"><?= money($c['spent']) ?></td></tr><?php endforeach; ?>
      </tbody></table></div>
      <?= pager($total, $per, $pg, array_filter(['p' => 'customers', 'q' => get('q')])) ?>
      <?php endif; ?>
    </div>
    <?php admin_shell_end(); break;

case 'customer':
    $c = q_one('SELECT * FROM customers WHERE id = ?', [(int)get('id')]);
    if (!$c) { flash('error', 'Customer not found.'); redirect(admin_url(['p' => 'customers'])); }
    $orders = q_all('SELECT * FROM orders WHERE customer_id = ? ORDER BY created_at DESC', [$c['id']]);
    $addresses = q_all('SELECT * FROM addresses WHERE customer_id = ? ORDER BY is_default DESC, id DESC', [$c['id']]);
    $spent = array_sum(array_map(function ($o) { return in_array($o['status'], ['cancelled', 'returned'], true) ? 0 : (float)$o['total']; }, $orders));
    admin_shell_start($c['name']); ?>
    <div class="page-head"><div><a class="crumb" href="<?= e(admin_url(['p' => 'customers'])) ?>">← Customers</a><h1><?= e($c['name']) ?></h1><p class="muted">Customer since <?= e(date('M Y', strtotime($c['created_at']))) ?> · <?= $c['password_hash'] ? 'Registered account' : 'Guest checkout' ?></p></div></div>
    <div class="cols-2-1">
      <section class="card card-flush">
        <div class="card-head pad"><h2>Orders (<?= count($orders) ?>)</h2><span class="muted">Spent <?= money($spent) ?></span></div>
        <?php if (!$orders): ?><p class="empty">No orders.</p><?php else: ?>
        <div class="table-wrap"><table class="tbl tbl-click"><thead><tr><th>Order</th><th>Date</th><th>Status</th><th class="r">Total</th></tr></thead><tbody>
          <?php foreach ($orders as $o): ?><tr data-href="<?= e(admin_url(['p' => 'order', 'id' => $o['id']])) ?>"><td><a href="<?= e(admin_url(['p' => 'order', 'id' => $o['id']])) ?>"><?= e($o['order_number']) ?></a></td><td><?= e(date('d M Y', strtotime($o['created_at']))) ?></td><td><?= status_badge($o['status']) ?></td><td class="r"><?= money($o['total']) ?></td></tr><?php endforeach; ?>
        </tbody></table></div><?php endif; ?>
      </section>
      <section class="card">
        <div class="card-head"><h2>Contact</h2></div>
        <p><a href="tel:<?= e($c['phone']) ?>"><?= e($c['phone']) ?></a><?php if ($c['email']): ?><br><a href="mailto:<?= e($c['email']) ?>"><?= e($c['email']) ?></a><?php endif; ?></p>
        <?php if ($addresses): ?><h3 class="sub">Saved addresses</h3><?php foreach ($addresses as $a): ?><p><?= e($a['address']) ?><br><?= e($a['city']) ?></p><?php endforeach; ?>
        <?php elseif ($orders): ?><h3 class="sub">Last delivery address</h3><p><?= e($orders[0]['address']) ?><br><?= e($orders[0]['city']) ?></p><?php endif; ?>
      </section>
    </div>
    <?php admin_shell_end(); break;

// ---------------------------------------------------------------- coupons
case 'coupons':
    $rows = q_all('SELECT * FROM coupons ORDER BY is_active DESC, created_at DESC');
    $edit = get('edit') ? q_one('SELECT * FROM coupons WHERE id = ?', [(int)get('edit')]) : null;
    $c = $edit ?: ['id' => 0, 'code' => '', 'type' => 'percent', 'value' => '', 'min_subtotal' => 0, 'max_discount' => null, 'usage_limit' => null, 'starts_at' => null, 'expires_at' => null, 'is_active' => 1];
    admin_shell_start('Discounts'); ?>
    <div class="page-head"><h1>Discount codes</h1></div>
    <div class="cols-2-1">
      <section class="card card-flush">
        <?php if (!$rows): ?><p class="empty">No discount codes yet.</p><?php else: ?>
        <div class="table-wrap"><table class="tbl"><thead><tr><th>Code</th><th>Discount</th><th>Conditions</th><th>Used</th><th>Status</th><th class="r"></th></tr></thead><tbody>
          <?php foreach ($rows as $r): $expired = $r['expires_at'] && strtotime($r['expires_at']) < time(); ?><tr>
            <td><strong class="mono"><?= e($r['code']) ?></strong></td>
            <td><?= $r['type'] === 'percent' ? (float)$r['value'] . '% off' : money($r['value']) . ' off' ?><?= $r['max_discount'] ? '<small class="muted block">max ' . money($r['max_discount']) . '</small>' : '' ?></td>
            <td class="muted small"><?= $r['min_subtotal'] > 0 ? 'Min. ' . money($r['min_subtotal']) : 'No minimum' ?><br><?= $r['expires_at'] ? 'Until ' . e(date('d M Y', strtotime($r['expires_at']))) : 'No expiry' ?></td>
            <td><?= (int)$r['used_count'] ?><?= $r['usage_limit'] ? ' / ' . (int)$r['usage_limit'] : '' ?></td>
            <td><span class="badge <?= $expired ? 'st-cancelled' : ($r['is_active'] ? 'st-delivered' : 'st-muted') ?>"><?= $expired ? 'Expired' : ($r['is_active'] ? 'Active' : 'Disabled') ?></span></td>
            <td class="r nowrap"><a class="btn btn-sm btn-ghost" href="<?= e(admin_url(['p' => 'coupons', 'edit' => $r['id']])) ?>">Edit</a><form method="post" class="inline"><?= csrf_field() ?><input type="hidden" name="do" value="coupon_toggle"><input type="hidden" name="id" value="<?= (int)$r['id'] ?>"><button class="btn btn-sm btn-ghost"><?= $r['is_active'] ? 'Disable' : 'Enable' ?></button></form><?= del_form('coupon_delete', $r['id'], 'Delete', 'Delete code ' . $r['code'] . '?') ?></td>
          </tr><?php endforeach; ?>
        </tbody></table></div><?php endif; ?>
      </section>
      <section class="card">
        <div class="card-head"><h2><?= $edit ? 'Edit code' : 'Create code' ?></h2><?php if ($edit): ?><a href="<?= e(admin_url(['p' => 'coupons'])) ?>">Cancel</a><?php endif; ?></div>
        <form method="post" class="stack">
          <?= csrf_field() ?><input type="hidden" name="do" value="coupon_save"><input type="hidden" name="id" value="<?= (int)$c['id'] ?>">
          <label class="fld"><span>Code</span><input name="code" required maxlength="40" class="mono upper" value="<?= e($c['code']) ?>" placeholder="EID20"></label>
          <div class="grid2">
            <label class="fld"><span>Type</span><select name="type"><option value="percent"<?= $c['type'] === 'percent' ? ' selected' : '' ?>>Percentage</option><option value="fixed"<?= $c['type'] === 'fixed' ? ' selected' : '' ?>>Fixed amount (Rs.)</option></select></label>
            <label class="fld"><span>Value</span><input type="number" name="value" min="1" step="1" required value="<?= e($c['value'] !== '' ? (float)$c['value'] : '') ?>"></label>
            <label class="fld"><span>Minimum subtotal</span><input type="number" name="min_subtotal" min="0" step="1" value="<?= (float)$c['min_subtotal'] ?>"></label>
            <label class="fld"><span>Max discount <em>(optional)</em></span><input type="number" name="max_discount" min="0" step="1" value="<?= $c['max_discount'] !== null ? (float)$c['max_discount'] : '' ?>"></label>
            <label class="fld"><span>Usage limit <em>(optional)</em></span><input type="number" name="usage_limit" min="1" value="<?= $c['usage_limit'] ?? '' ?>"></label>
            <label class="fld"><span>Starts</span><input type="date" name="starts_at" value="<?= $c['starts_at'] ? e(substr($c['starts_at'], 0, 10)) : '' ?>"></label>
            <label class="fld"><span>Expires</span><input type="date" name="expires_at" value="<?= $c['expires_at'] ? e(substr($c['expires_at'], 0, 10)) : '' ?>"></label>
          </div>
          <label class="check"><input type="checkbox" name="is_active" value="1"<?= $c['is_active'] ? ' checked' : '' ?>> Active</label>
          <button class="btn btn-primary">Save code</button>
        </form>
      </section>
    </div>
    <?php admin_shell_end(); break;

// ---------------------------------------------------------------- reviews
case 'reviews':
    $filter = get('f', 'pending');
    $rows = q_all('SELECT r.*, p.name pname, p.slug FROM reviews r JOIN products p ON p.id = r.product_id ' . ($filter === 'pending' ? 'WHERE r.is_approved = 0 ' : ($filter === 'approved' ? 'WHERE r.is_approved = 1 ' : '')) . 'ORDER BY r.created_at DESC LIMIT 100');
    admin_shell_start('Reviews'); ?>
    <div class="page-head"><h1>Reviews</h1></div>
    <div class="card card-flush">
      <nav class="tabs"><?php foreach (['pending' => 'Awaiting approval', 'approved' => 'Published', 'all' => 'All'] as $k => $l): ?><a href="<?= e(admin_url(['p' => 'reviews', 'f' => $k])) ?>" class="<?= $filter === $k ? 'on' : '' ?>"><?= $l ?></a><?php endforeach; ?></nav>
      <?php if (!$rows): ?><p class="empty">Nothing here.</p><?php else: ?>
      <ul class="review-admin"><?php foreach ($rows as $r): ?><li>
        <div class="grow"><p><strong><?= str_repeat('★', (int)$r['rating']) ?><span class="muted"><?= str_repeat('★', 5 - (int)$r['rating']) ?></span></strong> <?= $r['title'] ? '<strong>' . e($r['title']) . '</strong>' : '' ?></p><p><?= nl2br(e($r['body'])) ?></p>
          <p class="muted small"><?= e($r['name']) ?> on <a href="<?= e(route('product', ['slug' => $r['slug']])) ?>" target="_blank" rel="noopener"><?= e($r['pname']) ?></a> · <?= e(time_ago($r['created_at'])) ?></p></div>
        <div class="nowrap"><form method="post" class="inline"><?= csrf_field() ?><input type="hidden" name="do" value="review_approve"><input type="hidden" name="id" value="<?= (int)$r['id'] ?>"><input type="hidden" name="_back" value="<?= e($_SERVER['REQUEST_URI']) ?>"><button class="btn btn-sm <?= $r['is_approved'] ? '' : 'btn-primary' ?>"><?= $r['is_approved'] ? 'Unpublish' : 'Approve' ?></button></form><?= del_form('review_delete', $r['id'], 'Delete', 'Delete this review?') ?></div>
      </li><?php endforeach; ?></ul><?php endif; ?>
    </div>
    <?php admin_shell_end(); break;

// ---------------------------------------------------------------- store content
case 'content':
    $sections = setting_json('home_sections');
    $banners = q_all('SELECT * FROM banners ORDER BY FIELD(placement, "hero", "campaign", "story"), sort_order, id');
    $eb = get('banner') !== '' ? (get('banner') === 'new' ? ['id' => 0, 'placement' => 'hero', 'eyebrow' => '', 'title' => '', 'subtitle' => '', 'image' => '', 'image_mobile' => '', 'cta_text' => '', 'cta_link' => '', 'cta2_text' => '', 'cta2_link' => '', 'focal_point' => 'center', 'is_active' => 1, 'sort_order' => 0] : q_one('SELECT * FROM banners WHERE id = ?', [(int)get('banner')])) : null;
    admin_shell_start('Store content'); ?>
    <div class="page-head"><div><h1>Store content</h1><p class="muted">Edit visually with the <a href="live-edit.php">live editor</a>, or use the forms below.</p></div><div class="head-actions"><a class="btn btn-primary" href="live-edit.php">Open live editor</a></div></div>
    <section class="card" id="banners">
      <div class="card-head"><h2>Hero &amp; campaign banners</h2><a class="btn btn-sm" href="<?= e(admin_url(['p' => 'content', 'banner' => 'new'])) ?>#banners">Add banner</a></div>
      <div class="banner-list"><?php foreach ($banners as $b): ?>
        <div class="banner-item<?= $b['is_active'] ? '' : ' off' ?>"><img src="<?= e(img_url($b['image'], 'sm')) ?>" alt=""><div class="grow"><span class="badge st-muted"><?= e(ucfirst($b['placement'])) ?></span><?= $b['is_active'] ? '' : ' <span class="badge st-cancelled">Hidden</span>' ?><strong class="block"><?= e($b['title']) ?></strong><small class="muted"><?= e(str_limit($b['subtitle'], 90)) ?></small></div>
          <div class="nowrap"><a class="btn btn-sm" href="<?= e(admin_url(['p' => 'content', 'banner' => $b['id']])) ?>#banners">Edit</a><?= del_form('banner_delete', $b['id'], 'Delete', 'Delete this banner?') ?></div></div>
      <?php endforeach; ?></div>
      <?php if ($eb): ?>
      <form method="post" enctype="multipart/form-data" class="stack banner-form">
        <?= csrf_field() ?><input type="hidden" name="do" value="banner_save"><input type="hidden" name="id" value="<?= (int)$eb['id'] ?>">
        <h3 class="sub"><?= $eb['id'] ? 'Edit banner' : 'New banner' ?></h3>
        <div class="grid3">
          <label class="fld"><span>Placement</span><select name="placement"><option value="hero"<?= $eb['placement'] === 'hero' ? ' selected' : '' ?>>Hero (top of homepage)</option><option value="campaign"<?= $eb['placement'] === 'campaign' ? ' selected' : '' ?>>Promotional campaign</option><option value="story"<?= $eb['placement'] === 'story' ? ' selected' : '' ?>>Brand story</option></select></label>
          <label class="fld"><span>Image focus</span><select name="focal_point"><?php foreach (['center' => 'Centre', 'center 30%' => 'Upper centre', 'center top' => 'Top', 'center bottom' => 'Bottom', 'left center' => 'Left', 'right center' => 'Right'] as $k => $l): ?><option value="<?= e($k) ?>"<?= $eb['focal_point'] === $k ? ' selected' : '' ?>><?= $l ?></option><?php endforeach; ?></select></label>
          <label class="fld"><span>Order</span><input type="number" name="sort_order" value="<?= (int)$eb['sort_order'] ?>"></label>
        </div>
        <label class="fld"><span>Small heading <em>(eyebrow)</em></span><input name="eyebrow" maxlength="80" value="<?= e($eb['eyebrow']) ?>"></label>
        <label class="fld"><span>Heading</span><input name="title" required maxlength="160" value="<?= e($eb['title']) ?>"></label>
        <label class="fld"><span>Text</span><textarea name="subtitle" rows="2" maxlength="400"><?= e($eb['subtitle']) ?></textarea></label>
        <div class="grid2">
          <label class="fld"><span>Button text</span><input name="cta_text" maxlength="60" value="<?= e($eb['cta_text']) ?>"></label>
          <label class="fld"><span>Button link <em>e.g. shop?sale=1, collections/men, pages/about</em></span><input name="cta_link" maxlength="255" value="<?= e($eb['cta_link']) ?>"></label>
          <label class="fld"><span>Second button text</span><input name="cta2_text" maxlength="60" value="<?= e($eb['cta2_text']) ?>"></label>
          <label class="fld"><span>Second button link</span><input name="cta2_link" maxlength="255" value="<?= e($eb['cta2_link']) ?>"></label>
        </div>
        <div class="grid2">
          <div class="fld"><span>Image <em>landscape, 2000px wide</em></span><?php if ($eb['image']): ?><img class="preview" src="<?= e(img_url($eb['image'], 'sm')) ?>" alt=""><?php endif; ?><input type="file" name="image" accept="image/jpeg,image/png,image/webp"<?= $eb['image'] ? '' : ' required' ?>></div>
          <div class="fld"><span>Mobile image <em>optional, portrait</em></span><?php if ($eb['image_mobile']): ?><img class="preview" src="<?= e(img_url($eb['image_mobile'], 'sm')) ?>" alt=""><label class="check danger"><input type="checkbox" name="remove_mobile" value="1"> Remove</label><?php endif; ?><input type="file" name="image_mobile" accept="image/jpeg,image/png,image/webp"></div>
        </div>
        <label class="check"><input type="checkbox" name="is_active" value="1"<?= $eb['is_active'] ? ' checked' : '' ?>> Active</label>
        <div><button class="btn btn-primary">Save banner</button> <a class="btn btn-ghost" href="<?= e(admin_url(['p' => 'content'])) ?>">Cancel</a></div>
      </form>
      <?php endif; ?>
    </section>
    <form method="post" enctype="multipart/form-data" class="stack-lg">
      <?= csrf_field() ?><input type="hidden" name="do" value="content_save">
      <div class="cols-2-1">
        <section class="card stack">
          <div class="card-head"><h2>Brand</h2></div>
          <div class="grid2">
            <label class="fld"><span>Store name</span><input name="store_name" required maxlength="60" value="<?= e(setting('store_name')) ?>"></label>
            <label class="fld"><span>Tagline</span><input name="store_tagline" maxlength="160" value="<?= e(setting('store_tagline')) ?>"></label>
          </div>
          <div class="grid2">
            <div class="fld"><span>Logo <em>optional — replaces the text wordmark</em></span><?php if (setting('logo')): ?><img class="preview-logo" src="<?= e(asset(setting('logo'))) ?>" alt=""><label class="check danger"><input type="checkbox" name="remove_logo" value="1"> Remove logo</label><?php endif; ?><input type="file" name="logo" accept="image/png,image/webp,image/jpeg"></div>
            <div class="fld"><span>Favicon <em>square PNG</em></span><?php if (setting('favicon')): ?><img class="preview-logo" src="<?= e(asset(setting('favicon'))) ?>" alt=""><label class="check danger"><input type="checkbox" name="remove_favicon" value="1"> Remove</label><?php endif; ?><input type="file" name="favicon" accept="image/png,image/webp"></div>
          </div>
          <label class="fld"><span>Announcement bar <em>one message per line — rotates</em></span><textarea name="announcements" rows="3" maxlength="600"><?= e(setting('announcements')) ?></textarea></label>
          <label class="fld"><span>Footer about text</span><textarea name="footer_about" rows="2" maxlength="500"><?= e(setting('footer_about')) ?></textarea></label>
        </section>
        <section class="card stack">
          <div class="card-head"><h2>Homepage sections</h2></div>
          <?php foreach (LE_SECTIONS as $k => $l): ?><label class="check"><input type="checkbox" name="sections[<?= e($k) ?>]" value="1"<?= !isset($sections[$k]) || $sections[$k] ? ' checked' : '' ?>> <?= e($l) ?></label><?php endforeach; ?>
        </section>
      </div>
      <section class="card stack">
        <div class="card-head"><h2>Homepage headings</h2></div>
        <div class="grid2">
          <label class="fld"><span>Category showcase</span><input name="home_title_categories" maxlength="80" value="<?= e(setting('home_title_categories')) ?>"></label>
          <label class="fld"><span>Featured products</span><input name="home_title_featured" maxlength="80" value="<?= e(setting('home_title_featured')) ?>"></label>
          <label class="fld"><span>Featured subtitle</span><input name="home_sub_featured" maxlength="200" value="<?= e(setting('home_sub_featured')) ?>"></label>
          <label class="fld"><span>New arrivals</span><input name="home_title_new" maxlength="80" value="<?= e(setting('home_title_new')) ?>"></label>
          <label class="fld"><span>Best sellers</span><input name="home_title_bestsellers" maxlength="80" value="<?= e(setting('home_title_bestsellers')) ?>"></label>
          <label class="fld"><span>Newsletter heading</span><input name="newsletter_title" maxlength="100" value="<?= e(setting('newsletter_title')) ?>"></label>
        </div>
        <label class="fld"><span>Newsletter text</span><input name="newsletter_text" maxlength="300" value="<?= e(setting('newsletter_text')) ?>"></label>
      </section>
      <section class="card stack">
        <div class="card-head"><h2>Pages &amp; policies</h2><span class="muted small">Blank line = new paragraph</span></div>
        <label class="fld"><span>About us</span><textarea name="about_text" rows="5"><?= e(setting('about_text')) ?></textarea></label>
        <label class="fld"><span>Shipping policy</span><textarea name="policy_shipping" rows="5"><?= e(setting('policy_shipping')) ?></textarea></label>
        <label class="fld"><span>Return &amp; exchange policy</span><textarea name="policy_returns" rows="5"><?= e(setting('policy_returns')) ?></textarea></label>
        <label class="fld"><span>Privacy policy</span><textarea name="policy_privacy" rows="5"><?= e(setting('policy_privacy')) ?></textarea></label>
        <label class="fld"><span>Terms &amp; conditions</span><textarea name="policy_terms" rows="5"><?= e(setting('policy_terms')) ?></textarea></label>
        <label class="fld"><span>Size guide <em>rows separated by new lines, columns by |</em></span><textarea name="size_guide" rows="6" class="mono"><?= e(setting('size_guide')) ?></textarea></label>
      </section>
      <div class="save-bar"><button class="btn btn-primary">Save content</button></div>
    </form>
    <?php admin_shell_end(); break;

// ---------------------------------------------------------------- settings
case 'settings':
    $team = q_all('SELECT id, name, email, role, is_active, last_login_at FROM admins ORDER BY id');
    admin_shell_start('Settings'); ?>
    <div class="page-head"><h1>Settings</h1></div>
    <form method="post" class="stack-lg">
      <?= csrf_field() ?><input type="hidden" name="do" value="settings_save">
      <div class="cols-2">
        <section class="card stack">
          <div class="card-head"><h2>Delivery</h2></div>
          <div class="grid2">
            <label class="fld"><span>Delivery fee (Rs.)</span><input type="number" name="shipping_fee" min="0" step="1" value="<?= (float)setting('shipping_fee') ?>"></label>
            <label class="fld"><span>Free delivery above (Rs.) <em>0 = never</em></span><input type="number" name="free_shipping_threshold" min="0" step="1" value="<?= (float)setting('free_shipping_threshold') ?>"></label>
          </div>
          <label class="fld"><span>Delivery time message</span><input name="delivery_time" maxlength="200" value="<?= e(setting('delivery_time')) ?>"></label>
          <div class="grid2">
            <label class="fld"><span>Order number prefix</span><input name="order_prefix" maxlength="6" class="upper" value="<?= e(setting('order_prefix')) ?>"></label>
            <label class="fld"><span>Low-stock alert at</span><input type="number" name="low_stock_threshold" min="0" value="<?= (int)setting('low_stock_threshold') ?>"></label>
          </div>
        </section>
        <section class="card stack">
          <div class="card-head"><h2>Payments</h2></div>
          <label class="check"><input type="checkbox" name="payment_cod" value="1"<?= setting('payment_cod') === '1' ? ' checked' : '' ?>> Cash on Delivery</label>
          <label class="check"><input type="checkbox" name="payment_bank" value="1"<?= setting('payment_bank') === '1' ? ' checked' : '' ?>> Bank transfer</label>
          <label class="fld"><span>Bank account details <em>shown at checkout when bank transfer is on</em></span><textarea name="bank_details" rows="4" maxlength="600"><?= e(setting('bank_details')) ?></textarea></label>
          <p class="muted small">Card and wallet gateways are not enabled. Add one only after you have a merchant account and its official integration.</p>
        </section>
        <section class="card stack">
          <div class="card-head"><h2>Contact information</h2></div>
          <div class="grid2">
            <label class="fld"><span>Email</span><input type="email" name="contact_email" value="<?= e(setting('contact_email')) ?>"></label>
            <label class="fld"><span>Phone</span><input name="contact_phone" value="<?= e(setting('contact_phone')) ?>"></label>
            <label class="fld"><span>WhatsApp number</span><input name="contact_whatsapp" value="<?= e(setting('contact_whatsapp')) ?>" placeholder="+92 300 1234567"></label>
            <label class="fld"><span>Opening hours</span><input name="contact_hours" value="<?= e(setting('contact_hours')) ?>"></label>
          </div>
          <label class="fld"><span>Address</span><input name="contact_address" value="<?= e(setting('contact_address')) ?>"></label>
        </section>
        <section class="card stack">
          <div class="card-head"><h2>Social media</h2></div>
          <?php foreach (['instagram' => 'Instagram', 'facebook' => 'Facebook', 'tiktok' => 'TikTok', 'pinterest' => 'Pinterest'] as $k => $l): ?><label class="fld"><span><?= $l ?> URL</span><input type="url" name="social_<?= $k ?>" value="<?= e(setting('social_' . $k)) ?>" placeholder="https://"></label><?php endforeach; ?>
        </section>
        <section class="card stack">
          <div class="card-head"><h2>SEO &amp; tracking</h2></div>
          <label class="fld"><span>Homepage title</span><input name="meta_title" maxlength="180" value="<?= e(setting('meta_title')) ?>"></label>
          <label class="fld"><span>Homepage meta description</span><textarea name="meta_description" rows="2" maxlength="300"><?= e(setting('meta_description')) ?></textarea></label>
          <label class="fld"><span>Facebook Pixel ID <em>optional — sends real PageView, ViewContent, AddToCart, InitiateCheckout and Purchase events</em></span><input name="fb_pixel_id" maxlength="20" inputmode="numeric" value="<?= e(setting('fb_pixel_id')) ?>"></label>
        </section>
      </div>
      <div class="save-bar"><button class="btn btn-primary">Save settings</button></div>
    </form>
    <section class="card stack" id="ai">
      <div class="card-head"><h2>AI product writer</h2><span class="muted small">Used by Products → Add New Product · <?= ai_ready() ? '<span class="text-ok">Ready</span>' : 'Not set up' ?></span></div>
      <?php if (!cs_private_dir_is_safe()): ?><div class="alert alert-error">API keys are stored in <code><?= e(cs_private_dir()) ?></code>, which is inside the website folder (protected by .htaccess). For better security set <code>private_dir</code> in config/config.php to a folder outside public_html.</div><?php else: ?><p class="muted small">API keys are stored outside the website folder, in your hosting account's private area. They are never shown again after saving.</p><?php endif; ?>
      <form method="post" class="stack" autocomplete="off" id="aiForm">
        <?= csrf_field() ?><input type="hidden" name="do" value="ai_settings_save">
        <div class="grid2">
          <label class="fld"><span>Provider</span><select name="ai_provider" data-ai-provider><option value="">— Off (create products manually) —</option><?php foreach (AI_PROVIDERS as $k => $pv): ?><option value="<?= e($k) ?>"<?= setting('ai_provider') === $k ? ' selected' : '' ?>><?= e($pv['label']) ?></option><?php endforeach; ?></select></label>
          <label class="fld"><span>Model <em>leave empty for the recommended default</em></span><input name="ai_model" list="aiModels" value="<?= e(setting('ai_model')) ?>" placeholder="<?= e(ai_provider() ? AI_PROVIDERS[ai_provider()]['default_model'] : 'claude-opus-5-5') ?>">
            <datalist id="aiModels"><?php foreach (AI_PROVIDERS as $pv) foreach ($pv['models'] as $m => $ml): ?><option value="<?= e($m) ?>"><?= e($ml) ?></option><?php endforeach; ?><option value="gpt-4o">OpenAI GPT-4o (vision)</option><option value="gemini-2.5-flash">Gemini 2.5 Flash (vision)</option></datalist></label>
        </div>
        <label class="fld"><span>API key <em><?= ai_provider() && ai_key() ? 'saved: ' . e(secret_mask(ai_key())) . ' — leave empty to keep it' : 'paste your key from the provider dashboard' ?></em></span><input type="password" name="ai_key" autocomplete="new-password" spellcheck="false"></label>
        <?php if (ai_provider() && ai_key()): ?><label class="check"><input type="checkbox" name="ai_key_remove" value="1"> Remove the saved key</label><?php endif; ?>
        <div class="grid2" data-ai-compatible>
          <label class="fld"><span>API base URL <em>OpenAI-compatible only, e.g. https://api.groq.com/openai</em></span><input name="ai_base_url" value="<?= e(setting('ai_base_url')) ?>" placeholder="https://"></label>
          <label class="check"><input type="checkbox" name="ai_compatible_vision" value="1"<?= setting('ai_compatible_vision') === '1' ? ' checked' : '' ?>> This model can read images (vision)</label>
        </div>
        <label class="fld narrow"><span>Photos sent per request</span><input type="number" name="ai_max_images" min="1" max="6" value="<?= (int)setting('ai_max_images', '4') ?>"></label>
        <p class="muted small">Image understanding: <?= ai_provider() ? (ai_vision() ? '<strong>yes</strong> — the AI looks at your product photos.' : '<strong>no</strong> — the AI will work from the title only and will say so.') : '—' ?> The AI never sets prices, stock, sizes or colours and never publishes anything by itself.</p>
        <div class="btn-row"><button class="btn btn-primary">Save AI settings</button><button type="button" class="btn" data-ai-test<?= ai_ready() ? '' : ' disabled title="Save a provider and key first"' ?>>Test connection</button><span class="small" data-ai-test-result aria-live="polite"></span></div>
      </form>
    </section>
    <section class="card stack" id="claude">
      <div class="card-head"><h2>Claude connector</h2><span class="muted small"><?= setting('claude_token_hash') !== '' ? '<span class="text-ok">Active</span>' . (setting('claude_token_last_used') ? ' · Claude last used it ' . e(time_ago(setting('claude_token_last_used'))) : ' · not used yet') : 'Not connected' ?></span></div>
      <p class="muted small">Connect Claude (claude.ai or Claude Desktop) to your store with one link — nothing to install. Claude looks at your product photos, writes every section and saves it here; it asks you for price, sizes, colours and stock, and publishes only when you say so. Uses your Claude plan, no API key.</p>
      <?php if (!empty($_SESSION['claude_token_once'])): $curl = absolute_url(base_path() . '/mcp.php?key=' . $_SESSION['claude_token_once']); ?>
        <div class="alert alert-info stack">
          <div><strong>Your connector link</strong> (shown only once — copy it now):<br><code class="token-box" data-token id="connUrl"><?= e($curl) ?></code> <button type="button" class="btn btn-sm" onclick="var b=this,t=document.getElementById('connUrl');navigator.clipboard.writeText(t.textContent).then(function(){b.textContent='Copied ✓'},function(){var r=document.createRange();r.selectNodeContents(t);getSelection().removeAllRanges();getSelection().addRange(r);b.textContent='Press Ctrl+C'})">Copy</button></div>
          <ol class="small" style="margin:0;padding-left:18px">
            <li>Open Claude (claude.ai or Claude Desktop) → <strong>Settings → Connectors</strong>.</li>
            <li>Click <strong>Add custom connector</strong>. Name: <code>ZAVI COLLECTION</code>. URL: paste the link above. Click <strong>Add</strong> (leave OAuth fields empty).</li>
            <li>In a new chat, open the <strong>+ / tools</strong> menu and make sure <em>ZAVI COLLECTION</em> is switched on.</li>
            <li>Try: <em>"store status check karo"</em>, then <em>"jo products draft mein hain unka content likh do"</em>.</li>
          </ol>
        </div>
        <?php unset($_SESSION['claude_token_once']); endif; ?>
      <?php if (!cs_is_https() && !in_array(strtolower(preg_replace('/:\d+$/', '', $_SERVER['HTTP_HOST'] ?? '')), ['localhost', '127.0.0.1'], true)): ?><div class="alert alert-error small">Your store is not using https://. Turn on SSL in cPanel (AutoSSL / Let's Encrypt) — Claude can only connect over HTTPS.</div><?php endif; ?>
      <p class="small"><strong>How to add a product with Claude:</strong> Products → Add New Product → title + photos → <em>Create manually</em>. Then tell Claude: <em>"product #ID complete karo"</em> (or <em>"drafts ka content likh do"</em>). Claude can also add photos from direct image links.</p>
      <div class="btn-row">
        <form method="post" class="inline" data-confirm="<?= setting('claude_token_hash') !== '' ? 'Create a new connector link? The current link stops working — you will need to update it in Claude.' : 'Create a connector link for Claude?' ?>"><?= csrf_field() ?><input type="hidden" name="do" value="claude_token_create"><button class="btn btn-primary"><?= setting('claude_token_hash') !== '' ? 'Create new link' : 'Create connector link' ?></button></form>
        <?php if (setting('claude_token_hash') !== ''): ?><form method="post" class="inline" data-confirm="Disconnect Claude? The connector link stops working immediately."><?= csrf_field() ?><input type="hidden" name="do" value="claude_token_revoke"><button class="btn btn-danger-ghost">Disconnect</button></form><?php endif; ?>
      </div>
    </section>
    <section class="card stack" id="email">
      <div class="card-head"><h2>Email</h2><span class="muted small">Order confirmations, status updates and password resets</span></div>
      <form method="post" class="stack" autocomplete="off">
        <?= csrf_field() ?><input type="hidden" name="do" value="mail_settings_save">
        <div class="grid3">
          <label class="fld"><span>Sending method</span><select name="mail_transport"><?php foreach (['mail' => 'PHP mail (most cPanel hosts)', 'smtp' => 'SMTP server', 'log' => 'Log only (testing — nothing is sent)'] as $k => $l): ?><option value="<?= $k ?>"<?= setting('mail_transport', 'mail') === $k ? ' selected' : '' ?>><?= $l ?></option><?php endforeach; ?></select></label>
          <label class="fld"><span>From name</span><input name="mail_from_name" value="<?= e(setting('mail_from_name', CS_BRAND)) ?>"></label>
          <label class="fld"><span>From email <em>an address on your domain</em></span><input type="email" name="mail_from_email" value="<?= e(setting('mail_from_email')) ?>" placeholder="orders@yourdomain.com"></label>
        </div>
        <label class="fld"><span>Store website address <em>used for links in emails</em></span><input name="site_url" value="<?= e(setting('site_url')) ?>" placeholder="https://www.yourdomain.com/"></label>
        <div class="grid3">
          <label class="fld"><span>SMTP host</span><input name="smtp_host" value="<?= e(setting('smtp_host')) ?>" placeholder="mail.yourdomain.com"></label>
          <label class="fld"><span>SMTP port</span><input type="number" name="smtp_port" value="<?= e(setting('smtp_port', '587')) ?>"></label>
          <label class="fld"><span>Security</span><select name="smtp_secure"><?php foreach (['tls' => 'STARTTLS (587)', 'ssl' => 'SSL (465)', 'none' => 'None'] as $k => $l): ?><option value="<?= $k ?>"<?= setting('smtp_secure', 'tls') === $k ? ' selected' : '' ?>><?= $l ?></option><?php endforeach; ?></select></label>
          <label class="fld"><span>SMTP username</span><input name="smtp_user" value="<?= e(setting('smtp_user')) ?>" autocomplete="off"></label>
          <label class="fld"><span>SMTP password <em><?= secret_get('smtp_password') !== '' ? 'saved — leave empty to keep' : '' ?></em></span><input type="password" name="smtp_password" autocomplete="new-password"></label>
        </div>
        <label class="check"><input type="checkbox" name="notify_admin_orders" value="1"<?= setting('notify_admin_orders', '1') === '1' ? ' checked' : '' ?>> Email me (the contact email) when a new order arrives</label>
        <div class="btn-row"><button class="btn btn-primary">Save email settings</button></div>
      </form>
      <form method="post" class="inline"><?= csrf_field() ?><input type="hidden" name="do" value="mail_test"><button class="btn btn-sm">Send a test email to <?= e(setting('contact_email') ?: $admin['email']) ?></button></form>
      <?php $log = q_all('SELECT * FROM email_log ORDER BY id DESC LIMIT 6'); if ($log): ?>
      <div class="table-wrap"><table class="tbl tbl-compact"><thead><tr><th>When</th><th>To</th><th>Email</th><th>Result</th></tr></thead><tbody>
        <?php foreach ($log as $l): ?><tr><td class="muted small nowrap"><?= e(time_ago($l['created_at'])) ?></td><td><?= e($l['recipient']) ?></td><td><?= e($l['template']) ?></td><td><?= $l['status'] === 'failed' ? '<span class="text-danger">Failed</span> <small class="muted">' . e(str_limit((string)$l['error'], 80)) . '</small>' : e(ucfirst($l['status'])) ?></td></tr><?php endforeach; ?>
      </tbody></table></div>
      <?php endif; ?>
    </section>
    <section class="card" id="team">
      <div class="card-head"><h2>Team</h2><span class="muted small">Staff can manage orders, customers and inventory only</span></div>
      <div class="table-wrap"><table class="tbl"><thead><tr><th>Name</th><th>Email</th><th>Role</th><th>Last sign-in</th><th class="r"></th></tr></thead><tbody>
        <?php foreach ($team as $t): ?><tr><td><?= e($t['name']) ?><?= (int)$t['id'] === $aid ? ' <span class="muted">(you)</span>' : '' ?></td><td><?= e($t['email']) ?></td><td><?= $t['role'] === 'owner' ? 'Owner' : 'Staff' ?><?= $t['is_active'] ? '' : ' <span class="badge st-cancelled">Disabled</span>' ?></td><td class="muted"><?= $t['last_login_at'] ? e(time_ago($t['last_login_at'])) : 'Never' ?></td>
          <td class="r"><?php if ((int)$t['id'] !== $aid): ?><form method="post" class="inline"><?= csrf_field() ?><input type="hidden" name="do" value="staff_toggle"><input type="hidden" name="id" value="<?= (int)$t['id'] ?>"><button class="btn btn-sm btn-ghost"><?= $t['is_active'] ? 'Disable' : 'Enable' ?></button></form><?php endif; ?></td></tr><?php endforeach; ?>
      </tbody></table></div>
      <form method="post" class="row-form">
        <?= csrf_field() ?><input type="hidden" name="do" value="staff_add">
        <label class="fld"><span>Name</span><input name="name" required></label>
        <label class="fld"><span>Email</span><input type="email" name="email" required></label>
        <label class="fld"><span>Password (10+)</span><input type="password" name="password" required minlength="10" autocomplete="new-password"></label>
        <label class="fld"><span>Role</span><select name="role"><option value="staff">Staff</option><option value="owner">Owner</option></select></label>
        <button class="btn">Add member</button>
      </form>
    </section>
    <?php admin_shell_end(); break;

case 'account':
    admin_shell_start('Your account'); ?>
    <div class="page-head"><h1>Your account</h1></div>
    <section class="card narrow-card">
      <p><strong><?= e($admin['name']) ?></strong><br><span class="muted"><?= e($admin['email']) ?> · <?= $isOwner ? 'Owner' : 'Staff' ?></span></p>
      <form method="post" class="stack">
        <?= csrf_field() ?><input type="hidden" name="do" value="password_change">
        <label class="fld"><span>Current password</span><input type="password" name="current" required autocomplete="current-password"></label>
        <label class="fld"><span>New password (10+ characters)</span><input type="password" name="new" required minlength="10" autocomplete="new-password"></label>
        <button class="btn btn-primary">Change password</button>
      </form>
    </section>
    <?php admin_shell_end(); break;

default:
    redirect('admin.php');
}
