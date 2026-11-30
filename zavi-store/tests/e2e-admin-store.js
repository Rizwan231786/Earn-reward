// Admin > Homepage > "ZAVI Website" editor -> index.php.   node tests/e2e-admin-store.js http://127.0.0.1:8095
const { chromium } = require('playwright');
const path = require('path');
const BASE = (process.argv[2] || 'http://127.0.0.1:8095').replace(/\/$/, '');
const ROOT = path.join(__dirname, '..');
let pass = 0, fail = 0;
const ok = (c, m) => { if (c) { pass++; console.log('  ok  ' + m); } else { fail++; console.log('  FAIL ' + m); } };

(async () => {
  const b = await chromium.launch();
  const p = await b.newPage({ viewport: { width: 1280, height: 900 } });
  const errs = []; p.on('pageerror', e => errs.push(e.message));
  await p.goto(BASE + '/admin.php');
  await p.fill('input[name=user]', 'admin'); await p.fill('input[name=pass]', 'admin123');
  await p.click('button[type=submit]'); await p.waitForLoadState('networkidle');
  await p.click('.ni:has-text("Homepage")'); await p.waitForTimeout(400);
  ok(await p.isVisible('#zvStore .zvs-card'), 'website editor inside the original Homepage panel');
  ok(await p.$('#catList') !== null && await p.$('#teamList') !== null, 'original Homepage controls (categories, team) still there');

  const save = async () => { await p.click('#zvStore .sh .btn-new:has-text("Save Website")'); await p.waitForFunction(() => /save ho gayi/i.test(document.getElementById('toastW').textContent), null, { timeout: 8000 }); };
  await p.click('#zvStore summary:has-text("Hero banner")');
  await p.fill('#zvStore [data-p="hero.title"]', 'Eid Festive Edit');
  await p.setInputFiles('#zvStore [data-up="hero.img"]', path.join(ROOT, 'assets/demo/p-red-maxi.jpg'));
  await p.waitForFunction(() => /^uploads\/store\//.test(document.querySelector('#zvStore [data-p="hero.img"]').value), null, { timeout: 8000 });
  ok(true, 'hero image uploaded to uploads/store/');
  await p.click('#zvStore summary:has-text("Sections")');
  await p.click('#zvStore [data-smv="2|-1"]');                        // video above categories
  await p.uncheck('#zvStore [data-show="newsletter"]');
  await p.click('#zvStore [data-add="topnav"]');
  await p.fill('#zvStore [data-p="topnav.5.label"]', 'KIDS'); await p.fill('#zvStore [data-p="topnav.5.url"]', '?g=kids');
  await p.click('#zvStore summary:has-text("Delivery")');
  await p.fill('#zvStore [data-p="delivery.fee"]', '250'); await p.fill('#zvStore [data-p="delivery.free_over"]', '5000');
  await save(); ok(true, 'Save Website');

  const s = await b.newPage({ viewport: { width: 390, height: 844 } });
  await s.goto(BASE + '/', { waitUntil: 'networkidle' });
  ok((await s.textContent('.hero-title')) === 'Eid Festive Edit', 'hero heading changed on index.php');
  ok(/uploads\/store\//.test(await s.getAttribute('.hero img', 'src')), 'hero uses the uploaded image');
  const order = await s.$$eval('main > section', a => a.map(x => x.className.split(' ')[0]));
  ok(order.indexOf('vid') < order.indexOf('sec'), 'video moved above Shop by Category: ' + order.slice(0, 3).join(','));
  ok(!(await s.$('.news')), 'newsletter hidden');
  ok((await s.textContent('.catbar')).includes('KIDS'), 'new top-bar link');
  await s.goto(BASE + '/?p=check-shirt'); await s.click('.sz label:has-text("M")'); await s.click('[data-buy=bag]'); await s.waitForSelector('#bag.open .bag-it');
  ok((await s.textContent('#bag .bag-note')).includes('250'), 'delivery fee 250 shown under 5000');

  // restore defaults for the other tests
  await p.evaluate(async () => { const fd = new FormData(); fd.append('zv_store_action', 'save'); fd.append('data', '{}'); await fetch('admin.php', { method: 'POST', body: fd }); });
  // staff cannot edit
  const st = await b.newPage();
  const r = await st.request.post(BASE + '/admin.php', { form: { zv_store_action: 'save', data: '{"hero":{"title":"hack"}}' } });
  ok((await r.json()).ok === false, 'not logged in -> save refused');
  ok(errs.length === 0, 'no JavaScript errors' + (errs.length ? ': ' + errs.slice(0, 3).join(' | ') : ''));
  console.log(`\n${pass} passed, ${fail} failed`);
  await b.close(); process.exit(fail ? 1 : 0);
})().catch(e => { console.error(e); process.exit(1); });
