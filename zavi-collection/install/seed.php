<?php
// =====================================================================
//  Demo content for a fresh clothing_store_db (optional at install).
//  Writes ONLY to the new database. Images ship in assets/seed/.
// =====================================================================
if (!defined('CS_CORE')) exit;

function cs_seed_demo() {
    $pdo = db();
    if ((int)q_val('SELECT COUNT(*) FROM products') > 0) return; // never seed over real data
    $pdo->beginTransaction();
    try {
        // ---- settings ----
        foreach (cs_default_settings() as $k => $v) q('INSERT IGNORE INTO store_settings (skey, svalue) VALUES (?,?)', [$k, $v]);

        // ---- categories ----
        $cats = [
            ['women', 'Women', null, 'assets/seed/cat-women.jpg', 'Dresses, coats and easy separates.', 1],
            ['men', 'Men', null, 'assets/seed/cat-men.jpg', 'Tailoring, shirts and everyday staples.', 2],
            ['shirts', 'Shirts', null, 'assets/seed/cat-shirts.jpg', 'Poplin, chambray and overshirts.', 3],
            ['t-shirts', 'T-Shirts', null, 'assets/seed/cat-tshirts.jpg', 'Heavyweight cotton essentials.', 4],
            ['trousers', 'Trousers', null, 'assets/seed/cat-trousers.jpg', 'Chinos and pleated trousers.', 5],
            ['jeans', 'Jeans', null, 'assets/seed/cat-jeans.jpg', 'Rigid and stretch denim.', 6],
            ['dresses', 'Dresses', null, 'assets/seed/cat-dresses.jpg', 'From day dresses to evening.', 7],
            ['outerwear', 'Outerwear', null, 'assets/seed/cat-outerwear.jpg', 'Coats, jackets and blazers.', 8],
        ];
        $catId = [];
        foreach ($cats as $c) {
            q('INSERT INTO categories (slug, name, parent_id, image, description, sort_order) VALUES (?,?,?,?,?,?)', [$c[0], $c[1], $c[2], $c[3], $c[4], $c[5]]);
            $catId[$c[0]] = (int)$pdo->lastInsertId();
        }

        $W = ['XS', 'S', 'M', 'L', 'XL'];
        $M = ['S', 'M', 'L', 'XL', 'XXL'];
        $J = ['28', '30', '32', '34', '36'];
        $products = [
            ['Belted Wool-Blend Coat', 'women', ['women', 'outerwear'], 18990, 15990, ['p-camel-coat'], [['Camel', '#B88A5A']], $W, 'fbn', '70% wool, 30% polyamide. Fully lined in viscose.', 'A long, softly structured coat with a self-tie belt, notch lapels and deep welt pockets. Cut to sit comfortably over knitwear.', 'Relaxed fit, mid-calf length'],
            ['Open-Knit Fringe Cape', 'women', ['women'], 6490, null, ['p-knit-poncho'], [['Ivory', '#EFE8DA']], ['One Size'], 'n', '100% cotton yarn, hand-finished fringe.', 'A loose open-knit cape with a V neckline and hand-tied fringe hem. Throw it over a slip dress or a plain tee.', 'One size, draped fit'],
            ['Off-Shoulder Tiered Dress', 'women', ['women', 'dresses'], 7990, null, ['p-ivory-dress'], [['Ivory', '#F3EEE4']], $W, 'fn', '100% cotton voile, cotton lining.', 'A light off-shoulder mini dress with a smocked bodice and tiered skirt. Made for warm afternoons.', 'Regular fit, mini length'],
            ['Floral Wrap Midi Dress', 'women', ['women', 'dresses'], 8490, 6790, ['p-floral-dress'], [['Rose Print', '#E7CFC6']], $W, 'b', '100% viscose crepe.', 'A fluid wrap dress in a soft rose print with flutter sleeves and an adjustable tie waist.', 'True to size, midi length'],
            ['Pleated Wide-Leg Trouser', 'women', ['women', 'trousers'], 5990, null, ['p-pleat-trouser'], [['Blush', '#E2C2B3'], ['Ecru', '#E9E1D3']], $W, 'n', '64% polyester, 34% viscose, 2% elastane.', 'High-rise trousers with front pleats, a clean waistband and a gathered ankle cuff.', 'High rise, relaxed leg'],
            ['Off-Shoulder Satin Gown', 'women', ['women', 'dresses'], 14990, null, ['p-plum-gown'], [['Plum', '#6E2443']], $W, 'f', 'Satin-back crepe, 95% polyester, 5% elastane.', 'An evening gown with a folded off-shoulder neckline and a fitted silhouette that falls to the floor.', 'Fitted, floor length'],
            ['Silk-Feel Maxi Dress', 'women', ['women', 'dresses'], 12990, 10990, ['p-red-maxi', 'p-red-maxi-2'], [['Crimson', '#A3202A']], $W, 'b', '100% polyester satin.', 'A bias-cut maxi with a cowl neckline and a full, moving skirt.', 'Regular fit, maxi length'],
            ['Relaxed Distressed Jeans', 'women', ['women', 'jeans'], 6990, null, ['p-women-denim'], [['Mid Blue', '#5A7393']], ['26', '28', '30', '32'], 'n', '99% cotton, 1% elastane denim.', 'A relaxed straight jean with light distressing at the knee and a cropped ankle.', 'Mid rise, relaxed straight leg'],
            ['Heavyweight Crew Tee', 'unisex', ['men', 't-shirts'], 2490, null, ['p-white-tee'], [['White', '#FFFFFF'], ['Black', '#1C1C1C']], $M, 'fb', '100% combed cotton, 220 gsm.', 'Our everyday tee in a dense, smooth cotton that keeps its shape wash after wash.', 'Regular fit'],
            ['Graphic Logo Tee', 'men', ['men', 't-shirts'], 2990, 2390, ['p-black-tee', 'p-black-tee-2'], [['Black', '#1A1A1A']], $M, 'n', '100% cotton jersey, 200 gsm.', 'A soft black tee with a small tonal chest print.', 'Regular fit'],
            ['Pocket Tee', 'men', ['men', 't-shirts'], 2690, null, ['p-teal-tee'], [['Teal', '#2F6E6A']], $M, '', '100% cotton slub jersey.', 'A garment-dyed tee with a patch chest pocket and a slightly boxy shape.', 'Relaxed fit'],
            ['Chambray Utility Shirt', 'men', ['men', 'shirts'], 5490, null, ['p-chambray'], [['Light Indigo', '#7591A9']], $M, 'fn', '100% cotton chambray.', 'A soft chambray shirt with two button-flap chest pockets and a curved hem.', 'Regular fit'],
            ['Crisp Poplin Shirt', 'men', ['men', 'shirts'], 4990, null, ['p-poplin'], [['White', '#FAFAF7'], ['Sky', '#BFD3E6']], $M, 'b', '100% cotton poplin, 120s two-ply.', 'A sharp everyday shirt with a semi-spread collar and mother-of-pearl effect buttons.', 'Slim fit'],
            ['Brushed Check Overshirt', 'men', ['men', 'shirts', 'outerwear'], 6490, 5490, ['p-check-shirt'], [['Mustard Check', '#B08A3E']], $M, 'n', '100% brushed cotton flannel.', 'A soft brushed overshirt in a woven check. Wear it open over a tee or buttoned as a light layer.', 'Relaxed fit'],
            ['Tailored Navy Blazer', 'men', ['men', 'outerwear'], 16990, null, ['p-navy-blazer', 'p-navy-blazer-2'], [['Navy', '#1F2A44']], ['38', '40', '42', '44'], 'fb', '62% polyester, 33% viscose, 5% elastane. Half-lined.', 'A two-button blazer with soft shoulders, notch lapels and a single back vent.', 'Tailored fit'],
            ['Slim Stretch Chinos', 'men', ['men', 'trousers'], 4990, null, ['p-chinos'], [['Khaki', '#B9A27E'], ['Olive', '#68705B']], $J, 'b', '98% cotton twill, 2% elastane.', 'Clean, flat-front chinos with a touch of stretch and a tapered leg.', 'Slim fit, mid rise'],
            ['Dark Rinse Straight Jeans', 'men', ['men', 'jeans'], 6490, null, ['p-dark-jeans', 'p-dark-jeans-2'], [['Dark Indigo', '#22283A']], $J, 'n', '100% cotton 13oz denim.', 'A classic five-pocket jean in a deep rinse wash that will fade with wear.', 'Straight fit'],
            ['Leather Biker Jacket', 'men', ['men', 'outerwear'], 24990, 21990, ['p-biker', 'p-biker-2'], [['Black', '#151515']], $M, 'fb', '100% lambskin leather, polyester lining.', 'An asymmetric zip biker in supple leather with zipped cuffs and a belted hem.', 'Regular fit'],
            ['Satin Bomber Jacket', 'unisex', ['men', 'women', 'outerwear'], 8990, null, ['p-bomber'], [['Rust', '#B5613C']], $M, 'n', '100% polyester satin shell, quilted lining.', 'A lightweight bomber with ribbed trims and a two-way zip.', 'Relaxed fit'],
            ['Loopback Crew Sweatshirt', 'unisex', ['men', 'women'], 4490, null, ['p-sweatshirt'], [['Off White', '#F1EEE8']], $M, 'b', '100% cotton loopback, 340 gsm.', 'A heavyweight sweatshirt with a raglan sleeve and ribbed trims.', 'Relaxed fit'],
            ['Black Evening Blazer', 'men', ['men', 'outerwear'], 15990, 12990, ['p-black-blazer'], [['Black', '#141414']], ['38', '40', '42', '44'], 'f', 'Wool-blend suiting, satin-trimmed lapels.', 'A one-button evening blazer with satin peak lapels.', 'Slim fit'],
        ];
        $n = 0;
        foreach ($products as $p) {
            [$name, $gender, $pcats, $price, $sale, $imgs, $colors, $sizes, $flags, $fabric, $desc, $fit] = $p;
            $n++;
            $slug = slugify($name);
            $sku = 'ZC-' . str_pad((string)(1000 + $n * 7), 4, '0', STR_PAD_LEFT);
            $specs = "Fit: $fit\nFabric: " . strtok($fabric, '.') . "\nOrigin: Made in Pakistan\nCare: See care label";
            q('INSERT INTO products (name, slug, sku, gender, short_description, description, fabric, care, fit, specifications, price, sale_price, is_featured, is_new, is_bestseller, sold_count, price_confirmed, inventory_confirmed, created_at)
               VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,1,1, DATE_SUB(NOW(), INTERVAL ? DAY))',
              [$name, $slug, $sku, $gender, str_limit($desc, 140), $desc . "\n\nDesigned in our studio and finished by hand.", $fabric,
               'Machine wash cold on a gentle cycle. Dry flat in shade. Warm iron on reverse.', $fit, $specs, $price, $sale,
               (int)(strpos($flags, 'f') !== false), (int)(strpos($flags, 'n') !== false), (int)(strpos($flags, 'b') !== false), strpos($flags, 'b') !== false ? random_int(18, 60) : random_int(0, 12), 40 - $n]);
            $pid = (int)$pdo->lastInsertId();
            foreach ($pcats as $c) q('INSERT INTO product_categories (product_id, category_id) VALUES (?,?)', [$pid, $catId[$c]]);
            foreach ($imgs as $i => $img) q('INSERT INTO product_images (product_id, path, alt, is_primary, sort_order) VALUES (?,?,?,?,?)', [$pid, "assets/seed/$img.jpg", $name, (int)($i === 0), $i]);
            foreach ($sizes as $i => $s) q('INSERT INTO product_sizes (product_id, name, sort_order) VALUES (?,?,?)', [$pid, $s, $i]);
            foreach ($colors as $i => $c) q('INSERT INTO product_colors (product_id, name, hex, sort_order) VALUES (?,?,?,?)', [$pid, $c[0], $c[1], $i]);
            sync_variants($pid);
            foreach (q_all('SELECT id FROM product_variants WHERE product_id = ?', [$pid]) as $k => $v) {
                $stock = [6, 12, 14, 9, 4, 0, 8, 2][($k + $n) % 8];
                q('UPDATE product_variants SET stock = ? WHERE id = ?', [$stock, $v['id']]);
                q("INSERT INTO inventory (variant_id, product_id, change_qty, stock_after, reason, note) VALUES (?,?,?,?, 'initial', 'Opening stock')", [$v['id'], $pid, $stock, $stock]);
            }
        }

        // ---- banners ----
        q("INSERT INTO banners (placement, eyebrow, title, subtitle, image, cta_text, cta_link, cta2_text, cta2_link, focal_point) VALUES
           ('hero', 'Autumn / Winter 2026', 'The Quiet Season', 'Wool coats, soft knits and tailoring in warm, muted tones — made to be worn for years.', 'assets/seed/hero-camel-coat.jpg', 'Shop women', 'shop?gender=women', 'Shop men', 'shop?gender=men', 'center 30%'),
           ('campaign', 'Limited run', 'The Knitwear Edit', 'Brushed cotton and wool blends, made in small batches. Up to 20% off for a short time.', 'assets/seed/campaign-knit.jpg', 'Explore the edit', 'shop?sale=1', NULL, NULL, 'center'),
           ('story', 'Our studio', 'Made slowly, made well', 'Every ZAVI COLLECTION piece is cut and finished by a small team of tailors. We produce in small runs and design clothes to be kept — not replaced.', 'assets/seed/story-rack.jpg', 'Read our story', 'pages/about', NULL, NULL, 'center')");

        // ---- coupons ----
        q("INSERT INTO coupons (code, type, value, min_subtotal, usage_limit, expires_at) VALUES
           ('WELCOME10', 'percent', 10, 3000, NULL, DATE_ADD(NOW(), INTERVAL 1 YEAR)),
           ('FLAT500', 'fixed', 500, 6000, 200, DATE_ADD(NOW(), INTERVAL 6 MONTH))");

        // ---- a few approved reviews ----
        $rev = [['Ayesha K.', 5, 'Beautiful quality', 'The fabric is lovely and the fit is exactly as described. Delivered in three days to Karachi.'],
                ['Hamza R.', 4, 'Great everyday piece', 'Good weight and the stitching is neat. I sized up for a looser fit.'],
                ['Sana M.', 5, 'Will order again', 'Packaging was beautiful and the colour is even nicer in person.']];
        foreach (q_all('SELECT id FROM products WHERE is_bestseller = 1') as $i => $p) {
            foreach (array_slice($rev, 0, 2 + $i % 2) as $r) q('INSERT INTO reviews (product_id, name, rating, title, body, is_approved) VALUES (?,?,?,?,?,1)', [$p['id'], $r[0], $r[1], $r[2], $r[3]]);
        }
        $pdo->commit();
    } catch (Throwable $e) { if ($pdo->inTransaction()) $pdo->rollBack(); throw $e; }
}
