<?php
// =====================================================================
//  app/claude-panel.php — Claude chat built into the admin (side panel)
//
//  The owner chats with Claude inside the admin: "is product ko complete
//  karo", "pending orders dikhao"… Claude uses the same store tools and
//  safety rules as the connector (app/claude-tools.php).
//
//  - Uses the Anthropic API key from Settings → AI (a website can only reach
//    Claude through the API; claude.ai itself cannot be embedded).
//  - One request = one step (one Claude reply + its tool calls), so each
//    request stays well under shared-hosting time limits. The browser keeps
//    asking for the next step until Claude has finished.
//  - The conversation is kept append-only (Claude's thinking and tool
//    history must be sent back unchanged) in the private folder, one file
//    per admin. "New chat" starts a fresh file.
// =====================================================================
if (!defined('CS_CORE')) exit;
require_once __DIR__ . '/claude-tools.php';

const CP_MAX_STEPS = 14;          // tool rounds per message before Claude must answer
const CP_MAX_BYTES = 6000000;     // a very long chat starts fresh automatically

function cp_ready() { return ai_provider() === 'anthropic' && ai_key() !== ''; }
function cp_model() { return ai_provider() === 'anthropic' ? ai_model() : 'claude-opus-5-5'; }
function cp_file($aid) { return cs_private_dir() . '/claude-chat-' . (int)$aid . '.json'; }
function cp_load($aid) {
    $f = cp_file($aid);
    $d = is_file($f) ? json_decode((string)file_get_contents($f), true) : null;
    return is_array($d) ? $d + ['messages' => [], 'steps' => 0, 'changed' => []] : ['messages' => [], 'steps' => 0, 'changed' => [], 'started' => date('c')];
}
function cp_save($aid, array $chat) {
    $f = cp_file($aid);
    if (@file_put_contents($f, json_encode($chat, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), LOCK_EX) === false) throw new RuntimeException('Could not save the chat (private folder not writable).');
    @chmod($f, 0600);
}
function cp_reset($aid) { $f = cp_file($aid); if (is_file($f)) @unlink($f); }

function cp_system() {
    return mcp_instructions() . "

YOU ARE INSIDE THE STORE'S ADMIN PANEL, in a side chat next to the page the owner is looking at.
- Reply in the owner's language and script (Roman Urdu if they write Roman Urdu, otherwise English). Keep replies short and practical; use short bullet lists.
- Product text you WRITE into the store stays in polished British English (see STYLE).
- When the owner says \"this product\" / \"is product\", use the product in the page context line.
- Photos: the owner uploads them in the editor's Product Images section or with Add New Product. You cannot upload images from this chat.
- After saving content, tell the owner which sections were filled and what you still need from them (price, sizes, colours, stock).";
}
function cp_tools() {
    return array_map(function ($t) { return ['name' => $t['name'], 'description' => $t['description'], 'input_schema' => $t['inputSchema']]; }, mcp_tools());
}
const CP_LABELS = ['store_status' => 'Checked the store', 'list_categories' => 'Read the categories', 'list_products' => 'Looked up products', 'get_product' => 'Opened the product',
    'get_product_photos' => 'Looked at the photos', 'create_product_draft' => 'Created a draft product', 'add_photos_from_links' => 'Added photos from links',
    'write_product_content' => 'Saved the product content', 'update_product_section' => 'Updated a section', 'set_pricing' => 'Saved the prices', 'set_sizes_colors' => 'Saved sizes & colours',
    'set_stock' => 'Saved the stock', 'publish_product' => 'Changed the publish status', 'undo_ai_changes' => 'Undid the last AI change', 'set_photo_order' => 'Reordered the photos',
    'list_orders' => 'Looked up orders', 'get_order' => 'Opened the order', 'update_order_status' => 'Updated the order status', 'get_writing_guide' => 'Read the writing guide'];
const CP_WRITES = ['create_product_draft', 'add_photos_from_links', 'write_product_content', 'update_product_section', 'set_pricing', 'set_sizes_colors', 'set_stock', 'publish_product', 'undo_ai_changes', 'set_photo_order', 'update_order_status'];

/** Converts MCP content blocks to Anthropic tool_result content. */
function cp_result_blocks(array $content) {
    $out = [];
    foreach ($content as $c) {
        if (($c['type'] ?? '') === 'image') $out[] = ['type' => 'image', 'source' => ['type' => 'base64', 'media_type' => $c['mimeType'], 'data' => $c['data']]];
        else $out[] = ['type' => 'text', 'text' => (string)($c['text'] ?? '')];
    }
    return $out ?: [['type' => 'text', 'text' => '{}']];
}

/**
 * One step: optionally adds the owner's message, calls Claude once, runs any tools it asked for.
 * Returns ['status' => 'continue'|'done', 'text' => reply text this step, 'actions' => labels, 'changed' => product ids].
 */
function cp_step(array $admin, $userText = null, $context = '') {
    if (!cp_ready()) throw new RuntimeException('Add your Anthropic API key in Settings → AI (provider: Anthropic Claude) to use Claude here.');
    $aid = (int)$admin['id'];
    $chat = cp_load($aid);
    if (strlen(json_encode($chat['messages'])) > CP_MAX_BYTES) { $chat = ['messages' => [], 'steps' => 0, 'changed' => [], 'started' => date('c')]; }
    if ($userText !== null) {
        $userText = trim(mb_substr((string)$userText, 0, 4000));
        if ($userText === '') throw new RuntimeException('Type a message.');
        // A user message must follow a finished assistant turn; if the last turn was interrupted, close it first.
        $last = end($chat['messages']);
        if ($last && $last['role'] === 'user') throw new RuntimeException('Claude is still working on the previous message. Wait a moment, or start a new chat.');
        $ctx = trim((string)$context);
        $chat['messages'][] = ['role' => 'user', 'content' => [['type' => 'text', 'text' => ($ctx !== '' ? "⟦Page context: " . mb_substr($ctx, 0, 300) . "⟧\n" : '') . $userText]]];
        $chat['steps'] = 0; $chat['changed'] = [];
    } else {
        $last = end($chat['messages']);
        if (!$last || $last['role'] !== 'user') return ['status' => 'done', 'text' => '', 'actions' => [], 'changed' => []];
    }
    if (++$chat['steps'] > CP_MAX_STEPS) {
        cp_save($aid, $chat);
        throw new RuntimeException('Claude used too many steps for one message. Please start a new chat and ask again in smaller parts.');
    }
    $model = cp_model();
    $GLOBALS['CLAUDE_SOURCE'] = 'Claude ' . $model . ' (admin panel)';
    $body = ['model' => $model, 'max_tokens' => 16000, 'system' => cp_system(), 'tools' => cp_tools(), 'messages' => $chat['messages']];
    $headers = ['x-api-key' => ai_key(), 'anthropic-version' => '2026-10-21'];
    if (ai_anthropic_modern($model)) {
        $body['output_config'] = ['effort' => 'medium'];
        if (preg_match('/^claude-(opus-5|sonnet-5-5|fable-5-[12])/', $model)) { $body['fallbacks'] = 'default'; $headers['anthropic-beta'] = 'server-side-fallback-2026-07-01'; }
    }
    @set_time_limit(180);
    $r = ai_http(ai_base_url() . '/v1/messages', $headers, $body, 170);
    $stop = $r['stop_reason'] ?? '';
    $content = $r['content'] ?? [];
    $text = implode("\n\n", array_map(function ($b) { return $b['text']; }, array_filter($content, function ($b) { return ($b['type'] ?? '') === 'text'; })));
    if ($stop === 'refusal') {
        cp_reset($aid); // a declined turn cannot be continued; the next message starts a fresh chat
        throw new RuntimeException('Claude declined this request, so the chat was reset. Try rewording it.');
    }
    $chat['messages'][] = ['role' => 'assistant', 'content' => $content];
    $actions = [];
    if ($stop === 'tool_use') {
        $results = [];
        foreach ($content as $b) {
            if (($b['type'] ?? '') !== 'tool_use') continue;
            $name = (string)$b['name']; $input = is_array($b['input'] ?? null) ? $b['input'] : [];
            try { $blocks = cp_result_blocks(mcp_call_tool($name, $input, $admin)); $isErr = false; }
            catch (RuntimeException $e) { if (db()->inTransaction()) db()->rollBack(); $blocks = [['type' => 'text', 'text' => json_encode(['ok' => false, 'error' => $e->getMessage()], JSON_UNESCAPED_UNICODE)]]; $isErr = true; }
            catch (Throwable $e) { if (db()->inTransaction()) db()->rollBack(); error_log('[claude-panel] ' . $name . ': ' . $e->getMessage()); $blocks = [['type' => 'text', 'text' => '{"ok":false,"error":"Server error"}']]; $isErr = true; }
            $results[] = ['type' => 'tool_result', 'tool_use_id' => $b['id'], 'content' => $blocks] + ($isErr ? ['is_error' => true] : []);
            $actions[] = (CP_LABELS[$name] ?? $name) . ($isErr ? ' (failed)' : '');
            if (!$isErr && in_array($name, CP_WRITES, true)) {
                $pid = (int)($input['product_id'] ?? 0);
                if (!$pid && $name === 'create_product_draft') { $j = json_decode($blocks[0]['text'] ?? '', true); $pid = (int)($j['product_id'] ?? 0); }
                if ($pid) $chat['changed'][] = $pid;
            }
        }
        $chat['messages'][] = ['role' => 'user', 'content' => $results];
        cp_save($aid, $chat);
        return ['status' => 'continue', 'text' => $text, 'actions' => $actions, 'changed' => array_values(array_unique($chat['changed']))];
    }
    cp_save($aid, $chat);
    if ($stop === 'max_tokens') $text .= ($text !== '' ? "\n\n" : '') . '(Reply was cut short — ask Claude to continue.)';
    return ['status' => 'done', 'text' => $text, 'actions' => [], 'changed' => array_values(array_unique($chat['changed']))];
}

/** Chat history for display (text and actions only). */
function cp_history(array $admin) {
    $out = [];
    foreach (cp_load((int)$admin['id'])['messages'] as $m) {
        foreach ((array)$m['content'] as $b) {
            $t = $b['type'] ?? '';
            if ($m['role'] === 'user' && $t === 'text') $out[] = ['role' => 'user', 'text' => preg_replace('/^⟦Page context:[^⟧]*⟧\n/u', '', $b['text'])];
            elseif ($m['role'] === 'assistant' && $t === 'text' && trim($b['text']) !== '') $out[] = ['role' => 'assistant', 'text' => $b['text']];
            elseif ($m['role'] === 'assistant' && $t === 'tool_use') $out[] = ['role' => 'action', 'text' => CP_LABELS[$b['name']] ?? $b['name']];
        }
    }
    $last = cp_load((int)$admin['id'])['messages'];
    $pending = $last && end($last)['role'] === 'user';
    return ['messages' => $out, 'pending' => $pending];
}

/** Side panel markup (added to every admin page for the owner). */
function cp_panel_html($context, $contextLabel) {
    $ready = cp_ready();
    $connector = setting('claude_token_hash', '') !== '';
    ob_start(); ?>
    <aside class="cp" id="claudePanel" aria-label="Claude" hidden data-ready="<?= $ready ? '1' : '0' ?>" data-context="<?= e($context) ?>">
      <div class="cp-head">
        <span class="cp-logo" aria-hidden="true">✦</span><strong>Claude</strong>
        <span class="cp-ctx muted small" title="Claude sees which page you are on"><?= e($contextLabel) ?></span>
        <button type="button" class="btn btn-sm btn-ghost" data-cp-new title="Start a new chat"<?= $ready ? '' : ' hidden' ?>>New chat</button>
        <button type="button" class="icon-btn" data-cp-close aria-label="Close Claude">×</button>
      </div>
      <?php if ($ready): ?>
      <div class="cp-msgs" data-cp-msgs aria-live="polite"></div>
      <div class="cp-chips" data-cp-chips></div>
      <form class="cp-form" data-cp-form>
        <textarea rows="2" placeholder="Claude se poochein… e.g. is product ko complete karo" data-cp-input aria-label="Message to Claude"></textarea>
        <button class="btn btn-primary" data-cp-send>Send</button>
      </form>
      <p class="cp-foot muted">Uses your Anthropic API key · <?= e(cp_model()) ?> · Prices, stock and publishing always need your OK.</p>
      <?php else: ?>
      <div class="cp-setup">
        <p><strong>Claude inside your admin needs an Anthropic API key.</strong> A website can only talk to Claude through the API — claude.ai itself can't be placed inside another website.</p>
        <ol class="small">
          <li>Go to <strong>console.anthropic.com</strong> → Billing (add a little credit) → API Keys → Create key.</li>
          <li>Paste it in <a href="admin.php?p=settings#ai">Settings → AI</a> (provider: Anthropic Claude) and press Test connection.</li>
        </ol>
        <hr>
        <p class="small"><strong>Without an API key</strong> (uses your Claude subscription): open Claude in a window next to this page. Your request is already written — just press Send in Claude.<?= $connector ? '' : ' First create the connector in <a href="admin.php?p=settings#claude">Settings → Claude connector</a> and add it in Claude.' ?></p>
        <textarea class="cp-prompt" rows="3" data-cp-prompt><?= e($context !== '' && preg_match('/^product:(\d+)$/', $context, $m) ? 'ZAVI COLLECTION: product #' . $m[1] . ' complete karo (photos dekh kar saare sections likho, phir mujh se price, sizes, colours aur stock poochna).' : 'ZAVI COLLECTION: jo products draft mein hain unka content likh do.') ?></textarea>
        <div class="btn-row"><button type="button" class="btn btn-primary" data-cp-beside>Open Claude beside this page</button><button type="button" class="btn" data-cp-copy>Copy request</button></div>
        <p class="small muted" data-cp-watch hidden>Watching for Claude's changes… this page refreshes by itself when the product is updated.</p>
      </div>
      <?php endif; ?>
    </aside>
    <?php return ob_get_clean();
}
