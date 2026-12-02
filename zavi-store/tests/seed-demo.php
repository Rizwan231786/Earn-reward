<?php
// Demo products for local testing ONLY.  php tests/seed-demo.php [--force]
// Writes data/posts.json in the admin's own format (same as New Post).
// Refuses to overwrite a product file that holds real (non-demo) products unless --force.
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
$root = dirname(__DIR__);
$pj = $root . '/data/posts.json';
$demo = array(
  array('plum-gown', 'Plum Embroidered Formal Gown', 8999, 11999, 'women', 'Formals', array('S', 'M', 'L'), array('S' => 3, 'M' => 0, 'L' => 5), '', 'Plum', 'Crepe', array('p-plum-gown.jpg'), 1, 1),
  array('black-tee', 'Essential Black Cotton T-Shirt', 1999, 0, 'men', 'T-Shirts', array('M', 'L', 'XL'), array(), 20, 'Black', 'Cotton Jersey', array('p-black-tee.jpg', 'p-black-tee-2.jpg'), 0, 1),
  array('fleece-sweatshirt', 'Relaxed Fit Fleece Sweatshirt', 3499, 4499, 'men', 'Winter', array('M', 'L'), array(), '', 'White, Grey', 'Fleece', array('p-sweatshirt.jpg'), 0, 1),
  array('white-tee', 'Classic White Crew Neck Tee', 1799, 0, 'men', 'T-Shirts', array('S', 'M', 'L'), array(), 0, 'White', 'Cotton', array('p-white-tee.jpg'), 0, 0),
  array('ivory-dress', 'Ivory Pleated Midi Dress', 6499, 0, 'women', 'Dresses', array('XS', 'S', 'M', 'L'), array(), '', 'Ivory', '', array('p-ivory-dress.jpg'), 1, 0),
  array('floral-dress', 'Floral Printed Wrap Dress', 5299, 6599, 'women', 'Dresses', array('S', 'M', 'L'), array(), '', 'Cream, Red', '', array('p-floral-dress.jpg'), 0, 1),
  array('knit-poncho', 'Textured Knit Poncho', 4299, 0, 'women', 'Co-ords', array('Free Size'), array(), 12, 'Cream', 'Knit', array('p-knit-poncho.jpg'), 1, 0),
  array('camel-coat', 'Camel Belted Wool-Blend Coat', 14999, 0, 'women', 'Outerwear', array('S', 'M', 'L'), array(), '', 'Camel', '', array('p-camel-coat.jpg'), 0, 1),
  array('navy-blazer', 'Navy Tailored Blazer', 9999, 0, 'men', 'Blazers', array('M', 'L'), array(), '', 'Navy', '', array('p-navy-blazer.jpg'), 1, 0),
  array('check-shirt', 'Brushed Check Shirt', 2999, 0, 'men', 'Shirts', array('S', 'M', 'L'), array(), '', 'Brown', '', array('p-check-shirt.jpg'), 0, 0),
);
$slugs = array_map(function ($d) { return $d[0]; }, $demo);
$cur = is_file($pj) ? json_decode(file_get_contents($pj), true) : array();
if (is_array($cur)) foreach ($cur as $p) {
    if (isset($p['slug']) && !in_array($p['slug'], $slugs, true) && !in_array('--force', $argv, true)) {
        fwrite(STDERR, "data/posts.json has real products (e.g. {$p['slug']}). Not overwriting. Use --force only on a test copy.\n"); exit(1);
    }
}
$posts = array();
foreach ($demo as $i => $d) {
    list($slug, $title, $price, $orig, $gender, $cat, $sizes, $sizeStock, $stock, $colors, $fabric, $imgs, $new, $trend) = $d;
    $dir = $root . '/data/posts/' . $slug . '/img';
    if (!is_dir($dir)) mkdir($dir, 0755, true);
    $files = array();
    foreach ($imgs as $k => $im) { $fn = ($k + 1) . '.jpg'; copy($root . '/assets/demo/' . $im, $dir . '/' . $fn); $files[] = $fn; }
    $posts[] = array(
        'slug' => $slug, 'title' => $title, 'price' => (string)$price, 'base_price' => $price, 'orig_price' => $orig ? (string)$orig : '',
        'currency' => 'Rs.', 'category' => $cat, 'subcat' => '', 'gender' => $gender, 'sizes' => $sizes, 'size_stock' => (object)$sizeStock,
        'stock' => $stock, 'colors' => $colors, 'fabric' => $fabric, 'design' => '', 'embroidery' => '', 'care' => '', 'sku' => 'ZV-' . strtoupper(substr($slug, 0, 3)) . ($i + 101),
        'tags' => '', 'is_new' => (bool)$new, 'is_trending' => (bool)$trend, 'images' => $files,
        'description' => $title . ' from ZAVI COLLECTION.', 'detail' => '', 'specs' => array(), 'features' => array(), 'benefits' => array(),
        'pay_cod' => true, 'created_at' => date('Y-m-d H:i:s', time() - (count($demo) - $i) * 3600),
    );
}
// One product with every admin option filled in (like a real New Post): WhatsApp, badge, variants with
// own price/photo, quantity discount tiers, promo code, specs, key features, highlights, rich detail
// (incl. things the sanitiser must remove), detail image, legal notice, related products + reviews.
foreach ($posts as &$p) {
    if ($p['slug'] !== 'ivory-dress') continue;
    copy($root . '/assets/demo/p-floral-dress.jpg', $root . '/data/posts/ivory-dress/img/v-unstitched.jpg');
    copy($root . '/assets/demo/story-rack.jpg', $root . '/data/posts/ivory-dress/img/detail-1.jpg');
    $p['whatsapp'] = 'https://wa.me/923001234567?text=Ivory%20dress';
    $p['discount'] = '20% OFF';
    $p['orig_price'] = '7999';
    $p['variants'] = array(
        array('name' => 'Stitched', 'price' => 6499, 'old_price' => 7999, 'is_bundle' => false, 'image' => '', 'preview' => ''),
        array('name' => 'Unstitched', 'price' => 4999, 'old_price' => 0, 'is_bundle' => false, 'image' => 'v-unstitched.jpg', 'preview' => 'v-unstitched.jpg'),
    );
    $p['qty_mode'] = 'discount';
    $p['qty_opts'] = array(array('count' => 1, 'discount' => 0), array('count' => 2, 'discount' => 10), array('count' => 3, 'discount' => 15));
    $p['promo_codes'] = array(array('code' => 'ZAVI10', 'percent' => 10, 'expires' => time() + 2 * 86400), array('code' => 'OLD50', 'percent' => 50, 'expires' => time() - 3600));
    $p['specs'] = array(array('emoji' => '*', 'key' => 'Pieces', 'value' => '1 Piece'), array('emoji' => '#', 'key' => 'Neckline', 'value' => 'Round'), array('emoji' => '#', 'key' => 'Empty', 'value' => ''));
    $p['features'] = array(array('emoji' => '->', 'text' => 'Soft pleated skirt'), array('emoji' => '->', 'text' => 'Concealed back zip'));
    $p['benefits'] = array(array('emoji' => 'v', 'title' => 'Easy to style', 'desc' => 'Dress it up or down'), array('emoji' => 'v', 'title' => 'All-day comfort', 'desc' => 'Light, breathable feel'));
    $p['description'] = 'An ivory pleated midi dress with a clean round neckline.';
    $p['detail'] = '<h3>The design</h3><p>Fine pleats fall from the waist for easy movement.</p><script>alert(1)</script>'
        . '<p onclick="alert(2)">Finished with a <a href="javascript:alert(3)">concealed zip</a> and <b>neat seams</b>.</p>'
        . '<img src="x.jpg" onerror="alert(4)"><ul><li>Midi length</li><li>Round neck</li></ul>';
    $p['detail_images'] = array('detail-1.jpg');
    $p['detail_img_pos'] = 'bottom';
    $p['legal_type'] = 'ecommerce';
    $p['related_slugs'] = array('camel-coat', 'floral-dress');
    $now = date('Y-m-d H:i:s');
    file_put_contents($root . '/data/posts/ivory-dress/reviews.json', json_encode(array(
        array('id' => 'r1', 'name' => 'Ayesha K.', 'rating' => 5, 'text' => 'Beautiful fit and the fabric feels lovely.', 'images' => array('1.jpg'), 'date' => $now, 'is_admin' => false, 'parent_id' => null, 'approved' => true),
        array('id' => 'r2', 'name' => 'Sana', 'rating' => 4, 'text' => 'Nice dress, delivery took 4 days.', 'images' => array(), 'date' => $now, 'is_admin' => false, 'parent_id' => null),
        array('id' => 'r3', 'name' => 'Admin written', 'rating' => 5, 'text' => 'Exactly like the pictures.', 'images' => array(), 'date' => $now, 'is_admin' => false, 'parent_id' => null, 'approved' => true),
        array('id' => 'r4', 'name' => 'Pending person', 'rating' => 1, 'text' => 'NOT APPROVED YET', 'images' => array(), 'date' => $now, 'is_admin' => false, 'parent_id' => null, 'approved' => false),
        array('id' => 'r5', 'name' => 'Admin', 'rating' => 0, 'text' => 'Thank you Sana! We are speeding up delivery.', 'images' => array(), 'date' => $now, 'is_admin' => true, 'parent_id' => 'r2'),
    ), JSON_PRETTY_PRINT));
}
unset($p);
file_put_contents($pj, json_encode($posts, JSON_PRETTY_PRINT));
require $root . '/store/lib.php';
zv_sync_products(true);
echo count($posts) . " demo products written and synced.\n";
