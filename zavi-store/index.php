<?php
// ZAVI COLLECTION - storefront homepage (junaidjamshed-style layout).
// Products come from the admin panel (data/posts.json); each card opens that
// product's page, which leads to the order form. Nothing here takes payments.
if (!defined('GS_DATA_DIR')) define('GS_DATA_DIR', __DIR__ . '/data');

function zv_h($s) { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }

// Same folder lookup as admin.php gsPostWeb()
function zv_post_web($slug) {
    if (is_dir(GS_DATA_DIR . '/posts/' . $slug)) return 'data/posts/' . $slug;
    if (is_dir(__DIR__ . '/posts/' . $slug))     return 'posts/' . $slug;
    return $slug;
}

function zv_money($cur, $v) {
    $n = preg_replace('/[^0-9.]/', '', (string)$v);
    if ($n === '' || (float)$n <= 0) return '';
    return trim($cur) . ' ' . number_format((float)$n);
}

$zvProducts = array();
$zvFile = GS_DATA_DIR . '/posts.json';
if (is_file($zvFile)) {
    $all = json_decode((string)@file_get_contents($zvFile), true);
    if (is_array($all)) {
        foreach ($all as $p) {
            if (!is_array($p) || empty($p['slug']) || empty($p['title'])) continue;
            $slug = preg_replace('/[^a-z0-9_-]/', '', strtolower($p['slug']));
            if ($slug === '') continue;
            $web = zv_post_web($slug);
            $img = (!empty($p['images']) && is_array($p['images'])) ? $web . '/img/' . rawurlencode(basename($p['images'][0])) : '';
            $img2 = (!empty($p['images'][1])) ? $web . '/img/' . rawurlencode(basename($p['images'][1])) : '';
            $cur = !empty($p['currency']) ? $p['currency'] : 'Rs.';
            $price = zv_money($cur, isset($p['price']) && $p['price'] !== '' ? $p['price'] : (isset($p['base_price']) ? $p['base_price'] : ''));
            $was = zv_money($cur, isset($p['orig_price']) ? $p['orig_price'] : '');
            $pn = (float)preg_replace('/[^0-9.]/', '', (string)(isset($p['price']) ? $p['price'] : 0));
            $on = (float)preg_replace('/[^0-9.]/', '', (string)(isset($p['orig_price']) ? $p['orig_price'] : 0));
            $off = ($on > $pn && $pn > 0) ? (int)round(100 - $pn * 100 / $on) : 0;
            if (!$off) $was = '';
            $zvProducts[] = array(
                'title' => $p['title'], 'url' => $web . '/', 'img' => $img, 'img2' => $img2,
                'price' => $price, 'was' => $was, 'off' => $off,
                'cat' => isset($p['category']) ? trim($p['category']) : '',
                'created' => isset($p['created']) ? (int)$p['created'] : 0,
            );
        }
    }
}
// newest first when the admin stored a timestamp, otherwise keep admin order
usort($zvProducts, function ($a, $b) { return $b['created'] - $a['created']; });
$zvCats = array();
foreach ($zvProducts as $p) if ($p['cat'] !== '') $zvCats[$p['cat']] = true;
$zvCats = array_keys($zvCats);
$zvHero = '';
foreach ($zvProducts as $p) if ($p['img'] !== '') { $zvHero = $p['img']; break; }
?><!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>ZAVI COLLECTION | Women &amp; Men Clothing in Pakistan</title>
<meta name="description" content="ZAVI COLLECTION - modern clothing for women and men. Premium fabrics, fair prices, cash on delivery all over Pakistan.">
<link rel="icon" type="image/x-icon" href="imgs/fav.png">
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Cormorant+Garamond:wght@500;600;700&family=Jost:wght@300;400;500;600&display=swap" rel="stylesheet">
<style>
:root{
  --ivory:#f7f5f0; --paper:#ffffff; --ink:#191919; --ink-2:#4a4038; --muted:#7a716a;
  --line:#e6e0d6; --sand:#efe9df; --gold:#b89968; --sale:#9b2c2c;
  --serif:"Cormorant Garamond", Georgia, "Times New Roman", serif;
  --sans:"Jost", "Helvetica Neue", Arial, sans-serif;
}
*{margin:0;padding:0;box-sizing:border-box}
html{scroll-behavior:smooth}
body{font-family:var(--sans);background:var(--paper);color:var(--ink);line-height:1.6;-webkit-font-smoothing:antialiased;overflow-x:hidden}
a{color:inherit;text-decoration:none}
img{display:block;max-width:100%}
.wrap{max-width:1320px;margin:0 auto;padding:0 16px}
@media(min-width:768px){.wrap{padding:0 32px}}

/* announcement */
.annc{background:var(--ink);color:#f3eee6;font-size:12px;letter-spacing:.14em;text-transform:uppercase;text-align:center;padding:9px 12px}
.annc span{opacity:.55;margin:0 10px}
@media(max-width:520px){.annc{font-size:10px;letter-spacing:.08em;padding:8px 10px}.annc span{margin:0 6px}}

/* header */
.hdr{position:sticky;top:0;z-index:50;background:rgba(255,255,255,.97);backdrop-filter:blur(6px);border-bottom:1px solid var(--line)}
.hdr-in{display:grid;grid-template-columns:1fr auto 1fr;align-items:center;height:72px}
.brand{font-family:var(--serif);font-weight:700;font-size:26px;letter-spacing:.18em;text-transform:uppercase;white-space:nowrap;grid-column:2}
.brand small{display:block;font-family:var(--sans);font-size:9.5px;letter-spacing:.42em;font-weight:500;color:var(--muted);text-align:center;margin-top:-4px}
.burger{grid-column:1;justify-self:start;background:none;border:0;width:40px;height:40px;cursor:pointer;display:flex;align-items:center;justify-content:center;color:var(--ink)}
.hdr-right{grid-column:3;justify-self:end;display:flex;gap:6px}
.hdr-right a{width:40px;height:40px;display:flex;align-items:center;justify-content:center}
.nav{border-top:1px solid var(--line);display:none}
.nav ul{list-style:none;display:flex;justify-content:center;gap:38px;height:48px;align-items:center}
.nav a{font-size:12.5px;font-weight:500;letter-spacing:.16em;text-transform:uppercase;position:relative;padding:4px 0}
.nav a::after{content:"";position:absolute;left:0;right:100%;bottom:-2px;height:1px;background:var(--ink);transition:right .3s}
.nav a:hover::after{right:0}
.nav a.sale{color:var(--sale)}
@media(min-width:960px){.nav{display:block}.burger{display:none}.brand{font-size:30px}}

/* drawer */
.drawer-bg{position:fixed;inset:0;background:rgba(25,25,25,.45);opacity:0;pointer-events:none;transition:opacity .3s;z-index:90}
.drawer{position:fixed;top:0;left:0;bottom:0;width:min(86vw,340px);background:var(--paper);z-index:91;transform:translateX(-100%);transition:transform .35s ease;display:flex;flex-direction:column}
body.menu-open .drawer{transform:none}
body.menu-open .drawer-bg{opacity:1;pointer-events:auto}
body.menu-open{overflow:hidden}
.drawer-top{display:flex;justify-content:space-between;align-items:center;padding:18px 20px;border-bottom:1px solid var(--line)}
.drawer-top b{font-family:var(--serif);letter-spacing:.16em;font-size:20px}
.drawer-top button{background:none;border:0;width:40px;height:40px;cursor:pointer;font-size:26px;line-height:1;color:var(--ink)}
.drawer ul{list-style:none;padding:8px 0;overflow:auto}
.drawer li a{display:block;padding:15px 22px;font-size:13.5px;letter-spacing:.14em;text-transform:uppercase;border-bottom:1px solid #f1ede6}
.drawer .d-foot{margin-top:auto;padding:18px 22px;font-size:13px;color:var(--muted);border-top:1px solid var(--line)}

/* hero */
.hero{position:relative;background:var(--sand);overflow:hidden}
.hero-in{display:grid;min-height:min(78vh,640px)}
.hero-img{position:relative;min-height:56vh}
.hero-img img{position:absolute;inset:0;width:100%;height:100%;object-fit:cover;object-position:center 20%}
.hero-img.empty{background:linear-gradient(150deg,#ece4d6 0%,#d9ccb6 55%,#c7b597 100%)}
.hero-copy{display:flex;flex-direction:column;justify-content:center;align-items:flex-start;padding:40px 24px 48px}
.eyebrow{font-size:11.5px;letter-spacing:.32em;text-transform:uppercase;color:var(--ink-2)}
.hero h1{font-family:var(--serif);font-weight:600;font-size:clamp(40px,7vw,78px);line-height:1.02;margin:14px 0 16px;letter-spacing:.01em}
.hero p{color:var(--ink-2);max-width:430px;font-size:16px;font-weight:300}
.btn{display:inline-block;margin-top:28px;background:var(--ink);color:#fff;font-size:12.5px;letter-spacing:.22em;text-transform:uppercase;padding:16px 38px;border:1px solid var(--ink);transition:background .25s,color .25s}
.btn:hover{background:transparent;color:var(--ink)}
.btn.ghost{background:transparent;color:var(--ink)}
.btn.ghost:hover{background:var(--ink);color:#fff}
@media(min-width:900px){
  .hero-in{grid-template-columns:1.05fr 1fr}
  .hero-img{order:2;min-height:auto}
  .hero-copy{padding:60px 8% 60px 12%}
}

/* usp strip */
.usp{border-bottom:1px solid var(--line)}
.usp ul{list-style:none;display:grid;grid-template-columns:repeat(2,1fr)}
.usp li{display:flex;gap:12px;align-items:center;justify-content:center;padding:18px 8px;font-size:12px;letter-spacing:.1em;text-transform:uppercase;color:var(--ink-2);text-align:left}
.usp li svg{flex:none;color:var(--gold)}
@media(min-width:900px){.usp ul{grid-template-columns:repeat(4,1fr)}.usp li+li{border-left:1px solid var(--line)}}

/* section heads */
.sec{padding:64px 0}
.sec-h{text-align:center;margin-bottom:34px}
.sec-h h2{font-family:var(--serif);font-weight:600;font-size:clamp(30px,4.2vw,44px);letter-spacing:.02em}
.sec-h p{color:var(--muted);font-size:14px;letter-spacing:.06em;margin-top:6px}

/* category tabs */
.tabs{display:flex;gap:10px;justify-content:center;flex-wrap:wrap;margin:-8px 0 30px}
.tabs button{background:none;border:1px solid var(--line);padding:9px 20px;font:500 12px var(--sans);letter-spacing:.14em;text-transform:uppercase;cursor:pointer;color:var(--ink-2);transition:all .2s}
.tabs button.on,.tabs button:hover{background:var(--ink);border-color:var(--ink);color:#fff}

/* product grid */
.grid{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:26px 12px}
@media(min-width:768px){.grid{grid-template-columns:repeat(3,minmax(0,1fr));gap:40px 22px}}
@media(min-width:1180px){.grid{grid-template-columns:repeat(4,minmax(0,1fr))}}
.card{display:block}
.card-img{position:relative;aspect-ratio:3/4;background:var(--sand);overflow:hidden}
.card-img img{position:absolute;inset:0;width:100%;height:100%;object-fit:cover;transition:opacity .5s,transform .9s ease}
.card-img img.alt{opacity:0}
.card:hover .card-img img.alt{opacity:1}
.card:hover .card-img img{transform:scale(1.03)}
.card-img .ph{position:absolute;inset:0;display:flex;align-items:center;justify-content:center;font-family:var(--serif);font-size:22px;letter-spacing:.2em;color:#b9ad9a}
.badge{position:absolute;top:10px;left:10px;background:var(--sale);color:#fff;font-size:10.5px;letter-spacing:.12em;padding:4px 9px;text-transform:uppercase;z-index:2}
.quick{position:absolute;left:10px;right:10px;bottom:10px;background:rgba(255,255,255,.95);text-align:center;font-size:11.5px;letter-spacing:.18em;text-transform:uppercase;padding:11px 6px;transform:translateY(130%);transition:transform .3s;z-index:2}
.card:hover .quick{transform:none}
@media(hover:none){.quick{display:none}}
.card-b{padding:14px 2px 0;text-align:center}
.card-t{font-size:14px;line-height:1.45;color:var(--ink);display:-webkit-box;-webkit-line-clamp:2;-webkit-box-orient:vertical;overflow:hidden;min-height:2.9em}
.card-p{margin-top:6px;font-size:14px;font-weight:500;letter-spacing:.04em}
.card-p s{color:var(--muted);font-weight:400;margin-right:8px}
.card-p .now.on-sale{color:var(--sale)}
.empty{text-align:center;padding:48px 16px;border:1px dashed var(--line);color:var(--muted)}
.empty b{display:block;font-family:var(--serif);font-size:26px;color:var(--ink);font-weight:600;margin-bottom:6px}

/* editorial band */
.band{background:var(--ink);color:#f3eee6;text-align:center;padding:72px 16px}
.band .eyebrow{color:#cdbfa6}
.band h2{font-family:var(--serif);font-weight:500;font-size:clamp(30px,4.6vw,52px);margin:12px auto 10px;max-width:820px;line-height:1.12}
.band p{color:#cfc6b8;max-width:560px;margin:0 auto;font-weight:300}
.band .btn{background:#f3eee6;color:var(--ink);border-color:#f3eee6}
.band .btn:hover{background:transparent;color:#f3eee6}

/* policies */
.pol{background:var(--ivory)}
.pol-list{max-width:880px;margin:0 auto;border-top:1px solid var(--line)}
.pol-list details{border-bottom:1px solid var(--line);background:transparent}
.pol-list summary{list-style:none;cursor:pointer;display:flex;justify-content:space-between;align-items:center;gap:16px;padding:22px 4px}
.pol-list summary::-webkit-details-marker{display:none}
.pol-list summary h3{font-family:var(--serif);font-weight:600;font-size:22px}
.pol-list summary span{font-size:12px;letter-spacing:.14em;text-transform:uppercase;color:var(--muted)}
.pol-list summary i{flex:none;width:14px;height:14px;position:relative}
.pol-list summary i::before,.pol-list summary i::after{content:"";position:absolute;left:0;right:0;top:6px;height:1.5px;background:var(--ink);transition:transform .25s}
.pol-list summary i::after{transform:rotate(90deg)}
.pol-list details[open] summary i::after{transform:rotate(0)}
.pol-body{padding:0 4px 24px;color:var(--ink-2);font-size:15px;font-weight:300}
.pol-body ul{margin:10px 0 0 18px}
.pol-body li{margin:6px 0}
.pol-body strong{font-weight:500;color:var(--ink)}

/* footer */
.ftr{background:#141414;color:#cfc6b8;padding:60px 0 0;font-size:14px}
.ftr-grid{display:grid;grid-template-columns:1fr;gap:34px}
@media(min-width:768px){.ftr-grid{grid-template-columns:1.3fr 1fr 1fr 1.2fr}}
.ftr h4{color:#fff;font-size:12px;letter-spacing:.22em;text-transform:uppercase;font-weight:500;margin-bottom:16px}
.ftr .f-brand{font-family:var(--serif);font-size:26px;letter-spacing:.16em;color:#fff;margin-bottom:10px}
.ftr ul{list-style:none}
.ftr li{margin:9px 0}
.ftr a:hover{color:#fff}
.ftr-bot{border-top:1px solid #2a2a2a;margin-top:46px;padding:20px 0;text-align:center;font-size:12px;letter-spacing:.08em;color:#8d857a}

/* reveal */
.rv{opacity:0;transform:translateY(16px);transition:opacity .7s ease,transform .7s ease}
.rv.in{opacity:1;transform:none}
@media(prefers-reduced-motion:reduce){.rv{opacity:1;transform:none;transition:none}*{scroll-behavior:auto!important}}
</style>
</head>
<body>

<div class="annc">Free Delivery All Over Pakistan<span>|</span>Cash on Delivery</div>

<header class="hdr">
  <div class="wrap hdr-in">
    <button class="burger" id="burger" aria-label="Open menu" aria-expanded="false">
      <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6"><path d="M3 6h18M3 12h18M3 18h18"/></svg>
    </button>
    <a href="./" class="brand">Zavi<small>Collection</small></a>
    <div class="hdr-right">
      <a href="#shop" aria-label="Shop">
        <svg width="21" height="21" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5"><path d="M6 7h12l1 14H5L6 7z"/><path d="M9 7a3 3 0 0 1 6 0"/></svg>
      </a>
    </div>
  </div>
  <nav class="nav" aria-label="Main">
    <ul>
      <li><a href="./">Home</a></li>
      <li><a href="#shop">New Arrivals</a></li>
      <?php foreach (array_slice($zvCats, 0, 4) as $c): ?>
      <li><a href="#shop" data-cat="<?= zv_h($c) ?>"><?= zv_h($c) ?></a></li>
      <?php endforeach; ?>
      <li><a href="about">About</a></li>
      <li><a href="contact">Contact</a></li>
      <li><a href="faq">FAQ</a></li>
    </ul>
  </nav>
</header>

<div class="drawer-bg" id="drawerBg"></div>
<aside class="drawer" id="drawer" aria-label="Menu">
  <div class="drawer-top"><b>ZAVI</b><button id="drawerClose" aria-label="Close menu">&times;</button></div>
  <ul>
    <li><a href="./">Home</a></li>
    <li><a href="#shop">New Arrivals</a></li>
    <?php foreach ($zvCats as $c): ?>
    <li><a href="#shop" data-cat="<?= zv_h($c) ?>"><?= zv_h($c) ?></a></li>
    <?php endforeach; ?>
    <li><a href="about">About Us</a></li>
    <li><a href="contact">Contact</a></li>
    <li><a href="returns">Returns &amp; Exchange</a></li>
    <li><a href="policy">Shipping Policy</a></li>
    <li><a href="faq">FAQ</a></li>
  </ul>
  <div class="d-foot">Mon&ndash;Sun, 9AM&ndash;11PM<br>info@zavicollection.pk</div>
</aside>

<section class="hero">
  <div class="hero-in">
    <div class="hero-img<?= $zvHero === '' ? ' empty' : '' ?>">
      <?php if ($zvHero !== ''): ?><img src="<?= zv_h($zvHero) ?>" alt="New season collection" fetchpriority="high"><?php endif; ?>
    </div>
    <div class="hero-copy">
      <span class="eyebrow">New Season</span>
      <h1>The New<br>Collection</h1>
      <p>Thoughtfully made clothing for women and men &mdash; premium fabrics, refined details and prices that stay fair.</p>
      <a href="#shop" class="btn">Shop Now</a>
    </div>
  </div>
</section>

<section class="usp">
  <ul class="wrap">
    <li><svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5"><path d="M3 7h11v9H3zM14 10h4l3 3v3h-7"/><circle cx="7" cy="17.5" r="1.6"/><circle cx="17" cy="17.5" r="1.6"/></svg>Free Delivery</li>
    <li><svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5"><rect x="3" y="6" width="18" height="12" rx="1.5"/><circle cx="12" cy="12" r="2.6"/></svg>Cash on Delivery</li>
    <li><svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5"><path d="M4 12a8 8 0 0 1 14-5.3M20 12a8 8 0 0 1-14 5.3"/><path d="M18 3v4h-4M6 21v-4h4"/></svg>7-Day Exchange</li>
    <li><svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5"><path d="M12 3l7 3v6c0 4.4-3 7.6-7 9-4-1.4-7-4.6-7-9V6l7-3z"/><path d="M9 12l2 2 4-4"/></svg>Quality Checked</li>
  </ul>
</section>

<section class="sec" id="shop">
  <div class="wrap">
    <div class="sec-h rv"><h2>New Arrivals</h2><p>The latest pieces, just in</p></div>
    <?php if (count($zvCats) > 1): ?>
    <div class="tabs rv" id="tabs">
      <button class="on" data-cat="">All</button>
      <?php foreach ($zvCats as $c): ?><button data-cat="<?= zv_h($c) ?>"><?= zv_h($c) ?></button><?php endforeach; ?>
    </div>
    <?php endif; ?>

    <?php if (!$zvProducts): ?>
      <div class="empty rv"><b>Our new collection is arriving soon</b>Please check back shortly.</div>
    <?php else: ?>
    <div class="grid" id="grid">
      <?php foreach ($zvProducts as $p): ?>
      <a class="card rv" href="<?= zv_h($p['url']) ?>" data-cat="<?= zv_h($p['cat']) ?>">
        <div class="card-img">
          <?php if ($p['off']): ?><span class="badge"><?= (int)$p['off'] ?>% Off</span><?php endif; ?>
          <?php if ($p['img'] !== ''): ?>
            <img src="<?= zv_h($p['img']) ?>" alt="<?= zv_h($p['title']) ?>" loading="lazy">
            <?php if ($p['img2'] !== ''): ?><img class="alt" src="<?= zv_h($p['img2']) ?>" alt="" loading="lazy"><?php endif; ?>
          <?php else: ?><span class="ph">ZAVI</span><?php endif; ?>
          <span class="quick">Shop Now</span>
        </div>
        <div class="card-b">
          <div class="card-t"><?= zv_h($p['title']) ?></div>
          <?php if ($p['price'] !== ''): ?>
          <div class="card-p"><?php if ($p['was'] !== ''): ?><s><?= zv_h($p['was']) ?></s><?php endif; ?><span class="now<?= $p['was'] !== '' ? ' on-sale' : '' ?>"><?= zv_h($p['price']) ?></span></div>
          <?php endif; ?>
        </div>
      </a>
      <?php endforeach; ?>
    </div>
    <?php endif; ?>
  </div>
</section>

<section class="band">
  <div class="rv">
    <span class="eyebrow">The Zavi Promise</span>
    <h2>Pay only when your order reaches your door</h2>
    <p>Cash on delivery across Pakistan, free delivery, and a simple 7-day exchange if the size isn&rsquo;t right.</p>
    <a href="#shop" class="btn">Explore the Collection</a>
  </div>
</section>

<section class="sec pol" id="policies">
  <div class="wrap">
    <div class="sec-h rv"><h2>Our Policies</h2><p>Simple, clear and customer-first</p></div>
    <div class="pol-list rv">
      <details>
        <summary><div><h3>Easy Returns</h3><span>14 days</span></div><i></i></summary>
        <div class="pol-body">
          <p>Not happy with your purchase? Contact our customer service within 14 days of delivery and we will guide you through the return.</p>
          <ul>
            <li><strong>Return window:</strong> 14 days from the date of delivery.</li>
            <li><strong>Condition:</strong> unworn and unwashed, with original tags and packaging.</li>
            <li><strong>Process:</strong> contact us first so we can arrange the return.</li>
            <li><strong>Refund timeline:</strong> processed within 3&ndash;5 working days after we receive the item.</li>
            <li><strong>Wrong or faulty item:</strong> return delivery is free.</li>
          </ul>
        </div>
      </details>
      <details>
        <summary><div><h3>Size &amp; Product Exchange</h3><span>7 days</span></div><i></i></summary>
        <div class="pol-body">
          <p>Received the wrong size or item? Exchange it within 7 days of delivery for the correct one or another piece of equal value.</p>
          <ul>
            <li><strong>Exchange window:</strong> request within 7 days of delivery.</li>
            <li><strong>Eligible items:</strong> all products except those marked final sale.</li>
            <li><strong>Condition:</strong> unworn, in original packaging with tags attached.</li>
            <li><strong>Size / colour exchange:</strong> free, subject to availability.</li>
            <li><strong>Price difference:</strong> if you choose a higher-priced piece, you pay only the difference.</li>
          </ul>
        </div>
      </details>
      <details>
        <summary><div><h3>Quality</h3><span>Checked before dispatch</span></div><i></i></summary>
        <div class="pol-body">
          <p>Every piece is checked for stitching, fabric and finishing before it is packed and sent to you. If anything is not right when it arrives, tell us and we will make it right.</p>
        </div>
      </details>
      <details>
        <summary><div><h3>Privacy</h3><span>Your data stays private</span></div><i></i></summary>
        <div class="pol-body">
          <ul>
            <li><strong>What we collect:</strong> only what is needed to deliver your order &mdash; name, phone number and address.</li>
            <li><strong>How it is used:</strong> for order processing, delivery and customer service only.</li>
            <li><strong>Sharing:</strong> we never sell your data; it is shared only with the courier delivering your order.</li>
            <li><strong>Your rights:</strong> ask us at any time to see, correct or delete your information.</li>
          </ul>
        </div>
      </details>
      <details>
        <summary><div><h3>Customer Support</h3><span>7 days a week</span></div><i></i></summary>
        <div class="pol-body">
          <p>Our team is available Monday to Sunday, 9AM&ndash;11PM, by phone, WhatsApp and email, in Urdu and English &mdash; before and after your purchase.</p>
        </div>
      </details>
    </div>
  </div>
</section>

<footer class="ftr">
  <div class="wrap">
    <div class="ftr-grid">
      <div>
        <div class="f-brand">ZAVI</div>
        <p>Modern clothing for women and men &mdash; premium fabrics, fair prices, fast nationwide delivery.</p>
      </div>
      <div>
        <h4>Quick Links</h4>
        <ul>
          <li><a href="./">Home</a></li>
          <li><a href="#shop">New Arrivals</a></li>
          <li><a href="about">About Us</a></li>
        </ul>
      </div>
      <div>
        <h4>Customer Service</h4>
        <ul>
          <li><a href="contact">Contact Us</a></li>
          <li><a href="policy">Shipping Policy</a></li>
          <li><a href="returns">Returns &amp; Exchange</a></li>
          <li><a href="faq">FAQ</a></li>
        </ul>
      </div>
      <div>
        <h4>Contact</h4>
        <ul>
          <li>Islamabad, Lahore, Faisalabad, Pakistan</li>
          <li>+92 300 1234567</li>
          <li>info@zavicollection.pk</li>
          <li>Mon&ndash;Sun: 9AM&ndash;11PM</li>
        </ul>
      </div>
    </div>
  </div>
  <div class="ftr-bot">&copy; <?= date('Y') ?> ZAVI COLLECTION. All rights reserved.</div>
</footer>

<script>
(function () {
  var body = document.body, burger = document.getElementById('burger');
  function setMenu(open) {
    body.classList.toggle('menu-open', open);
    burger.setAttribute('aria-expanded', open ? 'true' : 'false');
  }
  burger.addEventListener('click', function () { setMenu(true); });
  document.getElementById('drawerClose').addEventListener('click', function () { setMenu(false); });
  document.getElementById('drawerBg').addEventListener('click', function () { setMenu(false); });
  document.addEventListener('keydown', function (e) { if (e.key === 'Escape') setMenu(false); });
  document.querySelectorAll('.drawer a').forEach(function (a) { a.addEventListener('click', function () { setMenu(false); }); });

  // category filter (tabs + menu links)
  function filter(cat) {
    document.querySelectorAll('#grid .card').forEach(function (c) {
      c.style.display = (!cat || c.getAttribute('data-cat') === cat) ? '' : 'none';
      if (!c.classList.contains('in')) c.classList.add('in');
    });
    document.querySelectorAll('#tabs button').forEach(function (b) { b.classList.toggle('on', b.getAttribute('data-cat') === cat); });
  }
  document.querySelectorAll('[data-cat]').forEach(function (el) {
    if (el.classList.contains('card')) return;
    el.addEventListener('click', function () { filter(el.getAttribute('data-cat') || ''); });
  });

  // reveal on scroll
  var els = document.querySelectorAll('.rv');
  if (!('IntersectionObserver' in window)) { els.forEach(function (e) { e.classList.add('in'); }); return; }
  var io = new IntersectionObserver(function (entries) {
    entries.forEach(function (en) { if (en.isIntersecting) { en.target.classList.add('in'); io.unobserve(en.target); } });
  }, { rootMargin: '0px 0px -40px 0px' });
  els.forEach(function (e) { io.observe(e); });
})();
</script>
</body>
</html>
