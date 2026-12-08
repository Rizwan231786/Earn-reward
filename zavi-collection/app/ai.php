<?php
// =====================================================================
//  app/ai.php — AI product writer for ZAVI COLLECTION
//
//  Title + product photos → clothing-specific product content.
//  Providers (Admin → Settings → AI):
//    anthropic  : Claude (Messages API). Image-capable.
//    openai     : OpenAI Chat Completions with a vision model (e.g. gpt-4o).
//    gemini     : Google Gemini generateContent. Image-capable.
//    compatible : any OpenAI-compatible endpoint (Groq, OpenRouter…). The admin
//                 states whether the chosen model can read images; if not,
//                 only the title is sent and the result says so.
//  API keys live in the private folder (see cs_private_dir()), never in the DB
//  or the web root. AI output is never published automatically and never sets
//  prices, stock, sizes or colours — those are suggestions the admin confirms.
// =====================================================================
if (!defined('CS_CORE')) exit;

const AI_PROVIDERS = [
    'anthropic'  => ['label' => 'Anthropic Claude', 'default_model' => 'claude-opus-5-5', 'vision' => true,
                     'models' => ['claude-opus-5-5' => 'Claude Opus 5.5 (best quality)', 'claude-sonnet-5-5' => 'Claude Sonnet 5.5 (faster, lower cost)', 'claude-haiku-5-5' => 'Claude Haiku 5.5 (fastest, lowest cost)']],
    'openai'     => ['label' => 'OpenAI', 'default_model' => 'gpt-4o', 'vision' => true, 'models' => []],
    'gemini'     => ['label' => 'Google Gemini', 'default_model' => 'gemini-2.5-flash', 'vision' => true, 'models' => []],
    'compatible' => ['label' => 'OpenAI-compatible (Groq, OpenRouter, …)', 'default_model' => '', 'vision' => null, 'models' => []],
];
/** Which sections each AI action may change. Nothing outside the list is ever touched. */
const AI_SCOPES = [
    'all'         => ['title', 'slug', 'category', 'subcategory', 'gender', 'short_description', 'description', 'highlights', 'selling_points', 'features', 'promo_text',
                      'clothing_type', 'style', 'fabric', 'fabric_confidence', 'color_info', 'design_details', 'embroidery_print', 'occasion', 'season', 'care', 'fit',
                      'seo_title', 'meta_description', 'keywords', 'image_alt', 'tags', 'labels', 'suggested_sizes', 'suggested_colors', 'price_min', 'price_max', 'price_note',
                      'needs_confirmation', 'image_observations'],
    'title'       => ['title', 'slug', 'needs_confirmation'],
    'description' => ['short_description', 'description', 'promo_text', 'needs_confirmation'],
    'highlights'  => ['highlights', 'selling_points', 'features', 'needs_confirmation'],
    'seo'         => ['seo_title', 'meta_description', 'keywords', 'image_alt', 'needs_confirmation'],
    'tags'        => ['tags', 'labels', 'needs_confirmation'],
    'specs'       => ['clothing_type', 'style', 'fabric', 'fabric_confidence', 'color_info', 'design_details', 'embroidery_print', 'occasion', 'season', 'care', 'fit', 'needs_confirmation', 'image_observations'],
];

function ai_provider() { $p = setting('ai_provider', ''); return isset(AI_PROVIDERS[$p]) ? $p : ''; }
function ai_model() { $p = ai_provider(); return $p ? (setting('ai_model', '') ?: AI_PROVIDERS[$p]['default_model']) : ''; }
function ai_key($provider = null) { return secret_get('ai_key_' . ($provider ?: ai_provider())); }
function ai_ready() { return ai_provider() !== '' && ai_model() !== '' && ai_key() !== '' && (ai_provider() !== 'compatible' || ai_base_url() !== ''); }
/** True only when the configured model can actually read images. */
function ai_vision() {
    $p = ai_provider();
    if (!$p) return false;
    if ($p === 'compatible') return setting('ai_compatible_vision', '0') === '1';
    return (bool)AI_PROVIDERS[$p]['vision'];
}
function ai_base_url() {
    $p = ai_provider();
    $over = cs_config('ai_endpoints', []);
    if (!empty($over[$p])) return rtrim($over[$p], '/'); // test/staging override from config.php only
    switch ($p) {
        case 'anthropic': return 'https://api.anthropic.com';
        case 'openai': return 'https://api.openai.com';
        case 'gemini': return 'https://generativelanguage.googleapis.com';
        case 'compatible': $u = trim(setting('ai_base_url', '')); return preg_match('~^https://[^\s]+$~i', $u) ? rtrim($u, '/') : '';
    }
    return '';
}

// ---------------------------------------------------------------- schema
function ai_schema_properties() {
    $s = ['type' => 'string']; $a = ['type' => 'array', 'items' => ['type' => 'string']];
    return [
        'title' => $s, 'slug' => $s, 'category' => $s, 'subcategory' => $s,
        'gender' => ['type' => 'string', 'enum' => ['women', 'men', 'unisex', 'unknown']],
        'short_description' => $s, 'description' => $s, 'highlights' => $a, 'selling_points' => $a, 'features' => $a, 'promo_text' => $s,
        'clothing_type' => $s, 'style' => $s, 'fabric' => $s, 'fabric_confidence' => ['type' => 'string', 'enum' => ['stated_in_title', 'visual_guess', 'unknown']],
        'color_info' => $s, 'design_details' => $s, 'embroidery_print' => $s, 'occasion' => $s, 'season' => $s, 'care' => $s, 'fit' => $s,
        'seo_title' => $s, 'meta_description' => $s, 'keywords' => $a, 'image_alt' => $a, 'tags' => $a,
        'labels' => ['type' => 'array', 'items' => ['type' => 'string', 'enum' => ['New Arrival', 'Featured', 'Best Seller']]],
        'suggested_sizes' => $a,
        'suggested_colors' => ['type' => 'array', 'items' => ['type' => 'object', 'properties' => ['name' => $s, 'hex' => $s], 'required' => ['name', 'hex'], 'additionalProperties' => false]],
        'price_min' => ['type' => 'number'], 'price_max' => ['type' => 'number'], 'price_note' => $s,
        'needs_confirmation' => $a, 'image_observations' => $s,
    ];
}
function ai_schema($scope) {
    $all = ai_schema_properties(); $keys = AI_SCOPES[$scope];
    $props = array_intersect_key($all, array_flip($keys));
    return ['type' => 'object', 'properties' => $props, 'required' => array_keys($props), 'additionalProperties' => false];
}

// ---------------------------------------------------------------- prompt
function ai_system_prompt() {
    $store = setting('store_name', CS_BRAND);
    return <<<TXT
You write product listings for $store, a premium clothing store in Pakistan (prices in PKR). Write in clear, polished British English for an international fashion brand: confident, specific and free of hype, filler and emojis.

You will receive a product title written by the store admin and, when available, the product photos (front, back, details). Describe only what the title states or what is plainly visible in the photos.

Accuracy rules — these matter more than anything else:
- Never invent an exact fabric composition (for example "100% cotton" or "60/40"). Put a fabric in "fabric" only when the title names it, with fabric_confidence "stated_in_title". If the photos merely suggest a fabric, leave "fabric" empty, set fabric_confidence "visual_guess", and add a line to needs_confirmation such as "Fabric looks like lawn — please confirm".
- Never invent measurements, lengths in inches/cm, stock levels, available sizes, available colours, country of origin, brand authenticity or any price. Do not write "authentic", "original", "imported" or "made in …" claims.
- Never mention a price or discount inside any text field.
- Embroidery, print, colour and design details must come from what is visible. If you could not see the photos, leave visual-only fields empty and say so in needs_confirmation.
- suggested_sizes and suggested_colors are only suggestions for the admin to confirm; base colours on what is visible.
- price_min and price_max: a rough PKR range for similar products in Pakistan only when you have enough information, otherwise 0 and 0. Explain the basis in price_note. This is never used as the real price.
- care: only general, safe advice that follows from a fabric stated in the title; otherwise empty.
- category and subcategory must be chosen exactly from the store's category list provided, or left empty.
- If you are unsure of anything, leave it empty and add a short note to needs_confirmation.

Style rules:
- title: an improved, specific product title (max 90 characters), e.g. "Premium Embroidered Lawn 3-Piece Suit". Keep any fabric/piece count stated by the admin.
- slug: lowercase words joined by hyphens.
- short_description: one or two sentences (max 300 characters).
- description: 2–4 short paragraphs separated by a blank line.
- highlights, selling_points, features: 3–6 short items each, no trailing full stops.
- seo_title: max 60 characters. meta_description: 140–160 characters.
- keywords: 6–12 search phrases shoppers would type. tags: 3–8 collection tags (e.g. "Lawn Collection", "Eid Edit").
- image_alt: one concise alt text per photo, in the order given (empty list if no photos were seen).
- image_observations: one or two sentences on what you actually saw in the photos (or "No photos were provided to the model").
TXT;
}
function ai_user_prompt($title, $scope, $imgCount, $vision, array $current) {
    $cats = q_all('SELECT c.name, p.name AS parent FROM categories c LEFT JOIN categories p ON p.id = c.parent_id WHERE c.is_active = 1 ORDER BY c.sort_order, c.name');
    $catList = implode('; ', array_map(function ($c) { return $c['parent'] ? $c['name'] . ' (under ' . $c['parent'] . ')' : $c['name']; }, $cats)) ?: '(no categories yet)';
    $t = "Admin's product title: " . $title . "\n";
    $t .= $vision && $imgCount ? "$imgCount product photo(s) are attached, in order.\n" : "No photos are available to you for this request. Do not describe visual details you cannot know.\n";
    $t .= "Store categories: $catList\n";
    if (trim((string)($current['owner_brief'] ?? '')) !== '') {
        $t .= "The shopkeeper wrote this note about the product (it may be in Roman Urdu — understand it, but write the final listing in polished English). Use the facts it states (e.g. a fabric or piece count it names counts as stated by the admin); do not invent beyond it:\n\"\"\"\n" . mb_substr(trim((string)$current['owner_brief']), 0, 2000) . "\n\"\"\"\n";
    }
    $ctx = array_filter(['Current short description' => $current['short_description'] ?? '', 'Current description' => $current['description'] ?? '', 'Fabric confirmed by admin' => $current['fabric'] ?? '',
                         'Department' => $current['gender'] ?? '', 'Clothing type' => $current['clothing_type'] ?? '']);
    foreach ($ctx as $k => $v) $t .= "$k: " . mb_substr((string)$v, 0, 1500) . "\n";
    if ($scope !== 'all') $t .= "\nTask: regenerate only these fields: " . implode(', ', array_diff(AI_SCOPES[$scope], ['needs_confirmation'])) . ". Improve on the current text where it exists.\n";
    $t .= "\nReturn only a JSON object with exactly these keys: " . implode(', ', AI_SCOPES[$scope]) . '.';
    return $t;
}

// ---------------------------------------------------------------- images
/** Loads stored product images, downsized to ≤1024px JPEG, as [mime, base64]. */
function ai_load_images(array $paths, $max = 4) {
    $out = [];
    foreach (array_slice($paths, 0, $max) as $p) {
        if (strpos($p, '..') !== false) continue;
        $f = CS_ROOT . '/' . ltrim($p, '/');
        if (!is_file($f)) continue;
        $data = @file_get_contents($f);
        if ($data === false) continue;
        if (function_exists('imagecreatefromstring') && ($src = @imagecreatefromstring($data))) {
            $w = imagesx($src); $h = imagesy($src); $s = min(1, 1024 / max($w, $h));
            $dst = imagecreatetruecolor(max(1, (int)($w * $s)), max(1, (int)($h * $s)));
            imagefill($dst, 0, 0, imagecolorallocate($dst, 255, 255, 255));
            imagecopyresampled($dst, $src, 0, 0, 0, 0, imagesx($dst), imagesy($dst), $w, $h);
            ob_start(); imagejpeg($dst, null, 85); $data = ob_get_clean();
            imagedestroy($src); imagedestroy($dst);
            $out[] = ['image/jpeg', base64_encode($data)];
        } else {
            $mime = (new finfo(FILEINFO_MIME_TYPE))->buffer($data);
            if (in_array($mime, ['image/jpeg', 'image/png', 'image/webp'], true)) $out[] = [$mime, base64_encode($data)];
        }
    }
    return $out;
}

// ---------------------------------------------------------------- HTTP
function ai_http($url, array $headers, array $body, $timeout = 150) {
    if (!function_exists('curl_init')) throw new RuntimeException('The PHP cURL extension is required for AI features. Enable it in cPanel → Select PHP Version → Extensions.');
    $ch = curl_init($url);
    $h = ['Content-Type: application/json'];
    foreach ($headers as $k => $v) $h[] = "$k: $v";
    curl_setopt_array($ch, [CURLOPT_POST => true, CURLOPT_POSTFIELDS => json_encode($body, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE), CURLOPT_HTTPHEADER => $h,
        CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => $timeout, CURLOPT_CONNECTTIMEOUT => 15]);
    $raw = curl_exec($ch);
    $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $cerr = curl_error($ch);
    curl_close($ch);
    if ($raw === false) throw new RuntimeException('Could not reach the AI service (' . ($cerr ?: 'network error') . '). Check your internet connection and try again.');
    $json = json_decode($raw, true);
    if ($code >= 400 || !is_array($json)) {
        $msg = is_array($json) ? ($json['error']['message'] ?? ($json['error'][0]['message'] ?? ($json['message'] ?? ''))) : '';
        $nice = [401 => 'The AI provider rejected the API key. Check it in Settings → AI.', 403 => 'This API key is not allowed to use that model.', 404 => 'The AI model or endpoint was not found. Check the model name in Settings → AI.',
                 429 => 'The AI provider is rate-limiting or your account is out of credit. Wait a minute and try again.', 529 => 'The AI service is overloaded right now. Please try again shortly.'];
        $base = $nice[$code] ?? ($code >= 500 ? 'The AI service had a temporary problem (HTTP ' . $code . '). Please try again.' : 'The AI request failed (HTTP ' . $code . ').');
        throw new RuntimeException($base . ($msg !== '' ? ' Provider says: ' . mb_substr(strip_tags((string)$msg), 0, 240) : ''));
    }
    return $json;
}
function ai_anthropic_modern($model) { return (bool)preg_match('/^claude-(opus|sonnet|haiku|fable|mythos)-5/', $model); }

/** Sends one request to the configured provider; returns [decoded JSON object, model name]. */
function ai_call($system, $userText, array $images, $schema, $maxTokens = 8000) {
    $p = ai_provider(); $model = ai_model(); $key = ai_key(); $base = ai_base_url();
    if (!ai_ready()) throw new RuntimeException('AI is not set up yet. Choose a provider and add an API key in Settings → AI.');
    if ($p === 'anthropic') {
        $content = [];
        foreach ($images as $img) $content[] = ['type' => 'image', 'source' => ['type' => 'base64', 'media_type' => $img[0], 'data' => $img[1]]];
        $content[] = ['type' => 'text', 'text' => $userText];
        $body = ['model' => $model, 'max_tokens' => $maxTokens, 'system' => $system, 'messages' => [['role' => 'user', 'content' => $content]]];
        $headers = ['x-api-key' => $key, 'anthropic-version' => '2026-10-21'];
        if (ai_anthropic_modern($model)) {
            $body['output_config'] = ['effort' => 'medium'] + ($schema ? ['format' => ['type' => 'json_schema', 'schema' => $schema]] : []);
            if (preg_match('/^claude-(opus-5|sonnet-5-5|fable-5-[12])/', $model)) { $body['fallbacks'] = 'default'; $headers['anthropic-beta'] = 'server-side-fallback-2026-07-01'; }
        }
        $r = ai_http($base . '/v1/messages', $headers, $body);
        if (($r['stop_reason'] ?? '') === 'refusal') throw new RuntimeException('The AI declined this request. Try rewording the title, or fill this section manually.');
        if (($r['stop_reason'] ?? '') === 'max_tokens') throw new RuntimeException('The AI response was cut off before it finished. Please try again.');
        $text = '';
        foreach ($r['content'] ?? [] as $b) if (($b['type'] ?? '') === 'text') { $text .= $b['text']; }
        return [ai_parse_json($text), $r['model'] ?? $model];
    }
    if ($p === 'gemini') {
        $parts = [];
        foreach ($images as $img) $parts[] = ['inline_data' => ['mime_type' => $img[0], 'data' => $img[1]]];
        $parts[] = ['text' => $userText];
        $r = ai_http($base . '/v1beta/models/' . rawurlencode($model) . ':generateContent', ['x-goog-api-key' => $key],
            ['systemInstruction' => ['parts' => [['text' => $system]]], 'contents' => [['role' => 'user', 'parts' => $parts]], 'generationConfig' => ['responseMimeType' => 'application/json', 'maxOutputTokens' => $maxTokens]]);
        $text = '';
        foreach ($r['candidates'][0]['content']['parts'] ?? [] as $pt) $text .= $pt['text'] ?? '';
        if ($text === '') throw new RuntimeException('The AI returned no content (' . ($r['candidates'][0]['finishReason'] ?? ($r['promptFeedback']['blockReason'] ?? 'unknown reason')) . ').');
        return [ai_parse_json($text), $model];
    }
    // openai + compatible
    $content = [['type' => 'text', 'text' => $userText]];
    foreach ($images as $img) $content[] = ['type' => 'image_url', 'image_url' => ['url' => 'data:' . $img[0] . ';base64,' . $img[1]]];
    $body = ['model' => $model, 'messages' => [['role' => 'system', 'content' => $system], ['role' => 'user', 'content' => $images ? $content : $userText]], 'response_format' => ['type' => 'json_object']];
    $url = $base . (preg_match('~/v\d+$~', $base) ? '' : '/v1') . '/chat/completions';
    $r = ai_http($url, ['Authorization' => 'Bearer ' . $key], $body);
    $choice = $r['choices'][0] ?? [];
    if (($choice['finish_reason'] ?? '') === 'length') throw new RuntimeException('The AI response was cut off before it finished. Please try again.');
    return [ai_parse_json((string)($choice['message']['content'] ?? '')), $r['model'] ?? $model];
}
function ai_parse_json($text) {
    $text = trim((string)$text);
    if (preg_match('/```(?:json)?\s*(.+?)```/s', $text, $m)) $text = trim($m[1]);
    $a = strpos($text, '{'); $b = strrpos($text, '}');
    if ($a !== false && $b !== false) $text = substr($text, $a, $b - $a + 1);
    $j = json_decode($text, true);
    if (!is_array($j)) throw new RuntimeException('The AI returned a response that could not be read. Please try again.');
    return $j;
}

/** Connection test: a tiny request. Returns a success message or throws. */
function ai_test_connection() {
    [$j, $model] = ai_call('Reply with a JSON object {"ok": true}.', 'Connection test. Reply {"ok": true}.', [], ['type' => 'object', 'properties' => ['ok' => ['type' => 'boolean']], 'required' => ['ok'], 'additionalProperties' => false], 400);
    return 'Connected to ' . AI_PROVIDERS[ai_provider()]['label'] . ' (' . $model . ').' . (ai_vision() ? ' This model can read product photos.' : ' This model works from the title only — it cannot read photos.');
}

// ---------------------------------------------------------------- generation
/**
 * Generates content for a product. $scope limits which fields come back.
 * Returns ['fields' => clean values, 'meta' => [model, analyzed_images, image_count, scope]].
 */
function ai_generate($title, array $imagePaths, $scope = 'all', array $current = []) {
    if (!isset(AI_SCOPES[$scope])) throw new RuntimeException('Unknown AI action.');
    $title = trim((string)$title);
    if (mb_strlen($title) < 3) throw new RuntimeException('Enter a product title first.');
    $vision = ai_vision();
    $images = $vision ? ai_load_images($imagePaths, (int)setting('ai_max_images', '4') ?: 4) : [];
    [$raw, $model] = ai_call(ai_system_prompt(), ai_user_prompt($title, $scope, count($images), $vision && $images, $current), $images, ai_schema($scope));
    $clean = ai_sanitize($raw, $scope, (bool)$images);
    return ['fields' => $clean, 'meta' => ['model' => $model, 'provider' => ai_provider(), 'analyzed_images' => (bool)$images, 'image_count' => count($images), 'scope' => $scope]];
}

/** Enforces the accuracy rules on whatever the model returned. */
function ai_sanitize(array $r, $scope, $sawImages, $confirmedFabric = '') {
    $out = []; $notes = [];
    $str = function ($v, $max) { return is_string($v) ? mb_substr(trim(preg_replace('/[ \t]+/', ' ', str_replace("\r", '', $v))), 0, $max) : ''; };
    $list = function ($v, $n, $max) use ($str) { $o = []; foreach (is_array($v) ? $v : [] as $x) { $x = rtrim($str($x, $max), '.'); if ($x !== '' && !in_array($x, $o, true)) $o[] = $x; } return array_slice($o, 0, $n); };
    // Remove sentences that claim things the AI cannot know: prices, measurements, origin, authenticity, composition.
    $risky = '/(\bRs[.\x{2024}]?\s?\d|\brupees?\b|\bPKR\b|\$\s?\d|\b\d+\s?%|\b\d+(\.\d+)?\s?(cm|mm|inch|inches|in\.|yards?|metres?|meters?)\b|\bauthentic\b|\bgenuine\b|\boriginal brand\b|\bimported\b|\bmade in (the )?(pakistan|india|china|italy|turkey|bangladesh|uk|usa|europe|japan|korea)\b|\b(in|out of) stock\b|\blimited stock\b|\b\d{1,3}\s?\/\s?\d{1,3}\s+(blend|mix|ratio)\b)/iu';
    $guard = function ($text) use ($risky, &$notes) {
        // "Rs. 4,999" / "approx. 5" must not be split into separate sentences at the abbreviation's dot.
        $text = preg_replace('/\b(Rs|PKR|approx|apprx|vs|inc|incl|e\.g|i\.e)\./iu', "$1\u{2024}", $text);
        $keep = []; $removed = false;
        foreach (preg_split('/(\n\s*\n)/', $text) as $para) {
            $sent = preg_split('/(?<=[.!?])\s+/u', trim($para));
            $ok = array_filter($sent, function ($s) use ($risky, &$removed) { if (preg_match($risky, $s)) { $removed = true; return false; } return true; });
            if ($ok) $keep[] = implode(' ', $ok);
        }
        if ($removed) $notes['risky'] = 'Some AI sentences mentioning prices, measurements, stock, origin or composition were removed automatically.';
        return str_replace("\u{2024}", '.', implode("\n\n", $keep));
    };
    $want = array_flip(AI_SCOPES[$scope]);
    if (isset($want['title'])) { $out['title'] = $str($r['title'] ?? '', 120); $out['title'] = trim(preg_replace($risky, '', $out['title'])); }
    if (isset($want['slug'])) $out['slug'] = slugify($r['slug'] ?? ($out['title'] ?? ''));
    if (isset($want['category'])) { $out['category'] = $str($r['category'] ?? '', 100); $out['subcategory'] = $str($r['subcategory'] ?? '', 100); }
    if (isset($want['gender'])) $out['gender'] = in_array($r['gender'] ?? '', ['women', 'men', 'unisex'], true) ? $r['gender'] : '';
    foreach (['short_description' => 400, 'description' => 4000, 'promo_text' => 300, 'meta_description' => 300, 'seo_title' => 180] as $k => $max)
        if (isset($want[$k])) $out[$k] = $guard($str($r[$k] ?? '', $max));
    foreach (['highlights', 'selling_points', 'features'] as $k) if (isset($want[$k])) $out[$k] = array_values(array_filter(array_map($guard, $list($r[$k] ?? [], 8, 160))));
    foreach (['keywords' => 15, 'tags' => 10] as $k => $n) if (isset($want[$k])) $out[$k] = $list($r[$k] ?? [], $n, 60);
    if (isset($want['labels'])) $out['labels'] = array_values(array_intersect($list($r['labels'] ?? [], 3, 20), ['New Arrival', 'Featured', 'Best Seller']));
    if (isset($want['image_alt'])) $out['image_alt'] = $sawImages ? $list($r['image_alt'] ?? [], 12, 200) : [];
    if (isset($want['clothing_type'])) {
        foreach (['clothing_type' => 80, 'style' => 120, 'color_info' => 200, 'design_details' => 400, 'embroidery_print' => 400, 'occasion' => 120, 'season' => 60, 'fit' => 200, 'care' => 400] as $k => $max) $out[$k] = $guard($str($r[$k] ?? '', $max));
        // Fabric: only a fabric named in the title is accepted; a visual guess becomes a note for the admin.
        $fab = $str($r['fabric'] ?? '', 200); $conf = $r['fabric_confidence'] ?? 'unknown';
        if ($fab !== '' && (preg_match('/\d/', $fab) || $conf !== 'stated_in_title')) { $notes['fabric'] = 'Fabric looks like "' . trim(preg_replace('/[\d%\/]+/', '', $fab)) . '" — please confirm the actual fabric.'; $fab = ''; }
        $out['fabric'] = $fab; $out['fabric_confidence'] = in_array($conf, ['stated_in_title', 'visual_guess', 'unknown'], true) ? $conf : 'unknown';
        if ($fab === '' && trim((string)$confirmedFabric) === '') $out['care'] = ''; // care advice without a confirmed fabric would be a guess
        if (!$sawImages) { foreach (['color_info', 'design_details', 'embroidery_print'] as $k) $out[$k] = ''; $notes['noimg'] = 'The AI did not see the photos, so colour, design and embroidery details were left empty.'; }
        $out['image_observations'] = $sawImages ? $str($r['image_observations'] ?? '', 400) : 'No photos were provided to the model.';
    }
    if (isset($want['suggested_sizes'])) {
        $out['suggested_sizes'] = $list($r['suggested_sizes'] ?? [], 10, 20);
        $cols = [];
        foreach (is_array($r['suggested_colors'] ?? null) ? $r['suggested_colors'] : [] as $c) {
            $n = $str($c['name'] ?? '', 40); if ($n === '') continue;
            $cols[] = ['name' => $n, 'hex' => preg_match('/^#[0-9a-fA-F]{6}$/', $c['hex'] ?? '') ? strtoupper($c['hex']) : '#A99B8C'];
        }
        $out['suggested_colors'] = $sawImages ? array_slice($cols, 0, 8) : [];
        $min = (float)($r['price_min'] ?? 0); $max = (float)($r['price_max'] ?? 0);
        $out['price_min'] = $min > 0 && $max >= $min ? round($min, -1) : 0; $out['price_max'] = $min > 0 && $max >= $min ? round($max, -1) : 0;
        $out['price_note'] = $str($r['price_note'] ?? '', 300);
    }
    $out['needs_confirmation'] = array_values(array_unique(array_merge($list($r['needs_confirmation'] ?? [], 10, 200), array_values($notes))));
    return $out;
}
