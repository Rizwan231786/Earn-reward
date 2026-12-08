// Admin (Germanyshop-style) New Post -> AI Fill with photo -> clothing fields -> storefront.
// Usage: node tests/e2e-admin.js http://127.0.0.1:8095   (PHP started with ZV_GROQ_URL pointing at tests/mock-ai.js)
const { chromium } = require('playwright');
const fs = require('fs'), path = require('path');
const BASE = (process.argv[2] || 'http://127.0.0.1:8095').replace(/\/$/, '');
const ROOT = path.join(__dirname, '..');
const LOG = path.join(__dirname, '.mock-ai-log.json');
let pass = 0, fail = 0;
const ok = (c, m) => { if (c) { pass++; console.log('  ok  ' + m); } else { fail++; console.log('  FAIL ' + m); } };
const post = slug => JSON.parse(fs.readFileSync(path.join(ROOT, 'data/posts.json'))).find(p => p.slug === slug);

(async () => {
  try { fs.unlinkSync(LOG); } catch (e) {}
  const b = await chromium.launch();
  const p = await b.newPage({ viewport: { width: 1280, height: 900 } });
  const errs = []; p.on('pageerror', e => errs.push(e.message));
  p.on('dialog', d => d.accept());

  console.log('# login (original admin screen)');
  await p.goto(BASE + '/admin.php');
  await p.fill('input[name=user]', 'admin'); await p.fill('input[name=pass]', 'admin123');
  await p.click('button[type=submit], input[type=submit]'); await p.waitForLoadState('networkidle');
  ok(await p.isVisible('.sb-nav'), 'admin dashboard with sidebar');
  ok((await p.title()).includes('ZAVI COLLECTION'), 'branded ZAVI COLLECTION');
  const nav = await p.$$eval('.sb-nav .ni', a => a.map(x => x.textContent.trim().replace(/\s+/g, ' ')));
  ok(['Dashboard', 'New Post', 'All Posts', 'Orders', 'Homepage'].every(n => nav.some(x => x.startsWith(n))), 'original sidebar kept: ' + nav.join(' | '));

  console.log('# AI key (test key -> local mock)');
  await p.evaluate(async () => { const fd = new FormData(); fd.append('save_api_key', '1'); fd.append('provider', 'groq'); fd.append('api_key', 'gsk_' + 'x'.repeat(40)); await fetch('admin.php', { method: 'POST', body: fd }); });
  await p.reload({ waitUntil: 'networkidle' });

  console.log('# New Post: title + photo -> AI Fill');
  await p.click('.ni-newpost'); await p.waitForTimeout(400);
  ok(await p.isVisible('#pClothSec'), 'Clothing Details section is in New Post');
  await p.setInputFiles('#pImgs', path.join(ROOT, 'assets/demo/p-ivory-dress.jpg'));
  await p.waitForSelector('#imgEditorMod.open', { timeout: 5000 }).catch(() => {});
  await p.evaluate(() => skipImgEdit()); await p.waitForTimeout(400);           // keep photo as is
  await p.fill('#pTitle', ''); await p.type('#pTitle', 'ivory lawn 3 piece', { delay: 10 });
  await p.waitForSelector('#aiBtnMain', { state: 'visible', timeout: 5000 });
  await p.click('#aiBtnMain');
  await p.waitForFunction(() => !document.getElementById('aiModal').classList.contains('show') && document.getElementById('pDesc').value.length > 10, null, { timeout: 20000 });
  const log = JSON.parse(fs.readFileSync(LOG));
  ok(log.length >= 1 && log[0].images === 1 && /llama-4-scout/.test(log[0].model), 'photo was sent to the AI (' + (log[0] && log[0].model) + ', images=' + (log[0] && log[0].images) + ')');
  ok(/clothing brand in Pakistan/.test(log[0].prompt), 'clothing prompt used');
  const v = id => p.$eval('#' + id, e => e.value);
  ok((await v('pTitle')) === 'Ivory Embroidered Lawn 3 Piece Suit', 'title improved by AI');
  ok(!/Rs\.?\s*4,?999/.test(await v('pDesc')), 'price sentence removed from AI description');
  ok((await v('pFabric')) === 'Lawn' && (await v('pGender')) === 'women', 'fabric (named in title) + gender filled');
  ok((await v('pEmbroidery')) === 'Neckline embroidery' && (await v('pSubcat')) === '3 Piece', 'embroidery + sub-category filled');
  ok((await v('pMetaTitle')).length > 10 && (await v('pKeywords')).length > 3, 'SEO filled');
  ok((await v('pColors')) === '' && (await p.$$('#pSizeChips button.on')).length === 0, 'colours/sizes NOT auto-filled (admin confirms)');
  ok(await p.isVisible('#pAiSug [data-c="Ivory"]'), 'AI colour suggestions shown');
  const specs = await p.$$eval('#specW input', a => a.map(x => x.value).join('|'));
  ok(!/Price|4999/.test(specs) && /3 Piece/.test(specs), 'empty/price spec rows dropped');

  console.log('# admin confirms colours, sizes, stock, price');
  await p.click('#pAiSug [data-c="Ivory"]');
  ok((await v('pColors')) === 'Ivory', 'clicking a suggestion adds the colour');
  for (const s of ['S', 'M', 'L']) await p.click(`#pSizeChips button[data-s="${s}"]`);
  await p.fill('#pSizeStock input[data-s="S"]', '2'); await p.fill('#pSizeStock input[data-s="M"]', '0');
  await p.check('#pIsNew'); await p.check('#pIsTrending');
  await p.fill('#pSku', 'ZV-LW-301');
  await p.fill('#pOrigNum', '9999'); await p.dispatchEvent('#pOrigNum', 'input');
  await p.fill('#pBasePrice', '7999'); await p.dispatchEvent('#pBasePrice', 'input');
  await p.fill('#pSlug', 'ivory-lawn-3pc');
  await p.click('#subBtn');
  await p.waitForFunction(() => /created/i.test((document.getElementById('toast') || document.body).textContent), null, { timeout: 30000 }).catch(() => {});
  await p.waitForTimeout(800);
  const np = post('ivory-lawn-3pc');
  ok(!!np, 'post saved by the original create_post');
  if (np) {
    ok(np.fabric === 'Lawn' && np.gender === 'women' && np.colors === 'Ivory' && np.sku === 'ZV-LW-301', 'clothing fields saved with the post');
    ok(JSON.stringify(np.sizes) === '["S","M","L"]' && np.size_stock.S === 2 && np.size_stock.M === 0 && np.size_stock.L === undefined, 'sizes + per-size stock saved');
    ok(np.is_new === true && np.is_trending === true && np.images.length === 1, 'flags + image saved');
  }

  console.log('# storefront shows it');
  const s = await b.newPage({ viewport: { width: 390, height: 844 } });
  await s.goto(BASE + '/?p=ivory-lawn-3pc', { waitUntil: 'networkidle' });
  ok((await s.textContent('.pi-t')).includes('Ivory Embroidered Lawn'), 'product page on index.php');
  ok(await s.isDisabled('.sz input[value=M]') && !(await s.isDisabled('.sz input[value=L]')), 'M sold out, L available');
  ok((await s.textContent('.pi-p')).includes('PKR.7,999'), 'price PKR.7,999 with sale');
  ok((await s.textContent('.acc')).includes('Lawn'), 'fabric shown in details');
  await s.goto(BASE + '/', { waitUntil: 'networkidle' });
  ok((await s.$$('.sec-prod .card-t')).length > 0 && (await s.content()).includes('ivory-lawn-3pc'), 'appears on the homepage (New In / Trending)');

  console.log('# Edit Post keeps + updates clothing fields');
  await p.evaluate(() => openEdit('ivory-lawn-3pc')); await p.waitForTimeout(1200);
  ok((await v('eFabric')) === 'Lawn' && (await p.$$('#eSizeChips button.on')).length === 3, 'edit form prefilled');
  await p.fill('#eFabric', 'Lawn'); await p.fill('#eSizeStock input[data-s="M"]', '4');
  await p.click('#eSubBtn'); await p.waitForTimeout(2500);
  ok(post('ivory-lawn-3pc').size_stock.M === 4, 'edit saved new stock for M');
  await s.goto(BASE + '/?p=ivory-lawn-3pc', { waitUntil: 'networkidle' });
  ok(!(await s.isDisabled('.sz input[value=M]')), 'storefront updated: M back in stock');

  ok(errs.length === 0, 'no JavaScript errors in admin' + (errs.length ? ': ' + errs.slice(0, 3).join(' | ') : ''));
  console.log(`\n${pass} passed, ${fail} failed`);
  await b.close(); process.exit(fail ? 1 : 0);
})().catch(e => { console.error(e); process.exit(1); });
