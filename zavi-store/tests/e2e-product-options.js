// Everything set in admin.php > New Post shows on index.php and works in the bag/checkout.
// Usage: node tests/e2e-product-options.js http://127.0.0.1:8095   (after php tests/seed-demo.php)
const { chromium } = require('playwright');
const fs = require('fs'), path = require('path'), { execSync } = require('child_process');
const BASE = (process.argv[2] || 'http://127.0.0.1:8095').replace(/\/$/, '');
const ROOT = path.join(__dirname, '..');
let pass = 0, fail = 0;
const ok = (c, m) => { if (c) { pass++; console.log('  ok  ' + m); } else { fail++; console.log('  FAIL ' + m); } };
const sql = q => execSync('mysql -uroot -N clothing_store_db', { input: q }).toString().trim();

(async () => {
  const b = await chromium.launch();
  const p = await b.newPage({ viewport: { width: 390, height: 844 } });
  const errs = []; p.on('pageerror', e => errs.push(e.message));
  await p.goto(BASE + '/?p=ivory-dress', { waitUntil: 'networkidle' });

  console.log('# admin options on the product page');
  const body = await p.textContent('main');
  ok(await p.isVisible('.deal') && body.includes('ZAVI10') && !body.includes('OLD50'), 'live promo code strip (expired code hidden)');
  ok((await p.textContent('.pi-badge')) === '20% OFF', 'admin discount badge');
  ok((await p.textContent('.pi-rate')).includes('4.7') && (await p.textContent('.pi-rate')).includes('3 reviews'), 'rating 4.7 from 3 approved reviews');
  ok((await p.$$('.vr input')).length === 2, 'two variants');
  ok((await p.getAttribute('.btn-wa', 'href')).startsWith('https://wa.me/923001234567'), 'WhatsApp button uses the admin link');
  ok(body.includes('THE DESIGN') || body.includes('The design'), 'rich description (heading)');
  const rte = await p.innerHTML('.rte');
  ok(!/<script|onclick|onerror|javascript:/i.test(rte), 'description is sanitised (no script / handlers / javascript:)');
  ok((await p.$$('.rte .dimg img')).length === 1, 'detail image shown');
  ok((await p.$$eval('.feat li', a => a.map(x => x.textContent))).join('|') === 'Soft pleated skirt|Concealed back zip', 'key features');
  const spec = await p.textContent('.spec');
  ok(spec.includes('Pieces') && spec.includes('Neckline') && !spec.includes('Empty'), 'specifications (empty rows dropped)');
  ok((await p.$$('.hl-it')).length === 2, 'product highlights');
  ok(body.includes('PLEASE NOTE'), 'legal notice');
  ok(!body.includes('NOT APPROVED YET') && (await p.$$('.rv-it')).length === 3, 'only approved reviews listed');
  ok((await p.textContent('.rv-rep')).includes('speeding up delivery'), 'admin reply shown under the review');
  const rel = await p.$$eval('.sec-prod .card-t', a => a.map(x => x.textContent.toLowerCase()));
  ok(rel[0].includes('camel') && rel[1].includes('floral'), 'related products chosen in admin come first');

  console.log('# variant + quantity discount + coupon');
  await p.click('[data-buy=bag]'); ok((await p.textContent('#buyErr')).includes('option'), 'asks to choose an option');
  await p.click('.vr label:has-text("Unstitched")');
  ok((await p.textContent('#piPrice')).includes('PKR.4,999'), 'price changes to the variant price');
  ok((await p.getAttribute('.gal-main .gal-it img', 'src')).includes('v-unstitched'), 'variant photo shown');
  await p.click('.sz label:has-text("M")');
  await p.click('[data-tq="2"]');
  ok((await p.inputValue('[name=qty]')) === '2' && (await p.textContent('#tierNote')).includes('10%'), 'quantity tier selects 2 pieces, shows 10% saving');
  await p.click('[data-buy=bag]'); await p.waitForSelector('#bag.open .bag-it');
  const bag = await p.textContent('#bag');
  ok(bag.includes('Unstitched') && bag.includes('Quantity discount 10%') && bag.includes('PKR.8,998'), 'bag: variant, 10% off, PKR.8,998');
  await p.goto(BASE + '/?checkout=1', { waitUntil: 'networkidle' });
  await p.fill('#cpn', 'nope'); await p.click('.coupon button'); await p.waitForTimeout(500);
  ok(await p.isVisible('.toast.err'), 'wrong code rejected');
  await p.fill('#cpn', 'zavi10'); await p.click('.coupon button'); await p.waitForLoadState('networkidle'); await p.waitForTimeout(400);
  const sum = await p.textContent('.co-sum');
  ok(sum.includes('ZAVI10') && sum.includes('PKR.8,098'), 'code ZAVI10 applied: total PKR.8,098');
  await p.fill('[name=name]', 'Variant Test'); await p.fill('[name=phone]', '03005556677');
  await p.selectOption('[name=city]', 'Karachi'); await p.fill('[name=address]', 'Flat 3, Block 7, Clifton');
  await p.click('.co-btn'); await p.waitForLoadState('networkidle');
  const no = new URL(p.url()).searchParams.get('order');
  ok(!!no, 'order placed: ' + no);
  ok(sql(`SELECT CONCAT(subtotal,'|',discount,'|',coupon,'|',total) FROM zv_orders WHERE order_no='${no}'`) === '9998|1900|ZAVI10|8098', 'DB: subtotal 9998, discount 1900, coupon ZAVI10, total 8098');
  ok(sql(`SELECT CONCAT(variant,'|',unit_price,'|',line_total) FROM zv_order_items i JOIN zv_orders o ON o.id=i.order_id WHERE o.order_no='${no}'`) === 'Unstitched|4999|8098', 'DB item: variant + price');
  const adm = JSON.parse(fs.readFileSync(path.join(ROOT, 'data/orders/orders_list.json'))).find(o => o.web_order_no === no);
  ok(adm && /Option: Unstitched/.test(adm.variant) && adm.coupon === 'ZAVI10' && adm.coupon_percent === 10 && adm.total_amount === 8098, 'admin Orders record: option, coupon, amount');
  ok((await p.textContent('.done')).includes('ZAVI10'), 'thank-you page shows the discount');

  console.log('# write a review (goes to admin for approval)');
  await p.goto(BASE + '/?p=ivory-dress', { waitUntil: 'networkidle' });
  await p.click('.rev-h [data-open=revform]'); await p.waitForSelector('#revform:not([hidden])');
  await p.click('label[for=rt4]'); await p.fill('#revform [name=name]', 'Review Tester'); await p.fill('#revform [name=text]', 'Lovely pleats, true to size.');
  await p.click('#revform button[type=submit]');
  await p.waitForFunction(() => /after approval/.test(document.getElementById('toast').textContent), null, { timeout: 8000 }).catch(() => {});
  const rj = JSON.parse(fs.readFileSync(path.join(ROOT, 'data/posts/ivory-dress/reviews.json'))).find(r => r.name === 'Review Tester');
  ok(rj && rj.approved === false && rj.rating === 4, 'review saved as pending (rating 4) for admin > Reviews');
  await p.reload({ waitUntil: 'networkidle' });
  ok(!(await p.textContent('main')).includes('Lovely pleats'), 'pending review not public yet');

  console.log('# admin.php > Reviews: approve, edit, reply -> website');
  const a = await b.newPage();
  await a.goto(BASE + '/admin.php'); await a.fill('input[name=user]', 'admin'); await a.fill('input[name=pass]', 'admin123');
  await a.click('button[type=submit]'); await a.waitForLoadState('networkidle');
  const rev = async (params) => a.evaluate(async (pr) => { const fd = new FormData(); Object.keys(pr).forEach(k => fd.append(k, pr[k])); return (await fetch('admin.php', { method: 'POST', body: fd })).json(); }, Object.assign({ slug: 'ivory-dress' }, params));
  ok((await rev({ rev_action: 'approve', id: rj.id })).ok, 'admin approves the review');
  ok((await rev({ rev_action: 'edit', id: rj.id, name: 'Review Tester', rating: 5, text: 'Lovely pleats, true to size. Edited by admin.' })).ok, 'admin edits text + rating');
  ok((await rev({ rev_action: 'reply', parent_id: rj.id, text: 'Thank you for shopping with us!' })).ok, 'admin replies');
  await p.reload({ waitUntil: 'networkidle' });
  const page2 = await p.textContent('main');
  ok(page2.includes('Edited by admin.') && page2.includes('Thank you for shopping with us!'), 'approved + edited review and reply now on the website');
  ok((await p.textContent('.pi-rate')).includes('4 reviews') && (await p.textContent('.pi-rate')).includes('4.8'), 'rating updated: 4.8 from 4 reviews');

  ok(errs.length === 0, 'no JavaScript errors' + (errs.length ? ': ' + errs.join(' | ') : ''));
  console.log(`\n${pass} passed, ${fail} failed`);
  await b.close(); process.exit(fail ? 1 : 0);
})().catch(e => { console.error(e); process.exit(1); });
