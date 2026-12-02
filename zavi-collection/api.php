<?php
// =====================================================================
//  api.php — private JSON API for the "Claude Desktop" connection (MCP)
//
//  Used only by the ZAVI COLLECTION MCP server running on the owner's PC
//  (folder claude-mcp/). Claude Desktop looks at the product photos itself
//  (with the owner's Claude subscription) and sends the content here.
//
//  Security
//   - Every request needs "Authorization: Bearer <token>". The token is
//     created in Admin → Settings → Claude Desktop and only its SHA-256
//     hash is stored. Revoking it there disconnects Claude immediately.
//   - HTTPS is required (except on localhost).
//   - The same rules as the web editor apply: AI text never overwrites the
//     admin's own text unless asked, sentences with invented prices /
//     composition are removed, and publishing still needs confirmed prices,
//     confirmed stock and a photo.
// =====================================================================
require __DIR__ . '/app/core.php';
require __DIR__ . '/live-edit.php';
require __DIR__ . '/app/admin-products.php';
require __DIR__ . '/app/store-api.php';

header('X-Robots-Tag: noindex');
function api_out($data, $code = 200) { json_out($data, $code); }
try {
    if (cs_install_state() !== 'ok') api_fail('The store is not installed yet.', 503);
    $host = strtolower(preg_replace('/:\d+$/', '', $_SERVER['HTTP_HOST'] ?? ''));
    if (!cs_is_https() && !in_array($host, ['localhost', '127.0.0.1', '::1'], true)) api_fail('Use https:// for the store address.', 403);
    $auth = $_SERVER['HTTP_AUTHORIZATION'] ?? ($_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ?? ($_SERVER['HTTP_X_ZAVI_TOKEN'] ?? ''));
    $admin = store_api_auth(preg_replace('/^Bearer\s+/i', '', (string)$auth));
    $in = $_POST;
    if (stripos($_SERVER['CONTENT_TYPE'] ?? '', 'application/json') !== false) { $j = json_decode(file_get_contents('php://input'), true); if (is_array($j)) $in = $j; }
    $in += $_GET;
    api_out(store_api_call(preg_replace('/[^a-z_]/', '', (string)($in['action'] ?? '')), $in, $admin));
} catch (StoreApiError $e) {
    if (db()->inTransaction()) db()->rollBack();
    api_out(['ok' => false, 'error' => $e->getMessage()], $e->getCode() ?: 422);
} catch (RuntimeException $e) {
    if (db()->inTransaction()) db()->rollBack();
    api_out(['ok' => false, 'error' => $e->getMessage()], 422);
} catch (Throwable $e) {
    if (db()->inTransaction()) db()->rollBack();
    error_log('[api] ' . $e->getMessage() . ' @ ' . $e->getFile() . ':' . $e->getLine());
    api_out(['ok' => false, 'error' => 'Server error. Nothing was lost — please try again.'], 500);
}
