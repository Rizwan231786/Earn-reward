<?php
// Server check — open /check.php in the browser to see why the store might not start.
// Shows no passwords. Safe to delete once the store works.
header('Content-Type: text/html; charset=utf-8');
header('X-Robots-Tag: noindex');
$rows = [];
$add = function ($label, $ok, $detail) use (&$rows) { $rows[] = [$label, $ok, $detail]; };
$add('PHP version', PHP_VERSION_ID >= 70300, PHP_VERSION . (PHP_VERSION_ID >= 80100 ? '' : ' — choose PHP 8.1+ in cPanel → Select PHP Version'));
foreach (['pdo_mysql' => 'database', 'mbstring' => 'text handling', 'gd' => 'image uploads', 'fileinfo' => 'upload safety', 'json' => 'data', 'session' => 'logins', 'curl' => 'the AI product writer'] as $ext => $why)
    $add("PHP extension: $ext", extension_loaded($ext), extension_loaded($ext) ? 'enabled' : "missing — needed for $why. Enable it in cPanel → Select PHP Version → Extensions");
foreach (['config', 'uploads', 'uploads/products', 'uploads/banners', 'uploads/categories', 'uploads/site'] as $d)
    $add("Writable folder: $d", is_dir(__DIR__ . "/$d") && is_writable(__DIR__ . "/$d"), is_dir(__DIR__ . "/$d") ? (is_writable(__DIR__ . "/$d") ? 'ok' : 'not writable — set permissions to 755') : 'folder missing — re-extract the zip');
foreach (['index.php', 'admin.php', 'live-edit.php', 'app/core.php', 'app/ai.php', 'app/mail.php', 'app/admin-products.php', 'config/config.php', 'install/schema.sql', 'assets/css/store.css', '.htaccess'] as $f)
    $add("File: $f", is_file(__DIR__ . "/$f"), is_file(__DIR__ . "/$f") ? 'present' : 'missing — re-extract the zip (enable "show hidden files" for .htaccess)');
$db = 'not checked';
$dbOk = false;
if (extension_loaded('pdo_mysql') && is_file(__DIR__ . '/config/config.php')) {
    $cfg = (require __DIR__ . '/config/config.php')['db'];
    if (is_file(__DIR__ . '/config/database.php')) { $x = include __DIR__ . '/config/database.php'; if (is_array($x)) $cfg = array_merge($cfg, $x); }
    try {
        $pdo = new PDO("mysql:host={$cfg['host']};port={$cfg['port']};dbname={$cfg['name']};charset=utf8mb4", $cfg['user'], $cfg['pass'], [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_TIMEOUT => 5]);
        $n = (int)$pdo->query("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE()")->fetchColumn();
        $dbOk = true;
        $db = "connected to \"{$cfg['name']}\" as \"{$cfg['user']}\" — $n tables" . ($n ? '' : ' (open admin.php to install)');
    } catch (Throwable $e) {
        $db = is_file(__DIR__ . '/config/database.php') ? 'saved details do not work: ' . htmlspecialchars($e->getMessage()) : 'not set up yet — open admin.php and enter your database details (this is normal before setup)';
    }
}
$add('Database', $dbOk, $db);
?><!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Server check · ZAVI COLLECTION</title>
<style>body{font:14px/1.5 system-ui,sans-serif;background:#F1F1EF;margin:0;padding:24px;color:#1f1f1f}.b{max-width:820px;margin:0 auto;background:#fff;border-radius:12px;padding:24px}table{width:100%;border-collapse:collapse}td{padding:8px 10px;border-bottom:1px solid #eee;vertical-align:top}.ok{color:#2f6a2b;font-weight:600}.no{color:#b4372b;font-weight:600}a{color:#245fae}</style></head>
<body><div class="b"><h1 style="margin-top:0">Server check</h1>
<table><?php foreach ($rows as $r): ?><tr><td><?= htmlspecialchars($r[0]) ?></td><td class="<?= $r[1] ? 'ok' : 'no' ?>"><?= $r[1] ? '✓' : '✗' ?></td><td><?= $r[2] ?></td></tr><?php endforeach; ?></table>
<p style="margin-bottom:0">Next: <a href="admin.php">open admin.php</a> to connect the database and install. Delete <code>check.php</code> once everything works.</p></div></body></html>
