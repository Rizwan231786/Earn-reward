<?php
if (PHP_VERSION_ID < 70300) { http_response_code(500); exit('<h1 style="font-family:sans-serif">PHP ' . PHP_VERSION . ' is too old</h1><p style="font-family:sans-serif">This store needs PHP 7.3 or newer (8.1+ recommended). In cPanel open <b>Select PHP Version</b> or <b>MultiPHP Manager</b> and choose PHP 8.1 or higher.</p>'); }
// =====================================================================
//  live-edit.php — Live storefront editor
//
//  Two roles, like the original Germanyshop live editor:
//   1. LIBRARY  — included by index.php and admin.php. Provides le_*()
//      helpers: editable-element attributes, section visibility, theme
//      (fonts/colours) and the per-device style CSS for the storefront.
//   2. EDITOR   — opened directly (live-edit.php) by a logged-in admin.
//      Loads the real storefront in an iframe; click any marked element
//      to edit its text, replace its image or restyle it per device
//      (desktop / tablet / mobile), toggle homepage sections, change
//      fonts and colours, undo/redo, save or reset.
//
//  Everything is saved to clothing_store_db:
//    texts   → store_settings (s.*) or banners (b.<id>.<field>)
//    images  → banners.image / store_settings.logo
//    sections→ store_settings.home_sections (shared with admin.php → Content)
//    styles + theme → store_settings.live_edit / store_settings.theme
//  The sanitiser (le_clean_value) is a port of the original gsLeVal():
//  only whitelisted properties with strictly-validated values reach CSS.
// =====================================================================
if (!defined('CS_CORE')) require_once __DIR__ . '/app/core.php';

const LE_DEVICES = ['desktop' => null, 'tablet' => 1024, 'mobile' => 640];
const LE_SECTIONS = ['announcement' => 'Announcement bar', 'hero' => 'Hero campaign', 'categories' => 'Category showcase', 'featured' => 'Featured products',
    'new' => 'New arrivals', 'campaign' => 'Promotional campaign', 'story' => 'Brand story', 'bestsellers' => 'Best sellers', 'newsletter' => 'Newsletter'];
// Settings that the editor may change as text (key => max length)
const LE_TEXT_SETTINGS = ['store_name' => 60, 'store_tagline' => 160, 'announcements' => 600, 'home_title_categories' => 80, 'home_title_featured' => 80,
    'home_sub_featured' => 200, 'home_title_new' => 80, 'home_title_bestsellers' => 80, 'newsletter_title' => 100, 'newsletter_text' => 300, 'footer_about' => 500];
const LE_BANNER_FIELDS = ['eyebrow' => 80, 'title' => 160, 'subtitle' => 400, 'cta_text' => 60, 'cta2_text' => 60];
const LE_FONTS_HEADING = ['Cormorant Garamond' => 'Cormorant+Garamond:ital,wght@0,400;0,500;0,600;1,400', 'Playfair Display' => 'Playfair+Display:ital,wght@0,400;0,500;1,400',
    'EB Garamond' => 'EB+Garamond:ital,wght@0,400;0,500;1,400', 'Bodoni Moda' => 'Bodoni+Moda:ital,opsz,wght@0,6..96,400;0,6..96,500;1,6..96,400', 'Libre Caslon Text' => 'Libre+Caslon+Text:ital,wght@0,400;1,400'];
const LE_FONTS_BODY = ['Jost' => 'Jost:wght@300;400;500;600', 'Manrope' => 'Manrope:wght@400;500;600', 'DM Sans' => 'DM+Sans:wght@400;500;600', 'Work Sans' => 'Work+Sans:wght@400;500;600', 'Karla' => 'Karla:wght@400;500;600'];
const LE_THEME_DEFAULTS = ['heading_font' => 'Cormorant Garamond', 'body_font' => 'Jost', 'bg' => '#F7F5F0', 'text' => '#191919', 'accent' => '#68705B', 'dark' => '#342B27', 'base_size' => '15'];

// ---------------------------------------------------------------------
//  Library API (used by index.php / admin.php)
// ---------------------------------------------------------------------
function le_preview() {
    static $p = null;
    if ($p === null) $p = get('le_preview') === '1' && admin_current() !== null;
    return $p;
}
/** data-attributes that make an element editable. $type: text | image | block */
function le_attr($key, $type = 'text', $label = '') {
    return ' data-le="' . e($key) . '"' . ($type !== 'text' ? ' data-le-type="' . e($type) . '"' : '') . ($label !== '' && le_preview() ? ' data-le-label="' . e($label) . '"' : '');
}
/** Should a homepage section be rendered? (Hidden sections still render, invisibly, in the editor preview.) */
function le_show($section) { return home_section_on($section) || le_preview(); }
function le_sec($section) {
    $hidden = !home_section_on($section);
    return ' data-le-section="' . e($section) . '"' . le_attr('sec.' . $section, 'block', LE_SECTIONS[$section] ?? $section) . ($hidden ? ' data-le-hidden="1"' : '');
}
function le_state() { return setting_json('live_edit') + ['styles' => []]; }
function le_theme() {
    $t = setting_json('theme') + LE_THEME_DEFAULTS;
    if (!isset(LE_FONTS_HEADING[$t['heading_font']])) $t['heading_font'] = LE_THEME_DEFAULTS['heading_font'];
    if (!isset(LE_FONTS_BODY[$t['body_font']])) $t['body_font'] = LE_THEME_DEFAULTS['body_font'];
    foreach (['bg', 'text', 'accent', 'dark'] as $k) if (!preg_match('/^#[0-9a-fA-F]{6}$/', (string)$t[$k])) $t[$k] = LE_THEME_DEFAULTS[$k];
    $t['base_size'] = (string)max(13, min(18, (int)$t['base_size']));
    return $t;
}
function le_fonts_url(array $t = null) {
    $t = $t ?: le_theme();
    return 'https://fonts.googleapis.com/css2?family=' . LE_FONTS_HEADING[$t['heading_font']] . '&family=' . LE_FONTS_BODY[$t['body_font']] . '&display=swap';
}
/** <style> block for the storefront: theme variables + saved per-device element styles. */
function le_head_css() {
    $t = le_theme();
    $css = ':root{--bg:' . $t['bg'] . ';--ink:' . $t['text'] . ';--accent:' . $t['accent'] . ';--espresso:' . $t['dark'] . ';'
         . '--font-display:"' . $t['heading_font'] . '",Georgia,"Times New Roman",serif;--font-body:"' . $t['body_font'] . '",system-ui,-apple-system,"Segoe UI",sans-serif;--base:' . $t['base_size'] . 'px}';
    $css .= le_build_css(le_state()['styles']);
    return '<style id="le-saved">' . $css . '</style>';
}

// ---------------------------------------------------------------------
//  Sanitiser (port of the original gsLeSel / gsLeVal / bucket builder)
// ---------------------------------------------------------------------
function le_clean_key($k) { $k = (string)$k; return preg_match('/^(s|b|x|sec)\.[a-z0-9_]{1,40}(\.[a-z0-9_]{1,20})?$/', $k) ? $k : ''; }
function le_allowed_props() {
    return ['color', 'background-color', 'font-size', 'font-weight', 'font-style', 'letter-spacing', 'line-height', 'text-transform', 'text-align',
            'padding-top', 'padding-bottom', 'min-height', 'font-family', 'border-radius', 'opacity'];
}
function le_clean_value($k, $v) {
    $v = trim((string)$v);
    if ($v === '' || strlen($v) > 80 || preg_match('/[;{}<>\\\\]|url\s*\(|expression|@import/i', $v)) return null;
    switch ($k) {
        case 'color': case 'background-color':
            if ($v === 'transparent') return $v;
            return preg_match('/^#([0-9a-fA-F]{3}|[0-9a-fA-F]{6})$/', $v) ? $v : null;
        case 'font-size':      return preg_match('/^([0-9]{1,3})(\.[0-9])?px$/', $v, $m) && $m[1] >= 8 && $m[1] <= 160 ? $v : null;
        case 'letter-spacing': return preg_match('/^-?0?\.[0-9]{1,2}em$|^-?[0-9](\.[0-9]{1,2})?em$|^-?[0-9]{1,2}px$/', $v) ? $v : null;
        case 'line-height':    return preg_match('/^[0-9](\.[0-9]{1,2})?$/', $v) ? $v : null;
        case 'padding-top': case 'padding-bottom': return preg_match('/^[0-9]{1,3}px$/', $v) ? $v : null;
        case 'min-height':     return preg_match('/^[0-9]{1,4}px$|^[0-9]{2,3}vh$/', $v) ? $v : null;
        case 'border-radius':  return preg_match('/^[0-9]{1,2}px$/', $v) ? $v : null;
        case 'opacity':        return preg_match('/^(0(\.[0-9]{1,2})?|1)$/', $v) ? $v : null;
        case 'font-weight':    return in_array($v, ['300', '400', '500', '600', '700'], true) ? $v : null;
        case 'font-style':     return in_array($v, ['normal', 'italic'], true) ? $v : null;
        case 'text-transform': return in_array($v, ['none', 'uppercase', 'lowercase', 'capitalize'], true) ? $v : null;
        case 'text-align':     return in_array($v, ['left', 'center', 'right'], true) ? $v : null;
        case 'font-family':    return in_array($v, ['display', 'body'], true) ? $v : null;
    }
    return null;
}
function le_clean_styles($styles) {
    $out = [];
    if (!is_array($styles)) return $out;
    foreach (array_keys(LE_DEVICES) as $dev) {
        if (empty($styles[$dev]) || !is_array($styles[$dev])) continue;
        foreach ($styles[$dev] as $key => $props) {
            $key = le_clean_key($key);
            if ($key === '' || !is_array($props)) continue;
            foreach ($props as $p => $v) {
                $p = strtolower((string)$p);
                if (!in_array($p, le_allowed_props(), true)) continue;
                $cv = le_clean_value($p, $v);
                if ($cv !== null) $out[$dev][$key][$p] = $cv;
            }
            if (count($out[$dev] ?? []) >= 300) break;
        }
    }
    return $out;
}
function le_build_css($styles) {
    $styles = le_clean_styles($styles);
    $css = '';
    foreach (LE_DEVICES as $dev => $max) {
        if (empty($styles[$dev])) continue;
        $block = '';
        foreach ($styles[$dev] as $key => $props) {
            $decl = '';
            foreach ($props as $p => $v) {
                if ($p === 'font-family') $v = $v === 'display' ? 'var(--font-display)' : 'var(--font-body)';
                $decl .= $p . ':' . $v . ' !important;';
            }
            if ($decl !== '') $block .= '[data-le="' . $key . '"]{' . $decl . '}';
        }
        if ($block !== '') $css .= $max ? '@media (max-width:' . $max . 'px){' . $block . '}' : $block;
    }
    return $css;
}

// ---------------------------------------------------------------------
//  EDITOR — only when this file is the requested script
// ---------------------------------------------------------------------
if (realpath($_SERVER['SCRIPT_FILENAME'] ?? '') !== realpath(__FILE__)) return;

if (cs_install_state() !== 'ok') redirect('admin.php');
$admin = admin_current();
$action = get('action');
if (!$admin) {
    if ($action !== '') json_out(['ok' => false, 'error' => 'Please sign in again.'], 401);
    redirect('admin.php?next=live-edit');
}
if ($admin['role'] !== 'owner') cs_fatal_page('Not allowed', 'Only the store owner can use the live editor. <a href="admin.php">Back to dashboard</a>', 403);

if ($action === 'state') {
    $banners = q_all("SELECT id, placement, eyebrow, title, subtitle, cta_text, cta2_text, image FROM banners ORDER BY placement, sort_order, id");
    json_out(['ok' => true, 'styles' => (object)le_clean_styles(le_state()['styles']), 'theme' => le_theme(), 'sections' => setting_json('home_sections') + array_fill_keys(array_keys(LE_SECTIONS), 1),
              'banners' => $banners, 'logo' => setting('logo'), 'fonts' => ['heading' => array_keys(LE_FONTS_HEADING), 'body' => array_keys(LE_FONTS_BODY)], 'font_urls' => ['heading' => LE_FONTS_HEADING, 'body' => LE_FONTS_BODY]]);
}
if ($action === 'upload') {
    csrf_require(true);
    try { $path = upload_image($_FILES['image'] ?? [], 'banners'); json_out(['ok' => true, 'path' => $path, 'url' => asset($path)]); }
    catch (RuntimeException $e) { json_out(['ok' => false, 'error' => $e->getMessage()], 422); }
}
if ($action === 'save' || $action === 'reset_design') {
    csrf_require(true);
    if ($action === 'reset_design') {
        setting_set('live_edit', json_encode(['styles' => (object)[]]));
        setting_set('theme', json_encode((object)[]));
        json_out(['ok' => true, 'message' => 'Design styles reset to the default theme.']);
    }
    $in = json_decode(file_get_contents('php://input'), true);
    if (!is_array($in)) json_out(['ok' => false, 'error' => 'Invalid data.'], 422);
    $pdo = db();
    $pdo->beginTransaction();
    try {
        $n = 0;
        foreach ((array)($in['texts'] ?? []) as $key => $val) {
            $key = le_clean_key($key); $val = str_replace("\r", '', trim((string)$val));
            if ($key === '') continue;
            $parts = explode('.', $key);
            if ($parts[0] === 's' && isset(LE_TEXT_SETTINGS[$parts[1]]) && count($parts) === 2) {
                if ($parts[1] === 'store_name' && $val === '') continue;
                setting_set($parts[1], mb_substr($val, 0, LE_TEXT_SETTINGS[$parts[1]])); $n++;
            } elseif ($parts[0] === 'b' && count($parts) === 3 && ctype_digit($parts[1]) && isset(LE_BANNER_FIELDS[$parts[2]])) {
                if ($parts[2] === 'title' && $val === '') continue;
                q('UPDATE banners SET `' . $parts[2] . '` = ? WHERE id = ?', [$val === '' ? null : mb_substr($val, 0, LE_BANNER_FIELDS[$parts[2]]), (int)$parts[1]]); $n++;
            }
        }
        foreach ((array)($in['images'] ?? []) as $key => $path) {
            $key = le_clean_key($key); $path = (string)$path;
            if ($key === '' || !preg_match('#^(uploads/(banners|site)/[0-9]{4}/[0-9]{2}/[a-f0-9]{24}\.(jpg|png|webp)|assets/seed/[a-z0-9-]+\.jpg)$#', $path) || !is_file(CS_ROOT . '/' . $path)) continue;
            $parts = explode('.', $key);
            if ($parts[0] === 'b' && count($parts) === 3 && ctype_digit($parts[1]) && $parts[2] === 'image') { q('UPDATE banners SET image = ? WHERE id = ?', [$path, (int)$parts[1]]); $n++; }
            elseif ($key === 's.logo') { setting_set('logo', $path); $n++; }
        }
        if (isset($in['sections']) && is_array($in['sections'])) {
            $sec = [];
            foreach (LE_SECTIONS as $k => $label) $sec[$k] = isset($in['sections'][$k]) ? (int)(bool)$in['sections'][$k] : 1;
            setting_set('home_sections', json_encode($sec));
        }
        if (isset($in['styles'])) setting_set('live_edit', json_encode(['styles' => (object)le_clean_styles($in['styles'])]));
        if (isset($in['theme']) && is_array($in['theme'])) {
            $t = [];
            foreach (LE_THEME_DEFAULTS as $k => $def) if (isset($in['theme'][$k])) $t[$k] = (string)$in['theme'][$k];
            setting_set('theme', json_encode($t));
            $t = le_theme(); setting_set('theme', json_encode($t)); // store the validated version
        }
        $pdo->commit();
        json_out(['ok' => true, 'message' => 'Saved. Your storefront is updated.', 'changed' => $n]);
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        error_log('[live-edit] ' . $e->getMessage());
        json_out(['ok' => false, 'error' => 'Could not save changes.'], 500);
    }
}

$page = get('page', 'home');
$pages = ['home' => route('home'), 'shop' => route('shop')];
$firstProduct = q_val('SELECT slug FROM products WHERE is_published = 1 ORDER BY is_featured DESC, id LIMIT 1');
if ($firstProduct) $pages['product'] = route('product', ['slug' => $firstProduct]);
$previewUrl = $pages[$page] ?? $pages['home'];
$previewUrl .= (strpos($previewUrl, '?') === false ? '?' : '&') . 'le_preview=1';
?><!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="csrf-token" content="<?= e(csrf_token()) ?>">
<meta name="robots" content="noindex">
<title>Live editor · <?= e(setting('store_name')) ?></title>
<link rel="stylesheet" href="<?= e(asset('assets/css/admin.css')) ?>?v=<?= CS_VERSION ?>">
</head>
<body class="le-body">
<div class="le-top">
  <a class="le-back" href="admin.php" title="Back to dashboard"><svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2"><path d="M15 18l-6-6 6-6"/></svg><span>Dashboard</span></a>
  <div class="le-sep"></div>
  <label class="le-page">Page
    <select id="lePage"><?php foreach ($pages as $k => $u): ?><option value="<?= e($k) ?>" <?= $k === $page ? 'selected' : '' ?>><?= e(ucfirst($k)) ?></option><?php endforeach; ?></select>
  </label>
  <div class="le-devices" role="group" aria-label="Preview device">
    <button type="button" data-dev="desktop" class="on" title="Desktop"><svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="1.8"><rect x="3" y="4" width="18" height="12" rx="1"/><path d="M8 20h8M12 16v4"/></svg></button>
    <button type="button" data-dev="tablet" title="Tablet (≤1024px)"><svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="1.8"><rect x="5" y="3" width="14" height="18" rx="1.5"/><path d="M11 18h2"/></svg></button>
    <button type="button" data-dev="mobile" title="Mobile (≤640px)"><svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="1.8"><rect x="7" y="3" width="10" height="18" rx="1.5"/><path d="M11 18h2"/></svg></button>
  </div>
  <div class="le-actions">
    <button type="button" id="leUndo" class="btn btn-ghost btn-sm" disabled title="Undo (Ctrl+Z)">Undo</button>
    <button type="button" id="leRedo" class="btn btn-ghost btn-sm" disabled title="Redo (Ctrl+Shift+Z)">Redo</button>
    <button type="button" id="leDiscard" class="btn btn-ghost btn-sm" title="Discard unsaved changes">Discard</button>
    <a class="btn btn-ghost btn-sm" href="<?= e(route('home')) ?>" target="_blank" rel="noopener">View store</a>
    <button type="button" id="leSave" class="btn btn-primary btn-sm" disabled>Save</button>
  </div>
</div>
<div class="le-main">
  <div class="le-stage" id="leStage"><div class="le-frame-wrap" id="leWrap"><iframe id="leFrame" src="<?= e($previewUrl) ?>" title="Store preview"></iframe></div></div>
  <aside class="le-panel" id="lePanel">
    <div class="le-tabs" role="tablist">
      <button type="button" class="on" data-tab="element">Element</button>
      <button type="button" data-tab="sections">Sections</button>
      <button type="button" data-tab="theme">Theme</button>
    </div>
    <div class="le-tab" data-tab="element">
      <div id="leEmpty" class="le-empty">
        <p><strong>Click anything outlined on the page</strong> to edit it.</p>
        <p class="muted">Text and images save to your store content. Style changes apply to the device you're previewing — switch to tablet or mobile to fine-tune smaller screens.</p>
      </div>
      <div id="leEditor" hidden>
        <div class="le-crumb"><span id="leLabel"></span><code id="leKey"></code></div>
        <div id="leTextBox" class="le-field" hidden>
          <label for="leText">Text</label>
          <textarea id="leText" rows="3"></textarea>
          <p class="muted small" id="leTextHint"></p>
        </div>
        <div id="leImgBox" class="le-field" hidden>
          <label>Image</label>
          <div class="le-img-prev"><img id="leImgPrev" alt=""></div>
          <label class="btn btn-ghost btn-sm le-file">Replace image<input type="file" id="leImgFile" accept="image/jpeg,image/png,image/webp"></label>
          <p class="muted small">JPG, PNG or WebP, up to <?= (int)cs_config('max_upload_mb', 5) ?> MB. Wide images (2000px) look best.</p>
        </div>
        <div class="le-style">
          <div class="le-style-head"><h4>Style <span class="pill" id="leDevName">Desktop</span></h4><button type="button" class="link-btn" id="leClearEl">Clear styles</button></div>
          <div class="le-grid2">
            <label>Text colour<span class="le-color"><input type="color" data-prop="color"><button type="button" class="x" data-clear="color" title="Remove">×</button></span></label>
            <label>Background<span class="le-color"><input type="color" data-prop="background-color"><button type="button" class="x" data-clear="background-color" title="Remove">×</button></span></label>
            <label>Font size (px)<input type="number" min="8" max="160" step="1" data-prop="font-size" data-unit="px" placeholder="auto"></label>
            <label>Weight<select data-prop="font-weight"><option value="">auto</option><option>300</option><option>400</option><option>500</option><option>600</option><option>700</option></select></label>
            <label>Letter spacing (em)<input type="number" min="-0.1" max="0.5" step="0.01" data-prop="letter-spacing" data-unit="em" placeholder="auto"></label>
            <label>Line height<input type="number" min="0.8" max="3" step="0.05" data-prop="line-height" placeholder="auto"></label>
            <label>Font<select data-prop="font-family"><option value="">auto</option><option value="display">Heading (serif)</option><option value="body">Body (sans)</option></select></label>
            <label>Case<select data-prop="text-transform"><option value="">auto</option><option value="none">As typed</option><option value="uppercase">UPPERCASE</option><option value="capitalize">Capitalise</option></select></label>
            <label>Style<select data-prop="font-style"><option value="">auto</option><option value="normal">Normal</option><option value="italic">Italic</option></select></label>
            <label>Align<select data-prop="text-align"><option value="">auto</option><option value="left">Left</option><option value="center">Centre</option><option value="right">Right</option></select></label>
            <label>Space above (px)<input type="number" min="0" max="400" step="4" data-prop="padding-top" data-unit="px" placeholder="auto"></label>
            <label>Space below (px)<input type="number" min="0" max="400" step="4" data-prop="padding-bottom" data-unit="px" placeholder="auto"></label>
            <label>Min height (px)<input type="number" min="0" max="1600" step="10" data-prop="min-height" data-unit="px" placeholder="auto"></label>
            <label>Opacity<input type="number" min="0" max="1" step="0.05" data-prop="opacity" placeholder="1"></label>
          </div>
        </div>
      </div>
    </div>
    <div class="le-tab" data-tab="sections" hidden>
      <p class="muted small">Show or hide homepage sections. Hidden sections are also hidden in Admin → Store content.</p>
      <ul class="le-sections" id="leSections"></ul>
    </div>
    <div class="le-tab" data-tab="theme" hidden>
      <div class="le-field"><label for="leHFont">Heading font</label><select id="leHFont" data-theme="heading_font"></select></div>
      <div class="le-field"><label for="leBFont">Body font</label><select id="leBFont" data-theme="body_font"></select></div>
      <div class="le-grid2">
        <label>Page background<span class="le-color"><input type="color" data-theme="bg"></span></label>
        <label>Text<span class="le-color"><input type="color" data-theme="text"></span></label>
        <label>Accent<span class="le-color"><input type="color" data-theme="accent"></span></label>
        <label>Dark sections<span class="le-color"><input type="color" data-theme="dark"></span></label>
        <label>Base text size (px)<input type="number" min="13" max="18" step="1" data-theme="base_size"></label>
      </div>
      <hr>
      <button type="button" class="btn btn-danger-ghost btn-sm" id="leResetDesign">Reset all styles &amp; theme</button>
      <p class="muted small">Removes every style override and returns fonts/colours to the default palette. Text and images are kept.</p>
    </div>
  </aside>
</div>
<div class="toast" id="leToast" role="status" aria-live="polite"></div>
<script>window.LE_CFG = { previewBase: <?= json_encode($pages, JSON_UNESCAPED_SLASHES) ?>, maxMb: <?= (int)cs_config('max_upload_mb', 5) ?> };</script>
<script src="<?= e(asset('assets/js/live-edit.js')) ?>?v=<?= CS_VERSION ?>"></script>
</body>
</html>
