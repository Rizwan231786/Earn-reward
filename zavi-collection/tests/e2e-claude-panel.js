// Claude side panel in the admin (with the mock Claude API from tests/mock-ai-server.js).
//   BASE=… ADMIN_EMAIL=… ADMIN_PASS=… MOCK_AI_LOG=… node tests/e2e-claude-panel.js
const { chromium, devices } = require('playwright');
const { spawnSync } = require('child_process');
const fs = require('fs');
const path = require('path');
const BASE = process.env.BASE || 'http://127.0.0.1:8080';
const LOG = process.env.MOCK_AI_LOG;
const SHOTS = process.env.SHOTS || path.join(__dirname, 'screenshots');
fs.mkdirSync(SHOTS, { recursive: true });
const results = [];
const check = (n, ok, d) => { results.push(ok); console.log((ok ? '  PASS ' : '  FAIL ') + n + (ok ? '' : ' — ' + (d || ''))); };
const sql = (q) => spawnSync('mysql', ['-N', '-B', 'clothing_store_db', '-e', q], { encoding: 'utf8' }).stdout.trim();

(async () => {
  const b = await chromium.launch(); const ctx = await b.newContext({ viewport: { width: 1440, height: 900 } }); const p = await ctx.newPage();
  const errs = []; p.on('pageerror', e => errs.push(e.message)); p.on('dialog', d => d.accept());
  await p.goto(BASE + '/admin.php'); await p.fill('input[name=email]', process.env.ADMIN_EMAIL || 'owner@zavi.test'); await p.fill('input[name=password]', process.env.ADMIN_PASS || 'OwnerPass123');
  await Promise.all([p.waitForNavigation(), p.click('button.btn-primary')]);

  // 1. no API key yet -> setup help + "Open Claude beside this page"
  sql("UPDATE store_settings SET svalue='' WHERE skey='ai_provider'");
  await p.goto(BASE + '/admin.php?p=products');
  await p.click('[data-cp-open]');
  check('Claude button opens the side panel on any admin page', await p.locator('#claudePanel').isVisible());
  check('without a key it explains the API key and offers the beside-window option', await p.locator('#claudePanel .cp-setup').isVisible() && await p.locator('[data-cp-beside]').isVisible());
  const [pop] = await Promise.all([ctx.waitForEvent('page'), p.click('[data-cp-beside]')]);
  check('"Open Claude beside this page" opens claude.ai with the request pre-written', /^https:\/\/claude\.ai\/new\?q=ZAVI/.test(pop.url()), pop.url());
  await pop.close(); await p.click('[data-cp-close]');

  // 2. set the key, create a draft with photos the normal way
  await p.goto(BASE + '/admin.php?p=settings#ai');
  await p.selectOption('[data-ai-provider]', 'anthropic'); await p.fill('#aiForm input[name="ai_key"]', 'sk-ant-good-key-panel');
  await Promise.all([p.waitForNavigation(), p.click('#aiForm button.btn-primary')]);
  await p.goto(BASE + '/admin.php?p=product_new');
  await p.fill('#pnTitle', 'Panel Test Lawn Suit');
  await p.setInputFiles('#pnFiles', ['p-floral-dress.jpg', 'p-red-maxi.jpg', 'p-red-maxi-2.jpg'].map(f => path.join(__dirname, '..', 'assets/seed', f)));
  await Promise.all([p.waitForURL(/p=product&id=\d+/), p.click('#pnManual')]);
  const pid = p.url().match(/id=(\d+)/)[1];
  if (LOG) fs.writeFileSync(LOG, '');

  // 3. Complete this product from the side panel
  await p.click('[data-cp-open]');
  check('panel shows quick actions for this product', await p.locator('[data-cp-chip]', { hasText: 'Complete this product' }).isVisible());
  check('panel knows the page context', (await p.textContent('.cp-ctx')).includes('Product #' + pid));
  await p.screenshot({ path: path.join(SHOTS, 'claude-panel-editor.png') });
  await Promise.all([p.waitForNavigation({ timeout: 60000 }), p.click('[data-cp-chip]:has-text("Complete this product")')]); // editor refreshes itself after Claude saves
  await p.waitForSelector('#claudePanel:not([hidden]) .cp-assistant >> text=Ho gaya', { timeout: 15000 });
  check('after the refresh the panel is still open with the conversation', await p.locator('.cp-msg.cp-action', { hasText: 'Looked at the photos' }).count() >= 1);
  const sd = sql(`SELECT short_description FROM products WHERE id=${pid}`);
  check('Claude really received all 3 photos (via the tool result)', sd.includes('(3 photos seen)'), sd);
  check('content saved; invented price removed; owner title kept', sql(`SELECT name FROM products WHERE id=${pid}`) === 'Panel Test Lawn Suit' && !sql(`SELECT description FROM products WHERE id=${pid}`).includes('Rs.'));
  check('editor now shows the AI draft notice', await p.locator('.pe-ai-info').isVisible());
  const calls = fs.readFileSync(LOG, 'utf8').trim().split('\n').map(JSON.parse).filter(r => r.url === '/agent');
  check('Claude API called with the store tools, history append-only every step', calls.length === 3 && calls.every(c => c.tools >= 19 && c.appendOnly), JSON.stringify(calls));
  check('photos reached Claude as image blocks', calls.some(c => c.imagesInLastResult === 3));
  await p.screenshot({ path: path.join(SHOTS, 'claude-panel-done.png') });

  // 4. orders question from another page
  await p.goto(BASE + '/admin.php?p=orders');
  await p.fill('[data-cp-input]', 'Show pending orders'); await p.press('[data-cp-input]', 'Enter');
  await p.waitForSelector('.cp-assistant >> text=pending orders hain', { timeout: 20000 });
  check('answers order questions on the orders page', true);
  await p.click('[data-cp-new]'); await p.waitForTimeout(600);
  check('New chat clears the conversation', (await p.locator('.cp-msg').count()) === 1);

  // 5. mobile
  const m = await b.newContext({ ...devices['iPhone 13'] }); const mp = await m.newPage();
  await mp.goto(BASE + '/admin.php'); await mp.fill('input[name=email]', process.env.ADMIN_EMAIL || 'owner@zavi.test'); await mp.fill('input[name=password]', process.env.ADMIN_PASS || 'OwnerPass123'); await Promise.all([mp.waitForNavigation(), mp.click('button.btn-primary')]);
  await mp.goto(BASE + '/admin.php?p=product&id=' + pid); await mp.click('[data-cp-open]');
  const box = await mp.locator('#claudePanel').boundingBox();
  check('on a phone the panel fills the screen', box.width >= 389 && box.x === 0);
  check('no JavaScript errors', errs.length === 0, errs.join('; '));
  await b.close();
  console.log(results.filter(Boolean).length + '/' + results.length + ' passed');
  process.exit(results.every(Boolean) ? 0 : 1);
})();
