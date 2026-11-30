// End-to-end storefront checks.  Usage: node tests/e2e-storefront.js http://127.0.0.1:8095
// Needs the demo products from tests/seed-demo.php (plum-gown has S:3 M:0 L:5, black-tee stock 20).
const { chromium } = require('playwright');
const fs = require('fs'), path = require('path'), { execSync } = require('child_process');
const BASE = (process.argv[2] || 'http://127.0.0.1:8095').replace(/\/$/, '');
const ROOT = path.join(__dirname, '..');
let pass = 0, fail = 0;
const ok = (c, m) => { if (c) { pass++; console.log('  ok  ' + m); } else { fail++; console.log('  FAIL ' + m); } };
const sql = q => execSync('mysql -uroot -N clothing_store_db', { input: q }).toString().trim();
const posts = () => JSON.parse(fs.readFileSync(path.join(ROOT, 'data/posts.json')));
const stockOf = (slug, size) => { const p = posts().find(x => x.slug === slug); return size ? p.size_stock[size] : p.stock; };
const digits = s => +String(s).split('').filter(c => c >= '0' && c <= '9').join('');

(async () => {
  const b = await chromium.launch();
  const ctx = await b.newContext({ viewport: { width: 390, height: 844 } });
  const p = await ctx.newPage(); const errs = [];
  p.on('pageerror', e => errs.push(e.message));

  console.log('# header + menu');
  await p.goto(BASE + '/', { waitUntil: 'networkidle' });
  await p.click('.hdr-in > [data-open=menu]');
  await p.waitForSelector('#menu.open');
  ok(await p.isVisible('#menu .menu-nav a'), 'MENU opens the navigation drawer');
  await p.keyboard.press('Escape'); await p.waitForTimeout(400);
  ok(await p.evaluate(() => document.getElementById('menu').hidden), 'Escape closes the drawer');
  const lb = await p.locator('.logo').boundingBox();
  ok(Math.abs(lb.x + lb.width / 2 - 195) < 3, 'logo is centred (' + Math.round(lb.x + lb.width / 2) + 'px of 390)');

  console.log('# search');
  await p.click('[data-open=search]');
  await p.fill('#searchInput', 'tee');
  await p.waitForSelector('#searchRes a', { timeout: 4000 }).catch(() => {});
  ok((await p.$$('#searchRes a')).length >= 1, 'live search shows results for "tee"');
  await p.press('#searchInput', 'Enter'); await p.waitForLoadState('networkidle');
  ok(/q=tee/.test(p.url()) && (await p.$$('.grid .card')).length >= 1, 'search results page lists products');

  console.log('# wishlist');
  await p.goto(BASE + '/', { waitUntil: 'networkidle' });
  await p.click('.sec-prod .card-wish >> nth=0'); await p.waitForTimeout(600);
  ok(await p.textContent('.hdr [data-count=wish]') === '1', 'heart adds to wishlist (count 1)');
  await p.goto(BASE + '/?wishlist=1'); ok((await p.$$('.grid .card')).length === 1, 'wishlist page shows the saved product');

  console.log('# quick add + bag');
  await p.goto(BASE + '/?g=men', { waitUntil: 'networkidle' });
  await p.click('.card:has-text("BLACK COTTON") [data-quick]');
  await p.waitForSelector('#quick.open');
  await p.click('#quick .sz label:has-text("L")'); await p.click('#quick button[type=submit]');
  await p.waitForSelector('#bag.open .bag-it');
  ok(await p.textContent('.hdr [data-count=bag]') === '1', 'quick add puts 1 item in the bag and opens it');
  await p.click('#bag .qty [data-q="1"]'); await p.waitForTimeout(700);
  ok(await p.textContent('.hdr [data-count=bag]') === '2', 'bag + button increases quantity');
  await p.click('#bag [data-close=bag]'); await p.waitForTimeout(400);

  console.log('# product page');
  await p.goto(BASE + '/?p=plum-gown', { waitUntil: 'networkidle' });
  ok(await p.isDisabled('.sz input[value=M]'), 'sold-out size M cannot be selected');
  await p.click('[data-buy=bag]'); ok((await p.textContent('#buyErr')).includes('size'), 'asks for a size before adding');
  await p.click('.sz label:has-text("S")'); await p.click('[data-buy=bag]');
  await p.waitForSelector('#bag.open .bag-it');
  ok(await p.textContent('.hdr [data-count=bag]') === '3', 'ADD TO BAG adds the chosen size');
  await p.click('#bag [data-close=bag]'); await p.waitForTimeout(400);

  console.log('# guest checkout (no login)');
  const s0 = stockOf('plum-gown', 'S'), t0 = stockOf('black-tee');
  await p.goto(BASE + '/?checkout=1', { waitUntil: 'networkidle' });
  await p.click('.co-btn');
  await p.waitForLoadState('networkidle');
  ok((await p.$$('.ferr')).length >= 3, 'empty checkout shows field errors');
  await p.fill('[name=name]', 'Ayesha Test'); await p.fill('[name=phone]', '0300-1112233');
  await p.selectOption('[name=city]', 'Lahore'); await p.fill('[name=address]', 'House 12, Street 4, Model Town');
  await p.click('.co-btn'); await p.waitForLoadState('networkidle');
  const no = new URL(p.url()).searchParams.get('order');
  ok(/^ZV\d{6}[A-F0-9]{5}$/.test(no || ''), 'order placed as guest: ' + no);
  ok(sql(`SELECT CONCAT(customer_id IS NULL,'|',total,'|',city) FROM zv_orders WHERE order_no='${no}'`) === '1|12997|Lahore', 'order saved in clothing_store_db (guest, total 12997, Lahore)');
  ok(sql(`SELECT COUNT(*) FROM zv_order_items i JOIN zv_orders o ON o.id=i.order_id WHERE o.order_no='${no}'`) === '2', '2 order lines saved');
  const adm = JSON.parse(fs.readFileSync(path.join(ROOT, 'data/orders/orders_list.json'))).filter(o => o.web_order_no === no);
  ok(adm.length === 2 && adm.every(o => o.payment_method === 'cash' && o.phone === '03001112233'), 'order appears in admin Orders list (2 records)');
  ok(stockOf('plum-gown', 'S') === s0 - 1 && stockOf('black-tee') === t0 - 2, 'stock reduced (S ' + s0 + '->' + stockOf('plum-gown', 'S') + ', tee ' + t0 + '->' + stockOf('black-tee') + ')');
  ok(await p.textContent('.hdr [data-count=bag]') === '0', 'bag is empty after ordering');
  ok((await p.textContent('.done')).includes(no), 'thank-you page shows the order number');

  console.log('# track order');
  await p.goto(BASE + '/?track=1'); await p.fill('[name=order_no]', no); await p.fill('[name=phone]', '03001112233');
  await p.click('.af button[type=submit]'); await p.waitForLoadState('networkidle');
  ok((await p.textContent('.ord-box')).includes('Order received'), 'tracking shows status');
  await p.goto(BASE + '/?track=1'); await p.fill('[name=order_no]', no); await p.fill('[name=phone]', '03009999999');
  await p.click('.af button[type=submit]'); await p.waitForLoadState('networkidle');
  ok(await p.isVisible('.flash-err'), 'wrong phone cannot see the order');

  console.log('# account');
  const email = 'test' + Date.now() + '@example.com';
  await p.goto(BASE + '/?account=register');
  await p.fill('[name=name]', 'Bilal Test'); await p.fill('[name=phone]', '03214445566'); await p.fill('[name=email]', email); await p.fill('[name=password]', 'secret123');
  await p.click('.af button[type=submit]'); await p.waitForLoadState('networkidle');
  ok((await p.textContent('.page-t')).includes('HELLO, BILAL'), 'registration logs the customer in');
  await p.click('.acct-card button'); await p.waitForLoadState('networkidle');
  await p.goto(BASE + '/?account=login'); await p.fill('[name=id]', email); await p.fill('[name=password]', 'wrongpass1');
  await p.click('.af button[type=submit]'); await p.waitForLoadState('networkidle');
  ok(await p.isVisible('.flash-err'), 'wrong password rejected');
  await p.fill('[name=id]', '03214445566'); await p.fill('[name=password]', 'secret123');
  await p.click('.af button[type=submit]'); await p.waitForLoadState('networkidle');
  ok((await p.textContent('.page-t')).includes('HELLO'), 'login with mobile number works');

  console.log('# filters');
  await p.goto(BASE + '/?g=men&size[]=XL', { waitUntil: 'networkidle' });
  const t = await p.$$eval('.grid .card-t', a => a.map(x => x.textContent));
  ok(t.length === 1 && /black/i.test(t[0]), 'size filter XL -> only the black tee');
  await p.goto(BASE + '/?c=all&sort=price_asc', { waitUntil: 'networkidle' });
  const pr = (await p.$$eval('.grid .pr-now', a => a.map(x => x.textContent))).map(digits);
  ok(pr.length > 1 && pr.every((v, i) => !i || pr[i - 1] <= v), 'sort price low-high ' + pr.join(','));

  ok(errs.length === 0, 'no JavaScript errors' + (errs.length ? ': ' + errs.join(' | ') : ''));
  console.log(`\n${pass} passed, ${fail} failed`);
  await b.close(); process.exit(fail ? 1 : 0);
})().catch(e => { console.error(e); process.exit(1); });
