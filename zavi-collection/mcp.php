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
require __DIR__ . '/app/claude-tools.php';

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
