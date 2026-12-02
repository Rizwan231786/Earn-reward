<?php
// ============================================================
//  ZAVI COLLECTION - first-run installer (shown by admin.php)
//  Asks for the MySQL details + your own admin username/password,
//  tests the connection, creates clothing_store_db tables and saves
//  everything to store/config.local.php. After that the installer
//  is switched off and the normal Germanyshop admin login is used.
// ============================================================
if (defined('ZV_INSTALLER')) return;
define('ZV_INSTALLER', 1);
require_once __DIR__ . '/lib.php';

function zv_local_cfg_file() { return __DIR__ . '/config.local.php'; }
function zv_installed() { return is_file(dirname(ZV_ROOT) . '/zavi-config.php') || is_file(zv_local_cfg_file()); }

// Login check used by admin.php: installer credentials when set, otherwise the old $ADMIN_PASS / $STAFF_PASS
function zv_login_ok($role, $user, $pw, $fallbackPass) {
    $c = zv_cfg();
    $user = strtolower(trim((string)$user));
    if ($role === 'admin') {
        if (!empty($c['admin_hash'])) {
            $u = strtolower(isset($c['admin_user']) ? $c['admin_user'] : 'admin');
            return ($user === '' || $user === $u) && password_verify((string)$pw, $c['admin_hash']);
        }
        return $fallbackPass !== '' && hash_equals((string)$fallbackPass, (string)$pw) && ($user === '' || $user === 'admin');
    }
    if (array_key_exists('staff_hash', $c)) {                   // installer used: staff only if a staff password was set
        return !empty($c['staff_hash']) && ($user === '' || $user === 'staff') && password_verify((string)$pw, $c['staff_hash']);
    }
    return $fallbackPass !== '' && hash_equals((string)$fallbackPass, (string)$pw) && ($user === '' || $user === 'staff');
}

function zv_install_gate() {
    if (zv_installed()) return;
    if (isset($_GET['order']) || (isset($_POST['action']) && $_POST['action'] !== '')) return;   // public order pages keep working
    $err = ''; $v = array('host' => 'localhost', 'port' => '3306', 'name' => 'clothing_store_db', 'user' => '', 'admin_user' => 'admin');
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['zv_install'])) {
        foreach (array('host', 'port', 'name', 'user', 'admin_user') as $k) $v[$k] = trim((string)(isset($_POST[$k]) ? $_POST[$k] : ''));
        $pass = (string)(isset($_POST['pass']) ? $_POST['pass'] : '');
        $ap = (string)(isset($_POST['admin_pass']) ? $_POST['admin_pass'] : ''); $ap2 = (string)(isset($_POST['admin_pass2']) ? $_POST['admin_pass2'] : '');
        $sp = (string)(isset($_POST['staff_pass']) ? $_POST['staff_pass'] : '');
        if (empty($_SESSION['zv_inst_tok']) || !hash_equals($_SESSION['zv_inst_tok'], (string)(isset($_POST['tok']) ? $_POST['tok'] : ''))) $err = 'Page purana ho gaya - dobara try karein.';
        elseif ($v['host'] === '' || $v['name'] === '' || $v['user'] === '') $err = 'Database host, naam aur user zaroori hain.';
        elseif (!preg_match('/^[A-Za-z0-9_$-]{1,64}$/', $v['name'])) $err = 'Database naam mein sirf letters, numbers aur _ ho sakte hain.';
        elseif (!preg_match('/^[a-z0-9_.-]{3,30}$/i', $v['admin_user'])) $err = 'Admin username 3-30 letters/numbers.';
        elseif (strlen($ap) < 8) $err = 'Admin password kam az kam 8 characters.';
        elseif ($ap !== $ap2) $err = 'Dono admin passwords same nahi hain.';
        elseif ($sp !== '' && strlen($sp) < 8) $err = 'Staff password kam az kam 8 characters (ya khali chhorein).';
        else {
            $opt = array(PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC, PDO::ATTR_TIMEOUT => 8);
            $dsn = 'mysql:host=' . $v['host'] . ';port=' . (int)$v['port'] . ';charset=utf8mb4';
            try {
                try { $pdo = new PDO($dsn . ';dbname=' . $v['name'], $v['user'], $pass, $opt); }
                catch (PDOException $e) {
                    if (strpos($e->getMessage(), 'Unknown database') === false) throw $e;
                    $tmp = new PDO($dsn, $v['user'], $pass, $opt);       // try to create it (works on VPS / XAMPP)
                    $tmp->exec('CREATE DATABASE `' . $v['name'] . '` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
                    $pdo = new PDO($dsn . ';dbname=' . $v['name'], $v['user'], $pass, $opt);
                }
                zv_schema($pdo);
                $cfg = array('db_host' => $v['host'], 'db_port' => (int)$v['port'], 'db_name' => $v['name'], 'db_user' => $v['user'], 'db_pass' => $pass,
                    'auto_create_db' => false, 'admin_user' => strtolower($v['admin_user']), 'admin_hash' => password_hash($ap, PASSWORD_DEFAULT),
                    'staff_hash' => $sp !== '' ? password_hash($sp, PASSWORD_DEFAULT) : '', 'installed_at' => date('Y-m-d H:i:s'),
                    'api_token' => bin2hex(random_bytes(24)), 'staff_token' => bin2hex(random_bytes(24)));
                $php = "<?php\n// ZAVI COLLECTION settings written by the installer on " . $cfg['installed_at'] . ".\n// Keep this file private. Delete it only if you want to run the installer again.\nreturn " . var_export($cfg, true) . ";\n";
                if (@file_put_contents(zv_local_cfg_file(), $php, LOCK_EX) === false) {
                    $err = 'Database theek hai, lekin store/ folder mein file save nahi ho saki. File Manager se store/config.local.php banayein aur ye text paste karein:';
                    $manual = $php;
                } else {
                    @chmod(zv_local_cfg_file(), 0640);
                    session_regenerate_id(true);
                    $_SESSION['gs_admin'] = true; $_SESSION['gs_role'] = 'admin'; $_SESSION['gs_name'] = 'Admin';
                    header('Location: ' . strtok($_SERVER['REQUEST_URI'], '?') . '?installed=1'); exit;
                }
            } catch (PDOException $e) {
                $m = $e->getMessage();
                if (stripos($m, 'Access denied') !== false) $err = 'Database user ya password galat hai, ya is user ko is database ki permission nahi. cPanel > MySQL Databases mein user ko database se "ALL PRIVILEGES" ke saath add karein.';
                elseif (stripos($m, 'Unknown database') !== false || stripos($m, 'CREATE') !== false) $err = 'Database "' . $v['name'] . '" nahi mila aur bana bhi nahi saka. cPanel > MySQL Databases mein pehle database banayein (aksar naam cpaneluser_clothing_store_db hota hai), phir wahi naam yahan likhein.';
                elseif (stripos($m, 'could not find driver') !== false) $err = 'Server par PHP ka pdo_mysql extension band hai. Hosting panel > PHP Extensions mein pdo_mysql on karein.';
                elseif (stripos($m, 'getaddrinfo') !== false || stripos($m, 'Connection refused') !== false || stripos($m, 'timed out') !== false || stripos($m, "Can't connect") !== false) $err = 'Database server se connect nahi ho saka. Host aksar "localhost" hota hai.';
                else $err = 'Database error: ' . $m;
            }
        }
    }
    if (empty($_SESSION['zv_inst_tok'])) $_SESSION['zv_inst_tok'] = bin2hex(random_bytes(16));
    $h = function ($s) { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); };
    header('Content-Type: text/html; charset=utf-8');
    ?><!DOCTYPE html>
<html lang="en"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="robots" content="noindex">
<title>Setup - ZAVI COLLECTION</title>
<style>
*{box-sizing:border-box;margin:0;padding:0}
body{font-family:-apple-system,"Segoe UI",Roboto,sans-serif;background:linear-gradient(135deg,#667eea,#764ba2);min-height:100vh;display:flex;align-items:center;justify-content:center;padding:24px 14px;color:#1f2937}
.box{background:#fff;border-radius:18px;box-shadow:0 20px 60px rgba(0,0,0,.25);width:100%;max-width:520px;padding:28px 26px}
h1{font-size:22px;margin-bottom:4px}.sub{color:#6b7280;font-size:13.5px;margin-bottom:18px}
h2{font-size:13px;text-transform:uppercase;letter-spacing:.5px;color:#667eea;margin:18px 0 10px}
label{display:block;font-size:12px;font-weight:700;color:#4b5563;margin-bottom:10px}
input{display:block;width:100%;margin-top:5px;padding:11px 12px;border:1.5px solid #e5e7eb;border-radius:10px;font-size:15px;outline:0}
input:focus{border-color:#667eea}
.row{display:grid;grid-template-columns:2fr 1fr;gap:10px}
.hint{font-size:11.5px;color:#6b7280;font-weight:400;margin-top:4px}
.err{background:#fef2f2;border:1px solid #fecaca;color:#991b1b;border-radius:10px;padding:11px 12px;font-size:13px;margin-bottom:14px}
pre{white-space:pre-wrap;word-break:break-all;background:#111827;color:#e5e7eb;padding:10px;border-radius:8px;font-size:11px;margin-top:8px}
button{width:100%;margin-top:16px;padding:14px;border:0;border-radius:12px;background:linear-gradient(135deg,#667eea,#764ba2);color:#fff;font-size:15px;font-weight:700;cursor:pointer}
.steps{background:#f5f3ff;border-radius:10px;padding:11px 13px;font-size:12.5px;color:#4c1d95;line-height:1.6}
</style></head><body>
<form class="box" method="post" autocomplete="off">
  <h1>ZAVI COLLECTION - Setup</h1>
  <p class="sub">Ek dafa ki setting: database connect karein aur apna admin login banayein.</p>
  <?php if ($err): ?><div class="err"><?= $h($err) ?><?php if (!empty($manual)): ?><pre><?= $h($manual) ?></pre><?php endif; ?></div><?php endif; ?>
  <div class="steps"><b>cPanel par:</b> MySQL Databases &rarr; naya database banayein &rarr; naya user banayein &rarr; user ko database mein "ALL PRIVILEGES" ke saath add karein. Phir wahi details neeche likhein.</div>
  <h2>1. Database (MySQL)</h2>
  <div class="row"><label>Host<input name="host" value="<?= $h($v['host']) ?>" required></label><label>Port<input name="port" value="<?= $h($v['port']) ?>" inputmode="numeric"></label></div>
  <label>Database name<input name="name" value="<?= $h($v['name']) ?>" required><div class="hint">cPanel par aksar: cpaneluser_clothing_store_db</div></label>
  <label>Database user<input name="user" value="<?= $h($v['user']) ?>" required autocomplete="off"></label>
  <label>Database password<input name="pass" type="password" autocomplete="new-password"></label>
  <h2>2. Admin login (admin.php)</h2>
  <label>Admin username<input name="admin_user" value="<?= $h($v['admin_user']) ?>" required></label>
  <label>Admin password (min 8)<input name="admin_pass" type="password" minlength="8" required autocomplete="new-password"></label>
  <label>Admin password dobara<input name="admin_pass2" type="password" minlength="8" required autocomplete="new-password"></label>
  <label>Staff password (optional)<input name="staff_pass" type="password" autocomplete="new-password"><div class="hint">Staff "staff" username se sirf Orders dekh sakega. Khali chhorein to staff login band.</div></label>
  <input type="hidden" name="tok" value="<?= $h($_SESSION['zv_inst_tok']) ?>"><input type="hidden" name="zv_install" value="1">
  <button type="submit">Install &amp; Login</button>
</form></body></html>
<?php exit;
}
