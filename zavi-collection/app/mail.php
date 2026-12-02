<?php
// =====================================================================
//  app/mail.php — outgoing email for ZAVI COLLECTION
//  Transports (Admin → Settings → Email):
//    mail : PHP mail() — works on most cPanel hosts
//    smtp : any SMTP server (password stored in the private folder)
//    log  : nothing is sent; the message is saved to <private>/outbox
//           (useful while testing, or before email is configured)
//  Every attempt is recorded in the email_log table.
// =====================================================================
if (!defined('CS_CORE')) exit;

function mail_from() {
    $email = setting('mail_from_email') ?: setting('contact_email');
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) $email = 'no-reply@' . preg_replace('/^www\./', '', preg_replace('/:\d+$/', '', $_SERVER['HTTP_HOST'] ?? 'localhost'));
    return [$email, setting('mail_from_name') ?: setting('store_name', CS_BRAND)];
}

/** Sends an HTML email. Returns true when handed to the transport (or logged). Never throws. */
function mail_send($to, $subject, $html, $template = 'generic') {
    if (!filter_var($to, FILTER_VALIDATE_EMAIL)) return false;
    $subject = str_replace(["\r", "\n"], ' ', $subject);
    [$fromEmail, $fromName] = mail_from();
    $text = trim(html_entity_decode(strip_tags(preg_replace(['~<br\s*/?>~i', '~</(p|tr|h[1-6]|li|div)>~i'], ["\n", "\n"], $html)), ENT_QUOTES, 'UTF-8'));
    $boundary = 'zc' . bin2hex(random_bytes(8));
    $body = "--$boundary\r\nContent-Type: text/plain; charset=UTF-8\r\nContent-Transfer-Encoding: base64\r\n\r\n" . chunk_split(base64_encode($text))
          . "--$boundary\r\nContent-Type: text/html; charset=UTF-8\r\nContent-Transfer-Encoding: base64\r\n\r\n" . chunk_split(base64_encode($html)) . "--$boundary--\r\n";
    $encName = '=?UTF-8?B?' . base64_encode($fromName) . '?=';
    $headers = ['From' => "$encName <$fromEmail>", 'Reply-To' => setting('contact_email') ?: $fromEmail, 'MIME-Version' => '1.0',
                'Content-Type' => "multipart/alternative; boundary=\"$boundary\"", 'X-Mailer' => 'ZAVI COLLECTION store'];
    $encSubject = '=?UTF-8?B?' . base64_encode($subject) . '?=';
    $transport = setting('mail_transport', 'mail');
    $status = 'failed'; $error = null;
    try {
        if ($transport === 'log') {
            $dir = cs_private_dir() . '/outbox';
            if (!is_dir($dir)) @mkdir($dir, 0700, true);
            $raw = "To: $to\r\nSubject: $encSubject\r\nDate: " . date('r') . "\r\n";
            foreach ($headers as $k => $v) $raw .= "$k: $v\r\n";
            @file_put_contents($dir . '/' . date('Ymd-His') . '-' . $template . '-' . bin2hex(random_bytes(3)) . '.eml', $raw . "\r\n" . $body);
            $status = 'logged';
        } elseif ($transport === 'smtp') {
            smtp_send($to, $encSubject, $headers, $body, $fromEmail);
            $status = 'sent';
        } else {
            $h = ''; foreach ($headers as $k => $v) $h .= "$k: $v\r\n";
            if (!function_exists('mail') || !@mail($to, $encSubject, $body, rtrim($h), '-f' . $fromEmail)) throw new RuntimeException('PHP mail() is not available or refused the message.');
            $status = 'sent';
        }
    } catch (Throwable $e) { $error = mb_substr($e->getMessage(), 0, 500); error_log('[mail] ' . $error); }
    try { q('INSERT INTO email_log (recipient, subject, template, status, error) VALUES (?,?,?,?,?)', [$to, mb_substr($subject, 0, 255), $template, $status, $error]); } catch (Throwable $e) {}
    return $status !== 'failed';
}

/** Minimal SMTP client: STARTTLS or SSL, AUTH LOGIN. Throws on failure. */
function smtp_send($to, $subject, array $headers, $body, $from) {
    $host = setting('smtp_host'); $port = (int)setting('smtp_port', '587'); $secure = setting('smtp_secure', 'tls');
    if ($host === '') throw new RuntimeException('SMTP host is not set.');
    $remote = ($secure === 'ssl' ? 'ssl://' : 'tcp://') . $host . ':' . $port;
    $fp = @stream_socket_client($remote, $errno, $errstr, 15, STREAM_CLIENT_CONNECT, stream_context_create(['ssl' => ['verify_peer' => true, 'verify_peer_name' => true]]));
    if (!$fp) throw new RuntimeException("Could not connect to SMTP server $host:$port ($errstr).");
    stream_set_timeout($fp, 20);
    $read = function () use ($fp) { $out = ''; while (($l = fgets($fp, 515)) !== false) { $out .= $l; if (isset($l[3]) && $l[3] === ' ') break; } return $out; };
    $cmd = function ($c, $expect) use ($fp, $read) { if ($c !== null) fwrite($fp, $c . "\r\n"); $r = $read(); if ((int)substr($r, 0, 3) !== $expect) throw new RuntimeException('SMTP error: ' . trim($r)); return $r; };
    $ehlo = preg_replace('/[^A-Za-z0-9.-]/', '', $_SERVER['HTTP_HOST'] ?? 'localhost') ?: 'localhost';
    $cmd(null, 220); $cmd("EHLO $ehlo", 250);
    if ($secure === 'tls') { $cmd('STARTTLS', 220); if (!stream_socket_enable_crypto($fp, true, STREAM_CRYPTO_METHOD_TLS_CLIENT)) throw new RuntimeException('Could not start TLS with the SMTP server.'); $cmd("EHLO $ehlo", 250); }
    if (setting('smtp_user') !== '') { $cmd('AUTH LOGIN', 334); $cmd(base64_encode(setting('smtp_user')), 334); $cmd(base64_encode(secret_get('smtp_password')), 235); }
    $cmd("MAIL FROM:<$from>", 250); $cmd("RCPT TO:<$to>", 250); $cmd('DATA', 354);
    $raw = "To: <$to>\r\nSubject: $subject\r\nDate: " . date('r') . "\r\nMessage-ID: <" . bin2hex(random_bytes(10)) . "@$ehlo>\r\n";
    foreach ($headers as $k => $v) $raw .= "$k: $v\r\n";
    $data = preg_replace('/^\./m', '..', $raw . "\r\n" . $body);
    $cmd($data . "\r\n.", 250); $cmd('QUIT', 221);
    fclose($fp);
}

// ---------------------------------------------------------------- templates
/** Branded HTML wrapper used by every email. */
function mail_layout($heading, $inner, $preheader = '') {
    $store = e(setting('store_name', CS_BRAND));
    $url = e(absolute_url(route('home')));
    return '<!doctype html><html><head><meta charset="utf-8"><meta name="viewport" content="width=device-width"></head>'
         . '<body style="margin:0;background:#F7F5F0;font-family:Helvetica,Arial,sans-serif;color:#191919">'
         . '<span style="display:none;max-height:0;overflow:hidden">' . e($preheader) . '</span>'
         . '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#F7F5F0"><tr><td align="center" style="padding:32px 12px">'
         . '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="max-width:600px;background:#FFFFFF">'
         . '<tr><td align="center" style="background:#191919;padding:26px 20px"><a href="' . $url . '" style="color:#F7F5F0;text-decoration:none;font-family:Georgia,serif;font-size:22px;letter-spacing:6px">' . $store . '</a></td></tr>'
         . '<tr><td style="padding:34px 32px 10px"><h1 style="margin:0 0 16px;font-family:Georgia,serif;font-weight:normal;font-size:26px;color:#191919">' . e($heading) . '</h1>' . $inner . '</td></tr>'
         . '<tr><td style="padding:22px 32px 30px;border-top:1px solid #E9E1D7;font-size:12px;color:#6E655E;line-height:1.6">'
         . e(setting('store_name', CS_BRAND)) . (setting('contact_phone') ? ' · ' . e(setting('contact_phone')) : '') . (setting('contact_email') ? ' · ' . e(setting('contact_email')) : '')
         . '</td></tr></table></td></tr></table></body></html>';
}
function mail_btn($href, $label) {
    return '<p style="margin:26px 0"><a href="' . e($href) . '" style="display:inline-block;background:#191919;color:#F7F5F0;text-decoration:none;padding:14px 26px;font-size:12px;letter-spacing:2px;text-transform:uppercase">' . e($label) . '</a></p>';
}
function mail_order_table(array $o, array $items) {
    $h = '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="font-size:14px;border-collapse:collapse;margin:18px 0">';
    foreach ($items as $it) {
        $var = trim(($it['color_name'] ?? '') . ' / ' . ($it['size_name'] ?? ''), ' /');
        $h .= '<tr><td style="padding:10px 0;border-bottom:1px solid #E9E1D7">' . e($it['product_name']) . ($var ? '<br><span style="color:#6E655E;font-size:12px">' . e($var) . '</span>' : '') . '</td>'
            . '<td style="padding:10px 0;border-bottom:1px solid #E9E1D7;text-align:center;color:#6E655E">× ' . (int)$it['quantity'] . '</td>'
            . '<td style="padding:10px 0;border-bottom:1px solid #E9E1D7;text-align:right">' . e(money($it['line_total'])) . '</td></tr>';
    }
    $row = function ($l, $v, $b = false) { return '<tr><td colspan="2" style="padding:6px 0;' . ($b ? 'font-weight:bold' : 'color:#6E655E') . '">' . e($l) . '</td><td style="padding:6px 0;text-align:right;' . ($b ? 'font-weight:bold' : '') . '">' . e($v) . '</td></tr>'; };
    $h .= $row('Subtotal', money($o['subtotal']));
    if ((float)$o['discount'] > 0) $h .= $row('Discount' . ($o['coupon_code'] ? ' (' . $o['coupon_code'] . ')' : ''), '−' . money($o['discount']));
    $h .= $row('Delivery', (float)$o['shipping_fee'] > 0 ? money($o['shipping_fee']) : 'Free');
    $h .= $row('Total', money($o['total']), true);
    return $h . '</table>';
}
function mail_order_placed($orderId) {
    $o = q_one('SELECT * FROM orders WHERE id = ?', [(int)$orderId]);
    if (!$o) return;
    $items = q_all('SELECT * FROM order_items WHERE order_id = ?', [$o['id']]);
    $view = absolute_url(route('order', ['n' => $o['order_number'], 't' => $o['access_token']]));
    $pay = $o['payment_method'] === 'cod' ? 'Cash on delivery — please keep ' . money($o['total']) . ' ready when your parcel arrives.' : 'Bank transfer — please use order number ' . $o['order_number'] . ' as the payment reference.';
    if ($o['email']) {
        $inner = '<p style="font-size:15px;line-height:1.6">Thank you, ' . e(strtok($o['customer_name'], ' ')) . '. We have received your order <strong>' . e($o['order_number']) . '</strong> and will call or WhatsApp you on ' . e($o['phone']) . ' to confirm it.</p>'
               . mail_order_table($o, $items)
               . '<p style="font-size:14px;line-height:1.6"><strong>Delivering to</strong><br>' . e($o['customer_name']) . '<br>' . nl2br(e($o['address'])) . '<br>' . e($o['city']) . '</p>'
               . '<p style="font-size:14px;line-height:1.6"><strong>Payment</strong><br>' . e($pay) . '</p>'
               . mail_btn($view, 'View your order')
               . '<p style="font-size:13px;color:#6E655E">You can also track this order any time on our website with your order number and mobile number.</p>';
        mail_send($o['email'], 'Your ' . setting('store_name', CS_BRAND) . ' order ' . $o['order_number'], mail_layout('Your order is confirmed', $inner, 'Order ' . $o['order_number'] . ' · ' . money($o['total'])), 'order_customer');
    }
    $admin = setting('contact_email');
    if (setting('notify_admin_orders', '1') === '1' && filter_var($admin, FILTER_VALIDATE_EMAIL)) {
        $inner = '<p style="font-size:15px">New ' . ($o['checkout_type'] === 'guest' ? 'guest' : 'account') . ' order <strong>' . e($o['order_number']) . '</strong> from ' . e($o['customer_name']) . ' (' . e($o['phone']) . '), ' . e($o['city']) . '.</p>'
               . mail_order_table($o, $items) . mail_btn(absolute_url(base_path() . '/admin.php?p=order&id=' . (int)$o['id']), 'Open in admin');
        mail_send($admin, 'New order ' . $o['order_number'] . ' · ' . money($o['total']), mail_layout('New order received', $inner), 'order_admin');
    }
}
function mail_order_status($orderId, $status) {
    if (!in_array($status, ['confirmed', 'shipped', 'delivered', 'cancelled'], true)) return;
    $o = q_one('SELECT * FROM orders WHERE id = ?', [(int)$orderId]);
    if (!$o || !$o['email']) return;
    $msgs = ['confirmed' => 'Your order has been confirmed and is being prepared.', 'shipped' => 'Good news — your order is on its way.' . ($o['tracking_number'] ? ' Courier tracking number: ' . $o['tracking_number'] . '.' : ''),
             'delivered' => 'Your order has been delivered. We hope you love it.', 'cancelled' => 'Your order has been cancelled. If this is unexpected, please contact us.'];
    $inner = '<p style="font-size:15px;line-height:1.6">' . e($msgs[$status]) . '</p><p style="font-size:14px;color:#6E655E">Order ' . e($o['order_number']) . '</p>'
           . mail_btn(absolute_url(route('order', ['n' => $o['order_number'], 't' => $o['access_token']])), 'View order');
    mail_send($o['email'], 'Order ' . $o['order_number'] . ': ' . ORDER_STATUSES[$status], mail_layout('Order ' . strtolower(ORDER_STATUSES[$status]), $inner), 'order_status');
}
function mail_password_reset(array $c, $token) {
    $link = absolute_url(route('reset', ['t' => $token]));
    $inner = '<p style="font-size:15px;line-height:1.6">Hello ' . e(strtok($c['name'], ' ')) . ', we received a request to reset the password for your ' . e(setting('store_name', CS_BRAND)) . ' account.</p>'
           . mail_btn($link, 'Choose a new password')
           . '<p style="font-size:13px;color:#6E655E;line-height:1.6">This link works once and expires in 60 minutes. If you did not ask for this, you can ignore this email — your password will not change.</p>';
    mail_send($c['email'], 'Reset your ' . setting('store_name', CS_BRAND) . ' password', mail_layout('Reset your password', $inner), 'password_reset');
}
function mail_welcome(array $c) {
    $inner = '<p style="font-size:15px;line-height:1.6">Welcome, ' . e(strtok($c['name'], ' ')) . '. Your account is ready — you can now track orders, save addresses and keep a wishlist.</p>' . mail_btn(absolute_url(route('account')), 'Go to my account');
    mail_send($c['email'], 'Welcome to ' . setting('store_name', CS_BRAND), mail_layout('Welcome to ' . setting('store_name', CS_BRAND), $inner), 'welcome');
}
