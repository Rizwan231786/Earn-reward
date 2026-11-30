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
file_put_contents($pj, json_encode($posts, JSON_PRETTY_PRINT));
require $root . '/store/lib.php';
zv_sync_products(true);
echo count($posts) . " demo products written and synced.\n";
