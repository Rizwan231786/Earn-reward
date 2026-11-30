<?php
// ============================================================
//  live-edit.php  -  ZAVI COLLECTION Live Editor (Wix-style)
//  admin.php se require hoti hai. Saara live-edit system yahan.
//  Depends on admin.php ke functions: out, escH, loadPosts, savePosts,
//  gsSanitizeHtml, gsLoadSettings, gsSaveSettings, gsAllPostDirs,
//  generateHTML, gsPostWeb, prodCardHtml, saveImage, GS_DATA, ADMIN_PASS
//  (PHP function definitions global hoti hain - order matter nahi karta)
// ============================================================

// ============================================================
//  LIVE EDIT (Wix-style) - har element select/resize/move/color/anim/shadow/text
//  Devices: desktop / tablet / mobile (alag alag rules, media queries mein save)
// ============================================================
function gsLeSel($sel) {
    $sel = trim((string)$sel);
    if ($sel === '' || strlen($sel) > 400) return '';
    if (strpos($sel, ',') !== false) return '';
    if (preg_match('/[{};@\\\\<]|\/\*|url\s*\(/i', $sel)) return '';
    if (!preg_match('/^[a-zA-Z0-9_\-\s\.#:\[\]"\'=()>*]+$/', $sel)) return '';
    return $sel;
}
function gsLeAnim($name) {
    $map = array(
        'leShine'=>'leShine 2.4s ease-in-out infinite','lePulse'=>'lePulse 2s ease-in-out infinite',
        'leGlow'=>'leGlow 2.2s ease-in-out infinite','leFloat'=>'leFloat 3s ease-in-out infinite',
        'leBounce'=>'leBounce 2.2s infinite','leShake'=>'leShake 1.6s infinite',
        'leSpin'=>'leSpin 3s linear infinite','leFlip'=>'leFlip 3.2s ease-in-out infinite',
        'leSwing'=>'leSwing 2.4s ease-in-out infinite','leHeartbeat'=>'leHeartbeat 1.6s ease-in-out infinite',
        'leWobble'=>'leWobble 2.6s ease-in-out infinite','leFade'=>'leFade 2s ease-in-out infinite',
        'leZoom'=>'leZoom 2.6s ease-in-out infinite','leSlide'=>'leSlide 3s ease-in-out infinite',
        'leGradientMove'=>'leGradientMove 4s ease infinite','leBlink'=>'leBlink 1.2s steps(2,start) infinite',
        'leFadeUp1'=>'leFadeUp .9s ease both','leSlideL1'=>'leSlideInL .8s ease both','leSlideR1'=>'leSlideInR .8s ease both',
        'leZoomIn1'=>'leZoomIn .7s cubic-bezier(.2,.9,.3,1.2) both','leBounceIn1'=>'leBounceIn .95s ease both',
        'leReveal1'=>'leReveal 1.1s ease both','leTrack1'=>'leTracking 1s ease both',
        'leFadeUpR'=>'leFadeUp 2.4s ease infinite','leRevealR'=>'leReveal 2.8s ease infinite','leTrackR'=>'leTracking 3s ease infinite',
        'leTxtGlow'=>'leTxtGlow 2s ease-in-out infinite','leHue'=>'leHue 5s linear infinite',
        'le2Jelly'=>'le2Jelly 1.6s ease-in-out infinite','le2Rubber'=>'le2Rubber 1.4s ease infinite','le2Tada'=>'le2Tada 2s ease infinite','le2Buzz'=>'le2Buzz 1.1s ease-in-out infinite','le2Sheen'=>'le2Sheen 2.6s linear infinite','le2Border'=>'le2Border 1.8s ease-in-out infinite','le2Neon'=>'le2Neon 1.8s ease-in-out infinite','le2Ripple'=>'le2Ripple 1.6s ease-out infinite','le2Sway'=>'le2Sway 2.2s ease-in-out infinite','le2Pop3d'=>'le2Pop3d 2s ease-in-out infinite','le2Hue'=>'le2Hue 6s linear infinite','le2Breathe'=>'le2Breathe 2.4s ease-in-out infinite','le2Flick'=>'le2Flick 2.8s linear infinite','le2Wiggle'=>'le2Wiggle 1.6s ease-in-out infinite','le2Slidebg'=>'le2Slidebg 1.2s linear infinite',
        'none'=>'none',
    );
    return isset($map[$name]) ? $map[$name] : '';
}
function gsLeShadowList() {
    return array('none',
        '0 2px 6px rgba(0,0,0,.15)','0 6px 18px rgba(0,0,0,.22)','0 12px 34px rgba(0,0,0,.3)',
        '0 0 18px rgba(102,126,234,.8)','0 0 18px rgba(34,197,94,.8)','0 0 18px rgba(225,29,72,.8)',
        '0 0 22px rgba(14,165,233,.85)','0 0 20px rgba(250,204,21,.85)',
        'inset 0 2px 8px rgba(0,0,0,.25)','0 10px 0 rgba(0,0,0,.18)','0 0 0 3px rgba(102,126,234,.5)');
}
function gsLeTextShadowList() {
    return array('none',
        '1px 1px 2px rgba(0,0,0,.4)','2px 2px 4px rgba(0,0,0,.5)','0 0 8px rgba(102,126,234,.9)',
        '0 0 8px rgba(34,197,94,.9)','0 0 8px rgba(225,29,72,.9)','0 0 10px rgba(255,255,255,.9)',
        '3px 3px 0 rgba(0,0,0,.25)');
}
function gsLeVal($k, $v) {
    $k = strtolower(trim((string)$k));
    $v = trim((string)$v);
    if ($v === '' || strlen($v) > 300) return null;
    if (strpos($v, ';') !== false || strpos($v, '{') !== false || strpos($v, '}') !== false) return null;
    $sizeProps  = array('width','height','min-width','max-width','font-size','line-height','letter-spacing','padding','margin','margin-left','margin-right','border-radius','left','top');
    $colorProps = array('color','background-color','border-color');
    if (in_array($k, $sizeProps, true)) {
        if ($v === 'none' || $v === 'auto' || preg_match('/^-?[0-9]{1,6}(\.[0-9]{1,3})?(px|%|em|rem|vw|vh)?$/', $v)) return $v;
        if (($k === 'padding' || $k === 'margin') && preg_match('/^(-?[0-9]{1,4}(\.[0-9]{1,2})?(px|%|em|rem)?\s+){1,3}-?[0-9]{1,4}(\.[0-9]{1,2})?(px|%|em|rem)?$/', $v)) return $v;
        return null;
    }
    if (in_array($k, $colorProps, true)) {
        if ($v === 'transparent' || $v === 'currentColor') return $v;
        if (preg_match('/^#([0-9a-fA-F]{3}|[0-9a-fA-F]{4}|[0-9a-fA-F]{6}|[0-9a-fA-F]{8})$/', $v)) return $v;
        if (preg_match('/^rgba?\(\s*\d{1,3}\s*,\s*\d{1,3}\s*,\s*\d{1,3}\s*(,\s*(0|1|0?\.\d{1,3})\s*)?\)$/', $v)) return $v;
        return null;
    }
    if ($k === 'background') {
        if ($v === 'transparent') return $v;
        if (preg_match('/^#([0-9a-fA-F]{3}|[0-9a-fA-F]{6}|[0-9a-fA-F]{8})$/', $v)) return $v;
        if (preg_match('/^rgba?\(\s*\d{1,3}\s*,\s*\d{1,3}\s*,\s*\d{1,3}\s*(,\s*(0|1|0?\.\d{1,3})\s*)?\)$/', $v)) return $v;
        if (substr_count($v, '(') === 1 && substr_count($v, ')') === 1
            && preg_match('/^linear-gradient\([0-9a-zA-Z#,.%\s-]+\)$/', $v)) return $v;
        return null;
    }
    if ($k === 'animation')   { return gsLeAnim($v) !== '' ? $v : null; }
    if ($k === 'display')     { return in_array($v, array('none','block','inline-block','flex','inline-flex','grid'), true) ? $v : null; }
    if ($k === 'text-align')  { return in_array($v, array('left','center','right'), true) ? $v : null; }
    if ($k === 'font-weight') { return preg_match('/^(normal|bold|[1-9]00)$/', $v) ? $v : null; }
    if ($k === 'position')    { return $v === 'relative' ? $v : null; }
    if ($k === 'border') {
        if ($v === 'none') return $v;
        if (preg_match('/^[0-9]{1,2}(\.[0-9])?px\s+(solid|dashed|dotted|double)\s+(#[0-9a-fA-F]{3,8}|rgba?\([0-9,.\s]+\)|transparent|currentColor)$/', $v)) return $v;
        return null;
    }
    if ($k === 'text-transform') { return in_array($v, array('none','uppercase','lowercase','capitalize'), true) ? $v : null; }
    if ($k === 'font-family') {
        // sirf safe web-safe font stacks (no url/import) - injection se bachao
        if (preg_match('/^[a-zA-Z0-9 ,\"\'-]{1,120}$/', $v) && stripos($v,'url')===false && stripos($v,'expression')===false) return $v;
        return null;
    }
    if ($k === 'background-image') {
        if ($v === 'none') return $v;
        if (substr_count($v, '(') === substr_count($v, ')') && preg_match('/^(linear|radial)-gradient\([0-9a-zA-Z#,.%()\s-]+\)$/', $v)) return $v;
        return null;
    }
    if ($k === 'object-fit')  { return in_array($v, array('fill','cover','contain','none'), true) ? $v : null; }
    if ($k === 'object-position') { return in_array($v, array('center','top','bottom','left','right'), true) ? $v : null; }
    if ($k === 'background-size') { return in_array($v, array('200% 200%','cover','contain','100% 100%'), true) ? $v : null; }
    if ($k === 'background-clip' || $k === '-webkit-background-clip') { return $v === 'text' ? $v : null; }
    if ($k === 'box-shadow')  {
        if ($v === 'none' || in_array($v, gsLeShadowList(), true)) return $v;
        // generic safe: "Xpx Ypx [Bpx [Spx]] color" comma-separated (Style Showroom buttons)
        $parts = preg_split('/,(?![^(]*\))/', $v); // rgba() ke andar wale comma par na tootay
        $okSh = is_array($parts) && count($parts) <= 4;
        foreach ($parts as $pt) {
            $pt = trim($pt);
            if (!preg_match('/^(inset\s+)?(-?[0-9]{1,3}(\.[0-9])?(px)?\s+){1,3}(-?[0-9]{1,3}(\.[0-9])?(px)?\s+)?(#[0-9a-fA-F]{3,8}|rgba?\([0-9,.\s]+\))$/', $pt)) { $okSh = false; break; }
        }
        return $okSh ? $v : null;
    }
    if ($k === 'text-shadow') { return in_array($v, gsLeTextShadowList(), true) ? $v : null; }
    if ($k === 'grid-template-columns') { return preg_match('/^(none|repeat\([1-8],\s*(minmax\(0,\s*)?1fr\)?\))$/', $v) ? $v : null; }
    if ($k === 'flex-wrap') { return in_array($v, array('wrap','nowrap'), true) ? $v : null; }
    if ($k === 'gap') { return preg_match('/^[0-9]{1,3}px$/', $v) ? $v : null; }
    if ($k === 'flex') { return preg_match('/^[0-9]{1,3}(\.[0-9]{1,2})?\s+[0-9]{1,3}\s+(auto|[0-9]{1,4}px|[0-9]{1,3}%)$/', $v) ? $v : null; }
    if ($k === 'flex-direction') { return in_array($v, array('row','column'), true) ? $v : null; }
    if ($k === 'justify-content') { return in_array($v, array('flex-start','center','flex-end','space-between','space-around'), true) ? $v : null; }
    if ($k === 'align-items') { return in_array($v, array('flex-start','center','flex-end','stretch'), true) ? $v : null; }
    if ($k === 'overflow-x') { return in_array($v, array('auto','hidden','visible','scroll'), true) ? $v : null; }
    return null;
}
// Ek device-bucket ke rules clean karo
function gsLeCleanBucket($rules, $allowed) {
    $clean = array();
    if (!is_array($rules)) return $clean;
    foreach ($rules as $sel => $props) {
        $sel = gsLeSel($sel);
        if ($sel === '' || !is_array($props)) continue;
        $cp = array();
        foreach ($props as $k => $v) {
            $k = strtolower(trim((string)$k));
            if (!in_array($k, $allowed, true)) continue;
            $cv = gsLeVal($k, $v);
            if ($cv !== null) $cp[$k] = $cv;
        }
        if (!empty($cp)) $clean[$sel] = $cp;
        if (count($clean) >= 250) break;
    }
    return $clean;
}
// Sab allowed CSS props (save + template dono jagah use hota hai)
function gsLeAllowedProps() {
    return array('width','height','min-width','max-width','font-size','line-height','letter-spacing','padding','margin','margin-left','margin-right','border-radius','color','background','background-color','border-color','display','font-weight','text-align','animation','position','left','top','object-fit','object-position','background-size','background-clip','-webkit-background-clip','box-shadow','text-shadow','grid-template-columns','flex-wrap','gap','flex','flex-direction','justify-content','align-items','overflow-x','border','text-transform','background-image','font-family');
}
// Device bucket keys (custom alag handle hota hai)
function gsLeBucketKeys() { return array('desktop','tablet','mobile','phoneL','phoneM','phoneS'); }
// Poore rules object (sab devices + custom widths) ko clean karo
function gsLeCleanAllBuckets($rules, $allowed) {
    if (!is_array($rules)) $rules = array();
    $isNested = false;
    foreach (array_merge(gsLeBucketKeys(), array('custom')) as $bk) { if (isset($rules[$bk])) { $isNested = true; break; } }
    if (!$isNested) $rules = array('desktop' => $rules); // purana flat format = desktop
    $clean = array();
    foreach (gsLeBucketKeys() as $bk) { $clean[$bk] = gsLeCleanBucket(isset($rules[$bk]) ? $rules[$bk] : array(), $allowed); }
    $clean['custom'] = array();
    if (isset($rules['custom']) && is_array($rules['custom'])) {
        $n = 0;
        foreach ($rules['custom'] as $w => $cr) {
            $wi = (int)$w;
            if ($wi < 240 || $wi > 1600) continue;
            $cb = gsLeCleanBucket($cr, $allowed);
            if (!empty($cb)) { $clean['custom'][(string)$wi] = $cb; $n++; }
            if ($n >= 12) break;
        }
    }
    return $clean;
}
function gsLeRuleCount($cleanRules) {
    $rc = 0;
    foreach (gsLeBucketKeys() as $bk) { if (isset($cleanRules[$bk])) $rc += count($cleanRules[$bk]); }
    if (isset($cleanRules['custom']) && is_array($cleanRules['custom'])) { foreach ($cleanRules['custom'] as $cb) $rc += count($cb); }
    return $rc;
}
// LIVE EDIT: per-post overrides (device-wise CSS + texts) save + regenerate
function gsSaveLiveCss() {
    if (empty($_SESSION['gs_admin'])) out(false, 'Sirf admin', array());
    $slug = isset($_POST['slug']) ? preg_replace('/[^a-z0-9_-]/', '', strtolower(trim($_POST['slug']))) : '';
    if ($slug === '') out(false, 'Slug missing', array());
    $rulesRaw = isset($_POST['rules_b64']) ? base64_decode($_POST['rules_b64'], true) : (isset($_POST['rules']) ? $_POST['rules'] : null);
    $rules = ($rulesRaw !== null && $rulesRaw !== false) ? json_decode($rulesRaw, true) : null;
    if (!is_array($rules)) $rules = array();
    $textsRaw = isset($_POST['texts_b64']) ? base64_decode($_POST['texts_b64'], true) : (isset($_POST['texts']) ? $_POST['texts'] : null);
    $texts = ($textsRaw !== null && $textsRaw !== false) ? json_decode($textsRaw, true) : null;
    if (!is_array($texts)) $texts = array();
    $allowed = gsLeAllowedProps();
    // naya format: {desktop,tablet,mobile,phoneL,phoneM,phoneS,custom:{width:{...}}} - purana flat bhi accept (desktop ban jata)
    $cleanRules = gsLeCleanAllBuckets($rules, $allowed);
    $cleanTxt = array();
    foreach ($texts as $sel => $htmlv) {
        $sel = gsLeSel($sel);
        if ($sel === '') continue;
        $htmlv = (string)$htmlv;
        if (strlen($htmlv) > 8000) $htmlv = substr($htmlv, 0, 8000);
        $cleanTxt[$sel] = gsSanitizeHtml($htmlv);
        if (count($cleanTxt) >= 100) break;
    }
    $posts = loadPosts();
    $idx = -1;
    for ($i = 0; $i < count($posts); $i++) { if (isset($posts[$i]['slug']) && $posts[$i]['slug'] === $slug) { $idx = $i; break; } }
    if ($idx < 0) out(false, 'Post nahi mila', array());
    $page = (isset($_POST['page']) && $_POST['page'] === 'order') ? 'order' : 'product';
    // -- Add-elements (naye box/button/img/popup) + logo --
    $addsRaw = isset($_POST['adds_b64']) ? base64_decode($_POST['adds_b64'], true) : (isset($_POST['adds']) ? $_POST['adds'] : null);
    $adds = ($addsRaw !== null && $addsRaw !== false) ? json_decode($addsRaw, true) : null;
    $cleanAdds = gsLeCleanAdds(is_array($adds) ? $adds : array());
    if ($page === 'order') {
        $posts[$idx]['order_css'] = $cleanRules;
        $posts[$idx]['order_txt'] = $cleanTxt;
        $posts[$idx]['order_add'] = $cleanAdds;
    } else {
        $posts[$idx]['live_css'] = $cleanRules;
        $posts[$idx]['live_txt'] = $cleanTxt;
        $posts[$idx]['live_add'] = $cleanAdds;
        if (isset($_POST['logo_svg'])) {
            $lg = preg_replace('/[^a-z0-9_]/', '', strtolower($_POST['logo_svg']));
            $lib = gsLeSvgLib();
            $posts[$idx]['logo_svg'] = isset($lib[$lg]) ? $lg : '';
        }
    }
    savePosts($posts);
    if ($page === 'order') {
        // order page inline render hota hai - regen ki zarurat nahi
        $rc = gsLeRuleCount($cleanRules);
        out(true, 'Order form changes save ho gaye', array('slug' => $slug, 'rules' => $rc, 'texts' => count($cleanTxt)));
    }
    $dirs = gsAllPostDirs($slug);
    $ok = true; $errs = array();
    foreach ($dirs as $d) { $r = generateHTML($posts[$idx], $d); if ($r !== true) { $ok = false; $errs[] = $r; } }
    $rc = gsLeRuleCount($cleanRules);
    if ($ok) out(true, 'Live changes save ho gaye', array('slug' => $slug, 'rules' => $rc, 'texts' => count($cleanTxt)));
    out(false, 'Save hua par regen fail: ' . implode('; ', $errs), array());
}
// LIVE EDIT: current saved rules/texts wapas do (editor fresh load ke liye)
function gsGetLiveCss() {
    if (empty($_SESSION['gs_admin'])) out(false, 'Sirf admin', array());
    $slug = isset($_POST['slug']) ? preg_replace('/[^a-z0-9_-]/', '', strtolower(trim($_POST['slug']))) : '';
    if ($slug === '') out(false, 'Slug missing', array());
    $posts = loadPosts();
    $page = (isset($_POST['page']) && $_POST['page'] === 'order') ? 'order' : 'product';
    foreach ($posts as $p) {
        if (isset($p['slug']) && $p['slug'] === $slug) {
            if ($page === 'order') {
                $lc = (isset($p['order_css']) && is_array($p['order_css'])) ? $p['order_css'] : array();
                $lt = (isset($p['order_txt']) && is_array($p['order_txt'])) ? $p['order_txt'] : array();
                $la = (isset($p['order_add']) && is_array($p['order_add'])) ? $p['order_add'] : array();
            } else {
                $lc = (isset($p['live_css']) && is_array($p['live_css'])) ? $p['live_css'] : array();
                $lt = (isset($p['live_txt']) && is_array($p['live_txt'])) ? $p['live_txt'] : array();
                $la = (isset($p['live_add']) && is_array($p['live_add'])) ? $p['live_add'] : array();
            }
            out(true, 'ok', array('live_css' => (object)$lc, 'live_txt' => (object)$lt, 'live_add' => array_values($la), 'logo_svg' => (isset($p['logo_svg']) ? (string)$p['logo_svg'] : ''), 'pay_cod' => (!isset($p['pay_cod']) || $p['pay_cod']), 'pay_cc' => !empty($p['pay_cc'])));
        }
    }
    out(false, 'Post nahi mila', array());
}

// LIVE EDIT: saved changes clear karo (ek post ya sab)
function gsClearLiveCss() {
    if (empty($_SESSION['gs_admin'])) out(false, 'Sirf admin', array());
    $scope = isset($_POST['scope']) ? $_POST['scope'] : 'one';
    $posts = loadPosts();
    $n = 0;
    if ($scope === 'all') {
        for ($i = 0; $i < count($posts); $i++) {
            $had = false;
            foreach (array('live_css','live_txt','order_css','order_txt','live_add','order_add','logo_svg') as $kk) {
                if (isset($posts[$i][$kk])) { unset($posts[$i][$kk]); $had = true; }
            }
            if ($had) $n++;
        }
        savePosts($posts);
        // sab product pages regenerate
        for ($i = 0; $i < count($posts); $i++) {
            if (isset($posts[$i]['slug'])) {
                $dirs = gsAllPostDirs($posts[$i]['slug']);
                foreach ($dirs as $d) { generateHTML($posts[$i], $d); }
            }
        }
        out(true, $n . ' posts ke live changes clear ho gaye', array('count' => $n));
    }
    $slug = isset($_POST['slug']) ? preg_replace('/[^a-z0-9_-]/', '', strtolower(trim($_POST['slug']))) : '';
    if ($slug === '') out(false, 'Slug missing', array());
    $idx = -1;
    for ($i = 0; $i < count($posts); $i++) { if (isset($posts[$i]['slug']) && $posts[$i]['slug'] === $slug) { $idx = $i; break; } }
    if ($idx < 0) out(false, 'Post nahi mila', array());
    foreach (array('live_css','live_txt','order_css','order_txt','live_add','order_add','logo_svg') as $kk) { unset($posts[$idx][$kk]); }
    savePosts($posts);
    $dirs = gsAllPostDirs($slug);
    foreach ($dirs as $d) { generateHTML($posts[$idx], $d); }
    out(true, 'Is post ke live changes clear ho gaye', array('slug' => $slug));
}

// Ek bucket -> CSS declarations
function gsLeBucketCss($bucket) {
    $out = '';
    if (!is_array($bucket)) return $out;
    foreach ($bucket as $sel => $props) {
        if (!is_array($props) || empty($props)) continue;
        $sel = gsLeSel($sel);
        if ($sel === '') continue;
        $decl = '';
        foreach ($props as $k => $v) {
            $k = strtolower(trim((string)$k));
            $cv = gsLeVal($k, $v);
            if ($cv === null) continue;
            if ($k === 'animation') {
                if (in_array($cv, array('leGradientMove','le2Sheen'), true)) $decl .= 'background-size:200% 200% !important;';
                $cv = gsLeAnim($cv);
            }
            $decl .= $k . ':' . $cv . ' !important;';
        }
        if ($decl !== '') $out .= $sel . '{' . $decl . '}';
    }
    return $out;
}
// live_css -> final CSS (desktop + tablet/mobile media queries)
function gsBuildLiveCss($p) {
    if (empty($p['live_css']) || !is_array($p['live_css'])) return '';
    $lc = $p['live_css'];
    $isNested = false;
    foreach (array('desktop','tablet','mobile','phoneL','phoneM','phoneS','custom') as $bkk) { if (isset($lc[$bkk])) { $isNested = true; break; } }
    if (!$isNested) $lc = array('desktop' => $lc);
    $out = gsLeBucketCss(isset($lc['desktop']) ? $lc['desktop'] : array());
    $tab = gsLeBucketCss(isset($lc['tablet']) ? $lc['tablet'] : array());
    $mob = gsLeBucketCss(isset($lc['mobile']) ? $lc['mobile'] : array());
    $pl  = gsLeBucketCss(isset($lc['phoneL']) ? $lc['phoneL'] : array());
    $pm  = gsLeBucketCss(isset($lc['phoneM']) ? $lc['phoneM'] : array());
    $ps  = gsLeBucketCss(isset($lc['phoneS']) ? $lc['phoneS'] : array());
    if ($tab !== '') $out .= '@media(max-width:900px){' . $tab . '}';
    if ($mob !== '') $out .= '@media(max-width:600px){' . $mob . '}';
    // Har phone size ka apna EXCLUSIVE range - Phone L edit sirf Phone L par lagta hai
    if ($pl  !== '') $out .= '@media(min-width:401px) and (max-width:600px){' . $pl . '}';
    if ($pm  !== '') $out .= '@media(min-width:371px) and (max-width:400px){' . $pm . '}';
    if ($ps  !== '') $out .= '@media(max-width:370px){' . $ps . '}';
    // Custom widths (e.g. 319px) - bade se chhote, taake chhota override kare (responsive cascade)
    if (isset($lc['custom']) && is_array($lc['custom'])) {
        $ws = array();
        foreach ($lc['custom'] as $w => $cr) { $wi = (int)$w; if ($wi >= 240 && $wi <= 1600) $ws[$wi] = $cr; }
        krsort($ws);
        foreach ($ws as $wi => $cr) {
            $cb = gsLeBucketCss($cr);
            if ($cb !== '') $out .= '@media(max-width:' . $wi . 'px){' . $cb . '}';
        }
    }
    return $out;
}

// ============================================================
//  DESIGN TEMPLATES (Live Edit) - editor ke andar se save/apply
//  data/le_templates.json : [{id,name,created,css:{buckets},txt:{}}]
//  Default template settings.json['default_le_template'] mein
// ============================================================
function gsLeTplFile() { return GS_DATA('le_templates.json'); }
function gsLeTplLoad() { $f = gsLeTplFile(); if (file_exists($f)) { $d = json_decode(file_get_contents($f), true); if (is_array($d)) return $d; } return array(); }
function gsLeTplStore($t) { @file_put_contents(gsLeTplFile(), json_encode(array_values($t), JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES|JSON_PRETTY_PRINT)); }
function gsLeTplFind($id) { foreach (gsLeTplLoad() as $t) { if (isset($t['id']) && $t['id'] === $id) return $t; } return null; }
// Naye/edit post par template ke rules lagao (helper)
function gsLeTplApplyToPost(&$post, $tplId) {
    $t = gsLeTplFind($tplId);
    if (!$t) return false;
    if (!empty($t['css']) && is_array($t['css'])) $post['live_css'] = $t['css'];
    if (!empty($t['txt']) && is_array($t['txt'])) $post['live_txt'] = $t['txt'];
    if (!empty($t['adds']) && is_array($t['adds'])) $post['live_add'] = $t['adds'];
    if (isset($t['logo']) && $t['logo'] !== '') $post['logo_svg'] = $t['logo'];
    return true;
}
function gsLeTplSave() {
    if (empty($_SESSION['gs_admin'])) out(false, 'Sirf admin', array());
    $name = trim(isset($_POST['name']) ? $_POST['name'] : '');
    if ($name === '' || strlen($name) > 60) out(false, 'Template ka naam do (max 60)', array());
    $rulesRawT = isset($_POST['rules_b64']) ? base64_decode($_POST['rules_b64'], true) : (isset($_POST['rules']) ? $_POST['rules'] : null);
    $rules = ($rulesRawT !== null && $rulesRawT !== false) ? json_decode($rulesRawT, true) : null;
    if (!is_array($rules)) $rules = array();
    $css = gsLeCleanAllBuckets($rules, gsLeAllowedProps());
    $txt = array();
    if (isset($_POST['include_txt']) && $_POST['include_txt'] === '1' && (isset($_POST['texts']) || isset($_POST['texts_b64']))) {
        $txRawT = isset($_POST['texts_b64']) ? base64_decode($_POST['texts_b64'], true) : $_POST['texts'];
        $tx = ($txRawT !== false && $txRawT !== null) ? json_decode($txRawT, true) : null;
        if (is_array($tx)) {
            foreach ($tx as $sel => $htmlv) {
                $sel = gsLeSel($sel);
                if ($sel === '') continue;
                $htmlv = (string)$htmlv;
                if (strlen($htmlv) > 8000) $htmlv = substr($htmlv, 0, 8000);
                $txt[$sel] = gsSanitizeHtml($htmlv);
                if (count($txt) >= 100) break;
            }
        }
    }
    // Adds (naye elements) + animated logo bhi template ka hissa
    $addsRawT = isset($_POST['adds_b64']) ? base64_decode($_POST['adds_b64'], true) : (isset($_POST['adds']) ? $_POST['adds'] : null);
    $addsIn = ($addsRawT !== null && $addsRawT !== false) ? json_decode($addsRawT, true) : null;
    $adds = gsLeCleanAdds(is_array($addsIn) ? $addsIn : array());
    $logo = '';
    if (isset($_POST['logo_svg'])) {
        $lg = preg_replace('/[^a-z0-9_]/', '', strtolower($_POST['logo_svg']));
        $lib = gsLeSvgLib();
        if (isset($lib[$lg])) $logo = $lg;
    }
    $tpls = gsLeTplLoad();
    $id = 'letpl_' . substr(md5($name . microtime()), 0, 8);
    foreach ($tpls as $k => $t) { if (isset($t['name']) && strtolower($t['name']) === strtolower($name)) { $id = $t['id']; unset($tpls[$k]); break; } }
    $tpls[] = array('id' => $id, 'name' => $name, 'created' => date('Y-m-d H:i'), 'css' => $css, 'txt' => $txt, 'adds' => $adds, 'logo' => $logo);
    gsLeTplStore($tpls);
    out(true, 'Design template save ho gaya: ' . $name, array('id' => $id, 'rules' => gsLeRuleCount($css)));
}
function gsLeTplList() {
    if (empty($_SESSION['gs_admin'])) out(false, 'Sirf admin', array());
    $s = gsLoadSettings();
    $def = isset($s['default_le_template']) ? $s['default_le_template'] : '';
    $outT = array();
    foreach (gsLeTplLoad() as $t) {
        $outT[] = array('id' => $t['id'], 'name' => $t['name'], 'created' => isset($t['created']) ? $t['created'] : '',
                        'rules' => gsLeRuleCount(isset($t['css']) ? $t['css'] : array()),
                        'has_txt' => !empty($t['txt']), 'has_adds' => !empty($t['adds']), 'logo' => (isset($t['logo']) ? (string)$t['logo'] : ''));
    }
    out(true, 'ok', array('templates' => $outT, 'default_id' => $def));
}
function gsLeTplGet() {
    if (empty($_SESSION['gs_admin'])) out(false, 'Sirf admin', array());
    $id = isset($_POST['id']) ? preg_replace('/[^a-z0-9_]/', '', $_POST['id']) : '';
    $t = gsLeTplFind($id);
    if (!$t) out(false, 'Template nahi mila', array());
    out(true, 'ok', array('id' => $t['id'], 'name' => $t['name'],
        'css' => (object)(isset($t['css']) ? $t['css'] : array()),
        'txt' => (object)(isset($t['txt']) ? $t['txt'] : array()),
        'adds' => array_values(isset($t['adds']) && is_array($t['adds']) ? $t['adds'] : array()),
        'logo' => (isset($t['logo']) ? (string)$t['logo'] : '')));
}
function gsLeTplDelete() {
    if (empty($_SESSION['gs_admin'])) out(false, 'Sirf admin', array());
    $id = isset($_POST['id']) ? preg_replace('/[^a-z0-9_]/', '', $_POST['id']) : '';
    $tpls = gsLeTplLoad();
    $new = array(); $found = false;
    foreach ($tpls as $t) { if (isset($t['id']) && $t['id'] === $id) { $found = true; continue; } $new[] = $t; }
    if (!$found) out(false, 'Template nahi mila', array());
    gsLeTplStore($new);
    $s = gsLoadSettings();
    if (isset($s['default_le_template']) && $s['default_le_template'] === $id) { $s['default_le_template'] = ''; gsSaveSettings($s); }
    out(true, 'Template delete ho gaya', array());
}
function gsLeTplDefault() {
    if (empty($_SESSION['gs_admin'])) out(false, 'Sirf admin', array());
    $id = isset($_POST['id']) ? preg_replace('/[^a-z0-9_]/', '', $_POST['id']) : '';
    if ($id !== '' && !gsLeTplFind($id)) out(false, 'Template nahi mila', array());
    $s = gsLoadSettings();
    $s['default_le_template'] = $id;
    gsSaveSettings($s);
    out(true, $id === '' ? 'Default template hata diya' : 'Default template set ho gaya', array('default_id' => $id));
}

// ============================================================
//  LIVE EDIT EXTRAS: Animated SVG Logo Library (60+), Popup/Box
//  CSS, aur "Add elements" sanitizer
// ============================================================
// Shared CSS: logo animations + popup + added box/button styles
function gsLeExtraCss() {
    return '.gs-lelogo{display:inline-flex;align-items:center;line-height:0}'
    . '.gs-lelogo svg{width:40px;height:40px;display:block;overflow:visible}'
    . '.gs-lelogo svg .gla{transform-box:fill-box;transform-origin:center}'
    . '.glSpin{animation:gslSpin 9s linear infinite}.glSpinF{animation:gslSpin 3s linear infinite}'
    . '.glFloat{animation:gslFloat 3.2s ease-in-out infinite}.glPulse{animation:gslPulse 2.4s ease-in-out infinite}'
    . '.glBeat{animation:gslBeat 1.6s ease-in-out infinite}.glSwing{animation:gslSwing 2.8s ease-in-out infinite}'
    . '.glShake{animation:gslShake 2s ease-in-out infinite}.glBlink{animation:gslBlink 2s ease-in-out infinite}'
    . '.glFly{animation:gslFly 3.8s ease-in-out infinite}.glRock{animation:gslRock 2.8s ease-in-out infinite}'
    . '.glOrb{animation:gslSpin 6s linear infinite;transform-origin:24px 24px !important;transform-box:view-box !important}'
    . '.glDash{stroke-dasharray:5 5;animation:gslDash 1.4s linear infinite}'
    . '.glD1{animation-delay:.4s}.glD2{animation-delay:.8s}.glD3{animation-delay:1.2s}'
    . '@keyframes gslSpin{to{transform:rotate(360deg)}}'
    . '@keyframes gslFloat{0%,100%{transform:translateY(0)}50%{transform:translateY(-3px)}}'
    . '@keyframes gslPulse{0%,100%{transform:scale(1)}50%{transform:scale(1.06)}}'
    . '@keyframes gslBeat{0%,30%,100%{transform:scale(1)}12%{transform:scale(1.13)}}'
    . '@keyframes gslSwing{0%,100%{transform:rotate(-6deg)}50%{transform:rotate(6deg)}}'
    . '@keyframes gslShake{0%,100%{transform:translateX(0)}25%{transform:translateX(-1.5px)}75%{transform:translateX(1.5px)}}'
    . '@keyframes gslBlink{0%,100%{opacity:1}50%{opacity:.35}}'
    . '@keyframes gslFly{0%,100%{transform:translate(-4px,1.5px)}50%{transform:translate(4px,-2px)}}'
    . '@keyframes gslRock{0%,100%{transform:rotate(0)}30%{transform:rotate(-8deg)}70%{transform:rotate(6deg)}}'
    . '@keyframes gslDash{to{stroke-dashoffset:-20}}'
    /* -- Added elements (Add panel) -- */
    . '.gs-lebox{background:#fff;border:1px solid #e4e6f0;border-radius:12px;padding:16px;margin:14px auto;max-width:640px;box-shadow:0 6px 20px rgba(30,30,60,.08)}'
    . '.gs-lebtn{display:inline-block;background:linear-gradient(135deg,#667eea,#764ba2);color:#fff !important;border:none;padding:11px 22px;border-radius:10px;font-weight:700;font-size:14px;cursor:pointer;box-shadow:0 6px 18px rgba(102,126,234,.4);text-decoration:none;white-space:nowrap;flex-shrink:0;box-sizing:border-box}'
    . '.gs-leimg{max-width:100%;height:auto;border-radius:10px;display:block;margin:10px auto}'
    /* ===== ALERTS (element ke neeche inline note) - compact, click-to-show, 18 designs ===== */
    . '.gs-lealert{display:inline-flex;align-items:center;gap:8px;padding:7px 12px;border-radius:9px;margin:7px 0;font-size:12.5px;font-weight:600;line-height:1.35;font-family:system-ui,-apple-system,"Segoe UI",sans-serif;box-sizing:border-box;max-width:100%}'
    . '.gs-lealert .gs-la-ico{flex:0 0 auto;width:18px;height:18px;display:flex;align-items:center;justify-content:center;font-size:11px;border-radius:50%}'
    . '.gs-lealert .gs-la-tx{flex:1 1 auto;min-width:0}'
    . '@keyframes gsLaPulse{0%,100%{opacity:1}50%{opacity:.72}}'
    . '@keyframes gsLaAurora{0%{background-position:0% 50%}50%{background-position:100% 50%}100%{background-position:0% 50%}}'
    . '@keyframes gsLaPop{from{opacity:0;transform:translateY(-8px) scale(.96)}to{opacity:1;transform:translateY(0) scale(1)}}'
    /* customer page par by default HIDDEN - trigger click par show (soft). Editor mein hamesha dikhe. */
    . '.gs-lealert[data-la-for]{display:none}'
    . '.gs-lealert[data-la-for].gs-la-show{display:inline-flex;animation:gsLaPop .34s cubic-bezier(.2,.9,.3,1.25)}'
    . '.gs-lealert.la-anim{animation:gsLaPop .34s cubic-bezier(.2,.9,.3,1.25)}'
    /* 1 Ocean */
    . '.gs-lealert.la-ocean{background:linear-gradient(135deg,#2193b0,#6dd5ed);color:#fff;box-shadow:0 5px 14px rgba(33,147,176,.32)}'
    . '.gs-lealert.la-ocean .gs-la-ico{background:rgba(255,255,255,.25);color:#fff}'
    /* 2 Sunset */
    . '.gs-lealert.la-sunset{background:linear-gradient(135deg,#ff512f,#dd2476);color:#fff;box-shadow:0 5px 14px rgba(221,36,118,.32)}'
    . '.gs-lealert.la-sunset .gs-la-ico{background:rgba(255,255,255,.25);color:#fff}'
    /* 3 Emerald */
    . '.gs-lealert.la-emerald{background:linear-gradient(135deg,#11998e,#38ef7d);color:#fff;box-shadow:0 5px 14px rgba(17,153,142,.32)}'
    . '.gs-lealert.la-emerald .gs-la-ico{background:rgba(255,255,255,.25);color:#fff}'
    /* 4 Royal */
    . '.gs-lealert.la-royal{background:linear-gradient(135deg,#8e2de2,#4a00e0);color:#fff;box-shadow:0 5px 14px rgba(78,0,224,.35)}'
    . '.gs-lealert.la-royal .gs-la-ico{background:rgba(255,255,255,.22);color:#fff}'
    /* 5 Fire (pulsing) */
    . '.gs-lealert.la-fire{background:linear-gradient(135deg,#f12711,#f5af19);color:#fff;box-shadow:0 5px 14px rgba(241,39,17,.35)}'
    . '.gs-lealert.la-fire .gs-la-ico{background:rgba(255,255,255,.28);color:#fff}'
    /* 6 Midnight (dark, neon border) */
    . '.gs-lealert.la-midnight{background:#0f172a;color:#e2e8f0;border:1px solid #334155;box-shadow:0 5px 14px rgba(0,0,0,.45)}'
    . '.gs-lealert.la-midnight .gs-la-ico{background:#1e293b;color:#38bdf8}'
    /* 7 Aurora (animated gradient) */
    . '.gs-lealert.la-aurora{background:linear-gradient(270deg,#7f5af0,#2cb1bc,#e24bd8,#7f5af0);background-size:300% 300%;color:#fff;box-shadow:0 5px 16px rgba(127,90,240,.35);animation:gsLaAurora 8s ease infinite}'
    . '.gs-lealert.la-aurora .gs-la-ico{background:rgba(255,255,255,.25);color:#fff}'
    /* 8 Gold Lux (dark + gold) */
    . '.gs-lealert.la-gold{background:linear-gradient(135deg,#1a1408,#0d0a04);color:#f5e9c9;border:1px solid rgba(212,175,55,.5);box-shadow:0 5px 14px rgba(0,0,0,.45)}'
    . '.gs-lealert.la-gold .gs-la-ico{background:linear-gradient(135deg,#f7ef8a,#bf953f);color:#3a2c00}'
    /* 9 Sky Glass (frosted) */
    . '.gs-lealert.la-sky{background:rgba(56,189,248,.16);color:#075985;border:1px solid rgba(56,189,248,.45);backdrop-filter:blur(8px)}'
    . '.gs-lealert.la-sky .gs-la-ico{background:#0ea5e9;color:#fff}'
    /* 10 Candy (bright, round) */
    . '.gs-lealert.la-candy{background:linear-gradient(135deg,#ff6ec4,#7873f5);color:#fff;border-radius:22px;box-shadow:0 5px 16px rgba(120,115,245,.35)}'
    . '.gs-lealert.la-candy .gs-la-ico{background:rgba(255,255,255,.28);color:#fff}'
    /* 11 Slate (clean light) */
    . '.gs-lealert.la-slate{background:#f1f5f9;color:#334155;border:1px solid #e2e8f0}'
    . '.gs-lealert.la-slate .gs-la-ico{background:#64748b;color:#fff}'
    /* 12 Amber (warning) */
    . '.gs-lealert.la-amber{background:#fffbeb;color:#92400e;border:1px solid #fde68a}'
    . '.gs-lealert.la-amber .gs-la-ico{background:#f59e0b;color:#fff}'
    /* 13 Rose (soft red) */
    . '.gs-lealert.la-rose{background:#fff1f2;color:#9f1239;border:1px solid #fecdd3}'
    . '.gs-lealert.la-rose .gs-la-ico{background:#f43f5e;color:#fff}'
    /* 14 Mint (soft green) */
    . '.gs-lealert.la-mint{background:#f0fdf4;color:#166534;border:1px solid #bbf7d0}'
    . '.gs-lealert.la-mint .gs-la-ico{background:#22c55e;color:#fff}'
    /* 15 Indigo solid */
    . '.gs-lealert.la-indigo{background:linear-gradient(135deg,#4f46e5,#7c3aed);color:#fff;box-shadow:0 5px 14px rgba(79,70,229,.32)}'
    . '.gs-lealert.la-indigo .gs-la-ico{background:rgba(255,255,255,.25);color:#fff}'
    /* 16 Teal solid */
    . '.gs-lealert.la-teal{background:linear-gradient(135deg,#0d9488,#14b8a6);color:#fff;box-shadow:0 5px 14px rgba(13,148,136,.32)}'
    . '.gs-lealert.la-teal .gs-la-ico{background:rgba(255,255,255,.25);color:#fff}'
    /* 17 Neon Cyber (dark + cyan glow) */
    . '.gs-lealert.la-neon{background:#0f0c29;color:#22d3ee;border:1px solid #22d3ee;box-shadow:0 0 14px rgba(34,211,238,.4)}'
    . '.gs-lealert.la-neon .gs-la-ico{background:rgba(34,211,238,.18);color:#67e8f9}'
    /* 18 Peach */
    . '.gs-lealert.la-peach{background:linear-gradient(135deg,#ffecd2,#fcb69f);color:#7c2d12;box-shadow:0 5px 14px rgba(252,182,159,.4)}'
    . '.gs-lealert.la-peach .gs-la-ico{background:rgba(124,45,18,.15);color:#7c2d12}'
    /* ===== BASIC (Bootstrap-type) alerts - soft bg + border, no gradient/shadow ===== */
    . '.gs-lealert.la-bs{box-shadow:none;font-weight:500}'
    /* Info (blue) */
    . '.gs-lealert.la-bs-info{background:#cff4fc;color:#055160;border:1px solid #b6effb;box-shadow:none;font-weight:500}'
    . '.gs-lealert.la-bs-info .gs-la-ico{background:#0dcaf0;color:#fff}'
    /* Success (green) */
    . '.gs-lealert.la-bs-success{background:#d1e7dd;color:#0f5132;border:1px solid #badbcc;box-shadow:none;font-weight:500}'
    . '.gs-lealert.la-bs-success .gs-la-ico{background:#198754;color:#fff}'
    /* Warning (yellow - jaisa "Not available" wala) */
    . '.gs-lealert.la-bs-warning{background:#fff3cd;color:#664d03;border:1px solid #ffecb5;box-shadow:none;font-weight:500}'
    . '.gs-lealert.la-bs-warning .gs-la-ico{background:#ffc107;color:#664d03}'
    /* Danger (red) */
    . '.gs-lealert.la-bs-danger{background:#f8d7da;color:#842029;border:1px solid #f5c2c7;box-shadow:none;font-weight:500}'
    . '.gs-lealert.la-bs-danger .gs-la-ico{background:#dc3545;color:#fff}'
    /* Primary (indigo) */
    . '.gs-lealert.la-bs-primary{background:#cfe2ff;color:#084298;border:1px solid #b6d4fe;box-shadow:none;font-weight:500}'
    . '.gs-lealert.la-bs-primary .gs-la-ico{background:#0d6efd;color:#fff}'
    /* Secondary/Light (grey) */
    . '.gs-lealert.la-bs-light{background:#f8f9fa;color:#495057;border:1px solid #e9ecef;box-shadow:none;font-weight:500}'
    . '.gs-lealert.la-bs-light .gs-la-ico{background:#6c757d;color:#fff}'
    /* Dark */
    . '.gs-lealert.la-bs-dark{background:#d3d3d4;color:#141619;border:1px solid #bcbebf;box-shadow:none;font-weight:500}'
    . '.gs-lealert.la-bs-dark .gs-la-ico{background:#212529;color:#fff}'
    . '[data-le-href]{cursor:pointer}'
    /* -- Popup (Bootstrap modal jaisa: header / body / footer) -- */
    . '.gs-lepop{position:fixed;inset:0;z-index:99990;display:none;align-items:center;justify-content:center;padding:18px}'
    . '.gs-lepop.on{display:flex}'
    . '.gs-lepop-bg{position:absolute;inset:0;background:rgba(15,18,30,.62)}'
    . '.gs-lepop-card{position:relative;background:#fff;border-radius:14px;max-width:460px;width:100%;max-height:82vh;overflow:auto;padding:0;box-shadow:0 24px 70px rgba(0,0,0,.4);animation:gsLePopIn .28s cubic-bezier(.2,.9,.3,1.2)}'
    . '@keyframes gsLePopIn{from{transform:translateY(16px) scale(.96);opacity:0}to{transform:none;opacity:1}}'
    . '.gs-lepop-head{display:flex;align-items:center;justify-content:space-between;gap:10px;padding:15px 18px;border-bottom:1px solid #eceef5}'
    . '.gs-lepop-head h4,.gs-lepop-head h3{margin:0;font-size:17px}'
    . '.gs-lepop-body{padding:16px 18px}'
    . '.gs-lepop-foot{padding:13px 18px;border-top:1px solid #eceef5;text-align:right}'
    . '.gs-lepop-x{border:none;background:#f1f2f7;width:30px;height:30px;border-radius:50%;font-size:16px;cursor:pointer;color:#555;line-height:1;flex:0 0 auto}'
    /* -- Product mini card (Add > Product) -- */
    . '.gs-leprod{background:#fff;border:1px solid #e7e9f2;border-radius:14px;padding:12px;max-width:230px;margin:12px auto;text-align:center;box-shadow:0 8px 22px rgba(30,30,60,.10)}'
    . '.gs-leprod img{width:100%;height:140px;object-fit:cover;border-radius:10px;display:block;margin:0 0 9px}'
    . '.gs-leprod-t{font-weight:800;font-size:14.5px;color:#232742;margin:0 0 3px;line-height:1.35}'
    . '.gs-leprod-p{color:#667eea;font-weight:800;font-size:15px;margin:0 0 9px}'
    . '.gs-leprod .gs-lebtn{padding:9px 14px;font-size:13px;display:block}'
    . '.gs-lepop .gs-leprod{max-width:100%;margin:8px 0}'
    /* -- Popup ke 48 styles (class root par) -- */
    . '.gs-lepop.ps-dark .gs-lepop-card{background:#1c2133;color:#e8ecff}'
    . '.gs-lepop.ps-dark .gs-lepop-head,.gs-lepop.ps-dark .gs-lepop-foot{border-color:#2e3852}'
    . '.gs-lepop.ps-dark .gs-lepop-x{background:#2c3550;color:#cdd4ee}'
    . '.gs-lepop.ps-grad .gs-lepop-head{background:linear-gradient(135deg,#667eea,#764ba2);border-bottom:none;border-radius:14px 14px 0 0}'
    . '.gs-lepop.ps-grad .gs-lepop-head h3,.gs-lepop.ps-grad .gs-lepop-head h4{color:#fff}'
    . '.gs-lepop.ps-grad .gs-lepop-x{background:rgba(255,255,255,.22);color:#fff}'
    . '.gs-lepop.ps-glass .gs-lepop-bg{backdrop-filter:blur(4px)}'
    . '.gs-lepop.ps-glass .gs-lepop-card{background:rgba(255,255,255,.85);backdrop-filter:blur(14px);border:1px solid rgba(255,255,255,.7)}'
    . '.gs-lepop.ps-round .gs-lepop-card{border-radius:28px}'
    . '.gs-lepop.ps-round .gs-lepop-head{border-radius:28px 28px 0 0}'
    . '.gs-lepop.ps-border .gs-lepop-card{border:3px solid #667eea;box-shadow:0 24px 70px rgba(102,126,234,.45)}'
    . '.gs-lepop.ps-neon .gs-lepop-card{background:#141828;color:#e6ebff;border:1px solid #667eea;box-shadow:0 0 44px rgba(102,126,234,.6)}'
    . '.gs-lepop.ps-neon .gs-lepop-head,.gs-lepop.ps-neon .gs-lepop-foot{border-color:#2b3350}'
    . '.gs-lepop.ps-neon .gs-lepop-x{background:#232a44;color:#aab6ee}'
    . '.gs-lepop.ps-min .gs-lepop-head,.gs-lepop.ps-min .gs-lepop-foot{border:none}'
    . '.gs-lepop.ps-top{align-items:flex-start;padding-top:0}'
    . '.gs-lepop.ps-top .gs-lepop-card{border-radius:0 0 18px 18px;animation-name:gsLePopDown}'
    . '@keyframes gsLePopDown{from{transform:translateY(-24px);opacity:0}to{transform:none;opacity:1}}'
    . '.gs-lepop.ps-sunset .gs-lepop-head{background:linear-gradient(135deg,#ff9966,#ff5e62);border-bottom:none;border-radius:14px 14px 0 0}'
    . '.gs-lepop.ps-sunset .gs-lepop-head h3,.gs-lepop.ps-sunset .gs-lepop-head h4{color:#fff}'
    . '.gs-lepop.ps-sunset .gs-lepop-x{background:rgba(255,255,255,.25);color:#fff}'
    . '.gs-lepop.ps-emerald .gs-lepop-head{background:linear-gradient(135deg,#11998e,#38ef7d);border-bottom:none;border-radius:14px 14px 0 0}'
    . '.gs-lepop.ps-emerald .gs-lepop-head h3,.gs-lepop.ps-emerald .gs-lepop-head h4{color:#fff}'
    . '.gs-lepop.ps-emerald .gs-lepop-x{background:rgba(255,255,255,.25);color:#fff}'
    . '.gs-lepop.ps-royal .gs-lepop-card{background:#1a1236;color:#efe8ff}'
    . '.gs-lepop.ps-royal .gs-lepop-head{background:linear-gradient(135deg,#8e2de2,#4a00e0);border-bottom:none;border-radius:14px 14px 0 0}'
    . '.gs-lepop.ps-royal .gs-lepop-head h3,.gs-lepop.ps-royal .gs-lepop-head h4{color:#fff}'
    . '.gs-lepop.ps-royal .gs-lepop-foot{border-color:#3a2c5e}'
    . '.gs-lepop.ps-royal .gs-lepop-x{background:rgba(255,255,255,.2);color:#fff}'
    . '.gs-lepop.ps-gold .gs-lepop-card{background:#fffdf5}'
    . '.gs-lepop.ps-gold .gs-lepop-head{background:linear-gradient(135deg,#f7971e,#ffd200);border-bottom:none;border-radius:14px 14px 0 0}'
    . '.gs-lepop.ps-gold .gs-lepop-head h3,.gs-lepop.ps-gold .gs-lepop-head h4{color:#3a2c00}'
    . '.gs-lepop.ps-gold .gs-lepop-x{background:rgba(58,44,0,.15);color:#3a2c00}'
    . '.gs-lepop.ps-ocean .gs-lepop-head{background:linear-gradient(135deg,#36d1dc,#5b86e5);border-bottom:none;border-radius:14px 14px 0 0}'
    . '.gs-lepop.ps-ocean .gs-lepop-head h3,.gs-lepop.ps-ocean .gs-lepop-head h4{color:#fff}'
    . '.gs-lepop.ps-ocean .gs-lepop-x{background:rgba(255,255,255,.25);color:#fff}'
    . '.gs-lepop.ps-rose .gs-lepop-head{background:linear-gradient(135deg,#fc5c7d,#6a82fb);border-bottom:none;border-radius:14px 14px 0 0}'
    . '.gs-lepop.ps-rose .gs-lepop-head h3,.gs-lepop.ps-rose .gs-lepop-head h4{color:#fff}'
    . '.gs-lepop.ps-rose .gs-lepop-x{background:rgba(255,255,255,.25);color:#fff}'
    . '.gs-lepop.ps-slate .gs-lepop-card{background:#20283a;color:#e8ecff}'
    . '.gs-lepop.ps-slate .gs-lepop-head{background:#334155;border-bottom:none;border-radius:14px 14px 0 0}'
    . '.gs-lepop.ps-slate .gs-lepop-head h3,.gs-lepop.ps-slate .gs-lepop-head h4{color:#fff}'
    . '.gs-lepop.ps-slate .gs-lepop-foot{border-color:#3a4560}'
    . '.gs-lepop.ps-slate .gs-lepop-x{background:#3a4560;color:#cdd4ee}'
    . '.gs-lepop.ps-fire .gs-lepop-head{background:linear-gradient(135deg,#ee0979,#ff6a00);border-bottom:none;border-radius:14px 14px 0 0}'
    . '.gs-lepop.ps-fire .gs-lepop-head h3,.gs-lepop.ps-fire .gs-lepop-head h4{color:#fff}'
    . '.gs-lepop.ps-fire .gs-lepop-x{background:rgba(255,255,255,.25);color:#fff}'
    . '.gs-lepop.ps-sky .gs-lepop-head{background:linear-gradient(135deg,#2980b9,#6dd5fa);border-bottom:none;border-radius:14px 14px 0 0}'
    . '.gs-lepop.ps-sky .gs-lepop-head h3,.gs-lepop.ps-sky .gs-lepop-head h4{color:#fff}'
    . '.gs-lepop.ps-sky .gs-lepop-x{background:rgba(255,255,255,.25);color:#fff}'
    . '.gs-lepop.ps-grape .gs-lepop-head{background:linear-gradient(135deg,#a044ff,#6a3093);border-bottom:none;border-radius:14px 14px 0 0}'
    . '.gs-lepop.ps-grape .gs-lepop-head h3,.gs-lepop.ps-grape .gs-lepop-head h4{color:#fff}'
    . '.gs-lepop.ps-grape .gs-lepop-x{background:rgba(255,255,255,.25);color:#fff}'
    . '.gs-lepop.ps-mint .gs-lepop-head{background:linear-gradient(135deg,#00c9ff,#92fe9d);border-bottom:none;border-radius:14px 14px 0 0}'
    . '.gs-lepop.ps-mint .gs-lepop-head h3,.gs-lepop.ps-mint .gs-lepop-head h4{color:#04372a}'
    . '.gs-lepop.ps-mint .gs-lepop-x{background:rgba(4,55,42,.15);color:#04372a}'
    . '.gs-lepop.ps-peach .gs-lepop-head{background:linear-gradient(135deg,#ffecd2,#fcb69f);border-bottom:none;border-radius:14px 14px 0 0}'
    . '.gs-lepop.ps-peach .gs-lepop-head h3,.gs-lepop.ps-peach .gs-lepop-head h4{color:#7a3b1d}'
    . '.gs-lepop.ps-peach .gs-lepop-x{background:rgba(122,59,29,.15);color:#7a3b1d}'
    . '.gs-lepop.ps-aqua .gs-lepop-head{background:linear-gradient(135deg,#13547a,#80d0c7);border-bottom:none;border-radius:14px 14px 0 0}'
    . '.gs-lepop.ps-aqua .gs-lepop-head h3,.gs-lepop.ps-aqua .gs-lepop-head h4{color:#fff}'
    . '.gs-lepop.ps-aqua .gs-lepop-x{background:rgba(255,255,255,.25);color:#fff}'
    . '.gs-lepop.ps-crimson .gs-lepop-head{background:linear-gradient(135deg,#ed213a,#93291e);border-bottom:none;border-radius:14px 14px 0 0}'
    . '.gs-lepop.ps-crimson .gs-lepop-head h3,.gs-lepop.ps-crimson .gs-lepop-head h4{color:#fff}'
    . '.gs-lepop.ps-crimson .gs-lepop-x{background:rgba(255,255,255,.25);color:#fff}'
    . '.gs-lepop.ps-lime .gs-lepop-head{background:linear-gradient(135deg,#a8e063,#56ab2f);border-bottom:none;border-radius:14px 14px 0 0}'
    . '.gs-lepop.ps-lime .gs-lepop-head h3,.gs-lepop.ps-lime .gs-lepop-head h4{color:#183c04}'
    . '.gs-lepop.ps-lime .gs-lepop-x{background:rgba(24,60,4,.15);color:#183c04}'
    . '.gs-lepop.ps-steel .gs-lepop-head{background:linear-gradient(135deg,#485563,#29323c);border-bottom:none;border-radius:14px 14px 0 0}'
    . '.gs-lepop.ps-steel .gs-lepop-head h3,.gs-lepop.ps-steel .gs-lepop-head h4{color:#fff}'
    . '.gs-lepop.ps-steel .gs-lepop-x{background:rgba(255,255,255,.25);color:#fff}'
    . '.gs-lepop.ps-indigo .gs-lepop-head{background:#4f46e5;border-bottom:none;border-radius:14px 14px 0 0}'
    . '.gs-lepop.ps-indigo .gs-lepop-head h3,.gs-lepop.ps-indigo .gs-lepop-head h4{color:#fff}'
    . '.gs-lepop.ps-indigo .gs-lepop-x{background:rgba(255,255,255,.25);color:#fff}'
    . '.gs-lepop.ps-pinkpop .gs-lepop-head{background:linear-gradient(135deg,#ec4899,#db2777);border-bottom:none;border-radius:14px 14px 0 0}'
    . '.gs-lepop.ps-pinkpop .gs-lepop-head h3,.gs-lepop.ps-pinkpop .gs-lepop-head h4{color:#fff}'
    . '.gs-lepop.ps-pinkpop .gs-lepop-x{background:rgba(255,255,255,.25);color:#fff}'
    . '.gs-lepop.ps-teal2 .gs-lepop-head{background:linear-gradient(135deg,#14b8a6,#0d9488);border-bottom:none;border-radius:14px 14px 0 0}'
    . '.gs-lepop.ps-teal2 .gs-lepop-head h3,.gs-lepop.ps-teal2 .gs-lepop-head h4{color:#fff}'
    . '.gs-lepop.ps-teal2 .gs-lepop-x{background:rgba(255,255,255,.25);color:#fff}'
    . '.gs-lepop.ps-midnight .gs-lepop-card{background:#0f0c29;color:#e8ecff}'
    . '.gs-lepop.ps-midnight .gs-lepop-head{background:linear-gradient(135deg,#302b63,#24243e);border-bottom:none;border-radius:14px 14px 0 0}'
    . '.gs-lepop.ps-midnight .gs-lepop-head h3,.gs-lepop.ps-midnight .gs-lepop-head h4{color:#fff}'
    . '.gs-lepop.ps-midnight .gs-lepop-x{background:rgba(255,255,255,.18);color:#dfe4ff}'
    . '.gs-lepop.ps-midnight .gs-lepop-foot{border-color:#2a2650}'
    . '.gs-lepop.ps-carbon .gs-lepop-card{background:#0b0f19;color:#e2e8f0;border:1px solid #263042}'
    . '.gs-lepop.ps-carbon .gs-lepop-head{background:#131a2a;border-bottom:1px solid #263042;border-radius:14px 14px 0 0}'
    . '.gs-lepop.ps-carbon .gs-lepop-head h3,.gs-lepop.ps-carbon .gs-lepop-head h4{color:#e2e8f0}'
    . '.gs-lepop.ps-carbon .gs-lepop-foot{border-color:#263042}'
    . '.gs-lepop.ps-carbon .gs-lepop-x{background:#1c2740;color:#9fb0d5}'
    . '.gs-lepop.ps-neong .gs-lepop-card{background:#07140d;color:#d9ffe8;border:1px solid #22c55e;box-shadow:0 0 44px rgba(34,197,94,.55)}'
    . '.gs-lepop.ps-neong .gs-lepop-head,.gs-lepop.ps-neong .gs-lepop-foot{border-color:#0f2b1a}'
    . '.gs-lepop.ps-neong .gs-lepop-x{background:#0f2b1a;color:#8de9b3}'
    . '.gs-lepop.ps-neonp .gs-lepop-card{background:#1c0a14;color:#ffe3f1;border:1px solid #ec4899;box-shadow:0 0 44px rgba(236,72,153,.55)}'
    . '.gs-lepop.ps-neonp .gs-lepop-head,.gs-lepop.ps-neonp .gs-lepop-foot{border-color:#33101f}'
    . '.gs-lepop.ps-neonp .gs-lepop-x{background:#33101f;color:#f7a6cd}'
    . '.gs-lepop.ps-neonb .gs-lepop-card{background:#0a1428;color:#dff3ff;border:1px solid #0ea5e9;box-shadow:0 0 44px rgba(14,165,233,.55)}'
    . '.gs-lepop.ps-neonb .gs-lepop-head,.gs-lepop.ps-neonb .gs-lepop-foot{border-color:#0e2438}'
    . '.gs-lepop.ps-neonb .gs-lepop-x{background:#0e2438;color:#8ed3f7}'
    . '.gs-lepop.ps-glassd .gs-lepop-bg{backdrop-filter:blur(5px)}'
    . '.gs-lepop.ps-glassd .gs-lepop-card{background:rgba(15,18,30,.72);color:#eef2ff;backdrop-filter:blur(16px);border:1px solid rgba(255,255,255,.18)}'
    . '.gs-lepop.ps-glassd .gs-lepop-head,.gs-lepop.ps-glassd .gs-lepop-foot{border-color:rgba(255,255,255,.14)}'
    . '.gs-lepop.ps-glassd .gs-lepop-x{background:rgba(255,255,255,.14);color:#dfe6ff}'
    . '.gs-lepop.ps-lux .gs-lepop-card{background:#171204;color:#f5e9c9;border:2px solid #bf953f;box-shadow:0 24px 70px rgba(191,149,63,.35)}'
    . '.gs-lepop.ps-lux .gs-lepop-head{background:linear-gradient(135deg,#bf953f,#fcf6ba,#b38728);border-bottom:none;border-radius:14px 14px 0 0}'
    . '.gs-lepop.ps-lux .gs-lepop-head h3,.gs-lepop.ps-lux .gs-lepop-head h4{color:#3a2c00}'
    . '.gs-lepop.ps-lux .gs-lepop-x{background:rgba(58,44,0,.2);color:#3a2c00}'
    . '.gs-lepop.ps-lux .gs-lepop-foot{border-color:#4a3a12}'
    . '.gs-lepop.ps-paper .gs-lepop-card{background:#fffdf7;color:#44403c;border-radius:6px;border:1px solid #efe8d8;box-shadow:0 18px 50px rgba(68,64,60,.22)}'
    . '.gs-lepop.ps-paper .gs-lepop-head,.gs-lepop.ps-paper .gs-lepop-foot{border-color:#efe8d8}'
    . '.gs-lepop.ps-paper .gs-lepop-x{background:#f3ede0;color:#78716c}'
    . '.gs-lepop.ps-frame .gs-lepop-card{border:4px double #232742;border-radius:10px}'
    . '.gs-lepop.ps-shadow .gs-lepop-card{border-radius:20px;box-shadow:0 40px 90px rgba(30,30,60,.5)}'
    . '.gs-lepop.ps-shadow .gs-lepop-head,.gs-lepop.ps-shadow .gs-lepop-foot{border:none}'
    . '.gs-lepop.ps-bottom{align-items:flex-end;padding-bottom:0}'
    . '.gs-lepop.ps-bottom .gs-lepop-card{border-radius:18px 18px 0 0;animation-name:gsLePopUp}'
    . '@keyframes gsLePopUp{from{transform:translateY(28px);opacity:0}to{transform:none;opacity:1}}'
    . '.gs-lepop.ps-zoom .gs-lepop-card{animation:gsLePopZoom .34s cubic-bezier(.2,.9,.3,1.35)}'
    . '@keyframes gsLePopZoom{from{transform:scale(.6);opacity:0}to{transform:none;opacity:1}}'
    . '.gs-lepop.ps-smoke .gs-lepop-bg{background:rgba(5,6,10,.55);backdrop-filter:blur(7px)}'
    . '.gs-lepop.ps-smoke .gs-lepop-card{background:rgba(12,13,20,.66);color:#e7e9f4;backdrop-filter:blur(20px);border:1px solid rgba(255,255,255,.13);box-shadow:0 30px 80px rgba(0,0,0,.65)}'
    . '.gs-lepop.ps-smoke .gs-lepop-head,.gs-lepop.ps-smoke .gs-lepop-foot{border-color:rgba(255,255,255,.1)}'
    . '.gs-lepop.ps-smoke .gs-lepop-x{background:rgba(255,255,255,.12);color:#dfe3f5}'
    . '.gs-lepop.ps-frostneon .gs-lepop-bg{background:rgba(8,10,24,.5);backdrop-filter:blur(7px)}'
    . '.gs-lepop.ps-frostneon .gs-lepop-card{background:rgba(15,18,35,.68);color:#e0e7ff;backdrop-filter:blur(16px);border:1px solid rgba(129,140,248,.75);box-shadow:0 0 40px rgba(102,126,234,.45)}'
    . '.gs-lepop.ps-frostneon .gs-lepop-head,.gs-lepop.ps-frostneon .gs-lepop-foot{border-color:rgba(129,140,248,.25)}'
    . '.gs-lepop.ps-frostneon .gs-lepop-x{background:rgba(129,140,248,.2);color:#c7d2fe}'
    . '.gs-lepop.ps-auroragl .gs-lepop-bg{background:rgba(8,10,20,.5);backdrop-filter:blur(7px)}'
    . '.gs-lepop.ps-auroragl .gs-lepop-card{background:rgba(10,14,26,.7);color:#ede9fe;backdrop-filter:blur(16px);border:1px solid rgba(255,255,255,.16);box-shadow:0 0 34px rgba(102,126,234,.5), 0 0 70px rgba(236,72,153,.35)}'
    . '.gs-lepop.ps-auroragl .gs-lepop-head,.gs-lepop.ps-auroragl .gs-lepop-foot{border-color:rgba(167,139,250,.3)}'
    . '.gs-lepop.ps-auroragl .gs-lepop-x{background:rgba(167,139,250,.2);color:#ddd6fe}'
    . '.gs-lepop.ps-cybergl .gs-lepop-bg{background:rgba(2,10,14,.55);backdrop-filter:blur(7px)}'
    . '.gs-lepop.ps-cybergl .gs-lepop-card{background:rgba(4,16,22,.7);color:#cffafe;backdrop-filter:blur(14px);border:1px solid rgba(34,211,238,.6);box-shadow:0 0 38px rgba(34,211,238,.4)}'
    . '.gs-lepop.ps-cybergl .gs-lepop-head,.gs-lepop.ps-cybergl .gs-lepop-foot{border-color:rgba(34,211,238,.25)}'
    . '.gs-lepop.ps-cybergl .gs-lepop-head h3,.gs-lepop.ps-cybergl .gs-lepop-head h4{color:#a5f3fc}'
    . '.gs-lepop.ps-cybergl .gs-lepop-x{background:rgba(34,211,238,.18);color:#a5f3fc}'
    . '.gs-lepop.ps-goldgl .gs-lepop-bg{background:rgba(12,9,2,.55);backdrop-filter:blur(7px)}'
    . '.gs-lepop.ps-goldgl .gs-lepop-card{background:rgba(20,15,4,.7);color:#fcf6ba;backdrop-filter:blur(14px);border:1px solid rgba(212,175,55,.65);box-shadow:0 0 38px rgba(191,149,63,.35)}'
    . '.gs-lepop.ps-goldgl .gs-lepop-head,.gs-lepop.ps-goldgl .gs-lepop-foot{border-color:rgba(212,175,55,.28)}'
    . '.gs-lepop.ps-goldgl .gs-lepop-head h3,.gs-lepop.ps-goldgl .gs-lepop-head h4{color:#fcf6ba}'
    . '.gs-lepop.ps-goldgl .gs-lepop-x{background:rgba(212,175,55,.2);color:#f5e9c9}'
    . '.gs-lepop.ps-hazegl .gs-lepop-bg{background:rgba(24,8,52,.5);backdrop-filter:blur(7px)}'
    . '.gs-lepop.ps-hazegl .gs-lepop-card{background:rgba(46,16,101,.55);color:#f3e8ff;backdrop-filter:blur(16px);border:1px solid rgba(196,181,253,.4);box-shadow:0 0 44px rgba(139,92,246,.45)}'
    . '.gs-lepop.ps-hazegl .gs-lepop-head,.gs-lepop.ps-hazegl .gs-lepop-foot{border-color:rgba(196,181,253,.25)}'
    . '.gs-lepop.ps-hazegl .gs-lepop-x{background:rgba(196,181,253,.2);color:#e9d5ff}'
    . '.gs-lepop.ps-oceangl .gs-lepop-bg{background:rgba(3,15,32,.5);backdrop-filter:blur(7px)}'
    . '.gs-lepop.ps-oceangl .gs-lepop-card{background:rgba(7,29,61,.62);color:#e0f2fe;backdrop-filter:blur(16px);border:1px solid rgba(125,211,252,.4);box-shadow:0 0 44px rgba(14,165,233,.4)}'
    . '.gs-lepop.ps-oceangl .gs-lepop-head,.gs-lepop.ps-oceangl .gs-lepop-foot{border-color:rgba(125,211,252,.22)}'
    . '.gs-lepop.ps-oceangl .gs-lepop-x{background:rgba(125,211,252,.18);color:#bae6fd}'
    . '.gs-lepop.ps-rubygl .gs-lepop-bg{background:rgba(30,4,11,.5);backdrop-filter:blur(7px)}'
    . '.gs-lepop.ps-rubygl .gs-lepop-card{background:rgba(60,8,22,.6);color:#ffe4e6;backdrop-filter:blur(16px);border:1px solid rgba(251,113,133,.45);box-shadow:0 0 44px rgba(225,29,72,.4)}'
    . '.gs-lepop.ps-rubygl .gs-lepop-head,.gs-lepop.ps-rubygl .gs-lepop-foot{border-color:rgba(251,113,133,.25)}'
    . '.gs-lepop.ps-rubygl .gs-lepop-x{background:rgba(251,113,133,.18);color:#fecdd3}'
    /* ===== 5 NEW awesome popup designs ===== */
    /* 1) Aurora - animated shifting multi-color header */
    . '@keyframes gsLeAurora{0%{background-position:0% 50%}50%{background-position:100% 50%}100%{background-position:0% 50%}}'
    . '.gs-lepop.ps-aurora2 .gs-lepop-card{background:#0e1424;color:#eaf0ff;border:1px solid rgba(129,140,248,.35);box-shadow:0 24px 70px rgba(76,29,149,.5)}'
    . '.gs-lepop.ps-aurora2 .gs-lepop-head{background:linear-gradient(120deg,#7f5af0,#2cb1bc,#e24bd8,#7f5af0);background-size:300% 300%;animation:gsLeAurora 8s ease infinite;border-bottom:none;border-radius:14px 14px 0 0}'
    . '.gs-lepop.ps-aurora2 .gs-lepop-head h3,.gs-lepop.ps-aurora2 .gs-lepop-head h4{color:#fff;text-shadow:0 1px 8px rgba(0,0,0,.35)}'
    . '.gs-lepop.ps-aurora2 .gs-lepop-foot{border-color:rgba(129,140,248,.25)}'
    . '.gs-lepop.ps-aurora2 .gs-lepop-x{background:rgba(255,255,255,.22);color:#fff}'
    /* 2) Holographic - rainbow shimmer border + glass */
    . '@keyframes gsLeHolo{0%{background-position:0% 50%}100%{background-position:200% 50%}}'
    . '.gs-lepop.ps-holo .gs-lepop-bg{backdrop-filter:blur(6px)}'
    . '.gs-lepop.ps-holo .gs-lepop-card{background:rgba(255,255,255,.9);color:#1f2340;border:3px solid transparent;border-radius:20px;background-image:linear-gradient(#fff,#fff),linear-gradient(90deg,#ff6ec4,#7873f5,#4ade80,#facc15,#ff6ec4);background-origin:border-box;background-clip:padding-box,border-box;background-size:100% 100%,200% 100%;animation:gsLeHolo 6s linear infinite}'
    . '.gs-lepop.ps-holo .gs-lepop-head{border-radius:17px 17px 0 0}'
    . '.gs-lepop.ps-holo .gs-lepop-x{background:rgba(120,115,245,.18);color:#4338ca}'
    /* 3) Sunrise Glow - warm animated soft glow */
    . '@keyframes gsLeSunrise{0%,100%{box-shadow:0 0 40px rgba(251,146,60,.35),0 20px 60px rgba(0,0,0,.25)}50%{box-shadow:0 0 66px rgba(251,113,133,.55),0 20px 60px rgba(0,0,0,.25)}}'
    . '.gs-lepop.ps-sunrise .gs-lepop-card{background:#fff8f2;color:#3a1d10;border:1px solid #ffd9c2;animation:gsLeSunrise 3.4s ease-in-out infinite}'
    . '.gs-lepop.ps-sunrise .gs-lepop-head{background:linear-gradient(135deg,#ff9a44,#fc6076,#ff9a44);background-size:200% 200%;animation:gsLeAurora 7s ease infinite;border-bottom:none;border-radius:14px 14px 0 0}'
    . '.gs-lepop.ps-sunrise .gs-lepop-head h3,.gs-lepop.ps-sunrise .gs-lepop-head h4{color:#fff}'
    . '.gs-lepop.ps-sunrise .gs-lepop-x{background:rgba(255,255,255,.28);color:#7a2f12}'
    /* 4) Galaxy - deep space, glowing purple border, animated nebula */
    . '.gs-lepop.ps-galaxy .gs-lepop-bg{background:rgba(5,3,18,.6);backdrop-filter:blur(6px)}'
    . '.gs-lepop.ps-galaxy .gs-lepop-card{color:#e9e4ff;border:1px solid rgba(167,139,250,.5);box-shadow:0 0 50px rgba(124,58,237,.55);background:radial-gradient(120% 120% at 20% 10%,#2a1a5e 0%,#160f34 45%,#0b0820 100%);background-size:150% 150%;animation:gsLeAurora 12s ease infinite}'
    . '.gs-lepop.ps-galaxy .gs-lepop-head,.gs-lepop.ps-galaxy .gs-lepop-foot{border-color:rgba(167,139,250,.28)}'
    . '.gs-lepop.ps-galaxy .gs-lepop-head h3,.gs-lepop.ps-galaxy .gs-lepop-head h4{color:#f3e8ff}'
    . '.gs-lepop.ps-galaxy .gs-lepop-x{background:rgba(167,139,250,.22);color:#e9d5ff}'
    /* 5) Candy Pop - playful bright, extra round, bouncy entry */
    . '@keyframes gsLeCandyIn{0%{transform:scale(.7);opacity:0}60%{transform:scale(1.06);opacity:1}100%{transform:scale(1)}}'
    . '.gs-lepop.ps-candy .gs-lepop-card{background:#fff;color:#3b1d4d;border-radius:30px;border:2px solid #ffd1ec;box-shadow:0 22px 60px rgba(219,39,119,.35);animation:gsLeCandyIn .5s cubic-bezier(.2,.9,.3,1.3) both}'
    . '.gs-lepop.ps-candy .gs-lepop-head{background:linear-gradient(120deg,#ff6ec4,#ffb86c,#7afcff,#ff6ec4);background-size:300% 300%;animation:gsLeAurora 6s ease infinite;border-bottom:none;border-radius:28px 28px 0 0}'
    . '.gs-lepop.ps-candy .gs-lepop-head h3,.gs-lepop.ps-candy .gs-lepop-head h4{color:#fff;text-shadow:0 1px 6px rgba(0,0,0,.2)}'
    . '.gs-lepop.ps-candy .gs-lepop-x{background:rgba(255,255,255,.35);color:#9d174d}'
    /* ===== 5 FULL ready-made popup designs (complete inner layout) ===== */
    /* shared bits */
    . '.gs-fp{font-family:system-ui,-apple-system,Segoe UI,Roboto,sans-serif}'
    . '.gs-fp .gs-fp-ico{width:66px;height:66px;border-radius:50%;display:flex;align-items:center;justify-content:center;font-size:30px;margin:0 auto 14px}'
    . '.gs-fp h3{margin:0 0 8px;font-size:22px;font-weight:800;text-align:center;letter-spacing:.2px}'
    . '.gs-fp p{margin:0 auto 18px;font-size:14.5px;line-height:1.6;text-align:center;max-width:340px;opacity:.92}'
    . '.gs-fp .gs-fp-cta{display:inline-block;padding:13px 30px;border-radius:30px;font-size:15px;font-weight:800;text-decoration:none;cursor:pointer;border:none;transition:transform .15s,box-shadow .15s}'
    . '.gs-fp .gs-fp-cta:hover{transform:translateY(-2px)}'
    . '.gs-fp .gs-fp-wrap{padding:34px 30px 30px;text-align:center}'
    /* FP1: Neon Offer - dark glowing discount popup */
    . '@keyframes gsFpPulse{0%,100%{transform:scale(1)}50%{transform:scale(1.06)}}'
    . '.gs-fp1 .gs-lepop-card{background:radial-gradient(120% 120% at 50% 0%,#1b1140 0%,#0c0820 70%);color:#f3e8ff;border:1px solid rgba(167,139,250,.5);border-radius:22px;box-shadow:0 0 60px rgba(124,58,237,.5),0 24px 70px rgba(0,0,0,.5);overflow:hidden}'
    . '.gs-fp1 .gs-fp-ico{background:linear-gradient(135deg,#a78bfa,#ec4899);color:#fff;box-shadow:0 0 30px rgba(236,72,153,.6);animation:gsFpPulse 2s ease-in-out infinite}'
    . '.gs-fp1 h3{background:linear-gradient(90deg,#a78bfa,#f0abfc);-webkit-background-clip:text;background-clip:text;color:transparent}'
    . '.gs-fp1 .gs-fp-badge{display:inline-block;background:rgba(236,72,153,.18);color:#f9a8d4;font-size:12px;font-weight:800;letter-spacing:1px;padding:5px 14px;border-radius:20px;margin-bottom:14px;text-transform:uppercase}'
    . '.gs-fp1 .gs-fp-cta{background:linear-gradient(135deg,#a78bfa,#ec4899);color:#fff;box-shadow:0 10px 30px rgba(236,72,153,.45)}'
    /* FP2: Clean Success - soft green minimal confirmation */
    . '.gs-fp2 .gs-lepop-card{background:#ffffff;color:#14532d;border-radius:24px;box-shadow:0 24px 70px rgba(16,185,129,.28)}'
    . '.gs-fp2 .gs-fp-ico{background:#dcfce7;color:#16a34a}'
    . '.gs-fp2 h3{color:#14532d}'
    . '.gs-fp2 p{color:#3f6b4f}'
    . '.gs-fp2 .gs-fp-cta{background:#16a34a;color:#fff;box-shadow:0 10px 26px rgba(22,163,74,.4)}'
    /* FP3: Sunset Glass - warm frosted glass with big CTA */
    . '.gs-fp3 .gs-lepop-bg{background:linear-gradient(135deg,rgba(255,94,98,.35),rgba(255,153,102,.35));backdrop-filter:blur(6px)}'
    . '.gs-fp3 .gs-lepop-card{background:rgba(255,255,255,.16);backdrop-filter:blur(20px);border:1px solid rgba(255,255,255,.4);color:#fff;border-radius:26px;box-shadow:0 24px 70px rgba(255,94,98,.4)}'
    . '.gs-fp3 .gs-fp-ico{background:rgba(255,255,255,.25);color:#fff}'
    . '.gs-fp3 h3{color:#fff;text-shadow:0 2px 12px rgba(0,0,0,.25)}'
    . '.gs-fp3 p{color:#fff;opacity:.95}'
    . '.gs-fp3 .gs-fp-cta{background:#fff;color:#e11d48;box-shadow:0 12px 30px rgba(0,0,0,.25)}'
    /* FP4: Premium Gold - luxury dark + gold accents */
    . '.gs-fp4 .gs-lepop-card{background:linear-gradient(160deg,#1a1408,#0d0a04);color:#f5e9c9;border:1px solid rgba(212,175,55,.5);border-radius:20px;box-shadow:0 0 50px rgba(191,149,63,.3),0 24px 70px rgba(0,0,0,.6)}'
    . '.gs-fp4 .gs-fp-ico{background:linear-gradient(135deg,#f7ef8a,#bf953f);color:#3a2c00;box-shadow:0 0 26px rgba(212,175,55,.5)}'
    . '.gs-fp4 h3{background:linear-gradient(90deg,#f7ef8a,#d4af37,#aa771c);-webkit-background-clip:text;background-clip:text;color:transparent}'
    . '.gs-fp4 p{color:#e6d9ad}'
    . '.gs-fp4 .gs-fp-cta{background:linear-gradient(135deg,#f7ef8a,#bf953f);color:#2a2000;box-shadow:0 10px 30px rgba(191,149,63,.4)}'
    . '.gs-fp4 .gs-fp-hr{height:1px;background:linear-gradient(90deg,transparent,rgba(212,175,55,.6),transparent);margin:0 auto 16px;max-width:200px}'
    /* FP5: Playful Cards - bright bouncy with emoji + pill */
    . '@keyframes gsFpBounce{0%{transform:scale(.6);opacity:0}55%{transform:scale(1.08);opacity:1}100%{transform:scale(1)}}'
    . '.gs-fp5 .gs-lepop-card{background:#fff;color:#3b1d4d;border-radius:32px;border:3px solid #fde68a;box-shadow:0 22px 60px rgba(249,115,22,.3);animation:gsFpBounce .55s cubic-bezier(.2,.9,.3,1.4) both;overflow:hidden}'
    . '.gs-fp5 .gs-fp-top{height:90px;background:linear-gradient(120deg,#f472b6,#fb923c,#facc15);background-size:200% 200%;animation:gsLeAurora 6s ease infinite}'
    . '.gs-fp5 .gs-fp-ico{background:#fff;color:#ea580c;box-shadow:0 8px 20px rgba(0,0,0,.15);margin-top:-56px;border:4px solid #fff;font-size:34px}'
    . '.gs-fp5 h3{color:#be185d}'
    . '.gs-fp5 p{color:#6b2d5c}'
    . '.gs-fp5 .gs-fp-cta{background:linear-gradient(135deg,#f472b6,#fb923c);color:#fff;box-shadow:0 10px 26px rgba(244,114,182,.45)}'
    /* -- Grid section (strong layout system) -- */
    . '.gs-legrid{display:flex;flex-wrap:wrap;gap:16px;align-items:stretch;justify-content:center;margin:16px auto;max-width:1140px;width:100%;box-sizing:border-box}'
    . '.gs-legrid *{box-sizing:border-box}'
    . '.gs-lecol{flex:1 1 0%;min-width:0;padding:10px;border-radius:12px;box-sizing:border-box}'
    . '.gs-lecol>*{max-width:100%}'
    . '.gs-lecol .gs-lebtn{max-width:100%;width:auto;flex-shrink:0}'
    . '.gs-lecol img{max-width:100%;height:auto}'
    /* Column placeholder hint (Column N - yahan drop karo) sirf EDITOR mein dikhe.
       Live/generated page par hamesha gayab - is liye yahan display:none. */
    . '.gs-lecol-ph{display:none !important}'
    /* phone par button apni shape rakhe - font/padding shrink na ho */
    . '@media(max-width:560px){.gs-lecol .gs-lebtn{font-size:14px;padding:11px 20px}}'
    /* Column ROW mode: elements ek line mein (wrap+center) */
    . '.gs-lecol.gs-colrow{display:flex;flex-direction:row;flex-wrap:wrap;gap:12px;align-items:center;justify-content:center}'
    . '.gs-lecol.gs-colrow>*{margin:0 !important}'
    /* colrow2: 2 button EXACT aadha-aadha (left+right barabar) */
    . '.gs-lecol.gs-colrow2{display:flex;flex-direction:row;flex-wrap:wrap;gap:12px;align-items:stretch}'
    . '.gs-lecol.gs-colrow2>*{margin:0 !important;flex:1 1 calc(50% - 12px);min-width:0;text-align:center}'
    . '.gs-lecol.gs-colrow2>* .gs-lebtn{width:100%}'
    . '@media(max-width:420px){.gs-lecol.gs-colrow2>*{flex:1 1 100%}}'
    /* Grid responsive tiers: desktop full, tablet 2-per-row, phone 1-per-row */
    /* Default auto-responsive: sirf tab jab user ne khud fixed layout set NAHI kiya */
    . '@media(max-width:900px){.gs-legrid:not(.gs-gridfix){gap:10px;flex-wrap:nowrap}.gs-legrid:not(.gs-gridfix)>.gs-lecol{flex:1 1 0%;min-width:0}}'
    . '@media(max-width:560px){.gs-legrid:not(.gs-gridfix){gap:6px;flex-wrap:nowrap}.gs-legrid:not(.gs-gridfix)>.gs-lecol{flex:1 1 0%;min-width:0;padding:6px}}'
    /* User-controlled fixed column layouts (gs-gridfix) - har screen par same columns */
    /* > * :not(.le-handle) taake .gs-lecol aur original variant cards dono N-per-row banein */
    . '.gs-legrid.gs-gridfix{display:flex;flex-wrap:nowrap}'
    /* gridfix ke andar columns kabhi wrap na hon: har child min-width:0 taake shrink ho */
    . '.gs-legrid.gs-gridfix>*:not(.le-handle){min-width:0;flex-shrink:1}'
    . '.gs-gridfix-1>*:not(.le-handle){flex:1 1 100%;max-width:100%}'
    . '.gs-gridfix-2>*:not(.le-handle){flex:1 1 calc(50% - 8px);max-width:calc(50% - 8px)}'
    . '.gs-gridfix-3>*:not(.le-handle){flex:1 1 calc(33.33% - 8px);max-width:calc(33.33% - 8px)}'
    . '.gs-gridfix-4>*:not(.le-handle){flex:1 1 calc(25% - 8px);max-width:calc(25% - 8px)}'
    . '.gs-gridfix-5>*:not(.le-handle){flex:1 1 calc(20% - 8px);max-width:calc(20% - 8px)}'
    . '.gs-gridfix-6>*:not(.le-handle){flex:1 1 calc(16.66% - 8px);max-width:calc(16.66% - 8px)}'
    . '.gs-gridfix-7>*:not(.le-handle){flex:1 1 calc(14.28% - 8px);max-width:calc(14.28% - 8px)}'
    . '.gs-gridfix-8>*:not(.le-handle){flex:1 1 calc(12.5% - 8px);max-width:calc(12.5% - 8px)}'
    /* -- Full-animation buttons ke keyframes -- */
    . '@keyframes le2Jelly{0%,100%{transform:scale(1,1)}30%{transform:scale(1.18,.82)}50%{transform:scale(.85,1.15)}70%{transform:scale(1.06,.94)}}'
    . '@keyframes le2Rubber{0%,100%{transform:scale(1)}40%{transform:scale(1.12,.9)}60%{transform:scale(.95,1.05)}}'
    . '@keyframes le2Tada{0%{transform:scale(1)}10%,20%{transform:scale(.92) rotate(-3deg)}30%,50%,70%,90%{transform:scale(1.1) rotate(3deg)}40%,60%,80%{transform:scale(1.1) rotate(-3deg)}100%{transform:scale(1) rotate(0)}}'
    . '@keyframes le2Buzz{0%,100%{transform:translateX(0)}20%{transform:translateX(-2px) rotate(-1deg)}40%{transform:translateX(2px) rotate(1deg)}60%{transform:translateX(-1px)}80%{transform:translateX(1px)}}'
    . '@keyframes le2Sheen{0%{background-position:-200% 0}100%{background-position:200% 0}}'
    . '@keyframes leGradientMove{0%{background-position:0% 50%}50%{background-position:100% 50%}100%{background-position:0% 50%}}'
    . '@keyframes leGlow{0%,100%{filter:brightness(1)}50%{filter:brightness(1.35)}}'
    . '@keyframes le2Border{0%{border-color:rgba(255,255,255,.2)}50%{border-color:rgba(255,255,255,.95)}100%{border-color:rgba(255,255,255,.2)}}'
    . '@keyframes le2Neon{0%,100%{box-shadow:0 0 6px var(--g),0 0 12px var(--g)}50%{box-shadow:0 0 16px var(--g),0 0 34px var(--g),0 0 50px var(--g)}}'
    . '@keyframes le2Ripple{0%{box-shadow:0 0 0 0 var(--g)}70%{box-shadow:0 0 0 14px transparent}100%{box-shadow:0 0 0 0 transparent}}'
    . '@keyframes le2Sway{0%,100%{transform:rotate(-2.5deg)}50%{transform:rotate(2.5deg)}}'
    . '@keyframes le2Pop3d{0%,100%{transform:translateY(0)}50%{transform:translateY(-4px)}}'
    . '@keyframes le2Hue{0%{filter:hue-rotate(0deg)}100%{filter:hue-rotate(360deg)}}'
    . '@keyframes le2Breathe{0%,100%{transform:scale(1);filter:brightness(1)}50%{transform:scale(1.04);filter:brightness(1.2)}}'
    . '@keyframes le2Flick{0%,100%{opacity:1}48%{opacity:1}50%{opacity:.55}52%{opacity:1}}'
    . '@keyframes le2Wiggle{0%,100%{transform:rotate(0)}25%{transform:rotate(-4deg)}75%{transform:rotate(4deg)}}'
    . '@keyframes le2Slidebg{0%{background-position:0 0}100%{background-position:40px 0}}';
}
// 60+ animated logo SVGs (medicine / bodybuilding / world / space / shop)
function gsLeSvgLib() {
    $L = array();
    $V = '<svg viewBox="0 0 48 48" xmlns="http://www.w3.org/2000/svg" fill="none" stroke-linecap="round" stroke-linejoin="round">';
    $E = '</svg>';
    $P = ' stroke="#2c3550" stroke-width="2.4"';   // primary line
    $A = ' stroke="#667eea" stroke-width="2.4"';   // indigo accent
    $S = ' stroke="#94a3c8" stroke-width="2"';     // soft secondary
    $G = ' stroke="#c99a2e" stroke-width="2.4"';   // muted gold
    $R = ' stroke="#d64560" stroke-width="2.4"';   // muted red
    $F = ' fill="rgba(102,126,234,.12)"';          // soft indigo wash
    /* ---------------- MEDICINE ---------------- */
    $L['pill'] = array('n'=>'Capsule','c'=>'Medicine','s'=>$V.'<g class="gla glFloat"><g transform="rotate(-35 24 24)"><rect x="10" y="17" width="28" height="14" rx="7"'.$P.$F.'/><line x1="24" y1="17" x2="24" y2="31"'.$P.'/></g></g>'.$E);
    $L['capsule2'] = array('n'=>'Capsule Duo','c'=>'Medicine','s'=>$V.'<g class="gla glFloat"><g transform="rotate(30 24 24)"><rect x="11" y="18" width="26" height="12" rx="6"'.$A.'/><line x1="24" y1="18" x2="24" y2="30"'.$A.'/></g><circle class="glBlink" cx="37" cy="12" r="1.6" fill="#667eea"/></g>'.$E);
    $L['syringe'] = array('n'=>'Syringe','c'=>'Medicine','s'=>$V.'<g class="gla glSwing"><g transform="rotate(-40 24 24)"><rect x="13" y="19.5" width="19" height="9" rx="2"'.$P.'/><line x1="17" y1="22" x2="26" y2="22"'.$A.'/><line x1="32" y1="24" x2="37" y2="24"'.$P.'/><line x1="37" y1="21" x2="37" y2="27"'.$P.'/><line x1="38.5" y1="24" x2="43" y2="24"'.$P.'/><line x1="10" y1="21" x2="10" y2="27"'.$P.'/><line x1="10" y1="24" x2="13" y2="24"'.$P.'/></g></g>'.$E);
    $L['heartbeat'] = array('n'=>'Heart Pulse','c'=>'Medicine','s'=>$V.'<g class="gla glBeat"><path d="M24 40C11 31 6 24 6 17c0-5.5 4.2-9.5 9.4-9.5 3.5 0 6.6 1.8 8.6 4.8 2-3 5.1-4.8 8.6-4.8C37.8 7.5 42 11.5 42 17c0 7-5 14-18 23z"'.$R.'/><polyline points="13,24 19,24 22,19 26,29 29,24 35,24"'.$A.'/></g>'.$E);
    $L['ecg'] = array('n'=>'ECG Monitor','c'=>'Medicine','s'=>$V.'<rect x="6" y="9" width="36" height="30" rx="4"'.$P.'/><polyline class="glDash" points="10,24 17,24 20,17 25,31 28,24 38,24"'.$A.'/>'.$E);
    $L['dna'] = array('n'=>'DNA','c'=>'Medicine','s'=>$V.'<g class="gla glFloat"><path d="M17 6c0 12 14 12 14 24m0-24c0 12-14 12-14 24"'.$P.'/><line x1="18.5" y1="12" x2="29.5" y2="12"'.$A.'/><line x1="21" y1="18" x2="27" y2="18"'.$A.'/><line x1="21" y1="30" x2="27" y2="30"'.$A.'/><line x1="18.5" y1="36" x2="29.5" y2="36"'.$A.'/></g>'.$E);
    $L['flask'] = array('n'=>'Lab Flask','c'=>'Medicine','s'=>$V.'<path d="M19 7h10v9l9 19a4.4 4.4 0 0 1-4 6.4H14a4.4 4.4 0 0 1-4-6.4l9-19z"'.$P.'/><line x1="15" y1="30" x2="33" y2="30"'.$A.'/><circle class="gla glFloat" cx="22" cy="35" r="1.5" fill="#667eea"/><circle class="gla glFloat glD1" cx="27" cy="34" r="1.1" fill="#94a3c8"/>'.$E);
    $L['medkit'] = array('n'=>'Medical Case','c'=>'Medicine','s'=>$V.'<g class="gla glPulse"><rect x="7" y="15" width="34" height="25" rx="4"'.$P.'/><path d="M18 15v-3.5a2.5 2.5 0 0 1 2.5-2.5h7a2.5 2.5 0 0 1 2.5 2.5V15"'.$P.'/><line x1="24" y1="22" x2="24" y2="33"'.$A.'/><line x1="18.5" y1="27.5" x2="29.5" y2="27.5"'.$A.'/></g>'.$E);
    $L['thermo'] = array('n'=>'Thermometer','c'=>'Medicine','s'=>$V.'<g class="gla glSwing"><path d="M21 8a3 3 0 0 1 6 0v20.5a6.5 6.5 0 1 1-6 0z"'.$P.'/><line x1="24" y1="18" x2="24" y2="33"'.$R.'/><circle cx="24" cy="35" r="2.6" fill="#d64560"/></g>'.$E);
    $L['bandage'] = array('n'=>'Bandage','c'=>'Medicine','s'=>$V.'<g class="gla glFloat"><g transform="rotate(-40 24 24)"><rect x="7" y="17.5" width="34" height="13" rx="6.5"'.$P.'/><line x1="19" y1="17.5" x2="19" y2="30.5"'.$S.'/><line x1="29" y1="17.5" x2="29" y2="30.5"'.$S.'/><circle cx="24" cy="22" r="1" fill="#94a3c8"/><circle cx="24" cy="26" r="1" fill="#94a3c8"/></g></g>'.$E);
    $L['bottle'] = array('n'=>'Medicine Bottle','c'=>'Medicine','s'=>$V.'<g class="gla glFloat"><rect x="18" y="6" width="12" height="6" rx="1.5"'.$P.'/><path d="M15 12h18v26a4 4 0 0 1-4 4H19a4 4 0 0 1-4-4z"'.$P.'/><line x1="24" y1="21" x2="24" y2="31"'.$A.'/><line x1="19" y1="26" x2="29" y2="26"'.$A.'/></g>'.$E);
    $L['stetho'] = array('n'=>'Stethoscope','c'=>'Medicine','s'=>$V.'<g class="gla glSwing"><path d="M14 7v11a9 9 0 0 0 18 0V7"'.$P.'/><path d="M23 27v5a8 8 0 0 0 16 0v-4"'.$P.'/><circle cx="39" cy="24" r="4"'.$A.'/></g>'.$E);
    $L['leaf'] = array('n'=>'Botanical Leaf','c'=>'Medicine','s'=>$V.'<g class="gla glSwing"><path d="M39 9C23 9 11 19 10 34c0 3 1 5 3 5 15 0 26-11 26-30z"'.$P.'/><path d="M13 37C19 27 26 19 35 13"'.$A.'/></g>'.$E);
    $L['drop'] = array('n'=>'Serum Drop','c'=>'Medicine','s'=>$V.'<g class="gla glFloat"><path d="M24 5c7 9.5 13 16 13 23.5a13 13 0 0 1-26 0C11 21 17 14.5 24 5z"'.$P.$F.'/><path d="M18 29a6.5 6.5 0 0 0 4.5 6"'.$A.'/></g>'.$E);
    $L['microscope'] = array('n'=>'Microscope','c'=>'Medicine','s'=>$V.'<g class="gla glPulse"><line x1="11" y1="41" x2="37" y2="41"'.$P.'/><path d="M22 8.5l7 2.6-6.2 16.6-7-2.6z"'.$P.'/><path d="M17.5 28c-1.5 5.5 2 9.5 8 9.5h9"'.$P.'/><line x1="14" y1="31.5" x2="24" y2="31.5"'.$A.'/></g>'.$E);
    /* ---------------- FITNESS ---------------- */
    $L['dumbbell'] = array('n'=>'Dumbbell','c'=>'Fitness','s'=>$V.'<g class="gla glRock"><g transform="rotate(-30 24 24)"><line x1="17" y1="24" x2="31" y2="24"'.$P.'/><rect x="11" y="16" width="5" height="16" rx="2"'.$P.'/><rect x="32" y="16" width="5" height="16" rx="2"'.$P.'/><rect x="6" y="19.5" width="3.4" height="9" rx="1.6"'.$A.'/><rect x="38.6" y="19.5" width="3.4" height="9" rx="1.6"'.$A.'/></g></g>'.$E);
    $L['barbell'] = array('n'=>'Barbell','c'=>'Fitness','s'=>$V.'<g class="gla glFloat"><line x1="4" y1="24" x2="44" y2="24"'.$P.'/><rect x="10.5" y="13" width="4.6" height="22" rx="2"'.$P.'/><rect x="17" y="16.5" width="3.8" height="15" rx="1.8"'.$A.'/><rect x="32.9" y="13" width="4.6" height="22" rx="2"'.$P.'/><rect x="27.2" y="16.5" width="3.8" height="15" rx="1.8"'.$A.'/></g>'.$E);
    $L['kettle'] = array('n'=>'Kettlebell','c'=>'Fitness','s'=>$V.'<g class="gla glSwing"><path d="M17 16.5c0-8.5 14-8.5 14 0"'.$P.'/><circle cx="24" cy="29" r="12"'.$P.$F.'/></g>'.$E);
    $L['biceps'] = array('n'=>'Strength Arm','c'=>'Fitness','s'=>$V.'<g class="gla glPulse"><path d="M14 8h8l-2.6 9.5C25 14.5 32 15.5 35 21c3.2 6.4-.8 14.5-9.5 16-7.4 1.2-13.6-2.4-15-10L9.5 15c-.6-4 1.3-7 4.5-7z"'.$P.'/><path d="M21 21.5c5.5-2.4 10-.6 11.8 3.6"'.$A.'/></g>'.$E);
    $L['shaker'] = array('n'=>'Shaker','c'=>'Fitness','s'=>$V.'<g class="gla glShake"><rect x="19.5" y="5.5" width="9" height="4" rx="1.6"'.$P.'/><path d="M15 9.5h18l-1.6 7H16.6z"'.$P.'/><path d="M16.8 16.5h14.4l-1.4 21.5a3.4 3.4 0 0 1-3.4 3H21.6a3.4 3.4 0 0 1-3.4-3z"'.$P.'/><line x1="18" y1="24" x2="30" y2="24"'.$A.'/><line x1="18.4" y1="30" x2="29.6" y2="30"'.$S.'/></g>'.$E);
    $L['trophy'] = array('n'=>'Trophy','c'=>'Fitness','s'=>$V.'<g class="gla glFloat"><path d="M15 7h18v10a9 9 0 0 1-18 0z"'.$G.'/><path d="M15 9.5H9a5.6 5.6 0 0 0 6.4 6.4M33 9.5h6a5.6 5.6 0 0 1-6.4 6.4"'.$G.'/><line x1="24" y1="26" x2="24" y2="33"'.$P.'/><path d="M16.5 37.5a7.5 4.5 0 0 1 15 0"'.$P.'/><line x1="14" y1="40" x2="34" y2="40"'.$P.'/></g>'.$E);
    $L['runner'] = array('n'=>'Runner','c'=>'Fitness','s'=>$V.'<g class="gla glFly"><circle cx="30" cy="9.5" r="3.6"'.$P.'/><path d="M27 16l-8 5 3.5 6-9 9.5M27 16l6 6.5 8-2M22.5 27l4.5 6-2 8"'.$P.'/><line class="glBlink" x1="7" y1="17" x2="13" y2="17"'.$S.'/><line class="glBlink glD1" x1="5" y1="23" x2="11" y2="23"'.$S.'/></g>'.$E);
    $L['plate'] = array('n'=>'Weight Plate','c'=>'Fitness','s'=>$V.'<g class="gla glSpin"><circle cx="24" cy="24" r="17"'.$P.'/><circle cx="24" cy="24" r="5"'.$A.'/><line x1="24" y1="7" x2="24" y2="12"'.$S.'/><line x1="24" y1="36" x2="24" y2="41"'.$S.'/><line x1="7" y1="24" x2="12" y2="24"'.$S.'/><line x1="36" y1="24" x2="41" y2="24"'.$S.'/></g>'.$E);
    $L['glove'] = array('n'=>'Boxing Glove','c'=>'Fitness','s'=>$V.'<g class="gla glShake"><path d="M13 19c0-7.5 5-12 12-12s12 4.5 12 12c0 5.5-2.6 9.3-7 11.3V34a3 3 0 0 1-3 3h-5a3 3 0 0 1-3-3v-3c-3.8-2-6-6.3-6-12z"'.$P.'/><path d="M13 21.5c-2.6.2-4 2-3.6 4.5.3 2.2 1.8 3.6 4.4 3.6"'.$P.'/><path d="M20 14.5c2-1.6 6-1.6 8 0"'.$A.'/></g>'.$E);
    $L['stopwatch'] = array('n'=>'Stopwatch','c'=>'Fitness','s'=>$V.'<line x1="21" y1="5.5" x2="27" y2="5.5"'.$P.'/><line x1="24" y1="5.5" x2="24" y2="10"'.$P.'/><circle cx="24" cy="27" r="15"'.$P.'/><line class="gla glSpinF" x1="24" y1="27" x2="24" y2="17.5"'.$A.' style="transform-origin:24px 27px !important;transform-box:view-box !important"/><circle cx="24" cy="27" r="1.8" fill="#2c3550"/>'.$E);
    $L['medal'] = array('n'=>'Medal','c'=>'Fitness','s'=>$V.'<g class="gla glSwing"><path d="M17.5 5.5h5.5l3.5 10.5-7 1.6z"'.$P.'/><path d="M30.5 5.5H25l-3.5 10.5 7 1.6z"'.$A.'/><circle cx="24" cy="29" r="11"'.$G.'/><path d="M24 23.5l1.7 3.4 3.8.6-2.8 2.7.7 3.8-3.4-1.8-3.4 1.8.7-3.8-2.8-2.7 3.8-.6z"'.$G.'/></g>'.$E);
    $L['flame'] = array('n'=>'Energy Flame','c'=>'Fitness','s'=>$V.'<g class="gla glPulse"><path d="M24 5c2 7.5 11.5 10.5 11.5 20.5a11.5 11.5 0 0 1-23 0C12.5 16 20 15.5 24 5z"'.$P.'/><path d="M24 20c1.4 4.4 5.4 5.6 5.4 9.9a5.4 5.4 0 0 1-10.8 0c0-4.3 4-5.5 5.4-9.9z"'.$A.'/></g>'.$E);
    $L['muscleheart'] = array('n'=>'Cardio Strength','c'=>'Fitness','s'=>$V.'<g class="gla glBeat"><path d="M24 41C11.5 32.5 6.5 25 6.5 18.2 6.5 12.6 10.8 8.5 16 8.5c3.3 0 6.3 1.7 8 4.5 1.7-2.8 4.7-4.5 8-4.5 5.2 0 9.5 4.1 9.5 9.7C41.5 25 36.5 32.5 24 41z"'.$R.'/><g transform="rotate(-25 24 23)"><line x1="18" y1="23" x2="30" y2="23"'.$A.'/><line x1="17" y1="19.5" x2="17" y2="26.5"'.$A.'/><line x1="31" y1="19.5" x2="31" y2="26.5"'.$A.'/></g></g>'.$E);
    $L['capsulejar'] = array('n'=>'Supplement Jar','c'=>'Fitness','s'=>$V.'<g class="gla glFloat"><rect x="15" y="6" width="18" height="7" rx="2"'.$P.'/><path d="M13 13h22v25a4 4 0 0 1-4 4H17a4 4 0 0 1-4-4z"'.$P.'/><g transform="rotate(-30 24 27)"><rect x="18.5" y="24.4" width="11" height="5.2" rx="2.6"'.$A.'/><line x1="24" y1="24.4" x2="24" y2="29.6"'.$A.'/></g></g>'.$E);
    /* ---------------- WORLD ---------------- */
    $L['globe'] = array('n'=>'Globe','c'=>'World','s'=>$V.'<circle cx="24" cy="24" r="16"'.$P.'/><ellipse cx="24" cy="24" rx="7.5" ry="16"'.$S.'/><line x1="8.5" y1="24" x2="39.5" y2="24"'.$S.'/><path d="M11 15.5h26M11 32.5h26"'.$S.'/><g class="glOrb"><circle cx="24" cy="3.5" r="2.2" fill="#667eea"/></g>'.$E);
    $L['globeplane'] = array('n'=>'Globe Route','c'=>'World','s'=>$V.'<circle cx="24" cy="24" r="12.5"'.$P.'/><ellipse cx="24" cy="24" rx="5.8" ry="12.5"'.$S.'/><line x1="12" y1="24" x2="36" y2="24"'.$S.'/><g class="glOrb"><g transform="translate(24 4.6) rotate(90)"><path d="M6 0L-4 -3.6l1.4 3-2.2.6 2.2.6-1.4 3z"'.$A.' fill="#fff"/></g></g>'.$E);
    $L['plane'] = array('n'=>'Aircraft','c'=>'World','s'=>$V.'<g class="gla glFly"><path d="M42 24L9 13l3.6 9-5.6 2 5.6 2L9 35z"'.$P.'/><line x1="42" y1="24" x2="14" y2="24"'.$S.'/></g>'.$E);
    $L['paperplane'] = array('n'=>'Paper Plane','c'=>'World','s'=>$V.'<g class="gla glFly"><path d="M42 8L6 21.5l11.5 5L21 38l5.5-8.5L38 34z"'.$P.'/><path d="M42 8L17.5 26.5"'.$S.'/></g><path class="glDash" d="M7 39c5.5 1.8 9.5 1.8 14 0"'.$S.'/>'.$E);
    $L['truck'] = array('n'=>'Delivery Truck','c'=>'World','s'=>$V.'<g class="gla glShake"><rect x="4.5" y="13.5" width="23" height="16" rx="2"'.$P.'/><path d="M27.5 18.5h8.5l6 6v5h-14.5z"'.$P.'/><circle class="gla glSpinF" cx="13" cy="33.5" r="4"'.$P.'/><line x1="13" y1="30.5" x2="13" y2="36.5"'.$S.'/><circle class="gla glSpinF" cx="34.5" cy="33.5" r="4"'.$P.'/><line x1="34.5" y1="30.5" x2="34.5" y2="36.5"'.$S.'/><line x1="9" y1="19" x2="18" y2="19"'.$A.'/><line x1="9" y1="23.5" x2="15" y2="23.5"'.$A.'/></g>'.$E);
    $L['ship'] = array('n'=>'Cargo Ship','c'=>'World','s'=>$V.'<g class="gla glFloat"><rect x="21" y="9" width="6" height="9"'.$P.'/><rect x="14.5" y="15" width="19" height="6"'.$P.'/><path d="M8 25h32l-4.5 9.5h-23z"'.$P.'/></g><path class="glDash" d="M6 40c4-2.6 8-2.6 12 0s8 2.6 12 0 8-2.6 12 0"'.$A.'/>'.$E);
    $L['compass'] = array('n'=>'Compass','c'=>'World','s'=>$V.'<circle cx="24" cy="24" r="17"'.$P.'/><g class="gla glSwing" style="transform-origin:24px 24px !important;transform-box:view-box !important"><path d="M24 11.5l3.6 12.5-3.6 12.5-3.6-12.5z"'.$A.'/><path d="M24 11.5l3.6 12.5h-7.2z" fill="rgba(102,126,234,.25)"'.$A.'/></g><circle cx="24" cy="24" r="2" fill="#2c3550"/>'.$E);
    $L['balloon'] = array('n'=>'Air Balloon','c'=>'World','s'=>$V.'<g class="gla glFloat"><path d="M24 5c8.5 0 14 5.8 14 13 0 8-8 12-11 16.5h-6C18 30 10 26 10 18 10 10.8 15.5 5 24 5z"'.$P.'/><path d="M24 5c3.6 0 5.8 5.8 5.8 13 0 8-2.6 12-3.8 16.5h-4C20.8 30 18.2 26 18.2 18c0-7.2 2.2-13 5.8-13z"'.$S.'/><rect x="20" y="38" width="8" height="5.5" rx="1.6"'.$P.'/></g>'.$E);
    $L['pin'] = array('n'=>'Location Pin','c'=>'World','s'=>$V.'<g class="gla glFloat"><path d="M24 4.5A13.5 13.5 0 0 1 37.5 18c0 9.5-13.5 24-13.5 24S10.5 27.5 10.5 18A13.5 13.5 0 0 1 24 4.5z"'.$P.'/><circle cx="24" cy="18" r="5"'.$A.'/></g>'.$E);
    $L['satearth'] = array('n'=>'Orbit Network','c'=>'World','s'=>$V.'<circle cx="24" cy="24" r="11.5"'.$P.'/><ellipse cx="24" cy="24" rx="5.4" ry="11.5"'.$S.'/><line x1="13" y1="24" x2="35" y2="24"'.$S.'/><g class="glOrb"><g transform="translate(24 4.2)"><rect x="-2.2" y="-1.8" width="4.4" height="3.6" rx="1"'.$A.'/><line x1="-6.5" y1="0" x2="-2.2" y2="0"'.$A.'/><line x1="2.2" y1="0" x2="6.5" y2="0"'.$A.'/></g></g>'.$E);
    $L['worldheart'] = array('n'=>'Global Care','c'=>'World','s'=>$V.'<circle cx="22" cy="24" r="14.5"'.$P.'/><ellipse cx="22" cy="24" rx="6.6" ry="14.5"'.$S.'/><line x1="8" y1="24" x2="36" y2="24"'.$S.'/><path class="gla glBeat" d="M37 29.5c2.8-2 6.5-.8 6.5 2.1 0 2.6-3.2 4.9-6.5 6.9-3.3-2-6.5-4.3-6.5-6.9 0-2.9 3.7-4.1 6.5-2.1z"'.$R.' fill="#fff"/>'.$E);
    /* ---------------- SPACE ---------------- */
    $L['rocket'] = array('n'=>'Rocket','c'=>'Space','s'=>$V.'<g class="gla glFloat"><path d="M24 4c5.5 4 7.5 10.5 7.5 17 0 4.6-1.2 8.4-2.7 11.5H19.2c-1.5-3.1-2.7-6.9-2.7-11.5 0-6.5 2-13 7.5-17z"'.$P.'/><circle cx="24" cy="17" r="3.6"'.$A.'/><path d="M16.5 25.5L11 33l6.5-1M31.5 25.5L37 33l-6.5-1"'.$P.'/><path class="glBlink" d="M21.5 33.5h5L24 41z"'.$A.'/></g>'.$E);
    $L['saturn'] = array('n'=>'Saturn','c'=>'Space','s'=>$V.'<g class="gla glSwing"><circle cx="24" cy="24" r="11"'.$P.$F.'/><path d="M35.8 20.5c4.6 1 7.2 2.7 6.7 4.6-.7 2.8-8 4.3-16.3 3.4-8.3-.9-14.6-3.9-13.9-6.7.4-1.8 3.4-2.8 8-2.9"'.$A.'/></g>'.$E);
    $L['astro'] = array('n'=>'Astronaut','c'=>'Space','s'=>$V.'<g class="gla glFloat"><circle cx="24" cy="17" r="10.5"'.$P.'/><path d="M17.5 15.5a8 5.5 0 0 1 13 0v3a8 5.5 0 0 1-13 0z"'.$A.'/><path d="M14.5 31h19l-2 8.5a3 3 0 0 1-3 2.5h-9a3 3 0 0 1-3-2.5z"'.$P.'/><line x1="20.5" y1="35.5" x2="27.5" y2="35.5"'.$A.'/></g>'.$E);
    $L['moonstars'] = array('n'=>'Night Sky','c'=>'Space','s'=>$V.'<path class="gla glFloat" d="M29 6.5a16.5 16.5 0 1 0 12.8 26A14.5 14.5 0 0 1 29 6.5z"'.$P.'/><path class="glBlink" d="M37 9.5v6M34 12.5h6"'.$A.'/><path class="glBlink glD1" d="M42 22v4M40 24h4"'.$S.'/>'.$E);
    $L['sun'] = array('n'=>'Sun','c'=>'Space','s'=>$V.'<g class="gla glSpin"><line x1="24" y1="4" x2="24" y2="9"'.$G.'/><line x1="24" y1="39" x2="24" y2="44"'.$G.'/><line x1="4" y1="24" x2="9" y2="24"'.$G.'/><line x1="39" y1="24" x2="44" y2="24"'.$G.'/><line x1="9.9" y1="9.9" x2="13.4" y2="13.4"'.$G.'/><line x1="34.6" y1="34.6" x2="38.1" y2="38.1"'.$G.'/><line x1="9.9" y1="38.1" x2="13.4" y2="34.6"'.$G.'/><line x1="34.6" y1="13.4" x2="38.1" y2="9.9"'.$G.'/></g><circle cx="24" cy="24" r="10"'.$G.'/>'.$E);
    $L['satellite'] = array('n'=>'Satellite','c'=>'Space','s'=>$V.'<g class="gla glSwing"><g transform="rotate(-35 24 24)"><rect x="19.5" y="19.5" width="9" height="9" rx="2"'.$P.'/><rect x="5.5" y="21" width="10" height="6" rx="1.4"'.$A.'/><rect x="32.5" y="21" width="10" height="6" rx="1.4"'.$A.'/><line x1="15.5" y1="24" x2="19.5" y2="24"'.$P.'/><line x1="28.5" y1="24" x2="32.5" y2="24"'.$P.'/><line x1="24" y1="19.5" x2="24" y2="14"'.$P.'/><circle cx="24" cy="12.5" r="1.6" fill="#2c3550"/></g></g>'.$E);
    $L['ufo'] = array('n'=>'UFO','c'=>'Space','s'=>$V.'<g class="gla glFloat"><path d="M17.5 17.5a7 7 0 0 1 13 0"'.$P.'/><ellipse cx="24" cy="21.5" rx="17" ry="6.5"'.$P.'/><circle class="glBlink" cx="13" cy="22.5" r="1.4" fill="#667eea"/><circle class="glBlink glD1" cx="24" cy="24.5" r="1.4" fill="#667eea"/><circle class="glBlink glD2" cx="35" cy="22.5" r="1.4" fill="#667eea"/></g><path class="glDash" d="M18 31l-4 11M30 31l4 11"'.$S.'/>'.$E);
    $L['comet'] = array('n'=>'Comet','c'=>'Space','s'=>$V.'<g class="gla glFly"><path d="M35 9.5l1.9 4.1 4.1 1.9-4.1 1.9-1.9 4.1-1.9-4.1-4.1-1.9 4.1-1.9z"'.$G.'/><path d="M28 20C21.5 27 14 32.5 5.5 36"'.$S.'/><path d="M31.5 24.5c-5 5.5-11 9.8-18 13"'.$S.'/></g>'.$E);
    $L['telescope'] = array('n'=>'Telescope','c'=>'Space','s'=>$V.'<g class="gla glSwing"><g transform="rotate(-28 24 19)"><rect x="7.5" y="15.5" width="23" height="8" rx="2.4"'.$P.'/><rect x="30.5" y="14" width="8" height="11" rx="2.4"'.$A.'/></g></g><path d="M22 28.5l-8 13M24.5 28.5l8 13M23.2 29.5v6"'.$P.'/>'.$E);
    $L['galaxy'] = array('n'=>'Galaxy','c'=>'Space','s'=>$V.'<g class="gla glSpin"><path d="M24 24c-1-8 5.5-14 14.5-13"'.$A.'/><path d="M24 24c1 8-5.5 14-14.5 13"'.$A.'/><path d="M24 24c8-1 14 5.5 13 14.5"'.$S.'/><path d="M24 24c-8 1-14-5.5-13-14.5"'.$S.'/></g><circle cx="24" cy="24" r="3.4"'.$G.'/>'.$E);
    $L['stars3'] = array('n'=>'Constellation','c'=>'Space','s'=>$V.'<path class="gla glPulse" d="M16 8v9M11.5 12.5h9"'.$P.'/><path class="gla glPulse glD1" d="M35 19v7M31.5 22.5h7"'.$A.'/><path class="gla glPulse glD2" d="M18 31v7M14.5 34.5h7"'.$S.'/><path d="M16 15l17 9M20 34l13-9"'.$S.' stroke-dasharray="2 4"/>'.$E);
    $L['atom'] = array('n'=>'Atom','c'=>'Space','s'=>$V.'<circle cx="24" cy="24" r="3.4"'.$P.'/><ellipse cx="24" cy="24" rx="18" ry="7"'.$S.' transform="rotate(28 24 24)"/><ellipse class="gla glSpin" cx="24" cy="24" rx="18" ry="7"'.$A.' transform="rotate(-28 24 24)" style="transform-origin:24px 24px !important;transform-box:view-box !important"/>'.$E);
    /* ---------------- SHOP ---------------- */
    $L['cart'] = array('n'=>'Cart','c'=>'Shop','s'=>$V.'<g class="gla glShake"><path d="M5 8h5.5l4.8 19h20l4.7-13.5H13.5"'.$P.'/><circle cx="17" cy="36" r="3.2"'.$P.'/><circle cx="32" cy="36" r="3.2"'.$P.'/></g>'.$E);
    $L['bag'] = array('n'=>'Shopping Bag','c'=>'Shop','s'=>$V.'<g class="gla glFloat"><path d="M11 15h26l-2.4 23a4 4 0 0 1-4 3.5H17.4a4 4 0 0 1-4-3.5z"'.$P.'/><path d="M17.5 20v-6.5a6.5 6.5 0 0 1 13 0V20"'.$A.'/></g>'.$E);
    $L['gift'] = array('n'=>'Gift','c'=>'Shop','s'=>$V.'<g class="gla glSwing"><rect x="8" y="16.5" width="32" height="8" rx="1.8"'.$P.'/><path d="M11 24.5h26V38a4 4 0 0 1-4 4H15a4 4 0 0 1-4-4z"'.$P.'/><line x1="24" y1="16.5" x2="24" y2="42"'.$A.'/><path d="M24 16.5c-5.5 0-8.5-2.4-8.5-5.5 0-2.3 1.8-3.6 4-3.6 3.3 0 4.5 3.6 4.5 9.1zm0 0c5.5 0 8.5-2.4 8.5-5.5 0-2.3-1.8-3.6-4-3.6-3.3 0-4.5 3.6-4.5 9.1z"'.$A.'/></g>'.$E);
    $L['tag'] = array('n'=>'Price Tag','c'=>'Shop','s'=>$V.'<g class="gla glSwing"><path d="M6.5 21.5V9a2.5 2.5 0 0 1 2.5-2.5h12.5l20 20a3 3 0 0 1 0 4.2L30.7 41.5a3 3 0 0 1-4.2 0z"'.$P.'/><circle cx="14.5" cy="14.5" r="2.6"'.$A.'/><line x1="22" y1="31.5" x2="31.5" y2="22"'.$A.'/><circle cx="23" cy="23" r="1.9"'.$A.'/><circle cx="30.5" cy="30.5" r="1.9"'.$A.'/></g>'.$E);
    $L['bolt'] = array('n'=>'Lightning','c'=>'Shop','s'=>$V.'<path class="gla glBlink" d="M26.5 4L10 27h10.5l-3 17L34 21H23.5z"'.$G.'/>'.$E);
    $L['diamond'] = array('n'=>'Diamond','c'=>'Shop','s'=>$V.'<g class="gla glFloat"><path d="M14.5 8h19l8 10.5L24 42 6.5 18.5z"'.$P.'/><path d="M6.5 18.5h35M14.5 8l4.5 10.5L24 42l5-23.5L33.5 8M18.5 18.5h11"'.$S.'/></g>'.$E);
    $L['crown'] = array('n'=>'Crown','c'=>'Shop','s'=>$V.'<g class="gla glFloat"><path d="M8.5 16.5l7.5 7.5 8-12.5 8 12.5 7.5-7.5-3 19.5h-25z"'.$G.'/><line x1="11" y1="41" x2="37" y2="41"'.$G.'/></g>'.$E);
    $L['shield'] = array('n'=>'Shield','c'=>'Shop','s'=>$V.'<g class="gla glPulse"><path d="M24 4.5l15.5 5.8V22c0 9.7-6.3 17-15.5 21.5C14.8 39 8.5 31.7 8.5 22V10.3z"'.$P.'/><path d="M16.5 23.5l5.5 5.5 10-10"'.$A.'/></g>'.$E);
    $L['star'] = array('n'=>'Star','c'=>'Shop','s'=>$V.'<path class="gla glPulse" d="M24 5.5l5.7 11.9 12.8 1.7-9.4 8.9 2.4 12.7L24 34.6l-11.5 6.1 2.4-12.7-9.4-8.9 12.8-1.7z"'.$G.'/>'.$E);
    $L['sparkles'] = array('n'=>'Sparkles','c'=>'Shop','s'=>$V.'<path class="gla glPulse" d="M19 7l3.2 8.3L30.5 18l-8.3 2.7L19 29l-3.2-8.3L7.5 18l8.3-2.7z"'.$P.'/><path class="gla glPulse glD1" d="M36 9l1.7 4.3L42 15l-4.3 1.7L36 21l-1.7-4.3L30 15l4.3-1.7z"'.$A.'/><path class="gla glPulse glD2" d="M33 29l2 5 5 2-5 2-2 5-2-5-5-2 5-2z"'.$S.'/>'.$E);
    $L['chat'] = array('n'=>'Chat','c'=>'Shop','s'=>$V.'<g class="gla glFloat"><path d="M24 6.5C13.5 6.5 5.5 13 5.5 21.5c0 4.8 2.5 9 6.5 11.8L10.5 41l8.6-4.2c1.6.3 3.2.4 4.9.4 10.5 0 18.5-6.5 18.5-15.2S34.5 6.5 24 6.5z"'.$P.'/><circle class="glBlink" cx="16.5" cy="21.5" r="1.7" fill="#667eea"/><circle class="glBlink glD1" cx="24" cy="21.5" r="1.7" fill="#667eea"/><circle class="glBlink glD2" cx="31.5" cy="21.5" r="1.7" fill="#667eea"/></g>'.$E);
    $L['phone'] = array('n'=>'Phone','c'=>'Shop','s'=>$V.'<g class="gla glShake"><rect x="12.5" y="5.5" width="22" height="37" rx="3.5"'.$P.'/><line x1="12.5" y1="11.5" x2="34.5" y2="11.5"'.$S.'/><line x1="12.5" y1="35.5" x2="34.5" y2="35.5"'.$S.'/><circle cx="23.5" cy="39" r="1.4" fill="#2c3550"/></g><path class="glBlink" d="M39.5 14a7.5 7.5 0 0 1 0 9.5M43 11a12.5 12.5 0 0 1 0 15.5"'.$A.'/>'.$E);
    $L['coin'] = array('n'=>'Coin','c'=>'Shop','s'=>$V.'<g class="gla glFloat"><circle cx="24" cy="24" r="17"'.$G.'/><circle cx="24" cy="24" r="11.5"'.$G.' stroke-dasharray="3 4"/><path d="M27.5 18.5c-.8-1.4-2.2-2-3.7-2-2.2 0-3.8 1.3-3.8 3.2 0 4.6 8 2.4 8 7 0 2-1.7 3.3-4 3.3-1.8 0-3.3-.8-4-2.2M24 14.5v2M24 31.5v2"'.$G.'/></g>'.$E);
    $L['package'] = array('n'=>'Package','c'=>'Shop','s'=>$V.'<g class="gla glFloat"><path d="M24 5.5l16.5 8v21l-16.5 8-16.5-8v-21z"'.$P.'/><path d="M7.5 13.5L24 21.5l16.5-8M24 21.5v21"'.$P.'/><path d="M15.5 9.5l16.5 8"'.$A.'/></g>'.$E);
    $L['megaphone'] = array('n'=>'Announce','c'=>'Shop','s'=>$V.'<g class="gla glSwing"><path d="M8 20.5v7a3 3 0 0 0 3 3h3.5l3.8 8.5a2 2 0 0 0 1.8 1.2h2.4a1.6 1.6 0 0 0 1.5-2.1l-2.6-7.6H23l13.5 6.5v-27L23 17.5H11a3 3 0 0 0-3 3z"'.$P.'/><path class="glBlink" d="M41 19a6.5 6.5 0 0 1 0 10"'.$A.'/></g>'.$E);
    $L['clockfast'] = array('n'=>'Express Time','c'=>'Shop','s'=>$V.'<path class="glBlink" d="M4.5 17h7M3 24h7M4.5 31h7"'.$S.'/><circle cx="28" cy="24" r="15.5"'.$P.'/><line class="gla glSpinF" x1="28" y1="24" x2="28" y2="14.5"'.$A.' style="transform-origin:28px 24px !important;transform-box:view-box !important"/><line x1="28" y1="24" x2="34.5" y2="27"'.$P.'/><circle cx="28" cy="24" r="1.7" fill="#2c3550"/>'.$E);
    return $L;
}
function gsLeSvgMarkup($id) {
    $id = preg_replace('/[^a-z0-9_]/', '', strtolower((string)$id));
    if ($id === '') return '';
    $lib = gsLeSvgLib();
    if (!isset($lib[$id])) return '';
    return '<span class="gs-lelogo" data-gs-lelogo="' . $id . '">' . $lib[$id]['s'] . '</span>';
}
function gsLeSvgListAjax() {
    if (empty($_SESSION['gs_admin'])) out(false, 'Sirf admin', array());
    $lib = gsLeSvgLib();
    $outL = array();
    foreach ($lib as $id => $it) { $outL[] = array('id'=>$id, 'name'=>$it['n'], 'cat'=>$it['c'], 'svg'=>$it['s']); }
    out(true, 'ok', array('svgs'=>$outL, 'css'=>gsLeExtraCss()));
}
// Editor se image upload (Add > Image Upload)
function gsLeImgUpload() {
    if (empty($_SESSION['gs_admin'])) out(false, 'Sirf admin');
    if (empty($_FILES['img'])) out(false, 'Image nahi mili');
    $dir = __DIR__ . '/le_imgs';
    if (!is_dir($dir)) @mkdir($dir, 0755, true);
    $fn = saveImage($_FILES['img'], $dir);
    if (!$fn) out(false, 'Upload fail - sirf jpg/png/gif/webp, max 10MB');
    $base = rtrim(str_replace('\\', '/', dirname($_SERVER['PHP_SELF'])), '/');
    out(true, 'Upload ho gaya', array('url' => $base . '/le_imgs/' . $fn));
}
// Live-edit se order form ke COD/Card toggles
function gsLeOrderOpts() {
    if (empty($_SESSION['gs_admin'])) out(false, 'Sirf admin');
    $slug = isset($_POST['slug']) ? preg_replace('/[^a-z0-9_-]/', '', strtolower(trim($_POST['slug']))) : '';
    if ($slug === '') out(false, 'Slug missing');
    $posts = loadPosts();
    for ($i = 0; $i < count($posts); $i++) {
        if (isset($posts[$i]['slug']) && $posts[$i]['slug'] === $slug) {
            if (isset($_POST['cod'])) $posts[$i]['pay_cod'] = ($_POST['cod'] !== '0');
            if (isset($_POST['cc']))  $posts[$i]['pay_cc']  = ($_POST['cc'] !== '0');
            savePosts($posts);
            out(true, 'Order options save ho gaye', array('pay_cod' => !empty($posts[$i]['pay_cod']), 'pay_cc' => !empty($posts[$i]['pay_cc'])));
        }
    }
    out(false, 'Post nahi mila');
}
// Product picker list (Add > Product card ke liye)
function gsLeProductsAjax() {
    if (empty($_SESSION['gs_admin'])) out(false, 'Sirf admin');
    $base = rtrim(str_replace('\\', '/', dirname($_SERVER['PHP_SELF'])), '/');
    $posts = loadPosts();
    $outP = array();
    foreach ($posts as $p) {
        if (empty($p['slug'])) continue;
        $img = (!empty($p['images']) && is_array($p['images'])) ? $base . '/' . gsPostWeb($p['slug']) . '/img/' . $p['images'][0] : '';
        $outP[] = array(
            'slug'  => $p['slug'],
            'title' => isset($p['title']) ? $p['title'] : $p['slug'],
            'price' => isset($p['price']) ? $p['price'] : '',
            'img'   => $img,
            'url'   => $base . '/' . gsPostWeb($p['slug']) . '/',
        );
        if (count($outP) >= 200) break;
    }
    out(true, 'ok', array('products' => $outP));
}
// "Add elements" items clean karo. Do types:
//  {id,parent,html}  -> parent selector mein naya element append
//  {id,target,attrs} -> maujooda element par data-le-popup / data-le-href attribute
function gsLeCleanAdds($adds) {
    $clean = array();
    if (!is_array($adds)) return $clean;
    $seen = array();
    foreach ($adds as $a) {
        if (!is_array($a)) continue;
        $isAttrs = (isset($a['attrs']) && is_array($a['attrs']));
        // attrs entries ka apna 'id' zaroori nahi (wo 'target' se identify hote hain)
        if (!$isAttrs) {
            if (empty($a['id'])) continue;
            $id = (string)$a['id'];
            if (!preg_match('/^leadd_[a-z0-9]{4,16}$/', $id) || isset($seen[$id])) continue;
        } else {
            $id = isset($a['id']) ? (string)$a['id'] : '';
        }
        if ($isAttrs) {
            $tgt = gsLeSel(isset($a['target']) ? $a['target'] : '');
            if ($tgt === '') continue;
            $at = array();
            foreach ($a['attrs'] as $k => $v) {
                $v = trim((string)$v);
                if ($k === 'data-le-popup' && preg_match('/^gslepop_[a-z0-9]{4,16}$/', $v)) $at[$k] = $v;
                if ($k === 'data-le-href' && preg_match('#^(https?://|/|\#)[^"\'<>\s]{0,600}$#i', $v)) $at[$k] = $v;
                if ($k === 'src' && preg_match('#^(https?://|/)[^"\'<>\s]{1,600}$#i', $v)) $at[$k] = $v;
                // style: original button/element ka inline style save (safe subset).
                // NOTE: font-family ke liye " zaroori hai (e.g. font-family:"Segoe UI",...).
                // " khud khatarnak nahi (setAttribute se lagta hai). Sirf tag-break/js block.
                if ($k === 'style' && strlen($v) <= 1600
                    && !preg_match('/[<>]|javascript:|expression\s*\(|url\s*\(\s*[^)]*?(javascript|data:)|@import|behavior\s*:|-moz-binding/i', $v)) {
                    $at[$k] = $v;
                }
                // class: safe class-list (space separated words, -/_ allowed)
                if ($k === 'class' && strlen($v) <= 300 && preg_match('/^[a-zA-Z0-9_\- ]+$/', $v)) {
                    $at[$k] = $v;
                }
            }
            if (empty($at)) continue;
            $clean[] = array('id'=>$id, 'target'=>$tgt, 'attrs'=>$at);
        } else {
            $par = gsLeSel(isset($a['parent']) ? $a['parent'] : 'body');
            if ($par === '') $par = 'body';
            $htmlv = isset($a['html']) ? (string)$a['html'] : '';
            if ($htmlv === '') continue;
            if (strlen($htmlv) > 14000) $htmlv = substr($htmlv, 0, 14000);
            $htmlv = gsSanitizeHtml($htmlv);
            // Popup kabhi khula save na ho: 'on' class + editor ke inline position styles scrub
            if (strpos($htmlv, 'gs-lepop') !== false) {
                $htmlv = preg_replace_callback('/class="([^"]*gs-lepop[^"]*)"/', function($m){
                    $cls = preg_split('/\s+/', trim($m[1]));
                    $cls = array_diff($cls, array('on','le-active','le-hov','le-editing'));
                    return 'class="' . implode(' ', $cls) . '"';
                }, $htmlv);
                $htmlv = preg_replace('/(<div[^>]*class="[^"]*gs-lepop[^"]*"[^>]*?)\s+style="[^"]*"/i', '$1', $htmlv);
            }
            if (strpos($htmlv, 'data-le="' . $id . '"') === false) continue; // apna id hona lazmi
            $entry = array('id'=>$id, 'parent'=>$par, 'html'=>$htmlv);
            // 'after' selector (alert element ke theek neeche insert ho) - validate + rakho
            if (isset($a['after'])) {
                $aft = gsLeSel((string)$a['after']);
                if ($aft !== '') $entry['after'] = $aft;
            }
            $clean[] = $entry;
        }
        $seen[$id] = 1;
        if (count($clean) >= 80) break;
    }
    return $clean;
}
// Generated pages ke liye adds applier + popup/link interactions JS
function gsLeAddApplierJS() {
    return "function gsApAdds(){if(!window.GS_LIVE_ADD)return;for(var i=0;i<GS_LIVE_ADD.length;i++){var a=GS_LIVE_ADD[i];try{if(a.attrs){var t=document.querySelector(a.target);if(t){for(var k in a.attrs)t.setAttribute(k,a.attrs[k]);}continue;}if(document.querySelector('[data-le=\"'+a.id+'\"]'))continue;var d=document.createElement('div');d.innerHTML=a.html;if(a.after){var af=null;try{af=document.querySelector(a.after);}catch(e){}if(af&&af.parentNode){while(d.firstChild)af.parentNode.insertBefore(d.firstChild,af.nextSibling);continue;}}if(a.before){var bf=null;try{bf=document.querySelector(a.before);}catch(e){}if(bf&&bf.parentNode){while(d.firstChild)bf.parentNode.insertBefore(d.firstChild,bf);continue;}}var pa=null;try{pa=document.querySelector(a.parent);}catch(e){}if(!pa)pa=document.body;while(d.firstChild)pa.appendChild(d.firstChild);}catch(e){}}}"
    . "document.addEventListener('click',function(e){if(!e.target||!e.target.closest)return;var c=e.target.closest('[data-lepop-close]');if(c){var pp=c.closest('.gs-lepop');if(pp)pp.classList.remove('on');return;}var t=e.target.closest('[data-le-popup]');if(t){var p=document.getElementById(t.getAttribute('data-le-popup'));if(p){p.classList.add('on');e.preventDefault();return;}}var l=e.target.closest('[data-le-href]');if(l&&!l.closest('.gs-lepop')){var u=l.getAttribute('data-le-href');if(u&&!/^javascript:/i.test(u)){window.location.href=u;}}});"
    . "(function(){function alTrig(node){var g=0;while(node&&node.nodeType===1&&g<6){var ns=node.nextElementSibling;if(ns&&ns.classList&&ns.classList.contains('gs-lealert'))return ns;node=node.parentElement;g++;}return null;}function initAlerts(){var as=document.querySelectorAll('.gs-lealert');for(var i=0;i<as.length;i++){var a=as[i];if(!a.hasAttribute('data-la-for'))a.setAttribute('data-la-for','');a.classList.remove('gs-la-show');a.style.display='none';}}if(document.readyState!=='loading')initAlerts();else document.addEventListener('DOMContentLoaded',initAlerts);setTimeout(initAlerts,300);function toggleAl(al){if(al.style.display==='none'||!al.classList.contains('gs-la-show')){al.style.display='';al.classList.add('gs-la-show');}else{al.classList.remove('gs-la-show');al.style.display='none';}}document.addEventListener('click',function(e){if(!e.target)return;if(e.target.closest&&e.target.closest('.gs-lealert'))return;var al=alTrig(e.target);if(al){e.preventDefault();e.stopPropagation();if(e.stopImmediatePropagation)e.stopImmediatePropagation();toggleAl(al);try{document.body.style.overflow='';}catch(x){}}},true);})();";
}

/* ================================================================
   gsScrboxJS() — Customer-facing SCREENSHOT BOX ka live behaviour
   ----------------------------------------------------------------
   Jo bhi element [data-gs-scrbox] rakhta hai (admin ne Add > Screenshot
   Box se lagaya), us par click → file picker khulta hai → chuni gayi
   image order form ke #screenshot input mein chali jati hai (order backup
   ke saath save hoti hai). Box "uploaded" state dikhata hai. Agar page par
   #screenshot input na ho to ek hidden input khud bana leta hai.
   ================================================================ */
if (!function_exists('gsScrboxJS')) {
function gsScrboxJS() {
    return "(function(){function wire(){var boxes=document.querySelectorAll('[data-gs-scrbox]');if(!boxes.length)return;"
        . "var inp=document.getElementById('screenshot');"
        . "if(!inp){inp=document.createElement('input');inp.type='file';inp.id='screenshot';inp.name='screenshot';inp.accept='image/*';inp.style.display='none';var f=document.getElementById('order-form')||document.querySelector('form');if(f){f.appendChild(inp);}else{document.body.appendChild(inp);}}"
        . "for(var i=0;i<boxes.length;i++){(function(box){if(box.__wired)return;box.__wired=1;box.style.cursor='pointer';box.addEventListener('click',function(){inp.click();});})(boxes[i]);}"
        . "inp.addEventListener('change',function(){if(inp.files&&inp.files[0]){try{if(typeof window.screenshotUploaded!=='undefined')window.screenshotUploaded=true;}catch(e){}try{screenshotUploaded=true;}catch(e){}"
        . "for(var j=0;j<boxes.length;j++){var b=boxes[j];b.style.borderColor='#16a34a';b.style.background='#f0fdf4';var t=b.querySelector('div:nth-child(2)');if(t){t.textContent='✓ Screenshot Uploaded';t.style.color='#16a34a';}var s=b.querySelector('div:nth-child(3)');if(s){s.textContent=inp.files[0].name;}var ic=b.querySelector('div:first-child');if(ic){ic.textContent='✓';}}}});}"
        . "if(document.readyState!=='loading')wire();else document.addEventListener('DOMContentLoaded',wire);"
        . "setTimeout(wire,900);setTimeout(wire,2000);})();";
}
} // end function_exists('gsScrboxJS') guard

// Live Edit v3 - REAL iframe device preview (100% accurate), floating toolbar, pro move
function gsLiveEditJS($slug, $engineJs) {
    $slugJs = json_encode($slug);
    $js = <<<'LEJS'
(function(){
  var q = new URLSearchParams(location.search);
  if (q.get('live_edit') !== '1') return;
  if (q.get('leframe') === '1') {
    // Canvas mode: shell (parent) sab kuch chalata hai. Yahan kuch nahi.
    return;
  }
  /* ================= SHELL (editor) ================= */
  var SLUG = __SLUG__;
  var ENGINE = __ENGINE__;
  try{ var _ea=document.createElement('a'); _ea.href=ENGINE; ENGINE=_ea.pathname+(_ea.search||''); }catch(e){}
  var PAGE = (window.GS_LE_PAGE==='order')?'order':'product';
  var BKEYS=['desktop','tablet','mobile','phoneL','phoneM','phoneS'];
  function emptyRules(){ return {desktop:{},tablet:{},mobile:{},phoneL:{},phoneM:{},phoneS:{},custom:{}}; }
  var LE_RULES = emptyRules();
  var LE_TXT = {};
  function loadRulesInto(g){
    LE_RULES = emptyRules();
    g = g || {};
    var nested=false, bi;
    for(bi=0;bi<BKEYS.length;bi++){ if(g[BKEYS[bi]]){ nested=true; break; } }
    if(g.custom) nested=true;
    if(nested){
      for(bi=0;bi<BKEYS.length;bi++){ var bk=BKEYS[bi]; if(g[bk]){ for(var s1 in g[bk]) LE_RULES[bk][s1]=g[bk][s1]; } }
      if(g.custom){ for(var cw in g.custom){ var wi=parseInt(cw,10); if(wi>=240&&wi<=1600){ LE_RULES.custom[String(wi)]={}; for(var s5 in g.custom[cw]) LE_RULES.custom[String(wi)][s5]=g.custom[cw][s5]; } } }
    } else { for (var s2 in g) LE_RULES.desktop[s2]=g[s2]; }
  }
  (function(){
    try{ loadRulesInto(window.GS_LIVE_RULES || {}); }catch(e){}
    try{ if(window.GS_LIVE_TXT) for(var t1 in GS_LIVE_TXT) LE_TXT[t1]=GS_LIVE_TXT[t1]; }catch(e){}
  })();
  function scrubAddHtml(h){
    if(!h || h.indexOf('gs-lepop')<0) return h;
    try{
      var d=document.createElement('div'); d.innerHTML=h;
      var ps=d.querySelectorAll('.gs-lepop');
      for(var i=0;i<ps.length;i++){
        ps[i].classList.remove('on','le-active','le-hov','le-editing');
        ps[i].style.removeProperty('position'); ps[i].style.removeProperty('top');
        ps[i].style.removeProperty('height'); ps[i].style.removeProperty('bottom');
        if(!ps[i].getAttribute('style')) ps[i].removeAttribute('style');
      }
      return d.innerHTML;
    }catch(e){ return h; }
  }
  function scrubAdds(arr){ for(var i=0;i<arr.length;i++){ if(arr[i]&&arr[i].html) arr[i].html=scrubAddHtml(arr[i].html); } return arr; }
  var LE_ADD = [];   // naye add kiye elements: {id,parent,html} ya {id,target,attrs}
  var LE_LOGO = '';  // chosen animated logo id
  try{ if(window.GS_LIVE_ADD && GS_LIVE_ADD.length) LE_ADD=scrubAdds(GS_LIVE_ADD.slice()); }catch(e){}
  try{ if(typeof GS_LE_LOGO==='string') LE_LOGO=GS_LE_LOGO; }catch(e){}
  /* ---------- UNDO / REDO (har step piche-aagay) ---------- */
  var HIST=[], HP=-1, histT=0, ORIG_TXT={};
  function snap(){ return { r:JSON.stringify(LE_RULES), t:JSON.stringify(LE_TXT), a:JSON.stringify(LE_ADD), l:LE_LOGO }; }
  function commitHist(){
    var s=snap(), cur=HIST[HP];
    if(cur && cur.r===s.r && cur.t===s.t && cur.a===s.a && cur.l===s.l) return;
    HIST=HIST.slice(0, HP+1);
    HIST.push(s); if(HIST.length>60) HIST.shift();
    HP=HIST.length-1;
    histBtns();
  }
  function schedHist(){ clearTimeout(histT); histT=setTimeout(commitHist, 350); }
  function histBtns(){
    var u=document.getElementById('leUndo'), r=document.getElementById('leRedo');
    if(u) u.classList.toggle('dim', HP<=0);
    if(r) r.classList.toggle('dim', HP>=HIST.length-1);
  }
  function restoreHist(s){
    if(!s) return;
    LE_RULES=JSON.parse(s.r); LE_TXT=JSON.parse(s.t); LE_ADD=JSON.parse(s.a); LE_LOGO=s.l;
    if(FD){
      var olds=FD.querySelectorAll('[data-le^="leadd_"]');
      for(var i=0;i<olds.length;i++) olds[i].remove();
      // text wapas: pehle originals, phir jo LE_TXT mein hai
      var k;
      for(k in ORIG_TXT){ try{ var el=FD.querySelector(k); if(el) el.innerHTML=(LE_TXT[k]!==undefined?LE_TXT[k]:ORIG_TXT[k]); }catch(e){} }
      for(k in LE_TXT){ try{ var el2=FD.querySelector(k); if(el2) el2.innerHTML=LE_TXT[k]; }catch(e){} }
      applyAddsToFrame(); applyLogo();
    }
    LE_SEL=null; clearHandles();
    syncCustomDevBtns(); injectStyle(); updLbl(); refreshPopList(); syncSizePanel(); histBtns();
    try{ renderLogoGrid(); }catch(e){}
  }
  function doUndo(){ if(editing) finishText(); clearTimeout(histT); commitHist(); if(HP>0){ HP--; restoreHist(HIST[HP]); } }
  function doRedo(){ if(HP<HIST.length-1){ HP++; restoreHist(HIST[HP]); } }
  setTimeout(commitHist, 400); // initial state
  function freshRules(){
    var fd=new FormData();
    fd.append('action','get_live_css'); fd.append('slug',SLUG); fd.append('page',PAGE);
    fetch(ENGINE,{method:'POST',body:fd}).then(function(r){return r.json();}).then(function(d){
      if(d&&d.success){
        var lc=d.live_css||{}, lt=d.live_txt||{};
        loadRulesInto(lc);
        LE_TXT={}; var t2; for(t2 in lt) LE_TXT[t2]=lt[t2];
        LE_ADD=(d.live_add&&d.live_add.length)?scrubAdds(d.live_add.slice()):[];
        if(typeof d.logo_svg==='string') LE_LOGO=d.logo_svg;
        if(d.pay_cod!==undefined) LE_PAYCOD=!!d.pay_cod;
        if(d.pay_cc!==undefined) LE_PAYCC=!!d.pay_cc;
        try{ syncCustomDevBtns(); }catch(e){}
        try{ if(FD){ applyAddsToFrame(); applyLogo(); } }catch(e){}
        injectStyle();
        if(LE_SEL) placeHandles(LE_SEL);
      }
    }).catch(function(){});
  }
  freshRules();
  var DKEY='desktop';
  // Har phone size ab APNA bucket rakhta hai (exclusive) - Phone L edit sirf Phone L par.
  // allPhone = purana 'mobile' bucket = sab phones par lagta hai.
  var DEVS={desktop:{w:0,b:'desktop',n:'Desktop'},tablet:{w:768,b:'tablet',n:'Tablet'},allPhone:{w:414,b:'mobile',n:'All Phones'},phoneL:{w:414,b:'phoneL',n:'Phone L'},phoneM:{w:390,b:'phoneM',n:'Phone M'},phoneS:{w:360,b:'phoneS',n:'Phone S'}};
  function BK(){ return DEVS[DKEY].b; }
  // bucket key -> rules object (custom:W bhi handle)
  function bkGet(bk){
    if(bk.indexOf('custom:')===0){ var w=bk.slice(7); if(!LE_RULES.custom[w]) LE_RULES.custom[w]={}; return LE_RULES.custom[w]; }
    return LE_RULES[bk];
  }
  function devW(){ var d=DEVS[DKEY]; return (d && d.w>0) ? d.w : (fwrap.offsetWidth||1280); }
  var Z=1;
  var FD=null, FW=null;
  var LE_SEL=null, editing=null, dragging=null, dmode=null, moveMode=false, movedFlag=false;
  var rulesOff=false;
  var sx=0,sy=0,sw=0,sh=0,sl=0,stp=0;
  var handles=[], hovEl=null;
  var ANIM = {leShine:'leShine 2.4s ease-in-out infinite',lePulse:'lePulse 2s ease-in-out infinite',leGlow:'leGlow 2.2s ease-in-out infinite',leFloat:'leFloat 3s ease-in-out infinite',leBounce:'leBounce 2.2s infinite',leShake:'leShake 1.6s infinite',leSpin:'leSpin 3s linear infinite',leFlip:'leFlip 3.2s ease-in-out infinite',leSwing:'leSwing 2.4s ease-in-out infinite',leHeartbeat:'leHeartbeat 1.6s ease-in-out infinite',leWobble:'leWobble 2.6s ease-in-out infinite',leFade:'leFade 2s ease-in-out infinite',leZoom:'leZoom 2.6s ease-in-out infinite',leSlide:'leSlide 3s ease-in-out infinite',leGradientMove:'leGradientMove 4s ease infinite',leBlink:'leBlink 1.2s steps(2,start) infinite',leFadeUp1:'leFadeUp .9s ease both',leSlideL1:'leSlideInL .8s ease both',leSlideR1:'leSlideInR .8s ease both',leZoomIn1:'leZoomIn .7s cubic-bezier(.2,.9,.3,1.2) both',leBounceIn1:'leBounceIn .95s ease both',leReveal1:'leReveal 1.1s ease both',leTrack1:'leTracking 1s ease both',leFadeUpR:'leFadeUp 2.4s ease infinite',leRevealR:'leReveal 2.8s ease infinite',leTrackR:'leTracking 3s ease infinite',leTxtGlow:'leTxtGlow 2s ease-in-out infinite',leHue:'leHue 5s linear infinite',le2Jelly:'le2Jelly 1.6s ease-in-out infinite',le2Rubber:'le2Rubber 1.4s ease infinite',le2Tada:'le2Tada 2s ease infinite',le2Buzz:'le2Buzz 1.1s ease-in-out infinite',le2Sheen:'le2Sheen 2.6s linear infinite',le2Border:'le2Border 1.8s ease-in-out infinite',le2Neon:'le2Neon 1.8s ease-in-out infinite',le2Ripple:'le2Ripple 1.6s ease-out infinite',le2Sway:'le2Sway 2.2s ease-in-out infinite',le2Pop3d:'le2Pop3d 2s ease-in-out infinite',le2Hue:'le2Hue 6s linear infinite',le2Breathe:'le2Breathe 2.4s ease-in-out infinite',le2Flick:'le2Flick 2.8s linear infinite',le2Wiggle:'le2Wiggle 1.6s ease-in-out infinite',le2Slidebg:'le2Slidebg 1.2s linear infinite',none:'none'};
  var INLINE_TAGS = {SPAN:1,A:1,I:1,B:1,STRONG:1,EM:1,SMALL:1,CODE:1,LABEL:1};
  var SHADOWS = ['none','0 2px 6px rgba(0,0,0,.15)','0 6px 18px rgba(0,0,0,.22)','0 12px 34px rgba(0,0,0,.3)','0 0 18px rgba(102,126,234,.8)','0 0 18px rgba(34,197,94,.8)','0 0 18px rgba(225,29,72,.8)','0 0 22px rgba(14,165,233,.85)','0 0 20px rgba(250,204,21,.85)','inset 0 2px 8px rgba(0,0,0,.25)','0 10px 0 rgba(0,0,0,.18)','0 0 0 3px rgba(102,126,234,.5)'];
  var SHNAMES = ['None','Soft','Medium','Strong','Purple Glow','Green Glow','Red Glow','Blue Neon','Gold Glow','Inset','3D Bottom','Ring'];
  var TSHADOWS = ['none','1px 1px 2px rgba(0,0,0,.4)','2px 2px 4px rgba(0,0,0,.5)','0 0 8px rgba(102,126,234,.9)','0 0 8px rgba(34,197,94,.9)','0 0 8px rgba(225,29,72,.9)','0 0 10px rgba(255,255,255,.9)','3px 3px 0 rgba(0,0,0,.25)'];
  var TSHNAMES = ['None','Light','Dark','Purple','Green','Red','White Glow','Retro 3D'];
  var COLORS=['#000000','#ffffff','#1e2634','#6b7590','#e2e6ee','#f7f9fc','#e11d48','#f43f5e','#f97316','#f59e0b','#facc15','#84cc16','#22c55e','#12a374','#14b8a6','#06b6d4','#0ea5e9','#3b82f6','#667eea','#6366f1','#764ba2','#8b5cf6','#a855f7','#d946ef','#ec4899','#c4b5fd','#4ade80','#fda4af','#fed7aa','#93c5fd'];
  var GRADS=['linear-gradient(135deg,#667eea,#764ba2)','linear-gradient(135deg,#f093fb,#f5576c)','linear-gradient(135deg,#4facfe,#00f2fe)','linear-gradient(135deg,#43e97b,#38f9d7)','linear-gradient(135deg,#fa709a,#fee140)','linear-gradient(135deg,#30cfd0,#330867)','linear-gradient(135deg,#a8edea,#fed6e3)','linear-gradient(135deg,#ff9a9e,#fecfef)','linear-gradient(135deg,#f6d365,#fda085)','linear-gradient(135deg,#2d2a3e,#1f1c2e)','linear-gradient(135deg,#22c55e,#12a374)','linear-gradient(135deg,#e11d48,#f97316)','linear-gradient(135deg,#ff0844,#ffb199)','linear-gradient(135deg,#00c6fb,#005bea)','linear-gradient(135deg,#f83600,#f9d423)','linear-gradient(135deg,#7028e4,#e5b2ca)','linear-gradient(135deg,#13547a,#80d0c7)','linear-gradient(135deg,#ff6a00,#ee0979)','linear-gradient(135deg,#a18cd1,#fbc2eb)','linear-gradient(135deg,#fad0c4,#ffd1ff)','linear-gradient(135deg,#84fab0,#8fd3f4)','linear-gradient(135deg,#fccb90,#d57eeb)','linear-gradient(135deg,#e0c3fc,#8ec5fc)','linear-gradient(135deg,#4568dc,#b06ab3)','linear-gradient(135deg,#0ba360,#3cba92)','linear-gradient(135deg,#b721ff,#21d4fd)','linear-gradient(135deg,#ffd700,#ff8c00)','linear-gradient(135deg,#141e30,#243b55)','linear-gradient(135deg,#ff9966,#ff5e62)','linear-gradient(135deg,#00b09b,#96c93d)','linear-gradient(135deg,#fc466b,#3f5efb)','linear-gradient(135deg,#c94b4b,#4b134f)','linear-gradient(135deg,#23a6d5,#23d5ab)','linear-gradient(135deg,#ee0979,#ff6a00)','linear-gradient(135deg,#f7971e,#ffd200)','linear-gradient(135deg,#34e89e,#0f3443)','linear-gradient(135deg,#dce35b,#45b649)','linear-gradient(135deg,#8e2de2,#4a00e0)','linear-gradient(135deg,#00c9ff,#92fe9d)','linear-gradient(135deg,#fc5c7d,#6a82fb)','linear-gradient(135deg,#ff9a8b,#ff6a88,#ff99ac)','linear-gradient(135deg,#fbc2eb,#a6c1ee)','linear-gradient(135deg,#fdcbf1,#e6dee9)','linear-gradient(135deg,#667db6,#0082c8,#667db6)','linear-gradient(135deg,#ffe259,#ffa751)','linear-gradient(135deg,#36d1dc,#5b86e5)','linear-gradient(135deg,#c33764,#1d2671)','linear-gradient(135deg,#11998e,#38ef7d)','linear-gradient(135deg,#ff416c,#ff4b2b)','linear-gradient(135deg,#654ea3,#eaafc8)','linear-gradient(135deg,#ed213a,#93291e)','linear-gradient(135deg,#06beb6,#48b1bf)','linear-gradient(135deg,#642b73,#c6426e)','linear-gradient(135deg,#0f0c29,#302b63,#24243e)','linear-gradient(135deg,#1a2a6c,#b21f1f,#fdbb2d)','linear-gradient(135deg,#e1eec3,#f05053)','linear-gradient(135deg,#00f260,#0575e6)'];

  /* ---------- top page ko chhupao, stage banao ---------- */
  (function(){
    var i, ch=document.body.children;
    for(i=0;i<ch.length;i++){ ch[i].style.display='none'; }
    document.body.style.margin='0';
    document.body.style.background='#262b36';
  })();
  var stage=document.createElement('div');
  stage.id='leStage';
  document.body.appendChild(stage);
  var fwrap=document.createElement('div'); fwrap.id='leFwrap';
  var frame=document.createElement('iframe'); frame.id='leFrame';
  (function(){
    var sp=new URLSearchParams(location.search);
    sp.set('live_edit','1'); sp.set('leframe','1');
    frame.src=location.pathname+'?'+sp.toString();
  })();
  fwrap.appendChild(frame); stage.appendChild(fwrap);
  var loadMsg=document.createElement('div'); loadMsg.id='leLoad'; loadMsg.textContent='Preview load ho raha hai...';
  stage.appendChild(loadMsg);

  /* ---------- shell css ---------- */
  var st=document.createElement('style');
  st.textContent =
    '#leStage{position:fixed;inset:0;overflow:auto;background:#262b36;padding:64px 10px 30px;text-align:center}'
    +'#leFwrap{display:inline-block;transform-origin:top center;transition:width .2s}'
    +'#leFrame{border:none;background:#fff;width:100%;height:calc(100vh - 100px);min-height:500px;border-radius:12px;box-shadow:0 10px 50px rgba(0,0,0,.5);display:block}'
    +'#leLoad{position:fixed;top:50%;left:50%;transform:translate(-50%,-50%);color:#9ca3c4;font:600 14px system-ui}'
    +'#leBar{position:fixed;top:10px;left:50%;transform:translateX(-50%);background:rgba(24,30,44,.82);backdrop-filter:blur(10px);-webkit-backdrop-filter:blur(10px);color:#fff;z-index:999999;box-shadow:0 6px 26px rgba(0,0,0,.45);font-family:system-ui,sans-serif;border-radius:14px;border:1px solid rgba(255,255,255,.14);max-width:99vw}'
    +'#leBar.collapsed .le-row2,#leBar.collapsed .le-lbl{display:none}'
    +'.le-row{display:flex;align-items:center;gap:6px;padding:6px 10px;flex-wrap:wrap;justify-content:center}'
    +'.le-row2{border-top:1px solid rgba(255,255,255,.1);gap:5px}'
    +'#leBar.dock-top .le-row2 .le-btn{padding:6px 8px}'
    +'.le-grip{cursor:grab;color:#c7cbe0;font-weight:800;font-size:15px;padding:2px 7px;user-select:none;border-radius:6px;background:rgba(255,255,255,.08)}'
    +'.le-grip:hover{background:#667eea;color:#fff}'
    +'.le-grip:active{cursor:grabbing}'
    +'.le-logo{font-weight:800;font-size:12px;color:#c4b5fd;white-space:nowrap;cursor:grab;user-select:none}'
    +'.le-lbl{font-size:10px;color:#9ca3c4;max-width:200px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;background:rgba(255,255,255,.08);padding:4px 8px;border-radius:6px}'
    +'.le-btn{border:none;padding:6px 9px;border-radius:8px;cursor:pointer;font-size:11px;font-weight:700;font-family:inherit;display:inline-flex;align-items:center;gap:4px;white-space:nowrap;background:rgba(255,255,255,.12);color:#fff;transition:.15s}'
    +'.le-btn svg{width:12px;height:12px;flex:0 0 auto}'
    +'.le-dev button.dim{opacity:.35}'
    +''
    +'.le-btn:hover{background:rgba(255,255,255,.25)}'
    +'.le-btn.on{background:#667eea}'
    +'.le-save{background:linear-gradient(135deg,#22c55e,#12a374)}'
    +'.le-exit{background:rgba(225,29,72,.7)}'
    +'.le-dev{background:rgba(255,255,255,.08);border-radius:9px;display:inline-flex;padding:2px;gap:2px;flex-wrap:wrap}'
    +'.le-dev button{border:none;background:none;color:#cfd3e8;padding:5px 8px;border-radius:7px;cursor:pointer;font-size:10.5px;font-weight:700}'
    +'.le-dev button.on{background:#667eea;color:#fff}'
    +'.le-panel{position:fixed;background:rgba(30,27,46,.94);backdrop-filter:blur(8px);border:1px solid #4c4668;border-radius:14px;padding:12px;z-index:999999;box-shadow:0 16px 50px rgba(0,0,0,.5);display:none;width:400px;max-width:94vw;max-height:66vh;overflow:auto;color:#fff;font-family:system-ui,sans-serif}'
    +'.le-panel.on{display:block}'
    +'.le-ptitle{font-size:12px;font-weight:800;color:#c4b5fd;margin-bottom:9px;display:flex;align-items:center;justify-content:space-between;cursor:grab;user-select:none}'
    +'.le-ptitle:active{cursor:grabbing}'
    +'.le-pgrip{color:#8b8fa8;font-size:13px;margin-right:2px}'
    +'.le-px{background:none;border:none;color:#9ca3c4;font-size:15px;cursor:pointer;padding:2px 6px}'
    +'.le-tabs{display:flex;gap:5px;margin-bottom:9px;flex-wrap:wrap}'
    +'.le-tab{flex:1;min-width:64px;background:rgba(255,255,255,.08);border:none;color:#cfd3e8;padding:6px 3px;border-radius:8px;cursor:pointer;font-size:10.5px;font-weight:700}'
    +'.le-tab.on{background:#667eea;color:#fff}'
    +'.le-grid{display:grid;grid-template-columns:repeat(10,1fr);gap:5px;margin-bottom:9px}'
    +'.le-swatch{aspect-ratio:1;border-radius:6px;cursor:pointer;border:2px solid rgba(255,255,255,.15);transition:.12s}'
    +'.le-swatch:hover{transform:scale(1.15);border-color:#fff}'
    +'.le-ggrid{display:grid;grid-template-columns:repeat(4,1fr);gap:6px;margin-bottom:9px}'
    +'.le-btgrid{display:grid;grid-template-columns:repeat(2,1fr);gap:8px;margin-bottom:6px}'
    +'.le-btcell{cursor:grab;background:rgba(255,255,255,.05);border:1px solid rgba(255,255,255,.1);border-radius:11px;padding:11px 6px;display:flex;flex-direction:column;align-items:center;gap:6px;transition:.15s}'
    +'.le-btcell:hover{background:rgba(102,126,234,.2);border-color:#667eea;transform:translateY(-2px)}'
    +'.le-btcell:active{cursor:grabbing}'
    +'.le-btprev{padding:9px 18px;font:700 12px system-ui;display:inline-block;pointer-events:none;white-space:nowrap}'
    +'.le-btname{font-size:9.5px;color:#aab;pointer-events:none;text-align:center}'
    +'@keyframes leGradientMove{0%{background-position:0% 50%}50%{background-position:100% 50%}100%{background-position:0% 50%}}'
    +'@keyframes lePulse{0%,100%{transform:scale(1)}50%{transform:scale(1.05)}}'
    +'@keyframes leGlow{0%,100%{filter:brightness(1)}50%{filter:brightness(1.35)}}'
    +'@keyframes leHeartbeat{0%,30%,100%{transform:scale(1)}12%{transform:scale(1.1)}}'
    +'@keyframes le2Jelly{0%,100%{transform:scale(1,1)}30%{transform:scale(1.18,.82)}50%{transform:scale(.85,1.15)}70%{transform:scale(1.06,.94)}}'
    +'@keyframes le2Rubber{0%,100%{transform:scale(1)}40%{transform:scale(1.12,.9)}60%{transform:scale(.95,1.05)}}'
    +'@keyframes le2Tada{0%{transform:scale(1)}10%,20%{transform:scale(.92) rotate(-3deg)}30%,50%,70%,90%{transform:scale(1.1) rotate(3deg)}40%,60%,80%{transform:scale(1.1) rotate(-3deg)}100%{transform:scale(1) rotate(0)}}'
    +'@keyframes le2Buzz{0%,100%{transform:translateX(0)}20%{transform:translateX(-2px) rotate(-1deg)}40%{transform:translateX(2px) rotate(1deg)}60%{transform:translateX(-1px)}80%{transform:translateX(1px)}}'
    +'@keyframes le2Sheen{0%{background-position:-200% 0}100%{background-position:200% 0}}'
    +'@keyframes le2Border{0%{border-color:rgba(255,255,255,.2)}50%{border-color:rgba(255,255,255,.95)}100%{border-color:rgba(255,255,255,.2)}}'
    +'@keyframes le2Neon{0%,100%{box-shadow:0 0 6px var(--g),0 0 12px var(--g)}50%{box-shadow:0 0 16px var(--g),0 0 34px var(--g),0 0 50px var(--g)}}'
    +'@keyframes le2Ripple{0%{box-shadow:0 0 0 0 var(--g)}70%{box-shadow:0 0 0 14px transparent}100%{box-shadow:0 0 0 0 transparent}}'
    +'@keyframes le2Sway{0%,100%{transform:rotate(-2.5deg)}50%{transform:rotate(2.5deg)}}'
    +'@keyframes le2Pop3d{0%,100%{transform:translateY(0)}50%{transform:translateY(-4px)}}'
    +'@keyframes le2Hue{0%{filter:hue-rotate(0deg)}100%{filter:hue-rotate(360deg)}}'
    +'@keyframes le2Breathe{0%,100%{transform:scale(1);filter:brightness(1)}50%{transform:scale(1.04);filter:brightness(1.2)}}'
    +'@keyframes le2Flick{0%,100%{opacity:1}48%{opacity:1}50%{opacity:.55}52%{opacity:1}}'
    +'@keyframes le2Wiggle{0%,100%{transform:rotate(0)}25%{transform:rotate(-4deg)}75%{transform:rotate(4deg)}}'
    +'@keyframes le2Slidebg{0%{background-position:0 0}100%{background-position:40px 0}}'
    +'.le-ppgrid{display:grid;grid-template-columns:repeat(3,1fr);gap:9px;margin-bottom:6px}'
    +'.le-ppcell{cursor:grab;display:flex;flex-direction:column;align-items:center;gap:5px;padding:6px;border-radius:10px;transition:.15s}'
    +'.le-ppcell:hover{background:rgba(102,126,234,.18);transform:translateY(-2px)}'
    +'.le-ppcell:active{cursor:grabbing}'
    +'.le-ppcell.on{background:rgba(102,126,234,.28);outline:2px solid #8b9cf5}'
    +'.le-ppprev{width:100%;height:66px;overflow:hidden;pointer-events:none}'
    +'.le-pphead{height:14px}'
    +'.le-gsw{height:30px;border-radius:8px;cursor:pointer;border:2px solid rgba(255,255,255,.15)}'
    +'.le-gsw:hover{border-color:#fff}'
    +'.le-custom{display:flex;gap:6px;align-items:center}'
    +'.le-custom input[type=color]{width:40px;height:32px;border:none;border-radius:7px;cursor:pointer;background:none;padding:0}'
    +'.le-custom input[type=text]{flex:1;background:rgba(255,255,255,.1);border:1px solid rgba(255,255,255,.2);color:#fff;border-radius:7px;padding:7px 9px;font-size:11.5px;font-family:monospace}'
    +'.le-agrid{display:grid;grid-template-columns:repeat(4,1fr);gap:6px}'
    +'.le-abtn{background:rgba(255,255,255,.08);border:1px solid rgba(255,255,255,.15);color:#fff;padding:9px 3px;border-radius:9px;cursor:pointer;font-size:10.5px;font-weight:700}'
    +'.le-abtn:hover{background:#667eea}'
    +'.le-shrow{display:flex;align-items:center;gap:8px;background:rgba(255,255,255,.06);border:1px solid rgba(255,255,255,.12);border-radius:9px;padding:7px 9px;margin-bottom:6px;cursor:pointer}'
    +'.le-shrow:hover{background:rgba(102,126,234,.3)}'
    +'.le-shdemo{width:42px;height:24px;background:#f2f2f8;border-radius:6px;flex:none}'
    +'.le-shname{font-size:11.5px;font-weight:700}'
    +'.le-sec{font-size:10.5px;color:#9ca3c4;margin:9px 0 6px;font-weight:800;letter-spacing:.5px}'
    +'.le-note{font-size:10px;color:#8b8fa8;margin-top:7px;line-height:1.5}'
    /* -- Dock (left/right sidebar) -- */
    +'.le-dockgrip{display:none;position:absolute;top:0;bottom:0;width:7px;cursor:ew-resize;background:transparent}'
    +'.le-dockgrip:hover{background:rgba(102,126,234,.5)}'
    +'#leBar.dock-left,#leBar.dock-right{top:0;bottom:0;transform:none;border-radius:0;max-width:70vw;overflow-y:auto;overflow-x:hidden;padding-bottom:14px}'
    +'#leBar.dock-left{left:0;right:auto;border-right:1px solid rgba(255,255,255,.14)}'
    +'#leBar.dock-right{right:0;left:auto;border-left:1px solid rgba(255,255,255,.14)}'
    +'#leBar.dock-left .le-dockgrip,#leBar.dock-right .le-dockgrip{display:block}'
    +'#leBar.dock-left .le-dockgrip{right:0}'
    +'#leBar.dock-right .le-dockgrip{left:0}'
    +'#leBar.dock-left .le-row,#leBar.dock-right .le-row{flex-direction:column;align-items:stretch}'
    +'#leBar.dock-left .le-dev,#leBar.dock-right .le-dev{flex-direction:column;align-items:stretch}'
    +'#leBar.dock-left .le-btn,#leBar.dock-right .le-btn{justify-content:center}'
    +'#leBar.dock-left .le-lbl,#leBar.dock-right .le-lbl{max-width:none;white-space:normal;text-align:center}'
    +'#leBar.dock-left .le-grip,#leBar.dock-right .le-grip{display:inline-block}'
    +'#leBar.dock-left .le-row2,#leBar.dock-right .le-row2{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:6px;align-content:start}'
    +'#leBar.dock-left .le-row2 .le-btn,#leBar.dock-right .le-row2 .le-btn{width:100%;justify-content:flex-start;padding:7px 8px;border:1px solid rgba(255,255,255,.09);border-radius:9px}'
    +'#leBar.dock-left .le-row2 .le-btn:hover,#leBar.dock-right .le-row2 .le-btn:hover{background:rgba(255,255,255,.2);border-color:rgba(255,255,255,.22)}'
    +'#leBar.dock-left .le-dockgrip,#leBar.dock-right .le-dockgrip{background:linear-gradient(180deg,transparent,rgba(255,255,255,.14),transparent)}'
    +'#leBar.dock-left .le-dockgrip:hover,#leBar.dock-right .le-dockgrip:hover{background:rgba(102,126,234,.45)}'
    /* -- Size / precision panel -- */
    +'.le-szgrid{display:grid;grid-template-columns:1fr 1fr;gap:8px}'
    +'.le-szfld{display:flex;flex-direction:column;gap:4px}'
    +'.le-szfld label{font-size:9.5px;color:#9ca3c4;font-weight:800;letter-spacing:.4px}'
    +'.le-szrow{display:flex;gap:5px}'
    +'.le-szrow input{flex:1;min-width:0;background:rgba(255,255,255,.1);border:1px solid rgba(255,255,255,.2);color:#fff;border-radius:7px;padding:6px 8px;font-size:12px;font-family:monospace}'
    +'.le-unit{background:rgba(255,255,255,.12);border:none;color:#cfd3e8;border-radius:7px;cursor:pointer;font-size:10px;font-weight:800;padding:0 8px}'
    +'.le-unit.on{background:#667eea;color:#fff}'
    /* -- Templates panel -- */
    +'.le-tplrow{display:flex;align-items:center;gap:7px;background:rgba(255,255,255,.06);border:1px solid rgba(255,255,255,.12);border-radius:9px;padding:7px 9px;margin-bottom:6px}'
    +'.le-tplname{flex:1;font-size:11.5px;font-weight:700;overflow:hidden;text-overflow:ellipsis;white-space:nowrap}'
    +'.le-tplmeta{font-size:9px;color:#9ca3c4}'
    +'.le-tplbtn{border:none;background:rgba(255,255,255,.12);color:#fff;padding:4px 7px;border-radius:6px;cursor:pointer;font-size:9.5px;font-weight:800}'
    +'.le-tplbtn:hover{background:#667eea}'
    +'.le-tplbtn.def{background:rgba(250,204,21,.25);color:#facc15}'
    +'.le-tplbtn.def.on{background:#facc15;color:#1e2634}'
    +'.le-tplbtn.del{background:rgba(225,29,72,.35)}'
    +'.le-tplsave{display:flex;gap:6px;margin-top:8px}'
    +'.le-tplsave input[type=text]{flex:1;background:rgba(255,255,255,.1);border:1px solid rgba(255,255,255,.2);color:#fff;border-radius:7px;padding:7px 9px;font-size:11.5px}';
  document.head.appendChild(st);

  /* ---------- toolbar ---------- */
  var bar=document.createElement('div');
  bar.id='leBar';
  function devBtnsHtml(){
    var h='<button data-dev="__all__" id="leAllDev"'+(LE_ALL_DEVICES?' class="on"':'')+' title="Sab devices par apply (ek saath)">All Devices</button>';
    var dk; for(dk in DEVS){ h+='<button data-dev="'+dk+'"'+(dk===DKEY&&!LE_ALL_DEVICES?' class="on"':'')+(DEVS[dk].custom?' title="Right-click / Del panel se hatao"':'')+'>'+DEVS[dk].n+'</button>'; }
    h+='<button data-dev="__custom__" id="leCustomDev" title="Apni width daalo (e.g. 319)">+ px</button>';
    return h;
  }
  bar.innerHTML =
    '<div class="le-row">'
    +'<span class="le-grip" id="leGrip">::</span>'
    +'<span class="le-logo" id="leLogo">LIVE EDIT <span style="font-size:9px;opacity:.7;font-weight:700">v2</span></span>'
    +'<span class="le-dev" id="leDevWrap">'+devBtnsHtml()+'</span>'
    +'<span class="le-dev"><button id="leZoomOut">-</button><button id="leZoomLbl" style="pointer-events:none">100%</button><button id="leZoomIn">+</button></span>'
    +'<span class="le-dev"><button id="leUndo" title="Undo (Ctrl+Z)"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" style="width:13px;height:13px"><path d="M9 14L4 9l5-5"/><path d="M4 9h10a6 6 0 0 1 0 12h-3"/></svg></button><button id="leRedo" title="Redo (Ctrl+Y)"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" style="width:13px;height:13px"><path d="M15 14l5-5-5-5"/><path d="M20 9H10a6 6 0 0 0 0 12h3"/></svg></button></span>'
    +'<span class="le-dev" title="Toolbar dock: Top / Left / Right"><button data-dock="top" class="on">Top</button><button data-dock="left">Left</button><button data-dock="right">Right</button></span>'
    +'<span class="le-lbl" id="leLbl">Element par click karo</span>'
    +'<button class="le-btn" id="leCollapse" title="Chhota karo">^</button>'
    +'<button class="le-btn" id="leResetEl">Reset El</button>'
    +'<button class="le-btn" id="leResetAll">Reset All</button>'
    +'<button class="le-btn le-save" id="leSave">SAVE</button>'
    +'<button class="le-btn le-exit" id="leExit">Exit</button>'
    +'</div>'
    +'<div class="le-row le-row2">'
    +'<button class="le-btn on" id="leFx" title="Saved rules preview ON/OFF">FX</button>'
    +'<button class="le-btn" id="leParent">Parent</button>'
    +'<button class="le-btn" id="leMove">Move</button>'
    +'<button class="le-btn" id="leSize" title="Exact px/% size aur position">Size</button>'
    +'<button class="le-btn" id="leText">Edit Text</button>'
    +'<button class="le-btn" id="leFontM">A-</button>'
    +'<button class="le-btn" id="leFontP">A+</button>'
    +'<button class="le-btn" id="leFontFam" title="Best font styles">🔤 Fonts</button>'
    +'<button class="le-btn" id="leFullW">Full W</button>'
    +'<button class="le-btn" id="leCenter">Center</button>'
    +'<button class="le-btn" id="leImgFit">Img Fit</button>'
    +'<button class="le-btn" id="leColor">Colors</button>'
    +'<button class="le-btn" id="leBtnShow" title="Button looks showroom">Buttons</button>'
    +'<button class="le-btn" id="lePopShow" title="Popup designs showroom">Popups</button>'
    +'<button class="le-btn" id="leSvgShow" title="SVG icons showroom - koi bhi svg replace karo">SVG</button>'
    +'<button class="le-btn" id="leShadow">Shadows</button>'
    +'<button class="le-btn" id="leAnim">Anim</button>'
    +'<button class="le-btn" id="leLayout">Layout</button>'
    +'<button class="le-btn" id="leAddBtn" title="Naya box/text/button/image/popup add karo">+ Add</button>'
    +'<button class="le-btn" id="leLogoBtn" title="Animated logo library (60+)">Logo</button>'
    +'<button class="le-btn" id="leTplBtn">Templates</button>'
    +'<button class="le-btn" id="leDel">Delete</button>'
    +'</div>'
    +'<div class="le-dockgrip" id="leDockGrip" title="Drag karke sidebar chhoti/badi karo"></div>';
  document.body.appendChild(bar);

  /* ---------- dock (top / left / right) + resize ---------- */
  var DOCK='top', DOCKW=236;
  try{ DOCK=localStorage.getItem('leDock')||'top'; DOCKW=parseInt(localStorage.getItem('leDockW'),10)||236; }catch(e){}
  if(DOCKW<170) DOCKW=170; if(DOCKW>460) DOCKW=460;
  function applyDock(){
    bar.classList.remove('dock-left','dock-right');
    bar.style.left=''; bar.style.top=''; bar.style.right=''; bar.style.width='';
    bar.style.transform='';
    if(DOCK==='left'||DOCK==='right'){
      bar.classList.add(DOCK==='left'?'dock-left':'dock-right');
      bar.style.width=DOCKW+'px';
    } else { bar.style.transform='translateX(-50%)'; bar.style.left='50%'; bar.style.top='10px'; }
    var dbs=bar.querySelectorAll('[data-dock]');
    for(var i=0;i<dbs.length;i++) dbs[i].classList.toggle('on', dbs[i].getAttribute('data-dock')===DOCK);
    try{ localStorage.setItem('leDock',DOCK); localStorage.setItem('leDockW',String(DOCKW)); }catch(e){}
    padStage();
  }
  bar.addEventListener('click', function(e){
    var d=e.target.getAttribute && e.target.getAttribute('data-dock');
    if(!d) return;
    DOCK=d; applyDock();
  });
  (function(){
    var rz=false;
    document.getElementById('leDockGrip').addEventListener('mousedown', function(e){ if(DOCK==='top') return; rz=true; e.preventDefault(); });
    document.addEventListener('mousemove', function(e){
      if(!rz) return;
      var w = DOCK==='left' ? e.clientX : (window.innerWidth - e.clientX);
      DOCKW=Math.max(170, Math.min(460, Math.round(w)));
      bar.style.width=DOCKW+'px'; padStage();
    });
    document.addEventListener('mouseup', function(){ if(rz){ rz=false; try{ localStorage.setItem('leDockW',String(DOCKW)); }catch(e){} } });
  })();

  /* toolbar draggable (sirf top mode) + collapse */
  (function(){
    var dragOn=false, ox=0, oy=0;
    function down(e){ dragOn=true; if(DOCK!=='top'){ DOCK='top'; bar.classList.remove('dock-left','dock-right'); } var r=bar.getBoundingClientRect(); ox=e.clientX-r.left; oy=e.clientY-r.top; bar.style.transform='none'; e.preventDefault(); }
    document.getElementById('leGrip').addEventListener('mousedown', down);
    document.getElementById('leLogo').addEventListener('mousedown', down);
    document.addEventListener('mousemove', function(e){ if(!dragOn) return; bar.style.left=Math.max(0,(e.clientX-ox))+'px'; bar.style.top=Math.max(0,(e.clientY-oy))+'px'; });
    document.addEventListener('mouseup', function(){ dragOn=false; });
    document.getElementById('leCollapse').onclick=function(){ bar.classList.toggle('collapsed'); this.textContent=bar.classList.contains('collapsed')?'v':'^'; padStage(); };
  })();
  function padStage(){
    stage.style.paddingTop=''; stage.style.paddingLeft=''; stage.style.paddingRight='';
    if(DOCK==='left'){ stage.style.paddingTop='16px'; stage.style.paddingLeft=(bar.offsetWidth+16)+'px'; }
    else if(DOCK==='right'){ stage.style.paddingTop='16px'; stage.style.paddingRight=(bar.offsetWidth+16)+'px'; }
    else { stage.style.paddingTop=(bar.offsetHeight+18)+'px'; }
  }
  padStage(); window.addEventListener('resize', padStage);
  setTimeout(padStage, 300);
  /* toolbar buttons par professional SVG icons */
  (function(){
    function I(p){ return '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round">'+p+'</svg>'; }
    var ICO={
      leResetEl:I('<path d="M3 12a9 9 0 1 0 3-6.7"/><path d="M3 4v5h5"/>'),
      leResetAll:I('<path d="M3 12a9 9 0 1 0 3-6.7"/><path d="M3 4v5h5"/><path d="M12 8v5l3 2"/>'),
      leSave:I('<path d="M5 3h11l5 5v13H5z"/><path d="M8 3v5h8V3"/><rect x="8" y="13" width="8" height="8"/>'),
      leExit:I('<path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"/><path d="M16 17l5-5-5-5"/><path d="M21 12H9"/>'),
      leFx:I('<path d="M12 3l2.2 5.8L20 11l-5.8 2.2L12 19l-2.2-5.8L4 11l5.8-2.2z"/>'),
      leParent:I('<path d="M12 20V8"/><path d="M6 12l6-6 6 6"/><path d="M4 3h16"/>'),
      leMove:I('<path d="M12 2v20M2 12h20"/><path d="M9 5l3-3 3 3M9 19l3 3 3-3M5 9l-3 3 3 3M19 9l3 3-3 3"/>'),
      leSize:I('<path d="M9 3H3v6M15 21h6v-6"/><path d="M3 3l7 7M21 21l-7-7"/>'),
      leText:I('<path d="M17 3l4 4L8 20l-5 1 1-5z"/>'),
      leFullW:I('<path d="M3 4v16M21 4v16"/><path d="M7 12h10M10 9l-3 3 3 3M14 9l3 3-3 3"/>'),
      leCenter:I('<path d="M4 6h16M8 12h8M6 18h12"/>'),
      leImgFit:I('<rect x="3" y="4" width="18" height="16" rx="2"/><path d="M3 16l5-5 4 4 3-3 6 6"/><circle cx="9" cy="9" r="1.5"/>'),
      leColor:I('<path d="M12 21a9 9 0 1 1 9-9c0 2-1.5 3-3 3h-2a2.5 2.5 0 0 0-2 4c.6.9 0 2-2 2z"/><circle cx="8" cy="10" r="1.1"/><circle cx="12" cy="7" r="1.1"/><circle cx="16" cy="10" r="1.1"/>'),
      leShadow:I('<rect x="4" y="4" width="12" height="12" rx="2"/><path d="M9 20h9a2 2 0 0 0 2-2V9"/>'),
      leAnim:I('<circle cx="12" cy="12" r="9"/><path d="M10 8.5l6 3.5-6 3.5z"/>'),
      leLayout:I('<rect x="3" y="3" width="8" height="8" rx="1.6"/><rect x="13" y="3" width="8" height="8" rx="1.6"/><rect x="3" y="13" width="8" height="8" rx="1.6"/><rect x="13" y="13" width="8" height="8" rx="1.6"/>'),
      leAddBtn:I('<circle cx="12" cy="12" r="9"/><path d="M12 8v8M8 12h8"/>'),
      leLogoBtn:I('<path d="M12 3l2.5 5 5.5.8-4 3.9.9 5.5L12 15.6 7.1 18.2l.9-5.5-4-3.9L9.5 8z"/>'),
      leTplBtn:I('<path d="M6 3h12a1 1 0 0 1 1 1v17l-7-4-7 4V4a1 1 0 0 1 1-1z"/>'),
      leDel:I('<path d="M4 7h16M9 7V4h6v3M6 7l1 13a2 2 0 0 0 2 2h6a2 2 0 0 0 2-2l1-13"/><path d="M10 11v6M14 11v6"/>')
    };
    for(var k in ICO){ var b=document.getElementById(k); if(b) b.innerHTML=ICO[k]+'<span class="le-cap">'+b.innerHTML+'</span>'; }
  })();
  applyDock();

  /* ---------- panels (draggable, kabhi apne aap band nahi hote) ---------- */
  function mkPanel(id, title, inner){
    var p=document.createElement('div'); p.className='le-panel'; p.id=id;
    p.innerHTML='<div class="le-ptitle"><span><span class="le-pgrip">&#9776;</span> '+title+'</span><button class="le-px" data-close="1">X</button></div>'+inner;
    document.body.appendChild(p);
    p.style.top='80px'; p.style.left='20px';
    var dOn=false, ox=0, oy=0;
    p.addEventListener('mousedown', function(e){
      e.stopPropagation();
      // title bar par (ya uske span par) drag - delegated taake innerHTML swap ke baad bhi chale
      var ti=e.target.closest ? e.target.closest('.le-ptitle') : null;
      if(ti && !(e.target.getAttribute && e.target.getAttribute('data-close'))){
        dOn=true; var r=p.getBoundingClientRect(); ox=e.clientX-r.left; oy=e.clientY-r.top; e.preventDefault();
      }
    });
    p.addEventListener('click', function(e){ e.stopPropagation(); if(e.target.getAttribute && e.target.getAttribute('data-close')){ p.classList.remove('on'); } });
    document.addEventListener('mousemove', function(e){ if(!dOn) return; p.style.left=Math.max(0,e.clientX-ox)+'px'; p.style.top=Math.max(0,e.clientY-oy)+'px'; });
    document.addEventListener('mouseup', function(){ dOn=false; });
    return p;
  }
  var sw=''; var ci; for(ci=0;ci<COLORS.length;ci++){ sw+='<div class="le-swatch" data-c="'+COLORS[ci]+'" style="background:'+COLORS[ci]+'"></div>'; }
  var gw=''; var gi; for(gi=0;gi<GRADS.length;gi++){ gw+='<div class="le-gsw" data-g="'+GRADS[gi]+'" style="background:'+GRADS[gi]+'"></div>'; }
  var colorTarget='color';
  var cp=mkPanel('lePanelColor','COLORS',
    '<div class="le-tabs">'
    +'<button class="le-tab on" data-t="color">Text</button>'
    +'<button class="le-tab" data-t="background">Background</button>'
    +'<button class="le-tab" data-t="border-color">Border</button>'
    +'<button class="le-tab" data-t="textgrad">Text Gradient</button>'
    +'</div>'
    +'<div class="le-grid" id="leSolidWrap">'+sw+'</div>'
    +'<div id="leGradWrap" style="display:none"><div class="le-sec">GRADIENTS</div><div class="le-ggrid">'+gw+'</div></div>'
    +'<div class="le-custom"><input type="color" id="leColorPick" value="#667eea"><input type="text" id="leColorHex" placeholder="#hex ya rgba(...)"><button class="le-btn" id="leColorApply">Apply</button></div>'
    +'<div class="le-note">Panel ko title se pakar ke hata sakte ho. Select hone ke baad bhi khula rehta hai.</div>');
  var bs=''; var si; for(si=0;si<SHADOWS.length;si++){ bs+='<div class="le-shrow" data-bs="'+si+'"><span class="le-shdemo" style="box-shadow:'+SHADOWS[si]+'"></span><span class="le-shname">'+SHNAMES[si]+'</span></div>'; }
  var ts=''; var ti; for(ti=0;ti<TSHADOWS.length;ti++){ ts+='<div class="le-shrow" data-ts="'+ti+'"><span class="le-shdemo" style="display:flex;align-items:center;justify-content:center;font-weight:800;color:#333;text-shadow:'+TSHADOWS[ti]+'">Aa</span><span class="le-shname">'+TSHNAMES[ti]+'</span></div>'; }
  var sp=mkPanel('lePanelShadow','SHADOWS','<div class="le-sec">BOX SHADOW (element par)</div>'+bs+'<div class="le-sec">TEXT SHADOW (likhai par)</div>'+ts);
  var TANAMES=[['leFadeUp1','Fade Up 1x'],['leSlideL1','Slide Left 1x'],['leSlideR1','Slide Right 1x'],['leZoomIn1','Zoom In 1x'],['leBounceIn1','Bounce In 1x'],['leReveal1','Reveal 1x'],['leTrack1','Letter Space 1x'],['leFadeUpR','Fade Up Loop'],['leRevealR','Reveal Loop'],['leTrackR','Letter Loop'],['leTxtGlow','Text Glow'],['leHue','Color Cycle']];
  var ANAMES=[['none','None'],['leShine','Shine'],['lePulse','Pulse'],['leGlow','Glow'],['leFloat','Float'],['leBounce','Bounce'],['leShake','Shake'],['leSpin','Spin'],['leFlip','Flip'],['leSwing','Swing'],['leHeartbeat','Heartbeat'],['leWobble','Wobble'],['leFade','Fade'],['leZoom','Zoom'],['leSlide','Slide'],['leGradientMove','Gradient Move'],['leBlink','Blink']];
  var ab=''; var ai; for(ai=0;ai<ANAMES.length;ai++){ ab+='<button class="le-abtn" data-a="'+ANAMES[ai][0]+'">'+ANAMES[ai][1]+'</button>'; }
  var tb=''; var ti2; for(ti2=0;ti2<TANAMES.length;ti2++){ tb+='<button class="le-abtn" data-a="'+TANAMES[ti2][0]+'">'+TANAMES[ti2][1]+'</button>'; }
  var apn=mkPanel('lePanelAnim','ANIMATION','<div class="le-agrid">'+ab+'</div><div class="le-sec">TEXT ANIMATIONS (1x = page khulte hi ek dafa, Loop = repeat)</div><div class="le-agrid">'+tb+'</div><div class="le-note">Gradient Move ke liye pehle Background gradient lagao. 1x wali animations live page par entry par chalti hain.</div>');
  var lyp=mkPanel('lePanelLayout','ROW LAYOUT (variants / grid)',
    '<div class="le-note" style="margin-top:0;margin-bottom:8px">Pehle variant cards ka container select karo (ya koi bhi card select karke <b>Parent</b> dabao jab tak poora row select na ho). Phir per-row chuno:</div>'
    +'<div class="le-agrid">'
    +'<button class="le-abtn" data-cols="1">1 per row</button>'
    +'<button class="le-abtn" data-cols="2">2 per row</button>'
    +'<button class="le-abtn" data-cols="3">3 per row</button>'
    +'<button class="le-abtn" data-cols="4">4 per row</button>'
    +'<button class="le-abtn" data-cols="5">5 per row</button>'
    +'<button class="le-abtn" data-cols="6">6 per row</button>'
    +'<button class="le-abtn" data-cols="7">7 per row</button>'
    +'<button class="le-abtn" data-cols="8">8 per row</button>'
    +'<button class="le-abtn" data-cols="scroll">Side Scroll</button>'
    +'</div>'
    +'<div class="le-sec">GAP (cards ke beech space)</div>'
    +'<div class="le-agrid">'
    +'<button class="le-abtn" data-gap="4">Tight</button>'
    +'<button class="le-abtn" data-gap="8">Normal</button>'
    +'<button class="le-abtn" data-gap="14">Wide</button>'
    +'<button class="le-abtn" data-gap="20">Extra</button>'
    +'</div>'
    +'<div class="le-note">Device-scoped: jo device khula hai (phone/tablet/desktop) usi par lagta hai.</div>');
  /* -- SIZE panel: Wix-style exact px/% control -- */
  var szp=mkPanel('lePanelSize','SIZE & POSITION (exact)',
    '<div class="le-szgrid">'
    +'<div class="le-szfld"><label>WIDTH</label><div class="le-szrow"><input type="number" id="leSzW" step="0.5" min="0" placeholder="auto"><button class="le-unit on" id="leSzWU" data-u="px">px</button></div></div>'
    +'<div class="le-szfld"><label>HEIGHT</label><div class="le-szrow"><input type="number" id="leSzH" step="0.5" min="0" placeholder="auto"><button class="le-unit on" id="leSzHU" data-u="px">px</button></div></div>'
    +'<div class="le-szfld"><label>LEFT (move)</label><div class="le-szrow"><input type="number" id="leSzL" step="0.5" placeholder="0"><span class="le-unit on">px</span></div></div>'
    +'<div class="le-szfld"><label>TOP (move)</label><div class="le-szrow"><input type="number" id="leSzT" step="0.5" placeholder="0"><span class="le-unit on">px</span></div></div>'
    +'</div>'
    +'<div class="le-agrid" style="margin-top:8px">'
    +'<button class="le-abtn" id="leSzWA">W auto</button>'
    +'<button class="le-abtn" id="leSzHA">H auto</button>'
    +'<button class="le-abtn" id="leSzW100">W 100%</button>'
    +'<button class="le-abtn" id="leSzPos0">Pos reset</button>'
    +'</div>'
    +'<div class="le-note">Shift+corner drag = ratio lock. Arrows = 1px move, Shift+Arrows = 1px resize, Ctrl+Arrows = 10px. Ye values usi device par lagti hain jo upar select hai (ya All Devices).</div>');
  /* -- TEMPLATES panel -- */
  var tpp=mkPanel('lePanelTpl','DESIGN TEMPLATES',
    '<div id="leTplList"><div class="le-note">Load ho raha hai...</div></div>'
    +'<div class="le-sec">CURRENT DESIGN KO TEMPLATE BANAO</div>'
    +'<div class="le-tplsave"><input type="text" id="leTplName" placeholder="Naam e.g. Cool Post"><button class="le-btn le-save" id="leTplSaveBtn">Save</button></div>'
    +'<label style="display:flex;gap:6px;align-items:center;font-size:10.5px;color:#9ca3c4;margin-top:7px;cursor:pointer"><input type="checkbox" id="leTplInclTxt"> Text changes bhi template mein save karo</label>'
    +'<div class="le-note">Apply = design editor mein load hoga (preview) - pakka karne ke liye SAVE dabao. &#9733; Default = har naye post par khud lag jayega. Post/Edit form mein bhi ye templates milte hain.</div>');
  /* -- ADD ELEMENTS panel -- */
  var addp=mkPanel('lePanelAdd','ADD ELEMENTS (naye cheezein)',
    '<div class="le-sec">NAYA ELEMENT (click = add, ya seedha page par DRAG karke chhoro)</div>'
    +'<div class="le-agrid">'
    +'<button class="le-abtn" draggable="true" data-add="box">Box</button>'
    +'<button class="le-abtn" draggable="true" data-add="heading">Heading</button>'
    +'<button class="le-abtn" draggable="true" data-add="para">Paragraph</button>'
    +'<button class="le-abtn" draggable="true" data-add="button">Button</button>'
    +'<button class="le-abtn" draggable="true" data-add="imgup">Img Upload</button>'
    +'<button class="le-abtn" draggable="true" data-add="image">Img URL</button>'
    +'<button class="le-abtn" draggable="true" data-add="popup">Popup</button>'
    +'<button class="le-abtn" draggable="true" data-add="scrbox" style="background:linear-gradient(135deg,#7c3aed,#a855f7);color:#fff">📷 Screenshot Box</button>'
    +'</div>'
    +'<div class="le-sec">GRID SYSTEM (strong layout)</div>'
    +'<div class="le-agrid">'
    +'<button class="le-abtn" draggable="true" data-add="grid1">1 Column</button>'
    +'<button class="le-abtn" draggable="true" data-add="grid2">2 Columns</button>'
    +'<button class="le-abtn" draggable="true" data-add="grid3">3 Columns</button>'
    +'<button class="le-abtn" draggable="true" data-add="grid4">4 Columns</button>'
    +'<button class="le-abtn" draggable="true" data-add="grid5">5 Columns</button>'
    +'<button class="le-abtn" draggable="true" data-add="grid6">6 Columns</button>'
    +'<button class="le-abtn" draggable="true" data-add="grid7">7 Columns</button>'
    +'</div>'
    +'<div class="le-note">Grid page par daalo, phir buttons/products/box kisi <b>COLUMN par drop</b> karo - wo us column mein FIX ho jayega, idhar udhar nahi bhagega. Column select karo to upar <b>L/C/R align, W-/W+ resize, column move/add/delete</b> ke options aate hain. Column ke <b>bahar</b> drop = free (out of grid) placement.</div>'
    +'<div class="le-sec">BOOTSTRAP GRID (row + cols, real bootstrap classes)</div>'
    +'<div class="le-agrid">'
    +'<button class="le-abtn" draggable="true" data-add="bsrow2">BS 2 Col</button>'
    +'<button class="le-abtn" draggable="true" data-add="bsrow3">BS 3 Col</button>'
    +'<button class="le-abtn" draggable="true" data-add="bsrow4">BS 4 Col</button>'
    +'<button class="le-abtn" draggable="true" data-add="bsrow6">BS 6 Col</button>'
    +'</div>'
    +'<div class="le-note">Bootstrap ka apna grid (<b>row &gt; col</b>). Ye Bootstrap ke responsive breakpoints (col-md/col-sm) use karta hai. Har col par elements drop karo.</div>'
    +'<div class="le-sec">BOOTSTRAP BUTTONS (btn btn-*)</div>'
    +'<div class="le-agrid">'
    +'<button class="le-abtn" draggable="true" data-add="bsbtn-primary" style="background:#0d6efd;color:#fff">Primary</button>'
    +'<button class="le-abtn" draggable="true" data-add="bsbtn-success" style="background:#198754;color:#fff">Success</button>'
    +'<button class="le-abtn" draggable="true" data-add="bsbtn-danger" style="background:#dc3545;color:#fff">Danger</button>'
    +'<button class="le-abtn" draggable="true" data-add="bsbtn-warning" style="background:#ffc107;color:#000">Warning</button>'
    +'<button class="le-abtn" draggable="true" data-add="bsbtn-info" style="background:#0dcaf0;color:#000">Info</button>'
    +'<button class="le-abtn" draggable="true" data-add="bsbtn-dark" style="background:#212529;color:#fff">Dark</button>'
    +'<button class="le-abtn" draggable="true" data-add="bsbtn-outline-primary" style="background:transparent;color:#0d6efd;border:1px solid #0d6efd">Outline</button>'
    +'<button class="le-abtn" draggable="true" data-add="bsbtn-primary-lg" style="background:#0d6efd;color:#fff">Primary LG</button>'
    +'</div>'
    +'<div class="le-note">Ye asli Bootstrap buttons hain (<b>class="btn btn-primary"</b>). Text double-click se edit karo, Link Lagao se link jodo.</div>'
    +'<div class="le-sec">BOOTSTRAP ALERTS (alert alert-*)</div>'
    +'<div class="le-agrid">'
    +'<button class="le-abtn" draggable="true" data-add="bsalert-primary" style="background:#cfe2ff;color:#084298">Primary</button>'
    +'<button class="le-abtn" draggable="true" data-add="bsalert-success" style="background:#d1e7dd;color:#0f5132">Success</button>'
    +'<button class="le-abtn" draggable="true" data-add="bsalert-danger" style="background:#f8d7da;color:#842029">Danger</button>'
    +'<button class="le-abtn" draggable="true" data-add="bsalert-warning" style="background:#fff3cd;color:#664d03">Warning</button>'
    +'<button class="le-abtn" draggable="true" data-add="bsalert-info" style="background:#cff4fc;color:#055160">Info</button>'
    +'<button class="le-abtn" draggable="true" data-add="bsalert-dark" style="background:#d3d3d4;color:#141619">Dark</button>'
    +'</div>'
    +'<div class="le-note">Bootstrap ke <b>alert alert-warning</b> waghera. Dismiss (close) button ke saath aate hain. Text double-click se edit karo.</div>'
    +'<div class="le-sec">READY BUTTONS</div>'
    +'<div class="le-agrid">'
    +'<button class="le-abtn" draggable="true" data-add="linkbtn">Link Button</button>'
    +'<button class="le-abtn" draggable="true" data-add="popbtn">Popup Button</button>'
    +'<button class="le-abtn" draggable="true" data-add="closebtn">Close Button</button>'
    +'<button class="le-abtn" draggable="true" data-add="product">Product + Cart</button>'
    +'</div>'
    +'<div id="leProdList" style="display:none"></div>'
    +'<div id="leOrdOpts" style="display:none"><div class="le-sec">ORDER FORM OPTIONS</div><div class="le-agrid"><button class="le-abtn" id="leTglCod">COD: ...</button><button class="le-abtn" id="leTglCc">Card: ...</button></div><div class="le-note">Ye order form ke payment options control karte hain. Save hote hi lagta hai - page reload karke dekho.</div></div>'
    +'<div class="le-sec">SELECTED ELEMENT PAR</div>'
    +'<div class="le-agrid">'
    +'<button class="le-abtn" data-act="link">Link Lagao</button>'
    +'<button class="le-abtn" data-act="popuptrig">Popup Kholo</button>'
    +'<button class="le-abtn" data-act="clearattr">Link/Popup Hatao</button>'
    +'<button class="le-abtn" data-act="delsel">Added Delete</button>'
    +'<button class="le-abtn" data-act="nukeall" style="background:rgba(225,29,72,.3)">Sab Added Saaf</button>'
    +'</div>'
    +'<div class="le-sec">POPUPS (edit karne ke liye kholo)</div>'
    +'<div id="lePopList"><div class="le-note">Koi popup nahi bana abhi.</div></div>'
    +'<div class="le-note">Naye elements ko normal tarah select/resize/color/move kar sakte ho, double-click se text edit. "Popup Kholo" = selected element par click karne se popup khulega (live page par). Link = click par URL khulega.</div>');
  /* -- LOGO panel -- */
  var logop=mkPanel('lePanelLogo','ANIMATED LOGO (60+ moving SVGs)',
    '<div class="le-tabs" id="leLogoCats"></div>'
    +'<div id="leLogoGrid" class="le-note">Load ho raha hai...</div>'
    +'<div class="le-agrid" style="margin-top:8px"><button class="le-abtn" id="leLogoNone">Default (globe)</button></div>'
    +'<div class="le-note">Logo header brand mein lagta hai. Template save karoge to logo bhi template mein fix ho jata hai - default template wala logo har naye post par aayega.</div>');
  function closePanels(){ cp.classList.remove('on'); sp.classList.remove('on'); apn.classList.remove('on'); lyp.classList.remove('on'); szp.classList.remove('on'); tpp.classList.remove('on'); addp.classList.remove('on'); logop.classList.remove('on'); stylep.classList.remove('on'); }

  /* ---------- selector path (iframe doc mein) ---------- */
  function okCls(c){ return /^[a-zA-Z_][a-zA-Z0-9_-]*$/.test(c) && c.indexOf('le-')!==0; }
  function lePath(el){
    if(!FD || !el || el===FD.body || el===FD.documentElement) return 'body';
    if(el.id && /^[a-zA-Z][a-zA-Z0-9_-]*$/.test(el.id)) return '#'+el.id;
    var parts=[], cur=el, guard=0;
    while(cur && cur!==FD.body && cur.nodeType===1 && guard<25){
      guard++;
      if(cur.id && /^[a-zA-Z][a-zA-Z0-9_-]*$/.test(cur.id)){ parts.unshift('#'+cur.id); break; }
      var dle = cur.getAttribute ? cur.getAttribute('data-le') : null;
      if(dle && /^[a-zA-Z0-9_-]+$/.test(dle)){ parts.unshift('[data-le="'+dle+'"]'); break; }
      var tag=cur.tagName.toLowerCase();
      var idx=1, sib=cur;
      while((sib=sib.previousElementSibling)){ if(sib.tagName===cur.tagName) idx++; }
      var cls='';
      if(typeof cur.className==='string' && cur.className){
        var cs=cur.className.trim().split(/\s+/);
        for(var i=0;i<cs.length;i++){ if(okCls(cs[i])){ cls='.'+cs[i]; break; } }
      }
      parts.unshift(tag+cls+':nth-of-type('+idx+')');
      cur=cur.parentElement;
    }
    if(!parts.length) return 'body';
    if(parts[0].charAt(0)!=='#' && parts[0].charAt(0)!=='[') parts.unshift('body');
    return parts.join(' > ');
  }

  /* ---------- rules ---------- */
  function B(){ return bkGet(BK()); }
  var LE_ALL_DEVICES = false;  // jab true: har edit desktop(base) bucket mein = sab devices par
  // Layout + size props (resize/move/font-size/padding waghera) sirf active device par;
  // colors/shadows/anim base(desktop) par taake sab jagah lagein
  var DEVICE_PROPS = {width:1,height:1,'min-width':1,'max-width':1,left:1,top:1,position:1,display:1,'margin-left':1,'margin-right':1,margin:1,padding:1,'font-size':1,'line-height':1,'grid-template-columns':1,'flex-wrap':1,gap:1,flex:1,'overflow-x':1,'flex-direction':1,'justify-content':1,'align-items':1};
  function bucketFor(prop){
    if(LE_ALL_DEVICES) return LE_RULES.desktop;          // All Devices mode: sab kuch base par
    if(DEVICE_PROPS[prop]) return B();                   // device-scoped (phoneL/M/S/custom bhi)
    return LE_RULES.desktop;                              // sab devices par (base)
  }
  // Active device ke liye fallback chain (chhota device -> All Phones -> Tablet -> Desktop)
  function bucketChain(){
    var b=BK(), w=devW(), ch=[bkGet(b)];
    if(b.indexOf('custom:')===0){
      if(w<=370) ch.push(LE_RULES.phoneS);
      else if(w<=400) ch.push(LE_RULES.phoneM);
      else if(w<=600) ch.push(LE_RULES.phoneL);
    }
    if(w<=600 && b!=='mobile') ch.push(LE_RULES.mobile);
    if(w<=900 && b!=='tablet') ch.push(LE_RULES.tablet);
    if(b!=='desktop') ch.push(LE_RULES.desktop);
    return ch;
  }
  function setRule(sel, prop, val){ schedHist();
    if(rulesOff){ rulesOff=false; var fxb=document.getElementById('leFx'); if(fxb) fxb.classList.add('on'); }
    var b=bucketFor(prop);
    if(!b[sel]) b[sel]={};
    if(val===''||val===null){ delete b[sel][prop]; var any=false; for(var k in b[sel]){any=true;break;} if(!any) delete b[sel]; }
    else b[sel][prop]=val;
    injectStyle();
  }
  function getRule(sel, prop){
    var b=bucketFor(prop);
    if(b[sel] && b[sel][prop]!==undefined) return b[sel][prop];
    var ch=bucketChain();
    for(var i=0;i<ch.length;i++){ var bb=ch[i]; if(bb && bb[sel] && bb[sel][prop]!==undefined) return bb[sel][prop]; }
    return null;
  }
  function bucketCss(bucket){
    var css='';
    for(var sel in bucket){
      var p=bucket[sel], d='';
      for(var k in p){
        var v=p[k];
        if(k==='animation'){ if(v==='leGradientMove'||v==='le2Sheen') d+='background-size:200% 200% !important;'; v=ANIM[v]||'none'; }

        d+=k+':'+v+' !important;';
      }
      if(d) css+=sel+'{'+d+'}';
    }
    return css;
  }
  function injectStyle(){
    if(!FD) return;
    var st2=FD.getElementById('leLiveStyle');
    if(!st2){ st2=FD.createElement('style'); st2.id='leLiveStyle'; FD.head.appendChild(st2); }
    if(rulesOff){ st2.textContent=''; return; }
    // Media query emulation: jo bucket is width par match karta hai wahi lagao (exactly jaise saved page par)
    var w=devW();
    var css=bucketCss(LE_RULES.desktop);
    if(w<=900) css+=bucketCss(LE_RULES.tablet);
    if(w<=600) css+=bucketCss(LE_RULES.mobile);
    if(w>=401&&w<=600) css+=bucketCss(LE_RULES.phoneL);
    if(w>=371&&w<=400) css+=bucketCss(LE_RULES.phoneM);
    if(w<=370) css+=bucketCss(LE_RULES.phoneS);
    var ws=[], k;
    for(k in LE_RULES.custom){ var n=parseInt(k,10); if(n>=w) ws.push(n); }
    ws.sort(function(a,b2){return b2-a;});
    for(var i=0;i<ws.length;i++) css+=bucketCss(LE_RULES.custom[String(ws[i])]);
    st2.textContent=css;
  }

  /* ---------- iframe setup ---------- */
  function frameCss(){
    var s=FD.createElement('style'); s.id='leFrameUi';
    s.textContent='.le-hov{outline:2px dashed #a78bfa !important;outline-offset:1px;cursor:pointer !important}'
      +'.gs-lealert[data-la-for]{display:inline-flex !important}'/* editor mein alert hamesha dikhe (customer par hidden) */
      +'.le-active{outline:3px solid #667eea !important;outline-offset:2px}'
      +'.le-moveon .le-active{cursor:move !important;outline-color:#f59e0b !important}'
      +'.le-editing{outline:3px solid #f59e0b !important;outline-offset:2px;cursor:text !important}'
      +'.le-handle{position:absolute;width:14px;height:14px;background:#667eea;border:3px solid #fff;border-radius:50%;box-shadow:0 2px 6px rgba(0,0,0,.4);z-index:2147483000}'
      +'.le-h-tl,.le-h-br{cursor:nwse-resize}.le-h-tr,.le-h-bl{cursor:nesw-resize}.le-h-r,.le-h-l{cursor:ew-resize}.le-h-b,.le-h-t{cursor:ns-resize}'
      +'.le-tip{position:fixed;background:#1e2634;color:#fff;font-size:12px;font-weight:700;padding:4px 9px;border-radius:6px;z-index:2147483001;pointer-events:none;display:none}'
      +'.le-delfab{position:absolute;width:27px;height:27px;background:#e11d48;border:2.5px solid #fff;border-radius:50%;display:flex;align-items:center;justify-content:center;cursor:pointer;z-index:2147483001;box-shadow:0 5px 14px rgba(225,29,72,.5)}'
      +'.le-delfab:hover{transform:scale(1.12)}'
      +'.le-delfab svg{width:13px;height:13px}'
      +'.le-menufab{position:absolute;width:27px;height:27px;background:#2c3550;border:2.5px solid #fff;border-radius:50%;display:flex;align-items:center;justify-content:center;cursor:pointer;z-index:2147483001;box-shadow:0 5px 14px rgba(20,25,50,.45)}'
      +'.le-menufab:hover{transform:scale(1.12)}.le-menufab svg{width:14px;height:14px}'
      +'.le-elmenu{position:absolute;background:#1f2437;border:1px solid #3a4260;border-radius:11px;padding:5px;z-index:2147483002;box-shadow:0 14px 40px rgba(0,0,0,.5);min-width:190px;font-family:system-ui,sans-serif}'
      +'.le-elmi{color:#e8ecff;font-size:12.5px;font-weight:600;padding:8px 11px;border-radius:8px;cursor:pointer}'
      +'.le-elmi:hover{background:#667eea}'
      +'.gs-lecol{outline:1px dashed rgba(102,126,234,.5);outline-offset:-1px;min-height:46px}'
      +'.gs-lecol.le-hov{outline:3px solid #22c55e !important;outline-offset:-3px;background:rgba(34,197,94,.14) !important}'
      +'.gs-lecol.gs-colrow{display:flex;flex-direction:row;flex-wrap:wrap;gap:12px;align-items:center;justify-content:center}'
      +'.gs-lecol.gs-colrow>*{margin:0 !important}'
      +'.gs-lecol.gs-colrow2{display:flex;flex-direction:row;flex-wrap:wrap;gap:12px;align-items:stretch}'
      +'.gs-lecol.gs-colrow2>*{margin:0 !important;flex:1 1 calc(50% - 12px);min-width:0;text-align:center}'
      +'.gs-lecol.gs-colrow2>* .gs-lebtn{width:100%}'
      +'.gs-legrid.gs-gridfix{display:flex;flex-wrap:nowrap}'
      +'.gs-legrid.gs-gridfix>*:not(.le-handle){min-width:0;flex-shrink:1}'
      +'.gs-gridfix-1>*:not(.le-handle){flex:1 1 100%;max-width:100%}'
      +'.gs-gridfix-2>*:not(.le-handle){flex:1 1 calc(50% - 8px);max-width:calc(50% - 8px)}'
      +'.gs-gridfix-3>*:not(.le-handle){flex:1 1 calc(33.33% - 8px);max-width:calc(33.33% - 8px)}'
      +'.gs-gridfix-4>*:not(.le-handle){flex:1 1 calc(25% - 8px);max-width:calc(25% - 8px)}'
      +'.gs-gridfix-5>*:not(.le-handle){flex:1 1 calc(20% - 8px);max-width:calc(20% - 8px)}'
      +'.gs-gridfix-6>*:not(.le-handle){flex:1 1 calc(16.66% - 8px);max-width:calc(16.66% - 8px)}'
      +'.gs-gridfix-7>*:not(.le-handle){flex:1 1 calc(14.28% - 8px);max-width:calc(14.28% - 8px)}'
      +'.gs-gridfix-8>*:not(.le-handle){flex:1 1 calc(12.5% - 8px);max-width:calc(12.5% - 8px)}'
      +'.le-colbar{position:absolute;display:flex;flex-direction:column;width:462px;max-width:96vw;background:#1f2437;border:1px solid #4a5480;border-radius:10px;z-index:2147483002;box-shadow:0 10px 30px rgba(0,0,0,.5);font-family:system-ui,sans-serif;overflow:hidden}'
      +'.le-colbar .le-cbhead{display:flex;align-items:center;gap:8px;background:#151a2b;padding:5px 8px;cursor:grab;user-select:none;border-bottom:1px solid #3a4260}'
      +'.le-colbar .le-cbhead:active{cursor:grabbing}'
      +'.le-colbar .le-cbgrip{color:#c7cbe0;font-size:12px;font-weight:800;background:rgba(255,255,255,.08);padding:2px 7px;border-radius:6px;letter-spacing:.5px}'
      +'.le-colbar .le-cbttl{color:#8fa0d8;font-size:10px;font-weight:800;letter-spacing:.6px;flex:1}'
      +'.le-colbar .le-cbmin{background:#2c3550;border:1px solid #3a4260;color:#e8ecff;font-size:13px;font-weight:800;width:22px;height:22px;border-radius:6px;cursor:pointer;line-height:1;padding:0}'
      +'.le-colbar .le-cbbody{display:flex;flex-wrap:wrap;align-items:center;gap:4px;padding:7px 8px;overflow:auto;max-height:320px;flex:1}'
      +'.le-colbar.le-cb-min .le-cbbody,.le-colbar.le-cb-min .le-cbres{display:none}'
      +'.le-colbar.le-cb-min{height:auto !important;width:auto !important}'
      +'.le-colbar .le-cbl{color:#8fa0d8;font-size:9.5px;font-weight:800;letter-spacing:.5px;margin-right:2px}'
      +'.le-colbar button{background:#2c3550;border:1px solid #3a4260;color:#e8ecff;font-size:10.5px;font-weight:800;padding:4px 7px;border-radius:7px;cursor:pointer;line-height:1}'
      +'.le-colbar .le-cbbody button:hover{background:#667eea}'
      +'.le-colbar i{width:1px;height:16px;background:#3a4260;display:inline-block}'
      +'.le-colbar .le-cbres{position:absolute;right:2px;bottom:2px;width:16px;height:16px;cursor:nwse-resize;background:linear-gradient(135deg,transparent 50%,#667eea 50%,#667eea 70%,transparent 70%,transparent 82%,#667eea 82%);border-radius:0 0 8px 0}'
      +'.le-colbar.le-cb-resizing{opacity:.95}'
      /* button/element animation keyframes - iframe ke andar bhi honi chahiye warna gradient move nahi karta */
      +'@keyframes leGradientMove{0%{background-position:0% 50%}50%{background-position:100% 50%}100%{background-position:0% 50%}}'
      +'@keyframes leShine{0%{background-position:-200% center}100%{background-position:200% center}}'
      +'@keyframes lePulse{0%,100%{transform:scale(1)}50%{transform:scale(1.05)}}'
      +'@keyframes leGlow{0%,100%{filter:brightness(1)}50%{filter:brightness(1.35)}}'
      +'@keyframes leFloat{0%,100%{transform:translateY(0)}50%{transform:translateY(-4px)}}'
      +'@keyframes leBounce{0%,100%{transform:translateY(0)}50%{transform:translateY(-8px)}}'
      +'@keyframes leShake{0%,100%{transform:translateX(0)}25%{transform:translateX(-3px)}75%{transform:translateX(3px)}}'
      +'@keyframes leSpin{to{transform:rotate(360deg)}}'
      +'@keyframes leSwing{0%,100%{transform:rotate(-5deg)}50%{transform:rotate(5deg)}}'
      +'@keyframes leHeartbeat{0%,30%,100%{transform:scale(1)}12%{transform:scale(1.1)}}'
      +'@keyframes leWobble{0%,100%{transform:translateX(0) rotate(0)}30%{transform:translateX(-4px) rotate(-3deg)}60%{transform:translateX(4px) rotate(3deg)}}'
      +'@keyframes leHue{0%{filter:hue-rotate(0)}100%{filter:hue-rotate(360deg)}}'
      +'@keyframes le2Sheen{0%{background-position:-200% 0}100%{background-position:200% 0}}'
      +'@keyframes le2Slidebg{0%{background-position:0 0}100%{background-position:40px 0}}'
      /* missing le2* keyframes (showroom animated buttons) - iframe mein bhi chahiye warna editor mein anim nahi dikhti */
      +'@keyframes le2Jelly{0%,100%{transform:scale(1,1)}30%{transform:scale(1.18,.82)}50%{transform:scale(.85,1.15)}70%{transform:scale(1.06,.94)}}'
      +'@keyframes le2Rubber{0%,100%{transform:scale(1)}40%{transform:scale(1.12,.9)}60%{transform:scale(.95,1.05)}}'
      +'@keyframes le2Tada{0%{transform:scale(1)}10%,20%{transform:scale(.92) rotate(-3deg)}30%,50%,70%,90%{transform:scale(1.1) rotate(3deg)}40%,60%,80%{transform:scale(1.1) rotate(-3deg)}100%{transform:scale(1) rotate(0)}}'
      +'@keyframes le2Buzz{0%,100%{transform:translateX(0)}20%{transform:translateX(-2px) rotate(-1deg)}40%{transform:translateX(2px) rotate(1deg)}60%{transform:translateX(-1px)}80%{transform:translateX(1px)}}'
      +'@keyframes le2Border{0%{border-color:rgba(255,255,255,.2)}50%{border-color:rgba(255,255,255,.95)}100%{border-color:rgba(255,255,255,.2)}}'
      +'@keyframes le2Neon{0%,100%{box-shadow:0 0 6px var(--g),0 0 12px var(--g)}50%{box-shadow:0 0 16px var(--g),0 0 34px var(--g),0 0 50px var(--g)}}'
      +'@keyframes le2Ripple{0%{box-shadow:0 0 0 0 var(--g)}70%{box-shadow:0 0 0 14px transparent}100%{box-shadow:0 0 0 0 transparent}}'
      +'@keyframes le2Sway{0%,100%{transform:rotate(-2.5deg)}50%{transform:rotate(2.5deg)}}'
      +'@keyframes le2Pop3d{0%,100%{transform:translateY(0)}50%{transform:translateY(-4px)}}'
      +'@keyframes le2Hue{0%{filter:hue-rotate(0deg)}100%{filter:hue-rotate(360deg)}}'
      +'@keyframes le2Breathe{0%,100%{transform:scale(1);filter:brightness(1)}50%{transform:scale(1.04);filter:brightness(1.2)}}'
      +'@keyframes le2Flick{0%,100%{opacity:1}48%{opacity:1}50%{opacity:.55}52%{opacity:1}}'
      +'@keyframes le2Wiggle{0%,100%{transform:rotate(0)}25%{transform:rotate(-4deg)}75%{transform:rotate(4deg)}}'
      /* missing basic le* + text keyframes (Fade/Zoom/Slide/Flip/Blink + 1x/loop text anims) */
      +'@keyframes leFlip{0%{transform:perspective(420px) rotateY(0)}100%{transform:perspective(420px) rotateY(360deg)}}'
      +'@keyframes leFade{0%,100%{opacity:1}50%{opacity:.35}}'
      +'@keyframes leZoom{0%,100%{transform:scale(1)}50%{transform:scale(1.15)}}'
      +'@keyframes leSlide{0%,100%{transform:translateX(-6px)}50%{transform:translateX(6px)}}'
      +'@keyframes leBlink{0%,49%{opacity:1}50%,100%{opacity:0}}'
      +'@keyframes leFadeUp{from{opacity:0;transform:translateY(18px)}to{opacity:1;transform:none}}'
      +'@keyframes leSlideInL{from{opacity:0;transform:translateX(-42px)}to{opacity:1;transform:none}}'
      +'@keyframes leSlideInR{from{opacity:0;transform:translateX(42px)}to{opacity:1;transform:none}}'
      +'@keyframes leZoomIn{from{opacity:0;transform:scale(.55)}to{opacity:1;transform:scale(1)}}'
      +'@keyframes leBounceIn{0%{opacity:0;transform:scale(.5)}60%{opacity:1;transform:scale(1.08)}80%{transform:scale(.96)}100%{transform:scale(1)}}'
      +'@keyframes leReveal{from{clip-path:inset(0 100% 0 0)}to{clip-path:inset(0 0 0 0)}}'
      +'@keyframes leTracking{from{letter-spacing:.45em;opacity:0}to{letter-spacing:normal;opacity:1}}'
      +'@keyframes leTxtGlow{0%,100%{text-shadow:0 0 0 rgba(102,126,234,0)}50%{text-shadow:0 0 18px rgba(102,126,234,.95)}}';
    FD.head.appendChild(s);
  }
  var tip=null;
  function applyDev(){
    var d=DEVS[DKEY];
    if(d.w===0){ fwrap.style.width='min(1280px, 96vw)'; }
    else { fwrap.style.width=d.w+'px'; }
    injectStyle(); updLbl();
    if(LE_SEL) placeHandles(LE_SEL);
  }
  function applyZoom(){
    fwrap.style.transform=(Z===1?'none':'scale('+Z+')');
    document.getElementById('leZoomLbl').textContent=Math.round(Z*100)+'%';
  }
  frame.addEventListener('load', function(){
    FD=frame.contentDocument; FW=frame.contentWindow;
    loadMsg.style.display='none';
    frameCss();
    tip=FD.createElement('div'); tip.className='le-tip'; FD.body.appendChild(tip);
    attachFrameEvents();
    try{ dgBindFrame(); }catch(e){}
    injectStyle(); applyDev();
    try{ applyAddsToFrame(); applyLogo(); }catch(e){}
    leSvgFetch();
    function syncH(){ try{ frame.style.height=Math.max(FD.documentElement.scrollHeight, window.innerHeight-100)+'px'; }catch(e){} }
    syncH(); setInterval(syncH, 1200);
  });

  /* ---------- handles ---------- */
  var delFab=null, menuFab=null;
  function clearHandles(){ for(var i=0;i<handles.length;i++){ try{handles[i].remove();}catch(e){} } handles=[]; if(delFab){ try{delFab.remove();}catch(e){} delFab=null; } if(menuFab){ try{menuFab.remove();}catch(e){} menuFab=null; } if(colBar){ try{colBar.remove();}catch(e){} colBar=null; } try{ var em=FD&&FD.getElementById('leElMenu'); if(em) em.remove(); }catch(e){} }
  function doDeleteSelected(){
    if(!LE_SEL) return;
    // AGAR selected element kisi POPUP ke andar (ya khud popup) hai -> poocho:
    // poora popup delete karna hai ya sirf ye element? (adhoora delete se bug bachne ke liye)
    var popRoot = (LE_SEL.closest ? LE_SEL.closest('.gs-lepop') : null);
    if(popRoot){
      var isWhole = (LE_SEL===popRoot || (LE_SEL.classList && LE_SEL.classList.contains('gs-lepop-card')));
      var msg = isWhole
        ? 'Poora popup delete karna hai?'
        : 'Poora popup delete karna hai?\n\nOK = poora popup delete\nCancel = sirf ye ek element delete';
      if(confirm(msg)){
        // poora popup delete (triggers cascade)
        var pid = popRoot.id;
        var par = addedRoot(popRoot);
        if(pid) nukePopup(pid);
        if(par && par.getAttribute('data-le')) nukeAdded(par.getAttribute('data-le'));
        else { try{ popRoot.remove(); }catch(e){} }
        LE_SEL=null; clearHandles(); updLbl();
        try{ refreshPopList(); }catch(e){}
        schedHist();
        return;
      }
      // Cancel -> sirf selected element hatao (neeche normal flow)
    }
    var ar=addedRoot(LE_SEL);
    if(ar && ar!==LE_SEL){
      // added element ke ANDAR ka child - sirf yehi hatao, poora nahi
      var item=findAddItem(ar.getAttribute('data-le'));
      LE_SEL.remove();
      if(item) item.html=cleanAddedHtml(ar);
      LE_SEL=null; clearHandles(); updLbl(); schedHist();
      return;
    }
    if(ar){ delAddedSelected(); return; }
    setRule(lePath(LE_SEL),'display','none');
    LE_SEL=null; clearHandles(); updLbl();
  }
  function fabPos(el){
    var fx=elIsFixed(el);
    var r=el.getBoundingClientRect(), X=fx?0:(FW.scrollX||FW.pageXOffset||0), Y=fx?0:(FW.scrollY||FW.pageYOffset||0);
    return [r.right+X-12, Math.max(2, r.top+Y-33), fx?'fixed':'absolute'];
  }
  var dragRAF=0, lastCX=0, lastCY=0, lastSh=false, dragCur=null;
  function R01(n){ return Math.round(n*10)/10; }
  function startDrag(el, m, e){
    dragging=el; dmode=m; sx=e.clientX; sy=e.clientY;
    var cs=null; try{ cs=FW.getComputedStyle(el); }catch(er){}
    sw=cs?parseFloat(cs.width):NaN;  if(!isFinite(sw)||sw<=0) sw=el.offsetWidth;
    sh=cs?parseFloat(cs.height):NaN; if(!isFinite(sh)||sh<=0) sh=el.offsetHeight;
    sl=parseFloat(getRule(lePath(el),'left'))||0;
    stp=parseFloat(getRule(lePath(el),'top'))||0;
    dragCur={w:sw,h:sh,l:sl,t:stp,mw:false,mh:false,ml:false,mt:false};
    if(m==='move'||m==='l'||m==='t'||m==='tl'||m==='tr'||m==='bl') ensureRel(lePath(el));
    lastCX=sx; lastCY=sy; lastSh=!!e.shiftKey;
    if(tip) tip.style.display='block';
  }
  /* 60fps rAF tick - inline styles se instant preview, rules sirf mouseup par commit */
  function dragTick(){
    dragRAF=0;
    if(!dragging||!dragCur) return;
    var dx=lastCX-sx, dy=lastCY-sy, st=dragging.style, c=dragCur;
    if(dmode==='move'){
      c.l=sl+dx; c.t=stp+dy; c.ml=true; c.mt=true;
      st.left=c.l+'px'; st.top=c.t+'px';
      if(tip) tip.textContent='left: '+R01(c.l)+'px, top: '+R01(c.t)+'px';
      // MAGNET: jis column par snap hoga use green highlight karo
      var isColDrag=(dragging.classList && dragging.classList.contains('gs-lecol'));
      if(!isColDrag){
        var nc=findNearestCol(dragging);
        if(nc!==magCol){
          if(magCol){ try{ magCol.classList.remove('le-hov'); }catch(e){} }
          magCol=nc;
          if(magCol){ try{ magCol.classList.add('le-hov'); }catch(e){} }
        }
      }
    } else {
      var right=(dmode==='r'||dmode==='br'||dmode==='tr');
      var left=(dmode==='l'||dmode==='bl'||dmode==='tl');
      var bottom=(dmode==='b'||dmode==='br'||dmode==='bl');
      var top=(dmode==='t'||dmode==='tl'||dmode==='tr');
      var corner=(dmode==='tl'||dmode==='tr'||dmode==='bl'||dmode==='br');
      var ratio=(lastSh && sw>0 && sh>0);
      var doW = right||left||(ratio&&(top||bottom));
      var doH = top||bottom||(ratio&&(left||right));
      var nw=sw, nh=sh, rt=sh/sw;
      if(right) nw=sw+dx;
      if(left)  nw=sw-dx;
      if(bottom) nh=sh+dy;
      if(top)    nh=sh-dy;
      if(ratio){
        if(corner){ if(Math.abs(dx)>=Math.abs(dy)) nh=nw*rt; else nw=nh/rt; }
        else if(right||left) nh=nw*rt;
        else nw=nh/rt;
      }
      if(nw<16){ nw=16; if(ratio) nh=nw*rt; }
      if(nh<12){ nh=12; if(ratio){ nw=nh/rt; if(nw<16) nw=16; } }
      if(doW){ c.w=nw; c.mw=true; st.width=nw+'px'; }
      if(doH){ c.h=nh; c.mh=true; st.height=nh+'px'; }
      // anchor-perfect: clamp ke bawajood opposite kinara bilkul fixed rehta hai
      if(left && doW){ c.l=sl+(sw-nw); c.ml=true; st.left=c.l+'px'; }
      if(top && doH){ c.t=stp+(sh-nh); c.mt=true; st.top=c.t+'px'; }
      if(tip) tip.textContent=R01(doW?nw:dragging.offsetWidth)+' x '+R01(doH?nh:dragging.offsetHeight)+' px'+(ratio?' (ratio)':'');
    }
    if(tip){ tip.style.left=(lastCX+14)+'px'; tip.style.top=(lastCY+14)+'px'; }
    repositionHandles(dragging);
    // Size panel live numbers
    if(szp && szp.classList.contains('on')){
      function put(id,on,v){ var i2=document.getElementById(id); if(i2&&document.activeElement!==i2&&on) i2.value=R01(v); }
      put('leSzW',c.mw,c.w); put('leSzH',c.mh,c.h); put('leSzL',c.ml,c.l); put('leSzT',c.mt,c.t);
    }
  }
  function queueDrag(cx,cy,shift){
    lastCX=cx; lastCY=cy; lastSh=!!shift; movedFlag=true;
    if(!dragRAF){ var raf=(FW&&FW.requestAnimationFrame)?FW.requestAnimationFrame.bind(FW):window.requestAnimationFrame.bind(window); dragRAF=raf(dragTick); }
  }
  /* MAGNET: cursor ke qareeb wala column dhoondo (andar ho ya thoda bahar bhi) */
  var magCol=null; // is waqt highlight/magnet wala column
  function findNearestCol(dragEl){
    if(!FD) return null;
    var fr=frame.getBoundingClientRect();
    var px=(lastCX-fr.left)/Z, py=(lastCY-fr.top)/Z;
    // 1) seedha point par column ho to wahi (drag element khud pointer-events skip)
    var prevPE='';
    if(dragEl && dragEl.style){ prevPE=dragEl.style.pointerEvents; dragEl.style.pointerEvents='none'; }
    var dropEl=null; try{ dropEl=FD.elementFromPoint(px,py); }catch(e){}
    if(dragEl && dragEl.style){ dragEl.style.pointerEvents=prevPE; }
    if(dropEl){
      var cur=dropEl,g=0;
      while(cur&&cur!==FD.body&&g<12){
        if(cur.classList&&cur.classList.contains('gs-lecol')&&cur!==dragEl&&!cur.contains(dragEl)) return cur;
        cur=cur.parentElement;g++;
      }
    }
    // 2) koi column andar nahi mila - sabse qareeb wale ka center nikaalo (magnet)
    var cols=FD.querySelectorAll('.gs-lecol');
    var best=null,bestD=Infinity;
    for(var i=0;i<cols.length;i++){
      var col=cols[i];
      if(col===dragEl||col.contains(dragEl)) continue;
      var r=col.getBoundingClientRect();
      var cx=(r.left+r.width/2-fr.left)/Z, cy=(r.top+r.height/2-fr.top)/Z;
      // tolerance: column ke ird gird ~120px tak magnet lagega
      var withinX=(px>=(r.left-fr.left)/Z-120 && px<=(r.right-fr.left)/Z+120);
      var withinY=(py>=(r.top-fr.top)/Z-120 && py<=(r.bottom-fr.top)/Z+120);
      if(!withinX||!withinY) continue;
      var d=(px-cx)*(px-cx)+(py-cy)*(py-cy);
      if(d<bestD){ bestD=d; best=col; }
    }
    return best;
  }
  function clearMag(){ if(magCol){ try{ magCol.classList.remove('le-hov'); }catch(e){} magCol=null; } }
  function endDrag(){
    if(!dragging) return;
    if(dragRAF){ try{ ((FW&&FW.cancelAnimationFrame)?FW.cancelAnimationFrame.bind(FW):window.cancelAnimationFrame.bind(window))(dragRAF); }catch(e){} dragRAF=0; }
    var el=dragging, sel=lePath(el), c=dragCur;
    dragging=null; dragCur=null;
    var st=el.style;
    st.removeProperty('width'); st.removeProperty('height'); st.removeProperty('left'); st.removeProperty('top');
    if(c){
      var isCol=(el.classList && el.classList.contains('gs-lecol'));
      // NEW: move mode mein column par (ya uske qareeb) drop ho to element column mein shift karo
      if(dmode==='move' && !isCol){
        try{
          var targetCol=findNearestCol(el);  // MAGNET: andar ho ya thoda bahar bhi, qareeb wala column
          clearMag();
          if(targetCol){
              var aroot2=addedRoot(el)||el;
              setRule(lePath(aroot2),'position','');setRule(lePath(aroot2),'left','');setRule(lePath(aroot2),'top','');setRule(lePath(aroot2),'transform','');
              var it2=findAddItem(aroot2.getAttribute('data-le'));
              if(it2){
                // Already-added element: bas parent badlo aur HTML refresh karo
                gridClearPh(targetCol);
                targetCol.appendChild(aroot2);
                it2.parent=lePath(targetCol);it2.html=cleanAddedHtml(aroot2);
                gridSaveHtml(targetCol);
                if(tip)tip.style.display='none';
                schedHist();selectEl(aroot2);
                setTimeout(function(){movedFlag=false;},50);
                return;
              } else {
                // ORIGINAL variant/element: original ko uski jagah HIDE karo,
                // aur uska CLONE column mein daalo (LE_ADD mein register).
                // (Node ko move nahi karte - warna hide selector usi node ko chhupa de aur wo gaib ho jaye)
                var origSel2=lePath(aroot2);
                // 1) clone banao, uska koi purana leadd_/id na rahe
                var clone2=aroot2.cloneNode(true);
                var newIdc=newId('leadd');
                clone2.setAttribute('data-le', newIdc);
                // purana id hata do - warna original ka #id hide-rule clone ko bhi chhupa dega (duplicate id)
                if(clone2.id) clone2.removeAttribute('id');
                clone2.style.removeProperty('position');
                clone2.style.removeProperty('left');
                clone2.style.removeProperty('top');
                clone2.style.removeProperty('transform');
                clone2.style.removeProperty('display');
                // 2) clone ko column mein daalo
                gridClearPh(targetCol);
                targetCol.appendChild(clone2);
                // 3) LE_ADD mein register (parent = target column)
                var addItem2={id:newIdc, parent:lePath(targetCol), html:cleanAddedHtml(clone2)};
                LE_ADD.push(addItem2);
                // 4) ORIGINAL ko uski jagah hide karo (SAB devices par) - duplicate na aaye
                if(origSel2 && origSel2!=='body'){
                  var _prevAll=LE_ALL_DEVICES; LE_ALL_DEVICES=true;
                  setRule(origSel2,'display','none');
                  LE_ALL_DEVICES=_prevAll;
                }
                if(tip)tip.style.display='none';
                schedHist();selectEl(clone2);
                setTimeout(function(){movedFlag=false;},50);
                return;
              }
            }
        }catch(er){}
      }
      if(c.mw && isCol){ setRule(sel,'flex','0 0 '+R01(c.w)+'px'); }
      else if(c.mw){ setRule(sel,'width',R01(c.w)+'px'); }
      if(c.mh) setRule(sel,'height',R01(c.h)+'px');
      if(c.ml) setRule(sel,'left',R01(c.l)+'px');
      if(c.mt) setRule(sel,'top',R01(c.t)+'px');
      if((c.mw||c.mh) && !isCol && needInlineFix(el)) setRule(sel,'display','inline-block');
    }
    if(tip) tip.style.display='none';
    clearMag();
    if(LE_SEL) placeHandles(LE_SEL);
    syncSizePanel();
    setTimeout(function(){movedFlag=false;},50);
  }
  var HMODES=['tl','t','tr','r','br','b','bl','l'];
  function elIsFixed(el){
    try{
      var cur=el, g=0;
      while(cur && cur.nodeType===1 && g<12){
        if(FW.getComputedStyle(cur).position==='fixed') return true;
        cur=cur.parentElement; g++;
      }
    }catch(e){}
    return false;
  }
  function handleCoords(el){
    var fx=elIsFixed(el);
    var r=el.getBoundingClientRect(), X=fx?0:(FW.scrollX||FW.pageXOffset||0), Y=fx?0:(FW.scrollY||FW.pageYOffset||0);
    return [
      [r.left+X, r.top+Y], [r.left+X+r.width/2, r.top+Y], [r.right+X, r.top+Y],
      [r.right+X, r.top+Y+r.height/2], [r.right+X, r.bottom+Y], [r.left+X+r.width/2, r.bottom+Y],
      [r.left+X, r.bottom+Y], [r.left+X, r.top+Y+r.height/2]
    ];
  }
  /* ---------- STRONG GRID SYSTEM: columns, align, resize, in/out of grid ---------- */
  var colBar=null;
  function gridRootOf(col){ return col && col.closest ? col.closest('.gs-legrid') : null; }
  function gridSaveHtml(anyEl){
    var aroot=addedRoot(anyEl);
    if(!aroot) return;
    var it=findAddItem(aroot.getAttribute('data-le'));
    if(it) it.html=cleanAddedHtml(aroot);
  }
  function gridClearPh(col){
    if(!col) return;
    var ph=col.querySelectorAll('.gs-lecol-ph');
    if(!ph.length) return;
    for(var i=0;i<ph.length;i++){ try{ph[i].remove();}catch(e){} }
    gridSaveHtml(col);
  }
  // Button style object -> inline CSS string (animation expand, --g glow, font sab include)
  function btnInlineStyle(bs){
    var st='';
    for(var k in bs){
      var v=bs[k];
      if(k==='animation'){
        if(v==='leGradientMove'||v==='le2Sheen') st+='background-size:200% 200%;';
        v=ANIM[v]||v;
      }
      st+=k+':'+v+';';
    }
    return st;
  }
  function dropButtonInCol(bi, col){
    var nid=newId('leadd');
    var bs=BTNSTYLES[bi]?BTNSTYLES[bi][1]:{};
    // !important taake gs-lebtn base ka 'color:#fff !important' showroom color ko na dabaye
    var st=cssAddImportant(btnInlineStyle(bs));
    // column ke FLOW mein add hota hai (absolute nahi) - kabhi apni jagah se nahi hilta
    var h='<div data-le="'+nid+'" style="margin:8px 0;text-align:center"><span class="gs-lebtn" style="'+st+'">Click Karo</span></div>';
    var first=insertAdd(h, col);
    var sp=first?first.querySelector('span'):null;
    if(sp) selectEl(sp);
    schedHist();
  }
  function colFlexGrow(col){
    var v=getRule(lePath(col),'flex')||'';
    var m=String(v).match(/^([0-9]+(?:\.[0-9]+)?)/);
    return m?parseFloat(m[1]):1;
  }
  function colBarAct(act, col, selEl){
    if(!col||!FD) return;
    var sel=lePath(col);
    var grid=gridRootOf(col), gsel=grid?lePath(grid):'';
    if(act==='al'||act==='ac'||act==='ar'){ setRule(sel,'text-align', act==='al'?'left':(act==='ac'?'center':'right')); return; }
    if(act==='vt'||act==='vm'||act==='vb'){
      setRule(sel,'display','flex');
      setRule(sel,'flex-direction','column');
      setRule(sel,'justify-content', act==='vt'?'flex-start':(act==='vm'?'center':'flex-end'));
      setTimeout(function(){ if(LE_SEL) placeHandles(LE_SEL); },60);
      return;
    }
    if(act==='row'){
      col.classList.remove('gs-colrow2');
      col.classList.add('gs-colrow');
      gridSaveHtml(col); schedHist();
      setTimeout(function(){ if(LE_SEL) placeHandles(LE_SEL); },60);
      return;
    }
    if(act==='row2'){
      col.classList.remove('gs-colrow');
      col.classList.add('gs-colrow2');
      gridSaveHtml(col); schedHist();
      setTimeout(function(){ if(LE_SEL) placeHandles(LE_SEL); },60);
      return;
    }
    if(act==='stack'){
      col.classList.remove('gs-colrow','gs-colrow2');
      gridSaveHtml(col); schedHist();
      setTimeout(function(){ if(LE_SEL) placeHandles(LE_SEL); },60);
      return;
    }
    if(act==='wm'||act==='wp'){
      var g=colFlexGrow(col)+(act==='wp'?0.5:-0.5);
      if(g<0.5)g=0.5; if(g>8)g=8;
      setRule(sel,'flex', g+' 1 0%');
      setTimeout(function(){ if(LE_SEL) placeHandles(LE_SEL); },60);
      return;
    }
    if(act==='eq'){
      var cs=grid?grid.querySelectorAll(':scope > .gs-lecol'):[];
      for(var e=0;e<cs.length;e++) setRule(lePath(cs[e]),'flex','1 1 0%');
      setTimeout(function(){ if(LE_SEL) placeHandles(LE_SEL); },60);
      return;
    }
    if(act==='gpm'||act==='gpp'){
      if(!gsel) return;
      var cur=parseInt((getRule(gsel,'gap')||'16px'),10); if(isNaN(cur))cur=16;
      cur+=(act==='gpp'?4:-4); if(cur<0)cur=0; if(cur>60)cur=60;
      setRule(gsel,'gap', cur+'px');
      setTimeout(function(){ if(LE_SEL) placeHandles(LE_SEL); },60);
      return;
    }
    if(act==='cols1'||act==='cols2'||act==='cols3'||act==='cols4'||act==='cols5'||act==='cols6'||act==='cols7'||act==='cols8'){
      if(!grid) return;
      var nn=act.slice(4);
      grid.classList.add('gs-gridfix');
      grid.classList.remove('gs-gridfix-1','gs-gridfix-2','gs-gridfix-3','gs-gridfix-4','gs-gridfix-5','gs-gridfix-6','gs-gridfix-7','gs-gridfix-8');
      grid.classList.add('gs-gridfix-'+nn);
      // SAB devices par same columns + reload-safe: real grid rule LE_RULES(all-devices) mein
      try{
        var _gsel=lePath(grid), _pa=LE_ALL_DEVICES; LE_ALL_DEVICES=true;
        setRule(_gsel,'display','grid');
        setRule(_gsel,'grid-template-columns','repeat('+nn+', minmax(0, 1fr))');
        setRule(_gsel,'overflow-x','visible');
        LE_ALL_DEVICES=_pa;
      }catch(e){}
      gridSaveHtml(grid); schedHist();
      setTimeout(function(){ if(LE_SEL) placeHandles(LE_SEL); },60);
      return;
    }
    if(act==='colsauto'){
      if(!grid) return;
      grid.classList.remove('gs-gridfix','gs-gridfix-1','gs-gridfix-2','gs-gridfix-3','gs-gridfix-4','gs-gridfix-5','gs-gridfix-6','gs-gridfix-7','gs-gridfix-8');
      // auto: fixed grid rules hatao (sab devices) taake default responsive wapas aaye
      try{
        var _gsel2=lePath(grid), _pa2=LE_ALL_DEVICES; LE_ALL_DEVICES=true;
        setRule(_gsel2,'display','');
        setRule(_gsel2,'grid-template-columns','');
        LE_ALL_DEVICES=_pa2;
      }catch(e){}
      gridSaveHtml(grid); schedHist();
      setTimeout(function(){ if(LE_SEL) placeHandles(LE_SEL); },60);
      return;
    }
    if(act==='mvl'||act==='mvr'){
      var sib=(act==='mvl')?col.previousElementSibling:col.nextElementSibling;
      if(!sib) return;
      var par=col.parentElement;
      if(act==='mvl') par.insertBefore(col,sib); else par.insertBefore(sib,col);
      gridSaveHtml(col); schedHist(); selectEl(col);
      return;
    }
    if(act==='addc'){
      var grid=gridRootOf(col); if(!grid) return;
      var nc=FD.createElement('div');
      nc.className='gs-lecol'; nc.setAttribute('data-le', newId('lecol'));
      nc.innerHTML='<p class="gs-lecol-ph" style="margin:0;opacity:.55;text-align:center">Naya column - yahan elements drop karo</p>';
      grid.appendChild(nc);
      gridSaveHtml(grid); schedHist(); selectEl(nc);
      return;
    }
    if(act==='delc'){
      var grid2=gridRootOf(col); if(!grid2) return;
      if(!confirm('Ye column delete karo? Is ke andar ke elements bhi delete ho jayenge.')) return;
      // is column ke andar drop hue separate add-items bhi list se hatao (warna live par body mein aa girte)
      var cid=col.getAttribute('data-le')||'';
      if(cid){ for(var i=LE_ADD.length-1;i>=0;i--){ var a=LE_ADD[i]; if(a && a.parent && a.parent.indexOf('"'+cid+'"')>=0) LE_ADD.splice(i,1); } }
      col.remove();
      if(!grid2.querySelector('.gs-lecol')){
        var gid=grid2.getAttribute('data-le');
        for(var j=LE_ADD.length-1;j>=0;j--){ if(LE_ADD[j].id===gid) LE_ADD.splice(j,1); }
        grid2.remove(); selectEl(null);
      } else { gridSaveHtml(grid2); selectEl(null); }
      refreshPopList(); schedHist();
      return;
    }
    if(act==='out'){
      // selected element ko grid se BAHAR nikaalo (free flow element ban jata hai)
      var aroot=addedRoot(selEl);
      var grid3=gridRootOf(col);
      if(!aroot||!grid3||aroot===addedRoot(grid3)) return;
      var pa=grid3.parentElement||FD.body;
      pa.appendChild(aroot);
      var it=findAddItem(aroot.getAttribute('data-le'));
      if(it) it.parent=(pa===FD.body)?'body':lePath(pa);
      schedHist(); selectEl(aroot);
      try{ aroot.scrollIntoView({block:'center',behavior:'smooth'}); }catch(e){}
      return;
    }
  }
  function placeColBar(col, selEl){
    if(colBar){ try{colBar.remove();}catch(e){} colBar=null; }
    if(!col||!FD) return;
    var r=col.getBoundingClientRect();
    var sx=FW.scrollX||FW.pageXOffset||0, sy=FW.scrollY||FW.pageYOffset||0;
    colBar=FD.createElement('div');
    colBar.className='le-colbar';
    var aroot=addedRoot(selEl);
    var grid=gridRootOf(col);
    var showOut=aroot && grid && aroot!==addedRoot(grid);
    colBar.innerHTML='<div class="le-cbhead"><span class="le-cbgrip" title="Pakad kar move karo">&#9776; MOVE</span><span class="le-cbttl">COLUMN TOOLS</span><button class="le-cbmin" title="Chhota/bada">&#8211;</button></div>'
      +'<div class="le-cbbody">'
      +'<span class="le-cbl">COL</span>'
      +'<button data-cb="al" title="Content LEFT">L</button>'
      +'<button data-cb="ac" title="Content CENTER">C</button>'
      +'<button data-cb="ar" title="Content RIGHT">R</button>'
      +'<i></i>'
      +'<button data-cb="vt" title="Content TOP">&#8593;</button>'
      +'<button data-cb="vm" title="Content MIDDLE">&#8597;</button>'
      +'<button data-cb="vb" title="Content BOTTOM">&#8595;</button>'
      +'<i></i>'
      +'<button data-cb="row" title="Andar elements ek line (wrap)">&#8596;Row</button>'
      +'<button data-cb="row2" title="2 button EXACT aadha-aadha (left+right barabar)">&#8646;2up</button>'
      +'<button data-cb="stack" title="Andar upar-neeche">&#8597;Stack</button>'
      +'<i></i>'
      +'<button data-cb="wm" title="Column patla">W&#8722;</button>'
      +'<button data-cb="wp" title="Column chaura">W+</button>'
      +'<button data-cb="eq" title="Sab columns barabar">Eq</button>'
      +'<i></i>'
      +'<button data-cb="gpm" title="Gap kam">Gap&#8722;</button>'
      +'<button data-cb="gpp" title="Gap zyada">Gap+</button>'
      +'<i></i>'
      +'<button data-cb="mvl" title="Left move">&#9664;</button>'
      +'<button data-cb="mvr" title="Right move">&#9654;</button>'
      +'<i></i>'
      +'<button data-cb="addc" title="Naya column">+Col</button>'
      +'<button data-cb="delc" title="Column delete" style="background:#7f1d1d">xCol</button>'
      +'<i></i><span class="le-cbl">ROW=</span>'
      +'<button data-cb="cols1" title="Har row mein 1 column (har screen)">1</button>'
      +'<button data-cb="cols2" title="Har row mein 2 columns">2</button>'
      +'<button data-cb="cols3" title="Har row mein 3 columns">3</button>'
      +'<button data-cb="cols4" title="Har row mein 4 columns (phone par bhi)">4</button>'
      +'<button data-cb="cols5" title="Har row mein 5 columns">5</button>'
      +'<button data-cb="cols6" title="Har row mein 6 columns">6</button>'
      +'<button data-cb="cols7" title="Har row mein 7 columns">7</button>'
      +'<button data-cb="cols8" title="Har row mein 8 columns">8</button>'
      +'<button data-cb="colsauto" title="Auto (desktop full, tablet 2, phone 1)">Auto</button>'
      +(showOut?'<i></i><button data-cb="out" title="Element grid se bahar" style="background:#b45309">Bahar</button>':'')
      +'</div>'
      +'<div class="le-cbres" title="Corner se resize karo"></div>';
    FD.body.appendChild(colBar);
    // === Position: selected element (button) ka text kabhi na dhake ===
    // Agar column ke ANDAR koi element (button) select hai to bar us element ke reference se
    // rakho: pehle uske UPAR; agar upar viewport se bahar jaye to element ke NEECHE.
    // Sirf column khud select ho (ya andar kuch nahi) to column ke upar (purana behaviour).
    (function(){
      var bh=colBar.offsetHeight||46;
      var refEl=(selEl && selEl!==col) ? selEl : col;
      var rr=refEl.getBoundingClientRect();
      var topAbove=rr.top+sy-bh-6;      // element ke upar
      var topBelow=rr.bottom+sy+6;      // element ke neeche
      var finalTop, finalLeft=rr.left+sx;
      if(rr.top - bh - 6 >= 0){ finalTop=topAbove; }   // upar jagah hai
      else { finalTop=topBelow; }                       // upar jagah nahi -> neeche
      colBar.style.left=Math.max(4, finalLeft)+'px';
      colBar.style.top=Math.max(4, finalTop)+'px';
    })();
    colBar.addEventListener('mousedown', function(e){ e.stopPropagation(); });
    colBar.addEventListener('click', function(e){
      e.preventDefault(); e.stopPropagation();
      var b=e.target.closest?e.target.closest('[data-cb]'):null;
      if(b) colBarAct(b.getAttribute('data-cb'), col, selEl);
    });
    /* HEADER se pura toolbar MOVE + corner se RESIZE + minimize */
    (function(){
      var head=colBar.querySelector('.le-cbhead');
      var res=colBar.querySelector('.le-cbres');
      var minBtn=colBar.querySelector('.le-cbmin');
      var dOn=false, rOn=false, ox=0, oy=0, sw2=0, sh2=0, sxp=0, syp=0;
      if(head){
        head.addEventListener('mousedown', function(e){
          if(e.target===minBtn) return;
          e.preventDefault(); e.stopPropagation();
          dOn=true;
          var pr=colBar.getBoundingClientRect();
          ox=e.clientX-pr.left; oy=e.clientY-pr.top;
          colBar.style.opacity='.92';
        });
      }
      if(res){
        res.addEventListener('mousedown', function(e){
          e.preventDefault(); e.stopPropagation();
          rOn=true;
          var pr=colBar.getBoundingClientRect();
          sw2=pr.width; sh2=pr.height; sxp=e.clientX; syp=e.clientY;
          colBar.classList.add('le-cb-resizing');
        });
      }
      if(minBtn){
        minBtn.addEventListener('click', function(e){
          e.preventDefault(); e.stopPropagation();
          colBar.classList.toggle('le-cb-min');
          minBtn.innerHTML = colBar.classList.contains('le-cb-min') ? '&#43;' : '&#8211;';
        });
      }
      FD.addEventListener('mousemove', function(e){
        if(dOn){
          var ssx=FW.scrollX||FW.pageXOffset||0, ssy=FW.scrollY||FW.pageYOffset||0;
          colBar.style.left=Math.max(2,(e.clientX-ox)+ssx)+'px';
          colBar.style.top =Math.max(2,(e.clientY-oy)+ssy)+'px';
        } else if(rOn){
          var nw=Math.max(180, sw2+(e.clientX-sxp));
          var nh=Math.max(70,  sh2+(e.clientY-syp));
          colBar.style.width=nw+'px';
          colBar.style.height=nh+'px';
        }
      });
      FD.addEventListener('mouseup', function(){
        if(dOn){ dOn=false; colBar.style.opacity=''; }
        if(rOn){ rOn=false; colBar.classList.remove('le-cb-resizing'); }
      });
    })();
  }
  function placeHandles(el){
    clearHandles();
    if(!el || !FD) return;
    var cs=handleCoords(el);
    var fxPos=elIsFixed(el)?'fixed':'absolute';
    for(var i=0;i<8;i++){
      (function(m,x,y){
        var h=FD.createElement('div'); h.className='le-handle le-h-'+m;
        h.style.position=fxPos;
        h.style.left=(x-7)+'px'; h.style.top=(y-7)+'px';
        FD.body.appendChild(h); handles.push(h);
        h.addEventListener('mousedown', function(e){ e.preventDefault(); e.stopPropagation(); startDrag(el, m, e); });
      })(HMODES[i], cs[i][0], cs[i][1]);
    }
    delFab=FD.createElement('div');
    delFab.className='le-delfab';
    delFab.title='Delete (Backspace)';
    delFab.innerHTML='<svg viewBox="0 0 24 24" fill="none" stroke="#fff" stroke-width="2.6" stroke-linecap="round"><path d="M4 7h16M9 7V4h6v3M6 7l1 13a2 2 0 0 0 2 2h6a2 2 0 0 0 2-2l1-13"/></svg>';
    var fp=fabPos(el);
    delFab.style.position=fp[2]; delFab.style.left=fp[0]+'px'; delFab.style.top=fp[1]+'px';
    FD.body.appendChild(delFab);
    delFab.addEventListener('mousedown', function(e){ e.preventDefault(); e.stopPropagation(); });
    delFab.addEventListener('click', function(e){ e.preventDefault(); e.stopPropagation(); doDeleteSelected(); });
    menuFab=FD.createElement('div');
    menuFab.className='le-menufab';
    menuFab.title='Options';
    menuFab.innerHTML='<svg viewBox="0 0 24 24" fill="#fff"><circle cx="12" cy="5" r="2.2"/><circle cx="12" cy="12" r="2.2"/><circle cx="12" cy="19" r="2.2"/></svg>';
    var mp=fabPos(el);
    menuFab.style.position=mp[2]; menuFab.style.left=(mp[0]-33)+'px'; menuFab.style.top=mp[1]+'px';
    FD.body.appendChild(menuFab);
    menuFab.addEventListener('mousedown', function(e){ e.preventDefault(); e.stopPropagation(); });
    menuFab.addEventListener('click', function(e){ e.preventDefault(); e.stopPropagation(); toggleElMenu(); });
    // GRID: column KHUD ya us ke ANDAR ka element select ho to COLUMN TOOLS bar dikhao.
    // Bar ki position aisi rakhi jati hai (placeColBar mein) ke wo selected button/element
    // ke TEXT ko na dhake — is liye ab wo dikhti bhi hai aur text edit bhi block nahi karti.
    var _col=(el.classList&&el.classList.contains('gs-lecol'))?el:(el.closest?el.closest('.gs-lecol'):null);
    if(_col) placeColBar(_col, el);
  }
  function toggleElMenu(){
    if(!FD||!LE_SEL) return;
    var old=FD.getElementById('leElMenu');
    if(old){ old.remove(); return; }
    var isImg=(LE_SEL.tagName==='IMG');
    var m=FD.createElement('div');
    m.id='leElMenu'; m.className='le-elmenu';
    var items=[];
    if(isImg){ items.push(['imgup','Replace Image (Upload)']); items.push(['imgurl','Replace Image (URL)']); }
    items.push(['alL','⬅ Align Left']);
    items.push(['alC','⬌ Align Center']);
    items.push(['alR','Align Right ➡']);
    items.push(['link','Link Lagao']);
    items.push(['pop','Add Popup (design chuno)']);
    items.push(['alert','⚠ Add Alert (neeche note)']);
    items.push(['clr','Link/Popup Hatao']);
    items.push(['del','Delete']);
    var h='';
    for(var i=0;i<items.length;i++) h+='<div class="le-elmi" data-mi="'+items[i][0]+'">'+items[i][1]+'</div>';
    m.innerHTML=h;
    var fp=fabPos(LE_SEL);
    m.style.left=Math.max(4,(fp[0]-150))+'px'; m.style.top=(fp[1]+32)+'px';
    FD.body.appendChild(m);
    m.addEventListener('mousedown', function(e){ e.stopPropagation(); });
    m.addEventListener('click', function(e){
      e.preventDefault(); e.stopPropagation();
      var mi=e.target.getAttribute && e.target.getAttribute('data-mi');
      m.remove();
      if(!mi) return;
      if(mi==='del'){ doDeleteSelected(); return; }
      if(mi==='imgup'||mi==='imgurl'){ replaceImgFlow(mi==='imgup'); return; }
      if(mi==='pop'){ attachPopupFlow(); return; }
      if(mi==='alert'){ openAlertChooser(LE_SEL); return; }
      if(mi==='alL'||mi==='alC'||mi==='alR'){
        if(LE_SEL){
          var av=(mi==='alL'?'left':(mi==='alC'?'center':'right'));
          var ael=LE_SEL;
          try{ if(String(FW.getComputedStyle(ael).display).indexOf('inline')===0 && ael.parentElement) ael=ael.parentElement; }catch(e){}
          setRule(lePath(ael),'text-align',av);
          try{ placeHandles(LE_SEL); }catch(e){}
          try{ schedHist(); }catch(e){}
        }
        return;
      }
      var map={link:'link',clr:'clearattr'};
      var b=addp.querySelector('[data-act="'+map[mi]+'"]');
      if(b) b.click();
    });
  }
  function replaceImgFlow(upload){
    if(!LE_SEL || LE_SEL.tagName!=='IMG') return alert('Pehle koi image select karo');
    var img=LE_SEL;
    function applySrc(u){
      img.src=u;
      var ar=addedRoot(img), item=ar?findAddItem(ar.getAttribute('data-le')):null;
      if(item){ item.html=cleanAddedHtml(ar); }
      else setAttrItem(lePath(img),'src',u); // page ki apni img - attr override save hota hai
      schedHist();
    }
    if(!upload){
      var u=prompt('Nayi image ka URL:', img.src||'https://');
      if(!u) return;
      u=u.trim();
      if(!/^(https?:\/\/|\/)/i.test(u)) return alert('http(s) ya / se shuru URL do');
      applySrc(u);
      return;
    }
    var fi=document.getElementById('leImgRep');
    if(!fi){
      fi=document.createElement('input'); fi.type='file'; fi.accept='image/*'; fi.id='leImgRep'; fi.style.display='none';
      document.body.appendChild(fi);
    }
    fi.onchange=function(){
      if(!fi.files||!fi.files[0]) return;
      var fdd=new FormData(); fdd.append('action','le_img_upload'); fdd.append('img',fi.files[0]);
      fetch(ENGINE,{method:'POST',body:fdd}).then(function(r){return r.json();}).then(function(d){
        fi.value='';
        if(!d||!d.success) return alert((d&&d.message)||'Upload fail');
        applySrc(d.url);
      }).catch(function(){ fi.value=''; alert('Network error'); });
    };
    fi.click();
  }
  function repositionHandles(el){
    if(!FD) return;
    if(handles.length!==8){ placeHandles(el); return; }
    var cs=handleCoords(el);
    for(var i=0;i<8;i++){ handles[i].style.left=(cs[i][0]-7)+'px'; handles[i].style.top=(cs[i][1]-7)+'px'; }
    if(delFab){ var fp=fabPos(el); delFab.style.position=fp[2]; delFab.style.left=fp[0]+'px'; delFab.style.top=fp[1]+'px'; if(menuFab){ menuFab.style.position=fp[2]; menuFab.style.left=(fp[0]-33)+'px'; menuFab.style.top=fp[1]+'px'; } }
  }
  function short(s){ return s.length>36 ? '...'+s.slice(-34) : s; }
  function updLbl(){
    var d = LE_ALL_DEVICES ? '[ALL DEVICES] ' : '['+DEVS[DKEY].n+(DEVS[DKEY].w>0?' '+DEVS[DKEY].w+'px':'')+'] ';
    document.getElementById('leLbl').textContent = LE_SEL ? d+LE_SEL.tagName.toLowerCase()+' '+short(lePath(LE_SEL)) : d+'Element par click karo';
  }
  function isHandle(el){
    var g=0;
    while(el && el.nodeType===1 && g<8){
      // payment popup ka theme-bar (aur uske andar sab) live-edit ignore kare -
      // warna theme cell par click "kho" jata hai aur cells move hone lagte hain
      if(el.id==='tpxThemeBar' || el.id==='tpxThemeClose' || el.id==='tpxCloseBtn') return true;
      var c=el.className;
      if(c && typeof c!=='string' && c.baseVal!==undefined) c=c.baseVal; // SVG ka className object hota hai
      if(typeof c==='string' && (c.indexOf('le-handle')>=0 || c.indexOf('le-delfab')>=0 || c.indexOf('le-menufab')>=0 || c.indexOf('le-elmenu')>=0 || c.indexOf('le-colbar')>=0 || c.indexOf('tpxTh')>=0 || c.indexOf('tpx-close')>=0)) return true;
      el=el.parentElement||el.parentNode; g++;
    }
    return false;
  }
  function selectEl(el){
    if(editing) finishText();
    if(LE_SEL){ try{LE_SEL.classList.remove('le-active');}catch(e){} }
    if(!el || el===FD.body || el===FD.documentElement){ LE_SEL=null; clearHandles(); updLbl(); return; }
    LE_SEL=el; el.classList.add('le-active');
    placeHandles(el);
    updLbl();
    try{ syncSizePanel(); }catch(e){}
    // Context showroom: button select karo to button looks, popup select karo to popup styles
    try{
      var cn=(typeof el.className==='string')?el.className:'';
      var isBtn=(el.tagName==='BUTTON'||el.tagName==='A'||cn.indexOf('gs-lebtn')>=0||cn.indexOf('btn')>=0||cn.indexOf('rel-cart')>=0);
      var inPop=el.closest?el.closest('.gs-lepop'):null;
      if(isBtn||inPop) openShowroom(inPop&&!isBtn?'pop':'btn', true);
    }catch(e){}
  }
  // Showroom kholo aur relevant section par le jao (stylep DOM se, closure-safe)
  function openShowroom(which, auto){
    // sahi toolbar button ka click trigger karo (showroomOpen chalega)
    var bid=(which==='pop')?'lePopShow':'leBtnShow';
    var sp2=document.getElementById('lePanelStyles');
    // agar pehle se sahi mode khula hai to dobara na kholo (auto par toggle-off se bachao)
    if(sp2 && sp2.classList.contains('on') && typeof SHOWROOM_MODE!=='undefined' && SHOWROOM_MODE===which) return;
    var b=document.getElementById(bid);
    if(b) b.click();
  }
  function needInlineFix(el){ return INLINE_TAGS[el.tagName] ? true : false; }
  function ensureRel(sel){ if(getRule(sel,'position')!=='relative') setRule(sel,'position','relative'); }

  /* ---------- iframe events ---------- */
  function attachFrameEvents(){
    FD.addEventListener('mouseover', function(e){
      if(isHandle(e.target)||dragging||editing) return;
      if(hovEl){ try{hovEl.classList.remove('le-hov');}catch(x){} }
      hovEl=e.target;
      if(hovEl!==FD.body && hovEl!==FD.documentElement) hovEl.classList.add('le-hov');
    });
    FD.addEventListener('mouseout', function(){ if(hovEl){ try{hovEl.classList.remove('le-hov');}catch(x){} hovEl=null; } });
    var pendMove=null; // press hua hai, 4px hilte hi drag shuru (har element movable)
    function moveTargetOf(t){
      if(!t || t===FD.body || t===FD.documentElement) return null;
      if(t.tagName==='INPUT'||t.tagName==='TEXTAREA'||t.tagName==='SELECT') return null;
      if(t.className && typeof t.className==='string' && (t.className.indexOf('gs-lepop-bg')>=0 || t.className.indexOf('le-tip')>=0)) return null;
      if(t.classList && t.classList.contains('gs-lepop')) return null;
      return (LE_SEL && (t===LE_SEL || LE_SEL.contains(t))) ? LE_SEL : t;
    }
    FD.addEventListener('mousedown', function(e){
      if(isHandle(e.target)) return;
      if(editing) return;
      var el=moveTargetOf(e.target);
      if(!el) return;
      e.preventDefault(); // native image/text drag na ho
      if(moveMode){
        e.stopPropagation();
        selectEl(el);
        startDrag(el, 'move', e);
      } else {
        pendMove={el:el, x:e.clientX, y:e.clientY};
      }
    }, true);
    FD.addEventListener('dragstart', function(e){ e.preventDefault(); });
    var dropHov=null;
    FD.addEventListener('dragover', function(e){
      if(!DRAG_KIND) return;
      e.preventDefault();
      try{ e.dataTransfer.dropEffect='copy'; }catch(er){}
      if(dropHov && dropHov!==e.target){ try{dropHov.classList.remove('le-hov');}catch(x){} }
      dropHov=e.target;
      if(dropHov && dropHov!==FD.body && dropHov!==FD.documentElement && dropHov.classList) dropHov.classList.add('le-hov');
    });
    FD.addEventListener('drop', function(e){
      if(!DRAG_KIND) return;
      e.preventDefault();
      if(dropHov){ try{dropHov.classList.remove('le-hov');}catch(x){} dropHov=null; }
      var t=e.target;
      if(t && (t.tagName==='INPUT'||t.tagName==='TEXTAREA'||t.tagName==='SELECT')) t=t.parentElement;
      if(t===FD.documentElement) t=FD.body;
      var k=DRAG_KIND; DRAG_KIND=null;
      var tgt=(t && t!==FD.body) ? t : FD.body;
      try{ LE_DROP_CY=e.clientY; }catch(er){}
      if(k.indexOf('prod:')===0){
        var pp=PRODUCTS ? PRODUCTS[parseInt(k.slice(5),10)] : null;
        if(pp){ insertAdd(prodCardHtml(pp,newId('leadd')), tgt); schedHist(); }
        return;
      }
      mkAdd(k, tgt);
    });
    FD.addEventListener('click', function(e){
      if(isHandle(e.target)) return;
      if(movedFlag){ movedFlag=false; e.preventDefault(); e.stopPropagation(); return; }
      if(editing){ if(editing.contains(e.target)) return; finishText(); }
      e.preventDefault(); e.stopPropagation();
      selectEl(e.target);
    }, true);
    FD.addEventListener('dblclick', function(e){
      if(isHandle(e.target)||editing) return;
      e.preventDefault(); e.stopPropagation();
      // IMG par double-click → seedha image replace (upload). Warna text edit.
      if(e.target && e.target.tagName === 'IMG'){
        selectEl(e.target);
        try{ replaceImgFlow(true); }catch(err){}
        return;
      }
      selectEl(e.target); startText();
    }, true);
    FD.addEventListener('mousemove', function(e){
      if(!dragging && pendMove && !editing){
        var pdx=e.clientX-pendMove.x, pdy=e.clientY-pendMove.y;
        if(pdx*pdx+pdy*pdy>16){
          var pm=pendMove; pendMove=null;
          selectEl(pm.el);
          startDrag(pm.el, 'move', {clientX:pm.x, clientY:pm.y, shiftKey:e.shiftKey});
          queueDrag(e.clientX, e.clientY, e.shiftKey);
          return;
        }
      }
      if(!dragging) return;
      queueDrag(e.clientX, e.clientY, e.shiftKey);
    });
    FD.addEventListener('mouseup', function(){ pendMove=null; endDrag(); });
    // Parent side bhi capture - iframe se bahar mouse chala jaye tab bhi drag 100% chalta rahe
    if(!window.LE_PDRAG){
      window.LE_PDRAG=true;
      document.addEventListener('keydown', function(e){
        var ae=document.activeElement;
        if(ae && (ae.tagName==='INPUT'||ae.tagName==='TEXTAREA'||ae.isContentEditable)) return;
        if((e.ctrlKey||e.metaKey) && !editing){
          var kk=e.key.toLowerCase();
          if(kk==='z' && !e.shiftKey){ e.preventDefault(); doUndo(); return; }
          if(kk==='y' || (kk==='z' && e.shiftKey)){ e.preventDefault(); doRedo(); return; }
        }
        if((e.key==='Delete'||e.key==='Backspace') && LE_SEL && !editing){ e.preventDefault(); doDeleteSelected(); }
      });
      document.addEventListener('mousemove', function(e){
        if(!dragging||!FD) return;
        var fr=frame.getBoundingClientRect();
        queueDrag((e.clientX-fr.left)/Z, (e.clientY-fr.top)/Z, e.shiftKey);
      });
      document.addEventListener('mouseup', function(){ try{pendMove=null;}catch(e){} endDrag(); });
      window.addEventListener('blur', function(){ endDrag(); });
    }
    FW.addEventListener('scroll', function(){ if(LE_SEL && !editing) repositionHandles(LE_SEL); });
    FD.addEventListener('focusout', function(e){ if(editing && e.target===editing){ setTimeout(function(){ if(editing && FD.activeElement!==editing) finishText(); }, 150); } });
    FD.addEventListener('keydown', function(e){
      if((e.ctrlKey||e.metaKey) && !editing){
        var kk=e.key.toLowerCase();
        if(kk==='z' && !e.shiftKey){ e.preventDefault(); doUndo(); return; }
        if(kk==='y' || (kk==='z' && e.shiftKey)){ e.preventDefault(); doRedo(); return; }
      }
      if(!LE_SEL || editing) return;
      var ae=FD.activeElement;
      if(ae && (ae.tagName==='INPUT'||ae.tagName==='TEXTAREA'||ae.tagName==='SELECT'||ae.isContentEditable)) return;
      var k=e.key, sel=lePath(LE_SEL);
      if(k==='Delete'||k==='Backspace'){ e.preventDefault(); doDeleteSelected(); return; }
      if(k==='ArrowLeft'||k==='ArrowRight'||k==='ArrowUp'||k==='ArrowDown'){
        e.preventDefault();
        var step = e.ctrlKey||e.metaKey ? 10 : 1;
        if(e.shiftKey){
          // Shift + arrows = resize (pixel-perfect)
          var W=parseFloat(getRule(sel,'width'))||LE_SEL.offsetWidth, H=parseFloat(getRule(sel,'height'))||LE_SEL.offsetHeight;
          if(k==='ArrowLeft')  setRule(sel,'width',Math.max(16,W-step)+'px');
          if(k==='ArrowRight') setRule(sel,'width',Math.max(16,W+step)+'px');
          if(k==='ArrowUp')    setRule(sel,'height',Math.max(12,H-step)+'px');
          if(k==='ArrowDown')  setRule(sel,'height',Math.max(12,H+step)+'px');
          if(needInlineFix(LE_SEL)) setRule(sel,'display','inline-block');
        } else {
          ensureRel(sel);
          var L=parseFloat(getRule(sel,'left'))||0, T=parseFloat(getRule(sel,'top'))||0;
          if(k==='ArrowLeft') setRule(sel,'left',(L-step)+'px');
          if(k==='ArrowRight') setRule(sel,'left',(L+step)+'px');
          if(k==='ArrowUp') setRule(sel,'top',(T-step)+'px');
          if(k==='ArrowDown') setRule(sel,'top',(T+step)+'px');
        }
        placeHandles(LE_SEL);
        syncSizePanel();
      }
    });
  }

  /* ---------- text edit ---------- */
  function startText(){
    if(!LE_SEL){ alert('Pehle koi element select karo'); return; }
    try{ var _s=lePath(LE_SEL); if(ORIG_TXT[_s]===undefined && !addedRoot(LE_SEL)) ORIG_TXT[_s]=LE_SEL.innerHTML; }catch(e){}
    editing=LE_SEL;
    editing.classList.add('le-editing'); editing.classList.remove('le-active');
    editing.setAttribute('contenteditable','true');
    clearHandles();
    editing.focus();
    document.getElementById('leText').classList.add('on');
    capBtn(document.getElementById('leText'),'Done');
  }
  function cleanAddedHtml(root){
    var cl=root.cloneNode(true);
    // Column placeholder hints (.gs-lecol-ph "yahan drop karo") ko save se pehle HTML se hata do -
    // ye sirf editor ka hint hai, live page par nahi jana chahiye (CSS-hide ke bharose nahi).
    try{ var phs=cl.querySelectorAll('.gs-lecol-ph'); for(var pi=0;pi<phs.length;pi++){ if(phs[pi].parentNode) phs[pi].parentNode.removeChild(phs[pi]); } }catch(e){}
    var all=[cl].concat(Array.prototype.slice.call(cl.querySelectorAll('*')));
    for(var i=0;i<all.length;i++){
      var n=all[i];
      try{
        n.removeAttribute('contenteditable');
        if(n.classList){
          n.classList.remove('le-editing','le-active','le-hov');
          if(n.classList.contains('gs-lepop')){
            n.classList.remove('on'); // live page par band save ho - click par hi khule
            n.style.removeProperty('position'); n.style.removeProperty('top');
            n.style.removeProperty('height'); n.style.removeProperty('bottom');
            if(!n.getAttribute('style')) n.removeAttribute('style');
          }
          if(!n.className) n.removeAttribute('class');
        }
      }catch(e){}
    }
    return cl.outerHTML;
  }
  function addedRoot(el){
    var cur=el, g=0;
    while(cur && cur.nodeType===1 && g<30){
      var dle=cur.getAttribute ? cur.getAttribute('data-le') : null;
      if(dle && dle.indexOf('leadd_')===0) return cur;
      cur=cur.parentElement; g++;
    }
    return null;
  }
  function findAddItem(id){ for(var i=0;i<LE_ADD.length;i++){ if(LE_ADD[i].id===id && LE_ADD[i].html) return LE_ADD[i]; } return null; }
  function finishText(){
    if(!editing) return;
    editing.removeAttribute('contenteditable');
    editing.classList.remove('le-editing');
    var aroot=addedRoot(editing);
    var aitem=aroot?findAddItem(aroot.getAttribute('data-le')):null;
    if(aitem){ aitem.html=cleanAddedHtml(aroot); }
    else LE_TXT[lePath(editing)]=editing.innerHTML;
    schedHist();
    var el=editing; editing=null;
    document.getElementById('leText').classList.remove('on');
    capBtn(document.getElementById('leText'),'Edit Text');
    selectEl(el);
  }

  /* ---------- toolbar actions ---------- */
  function renderDevBtns(){
    var w=document.getElementById('leDevWrap');
    if(w) w.innerHTML=devBtnsHtml();
  }
  // Saved custom widths ke liye buttons banao
  function syncCustomDevBtns(){
    var chg=false, k;
    for(k in LE_RULES.custom){
      var wi=parseInt(k,10), dk2='c'+wi;
      if(!DEVS[dk2]){ DEVS[dk2]={w:wi,b:'custom:'+wi,n:wi+'px',custom:true}; chg=true; }
    }
    if(chg) renderDevBtns();
  }
  syncCustomDevBtns();
  function addCustomDevice(){
    var v=prompt('Custom width (px) daalo - 240 se 1600 tak:', '319');
    if(v===null) return;
    var wi=parseInt(v,10);
    if(isNaN(wi)||wi<240||wi>1600){ alert('240 se 1600 ke beech px do'); return; }
    var dk2='c'+wi;
    if(!DEVS[dk2]) DEVS[dk2]={w:wi,b:'custom:'+wi,n:wi+'px',custom:true};
    LE_ALL_DEVICES=false; DKEY=dk2;
    renderDevBtns(); applyDev();
  }
  document.getElementById('leDevWrap').addEventListener('contextmenu', function(e){
    var d=e.target.getAttribute && e.target.getAttribute('data-dev');
    if(!d || !DEVS[d] || !DEVS[d].custom) return;
    e.preventDefault();
    var wi=DEVS[d].w;
    if(!confirm(wi+'px custom device hatao? Iski saved rules bhi delete ho jayengi (SAVE karne par pakka).')) return;
    delete LE_RULES.custom[String(wi)];
    delete DEVS[d];
    if(DKEY===d) DKEY='desktop';
    renderDevBtns(); applyDev();
  });
  document.getElementById('leDevWrap').addEventListener('click', function(e){
    var d=e.target.getAttribute && e.target.getAttribute('data-dev');
    if(!d) return;
    if(d==='__custom__'){ addCustomDevice(); return; }
    var bts=this.getElementsByTagName('button');
    if(d==='__all__'){
      // All Devices mode toggle: har edit sab devices par
      LE_ALL_DEVICES = !LE_ALL_DEVICES;
      e.target.classList.toggle('on', LE_ALL_DEVICES);
      if(LE_ALL_DEVICES){
        // baaki device buttons se 'on' hatao (visual), lekin preview desktop width par
        for(var i=0;i<bts.length;i++){ if(bts[i]!==e.target) bts[i].classList.remove('on'); }
        DKEY='desktop'; applyDev();
      } else {
        // wapas normal: desktop select
        DKEY='desktop';
        for(var j=0;j<bts.length;j++) bts[j].classList.remove('on');
        var db=this.querySelector('[data-dev="desktop"]'); if(db) db.classList.add('on');
        applyDev();
      }
      return;
    }
    // normal device select -> All mode off
    LE_ALL_DEVICES=false;
    var ab=document.getElementById('leAllDev'); if(ab) ab.classList.remove('on');
    DKEY=d;
    for(var k=0;k<bts.length;k++) bts[k].classList.remove('on');
    e.target.classList.add('on');
    applyDev();
  });
  document.getElementById('leZoomIn').onclick=function(){ Z=Math.min(1.5, Math.round((Z+0.25)*100)/100); applyZoom(); };
  document.getElementById('leZoomOut').onclick=function(){ Z=Math.max(0.5, Math.round((Z-0.25)*100)/100); applyZoom(); };
  document.getElementById('leFx').onclick=function(){
    rulesOff=!rulesOff;
    this.classList.toggle('on', !rulesOff);
    injectStyle();
    if(LE_SEL) placeHandles(LE_SEL);
  };
  document.getElementById('leParent').onclick=function(){ if(LE_SEL && LE_SEL.parentElement && LE_SEL.parentElement!==FD.body) selectEl(LE_SEL.parentElement); };
  function b64u(s){ try{ return btoa(unescape(encodeURIComponent(s))); }catch(e){ return btoa(s); } }
  function capBtn(b,t){ if(!b)return; var c=b.querySelector('.le-cap'); if(c) c.textContent=t; else b.textContent=t; }
  document.getElementById('leUndo').onclick=function(){ doUndo(); };
  document.getElementById('leRedo').onclick=function(){ doRedo(); };
  document.getElementById('leMove').onclick=function(){ setMove(!moveMode); };
  document.getElementById('leText').onclick=function(){ if(editing) finishText(); else startText(); };
  function fontStep(d){
    if(!LE_SEL) return alert('Pehle select karo');
    var sel=lePath(LE_SEL);
    var cur=parseFloat(getRule(sel,'font-size')||FW.getComputedStyle(LE_SEL).fontSize)||14;
    setRule(sel,'font-size',Math.max(7,Math.min(96,cur+d))+'px');
  }
  document.getElementById('leFontM').onclick=function(){ fontStep(-1); };
  document.getElementById('leFontP').onclick=function(){ fontStep(1); };
  /* ---------- FONT FAMILY PICKER (best fonts) ---------- */
  var LE_FONTS=[
    ['Default (System)','system-ui, -apple-system, "Segoe UI", Roboto, sans-serif'],
    ['Segoe UI','"Segoe UI", system-ui, sans-serif'],
    ['Georgia (Serif)','Georgia, "Times New Roman", serif'],
    ['Times','"Times New Roman", Times, serif'],
    ['Arial','Arial, Helvetica, sans-serif'],
    ['Arial Black (Heavy)','"Arial Black", "Helvetica Neue", sans-serif'],
    ['Trebuchet','"Trebuchet MS", "Segoe UI", sans-serif'],
    ['Verdana','Verdana, Geneva, sans-serif'],
    ['Tahoma','Tahoma, Geneva, sans-serif'],
    ['Courier (Mono)','"Courier New", Courier, monospace'],
    ['Palatino','"Palatino Linotype", Palatino, serif'],
    ['Garamond','Garamond, Georgia, serif'],
    ['Impact','Impact, "Arial Black", sans-serif'],
    ['Comic Sans','"Comic Sans MS", "Comic Sans", cursive'],
    ['Lucida','"Lucida Sans Unicode", "Lucida Grande", sans-serif'],
    ['Century Gothic','"Century Gothic", "Apple Gothic", sans-serif'],
    ['Copperplate','"Copperplate", "Copperplate Gothic Light", serif'],
    ['Brush Script','"Brush Script MT", cursive'],
    ['Rockwell (Slab)','Rockwell, "Courier Bold", serif'],
    ['Franklin Gothic','"Franklin Gothic Medium", Arial, sans-serif'],
    ['Cambria','Cambria, Georgia, serif'],
    ['Consolas (Mono)','Consolas, "Courier New", monospace'],
    ['Bold Sans (900)','"Segoe UI", Arial, sans-serif|900'],
    ['Elegant Serif','Georgia, "Times New Roman", serif|500|0.4px'],
    ['Condensed','"Arial Narrow", Arial, sans-serif|600']
  ];
  function leFontApply(fam){
    if(!LE_SEL) return alert('Pehle koi text/button select karo');
    var sel=lePath(LE_SEL);
    var parts=fam.split('|');
    setRule(sel,'font-family',parts[0]);
    if(parts[1]) setRule(sel,'font-weight',parts[1]);
    if(parts[2]) setRule(sel,'letter-spacing',parts[2]);
    // added element ka HTML update
    var ar=addedRoot(LE_SEL); if(ar){ var it=findAddItem(ar.getAttribute('data-le')); if(it) it.html=cleanAddedHtml(ar); }
    schedHist();
  }
  function leFontPanel(){
    var old=document.getElementById('leFontPanel'); if(old){ old.remove(); return; }
    if(!LE_SEL) return alert('Pehle koi text/button select karo, phir Fonts dabao');
    var p=document.createElement('div'); p.id='leFontPanel'; p.className='le-panel'; p.style.display='block';
    var h='<div style="font-weight:800;margin-bottom:8px;font-size:13px">🔤 Best Font Styles — select par lag jaye ga</div>';
    h+='<div style="display:grid;grid-template-columns:1fr 1fr;gap:7px">';
    for(var i=0;i<LE_FONTS.length;i++){
      var fam=LE_FONTS[i][1].split('|')[0];
      h+='<div class="le-fontcell" data-ff="'+i+'" style="border:1px solid rgba(255,255,255,.18);border-radius:8px;padding:8px 10px;cursor:pointer;background:rgba(255,255,255,.06)">'
        +'<div style="font-family:'+fam+';font-size:15px;color:#fff;line-height:1.1">Abc 123</div>'
        +'<div style="font-size:9.5px;color:#a5b0d8;margin-top:3px">'+LE_FONTS[i][0]+'</div></div>';
    }
    h+='</div><div style="text-align:right;margin-top:10px"><button class="le-btn" id="leFontClose" style="background:#e11d48">Band karo</button></div>';
    p.innerHTML=h;
    document.body.appendChild(p);
    p.addEventListener('click',function(e){
      var c=e.target.closest ? e.target.closest('[data-ff]') : null;
      if(c){ leFontApply(LE_FONTS[parseInt(c.getAttribute('data-ff'),10)][1]); return; }
      if(e.target.id==='leFontClose'){ p.remove(); }
    });
  }
  document.getElementById('leFontFam').onclick=leFontPanel;
  document.getElementById('leFullW').onclick=function(){
    if(!LE_SEL) return alert('Pehle select karo');
    var sel=lePath(LE_SEL);
    setRule(sel,'width','100%');
    if(needInlineFix(LE_SEL)) setRule(sel,'display','block');
    placeHandles(LE_SEL);
  };
  document.getElementById('leCenter').onclick=function(){
    if(!LE_SEL) return alert('Pehle select karo');
    var sel=lePath(LE_SEL);
    setRule(sel,'margin-left','auto'); setRule(sel,'margin-right','auto');
    if(needInlineFix(LE_SEL)) setRule(sel,'display','block');
    setRule(sel,'text-align','center');
    placeHandles(LE_SEL);
  };
  var fitCycle=['fill','cover','contain'];
  document.getElementById('leImgFit').onclick=function(){
    if(!LE_SEL) return alert('Pehle select karo');
    var img = LE_SEL.tagName==='IMG' ? LE_SEL : LE_SEL.querySelector('img');
    if(!img) return alert('Ye image nahi hai - image select karo');
    var sel=lePath(img);
    var cur=getRule(sel,'object-fit')||'cover';
    var nx=fitCycle[(fitCycle.indexOf(cur)+1)%fitCycle.length];
    setRule(sel,'object-fit',nx);
    setRule(sel,'object-position','center');
    setRule(sel,'width','100%');
    this.textContent='Img: '+nx;
    if(LE_SEL!==img) selectEl(img);
  };
  document.getElementById('leDel').onclick=function(){
    if(!LE_SEL) return alert('Pehle select karo');
    doDeleteSelected();
  };
  document.getElementById('leColor').onclick=function(){ var was=cp.classList.contains('on'); if(!was) cp.classList.add('on'); else cp.classList.remove('on'); };
  document.getElementById('leShadow').onclick=function(){ var was=sp.classList.contains('on'); if(!was) sp.classList.add('on'); else sp.classList.remove('on'); };
  document.getElementById('leAnim').onclick=function(){ var was=apn.classList.contains('on'); if(!was) apn.classList.add('on'); else apn.classList.remove('on'); };
  document.getElementById('leLayout').onclick=function(){ var was=lyp.classList.contains('on'); if(!was) lyp.classList.add('on'); else lyp.classList.remove('on'); };
  lyp.addEventListener('click', function(e){
    var cols=e.target.getAttribute && e.target.getAttribute('data-cols');
    var gap=e.target.getAttribute && e.target.getAttribute('data-gap');
    if(!cols && !gap) return;
    if(!LE_SEL) return alert('Pehle variant cards ka container (row) select karo');
    var sel=lePath(LE_SEL);
    if(cols){
      // SAB devices (phone/tablet/desktop) par SAME columns:
      // real CSS grid (display:grid + grid-template-columns) ALL-DEVICES bucket mein save karo.
      // display:grid hone se .gs-legrid ki flex media-queries children par asar nahi karti,
      // aur rule LE_RULES mein save hota hai to reload par bhi rehta hai.
      var _pa=LE_ALL_DEVICES; LE_ALL_DEVICES=true;
      if(cols==='scroll'){
        setRule(sel,'display','flex');
        setRule(sel,'flex-wrap','nowrap');
        setRule(sel,'overflow-x','auto');
        setRule(sel,'grid-template-columns','none');
      } else {
        setRule(sel,'display','grid');
        setRule(sel,'grid-template-columns','repeat('+cols+', minmax(0, 1fr))');
        setRule(sel,'flex-wrap','wrap');
        setRule(sel,'overflow-x','visible');
      }
      LE_ALL_DEVICES=_pa;
      // andar ke direct cards ko flexible banao taake grid cell mein fit hon (sab devices)
      var kids=LE_SEL.children;
      for(var i=0;i<kids.length;i++){
        if(kids[i].classList && kids[i].classList.contains('le-handle')) continue;
        var ksel=lePath(kids[i]);
        var _pa3=LE_ALL_DEVICES; LE_ALL_DEVICES=true;
        setRule(ksel,'width','auto'); setRule(ksel,'min-width','0');
        if(cols!=='scroll') setRule(ksel,'max-width','100%');
        LE_ALL_DEVICES=_pa3;
      }
      placeHandles(LE_SEL);
    }
    if(gap){ setRule(sel,'gap',gap+'px'); }
  });

  /* ---------- SIZE panel (exact px/%) ---------- */
  document.getElementById('leSize').onclick=function(){ szp.classList.toggle('on'); syncSizePanel(); };
  function szUnit(id){ return document.getElementById(id).getAttribute('data-u')||'px'; }
  (function(){
    function tglUnit(btn){ var u=btn.getAttribute('data-u')==='px'?'%':'px'; btn.setAttribute('data-u',u); btn.textContent=u; applySz(btn.id==='leSzWU'?'w':'h'); }
    document.getElementById('leSzWU').onclick=function(){ tglUnit(this); };
    document.getElementById('leSzHU').onclick=function(){ tglUnit(this); };
  })();
  function syncSizePanel(){
    if(!szp.classList.contains('on') || !LE_SEL || !FW) return;
    var sel=lePath(LE_SEL);
    function fill(id, prop, fallback){
      var inp=document.getElementById(id);
      if(document.activeElement===inp) return; // user type kar raha hai to disturb na karo
      var v=getRule(sel,prop);
      if(v!==null && String(v).indexOf('%')>=0){
        inp.value=parseFloat(v);
        var ub=document.getElementById(id+'U'); if(ub){ ub.setAttribute('data-u','%'); ub.textContent='%'; }
      } else if(v!==null && v!=='auto'){ inp.value=parseFloat(v); }
      else { inp.value = fallback!==undefined ? fallback : ''; }
    }
    fill('leSzW','width', Math.round(LE_SEL.offsetWidth*10)/10);
    fill('leSzH','height', Math.round(LE_SEL.offsetHeight*10)/10);
    fill('leSzL','left', parseFloat(getRule(sel,'left'))||0);
    fill('leSzT','top', parseFloat(getRule(sel,'top'))||0);
  }
  function applySz(which){
    if(!LE_SEL) return;
    var sel=lePath(LE_SEL);
    if(which==='w'||which==='h'){
      var id=which==='w'?'leSzW':'leSzH', prop=which==='w'?'width':'height';
      var v=document.getElementById(id).value, u=szUnit(id+'U');
      if(v===''||isNaN(parseFloat(v))) return;
      setRule(sel,prop,parseFloat(v)+u);
      if(needInlineFix(LE_SEL)) setRule(sel,'display','inline-block');
    }
    if(which==='l'||which==='t'){
      var id2=which==='l'?'leSzL':'leSzT', prop2=which==='l'?'left':'top';
      var v2=document.getElementById(id2).value;
      if(v2===''||isNaN(parseFloat(v2))) return;
      ensureRel(sel);
      setRule(sel,prop2,parseFloat(v2)+'px');
    }
    placeHandles(LE_SEL);
  }
  document.getElementById('leSzW').addEventListener('input', function(){ applySz('w'); });
  document.getElementById('leSzH').addEventListener('input', function(){ applySz('h'); });
  document.getElementById('leSzL').addEventListener('input', function(){ applySz('l'); });
  document.getElementById('leSzT').addEventListener('input', function(){ applySz('t'); });
  document.getElementById('leSzWA').onclick=function(){ if(!LE_SEL) return; setRule(lePath(LE_SEL),'width',''); placeHandles(LE_SEL); syncSizePanel(); };
  document.getElementById('leSzHA').onclick=function(){ if(!LE_SEL) return; setRule(lePath(LE_SEL),'height',''); placeHandles(LE_SEL); syncSizePanel(); };
  document.getElementById('leSzW100').onclick=function(){ if(!LE_SEL) return; var s=lePath(LE_SEL); setRule(s,'width','100%'); if(needInlineFix(LE_SEL)) setRule(s,'display','block'); placeHandles(LE_SEL); syncSizePanel(); };
  document.getElementById('leSzPos0').onclick=function(){ if(!LE_SEL) return; var s=lePath(LE_SEL); setRule(s,'left',''); setRule(s,'top',''); setRule(s,'position',''); placeHandles(LE_SEL); syncSizePanel(); };

  /* ---------- ADD ELEMENTS + LOGO ---------- */
  function newId(pre){ var s=pre+'_', c='abcdefghijklmnopqrstuvwxyz0123456789'; for(var i=0;i<8;i++) s+=c.charAt(Math.floor(Math.random()*c.length)); return s; }
  function applyAddsToFrame(){
    if(!FD) return;
    // page ke apne applier ne purana 'on' popup khol rakha ho to band karo
    try{ var op=FD.querySelectorAll('.gs-lepop.on'); for(var oi=0;oi<op.length;oi++){ op[oi].classList.remove('on'); op[oi].style.removeProperty('position'); op[oi].style.removeProperty('top'); op[oi].style.removeProperty('height'); op[oi].style.removeProperty('bottom'); } }catch(e){}
    for(var i=0;i<LE_ADD.length;i++){
      var a=LE_ADD[i];
      try{
        if(a.attrs){ var t=FD.querySelector(a.target); if(t){ for(var k in a.attrs) t.setAttribute(k,a.attrs[k]); } continue; }
        if(FD.querySelector('[data-le="'+a.id+'"]')) continue;
        var d=FD.createElement('div'); d.innerHTML=a.html;
        if(a.after){ var af=null; try{ af=FD.querySelector(a.after); }catch(e){} if(af&&af.parentNode){ while(d.firstChild) af.parentNode.insertBefore(d.firstChild, af.nextSibling); continue; } }
        if(a.before){ var bf=null; try{ bf=FD.querySelector(a.before); }catch(e){} if(bf&&bf.parentNode){ while(d.firstChild) bf.parentNode.insertBefore(d.firstChild, bf); continue; } }
        var pa=null; try{ pa=FD.querySelector(a.parent); }catch(e){}
        if(!pa) pa=FD.body;
        while(d.firstChild) pa.appendChild(d.firstChild);
      }catch(e){}
    }
    refreshPopList();
  }
  function removeAddedDom(id){ if(!FD) return; var el=FD.querySelector('[data-le="'+id+'"]'); if(el) el.remove(); }
  // ---- FLOW DROP HELPERS (Wix-jaisa: sibling ke upar/neeche insert, absolute nahi) ----
  function leIsDropContainer(el){
    if(!el) return true;
    if(el===FD.body || el===FD.documentElement) return true;
    var c=el.className ? (' '+String(el.className)+' ') : '';
    return /(gs-lecol|gs-lepop-body|gs-lebox|gs-legrid|gs-lerow|le-col|product-details|product-wrap|container)/.test(c);
  }
  function leSkipNode(c){
    if(!c || c.nodeType!==1) return true;
    if(c.classList && (c.classList.contains('le-handle')||c.classList.contains('le-delfab')||c.classList.contains('le-menufab')||c.classList.contains('le-elmenu')||c.classList.contains('le-colbar')||c.classList.contains('le-hov'))) return true;
    try{ var cs=FW.getComputedStyle(c); if(cs && (cs.position==='absolute'||cs.position==='fixed')) return true; }catch(e){}
    return false;
  }
  function leBlockKids(cont, exclude){
    var out=[]; if(!cont) return out;
    for(var i=0;i<cont.children.length;i++){ var c=cont.children[i]; if(c===exclude) continue; if(leSkipNode(c)) continue; out.push(c); }
    return out;
  }
  // pa aur cursor Y se decide: kis container mein, kis element se pehle insert ho (ref null = end mein)
  function leResolveDrop(pa, y, node){
    var container, ref=null;
    if(leIsDropContainer(pa)){
      container=pa;
      var kids=leBlockKids(container, node);
      for(var i=0;i<kids.length;i++){ var r=kids[i].getBoundingClientRect(); if(y < r.top + r.height/2){ ref=kids[i]; break; } }
    } else {
      container = pa.parentNode || FD.body;
      var rr=pa.getBoundingClientRect();
      ref = (y < rr.top + rr.height/2) ? pa : pa.nextElementSibling;
      while(ref && leSkipNode(ref)) ref=ref.nextElementSibling;
    }
    return { container:container, ref:ref };
  }

  function insertAdd(html, parentEl){
    var pa = parentEl || LE_SEL || FD.body;
    if(pa===FD.documentElement) pa=FD.body;
    // popup ka root/card select ho to naya element uski BODY mein jaye
    try{
      var pw = pa.closest ? pa.closest('.gs-lepop') : null;
      if(pw && html.indexOf('gs-lepop"')<0){
        if(pa===pw || (pa.className&&String(pa.className).indexOf('gs-lepop-card')>=0) || (pa.className&&String(pa.className).indexOf('gs-lepop-bg')>=0)){
          var pb=pw.querySelector('.gs-lepop-body')||pw.querySelector('.gs-lepop-card')||pa;
          pa=pb;
        }
      }
    }catch(e){}
    // GRID: column area mein add ho raha ho to placeholder hatao; placeholder khud target ho to column par redirect
    try{
      var gcol=pa.closest?pa.closest('.gs-lecol'):null;
      if(gcol){
        if(pa.className && String(pa.className).indexOf('gs-lecol-ph')>=0) pa=gcol;
        gridClearPh(gcol);
      }
    }catch(e){}
    var idm = html.match(/data-le="(leadd_[a-z0-9]+)"/);
    var d=FD.createElement('div'); d.innerHTML=html;
    var first=d.firstElementChild;
    var frag=FD.createDocumentFragment();
    while(d.firstChild) frag.appendChild(d.firstChild);
    var item={id:(idm?idm[1]:newId('leadd')), html:html};
    var isPopupRoot = first && first.className==='gs-lepop';
    if(LE_DROP_CY!=null && !isPopupRoot){
      // FLOW: drop cursor ke hisab se sibling se pehle/baad insert (grid/flow, responsive rahe)
      var pl=leResolveDrop(pa, LE_DROP_CY, first);
      var cont=pl.container, ref=pl.ref;
      if(ref){ cont.insertBefore(frag, ref); } else { cont.appendChild(frag); }
      if(ref){
        var prev=first.previousElementSibling;
        while(prev && leSkipNode(prev)) prev=prev.previousElementSibling;
        if(prev){ item.after=lePath(prev); }
        else { item.before=lePath(ref); }
      } else {
        item.parent=(cont===FD.body)?'body':lePath(cont);
      }
    } else {
      pa.appendChild(frag);
      item.parent=(pa===FD.body)?'body':lePath(pa);
    }
    LE_DROP_CY=null;
    LE_ADD.push(item);
    refreshPopList();
    if(first && first.className!=='gs-lepop'){ selectEl(first); try{ first.scrollIntoView({block:'center',behavior:'smooth'}); }catch(e){} }
    return first;
  }
  var PEND_PARENT=null; // drag-drop/async adds ka target yaad rakho
  function escH(s){ return String(s).replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;').replace(/"/g,'&quot;'); }
  function mkAdd(kind, parentEl){
    if(!FD) return;
    if(parentEl===undefined) parentEl=LE_SEL;
    var id=newId('leadd');
    var h='';
    if(kind==='linkbtn'){
      var lu=prompt('Button ka link URL (https://... ya /page ya #):','https://');
      if(!lu) return;
      lu=lu.trim();
      if(!/^(https?:\/\/|\/|#)/i.test(lu)) return alert('URL https:// ya / ya # se shuru ho');
      h='<div data-le="'+id+'" style="text-align:center;margin:14px 0"><span class="gs-lebtn" data-le-href="'+escH(lu)+'">Open Karo</span></div>';
      insertAdd(h, parentEl); schedHist(); return;
    }
    if(kind==='closebtn'){
      h='<div data-le="'+id+'" style="text-align:center;margin:10px 0"><span class="gs-lebtn" data-lepop-close="1">Close</span></div>';
      insertAdd(h, parentEl); schedHist(); return;
    }
    if(kind==='popbtn'){
      var ps=listPopups();
      if(!ps.length) return alert('Pehle "Popup" se ek popup banao, phir ye button us se juday ga');
      var pid=ps[0].pid;
      if(ps.length>1){
        var msg='Kaunsa popup khole? Number:\n';
        for(var pi=0;pi<ps.length;pi++) msg+=(pi+1)+') Popup '+(pi+1)+'\n';
        var n=parseInt(prompt(msg,'1'),10);
        if(isNaN(n)||n<1||n>ps.length) return;
        pid=ps[n-1].pid;
      }
      h='<div data-le="'+id+'" style="text-align:center;margin:14px 0"><span class="gs-lebtn" data-le-popup="'+pid+'">Dekho</span></div>';
      insertAdd(h, parentEl); schedHist(); return;
    }
    if(kind==='product'){
      PEND_PARENT=parentEl;
      leProdFetch(function(){ renderProdPick(); });
      return;
    }
    if(kind==='box') h='<div class="gs-lebox" data-le="'+id+'"><h3 style="margin:0 0 8px">Heading yahan</h3><p style="margin:0">Apna text yahan likho. Double-click karke edit karo.</p></div>';
    if(kind==='heading') h='<h2 data-le="'+id+'" style="text-align:center;margin:14px 0">Naya Heading</h2>';
    if(kind==='para') h='<p data-le="'+id+'" style="margin:12px 0">Naya paragraph text... double-click karke likho.</p>';
    if(kind==='button') h='<div data-le="'+id+'" style="text-align:center;margin:14px 0"><span class="gs-lebtn">Click Karo</span></div>';
    if(kind==='scrbox'){
      // Customer-facing PAYMENT SCREENSHOT uploader (5 styles). Customer page par dikhega.
      // Image chunne par order form ke #screenshot input mein jati hai (order backup ke saath save).
      // data-gs-scrbox="1" se live page ka JS isay wire karta hai.
      var scrStyles=[
        // [name, wrapperStyle, iconStyle, icon, titleStyle, title, subStyle, sub]
        ['Purple Dashed','border:2px dashed #7c3aed;border-radius:14px;padding:20px 16px;text-align:center;margin:16px 0;background:#faf5ff','font-size:26px;margin-bottom:6px','📷','font-weight:800;font-size:14px;color:#6d28d9','Payment Screenshot Upload karein','font-size:12px;color:#94a3b8;margin-top:3px','Yahan click karke apni payment ki screenshot dalein'],
        ['Green Solid','border:2px solid #16a34a;border-radius:14px;padding:22px 16px;text-align:center;margin:16px 0;background:#f0fdf4','font-size:28px;margin-bottom:6px','✅','font-weight:800;font-size:14.5px;color:#15803d','Screenshot Upload','font-size:12px;color:#6b7280;margin-top:3px','Tap to upload payment proof'],
        ['Dark Card','border:1px solid #334155;border-radius:16px;padding:24px 18px;text-align:center;margin:16px 0;background:#0f172a','font-size:30px;margin-bottom:8px','⬆️','font-weight:800;font-size:15px;color:#fff','Upload Payment Screenshot','font-size:12px;color:#94a3b8;margin-top:4px','Click here to select image'],
        ['Blue Soft','border:2px dashed #3b82f6;border-radius:12px;padding:18px 14px;text-align:center;margin:16px 0;background:#eff6ff','font-size:24px;margin-bottom:5px','📎','font-weight:700;font-size:13.5px;color:#1d4ed8','Attach Payment Screenshot','font-size:11.5px;color:#64748b;margin-top:3px','Payment ki photo yahan lagayein'],
        ['Gradient Bold','border:none;border-radius:16px;padding:24px 18px;text-align:center;margin:16px 0;background:linear-gradient(135deg,#7c3aed,#db2777);box-shadow:0 10px 30px rgba(124,58,237,.35)','font-size:30px;margin-bottom:8px','📸','font-weight:800;font-size:15px;color:#fff','Upload Screenshot Now','font-size:12px;color:rgba(255,255,255,.85);margin-top:4px','Click to add your payment proof']
      ];
      // choti picker menu dikhao
      var pk=document.getElementById('leScrPick');
      if(pk) pk.remove();
      pk=document.createElement('div'); pk.id='leScrPick'; pk.className='le-panel'; pk.style.display='block';
      var ph='<div style="font-weight:800;margin-bottom:8px;font-size:13px">📷 Screenshot Box — style chuno</div><div style="display:flex;flex-direction:column;gap:8px">';
      for(var si=0;si<scrStyles.length;si++){
        var s=scrStyles[si];
        ph+='<div class="le-scrcell" data-scr="'+si+'" style="cursor:pointer;border-radius:10px;overflow:hidden;border:1px solid rgba(255,255,255,.15)">'
          +'<div style="'+s[1]+';margin:0"><div style="'+s[2]+'">'+s[3]+'</div><div style="'+s[4]+'">'+s[5]+'</div><div style="'+s[6]+'">'+s[7]+'</div></div>'
          +'<div style="font-size:10px;color:#a5b0d8;padding:4px 8px;background:rgba(0,0,0,.2)">'+s[0]+'</div></div>';
      }
      ph+='</div><div style="text-align:right;margin-top:10px"><button class="le-btn" id="leScrClose" style="background:#e11d48">Band karo</button></div>';
      pk.innerHTML=ph;
      document.body.appendChild(pk);
      var pend=parentEl;
      pk.addEventListener('click',function(e){
        var c=e.target.closest ? e.target.closest('[data-scr]') : null;
        if(c){
          var s=scrStyles[parseInt(c.getAttribute('data-scr'),10)];
          var nid=newId('leadd');
          var hh='<div class="gs-scrbox" data-le="'+nid+'" data-gs-scrbox="1" style="'+s[1]+';cursor:pointer">'
            +'<div style="'+s[2]+'">'+s[3]+'</div>'
            +'<div style="'+s[4]+'">'+s[5]+'</div>'
            +'<div style="'+s[6]+'">'+s[7]+'</div>'
            +'</div>';
          insertAdd(hh, pend); schedHist(); pk.remove(); return;
        }
        if(e.target.id==='leScrClose'){ pk.remove(); }
      });
      return;
    }
    if(kind==='imgup'){
      PEND_PARENT=parentEl;
      var fi=document.getElementById('leImgFile');
      if(!fi){
        fi=document.createElement('input'); fi.type='file'; fi.accept='image/*'; fi.id='leImgFile'; fi.style.display='none';
        document.body.appendChild(fi);
        fi.addEventListener('change', function(){
          if(!fi.files || !fi.files[0]) return;
          var fdd=new FormData();
          fdd.append('action','le_img_upload');
          fdd.append('img', fi.files[0]);
          fetch(ENGINE,{method:'POST',body:fdd}).then(function(r){return r.json();}).then(function(d){
            fi.value='';
            if(!d||!d.success){ alert((d&&d.message)||'Upload fail'); return; }
            var id2=newId('leadd');
            insertAdd('<img class="gs-leimg" data-le="'+id2+'" src="'+d.url+'" alt="">', (PEND_PARENT!==null?PEND_PARENT:LE_SEL));
            PEND_PARENT=null;
            schedHist();
          }).catch(function(){ fi.value=''; alert('Network error - upload fail'); });
        });
      }
      fi.click();
      return;
    }
    if(kind==='image'){
      var u=prompt('Image ka URL (https://...):','');
      if(!u) return;
      u=u.trim();
      if(!/^https?:\/\//i.test(u) && u.charAt(0)!=='/'){ alert('http(s) URL do'); return; }
      h='<img class="gs-leimg" data-le="'+id+'" src="'+u.replace(/"/g,'')+'" alt="">';
    }
    if(kind==='popup'){
      // Naya popup SEEDHA normal (plain) banao - by default simple.
      // Baad mein Popups list se "Style" dabakar kisi bhi complete design se SWAP kar sakte ho.
      var newpid=mkPopupStyled('', false);  // '' = koi ps- class nahi = plain/normal
      // hint: showroom se design swap kaise
      var spN=document.getElementById('lePanelStyles');
      if(spN && spN.classList.contains('on')){ var ntN=spN.querySelector('.le-note'); if(ntN) ntN.innerHTML='<b style="color:#a5f3c0">Normal popup ban gaya.</b> Design badalna ho to Popups list se <b>Style</b> dabao ya popup select karke yahan design par click karo.'; }
      return;
    }
    if(kind==='grid1'||kind==='grid2'||kind==='grid3'||kind==='grid4'||kind==='grid5'||kind==='grid6'||kind==='grid7'){
      var nc=parseInt(kind.slice(4),10)||2, cols='';
      for(var gi=0;gi<nc;gi++) cols+='<div class="gs-lecol" data-le="'+newId('lecol')+'"><p class="gs-lecol-ph" style="margin:0;opacity:.5;text-align:center;font-size:12px;padding:14px 4px">Column '+(gi+1)+' &mdash; yahan drop karo</p></div>';
      // by default gridfix-N: columns har screen (phone bhi) par ek hi row mein rahein (stack na hon)
      h='<div class="gs-legrid gs-gridfix gs-gridfix-'+nc+'" data-le="'+id+'">'+cols+'</div>';
    }
    // ===== BOOTSTRAP BUTTONS (real classes: btn btn-*) =====
    if(kind.indexOf('bsbtn-')===0){
      var bsv=kind.slice(6);           // e.g. 'primary', 'outline-primary', 'primary-lg'
      var bsSize='';
      if(bsv.slice(-3)==='-lg'){ bsSize=' btn-lg'; bsv=bsv.slice(0,-3); }
      h='<div data-le="'+id+'" style="text-align:center;margin:14px 0"><a href="#" class="btn btn-'+bsv+bsSize+'" role="button">Button</a></div>';
    }
    // ===== BOOTSTRAP ALERTS (real classes: alert alert-*) =====
    if(kind.indexOf('bsalert-')===0){
      var bav=kind.slice(8);           // e.g. 'warning'
      h='<div data-le="'+id+'" class="alert alert-'+bav+' alert-dismissible fade show" role="alert" style="margin:14px 0">'
        +'Yahan apna alert text likho. Double-click karke edit karo.'
        +'<button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>'
        +'</div>';
    }
    // ===== BOOTSTRAP GRID (row + cols, bootstrap responsive) =====
    if(kind.indexOf('bsrow')===0){
      var bn=parseInt(kind.slice(5),10)||2;
      // col-12 (phone) col-sm col-md so phone par stack, bade screen par N-per-row - bootstrap ka apna logic
      var per = (12/bn)===Math.floor(12/bn) ? (12/bn) : 0;
      var colCls = per ? ('col-12 col-md-'+per) : 'col';
      var bcols='';
      for(var bi2=0;bi2<bn;bi2++){
        bcols+='<div class="'+colCls+' gs-lecol" data-le="'+newId('lecol')+'"><p class="gs-lecol-ph" style="margin:0;opacity:.5;text-align:center;font-size:12px;padding:14px 4px">Col '+(bi2+1)+' &mdash; yahan drop karo</p></div>';
      }
      h='<div class="container-fluid" data-le="'+id+'" style="margin:16px 0"><div class="row g-3">'+bcols+'</div></div>';
    }
    if(!h) return;
    insertAdd(h, parentEl);
    schedHist();
  }
  /* Editor mein popup ISI screen par kholo (poori page ke beech nahi) -
     iframe full-height hota hai is liye fixed center door chala jata tha */
  function showPopupInEditor(pel, on){
    if(!pel) return;
    if(on){
      var fr=frame.getBoundingClientRect();
      var visTop=Math.max(0, (0-fr.top)/Z);
      var visH=Math.min(window.innerHeight/Z, FD.documentElement.scrollHeight-visTop);
      pel.style.position='absolute';
      pel.style.top=visTop+'px';
      pel.style.height=visH+'px';
      pel.style.bottom='auto';
      pel.classList.add('on');
    } else {
      pel.classList.remove('on');
      pel.style.removeProperty('position');
      pel.style.removeProperty('top');
      pel.style.removeProperty('height');
      pel.style.removeProperty('bottom');
    }
  }
  /* Move mode helper - element add hote hi automatic ON */
  function setMove(on){
    moveMode=!!on;
    var mb=document.getElementById('leMove');
    if(mb) mb.classList.toggle('on', moveMode);
    if(FD){ if(moveMode) FD.body.classList.add('le-moveon'); else FD.body.classList.remove('le-moveon'); }
  }
  function mkPopupStyled(pcls, silent){
    if(!FD) return null;
    var id=newId('leadd'), pid=newId('gslepop');
    var h='<div class="gs-lepop'+(pcls?(' '+pcls):'')+'" data-le="'+id+'" id="'+pid+'"><div class="gs-lepop-bg" data-lepop-close="1"></div><div class="gs-lepop-card"><div class="gs-lepop-head"><h4>Popup Title</h4><button class="gs-lepop-x" data-lepop-close="1">&times;</button></div><div class="gs-lepop-body"><p style="margin:0">Yahan apna popup content likho.</p></div><div class="gs-lepop-foot"><span class="gs-lebtn" data-lepop-close="1">OK</span></div></div></div>';
    LE_ADD.push({id:id, parent:'body', html:h});
    var d=FD.createElement('div'); d.innerHTML=h;
    var pel=d.firstElementChild;
    FD.body.appendChild(pel);
    if(!silent) showPopupInEditor(pel, true);
    refreshPopList();
    schedHist();
    return pid;
  }
  /* ============== ADD ALERT: element ke neeche world-class inline note ============== */
  var ALERT_DESIGNS=[
    ['__grp','BASIC (simple)'],
    ['la-bs la-bs-warning','Warning','#fff3cd','#664d03'],
    ['la-bs la-bs-info','Info','#cff4fc','#055160'],
    ['la-bs la-bs-success','Success','#d1e7dd','#0f5132'],
    ['la-bs la-bs-danger','Danger','#f8d7da','#842029'],
    ['la-bs la-bs-primary','Primary','#cfe2ff','#084298'],
    ['la-bs la-bs-light','Light','#f8f9fa','#495057'],
    ['la-bs la-bs-dark','Dark','#d3d3d4','#141619'],
    ['__grp','COLORFUL (gradient)'],
    ['la-ocean','Ocean','linear-gradient(135deg,#2193b0,#6dd5ed)','#fff'],
    ['la-sunset','Sunset','linear-gradient(135deg,#ff512f,#dd2476)','#fff'],
    ['la-emerald','Emerald','linear-gradient(135deg,#11998e,#38ef7d)','#fff'],
    ['la-royal','Royal','linear-gradient(135deg,#8e2de2,#4a00e0)','#fff'],
    ['la-fire','Fire','linear-gradient(135deg,#f12711,#f5af19)','#fff'],
    ['la-midnight','Midnight','#0f172a','#e2e8f0'],
    ['la-aurora','Aurora','linear-gradient(270deg,#7f5af0,#2cb1bc,#e24bd8)','#fff'],
    ['la-gold','Gold Lux','linear-gradient(135deg,#1a1408,#0d0a04)','#f5e9c9'],
    ['la-sky','Sky Glass','rgba(56,189,248,.35)','#075985'],
    ['la-candy','Candy','linear-gradient(135deg,#ff6ec4,#7873f5)','#fff'],
    ['la-slate','Slate','#e2e8f0','#334155'],
    ['la-amber','Amber','#fde68a','#92400e'],
    ['la-rose','Rose','#fecdd3','#9f1239'],
    ['la-mint','Mint','#bbf7d0','#166534'],
    ['la-indigo','Indigo','linear-gradient(135deg,#4f46e5,#7c3aed)','#fff'],
    ['la-teal','Teal','linear-gradient(135deg,#0d9488,#14b8a6)','#fff'],
    ['la-neon','Neon Cyber','#0f0c29','#22d3ee'],
    ['la-peach','Peach','linear-gradient(135deg,#ffecd2,#fcb69f)','#7c2d12']
  ];
  var ALERT_TARGET_EL=null;
  function alertInnerHtml(){
    return '<span class="gs-la-ico">&#9888;</span><span class="gs-la-tx">Apna alert message yahan likho</span>';
  }
  function makeAlert(cls){
    if(!FD || !ALERT_TARGET_EL) return;
    var host=ALERT_TARGET_EL;
    // agar select kiya element khud added-item hai to uske root ke baad daalo
    var aroot=addedRoot(host)||host;
    var id=newId('leadd');
    var afterSel=lePath(aroot);
    var parentSel=aroot.parentNode?lePath(aroot.parentNode):'body';
    // data-la-for = trigger ka selector. Customer page par alert HIDDEN rahega jab tak
    // us trigger element par click na ho (soft animation ke saath show). Editor mein dikhta hai.
    var h='<div class="gs-lealert '+cls+'" data-le="'+id+'" data-la-for="'+String(afterSel).replace(/"/g,'&quot;')+'">'+alertInnerHtml()+'</div>';
    // DOM: element ke theek baad insert
    var d=FD.createElement('div'); d.innerHTML=h;
    var el=d.firstElementChild;
    if(aroot.parentNode){ aroot.parentNode.insertBefore(el, aroot.nextSibling); }
    else { aroot.appendChild(el); }
    // SAVE ke liye HTML banao BINA gs-la-show (customer par hidden rahe, click par show).
    var savedHtml=cleanAddedHtml(el);
    // editor mein dikhane ke liye ab show-class lagao (ye save nahi hoti)
    el.classList.add('gs-la-show');
    LE_ADD.push({id:id, parent:parentSel, after:afterSel, html:savedHtml});
    schedHist();
    try{ selectEl(el); }catch(e){}
  }
  function openAlertChooser(targetEl){
    if(!FD) return;
    if(!targetEl) return alert('Pehle koi element select karo');
    ALERT_TARGET_EL=targetEl;
    var old=document.getElementById('leAlertPick'); if(old) old.remove();
    var pnl=document.createElement('div');
    pnl.id='leAlertPick';
    pnl.style.cssText='position:fixed;z-index:2147483020;left:50%;top:12%;transform:translateX(-50%);width:340px;max-width:94vw;max-height:76vh;overflow:auto;background:#1f2437;border:1px solid #4a5480;border-radius:14px;box-shadow:0 20px 60px rgba(0,0,0,.6);padding:12px;font-family:system-ui,sans-serif';
    var h='<div style="display:flex;align-items:center;justify-content:space-between;margin-bottom:9px"><span style="color:#c4b5fd;font-weight:800;font-size:12.5px">&#9888; ALERT DESIGN CHUNO (element ke neeche aayega)</span><button id="leAlertX" style="background:#2c3550;border:1px solid #3a4260;color:#e8ecff;border-radius:7px;width:24px;height:24px;cursor:pointer;font-size:14px">&times;</button></div>';
    h+='<div style="display:grid;grid-template-columns:1fr 1fr;gap:8px">';
    for(var i=0;i<ALERT_DESIGNS.length;i++){
      var a=ALERT_DESIGNS[i];
      if(a[0]==='__grp'){
        h+='<div style="grid-column:1/-1;color:#8fa0d8;font-size:10px;font-weight:800;letter-spacing:.6px;margin:6px 0 1px;padding-top:4px;border-top:1px solid #333c55">'+a[1]+'</div>';
        continue;
      }
      var isBs=(a[0].indexOf('la-bs')===0);
      var icoBg=isBs?'rgba(0,0,0,.10)':'rgba(255,255,255,.25)';
      var brd=isBs?('1px solid rgba(0,0,0,.12)'):'none';
      h+='<div class="leAlertCell" data-la="'+a[0]+'" style="cursor:pointer;border-radius:10px;overflow:hidden;border:2px solid transparent;transition:.15s">'
        +'<div style="background:'+a[2]+';color:'+a[3]+';padding:9px 10px;display:flex;align-items:center;gap:8px;font-size:11px;font-weight:700;border-radius:9px;'+(isBs?'border:'+brd:'')+'">'
        +'<span style="width:18px;height:18px;border-radius:50%;background:'+icoBg+';color:'+a[3]+';display:flex;align-items:center;justify-content:center;font-size:10px;flex:0 0 auto">&#9888;</span>'
        +'<span style="white-space:nowrap;overflow:hidden;text-overflow:ellipsis">'+a[1]+'</span></div></div>';
    }
    h+='</div><div style="font-size:10.5px;color:#9ca3c4;margin-top:9px;line-height:1.4">Design par click = alert ban jayega. Text double-click karke likho, SAVE dabao. <b style="color:#a5f3c0">Customer ko alert tab dikhega jab wo us element par click kare</b> (softly animation ke saath).</div>';
    pnl.innerHTML=h;
    document.body.appendChild(pnl);
    pnl.querySelector('#leAlertX').onclick=function(){ pnl.remove(); };
    var cells=pnl.querySelectorAll('.leAlertCell');
    for(var c=0;c<cells.length;c++){
      cells[c].onmouseenter=function(){ this.style.borderColor='#667eea'; };
      cells[c].onmouseleave=function(){ this.style.borderColor='transparent'; };
      cells[c].onclick=function(){ var cls=this.getAttribute('data-la'); pnl.remove(); makeAlert(cls); };
    }
  }
  // 3-dots se "Add Popup": button yaad rakho, popup showroom kholo attach-mode mein
  var POPUP_ATTACH_EL=null;
  function attachPopupFlow(){
    if(!LE_SEL) return alert('Pehle koi button select karo');
    POPUP_ATTACH_EL=LE_SEL;
    // popup showroom kholo - design par click se PREVIEW, Done se pstCommit chalega
    var b=document.getElementById('lePopShow');
    if(b) b.click();
    // hint
    var sp2=document.getElementById('lePanelStyles');
    if(sp2){ var note=sp2.querySelector('.le-note'); if(note) note.innerHTML='<b style="color:#a5f3c0">Attach mode:</b> design par click karo - pehle PREVIEW dikhega. <b>Done</b> dabaoge tab hi popup ban ke selected button se juday ga (live page par click se khulega).'; }
  }
  /* ---------- POPUP PREVIEW SYSTEM: click = preview, Done = commit ---------- */
  var PST_PREVIEW=null;
  function mkTempPopup(){
    if(!FD) return null;
    var id=newId('leadd'), pid=newId('gslepop');
    var h='<div class="gs-lepop" data-le="'+id+'" id="'+pid+'"><div class="gs-lepop-bg" data-lepop-close="1"></div><div class="gs-lepop-card"><div class="gs-lepop-head"><h4>Popup Title</h4><button class="gs-lepop-x" data-lepop-close="1">&times;</button></div><div class="gs-lepop-body"><p style="margin:0">Yahan apna popup content likho. Double-click karke edit karo, select karke color/size sab badlo.</p></div><div class="gs-lepop-foot"><span class="gs-lebtn" data-lepop-close="1">OK</span></div></div></div>';
    var d=FD.createElement('div'); d.innerHTML=h;
    var pel=d.firstElementChild;
    FD.body.appendChild(pel);
    return pel;
  }
  function pstMarkCell(cls){
    var cs=stylep.querySelectorAll('[data-pst]');
    for(var i=0;i<cs.length;i++) cs[i].classList.toggle('on', cls!==null && cs[i].getAttribute('data-pst')===cls);
  }
  function pstBar(on){
    var b=document.getElementById('lePstBar');
    if(!b) return;
    b.style.display=on?'flex':'none';
    if(on && PST_PREVIEW){
      var nm=''; for(var i=0;i<PSTY_LIST.length;i++){ if(PSTY_LIST[i][0]===PST_PREVIEW.cls){ nm=PSTY_LIST[i][1]; break; } }
      var msg=(PST_PREVIEW.mode==='attach')?'Done = popup ban ke button se juday ga':((PST_PREVIEW.mode==='style')?'Done = ye style popup par lag jaye ga':'Done = naya popup page par ban jaye ga');
      var tx=document.getElementById('lePstBarTxt');
      if(tx) tx.innerHTML='<b style="color:#a5f3c0">'+nm+'</b> preview - '+msg;
    }
  }
  function pstPreview(cls){
    if(!FD) return;
    if(!PST_PREVIEW){
      var mode, pel=null;
      if(POPUP_ATTACH_EL){ mode='attach'; }
      else { var tp=targetPopupEl(); if(tp){ mode='style'; pel=tp; } else mode='new'; }
      if(!pel){ pel=mkTempPopup(); if(!pel) return; }
      PST_PREVIEW={mode:mode, pel:pel, cls:'', orig:pel.className, wasOn:pel.classList.contains('on')};
    }
    var p2=PST_PREVIEW.pel;
    for(var i=0;i<PSTY_LIST.length;i++){ if(PSTY_LIST[i][0]) p2.classList.remove(PSTY_LIST[i][0]); }
    if(cls) p2.classList.add(cls);
    PST_PREVIEW.cls=cls;
    if(!p2.classList.contains('on')) showPopupInEditor(p2, true);
    pstMarkCell(cls);
    pstBar(true);
  }
  function pstCommit(){
    if(!PST_PREVIEW) return;
    var pv=PST_PREVIEW; PST_PREVIEW=null;
    pstMarkCell(null); pstBar(false);
    var pel=pv.pel;
    if(pv.mode==='style'){
      var it=findAddItem(pel.getAttribute('data-le'));
      if(it) it.html=cleanAddedHtml(pel);
      schedHist();
      return;
    }
    // new/attach: AB register karo (Done se pehle LE_ADD mein nahi tha)
    var id=pel.getAttribute('data-le');
    var item={id:id, parent:'body', html:cleanAddedHtml(pel)};
    LE_ADD.push(item);
    refreshPopList();
    if(pv.mode==='attach'){
      var el=POPUP_ATTACH_EL; POPUP_ATTACH_EL=null;
      showPopupInEditor(pel, false);
      item.html=cleanAddedHtml(pel);
      if(el){
        var pid=pel.getAttribute('id');
        var sel2=lePath(el);
        var aroot=addedRoot(el), aitem=aroot?findAddItem(aroot.getAttribute('data-le')):null;
        el.setAttribute('data-le-popup', pid);
        if(aitem) aitem.html=cleanAddedHtml(aroot);
        else setAttrItem(sel2, 'data-le-popup', pid);
        var sp2=document.getElementById('lePanelStyles'); if(sp2) sp2.classList.remove('on');
        alert('Popup ban gaya aur button se jud gaya! Live page par is button par click se ye popup khulega. Popup ko edit karne ke liye Popups list se kholo.');
      }
      schedHist();
      return;
    }
    // naya popup: khula rakho aur select karo taake user turant edit kare
    try{ var cd=pel.querySelector('.gs-lepop-card'); selectEl(cd||pel); }catch(e){}
    schedHist();
  }
  function pstCancel(){
    if(!PST_PREVIEW) return;
    var pv=PST_PREVIEW; PST_PREVIEW=null;
    pstMarkCell(null); pstBar(false);
    if(pv.mode==='style'){
      pv.pel.className=pv.orig;
      if(!pv.wasOn) showPopupInEditor(pv.pel, false);
    } else {
      if(pv.pel && pv.pel.parentNode) pv.pel.parentNode.removeChild(pv.pel);
      if(pv.mode==='attach') POPUP_ATTACH_EL=null;
    }
  }
  function listPopups(){
    var ps=[];
    for(var i=0;i<LE_ADD.length;i++){
      var a=LE_ADD[i];
      if(a.html && a.html.indexOf('gs-lepop')>=0){
        var m=a.html.match(/id="(gslepop_[a-z0-9]+)"/);
        if(m) ps.push({add:a, pid:m[1]});
      }
    }
    return ps;
  }
  function refreshPopList(){
    var box=document.getElementById('lePopList');
    if(!box) return;
    var ps=listPopups();
    if(!ps.length){ box.innerHTML='<div class="le-note">Koi popup nahi bana abhi.</div>'; return; }
    var h='';
    for(var i=0;i<ps.length;i++){
      h+='<div class="le-tplrow" data-pid="'+ps[i].pid+'" data-aid="'+ps[i].add.id+'">'
        +'<span class="le-tplname">Popup '+(i+1)+' <span class="le-tplmeta">'+ps[i].pid+'</span></span>'
        +'<button class="le-tplbtn" data-pact="copyid" title="Payment method se link karne ke liye ID copy karo">Copy ID</button>'
        +'<button class="le-tplbtn" data-pact="tgl">Show/Hide</button>'
        +'<button class="le-tplbtn" data-pact="style" title="Style badlo (8 styles)">Style</button>'
        +'<button class="le-tplbtn del" data-pact="del">X</button>'
        +'</div>';
    }
    box.innerHTML=h;
  }
  function setAttrItem(targetSel, key, val){
    // pehle same target+key wala item update karo
    for(var i=0;i<LE_ADD.length;i++){
      var a=LE_ADD[i];
      if(a.attrs && a.target===targetSel && a.attrs[key]!==undefined){
        if(val===null){ delete a.attrs[key]; var any=false,k2; for(k2 in a.attrs){any=true;break;} if(!any) LE_ADD.splice(i,1); }
        else a.attrs[key]=val;
        return;
      }
    }
    if(val!==null){ var at={}; at[key]=val; LE_ADD.push({id:newId('leadd'), target:targetSel, attrs:at}); }
  }
  var LE_PAYCOD=true, LE_PAYCC=false;
  function ordOptsLbl(){
    var c=document.getElementById('leTglCod'), k=document.getElementById('leTglCc');
    if(c) c.textContent='COD: '+(LE_PAYCOD?'ON':'OFF');
    if(k) k.textContent='Card: '+(LE_PAYCC?'ON':'OFF');
    if(c) c.style.background=LE_PAYCOD?'rgba(34,197,94,.35)':'rgba(255,255,255,.08)';
    if(k) k.style.background=LE_PAYCC?'rgba(34,197,94,.35)':'rgba(255,255,255,.08)';
  }
  function ordOptsSave(){
    var fd=new FormData();
    fd.append('action','le_order_opts'); fd.append('slug',SLUG);
    fd.append('cod',LE_PAYCOD?'1':'0'); fd.append('cc',LE_PAYCC?'1':'0');
    fetch(ENGINE,{method:'POST',body:fd}).then(function(r){return r.json();}).then(function(d){
      if(!d||!d.success) alert((d&&d.message)||'Save fail');
    }).catch(function(){ alert('Network error'); });
  }
  document.getElementById('leTglCod').onclick=function(){ LE_PAYCOD=!LE_PAYCOD; ordOptsLbl(); ordOptsSave(); };
  document.getElementById('leTglCc').onclick=function(){ LE_PAYCC=!LE_PAYCC; ordOptsLbl(); ordOptsSave(); };
  document.getElementById('leAddBtn').onclick=function(){
    addp.classList.toggle('on'); refreshPopList();
    var oo=document.getElementById('leOrdOpts');
    if(oo) oo.style.display=(PAGE==='order')?'block':'none';
    ordOptsLbl();
  };
  addp.addEventListener('click', function(e){
    var t=e.target;
    var kind=t.getAttribute && t.getAttribute('data-add');
    if(kind){ mkAdd(kind); return; }
    var act=t.getAttribute && t.getAttribute('data-act');
    if(act){
      if(act==='link'){
        if(!LE_SEL) return alert('Pehle koi element select karo');
        var u=prompt('Link URL (https://... ya /page ya #id):', LE_SEL.getAttribute('data-le-href')||'https://');
        if(u===null) return;
        u=u.trim();
        if(u===''){ return; }
        if(!/^(https?:\/\/|\/|#)/i.test(u)) return alert('URL https:// ya / ya # se shuru ho');
        var sel=lePath(LE_SEL);
        var aroot=addedRoot(LE_SEL), aitem=aroot?findAddItem(aroot.getAttribute('data-le')):null;
        LE_SEL.setAttribute('data-le-href',u);
        if(aitem && aroot===LE_SEL){ aitem.html=cleanAddedHtml(aroot); }
        else setAttrItem(sel,'data-le-href',u);
        schedHist();
        alert('Link lag gaya - live page par is par click karne se '+u+' khulega');
      }
      if(act==='popuptrig'){
        if(!LE_SEL) return alert('Pehle woh element select karo jis par click se popup khulna hai');
        var ps=listPopups();
        if(!ps.length) return alert('Pehle "Popup" button se ek popup banao');
        var pid=ps[0].pid;
        if(ps.length>1){
          var msg='Kaunsa popup? Number likho:\n';
          for(var i=0;i<ps.length;i++) msg+=(i+1)+') Popup '+(i+1)+' ('+ps[i].pid+')\n';
          var n=parseInt(prompt(msg,'1'),10);
          if(isNaN(n)||n<1||n>ps.length) return;
          pid=ps[n-1].pid;
        }
        var sel2=lePath(LE_SEL);
        var aroot2=addedRoot(LE_SEL), aitem2=aroot2?findAddItem(aroot2.getAttribute('data-le')):null;
        LE_SEL.setAttribute('data-le-popup',pid);
        if(aitem2 && aroot2===LE_SEL){ aitem2.html=cleanAddedHtml(aroot2); }
        else setAttrItem(sel2,'data-le-popup',pid);
        schedHist();
        alert('Trigger lag gaya - live page par is par click se popup khulega');
      }
      if(act==='clearattr'){
        if(!LE_SEL) return alert('Pehle select karo');
        var sel3=lePath(LE_SEL);
        LE_SEL.removeAttribute('data-le-href'); LE_SEL.removeAttribute('data-le-popup');
        setAttrItem(sel3,'data-le-href',null); setAttrItem(sel3,'data-le-popup',null);
        var ar=addedRoot(LE_SEL), ai=ar?findAddItem(ar.getAttribute('data-le')):null;
        if(ai && ar===LE_SEL) ai.html=cleanAddedHtml(ar);
        schedHist();
        alert('Link/Popup trigger hat gaya');
      }
      if(act==='delsel'){ delAddedSelected(); }
      if(act==='nukeall'){
        if(!confirm('SAB added elements (boxes, buttons, images, popups, links) poore delete karun? Undo se wapas aa sakte hain.')) return;
        if(FD){ var na=FD.querySelectorAll('[data-le^="leadd_"]'); for(var ni=0;ni<na.length;ni++) na[ni].remove(); }
        LE_ADD=[];
        LE_SEL=null; clearHandles(); updLbl(); refreshPopList(); schedHist();
      }
      return;
    }
    var pact=t.getAttribute && t.getAttribute('data-pact');
    if(pact){
      var row=t; while(row && !row.getAttribute('data-pid')) row=row.parentElement;
      if(!row) return;
      var pid2=row.getAttribute('data-pid'), aid=row.getAttribute('data-aid');
      if(pact==='copyid'){
        var doCopy=function(txt){ try{ if(navigator.clipboard){ navigator.clipboard.writeText(txt); } else { var ta=document.createElement('textarea'); ta.value=txt; document.body.appendChild(ta); ta.select(); document.execCommand('copy'); ta.remove(); } }catch(e){} };
        doCopy(pid2);
        var ob=t.textContent; t.textContent='Copied!'; setTimeout(function(){ t.textContent=ob; },1200);
        alert('Popup ID copy ho gaya:\n\n'+pid2+'\n\nAb Payment Methods manager mein us method ke "Custom popup ID" field mein paste karo. Us method par click karne se ye popup khulega.');
        return;
      }
      if(pact==='tgl'){ var pel=FD?FD.getElementById(pid2):null; if(pel) showPopupInEditor(pel, !pel.classList.contains('on')); }
      if(pact==='style'){
        STYLE_POP_PID=pid2;
        stylep.classList.add('on');
        leSvgFetch(renderSwapGrid); if(SVG_LIB) renderSwapGrid();
        var pel2=FD?FD.getElementById(pid2):null;
        if(pel2 && false){
          var PSTY=['','ps-dark','ps-grad','ps-glass','ps-round','ps-border','ps-neon','ps-min','ps-top'];
          var cur=0;
          for(var si=1;si<PSTY.length;si++){ if(pel2.classList.contains(PSTY[si])){ cur=si; break; } }
          if(PSTY[cur]) pel2.classList.remove(PSTY[cur]);
          var nx=(cur+1)%PSTY.length;
          if(PSTY[nx]) pel2.classList.add(PSTY[nx]);
          if(!pel2.classList.contains('on')) showPopupInEditor(pel2,true);
          var it2=findAddItem(aid);
          if(it2) it2.html=cleanAddedHtml(pel2);
          schedHist();
          var names=['Classic','Dark','Gradient Head','Glass','Extra Round','Bold Border','Neon','Minimal','Top Sheet'];
          try{ tip.textContent='Style: '+names[nx]; tip.style.display='block'; tip.style.left='20px'; tip.style.top='20px'; setTimeout(function(){ if(!dragging) tip.style.display='none'; },1200); }catch(e){}
        }
      }
      if(pact==='del'){
        nukePopup(pid2);
        nukeAdded(aid);
        refreshPopList();
        schedHist();
      }
    }
  });
  function nukeAdded(id){
    // id ke SAB items + SAB DOM copies + us par target attrs items — poora safaya
    for(var i=LE_ADD.length-1;i>=0;i--){
      var a=LE_ADD[i];
      if(a.id===id){ LE_ADD.splice(i,1); continue; }
      if(a.attrs && a.target && a.target.indexOf('"'+id+'"')>=0){ LE_ADD.splice(i,1); continue; }
    }
    if(FD){ var ds=FD.querySelectorAll('[data-le="'+id+'"]'); for(var j=0;j<ds.length;j++) ds[j].remove(); }
  }
  function nukePopup(pid){
    // popup + uske SAB triggers (items html + attrs + live DOM attributes)
    for(var i=LE_ADD.length-1;i>=0;i--){
      var a=LE_ADD[i];
      if(a.attrs && a.attrs['data-le-popup']===pid){ LE_ADD.splice(i,1); continue; }
      if(a.html && a.html.indexOf('data-le-popup="'+pid+'"')>=0){
        a.html=a.html.replace(new RegExp('\\s*data-le-popup="'+pid+'"','g'),'');
      }
    }
    if(FD){
      var tr=FD.querySelectorAll('[data-le-popup="'+pid+'"]');
      for(var j=0;j<tr.length;j++) tr[j].removeAttribute('data-le-popup');
      var pe=FD.getElementById(pid); if(pe) pe.remove();
    }
  }
  function delAddedSelected(){
    if(!LE_SEL) return alert('Pehle koi ADDED element select karo');
    var ar=addedRoot(LE_SEL);
    if(!ar){ setRule(lePath(LE_SEL),'display','none'); LE_SEL=null; clearHandles(); updLbl(); return; }
    var id=ar.getAttribute('data-le');
    // popup root delete = uske triggers bhi cascade
    if(ar.classList && ar.classList.contains('gs-lepop') && ar.id) nukePopup(ar.id);
    nukeAdded(id);
    LE_SEL=null; clearHandles(); updLbl(); refreshPopList();
    schedHist();
  }
  /* ---------- PRODUCT PICKER (Add > Product + Cart) ---------- */
  var PRODUCTS=null;
  function leProdFetch(cb){
    if(PRODUCTS){ if(cb)cb(); return; }
    var fd=new FormData(); fd.append('action','le_products');
    fetch(ENGINE,{method:'POST',body:fd}).then(function(r){return r.json();}).then(function(d){
      if(d&&d.success){ PRODUCTS=d.products||[]; if(cb)cb(); }
      else alert((d&&d.message)||'Products load fail');
    }).catch(function(){ alert('Network error'); });
  }
  function prodCardHtml(p, id){
    var img=p.img?'<img src="'+escH(p.img)+'" alt="'+escH(p.title)+'">':'';
    return '<div class="gs-leprod" data-le="'+id+'">'+img
      +'<div class="gs-leprod-t">'+escH(p.title)+'</div>'
      +'<div class="gs-leprod-p">'+escH(p.price||'')+'</div>'
      +'<span class="gs-lebtn" data-le-href="'+escH(p.url)+'">Order Now</span></div>';
  }
  function renderProdPick(){
    var box=document.getElementById('leProdList');
    if(!box) return;
    if(!PRODUCTS || !PRODUCTS.length){ box.style.display='block'; box.innerHTML='<div class="le-note">Koi product nahi mila</div>'; return; }
    var h='<div class="le-sec">PRODUCT CHUNO (click = card insert)</div>';
    for(var i=0;i<PRODUCTS.length;i++){
      var p=PRODUCTS[i];
      h+='<div class="le-tplrow" draggable="true" data-prod="'+i+'" title="Click = insert, ya page par DRAG karke chhoro"><span class="le-tplname">'+escH(p.title)+' <span class="le-tplmeta">'+escH(p.price||'')+'</span></span><button class="le-tplbtn">Add</button></div>';
    }
    h+='<div class="le-agrid" style="margin-top:6px"><button class="le-abtn" id="leProdClose">Band karo</button></div>';
    box.style.display='block';
    box.innerHTML=h;
  }
  addp.addEventListener('click', function(e){
    var pc=e.target.id==='leProdClose';
    if(pc){ document.getElementById('leProdList').style.display='none'; return; }
    var row=e.target.closest ? e.target.closest('[data-prod]') : null;
    if(row){
      var p=PRODUCTS[parseInt(row.getAttribute('data-prod'),10)];
      if(!p) return;
      var id=newId('leadd');
      insertAdd(prodCardHtml(p,id), (PEND_PARENT!==null?PEND_PARENT:LE_SEL));
      PEND_PARENT=null;
      document.getElementById('leProdList').style.display='none';
      schedHist();
    }
  });
  /* ---------- SMOOTH DRAG FROM PANEL -> PAGE (ghost chip, 60fps) ---------- */
  var DRAG_KIND=null, dgGhost=null, dgStart=null, dgHov=null, dgRAF=0, dgX=0, dgY=0, LE_DROP_CY=null;
  function dgLabelFor(k){
    if(k.indexOf('prod:')===0){ var p=PRODUCTS&&PRODUCTS[parseInt(k.slice(5),10)]; return p?('🛒 '+p.title):'Product'; }
    if(k.indexOf('bst:')===0){ var b2=BTNSTYLES[parseInt(k.slice(4),10)]; return '🔘 '+(b2?b2[0]:'Button'); }
    if(k.indexOf('pst:')===0){ return '🪟 Popup Style'; }
    var m={box:'Box',heading:'Heading',para:'Paragraph',button:'Button',imgup:'Image',image:'Image',popup:'Popup',linkbtn:'Link Button',popbtn:'Popup Button',closebtn:'Close Button',product:'Product Card',grid1:'Grid 1 Col',grid2:'Grid 2 Col',grid3:'Grid 3 Col',grid4:'Grid 4 Col',grid5:'Grid 5 Col',grid6:'Grid 6 Col',grid7:'Grid 7 Col'};
    return m[k]||k;
  }
  var LEAF_TAGS={SPAN:1,B:1,I:1,EM:1,STRONG:1,IMG:1,SVG:1,PATH:1,BUTTON:1,A:1,LABEL:1,H1:1,H2:1,H3:1,H4:1,H5:1,H6:1,P:1,LI:1};
  function dgFrameTarget(){
    var fr=frame.getBoundingClientRect();
    if(dgX<fr.left||dgX>fr.right||dgY<fr.top||dgY>fr.bottom) return null;
    var t=null;
    try{ t=FD.elementFromPoint((dgX-fr.left)/Z, (dgY-fr.top)/Z); }catch(e){}
    if(!t) return null;
    if(t.tagName==='INPUT'||t.tagName==='TEXTAREA'||t.tagName==='SELECT') t=t.parentElement;
    // leaf/inline/text element par drop hua to uske block container tak upar jao (button andar text ke beech na ghuse)
    var guard=0;
    while(t && t.nodeType===1 && t!==FD.body && LEAF_TAGS[t.tagName] && guard<8){ t=t.parentElement; guard++; }
    if(!t || t===FD.documentElement) t=FD.body;
    // sticky/fixed container ke andar drop na ho - body par le jao
    try{
      var cur=t, g=0;
      while(cur && cur.nodeType===1 && cur!==FD.body && g<14){
        var pos=FW.getComputedStyle(cur).position;
        if(pos==='fixed'||pos==='sticky'){ t=FD.body; break; }
        cur=cur.parentElement; g++;
      }
    }catch(e){}
    return t;
  }
  // Button ko exact drop-point par absolute baithao (pinpoint accuracy)
  function dropButtonAt(bi, xy){
    var nid=newId('leadd');
    var bs=BTNSTYLES[bi] ? BTNSTYLES[bi][1] : {};
    // button ki style INLINE banao (guaranteed save + live) - rules ke bharose nahi
    // !important taake gs-lebtn base ka 'color:#fff !important' showroom color ko na dabaye
    var btnStyle=cssAddImportant(btnInlineStyle(bs));
    // wrapper = body-level absolute EXACT drop point par (pinpoint) - transform se center cursor par
    // left ko PERCENTAGE mein rakho (fixed px nahi) taake chhoti screen par button bikhre nahi
    var pw=(FD&&FD.documentElement?FD.documentElement.clientWidth:1000)||1000;
    var leftPct=Math.max(0,Math.min(100, (xy.x/pw)*100));
    var h='<div data-le="'+nid+'" style="position:absolute;left:'+leftPct.toFixed(2)+'%;top:'+Math.round(xy.y)+'px;transform:translate(-50%,-50%);z-index:50;max-width:92%">'
        +'<span class="gs-lebtn" style="'+btnStyle+'">Click Karo</span></div>';
    var item={id:nid, parent:'body', html:h};
    LE_ADD.push(item);
    var d=FD.createElement('div'); d.innerHTML=h;
    var first=d.firstElementChild;
    FD.body.appendChild(first);
    refreshPopList();
    // saaf HTML save karo (inline style already lagi hai - koi rule dependency nahi)
    item.html=cleanAddedHtml(first);
    // naye button ko select karo taake user aur edit kar sake
    var sp=first.querySelector('span');
    if(sp) selectEl(sp);
    schedHist();
  }
  // drop point ki iframe-content coords (scroll + zoom adjusted)
  function dgDropXY(){
    var fr=frame.getBoundingClientRect();
    var sx=FW.scrollX||FW.pageXOffset||0, sy=FW.scrollY||FW.pageYOffset||0;
    return { x:(dgX-fr.left)/Z + sx, y:(dgY-fr.top)/Z + sy };
  }
  function dgTick(){
    dgRAF=0;
    if(!dgGhost) return;
    dgGhost.style.transform='translate('+(dgX+12)+'px,'+(dgY+12)+'px)';
    var t=dgFrameTarget();
    if(dgHov && dgHov!==t){ try{dgHov.classList.remove('le-hov');}catch(e){} dgHov=null; }
    if(t && t!==FD.body && t.classList && dgHov!==t){ t.classList.add('le-hov'); dgHov=t; }
  }
  function dgArm(e){
    if(e.button!==0) return;
    var b=e.target.closest ? e.target.closest('[data-add],[data-prod],[data-bst],[data-pst]') : null;
    if(!b || (e.target.classList && e.target.classList.contains('le-tplbtn'))) return;
    var k=b.getAttribute('data-add')
        || (b.getAttribute('data-prod')!==null ? 'prod:'+b.getAttribute('data-prod') : null)
        || (b.getAttribute('data-bst')!==null ? 'bst:'+b.getAttribute('data-bst') : null)
        || (b.getAttribute('data-pst')!==null ? 'pst:'+b.getAttribute('data-pst') : null);
    if(k!==null){ LE_DROP_CY=null; dgStart={k:k, x:e.clientX, y:e.clientY}; }
  }
  /* ---------- STYLE SHOWROOM (buttons / popups / svg) ---------- */
  var BTNSTYLES=[
    ['Indigo Grad',{background:'linear-gradient(135deg,#667eea,#764ba2)',color:'#ffffff',border:'none','border-radius':'10px','box-shadow':'0 6px 18px rgba(102,126,234,.4)','font-family':'"Segoe UI", system-ui, -apple-system, sans-serif','letter-spacing':'0.3px'}],
    ['Sunset',{background:'linear-gradient(135deg,#ff9966,#ff5e62)',color:'#ffffff',border:'none','border-radius':'10px','box-shadow':'0 6px 18px rgba(255,94,98,.4)','font-family':'"Segoe UI", system-ui, -apple-system, sans-serif','letter-spacing':'0.3px'}],
    ['Emerald',{background:'linear-gradient(135deg,#11998e,#38ef7d)',color:'#ffffff',border:'none','border-radius':'10px','box-shadow':'0 6px 18px rgba(17,153,142,.4)','font-family':'"Segoe UI", system-ui, -apple-system, sans-serif','letter-spacing':'0.3px'}],
    ['Royal',{background:'linear-gradient(135deg,#8e2de2,#4a00e0)',color:'#ffffff',border:'none','border-radius':'10px','box-shadow':'0 6px 18px rgba(74,0,224,.4)','font-family':'Georgia, "Times New Roman", serif','letter-spacing':'0.5px'}],
    ['Ocean',{background:'linear-gradient(135deg,#36d1dc,#5b86e5)',color:'#ffffff',border:'none','border-radius':'10px','box-shadow':'0 6px 18px rgba(54,209,220,.4)','font-family':'"Segoe UI", system-ui, -apple-system, sans-serif','letter-spacing':'0.3px'}],
    ['Fire',{background:'linear-gradient(135deg,#ee0979,#ff6a00)',color:'#ffffff',border:'none','border-radius':'10px','box-shadow':'0 6px 18px rgba(238,9,121,.4)','font-family':'"Segoe UI", system-ui, -apple-system, sans-serif','letter-spacing':'0.3px'}],
    ['Gold',{background:'linear-gradient(135deg,#f7971e,#ffd200)',color:'#3a2c00',border:'none','border-radius':'10px','box-shadow':'0 6px 18px rgba(247,151,30,.45)','font-family':'Georgia, "Times New Roman", serif','letter-spacing':'0.5px'}],
    ['Midnight',{background:'linear-gradient(135deg,#0f0c29,#302b63)',color:'#ffffff',border:'none','border-radius':'10px','box-shadow':'0 8px 20px rgba(15,12,41,.5)','font-family':'Georgia, "Times New Roman", serif','letter-spacing':'0.5px'}],
    ['Rose',{background:'linear-gradient(135deg,#fc5c7d,#6a82fb)',color:'#ffffff',border:'none','border-radius':'10px','box-shadow':'0 6px 18px rgba(252,92,125,.4)','font-family':'"Segoe UI", system-ui, -apple-system, sans-serif','letter-spacing':'0.3px'}],
    ['Mint',{background:'linear-gradient(135deg,#00c9ff,#92fe9d)',color:'#04372a',border:'none','border-radius':'10px','box-shadow':'0 6px 18px rgba(0,201,255,.4)','font-family':'"Segoe UI", system-ui, -apple-system, sans-serif','letter-spacing':'0.3px'}],
    ['Solid Blue',{background:'#2563eb',color:'#ffffff',border:'none','border-radius':'9px','box-shadow':'0 5px 14px rgba(37,99,235,.4)','font-family':'"Segoe UI", system-ui, -apple-system, sans-serif','letter-spacing':'0.3px'}],
    ['Solid Green',{background:'#16a34a',color:'#ffffff',border:'none','border-radius':'9px','box-shadow':'0 5px 14px rgba(22,163,74,.4)','font-family':'"Segoe UI", system-ui, -apple-system, sans-serif','letter-spacing':'0.3px'}],
    ['Solid Red',{background:'#dc2626',color:'#ffffff',border:'none','border-radius':'9px','box-shadow':'0 5px 14px rgba(220,38,38,.4)','font-family':'"Segoe UI", system-ui, -apple-system, sans-serif','letter-spacing':'0.3px'}],
    ['Solid Black',{background:'#111827',color:'#ffffff',border:'none','border-radius':'9px','box-shadow':'0 5px 14px rgba(17,24,39,.45)','font-family':'"Segoe UI", system-ui, -apple-system, sans-serif','letter-spacing':'0.3px'}],
    ['Solid White',{background:'#ffffff',color:'#111827',border:'1px solid #e5e7f0','border-radius':'9px','box-shadow':'0 5px 14px rgba(30,30,60,.12)','font-family':'"Segoe UI", system-ui, -apple-system, sans-serif','letter-spacing':'0.3px'}],
    ['WhatsApp',{background:'#25d366',color:'#ffffff',border:'none','border-radius':'24px','box-shadow':'0 6px 16px rgba(37,211,102,.45)','font-family':'"Segoe UI", system-ui, -apple-system, sans-serif','letter-spacing':'0.3px'}],
    ['Amber',{background:'#f59e0b',color:'#3a2c00',border:'none','border-radius':'9px','box-shadow':'0 5px 14px rgba(245,158,11,.45)','font-family':'"Segoe UI", system-ui, -apple-system, sans-serif','letter-spacing':'0.3px'}],
    ['Purple',{background:'#7c3aed',color:'#ffffff',border:'none','border-radius':'9px','box-shadow':'0 5px 14px rgba(124,58,237,.45)','font-family':'"Segoe UI", system-ui, -apple-system, sans-serif','letter-spacing':'0.3px'}],
    ['Teal',{background:'#0d9488',color:'#ffffff',border:'none','border-radius':'9px','box-shadow':'0 5px 14px rgba(13,148,136,.45)','font-family':'"Segoe UI", system-ui, -apple-system, sans-serif','letter-spacing':'0.3px'}],
    ['Pink',{background:'#db2777',color:'#ffffff',border:'none','border-radius':'9px','box-shadow':'0 5px 14px rgba(219,39,119,.45)','font-family':'"Segoe UI", system-ui, -apple-system, sans-serif','letter-spacing':'0.3px'}],
    ['Outline Indigo',{background:'transparent',color:'#667eea',border:'2px solid #667eea','border-radius':'10px','box-shadow':'none','font-family':'"Segoe UI", system-ui, -apple-system, sans-serif','letter-spacing':'0.3px'}],
    ['Outline Dark',{background:'transparent',color:'#1f2937',border:'2px solid #1f2937','border-radius':'10px','box-shadow':'none','font-family':'"Segoe UI", system-ui, -apple-system, sans-serif','letter-spacing':'0.3px'}],
    ['Outline Red',{background:'transparent',color:'#dc2626',border:'2px solid #dc2626','border-radius':'10px','box-shadow':'none','font-family':'"Segoe UI", system-ui, -apple-system, sans-serif','letter-spacing':'0.3px'}],
    ['Outline White',{background:'transparent',color:'#ffffff',border:'2px solid #ffffff','border-radius':'10px','box-shadow':'none','font-family':'"Segoe UI", system-ui, -apple-system, sans-serif','letter-spacing':'0.3px'}],
    ['Ghost Soft',{background:'rgba(102,126,234,.12)',color:'#4c5bd4',border:'none','border-radius':'10px','box-shadow':'none','font-family':'"Segoe UI", system-ui, -apple-system, sans-serif','letter-spacing':'0.3px'}],
    ['Pill Grad',{background:'linear-gradient(135deg,#667eea,#764ba2)',color:'#ffffff',border:'none','border-radius':'999px','box-shadow':'0 6px 18px rgba(102,126,234,.4)','font-family':'"Trebuchet MS", "Segoe UI", sans-serif','letter-spacing':'0.3px'}],
    ['Pill Dark',{background:'#111827',color:'#ffffff',border:'none','border-radius':'999px','box-shadow':'0 6px 16px rgba(17,24,39,.4)','font-family':'"Trebuchet MS", "Segoe UI", sans-serif','letter-spacing':'0.3px'}],
    ['Pill Outline',{background:'transparent',color:'#667eea',border:'2px solid #667eea','border-radius':'999px','box-shadow':'none','font-family':'"Trebuchet MS", "Segoe UI", sans-serif','letter-spacing':'0.3px'}],
    ['Sharp Grad',{background:'linear-gradient(135deg,#667eea,#764ba2)',color:'#ffffff',border:'none','border-radius':'3px','box-shadow':'0 5px 14px rgba(102,126,234,.4)','font-family':'"Segoe UI", system-ui, -apple-system, sans-serif','letter-spacing':'0.3px'}],
    ['Neon Indigo',{background:'#12142a',color:'#a5b4fc',border:'1px solid #667eea','border-radius':'10px','box-shadow':'0 0 18px rgba(102,126,234,.75)','font-family':'"Courier New", monospace','letter-spacing':'1px'}],
    ['Neon Green',{background:'#07140d',color:'#6ee7a0',border:'1px solid #22c55e','border-radius':'10px','box-shadow':'0 0 18px rgba(34,197,94,.7)','font-family':'"Courier New", monospace','letter-spacing':'1px'}],
    ['Neon Pink',{background:'#1c0a14',color:'#f9a8d4',border:'1px solid #ec4899','border-radius':'10px','box-shadow':'0 0 18px rgba(236,72,153,.7)','font-family':'"Courier New", monospace','letter-spacing':'1px'}],
    ['3D Press',{background:'linear-gradient(180deg,#7c8cf0,#5866d8)',color:'#ffffff',border:'none','border-radius':'12px','box-shadow':'0 5px 0 #3f4bb8, 0 10px 18px rgba(63,75,184,.4)','font-family':'"Arial Black", "Helvetica Neue", sans-serif','letter-spacing':'0.5px'}],
    ['3D Green',{background:'linear-gradient(180deg,#34d073,#1fa855)',color:'#ffffff',border:'none','border-radius':'12px','box-shadow':'0 5px 0 #157a3c, 0 10px 18px rgba(21,122,60,.4)','font-family':'"Arial Black", "Helvetica Neue", sans-serif','letter-spacing':'0.5px'}],
    ['Glass',{background:'rgba(255,255,255,.22)',color:'#ffffff',border:'1px solid rgba(255,255,255,.45)','border-radius':'12px','box-shadow':'0 8px 24px rgba(20,20,50,.25)','font-family':'"Segoe UI", system-ui, -apple-system, sans-serif','letter-spacing':'0.3px'}],
    ['Luxury Gold',{background:'linear-gradient(135deg,#bf953f,#fcf6ba,#b38728)',color:'#3a2c00',border:'none','border-radius':'9px','box-shadow':'0 6px 18px rgba(179,135,40,.5)','text-transform':'uppercase','letter-spacing':'1px','font-family':'Georgia, "Times New Roman", serif','letter-spacing':'0.5px'}],
    ['Aqua Grad',{background:'linear-gradient(135deg,#13547a,#80d0c7)',color:'#ffffff',border:'none','border-radius':'10px','box-shadow':'0 6px 18px rgba(19,84,122,.4)','font-family':'"Segoe UI", system-ui, -apple-system, sans-serif','letter-spacing':'0.3px'}],
    ['Peach',{background:'linear-gradient(135deg,#ffecd2,#fcb69f)',color:'#7a3b1d',border:'none','border-radius':'10px','box-shadow':'0 6px 16px rgba(252,182,159,.5)','font-family':'"Segoe UI", system-ui, -apple-system, sans-serif','letter-spacing':'0.3px'}],
    ['Grape',{background:'linear-gradient(135deg,#a044ff,#6a3093)',color:'#ffffff',border:'none','border-radius':'10px','box-shadow':'0 6px 18px rgba(106,48,147,.45)','font-family':'"Segoe UI", system-ui, -apple-system, sans-serif','letter-spacing':'0.3px'}],
    ['Lime',{background:'linear-gradient(135deg,#a8e063,#56ab2f)',color:'#183c04',border:'none','border-radius':'10px','box-shadow':'0 6px 16px rgba(86,171,47,.4)','font-family':'"Segoe UI", system-ui, -apple-system, sans-serif','letter-spacing':'0.3px'}],
    ['Crimson',{background:'linear-gradient(135deg,#ed213a,#93291e)',color:'#ffffff',border:'none','border-radius':'10px','box-shadow':'0 6px 18px rgba(147,41,30,.45)','font-family':'"Segoe UI", system-ui, -apple-system, sans-serif','letter-spacing':'0.3px'}],
    ['Sky',{background:'linear-gradient(135deg,#2980b9,#6dd5fa)',color:'#ffffff',border:'none','border-radius':'10px','box-shadow':'0 6px 18px rgba(41,128,185,.4)','font-family':'"Segoe UI", system-ui, -apple-system, sans-serif','letter-spacing':'0.3px'}],
    ['Steel',{background:'linear-gradient(135deg,#485563,#29323c)',color:'#ffffff',border:'none','border-radius':'10px','box-shadow':'0 6px 18px rgba(41,50,60,.45)','font-family':'"Segoe UI", system-ui, -apple-system, sans-serif','letter-spacing':'0.3px'}],
    ['Coral Pop',{background:'#ff6b6b',color:'#ffffff',border:'none','border-radius':'12px','box-shadow':'0 5px 14px rgba(255,107,107,.45)','font-family':'"Segoe UI", system-ui, -apple-system, sans-serif','letter-spacing':'0.3px'}],
    ['Indigo Solid',{background:'#4f46e5',color:'#ffffff',border:'none','border-radius':'10px','box-shadow':'0 5px 14px rgba(79,70,229,.45)','font-family':'"Segoe UI", system-ui, -apple-system, sans-serif','letter-spacing':'0.3px'}],
    ['Slate Pill',{background:'#334155',color:'#ffffff',border:'none','border-radius':'999px','box-shadow':'0 5px 14px rgba(51,65,85,.4)','font-family':'"Trebuchet MS", "Segoe UI", sans-serif','letter-spacing':'0.3px'}],
    ['Neon Blue',{background:'#0a1428',color:'#7dd3fc',border:'1px solid #0ea5e9','border-radius':'10px','box-shadow':'0 0 18px rgba(14,165,233,.7)','font-family':'"Courier New", monospace','letter-spacing':'1px'}],
    ['3D Red',{background:'linear-gradient(180deg,#f87171,#dc2626)',color:'#ffffff',border:'none','border-radius':'12px','box-shadow':'0 5px 0 #991b1b, 0 10px 18px rgba(153,27,27,.4)','font-family':'"Arial Black", "Helvetica Neue", sans-serif','letter-spacing':'0.5px'}],
    ['Emerald Solid',{background:'#059669',color:'#ffffff',border:'none','border-radius':'10px','box-shadow':'0 5px 14px rgba(5,150,105,.45)','font-family':'"Segoe UI", system-ui, -apple-system, sans-serif','letter-spacing':'0.3px'}],
    ['Outline Green',{background:'transparent',color:'#16a34a',border:'2px solid #16a34a','border-radius':'10px','box-shadow':'none','font-family':'"Segoe UI", system-ui, -apple-system, sans-serif','letter-spacing':'0.3px'}],
    ['Outline Amber',{background:'transparent',color:'#d97706',border:'2px solid #d97706','border-radius':'10px','box-shadow':'none','font-family':'"Segoe UI", system-ui, -apple-system, sans-serif','letter-spacing':'0.3px'}],
    ['Sunset Pill',{background:'linear-gradient(135deg,#ff9966,#ff5e62)',color:'#ffffff',border:'none','border-radius':'999px','box-shadow':'0 6px 18px rgba(255,94,98,.4)','font-family':'"Trebuchet MS", "Segoe UI", sans-serif','letter-spacing':'0.3px'}],
    ['Aurora Move',{background:'linear-gradient(270deg,#667eea,#f472b6,#34d399,#667eea)','background-size':'200% 200%',animation:'leGradientMove',color:'#ffffff',border:'none','border-radius':'12px','box-shadow':'0 8px 24px rgba(102,126,234,.45)','font-family':'"Segoe UI", system-ui, -apple-system, sans-serif','letter-spacing':'0.3px'}],
    ['Rainbow Flow',{background:'linear-gradient(90deg,#ff0080,#ff8c00,#ffd200,#22c55e,#00cfff,#8a2be2)','background-size':'200% 200%',animation:'leGradientMove',color:'#ffffff',border:'none','border-radius':'999px','box-shadow':'0 8px 22px rgba(138,43,226,.4)','font-family':'"Segoe UI", system-ui, -apple-system, sans-serif','letter-spacing':'0.3px'}],
    ['Lava Move',{background:'linear-gradient(270deg,#ff512f,#dd2476,#ff512f)','background-size':'200% 200%',animation:'leGradientMove',color:'#ffffff',border:'none','border-radius':'12px','box-shadow':'0 8px 24px rgba(221,36,118,.45)','font-family':'"Segoe UI", system-ui, -apple-system, sans-serif','letter-spacing':'0.3px'}],
    ['Glow Pulse',{background:'#4f46e5',color:'#ffffff',border:'none','border-radius':'12px',animation:'lePulse','box-shadow':'0 0 24px rgba(79,70,229,.8)','font-family':'"Segoe UI", system-ui, -apple-system, sans-serif','letter-spacing':'0.3px'}],
    ['Neon Beat',{background:'#0b1020',color:'#a5f3fc',border:'1px solid #22d3ee','border-radius':'12px',animation:'leGlow','box-shadow':'0 0 18px rgba(34,211,238,.8)','font-family':'"Courier New", monospace','letter-spacing':'1px'}],
    ['Heart CTA',{background:'linear-gradient(135deg,#f43f5e,#e11d48)',color:'#ffffff',border:'none','border-radius':'999px',animation:'leHeartbeat','box-shadow':'0 8px 22px rgba(225,29,72,.5)','font-family':'"Segoe UI", system-ui, -apple-system, sans-serif','letter-spacing':'0.3px'}],
    ['Glass Dark',{background:'rgba(15,18,30,.55)',color:'#ffffff',border:'1px solid rgba(255,255,255,.25)','border-radius':'12px','box-shadow':'0 8px 24px rgba(0,0,0,.35)','font-family':'"Segoe UI", system-ui, -apple-system, sans-serif','letter-spacing':'0.3px'}],
    ['Frost',{background:'rgba(255,255,255,.65)',color:'#1e293b',border:'1px solid rgba(255,255,255,.8)','border-radius':'12px','box-shadow':'0 8px 24px rgba(30,41,59,.18)','font-family':'"Segoe UI", system-ui, -apple-system, sans-serif','letter-spacing':'0.3px'}],
    ['Grad Text',{background:'linear-gradient(135deg,#667eea,#f472b6)','-webkit-background-clip':'text','background-clip':'text',color:'transparent',border:'2px solid #667eea','border-radius':'10px','box-shadow':'none','font-family':'"Segoe UI", system-ui, -apple-system, sans-serif','letter-spacing':'0.3px'}],
    ['Gold Text',{background:'linear-gradient(135deg,#bf953f,#fcf6ba,#b38728)','-webkit-background-clip':'text','background-clip':'text',color:'transparent',border:'2px solid #bf953f','border-radius':'10px','box-shadow':'none','font-family':'Georgia, "Times New Roman", serif','letter-spacing':'0.5px'}],
    ['Brutal Yellow',{background:'#fde047',color:'#111827',border:'3px solid #111827','border-radius':'6px','box-shadow':'5px 5px 0 #111827','font-family':'"Arial Black", "Helvetica Neue", sans-serif','letter-spacing':'0.5px'}],
    ['Brutal Pink',{background:'#f9a8d4',color:'#111827',border:'3px solid #111827','border-radius':'6px','box-shadow':'6px 6px 0 #111827','font-family':'"Arial Black", "Helvetica Neue", sans-serif','letter-spacing':'0.5px'}],
    ['Brutal White',{background:'#ffffff',color:'#111827',border:'3px solid #111827','border-radius':'6px','box-shadow':'5px 5px 0 #111827','font-family':'"Arial Black", "Helvetica Neue", sans-serif','letter-spacing':'0.5px'}],
    ['Retro Arcade',{background:'#111827',color:'#fde047',border:'2px dashed #fde047','border-radius':'0px','letter-spacing':'2px','text-transform':'uppercase','box-shadow':'none','font-family':'"Courier New", monospace','letter-spacing':'1px'}],
    ['Cyber Punk',{background:'#fcee09',color:'#111111',border:'none','border-radius':'2px','letter-spacing':'1px','text-transform':'uppercase','box-shadow':'4px 4px 0 #00f0ff','font-family':'"Courier New", monospace','letter-spacing':'1px'}],
    ['3D Purple',{background:'linear-gradient(180deg,#a78bfa,#7c3aed)',color:'#ffffff',border:'none','border-radius':'14px','box-shadow':'0 6px 0 #5b21b6, 0 12px 20px rgba(91,33,182,.45)','font-family':'"Arial Black", "Helvetica Neue", sans-serif','letter-spacing':'0.5px'}],
    ['3D Gold',{background:'linear-gradient(180deg,#fcd34d,#f59e0b)',color:'#3a2c00',border:'none','border-radius':'14px','box-shadow':'0 5px 0 #b45309, 0 10px 18px rgba(180,83,9,.4)','font-family':'Georgia, "Times New Roman", serif','letter-spacing':'0.5px'}],
    ['3D Black',{background:'linear-gradient(180deg,#374151,#111827)',color:'#ffffff',border:'none','border-radius':'14px','box-shadow':'0 5px 0 #000000, 0 10px 18px rgba(0,0,0,.5)','font-family':'"Arial Black", "Helvetica Neue", sans-serif','letter-spacing':'0.5px'}],
    ['Clay Soft',{background:'#e0e7ff',color:'#4338ca',border:'none','border-radius':'18px','box-shadow':'inset 0 -4px 8px rgba(67,56,202,.25), 0 8px 20px rgba(67,56,202,.25)','font-family':'"Segoe UI", system-ui, -apple-system, sans-serif','letter-spacing':'0.3px'}],
    ['Clay Mint',{background:'#d1fae5',color:'#065f46',border:'none','border-radius':'18px','box-shadow':'inset 0 -4px 8px rgba(6,95,70,.22), 0 8px 20px rgba(6,95,70,.22)','font-family':'"Segoe UI", system-ui, -apple-system, sans-serif','letter-spacing':'0.3px'}],
    ['Neu Light',{background:'#eef2f7',color:'#334155',border:'none','border-radius':'14px','box-shadow':'6px 6px 12px rgba(163,177,198,.6), -6px -6px 12px rgba(255,255,255,.9)','font-family':'"Segoe UI", system-ui, -apple-system, sans-serif','letter-spacing':'0.3px'}],
    ['Neu Dark',{background:'#1f2937',color:'#e5e7eb',border:'none','border-radius':'14px','box-shadow':'6px 6px 12px rgba(0,0,0,.55), -6px -6px 12px rgba(55,65,81,.6)','font-family':'"Segoe UI", system-ui, -apple-system, sans-serif','letter-spacing':'0.3px'}],
    ['Neon Purple',{background:'#150a24',color:'#d8b4fe',border:'1px solid #a855f7','border-radius':'10px','box-shadow':'0 0 20px rgba(168,85,247,.8)','font-family':'"Courier New", monospace','letter-spacing':'1px'}],
    ['Neon Orange',{background:'#1c1006',color:'#fdba74',border:'1px solid #f97316','border-radius':'10px','box-shadow':'0 0 20px rgba(249,115,22,.8)','font-family':'"Courier New", monospace','letter-spacing':'1px'}],
    ['Neon Cyan',{background:'#041418',color:'#67e8f9',border:'1px solid #06b6d4','border-radius':'10px','box-shadow':'0 0 20px rgba(6,182,212,.8)','font-family':'"Courier New", monospace','letter-spacing':'1px'}],
    ['Neon White',{background:'#0b0f1a',color:'#ffffff',border:'1px solid #e2e8f0','border-radius':'10px','box-shadow':'0 0 18px rgba(255,255,255,.65)','text-shadow':'0 0 10px rgba(255,255,255,.9)','font-family':'"Courier New", monospace','letter-spacing':'1px'}],
    ['Ring Indigo',{background:'#4f46e5',color:'#ffffff',border:'none','border-radius':'12px','box-shadow':'0 0 0 3px rgba(255,255,255,1), 0 0 0 6px #4f46e5','font-family':'"Segoe UI", system-ui, -apple-system, sans-serif','letter-spacing':'0.3px'}],
    ['Double Line',{background:'#ffffff',color:'#111827',border:'4px double #111827','border-radius':'10px','box-shadow':'none','font-family':'"Segoe UI", system-ui, -apple-system, sans-serif','letter-spacing':'0.3px'}],
    ['Dashed Fun',{background:'#fff7ed',color:'#c2410c',border:'2px dashed #fb923c','border-radius':'12px','box-shadow':'none','font-family':'"Segoe UI", system-ui, -apple-system, sans-serif','letter-spacing':'0.3px'}],
    ['Rose Gold',{background:'linear-gradient(135deg,#b76e79,#eacdc2,#b76e79)',color:'#4a1d24',border:'none','border-radius':'9px','text-transform':'uppercase','letter-spacing':'1px','box-shadow':'0 6px 18px rgba(183,110,121,.5)','font-family':'Georgia, "Times New Roman", serif','letter-spacing':'0.5px'}],
    ['Platinum',{background:'linear-gradient(135deg,#e5e7eb,#f8fafc,#cbd5e1)',color:'#1f2937',border:'1px solid #cbd5e1','border-radius':'9px','box-shadow':'0 6px 16px rgba(148,163,184,.45)','font-family':'Georgia, "Times New Roman", serif','letter-spacing':'0.5px'}],
    ['Emerald Lux',{background:'linear-gradient(135deg,#064e3b,#10b981,#064e3b)',color:'#d1fae5',border:'none','border-radius':'9px','text-transform':'uppercase','letter-spacing':'1px','box-shadow':'0 6px 18px rgba(16,185,129,.4)','font-family':'Georgia, "Times New Roman", serif','letter-spacing':'0.5px'}],
    ['Split Duo',{background:'linear-gradient(90deg,#667eea 50%,#764ba2 50%)',color:'#ffffff',border:'none','border-radius':'10px','box-shadow':'0 6px 18px rgba(118,75,162,.4)','font-family':'"Segoe UI", system-ui, -apple-system, sans-serif','letter-spacing':'0.3px'}],
    ['Half Fire',{background:'linear-gradient(90deg,#f97316 50%,#ef4444 50%)',color:'#ffffff',border:'none','border-radius':'10px','box-shadow':'0 6px 18px rgba(239,68,68,.4)','font-family':'"Segoe UI", system-ui, -apple-system, sans-serif','letter-spacing':'0.3px'}],
    ['Candy',{background:'linear-gradient(135deg,#f9a8d4,#c4b5fd)',color:'#6b21a8',border:'none','border-radius':'999px','box-shadow':'0 8px 20px rgba(196,181,253,.6)','font-family':'"Trebuchet MS", "Segoe UI", sans-serif','letter-spacing':'0.3px'}],
    ['Bubblegum',{background:'#fbcfe8',color:'#be185d',border:'2px solid #f9a8d4','border-radius':'999px','box-shadow':'none','font-family':'"Trebuchet MS", "Segoe UI", sans-serif','letter-spacing':'0.3px'}],
    ['Pastel Sky',{background:'linear-gradient(135deg,#bae6fd,#ddd6fe)',color:'#1e40af',border:'none','border-radius':'999px','box-shadow':'0 6px 16px rgba(186,230,253,.7)','font-family':'"Trebuchet MS", "Segoe UI", sans-serif','letter-spacing':'0.3px'}],
    ['Carbon',{background:'#0b0f19',color:'#e2e8f0',border:'1px solid #263042','border-radius':'10px','box-shadow':'0 10px 24px rgba(0,0,0,.5)','font-family':'"Courier New", monospace','letter-spacing':'1px'}],
    ['Obsidian',{background:'linear-gradient(135deg,#000000,#1e1b4b)',color:'#c7d2fe',border:'none','border-radius':'10px','box-shadow':'0 10px 26px rgba(30,27,75,.6)','font-family':'Georgia, "Times New Roman", serif','letter-spacing':'0.5px'}],
    ['Matrix',{background:'#030f03',color:'#22c55e',border:'1px solid #16a34a','border-radius':'6px','letter-spacing':'2px','text-shadow':'0 0 8px rgba(34,197,94,.9)','box-shadow':'0 0 16px rgba(34,197,94,.5)','font-family':'"Courier New", monospace','letter-spacing':'1px'}],
    ['Northern Lights',{background:'linear-gradient(135deg,#43cea2,#185a9d)',color:'#ffffff',border:'none','border-radius':'10px','box-shadow':'0 6px 18px rgba(24,90,157,.45)','font-family':'"Segoe UI", system-ui, -apple-system, sans-serif','letter-spacing':'0.3px'}],
    ['Flamingo',{background:'linear-gradient(135deg,#f83600,#f9d423)',color:'#ffffff',border:'none','border-radius':'999px','box-shadow':'0 6px 18px rgba(248,54,0,.45)','font-family':'"Segoe UI", system-ui, -apple-system, sans-serif','letter-spacing':'0.3px'}],
    ['Deep Space',{'background-color':'#0f172a','background-image':'radial-gradient(circle at 30% 20%,#3b0764,#0f172a 70%)',color:'#e9d5ff',border:'1px solid #7c3aed','border-radius':'12px','box-shadow':'0 0 22px rgba(124,58,237,.55)','font-family':'"Segoe UI", system-ui, -apple-system, sans-serif','letter-spacing':'0.3px'}],
    ['Sunrise Radial',{'background-color':'#f97316','background-image':'radial-gradient(circle at 50% 120%,#fde68a,#f97316 60%,#b91c1c)',color:'#ffffff',border:'none','border-radius':'12px','box-shadow':'0 8px 22px rgba(185,28,28,.45)','font-family':'"Segoe UI", system-ui, -apple-system, sans-serif','letter-spacing':'0.3px'}],
    ['Ocean Radial',{'background-color':'#0369a1','background-image':'radial-gradient(circle at 20% 20%,#67e8f9,#0369a1 70%)',color:'#ffffff',border:'none','border-radius':'12px','box-shadow':'0 8px 22px rgba(3,105,161,.5)','font-family':'"Segoe UI", system-ui, -apple-system, sans-serif','letter-spacing':'0.3px'}],
    ['Berry Smoothie',{background:'linear-gradient(135deg,#ac32e4,#7918f2,#4801ff)',color:'#ffffff',border:'none','border-radius':'12px','box-shadow':'0 8px 22px rgba(72,1,255,.45)','font-family':'"Segoe UI", system-ui, -apple-system, sans-serif','letter-spacing':'0.3px'}],
    ['Miami',{background:'linear-gradient(135deg,#00f5a0,#00d9f5)',color:'#063a37',border:'none','border-radius':'12px','box-shadow':'0 8px 22px rgba(0,217,245,.45)','font-family':'"Segoe UI", system-ui, -apple-system, sans-serif','letter-spacing':'0.3px'}],
    ['Holo Chrome',{background:'linear-gradient(115deg,#c4b5fd,#a5f3fc,#fbcfe8,#fde68a,#c4b5fd)','background-size':'200% 200%',animation:'leGradientMove',color:'#312e81',border:'1px solid rgba(255,255,255,.7)','border-radius':'12px','box-shadow':'0 8px 24px rgba(196,181,253,.55)','font-family':'"Segoe UI", system-ui, -apple-system, sans-serif','letter-spacing':'0.3px'}],
    ['Jelly Indigo',{background:'linear-gradient(135deg,#667eea,#764ba2)',color:'#fff',border:'none','border-radius':'12px',animation:'le2Jelly','box-shadow':'0 8px 20px rgba(102,126,234,.45)','font-family':'"Trebuchet MS", "Segoe UI", sans-serif','letter-spacing':'0.3px'}],
    ['Jelly Pink',{background:'linear-gradient(135deg,#ec4899,#db2777)',color:'#fff',border:'none','border-radius':'999px',animation:'le2Jelly','box-shadow':'0 8px 20px rgba(219,39,119,.45)','font-family':'"Trebuchet MS", "Segoe UI", sans-serif','letter-spacing':'0.3px'}],
    ['Rubber Green',{background:'linear-gradient(135deg,#11998e,#38ef7d)',color:'#fff',border:'none','border-radius':'12px',animation:'le2Rubber','box-shadow':'0 8px 20px rgba(17,153,142,.45)','font-family':'"Trebuchet MS", "Segoe UI", sans-serif','letter-spacing':'0.3px'}],
    ['Rubber Fire',{background:'linear-gradient(135deg,#ee0979,#ff6a00)',color:'#fff',border:'none','border-radius':'12px',animation:'le2Rubber','box-shadow':'0 8px 20px rgba(238,9,121,.45)','font-family':'"Trebuchet MS", "Segoe UI", sans-serif','letter-spacing':'0.3px'}],
    ['Bounce Sky',{background:'linear-gradient(135deg,#2980b9,#6dd5fa)',color:'#fff',border:'none','border-radius':'999px',animation:'le2Pop3d','box-shadow':'0 8px 20px rgba(41,128,185,.45)','font-family':'"Trebuchet MS", "Segoe UI", sans-serif','letter-spacing':'0.3px'}],
    ['Tada Gold',{background:'linear-gradient(135deg,#f7971e,#ffd200)',color:'#3a2c00',border:'none','border-radius':'10px',animation:'le2Tada','box-shadow':'0 8px 20px rgba(247,151,30,.5)','font-family':'Georgia, "Times New Roman", serif','letter-spacing':'0.5px'}],
    ['Tada Royal',{background:'linear-gradient(135deg,#8e2de2,#4a00e0)',color:'#fff',border:'none','border-radius':'10px',animation:'le2Tada','box-shadow':'0 8px 20px rgba(74,0,224,.45)','font-family':'Georgia, "Times New Roman", serif','letter-spacing':'0.5px'}],
    ['Wiggle Coral',{background:'#ff6b6b',color:'#fff',border:'none','border-radius':'12px',animation:'le2Wiggle','box-shadow':'0 6px 16px rgba(255,107,107,.5)','font-family':'"Trebuchet MS", "Segoe UI", sans-serif','letter-spacing':'0.3px'}],
    ['Wiggle Teal',{background:'#0d9488',color:'#fff',border:'none','border-radius':'12px',animation:'le2Wiggle','box-shadow':'0 6px 16px rgba(13,148,136,.5)','font-family':'"Trebuchet MS", "Segoe UI", sans-serif','letter-spacing':'0.3px'}],
    ['Buzz Red',{background:'linear-gradient(135deg,#ed213a,#93291e)',color:'#fff',border:'none','border-radius':'10px',animation:'le2Buzz','box-shadow':'0 6px 16px rgba(147,41,30,.5)','font-family':'"Segoe UI", system-ui, -apple-system, sans-serif','letter-spacing':'0.3px'}],
    ['Buzz Amber',{background:'#f59e0b',color:'#3a2c00',border:'none','border-radius':'10px',animation:'le2Buzz','box-shadow':'0 6px 16px rgba(245,158,11,.5)','font-family':'"Segoe UI", system-ui, -apple-system, sans-serif','letter-spacing':'0.3px'}],
    ['Sheen Dark',{background:'linear-gradient(100deg,#111827 40%,#374151 50%,#111827 60%)','background-size':'200% 200%',color:'#fff',border:'none','border-radius':'10px',animation:'le2Sheen','box-shadow':'0 6px 16px rgba(0,0,0,.4)','font-family':'"Segoe UI", system-ui, -apple-system, sans-serif','letter-spacing':'0.3px'}],
    ['Sheen Gold',{background:'linear-gradient(100deg,#b38728 40%,#fcf6ba 50%,#b38728 60%)','background-size':'200% 200%',color:'#3a2c00',border:'none','border-radius':'10px',animation:'le2Sheen','box-shadow':'0 6px 16px rgba(179,135,40,.5)','font-family':'Georgia, "Times New Roman", serif','letter-spacing':'0.5px'}],
    ['Sheen Indigo',{background:'linear-gradient(100deg,#4f46e5 40%,#a5b4fc 50%,#4f46e5 60%)','background-size':'200% 200%',color:'#fff',border:'none','border-radius':'10px',animation:'le2Sheen','box-shadow':'0 6px 16px rgba(79,70,229,.45)','font-family':'"Segoe UI", system-ui, -apple-system, sans-serif','letter-spacing':'0.3px'}],
    ['Sheen Emerald',{background:'linear-gradient(100deg,#065f46 40%,#6ee7b7 50%,#065f46 60%)','background-size':'200% 200%',color:'#fff',border:'none','border-radius':'10px',animation:'le2Sheen','box-shadow':'0 6px 16px rgba(6,95,70,.5)','font-family':'"Segoe UI", system-ui, -apple-system, sans-serif','letter-spacing':'0.3px'}],
    ['Sheen Ruby',{background:'linear-gradient(100deg,#9f1239 40%,#fb7185 50%,#9f1239 60%)','background-size':'200% 200%',color:'#fff',border:'none','border-radius':'10px',animation:'le2Sheen','box-shadow':'0 6px 16px rgba(159,18,57,.5)','font-family':'"Segoe UI", system-ui, -apple-system, sans-serif','letter-spacing':'0.3px'}],
    ['Neon Pulse Cyan',{background:'#04141a','--g':'rgba(34,211,238,.9)',color:'#a5f3fc',border:'1px solid #22d3ee','border-radius':'10px',animation:'le2Neon','font-family':'"Courier New", monospace','letter-spacing':'1px'}],
    ['Neon Pulse Pink',{background:'#1c0a14','--g':'rgba(236,72,153,.9)',color:'#f9a8d4',border:'1px solid #ec4899','border-radius':'10px',animation:'le2Neon','font-family':'"Courier New", monospace','letter-spacing':'1px'}],
    ['Neon Pulse Green',{background:'#07140d','--g':'rgba(34,197,94,.9)',color:'#86efac',border:'1px solid #22c55e','border-radius':'10px',animation:'le2Neon','font-family':'"Courier New", monospace','letter-spacing':'1px'}],
    ['Neon Pulse Purple',{background:'#150a24','--g':'rgba(168,85,247,.9)',color:'#d8b4fe',border:'1px solid #a855f7','border-radius':'10px',animation:'le2Neon','font-family':'"Courier New", monospace','letter-spacing':'1px'}],
    ['Neon Pulse Blue',{background:'#0a1428','--g':'rgba(14,165,233,.9)',color:'#7dd3fc',border:'1px solid #0ea5e9','border-radius':'10px',animation:'le2Neon','font-family':'"Courier New", monospace','letter-spacing':'1px'}],
    ['Neon Pulse Orange',{background:'#1c1006','--g':'rgba(249,115,22,.9)',color:'#fdba74',border:'1px solid #f97316','border-radius':'10px',animation:'le2Neon','font-family':'"Courier New", monospace','letter-spacing':'1px'}],
    ['Ripple Indigo',{background:'#4f46e5','--g':'rgba(79,70,229,.6)',color:'#fff',border:'none','border-radius':'999px',animation:'le2Ripple','font-family':'"Segoe UI", system-ui, -apple-system, sans-serif','letter-spacing':'0.3px'}],
    ['Ripple Green',{background:'#16a34a','--g':'rgba(22,163,74,.6)',color:'#fff',border:'none','border-radius':'999px',animation:'le2Ripple','font-family':'"Segoe UI", system-ui, -apple-system, sans-serif','letter-spacing':'0.3px'}],
    ['Ripple Rose',{background:'#e11d48','--g':'rgba(225,29,72,.6)',color:'#fff',border:'none','border-radius':'999px',animation:'le2Ripple','font-family':'"Segoe UI", system-ui, -apple-system, sans-serif','letter-spacing':'0.3px'}],
    ['Ripple Sky',{background:'#0ea5e9','--g':'rgba(14,165,233,.6)',color:'#fff',border:'none','border-radius':'999px',animation:'le2Ripple','font-family':'"Segoe UI", system-ui, -apple-system, sans-serif','letter-spacing':'0.3px'}],
    ['Flow Ocean',{background:'linear-gradient(270deg,#13547a,#80d0c7,#13547a)','background-size':'200% 200%',animation:'leGradientMove',color:'#fff',border:'none','border-radius':'12px','box-shadow':'0 8px 22px rgba(19,84,122,.45)','font-family':'"Segoe UI", system-ui, -apple-system, sans-serif','letter-spacing':'0.3px'}],
    ['Flow Sunset',{background:'linear-gradient(270deg,#ff512f,#f09819,#ff512f)','background-size':'200% 200%',animation:'leGradientMove',color:'#fff',border:'none','border-radius':'12px','box-shadow':'0 8px 22px rgba(240,152,25,.45)','font-family':'"Segoe UI", system-ui, -apple-system, sans-serif','letter-spacing':'0.3px'}],
    ['Flow Grape',{background:'linear-gradient(270deg,#a044ff,#6a3093,#a044ff)','background-size':'200% 200%',animation:'leGradientMove',color:'#fff',border:'none','border-radius':'12px','box-shadow':'0 8px 22px rgba(106,48,147,.45)','font-family':'"Segoe UI", system-ui, -apple-system, sans-serif','letter-spacing':'0.3px'}],
    ['Flow Miami',{background:'linear-gradient(270deg,#00f5a0,#00d9f5,#00f5a0)','background-size':'200% 200%',animation:'leGradientMove',color:'#063a37',border:'none','border-radius':'12px','box-shadow':'0 8px 22px rgba(0,217,245,.45)','font-family':'"Segoe UI", system-ui, -apple-system, sans-serif','letter-spacing':'0.3px'}],
    ['Flow Berry',{background:'linear-gradient(270deg,#ac32e4,#4801ff,#ac32e4)','background-size':'200% 200%',animation:'leGradientMove',color:'#fff',border:'none','border-radius':'12px','box-shadow':'0 8px 22px rgba(72,1,255,.45)','font-family':'"Segoe UI", system-ui, -apple-system, sans-serif','letter-spacing':'0.3px'}],
    ['Hue Shift',{background:'linear-gradient(135deg,#ff0080,#7928ca)',color:'#fff',border:'none','border-radius':'12px',animation:'le2Hue','box-shadow':'0 8px 22px rgba(121,40,202,.45)','font-family':'"Segoe UI", system-ui, -apple-system, sans-serif','letter-spacing':'0.3px'}],
    ['Hue Neon',{background:'linear-gradient(135deg,#00c9ff,#92fe9d)',color:'#04372a',border:'none','border-radius':'12px',animation:'le2Hue','box-shadow':'0 8px 22px rgba(0,201,255,.45)','font-family':'"Courier New", monospace','letter-spacing':'1px'}],
    ['Hue Fire',{background:'linear-gradient(135deg,#f83600,#f9d423)',color:'#fff',border:'none','border-radius':'999px',animation:'le2Hue','box-shadow':'0 8px 22px rgba(248,54,0,.45)','font-family':'"Segoe UI", system-ui, -apple-system, sans-serif','letter-spacing':'0.3px'}],
    ['Border Glow Dark',{background:'#0b0f19',color:'#e2e8f0',border:'2px solid #fff','border-radius':'10px',animation:'le2Border','box-shadow':'0 6px 16px rgba(0,0,0,.4)','font-family':'"Courier New", monospace','letter-spacing':'1px'}],
    ['Border Glow Indigo',{background:'#12142a',color:'#a5b4fc',border:'2px solid #667eea','border-radius':'10px',animation:'le2Border','font-family':'"Courier New", monospace','letter-spacing':'1px'}],
    ['Border Glow Gold',{background:'#171204',color:'#fcf6ba',border:'2px solid #d4af37','border-radius':'10px',animation:'le2Border','font-family':'Georgia, "Times New Roman", serif','letter-spacing':'0.5px'}],
    ['Breathe Indigo',{background:'linear-gradient(135deg,#667eea,#764ba2)',color:'#fff',border:'none','border-radius':'12px',animation:'le2Breathe','box-shadow':'0 8px 20px rgba(102,126,234,.45)','font-family':'"Segoe UI", system-ui, -apple-system, sans-serif','letter-spacing':'0.3px'}],
    ['Breathe Emerald',{background:'#059669',color:'#fff',border:'none','border-radius':'12px',animation:'le2Breathe','box-shadow':'0 8px 20px rgba(5,150,105,.45)','font-family':'"Segoe UI", system-ui, -apple-system, sans-serif','letter-spacing':'0.3px'}],
    ['Breathe Rose',{background:'linear-gradient(135deg,#fc5c7d,#6a82fb)',color:'#fff',border:'none','border-radius':'12px',animation:'le2Breathe','box-shadow':'0 8px 20px rgba(252,92,125,.45)','font-family':'"Segoe UI", system-ui, -apple-system, sans-serif','letter-spacing':'0.3px'}],
    ['Sway Teal',{background:'linear-gradient(135deg,#36d1dc,#5b86e5)',color:'#fff',border:'none','border-radius':'12px',animation:'le2Sway','box-shadow':'0 8px 20px rgba(54,209,220,.45)','font-family':'"Segoe UI", system-ui, -apple-system, sans-serif','letter-spacing':'0.3px'}],
    ['Sway Peach',{background:'linear-gradient(135deg,#ffecd2,#fcb69f)',color:'#7a3b1d',border:'none','border-radius':'12px',animation:'le2Sway','box-shadow':'0 6px 16px rgba(252,182,159,.5)','font-family':'"Segoe UI", system-ui, -apple-system, sans-serif','letter-spacing':'0.3px'}],
    ['Flicker Neon',{background:'#0b1020',color:'#a5f3fc',border:'1px solid #22d3ee','border-radius':'10px',animation:'le2Flick','box-shadow':'0 0 18px rgba(34,211,238,.6)','text-shadow':'0 0 8px rgba(34,211,238,.9)','font-family':'"Courier New", monospace','letter-spacing':'1px'}],
    ['Flicker Pink',{background:'#160a12',color:'#f9a8d4',border:'1px solid #ec4899','border-radius':'10px',animation:'le2Flick','box-shadow':'0 0 18px rgba(236,72,153,.6)','text-shadow':'0 0 8px rgba(236,72,153,.9)','font-family':'"Courier New", monospace','letter-spacing':'1px'}],
    ['Pop 3D Purple',{background:'linear-gradient(180deg,#a78bfa,#7c3aed)',color:'#fff',border:'none','border-radius':'14px',animation:'le2Pop3d','box-shadow':'0 6px 0 #5b21b6, 0 12px 20px rgba(91,33,182,.45)','font-family':'"Arial Black", "Helvetica Neue", sans-serif','letter-spacing':'0.5px'}],
    ['Pop 3D Green',{background:'linear-gradient(180deg,#34d073,#1fa855)',color:'#fff',border:'none','border-radius':'14px',animation:'le2Pop3d','box-shadow':'0 5px 0 #157a3c, 0 10px 18px rgba(21,122,60,.4)','font-family':'"Arial Black", "Helvetica Neue", sans-serif','letter-spacing':'0.5px'}],
    ['Pop 3D Gold',{background:'linear-gradient(180deg,#fcd34d,#f59e0b)',color:'#3a2c00',border:'none','border-radius':'14px',animation:'le2Pop3d','box-shadow':'0 5px 0 #b45309, 0 10px 18px rgba(180,83,9,.4)','font-family':'Georgia, "Times New Roman", serif','letter-spacing':'0.5px'}],
    ['Stripes Indigo',{background:'repeating-linear-gradient(45deg,#667eea,#667eea 10px,#764ba2 10px,#764ba2 20px)','background-size':'200% 200%',color:'#fff',border:'none','border-radius':'10px',animation:'le2Slidebg','box-shadow':'0 6px 16px rgba(102,126,234,.45)','font-family':'"Arial Black", "Helvetica Neue", sans-serif','letter-spacing':'0.5px'}],
    ['Stripes Warning',{background:'repeating-linear-gradient(45deg,#111827,#111827 10px,#fbbf24 10px,#fbbf24 20px)','background-size':'200% 200%',color:'#fff',border:'none','border-radius':'8px',animation:'le2Slidebg','box-shadow':'0 6px 16px rgba(0,0,0,.4)','font-family':'"Arial Black", "Helvetica Neue", sans-serif','letter-spacing':'0.5px'}],
    ['Stripes Candy',{background:'repeating-linear-gradient(45deg,#f472b6,#f472b6 10px,#fff 10px,#fff 20px)','background-size':'200% 200%',color:'#be185d',border:'none','border-radius':'999px',animation:'le2Slidebg','box-shadow':'0 6px 16px rgba(244,114,182,.5)','font-family':'"Arial Black", "Helvetica Neue", sans-serif','letter-spacing':'0.5px'}]
  ];
  /* 5 FULL ready popups: key, name, pv=[cardBg, border, iconBg, accentLine, emoji] for thumbnail */
  var FULLPOP_LIST=[
    {key:'fp1',name:'Neon Offer 🎁',pv:['#140d33','#a78bfa','#ec4899','#a78bfa','🎁']},
    {key:'fp2',name:'Success ✅',pv:['#ffffff','#86efac','#16a34a','#16a34a','✔']},
    {key:'fp3',name:'Sunset Glass 🌇',pv:['#ff7e6b','#ffd9c2','#ffffff','#fff5f0','⚡']},
    {key:'fp4',name:'Premium Gold 👑',pv:['#14100a','#d4af37','#bf953f','#d4af37','👑']},
    {key:'fp5',name:'Playful 👋',pv:['#fff7ed','#fde68a','#fb923c','#f472b6','👋']}
  ];
  var PSTY_LIST=[['','⚪ Normal (Simple)','#fff','#eceef5','#232742'],['ps-dark','Dark','#1c2133','#2e3852','#e8ecff'],['ps-grad','Gradient Head','#fff','#667eea','#232742'],['ps-glass','Glass','rgba(255,255,255,.85)','#dfe3f5','#232742'],['ps-round','Extra Round','#fff','#eceef5','#232742'],['ps-border','Bold Border','#fff','#667eea','#232742'],['ps-neon','Neon','#141828','#667eea','#e6ebff'],['ps-min','Minimal','#fff','transparent','#232742'],['ps-top','Top Sheet','#fff','#eceef5','#232742'],['ps-sunset','Sunset','#fff','#ff5e62','#232742'],['ps-emerald','Emerald','#fff','#11998e','#232742'],['ps-royal','Royal','#1a1236','#8e2de2','#efe8ff'],['ps-gold','Gold','#fffdf5','#f7971e','#3a2c00'],['ps-ocean','Ocean','#fff','#36d1dc','#232742'],['ps-rose','Rose','#fff','#fc5c7d','#232742'],['ps-slate','Slate','#20283a','#334155','#e8ecff'],['ps-fire','Fire','#fff','#ee0979','#232742'],['ps-sky','Sky','#fff','#2980b9','#232742'],['ps-grape','Grape','#fff','#a044ff','#232742'],['ps-mint','Mint','#fff','#00c9ff','#232742'],['ps-peach','Peach','#fff','#fcb69f','#7a3b1d'],['ps-aqua','Aqua','#fff','#13547a','#232742'],['ps-crimson','Crimson','#fff','#ed213a','#232742'],['ps-lime','Lime','#fff','#56ab2f','#183c04'],['ps-steel','Steel','#fff','#485563','#232742'],['ps-indigo','Indigo','#fff','#4f46e5','#232742'],['ps-pinkpop','Pink Pop','#fff','#db2777','#232742'],['ps-teal2','Teal','#fff','#0d9488','#232742'],['ps-midnight','Midnight','#0f0c29','#302b63','#e8ecff'],['ps-carbon','Carbon','#0b0f19','#263042','#e2e8f0'],['ps-neong','Neon Green','#07140d','#22c55e','#d9ffe8'],['ps-neonp','Neon Pink','#1c0a14','#ec4899','#ffe3f1'],['ps-neonb','Neon Blue','#0a1428','#0ea5e9','#dff3ff'],['ps-glassd','Glass Dark','rgba(15,18,30,.8)','#3a445e','#eef2ff'],['ps-lux','Luxury Gold','#171204','#bf953f','#f5e9c9'],['ps-paper','Paper','#fffdf7','#efe8d8','#44403c'],['ps-frame','Double Frame','#fff','#232742','#232742'],['ps-shadow','Soft Shadow','#fff','#eceef5','#232742'],['ps-bottom','Bottom Sheet','#fff','#eceef5','#232742'],['ps-zoom','Zoom Pop','#fff','#eceef5','#232742'],['ps-smoke','Smoke Glass','rgba(12,13,20,.9)','#3a3f52','#e7e9f4'],['ps-frostneon','Neon Frost','rgba(15,18,35,.92)','#818cf8','#e0e7ff'],['ps-auroragl','Aurora Glass','rgba(10,14,26,.92)','#a78bfa','#ede9fe'],['ps-cybergl','Cyber Glass','rgba(4,16,22,.92)','#22d3ee','#cffafe'],['ps-goldgl','Gold Glass','rgba(20,15,4,.92)','#d4af37','#fcf6ba'],['ps-hazegl','Purple Haze','rgba(46,16,101,.85)','#c4b5fd','#f3e8ff'],['ps-oceangl','Ocean Glass','rgba(7,29,61,.9)','#7dd3fc','#e0f2fe'],['ps-rubygl','Ruby Glass','rgba(60,8,22,.9)','#fb7185','#ffe4e6'],['ps-aurora2','Aurora ✨','#0e1424','#7f5af0','#eaf0ff'],['ps-holo','Holographic 🌈','rgba(255,255,255,.9)','#7873f5','#1f2340'],['ps-sunrise','Sunrise Glow 🌅','#fff8f2','#fc6076','#3a1d10'],['ps-galaxy','Galaxy 🌌','#160f34','#a78bfa','#e9e4ff'],['ps-candy','Candy Pop 🍬','#fff','#db2777','#3b1d4d']];
  var SWAP_IDS=['star','shield','heartbeat','trophy','medal','crown','sparkles','bolt','chat','globe'];
  var SVG_SWAP_MODE='one', STYLE_POP_PID='', SVG_CAT='All';
  function btnShowroomHtml(){
    var h='<div class="le-sec">BUTTON LOOKS ('+BTNSTYLES.length+')</div>'
        +'<div class="le-note" style="margin-top:0">Selected button par <b>click</b> = look lag jaye. Ya kisi look ko <b>page par DRAG</b> karke naya button banao.</div>'
        +'<div class="le-btgrid">';
    for(var i=0;i<BTNSTYLES.length;i++){
      var st=btnInlineStyle(BTNSTYLES[i][1]);
      h+='<div class="le-btcell" data-bst="'+i+'" draggable="true" title="'+BTNSTYLES[i][0]+' - click ya drag"><span class="le-btprev" style="'+st+'">Button</span><span class="le-btname">'+BTNSTYLES[i][0]+'</span></div>';
    }
    return h+'</div>';
  }
  function popShowroomHtml(){
    var h='<div class="le-sec">READY POPUPS (full designs) - click = page par turant ban jayega</div>'
     +'<div class="le-note" style="margin-top:0">Ye poore designed popups hain (icon+heading+text+button). Click karo - seedha page par ban jayega, phir text double-click karke edit karo aur SAVE.</div>'
     +'<div class="le-ppgrid" id="leFullPopGrid">';
    for(var f=0;f<FULLPOP_LIST.length;f++){
      var fp=FULLPOP_LIST[f];
      h+='<div class="le-ppcell" data-fullpop="'+fp.key+'" title="'+fp.name+' - click karke banao" style="cursor:pointer">'
        +'<div class="le-ppprev" style="background:'+fp.pv[0]+';border:2px solid '+fp.pv[1]+';border-radius:11px;box-shadow:0 6px 16px rgba(0,0,0,.3);overflow:hidden;height:78px;display:flex;flex-direction:column;align-items:center;justify-content:center;gap:4px">'
        +'<div style="width:26px;height:26px;border-radius:50%;background:'+fp.pv[2]+';display:flex;align-items:center;justify-content:center;font-size:14px">'+fp.pv[4]+'</div>'
        +'<div style="height:4px;width:46%;background:'+fp.pv[3]+';border-radius:2px;opacity:.9"></div>'
        +'<div style="height:9px;width:38%;background:'+fp.pv[2]+';border-radius:5px"></div>'
        +'</div><span class="le-btname">'+fp.name+'</span></div>';
    }
    h+='</div><div class="le-sec">POPUP DESIGNS - card styles ('+PSTY_LIST.length+')</div>'
     +'<div id="lePstBar" style="display:none;position:sticky;top:0;z-index:6;background:#0e1424;border:1px solid #667eea;border-radius:11px;padding:8px 9px;margin-bottom:9px;align-items:center;gap:7px;box-shadow:0 8px 20px rgba(0,0,0,.45)">'
     +'<span id="lePstBarTxt" style="flex:1 1 auto;font-size:10.5px;color:#c7d2fe;line-height:1.35">Preview</span>'
     +'<button class="le-abtn" data-pstdone="1" style="background:#16a34a;border-color:#16a34a;flex:0 0 auto">&#10004; Done</button>'
     +'<button class="le-abtn" data-pstcancel="1" style="background:#7f1d1d;border-color:#7f1d1d;flex:0 0 auto">&#10006; Cancel</button></div>'
     +'<div class="le-note" style="margin-top:0"><b style="color:#a5f3c0">Default popup NORMAL (simple) hai.</b> Kisi design par <b>click = PREVIEW</b> (turant nahi lagta). Pehle se maujood popup select ho to us ka pura design <b>SWAP</b> ho jata hai (buttons ki tarah). Pasand aaye to <b>Done</b> dabao - tab lagega. Normal wapas chahiye to <b>&#9899; Normal (Simple)</b> click karo.</div>'
     +'<div class="le-ppgrid">';
    for(var j=0;j<PSTY_LIST.length;j++){
      var p=PSTY_LIST[j];
      var headBg=(p[0]==='ps-grad')?'linear-gradient(135deg,#667eea,#764ba2)':(p[0]==='ps-dark'?'#2e3852':(p[3]&&p[3]!=='transparent'&&p[3]!=='#eceef5'&&p[3]!=='#dfe3f5'?p[3]:'transparent'));
      h+='<div class="le-ppcell" data-pst="'+p[0]+'" draggable="true" title="'+p[1]+' - click ya drag">'
        +'<div class="le-ppprev" style="background:'+p[2]+';border:2px solid '+(p[3]==='transparent'?'#e3e6f2':p[3])+';border-radius:'+(p[0]==='ps-round'?'15px':'9px')+';box-shadow:'+(p[0]==='ps-neon'?'0 0 14px rgba(102,126,234,.85)':'0 5px 14px rgba(0,0,0,.28)')+'">'
        +'<div class="le-pphead" style="border-bottom:1.5px solid '+p[3]+';background:'+headBg+'"></div>'
        +'<div style="padding:6px 7px"><div style="height:4px;background:'+p[4]+';opacity:.55;border-radius:2px;margin-bottom:4px"></div><div style="height:4px;background:'+p[4]+';opacity:.3;border-radius:2px;width:65%;margin-bottom:7px"></div><div style="height:11px;width:52%;margin:0 auto;background:linear-gradient(135deg,#667eea,#764ba2);border-radius:5px"></div></div>'
        +'</div><span class="le-btname">'+p[1]+'</span></div>';
    }
    return h+'</div>';
  }
  /* 5 FULL ready-made popups: pura content (icon+heading+text+CTA) with unique theme */
  function fullPopHtml(key){
    var id=newId('leadd'), pid=newId('gslepop');
    var inner='';
    if(key==='fp1'){
      inner='<div class="gs-fp gs-fp-wrap"><span class="gs-fp-badge">Limited Offer</span>'
        +'<div class="gs-fp-ico">&#127873;</div>'
        +'<h3>Flat 30% OFF Aaj Hi</h3>'
        +'<p>Sirf aaj ke liye special discount! Order abhi karo aur paao behtareen deal apne favorite product par.</p>'
        +'<span class="gs-fp-cta gs-lebtn" data-lepop-close="1">Grab Deal Now</span></div>';
    } else if(key==='fp2'){
      inner='<div class="gs-fp gs-fp-wrap"><div class="gs-fp-ico">&#10004;</div>'
        +'<h3>Order Confirmed!</h3>'
        +'<p>Shukriya! Aapka order mil gaya hai. Hamari team jald hi aapse rabta karegi delivery ke liye.</p>'
        +'<span class="gs-fp-cta gs-lebtn" data-lepop-close="1">Theek Hai</span></div>';
    } else if(key==='fp3'){
      inner='<div class="gs-fp gs-fp-wrap"><div class="gs-fp-ico">&#9889;</div>'
        +'<h3>Fast Delivery Pakistan</h3>'
        +'<p>Poore Pakistan mein tez aur mehfooz delivery. Cash on delivery available. Abhi order karke faida uthao!</p>'
        +'<span class="gs-fp-cta gs-lebtn" data-lepop-close="1">Order Karo</span></div>';
    } else if(key==='fp4'){
      inner='<div class="gs-fp gs-fp-wrap"><div class="gs-fp-ico">&#128081;</div>'
        +'<h3>Premium Quality</h3>'
        +'<div class="gs-fp-hr"></div>'
        +'<p>Sirf asli aur best quality products. 100% original guarantee ke saath. VIP customers ke liye khaas.</p>'
        +'<span class="gs-fp-cta gs-lebtn" data-lepop-close="1">Explore Now</span></div>';
    } else { /* fp5 */
      inner='<div class="gs-fp"><div class="gs-fp-top"></div><div class="gs-fp-wrap" style="padding-top:0">'
        +'<div class="gs-fp-ico">&#128075;</div>'
        +'<h3>Welcome Dost!</h3>'
        +'<p>Aapko dekh kar khushi hui! Naye customers ke liye special welcome gift. Sign up karo aur enjoy karo.</p>'
        +'<span class="gs-fp-cta gs-lebtn" data-lepop-close="1">Shuru Karo</span></div></div>';
    }
    var themeCls={fp1:'gs-fp1',fp2:'gs-fp2',fp3:'gs-fp3',fp4:'gs-fp4',fp5:'gs-fp5'}[key]||'';
    return '<div class="gs-lepop '+themeCls+'" data-le="'+id+'" id="'+pid+'">'
      +'<div class="gs-lepop-bg" data-lepop-close="1"></div>'
      +'<div class="gs-lepop-card">'
      +'<button class="gs-lepop-x" data-lepop-close="1" style="position:absolute;top:12px;right:12px;z-index:3">&times;</button>'
      +inner+'</div></div>';
  }
  function makeFullPop(key){
    if(!FD) return;
    var h=fullPopHtml(key);
    var idm=h.match(/data-le="(leadd_[a-z0-9]+)"/);
    var id=idm?idm[1]:newId('leadd');
    LE_ADD.push({id:id, parent:'body', html:h});
    var d=FD.createElement('div'); d.innerHTML=h;
    var pel=d.firstElementChild;
    FD.body.appendChild(pel);
    showPopupInEditor(pel, true);
    refreshPopList();
    schedHist();
    try{ selectEl(pel.querySelector('.gs-lepop-card')||pel); }catch(e){}
  }
  function svgShowroomHtml(){
    return '<div class="le-sec">SVG ICONS - page ka koi bhi svg select karke naya chuno</div>'
     +'<div class="le-note" style="margin-top:0">Pehle page par koi SVG icon click karo, phir yahan naya icon chuno - replace ho jayega.</div>'
     +'<div class="le-agrid" style="grid-template-columns:1fr 1fr"><button class="le-abtn'+(SVG_SWAP_MODE==='one'?' on':'')+'" data-swm="one">Sirf Ye Wala</button><button class="le-abtn'+(SVG_SWAP_MODE==='all'?' on':'')+'" data-swm="all">Sab Same Walay</button></div>'
     +'<div id="leSvgCats" class="le-tabs" style="margin-top:8px;flex-wrap:wrap"></div>'
     +'<div id="leSwapGrid" style="display:grid;grid-template-columns:repeat(4,1fr);gap:7px;margin-top:7px"><div class="le-note">Load...</div></div>';
  }
  var stylep=mkPanel('lePanelStyles','SHOWROOM', btnShowroomHtml());
  var SHOWROOM_MODE='btn';
  addp.addEventListener('mousedown', dgArm);
  stylep.addEventListener('mousedown', dgArm);
  stylep.addEventListener('dragstart', function(e){ e.preventDefault(); });

  // CRITICAL: cursor iframe (page) ke upar jaye to mouse events IFRAME ke document ko jate hain,
  // parent ko nahi. Isliye mousemove/mouseup DONO documents (parent + FD) par bind karo.
  // Iframe ke andar ke event coords ko parent-relative banao (frame offset + zoom).
  function dgToParentXY(e, fromFrame){
    if(!fromFrame) return { x:e.clientX, y:e.clientY };
    var fr=frame.getBoundingClientRect();
    return { x:fr.left + e.clientX*Z, y:fr.top + e.clientY*Z };
  }
  function dgMove(e, fromFrame){
    var pt=dgToParentXY(e, fromFrame);
    dgX=pt.x; dgY=pt.y;
    if(dgStart && !dgGhost){
      var dx=dgX-dgStart.x, dy=dgY-dgStart.y;
      if(dx*dx+dy*dy>25){
        DRAG_KIND=dgStart.k;
        dgGhost=document.createElement('div');
        dgGhost.textContent=dgLabelFor(DRAG_KIND);
        dgGhost.style.cssText='position:fixed;left:0;top:0;z-index:2147483600;background:linear-gradient(135deg,#667eea,#764ba2);color:#fff;font:700 12px system-ui;padding:8px 14px;border-radius:10px;box-shadow:0 12px 30px rgba(102,126,234,.55);pointer-events:none;white-space:nowrap;transform:translate('+(dgX+12)+'px,'+(dgY+12)+'px)';
        document.body.appendChild(dgGhost);
      }
    }
    if(dgGhost && !dgRAF) dgRAF=requestAnimationFrame(dgTick);
  }
  function dgUp(){
    if(dgGhost){
      if(dgHov){ try{dgHov.classList.remove('le-hov');}catch(e){} dgHov=null; }
      dgGhost.remove(); dgGhost=null;
      var k=DRAG_KIND; DRAG_KIND=null; dgStart=null;
      var fr=frame.getBoundingClientRect();
      var inFrame=(dgX>=fr.left && dgX<=fr.right && dgY>=fr.top && dgY<=fr.bottom);
      if(k.indexOf('bst:')===0){
        if(inFrame){
          var bi=parseInt(k.slice(4),10);
          if(BTNSTYLES[bi]){
            // GRID: column par drop = flow mein fix (kabhi nahi hilta); warna free absolute (out of grid)
            var bt=dgFrameTarget();
            var bcol=bt&&bt.closest?bt.closest('.gs-lecol'):null;
            if(bcol) dropButtonInCol(bi, bcol); else dropButtonAt(bi, dgDropXY());
          }
        }
        return;
      }
      if(k.indexOf('pst:')===0){
        if(inFrame) pstPreview(k.slice(4));
        return;
      }
      var t=dgFrameTarget();
      if(t){
        LE_DROP_CY=(dgY-fr.top)/Z;
        var tgt=(t!==FD.body)?t:FD.body;
        if(k.indexOf('prod:')===0){
          var pp=PRODUCTS?PRODUCTS[parseInt(k.slice(5),10)]:null;
          if(pp){ insertAdd(prodCardHtml(pp,newId('leadd')), tgt); schedHist(); }
        } else mkAdd(k, tgt);
      }
      return;
    }
    dgStart=null; DRAG_KIND=null;
  }
  // parent document
  document.addEventListener('mousemove', function(e){ dgMove(e, false); });
  document.addEventListener('mouseup', dgUp);
  // iframe document bhi (jab cursor page ke upar ho) - FD attach ke baad
  function dgBindFrame(){
    if(!FD) return;
    try{
      FD.addEventListener('mousemove', function(e){ if(dgStart||dgGhost) dgMove(e, true); });
      FD.addEventListener('mouseup', function(){ if(dgStart||dgGhost) dgUp(); });
    }catch(e){}
  }
  addp.addEventListener('dragstart', function(e){ e.preventDefault(); });

  function renderSwapGrid(){
    var g=document.getElementById('leSwapGrid');
    if(!g||!SVG_LIB) return;
    // categories tabs
    var ct=document.getElementById('leSvgCats');
    if(ct && !ct.getAttribute('data-done')){
      var cats=['All']; for(var ci=0;ci<SVG_LIB.length;ci++){ if(cats.indexOf(SVG_LIB[ci].cat)<0) cats.push(SVG_LIB[ci].cat); }
      var ch='';
      for(var ck=0;ck<cats.length;ck++) ch+='<button class="le-tab'+(cats[ck]===SVG_CAT?' on':'')+'" data-svgcat="'+cats[ck]+'">'+cats[ck]+'</button>';
      ct.innerHTML=ch; ct.setAttribute('data-done','1');
    }
    var h='';
    for(var i=0;i<SVG_LIB.length;i++){
      var it=SVG_LIB[i];
      if(SVG_CAT!=='All' && it.cat!==SVG_CAT) continue;
      h+='<div data-swid="'+it.id+'" title="'+it.name+' ('+it.cat+')" style="cursor:pointer;background:rgba(255,255,255,.07);border:1px solid rgba(255,255,255,.15);border-radius:9px;padding:7px;display:flex;align-items:center;justify-content:center">'+it.svg+'</div>';
    }
    g.innerHTML=h||'<div class="le-note">Is category mein kuch nahi</div>';
  }
  // teeno showroom buttons - ek panel, content swap
  function showroomOpen(mode){
    pstCancel(); // pending preview clean
    var same=(stylep.classList.contains('on') && SHOWROOM_MODE===mode);
    closePanels();
    if(same) return; // dobara click = band
    SHOWROOM_MODE=mode;
    if(mode==='btn') stylep.innerHTML='<div class="le-ptitle"><span>BUTTON SHOWROOM</span><button class="le-px" data-close="1">X</button></div>'+btnShowroomHtml();
    else if(mode==='pop') stylep.innerHTML='<div class="le-ptitle"><span>POPUP SHOWROOM</span><button class="le-px" data-close="1">X</button></div>'+popShowroomHtml();
    else { stylep.innerHTML='<div class="le-ptitle"><span>SVG SHOWROOM</span><button class="le-px" data-close="1">X</button></div>'+svgShowroomHtml(); leSvgFetch(renderSwapGrid); if(SVG_LIB) renderSwapGrid(); }
    stylep.classList.add('on');
  }
  var bshb=document.getElementById('leBtnShow'); if(bshb) bshb.onclick=function(){ showroomOpen('btn'); };
  var pshb=document.getElementById('lePopShow'); if(pshb) pshb.onclick=function(){ showroomOpen('pop'); };
  var sshb=document.getElementById('leSvgShow'); if(sshb) sshb.onclick=function(){ showroomOpen('svg'); };
  function isBtnLike(el){
    if(!el || el.nodeType!==1) return false;
    if(el.tagName==='BUTTON') return true;
    var cn=(typeof el.className==='string')?el.className:'';
    if(cn.indexOf('gs-lebtn')>=0 || cn.indexOf('btn')>=0 || cn.indexOf('rel-cart')>=0) return true;
    if(el.tagName==='A' && el.hasAttribute('data-le-href')) return true;
    if(el.tagName==='A' && (cn.indexOf('button')>=0 || el.getAttribute('role')==='button')) return true;
    return false;
  }
  function btnStyleTarget(){
    if(!LE_SEL) return null;
    // 1) khud button-jaisa hai
    if(isBtnLike(LE_SEL)) return LE_SEL;
    // 2) andar sirf EK button hai to wohi
    var inner=LE_SEL.querySelectorAll?LE_SEL.querySelectorAll('.gs-lebtn,button,a[data-le-href]'):[];
    if(inner.length===1) return inner[0];
    if(inner.length>1) return 'MULTI';
    // 3) parent button-jaisa (span text select hua button ke andar)
    var p=LE_SEL.closest?LE_SEL.closest('.gs-lebtn,button,a[data-le-href]'):null;
    if(p) return p;
    return 'NONE';
  }
  function applyBtnStyle(idx){
    if(!LE_SEL) return alert('Pehle koi button select karo');
    var tgt=btnStyleTarget();
    if(tgt==='NONE') return alert('Ye button nahi lagta. Pehle koi button (ya "+ Add" se naya button) select karo — container/box par button-style nahi lagti.');
    if(tgt==='MULTI') return alert('Is box mein kai buttons hain. Kisi EK button ko select karke style lagao.');
    if(!tgt) return;
    if(tgt!==LE_SEL) selectEl(tgt);
    // INLINE route: bilkul waisa hi jaisa showroom preview/drag - --g glow, animation, font sab
    var css=btnInlineStyle(BTNSTYLES[idx][1]);
    // gs-lebtn class ensure (taake base button styling mile)
    if(tgt.classList && !tgt.classList.contains('gs-lebtn')) tgt.classList.add('gs-lebtn');
    var aroot=addedRoot(tgt);
    if(aroot){
      // added button: gs-lebtn base class mein 'color:#fff !important' hota hai jo
      // showroom ke apne color (jaise gold text #3a2c00, miami #063a37) ko override
      // kar ke text WHITE bana deta tha. Fix: yahan bhi !important lagao taake showroom
      // ka color base ko beat kare — ab live color wohi rahega jo preview mein dikhta hai.
      tgt.setAttribute('style', cssAddImportant(css));
      var it=findAddItem(aroot.getAttribute('data-le'));
      if(it) it.html=cleanAddedHtml(aroot);
    } else {
      // ORIGINAL button: base theme + :hover rule inline ko override kar deti hai (purple + green hover).
      // Fix: har property par !important lagao - inline !important cascade mein sabse upar,
      // is liye normal + hover DONO states par yehi style rahega (hover green nahi aayega).
      var cssImp=cssAddImportant(css);
      tgt.setAttribute('style', cssImp);
      // style ko attrs-channel se save karo (reload par bhi lagega)
      var tsel=lePath(tgt);
      if(tsel && tsel!=='body'){
        var clsAttr=tgt.getAttribute('class')||'';
        var found=false;
        for(var ai=0;ai<LE_ADD.length;ai++){
          if(LE_ADD[ai] && LE_ADD[ai].attrs && LE_ADD[ai].target===tsel){
            LE_ADD[ai].attrs.style=cssImp;
            if(clsAttr) LE_ADD[ai].attrs['class']=clsAttr;
            found=true; break;
          }
        }
        if(!found){
          var at={style:cssImp};
          if(clsAttr) at['class']=clsAttr;
          LE_ADD.push({target:tsel, attrs:at});
        }
      }
    }
    if(LE_SEL) placeHandles(LE_SEL);
    schedHist();
  }
  /* har CSS declaration ke aakhir !important lagao (jo pehle se ho use chhod do).
     animation/transition ko !important se chhoto nahi - warna kuch browsers ignore karte,
     lekin background/color/border etc ko !important zaroori (base+hover beat karne ke liye) */
  function cssAddImportant(css){
    var parts=String(css).split(';'), out=[], hasAnim=false, hasBgSize=false;
    for(var i=0;i<parts.length;i++){
      var d=parts[i].trim(); if(!d) continue;
      var ci=d.indexOf(':'); if(ci<0){ out.push(d); continue; }
      var prop=d.slice(0,ci).trim().toLowerCase();
      var val=d.slice(ci+1).trim();
      if(prop==='animation') hasAnim=true;
      if(prop==='background-size') hasBgSize=true;
      if(val.indexOf('!important')>=0){ out.push(prop+':'+val); continue; }
      // transition ko chhod kar baaki sab par !important (animation + background-size bhi -
      // warna theme/base override kar deti hai aur moving gradient ruk jata hai)
      if(prop==='transition'){ out.push(prop+':'+val); }
      else out.push(prop+':'+val+' !important');
    }
    // moving gradient: animation hai lekin background-size nahi to add karo (200% chahiye move ke liye)
    if(hasAnim && !hasBgSize) out.push('background-size:200% 200% !important');
    return out.join(';')+';';
  }
  function targetPopupEl(){
    if(LE_SEL){ var pw=LE_SEL.closest ? LE_SEL.closest('.gs-lepop') : null; if(pw) return pw; }
    if(STYLE_POP_PID && FD){ var p2=FD.getElementById(STYLE_POP_PID); if(p2) return p2; }
    var ps=listPopups();
    if(ps.length===1 && FD) return FD.getElementById(ps[0].pid);
    return null;
  }
  function applyPopStyle(cls){
    var pel=targetPopupEl();
    if(!pel) return alert('Pehle popup (ya uska koi hissa) select karo - ya Add panel ki POPUPS list se Style dabao');
    for(var i=0;i<PSTY_LIST.length;i++){ if(PSTY_LIST[i][0]) pel.classList.remove(PSTY_LIST[i][0]); }
    if(cls) pel.classList.add(cls);
    if(!pel.classList.contains('on')) showPopupInEditor(pel,true);
    var it=findAddItem(pel.getAttribute('data-le'));
    if(it) it.html=cleanAddedHtml(pel);
    schedHist();
  }
  function applySvgSwap(id){
    if(!SVG_MAP[id]) return;
    var t=LE_SEL ? (LE_SEL.tagName==='SVG' ? LE_SEL : (LE_SEL.closest?LE_SEL.closest('svg'):null)) : null;
    if(!t) return alert('Pehle page ka koi SVG icon select karo (review icons waghera)');
    var origHTML=t.outerHTML;
    var targets=[t];
    if(SVG_SWAP_MODE==='all'){
      var allS=FD.querySelectorAll('svg');
      targets=[];
      for(var i=0;i<allS.length;i++){ if(allS[i].outerHTML===origHTML && !isHandle(allS[i])) targets.push(allS[i]); }
      if(!targets.length) targets=[t];
    }
    var touched=[];
    for(var j=0;j<targets.length;j++){
      var sv=targets[j], par=sv.parentElement;
      if(!par) continue;
      var d=FD.createElement('div'); d.innerHTML=SVG_MAP[id].svg;
      var ns=d.firstElementChild;
      try{ ns.setAttribute('width', sv.getAttribute('width')||''); ns.setAttribute('height', sv.getAttribute('height')||''); if(!ns.getAttribute('width')) ns.style.width=(sv.getBoundingClientRect().width||24)+'px'; }catch(e){}
      par.replaceChild(ns, sv);
      touched.push(par);
    }
    LE_SEL=null; clearHandles(); updLbl();
    for(var k2=0;k2<touched.length;k2++){
      var pr=touched[k2];
      var ar=addedRoot(pr), item=ar?findAddItem(ar.getAttribute('data-le')):null;
      if(item){ item.html=cleanAddedHtml(ar); }
      else { try{ LE_TXT[lePath(pr)]=pr.innerHTML; }catch(e){} }
    }
    schedHist();
  }
  stylep.addEventListener('click', function(e){
    var t=e.target;
    if(t.closest && t.closest('[data-pstdone]')){ pstCommit(); return; }
    if(t.closest && t.closest('[data-pstcancel]')){ pstCancel(); return; }
    if(t.closest && t.closest('[data-close]')){ pstCancel(); }
    var fpc=t.closest ? t.closest('[data-fullpop]') : null;
    if(fpc){ makeFullPop(fpc.getAttribute('data-fullpop')); return; }
    var b=t.closest ? t.closest('[data-bst]') : null;
    if(b){ applyBtnStyle(parseInt(b.getAttribute('data-bst'),10)); return; }
    var p=t.closest ? t.closest('[data-pst]') : null;
    if(p){
      // click = sirf PREVIEW (attach / style-change / naya - teeno modes). Done dabao to commit.
      pstPreview(p.getAttribute('data-pst')); return;
    }
    var m=t.getAttribute && t.getAttribute('data-swm');
    if(m){ SVG_SWAP_MODE=m; var bs=stylep.querySelectorAll('[data-swm]'); for(var i=0;i<bs.length;i++) bs[i].classList.toggle('on', bs[i].getAttribute('data-swm')===m); return; }
    var cat=t.getAttribute && t.getAttribute('data-svgcat');
    if(cat){ SVG_CAT=cat; var ct=document.getElementById('leSvgCats'); if(ct){ var tb=ct.querySelectorAll('[data-svgcat]'); for(var ci=0;ci<tb.length;ci++) tb[ci].classList.toggle('on', tb[ci].getAttribute('data-svgcat')===cat); } renderSwapGrid(); return; }
    var s=t.closest ? t.closest('[data-swid]') : null;
    if(s){ applySvgSwap(s.getAttribute('data-swid')); }
  });
  /* ---------- LOGO LIBRARY ---------- */
  var SVG_LIB=null, SVG_MAP={}, SVG_CSS_DONE=false, LOGO_CAT='All';
  function leSvgFetch(cb){
    if(SVG_LIB){ if(cb)cb(); return; }
    var fd=new FormData(); fd.append('action','le_svg_list');
    fetch(ENGINE,{method:'POST',body:fd}).then(function(r){return r.json();}).then(function(d){
      if(!d||!d.success){ return; }
      SVG_LIB=d.svgs||[];
      for(var i=0;i<SVG_LIB.length;i++) SVG_MAP[SVG_LIB[i].id]=SVG_LIB[i];
      if(!SVG_CSS_DONE && d.css){ var s=document.createElement('style'); s.textContent=d.css; document.head.appendChild(s); SVG_CSS_DONE=true; }
      applyLogo();
      if(cb)cb();
    }).catch(function(){});
  }
  function renderLogoGrid(){
    var cats={'All':1}, i;
    if(!SVG_LIB){ document.getElementById('leLogoGrid').innerHTML='<div class="le-note">Load nahi hua - dobara kholo</div>'; return; }
    for(i=0;i<SVG_LIB.length;i++) cats[SVG_LIB[i].cat]=1;
    var ch='', c;
    for(c in cats) ch+='<button class="le-tab'+(c===LOGO_CAT?' on':'')+'" data-lcat="'+c+'">'+c+'</button>';
    document.getElementById('leLogoCats').innerHTML=ch;
    var h='<div style="display:grid;grid-template-columns:repeat(5,1fr);gap:7px">';
    for(i=0;i<SVG_LIB.length;i++){
      var it=SVG_LIB[i];
      if(LOGO_CAT!=='All' && it.cat!==LOGO_CAT) continue;
      h+='<div data-lsvg="'+it.id+'" title="'+it.name+'" style="cursor:pointer;background:'+(it.id===LE_LOGO?'#667eea':'rgba(255,255,255,.07)')+';border:1px solid rgba(255,255,255,.16);border-radius:9px;padding:6px;display:flex;align-items:center;justify-content:center">'+it.svg+'</div>';
    }
    h+='</div>';
    document.getElementById('leLogoGrid').innerHTML=h;
  }
  function applyLogo(){
    if(!FD || PAGE==='order') return;
    var brand=FD.querySelector('.g-brand');
    if(!brand) return;
    var old=brand.querySelector('.gs-lelogo');
    if(old) old.remove();
    var kids=brand.children, i;
    for(i=0;i<kids.length;i++){ if(kids[i].tagName==='SVG') kids[i].style.display=''; }
    if(LE_LOGO && SVG_MAP[LE_LOGO]){
      for(i=0;i<kids.length;i++){ if(kids[i].tagName==='SVG') kids[i].style.display='none'; }
      var sp2=FD.createElement('span'); sp2.className='gs-lelogo'; sp2.setAttribute('data-gs-lelogo',LE_LOGO);
      sp2.innerHTML=SVG_MAP[LE_LOGO].svg;
      brand.insertBefore(sp2, brand.firstChild);
    }
  }
  document.getElementById('leLogoBtn').onclick=function(){
    var was=logop.classList.contains('on');
    if(!was){ logop.classList.add('on'); leSvgFetch(renderLogoGrid); if(SVG_LIB) renderLogoGrid(); }
    else logop.classList.remove('on');
  };
  logop.addEventListener('click', function(e){
    var lc=e.target.getAttribute && e.target.getAttribute('data-lcat');
    if(lc){ LOGO_CAT=lc; renderLogoGrid(); return; }
    var t=e.target; while(t && t!==logop && (!t.getAttribute || !t.getAttribute('data-lsvg'))) t=t.parentElement;
    if(t && t!==logop){ LE_LOGO=t.getAttribute('data-lsvg'); applyLogo(); renderLogoGrid(); schedHist(); }
  });
  document.getElementById('leLogoNone').onclick=function(){ LE_LOGO=''; applyLogo(); renderLogoGrid(); schedHist(); };

  /* ---------- DESIGN TEMPLATES ---------- */
  document.getElementById('leTplBtn').onclick=function(){ var was=tpp.classList.contains('on'); if(!was){ tpp.classList.add('on'); leTplRefresh(); } else tpp.classList.remove('on'); };
  var LE_TPL_DEF='';
  function leTplRefresh(){
    var fd=new FormData(); fd.append('action','le_tpl_list');
    fetch(ENGINE,{method:'POST',body:fd}).then(function(r){return r.json();}).then(function(d){
      var box=document.getElementById('leTplList');
      if(!d||!d.success){ box.innerHTML='<div class="le-note">Templates load nahi hue</div>'; return; }
      LE_TPL_DEF=d.default_id||'';
      var tpls=d.templates||[];
      if(!tpls.length){ box.innerHTML='<div class="le-note">Abhi koi design template nahi. Neeche naam likh ke current design save karo.</div>'; return; }
      var h='';
      for(var i=0;i<tpls.length;i++){
        var t=tpls[i], isDef=t.id===LE_TPL_DEF;
        h+='<div class="le-tplrow" data-id="'+t.id+'">'
          +'<span class="le-tplname">'+(t.name||t.id)+' <span class="le-tplmeta">'+(t.rules||0)+' rules'+(t.has_txt?' + text':'')+'</span></span>'
          +'<button class="le-tplbtn" data-act="apply">Apply</button>'
          +'<button class="le-tplbtn def'+(isDef?' on':'')+'" data-act="def" title="Har naye post par default lagao">&#9733;</button>'
          +'<button class="le-tplbtn del" data-act="del">X</button>'
          +'</div>';
      }
      box.innerHTML=h;
    }).catch(function(){ document.getElementById('leTplList').innerHTML='<div class="le-note">Network error</div>'; });
  }
  document.getElementById('leTplList').addEventListener('click', function(e){
    var act=e.target.getAttribute && e.target.getAttribute('data-act');
    if(!act) return;
    var row=e.target; while(row && !row.getAttribute('data-id')) row=row.parentElement;
    if(!row) return;
    var id=row.getAttribute('data-id');
    if(act==='apply'){
      if(!confirm('Ye template editor mein load karun? Maujooda unsaved design replace ho jayega. (Post par pakka karne ke liye baad mein SAVE dabana)')) return;
      var fd=new FormData(); fd.append('action','le_tpl_get'); fd.append('id',id);
      fetch(ENGINE,{method:'POST',body:fd}).then(function(r){return r.json();}).then(function(d){
        if(!d||!d.success){ alert((d&&d.message)||'Template load fail'); return; }
        loadRulesInto(d.css||{});
        if(d.txt){ var anyT=false, tk; for(tk in d.txt){ anyT=true; break; }
          if(anyT && confirm('Template mein text changes bhi hain - wo bhi lagau?')){ LE_TXT={}; for(tk in d.txt) LE_TXT[tk]=d.txt[tk]; }
        }
        // adds (naye elements) + logo bhi template se
        if(FD){
          var olds=FD.querySelectorAll('[data-le^="leadd_"]');
          for(var oi=0;oi<olds.length;oi++) olds[oi].remove();
        }
        LE_ADD=(d.adds&&d.adds.length)?d.adds.slice():[];
        if(typeof d.logo==='string') LE_LOGO=d.logo;
        try{ applyAddsToFrame(); applyLogo(); }catch(e){}
        schedHist();
        syncCustomDevBtns();
        injectStyle();
        if(LE_SEL) placeHandles(LE_SEL);
        alert('Template load ho gaya. Ab SAVE dabao to is post par pakka lag jayega.');
      }).catch(function(){ alert('Network error'); });
    }
    if(act==='def'){
      var newId = (id===LE_TPL_DEF) ? '' : id;
      var fd2=new FormData(); fd2.append('action','le_tpl_default'); fd2.append('id',newId);
      fetch(ENGINE,{method:'POST',body:fd2}).then(function(r){return r.json();}).then(function(d){
        if(d&&d.success) leTplRefresh(); else alert((d&&d.message)||'Fail');
      }).catch(function(){ alert('Network error'); });
    }
    if(act==='del'){
      if(!confirm('Ye template delete karun?')) return;
      var fd3=new FormData(); fd3.append('action','le_tpl_delete'); fd3.append('id',id);
      fetch(ENGINE,{method:'POST',body:fd3}).then(function(r){return r.json();}).then(function(d){
        if(d&&d.success) leTplRefresh(); else alert((d&&d.message)||'Fail');
      }).catch(function(){ alert('Network error'); });
    }
  });
  document.getElementById('leTplSaveBtn').onclick=function(){
    var nm=(document.getElementById('leTplName').value||'').trim();
    if(!nm){ alert('Template ka naam do (e.g. Cool Post)'); return; }
    if(editing) finishText();
    var btn=this; btn.disabled=true; btn.textContent='...';
    var fd=new FormData();
    fd.append('action','le_tpl_save');
    fd.append('name',nm);
    fd.append('rules_b64', b64u(JSON.stringify(LE_RULES)));
    fd.append('adds_b64', b64u(JSON.stringify(LE_ADD)));
    fd.append('logo_svg',LE_LOGO||'');
    if(document.getElementById('leTplInclTxt').checked){ fd.append('include_txt','1'); fd.append('texts_b64', b64u(JSON.stringify(LE_TXT))); }
    fetch(ENGINE,{method:'POST',body:fd}).then(function(r){return r.json();}).then(function(d){
      btn.disabled=false; btn.textContent='Save';
      if(d&&d.success){ document.getElementById('leTplName').value=''; leTplRefresh(); alert(d.message||'Save ho gaya'); }
      else alert((d&&d.message)||'Save fail');
    }).catch(function(){ btn.disabled=false; btn.textContent='Save'; alert('Network error'); });
  };

  cp.addEventListener('click', function(e){
    var t=e.target;
    if(t.classList && t.classList.contains('le-tab')){
      var tabs=cp.getElementsByClassName('le-tab');
      for(var i=0;i<tabs.length;i++) tabs[i].classList.remove('on');
      t.classList.add('on'); colorTarget=t.getAttribute('data-t');
      document.getElementById('leGradWrap').style.display=(colorTarget==='background'||colorTarget==='textgrad')?'block':'none';
      document.getElementById('leSolidWrap').style.display=(colorTarget==='textgrad')?'none':'grid';
      return;
    }
    if(!LE_SEL){ if(t.getAttribute && (t.getAttribute('data-c')||t.getAttribute('data-g'))) alert('Pehle koi element select karo'); return; }
    var sel=lePath(LE_SEL);
    var c=t.getAttribute && t.getAttribute('data-c');
    if(c){
      if(colorTarget==='background'){ setRule(sel,'background',c); setRule(sel,'background-image','none'); }
      else if(colorTarget==='color'){
        // Text color: is element + uske SAARE andar ke text (children) par lagao.
        setRule(sel,'color',c);
        setRule(sel+' *','color',c); // deep — headings/spans/labels sab isi color mein
      }
      else setRule(sel, colorTarget==='textgrad'?'color':colorTarget, c);
      return;
    }
    var g=t.getAttribute && t.getAttribute('data-g');
    if(g){
      if(colorTarget==='textgrad'){
        setRule(sel,'background',g);
        setRule(sel,'background-clip','text');
        setRule(sel,'-webkit-background-clip','text');
        setRule(sel,'color','transparent');
      } else { setRule(sel,'background',g); }
      return;
    }
  });
  document.getElementById('leColorApply').onclick=function(){
    if(!LE_SEL) return alert('Pehle select karo');
    var hx=document.getElementById('leColorHex').value.trim()||document.getElementById('leColorPick').value;
    var sel2=lePath(LE_SEL);
    setRule(sel2, colorTarget==='textgrad'?'color':colorTarget, hx);
    if(colorTarget==='color') setRule(sel2+' *','color',hx); // andar ke sab text bhi
  };
  document.getElementById('leColorPick').oninput=function(){
    document.getElementById('leColorHex').value=this.value;
    if(LE_SEL){ var sel3=lePath(LE_SEL); setRule(sel3, colorTarget==='textgrad'?'color':colorTarget, this.value); if(colorTarget==='color') setRule(sel3+' *','color',this.value); }
  };
  sp.addEventListener('click', function(e){
    var row=e.target;
    while(row && row!==sp && (!row.getAttribute || (row.getAttribute('data-bs')===null && row.getAttribute('data-ts')===null))) row=row.parentElement;
    if(!row || row===sp) return;
    if(!LE_SEL) return alert('Pehle koi element select karo');
    var sel=lePath(LE_SEL);
    var bi=row.getAttribute('data-bs'), ti2=row.getAttribute('data-ts');
    if(bi!==null) setRule(sel,'box-shadow',SHADOWS[+bi]);
    if(ti2!==null) setRule(sel,'text-shadow',TSHADOWS[+ti2]);
  });
  // Animation ko sahi jagah lagao: agar element par pehle se inline !important style hai
  // (showroom/color-fix wale buttons), to rule-based animation us inline style se HAAR jaati hai.
  // Is liye aise elements par animation ko INLINE style par hi !important ke saath set karte hain.
  function applyAnimTo(el, aKey){
    if(!el) return;
    var inlineStyle = el.getAttribute && el.getAttribute('style') ? el.getAttribute('style') : '';
    var hasImpInline = inlineStyle.indexOf('!important') >= 0;   // button jispe cssAddImportant laga
    var aroot = addedRoot(el);
    if(hasImpInline || aroot){
      // full animation string banao (ANIM map se), 'none' = remove
      var full = (aKey==='none') ? 'none' : (ANIM[aKey] || aKey);
      // purani animation + uska background-size helper hatao, phir nayi set karo
      var s = inlineStyle
        .replace(/animation\s*:[^;]*;?/ig,'')
        .replace(/background-size\s*:\s*200%\s+200%\s*!important;?/ig,'');
      s = s.replace(/;\s*;/g,';').trim();
      if(s && s.charAt(s.length-1)!==';') s += ';';
      if(aKey!=='none'){
        // moving gradient ko background-size chahiye warna move nahi karti
        if(aKey==='leGradientMove' || aKey==='le2Sheen') s += 'background-size:200% 200% !important;';
        s += 'animation:'+full+' !important;';
      }
      el.setAttribute('style', s);
      // added button: HTML channel update; original button: attrs.style channel update
      if(aroot){
        var it=findAddItem(aroot.getAttribute('data-le'));
        if(it) it.html=cleanAddedHtml(aroot);
      } else {
        var tsel=lePath(el);
        if(tsel && tsel!=='body'){
          var clsAttr=el.getAttribute('class')||'';
          var found=false;
          for(var ai2=0;ai2<LE_ADD.length;ai2++){
            if(LE_ADD[ai2] && LE_ADD[ai2].attrs && LE_ADD[ai2].target===tsel){
              LE_ADD[ai2].attrs.style=s; if(clsAttr) LE_ADD[ai2].attrs['class']=clsAttr; found=true; break;
            }
          }
          if(!found){ var at={style:s}; if(clsAttr) at['class']=clsAttr; LE_ADD.push({target:tsel, attrs:at}); }
        }
      }
      if(LE_SEL) placeHandles(LE_SEL);
      schedHist();
    } else {
      // normal element: rule channel (purana behaviour)
      setRule(lePath(el),'animation',aKey);
    }
  }
  apn.addEventListener('click', function(e){
    var a=e.target.getAttribute && e.target.getAttribute('data-a');
    if(a){ if(!LE_SEL) return alert('Pehle select karo'); applyAnimTo(LE_SEL, a); }
  });
  document.getElementById('leResetEl').onclick=function(){
    if(!LE_SEL) return alert('Pehle select karo');
    var sel=lePath(LE_SEL);
    if(LE_ALL_DEVICES || confirm('Is element ko SAB devices se reset karun? (Cancel = sirf current device se)')){
      for(var bi=0;bi<BKEYS.length;bi++) delete LE_RULES[BKEYS[bi]][sel];
      for(var cw in LE_RULES.custom) delete LE_RULES.custom[cw][sel];
      delete LE_TXT[sel];
    } else {
      delete B()[sel];
    }
    LE_SEL.style.width=''; LE_SEL.style.height='';
    injectStyle(); placeHandles(LE_SEL); syncSizePanel();
  };
  document.getElementById('leResetAll').onclick=function(){
    if(!confirm('Saare live changes (sab devices + custom widths + added elements + logo) reset kar dun? Save karne par pakka hoga.')) return;
    LE_RULES=emptyRules(); LE_TXT={};
    if(FD){ var oa=FD.querySelectorAll('[data-le^="leadd_"]'); for(var oi=0;oi<oa.length;oi++) oa[oi].remove(); }
    LE_ADD=[]; LE_LOGO='';
    try{ applyLogo(); refreshPopList(); }catch(e){}
    schedHist();
    injectStyle();
    alert('Reset ho gaya. SAVE dabao, phir Exit karke wapas kholo.');
  };
  document.getElementById('leExit').onclick=function(){ location.href=location.pathname; };
  document.getElementById('leSave').onclick=function(){
    if(editing) finishText();
    var btn=this; btn.disabled=true; capBtn(btn,'Saving...');
    var fd=new FormData();
    fd.append('action','save_live_css');
    fd.append('slug',SLUG);
    fd.append('rules_b64', b64u(JSON.stringify(LE_RULES)));
    fd.append('texts_b64', b64u(JSON.stringify(LE_TXT)));
    fd.append('adds_b64', b64u(JSON.stringify(LE_ADD)));
    fd.append('logo_svg',LE_LOGO||'');
    fd.append('page',PAGE);
    fetch(ENGINE,{method:'POST',body:fd,credentials:'same-origin'})
      .then(function(r){
        return r.text().then(function(tx){
          var d=null; try{ d=JSON.parse(tx); }catch(e){}
          if(!d) throw new Error('Server ne HTTP '+r.status+' diya: '+tx.replace(/<[^>]*>/g,' ').replace(/\s+/g,' ').slice(0,150));
          return d;
        });
      })
      .then(function(d){
        if(d&&d.success){ capBtn(btn,'SAVED!'); setTimeout(function(){btn.disabled=false;capBtn(btn,'SAVE');},1400); }
        else{ alert('Save fail: '+((d&&d.message)||'error')); btn.disabled=false; capBtn(btn,'SAVE'); }
      })
      .catch(function(err){ alert('Save nahi hua.\n'+(err&&err.message?err.message:'Network error')+'\n\nAgar HTTP 403/406 likha hai to hosting ka ModSecurity block kar raha hai - ab base64 mode se dobara try karo, warna cPanel > ModSecurity off karke dekho.'); btn.disabled=false; capBtn(btn,'SAVE'); });
  };
})();
LEJS;
    $js = str_replace('__SLUG__', $slugJs, $js);
    $js = str_replace('__ENGINE__', $engineJs, $js);
    return $js;
}