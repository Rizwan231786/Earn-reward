// End-to-end tests for ZAVI COLLECTION. Run against a live install:
//   BASE=http://127.0.0.1:8080 ADMIN_EMAIL=… ADMIN_PASS=… PRIVATE_DIR=… node tests/e2e.js
// Requires: Playwright (Chromium), the mysql CLI with access to clothing_store_db,
// and tests/mock-ai-server.js running with config ai_endpoints pointing at it.
const { chromium, devices } = require('playwright');
const { spawnSync } = require('child_process');
const fs = require('fs');
const path = require('path');

const BASE = process.env.BASE || 'http://127.0.0.1:8080';
const ADMIN_EMAIL = process.env.ADMIN_EMAIL || 'owner@zavi.test';
const ADMIN_PASS = process.env.ADMIN_PASS || 'OwnerPass123';
const PRIVATE_DIR = process.env.PRIVATE_DIR || '';
const MOCK_LOG = process.env.MOCK_AI_LOG || path.join(__dirname, 'mock-ai-requests.jsonl');
const SHOTS = process.env.SHOTS || path.join(__dirname, 'screenshots');
const ROOT = path.join(__dirname, '..');
fs.mkdirSync(SHOTS, { recursive: true });

const results = [];
function check(scenario, name, ok, detail) { results.push({ scenario, name, ok: !!ok, detail: detail || '' }); console.log((ok ? '  PASS ' : '  FAIL ') + '[' + scenario + '] ' + name + (detail && !ok ? ' — ' + detail : '')); }
function sql(q) { const r = spawnSync('mysql', ['-N', '-B', 'clothing_store_db', '-e', q], { encoding: 'utf8' }); if (r.status) throw new Error(r.stderr); return r.stdout.trim(); }
function sqlRaw(db, q) { return spawnSync('mysql', ['-N', '-B', db, '-e', q], { encoding: 'utf8' }).stdout.trim(); }
const U = (r, qs) => BASE + '/index.php?route=' + r + (qs ? '&' + qs : '');
const uid = Date.now().toString().slice(-6);
const jsErrors = [];
function watch(page, label) {
  page.on('pageerror', e => jsErrors.push(label + ': ' + e.message));
  page.on('console', m => { if (m.type() === 'error' && !/favicon|fonts\.g|Failed to load resource/.test(m.text())) jsErrors.push(label + ' console: ' + m.text()); });
}
async function scenario(n, title, fn) {
  console.log('\n#' + n + ' ' + title);
  try { await fn(); } catch (e) { check(n, 'no exception', false, e.message.split('\n')[0]); }
}
async function noHScroll(page) { return page.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth + 1); }

(async () => {
  const browser = await chromium.launch();
  const before = { gsDb: sqlRaw('germanyshop_db', 'CHECKSUM TABLE products'), gsRows: sqlRaw('germanyshop_db', 'SELECT COUNT(*) FROM products'), gsJson: process.env.GS_JSON && fs.existsSync(process.env.GS_JSON) ? fs.readFileSync(process.env.GS_JSON, 'utf8') : null };

  // ------------------------------------------------------------ 1–2 mobile navigation on real device profiles
  const profiles = [['iPhone 13', devices['iPhone 13']], ['Pixel 5', devices['Pixel 5']], ['Galaxy S9+ (360px)', devices['Galaxy S9+']], ['iPhone SE', devices['iPhone SE']], ['iPad Mini (768px)', devices['iPad Mini']]];
  for (const [name, dev] of profiles) {
    await scenario('1-2', 'Mobile menu on ' + name, async () => {
      const ctx = await browser.newContext({ ...dev }); const page = await ctx.newPage(); watch(page, name);
      await page.goto(U('home'));
      // scroll down, then up a little (as a user does) so the auto-hiding sticky header is visible
      await page.evaluate(() => window.scrollTo(0, 600)); await page.waitForTimeout(200);
      await page.evaluate(() => window.scrollTo(0, 550)); await page.waitForTimeout(300);
      const y0 = await page.evaluate(() => Math.round(scrollY));
      const btn = page.locator('#menuButton');
      check('1', name + ': hamburger visible', await btn.isVisible());
      await btn.tap();
      await page.waitForTimeout(450);
      const st = await page.evaluate(() => {
        const nav = document.getElementById('mobileNav'), panel = document.getElementById('mobileNavPanel'), r = panel.getBoundingClientRect();
        const topEl = document.elementFromPoint(r.left + r.width / 2, r.top + 120);
        return { open: nav.classList.contains('is-open'), left: Math.round(r.left), width: r.width, vw: innerWidth, onTop: panel.contains(topEl), locked: document.body.style.position === 'fixed', expanded: document.getElementById('menuButton').getAttribute('aria-expanded'), z: getComputedStyle(nav).zIndex,
                 links: Array.from(panel.querySelectorAll('.mnav-links > a, .mnav-toggle, .mnav-foot a')).map(a => a.textContent.trim().split(/\s{2,}|\n/)[0]) };
      });
      check('1', name + ': menu opens (class + aria-expanded)', st.open && st.expanded === 'true', JSON.stringify(st));
      check('1', name + ': drawer fully on screen', st.left === 0 && st.width <= st.vw, 'left=' + st.left + ' width=' + st.width);
      check('1', name + ': drawer is above all content (hit-test)', st.onTop);
      check('1', name + ': background scroll locked', st.locked);
      const want = ['Home', 'New Arrivals', 'Men', 'Women', 'Categories', 'Sale', 'My Account', 'Wishlist', 'Cart'];
      check('1', name + ': has all 9 required items', want.every(w => st.links.some(l => l.startsWith(w))), st.links.join('|'));
      if (name === 'iPhone 13') await page.screenshot({ path: path.join(SHOTS, 'mobile-menu-open.png') });
      // categories accordion
      await page.locator('[data-mnav-toggle]').tap(); await page.waitForTimeout(150);
      check('1', name + ': Categories expands', await page.locator('#mnavCats').isVisible());
      // close: button
      await page.locator('.mnav-close').tap(); await page.waitForTimeout(450);
      let s2 = await page.evaluate(() => ({ open: document.getElementById('mobileNav').classList.contains('is-open'), locked: document.body.style.position === 'fixed', y: scrollY, vis: getComputedStyle(document.getElementById('mobileNav')).visibility }));
      check('2', name + ': close button closes, scroll position restored exactly', !s2.open && !s2.locked && Math.abs(s2.y - y0) <= 1 && y0 > 300 && s2.vis === 'hidden', JSON.stringify(s2) + ' y0=' + y0);
      // close: Escape
      await btn.tap(); await page.waitForTimeout(400); await page.keyboard.press('Escape'); await page.waitForTimeout(400);
      check('2', name + ': Escape closes', !(await page.evaluate(() => document.getElementById('mobileNav').classList.contains('is-open'))));
      // close: outside click (backdrop, right of panel)
      await btn.tap(); await page.waitForTimeout(400);
      const vw = await page.evaluate(() => innerWidth);
      const pw = await page.evaluate(() => document.getElementById('mobileNavPanel').getBoundingClientRect().right);
      if (pw < vw - 10) { await page.touchscreen.tap(vw - 8, 300); await page.waitForTimeout(400); check('2', name + ': tap outside closes', !(await page.evaluate(() => document.getElementById('mobileNav').classList.contains('is-open')))); }
      else { await page.keyboard.press('Escape'); await page.waitForTimeout(400); check('2', name + ': (panel is full width — outside tap n/a)', true); }
      // close: link click navigates and menu is closed
      await btn.tap(); await page.waitForTimeout(400);
      await Promise.all([page.waitForURL(/new=1/), page.locator('.mnav-links a', { hasText: 'New Arrivals' }).tap()]);
      await page.waitForTimeout(300);
      const s3 = await page.evaluate(() => ({ open: document.getElementById('mobileNav').classList.contains('is-open'), locked: document.body.style.position === 'fixed' }));
      check('2', name + ': link navigates; menu closed on new page', !s3.open && !s3.locked);
      // back button (bfcache) never shows an open menu
      await btn.tap(); await page.waitForTimeout(300);
      await Promise.all([page.waitForURL(/route=shop$|sale=1/), page.locator('.mnav-links a.nav-sale').tap()]);
      await page.goBack(); await page.waitForTimeout(500);
      check('2', name + ': after Back the menu is closed', !(await page.evaluate(() => document.getElementById('mobileNav').classList.contains('is-open') || document.body.style.position === 'fixed')));
      await ctx.close();
    });
  }
  await scenario('1-2', 'Desktop + resilience', async () => {
    const ctx = await browser.newContext({ viewport: { width: 1366, height: 820 } }); const page = await ctx.newPage(); watch(page, 'desktop');
    await page.goto(U('home'));
    check('1', 'desktop: hamburger hidden, main nav visible', !(await page.locator('#menuButton').isVisible()) && await page.locator('.hdr-nav').isVisible());
    // open on a narrow window, then widen: menu must close itself
    await page.setViewportSize({ width: 390, height: 800 }); await page.locator('#menuButton').click(); await page.waitForTimeout(350);
    await page.setViewportSize({ width: 1300, height: 800 }); await page.waitForTimeout(350);
    check('2', 'resize to desktop closes the menu and unlocks scroll', !(await page.evaluate(() => document.getElementById('mobileNav').classList.contains('is-open') || document.body.style.position === 'fixed')));
    // missing elements must not throw
    const p2 = await ctx.newPage(); const errs = []; p2.on('pageerror', e => errs.push(e.message));
    await p2.route('**/index.php?route=shop*', async r => { const res = await r.fetch(); let b = await res.text(); b = b.replace(/<div class="mnav"[\s\S]*?<aside class="drawer"/, '<aside class="drawer"').replace(/<button type="button" class="icon-btn hdr-menu"[\s\S]*?<\/button>/, ''); r.fulfill({ response: res, body: b }); });
    await p2.goto(U('shop')); await p2.waitForTimeout(500);
    check('2', 'no JavaScript errors when the menu markup is missing', errs.length === 0, errs.join('; '));
    await ctx.close();
  });

  // ------------------------------------------------------------ 3–5 accounts
  const cust = { name: 'Ayesha Khan', email: 'ayesha' + uid + '@example.com', phone: '0301' + uid.padStart(7, '1'), pass: 'Secret123!' };
  const mctx = await browser.newContext({ ...devices['iPhone 13'] }); const mp = await mctx.newPage(); watch(mp, 'account');
  await scenario(3, 'Customer can register', async () => {
    await mp.goto(U('account', 'tab=register'));
    await mp.fill('#register input[name="name"]', cust.name); await mp.fill('#register input[name="phone"]', cust.phone);
    await mp.fill('#register input[name="email"]', cust.email); await mp.fill('#register input[name="password"]', cust.pass); await mp.fill('#register input[name="password2"]', cust.pass);
    await Promise.all([mp.waitForNavigation(), mp.click('#register button')]);
    check(3, 'lands on account dashboard', await mp.locator('h1', { hasText: 'Hello, Ayesha' }).isVisible());
    const row = sql(`SELECT password_hash FROM customers WHERE email='${cust.email}'`);
    check(3, 'password stored as bcrypt/argon hash (not plain text)', /^\$2y\$|^\$argon/.test(row) && !row.includes(cust.pass));
    // duplicate email rejected
    const ctx2 = await browser.newContext(); const p2 = await ctx2.newPage();
    await p2.goto(U('account', 'tab=register')); await p2.fill('#register input[name="name"]', 'Dup'); await p2.fill('#register input[name="phone"]', '03129999999'); await p2.fill('#register input[name="email"]', cust.email); await p2.fill('#register input[name="password"]', 'abcdefgh1'); await p2.fill('#register input[name="password2"]', 'abcdefgh1');
    await Promise.all([p2.waitForNavigation(), p2.click('#register button')]);
    check(3, 'duplicate email is rejected with a message', await p2.locator('.field-err', { hasText: 'already exists' }).isVisible());
    await ctx2.close();
  });
  await scenario(5, 'Customer can log out', async () => {
    await Promise.all([mp.waitForNavigation(), mp.click('[data-logout]')]);
    await mp.goto(U('account'));
    check(5, 'after logout the account page asks to sign in', await mp.locator('h1', { hasText: 'Sign in' }).isVisible());
  });
  await scenario(4, 'Customer can log in (email and mobile number)', async () => {
    await mp.fill('#login input[name="identifier"]', cust.email); await mp.fill('#login input[name="password"]', 'wrong-pass');
    await Promise.all([mp.waitForNavigation(), mp.click('#login button')]);
    check(4, 'wrong password shows an error', await mp.locator('.flash', { hasText: 'incorrect' }).isVisible());
    await mp.fill('#login input[name="identifier"]', cust.email); await mp.fill('#login input[name="password"]', cust.pass);
    await Promise.all([mp.waitForNavigation(), mp.click('#login button')]);
    check(4, 'login with email works', await mp.locator('h1', { hasText: 'Hello, Ayesha' }).isVisible());
    await Promise.all([mp.waitForNavigation(), mp.click('[data-logout]')]);
    await mp.goto(U('account'));
    await mp.fill('#login input[name="identifier"]', cust.phone.replace(/^0/, '+92 ')); await mp.fill('#login input[name="password"]', cust.pass);
    await Promise.all([mp.waitForNavigation(), mp.click('#login button')]);
    check(4, 'login with mobile number (+92 format) works', await mp.locator('h1', { hasText: 'Hello, Ayesha' }).isVisible());
    // account sections
    await mp.goto(U('account', 'tab=addresses&edit=new'));
    await mp.fill('#addrForm input[name="label"]', 'Home'); await mp.fill('#addrForm input[name="city"]', 'Lahore'); await mp.fill('#addrForm textarea[name="address"]', 'House 12, Street 4, Gulberg III');
    await Promise.all([mp.waitForNavigation(), mp.click('#addrForm button')]);
    check(4, 'customer can add a delivery address', await mp.locator('.addr', { hasText: 'Gulberg III' }).isVisible());
    await mp.goto(U('account', 'tab=profile'));
    await mp.fill('form:has([value="profile_save"]) input[name="name"]', 'Ayesha K. Khan');
    await Promise.all([mp.waitForNavigation(), mp.click('form:has([value="profile_save"]) button')]);
    check(4, 'customer can update account information', sql(`SELECT name FROM customers WHERE email='${cust.email}'`) === 'Ayesha K. Khan');
    await mp.screenshot({ path: path.join(SHOTS, 'account-mobile.png') });
  });
  await scenario('4b', 'Forgot password → email link → new password', async () => {
    const ctx = await browser.newContext(); const p = await ctx.newPage(); watch(p, 'reset');
    sql("INSERT INTO store_settings (skey, svalue) VALUES ('mail_transport','log') ON DUPLICATE KEY UPDATE svalue='log'");
    const outbox = path.join(PRIVATE_DIR, 'outbox'); const beforeFiles = fs.existsSync(outbox) ? fs.readdirSync(outbox) : [];
    await p.goto(U('forgot')); await p.fill('input[name="identifier"]', cust.email);
    await Promise.all([p.waitForNavigation(), p.click('form:has(input[value="forgot"]) button')]);
    check('4b', 'generic confirmation shown (does not reveal accounts)', await p.locator('.flash', { hasText: 'If an account matches' }).isVisible());
    const files = fs.readdirSync(outbox).filter(f => !beforeFiles.includes(f) && f.includes('password_reset'));
    check('4b', 'reset email written (log transport)', files.length === 1);
    const raw = fs.readFileSync(path.join(outbox, files[0]), 'utf8');
    const parts = raw.split(/--zc[a-f0-9]+/); const htmlPart = parts.find(x => /text\/html/.test(x));
    const html = Buffer.from(htmlPart.split(/\r\n\r\n/)[1].replace(/\s/g, ''), 'base64').toString('utf8');
    check('4b', 'email is branded ZAVI COLLECTION', html.includes('ZAVI COLLECTION'));
    const link = (html.match(/href="([^"]*route=reset[^"]*)"/) || [])[1].replace(/&amp;/g, '&');
    check('4b', 'token stored only as hash', !sql('SELECT token_hash FROM password_resets ORDER BY id DESC LIMIT 1').includes(link.split('t=')[1]));
    await p.goto(link); await p.fill('input[name="password"]', 'NewSecret456'); await p.fill('input[name="password2"]', 'NewSecret456');
    await Promise.all([p.waitForNavigation(), p.click('form:has(input[value="reset"]) button')]);
    check('4b', 'password changed and signed in', await p.locator('h1', { hasText: 'Hello' }).isVisible());
    await p.goto(link);
    check('4b', 'link cannot be reused', await p.locator('h1', { hasText: 'expired' }).isVisible());
    cust.pass = 'NewSecret456';
    await ctx.close();
  });

  // ------------------------------------------------------------ 6–8 guest shopping
  const slug = 'belted-wool-blend-coat';
  const vRow = sql(`SELECT v.id, v.stock FROM product_variants v JOIN products p ON p.id=v.product_id JOIN product_sizes s ON s.id=v.size_id WHERE p.slug='${slug}' AND s.name='M'`).split('\t');
  const vid = vRow[0]; sql(`UPDATE product_variants SET stock=10 WHERE id=${vid}`);
  let guestOrder = null;
  const gctx = await browser.newContext({ ...devices['Pixel 5'] }); const gp = await gctx.newPage(); watch(gp, 'guest');
  await scenario(6, 'Customer can shop without login', async () => {
    await gp.goto(U('home')); await gp.goto(U('shop'));
    check(6, 'shop lists products', (await gp.locator('.card').count()) > 4);
    await gp.goto(U('product', 'slug=' + slug));
    await gp.locator('.opt-size', { hasText: /^M$/ }).click();
    check(6, 'size selection shows stock message', /In stock|left/.test(await gp.locator('[data-stock-msg]').textContent()));
    await gp.locator('input[name="qty"]').fill('2');
    await gp.click('[data-add]');
    await gp.waitForSelector('#cartDrawer:not([hidden])');
    check(6, 'item added to bag, drawer opens, count = 2', (await gp.locator('[data-cart-count]').first().textContent()).trim() === '2');
  });
  await scenario(7, 'Guest can complete checkout', async () => {
    await gp.goto(U('checkout'));
    check(7, 'checkout offers "Continue as Guest" and "Login to Your Account"', await gp.locator('[data-co-mode="guest"]').isVisible() && await gp.locator('[data-co-mode="login"]').isVisible());
    await gp.click('[data-co-mode="login"]'); check(7, '"Login" option reveals the login form', await gp.locator('[data-co-login]').isVisible());
    await gp.click('[data-co-mode="guest"]'); check(7, '"Guest" option hides it again', !(await gp.locator('[data-co-login]').isVisible()));
    check(7, 'checkout page has no horizontal scroll on mobile', await noHScroll(gp));
    await gp.fill('#checkoutForm input[name="name"]', 'Guest Buyer'); await gp.fill('#checkoutForm input[name="phone"]', '0333 1234567');
    await gp.fill('#checkoutForm input[name="city"]', 'Karachi'); await gp.fill('#checkoutForm textarea[name="address"]', 'Flat 3, Block 7, Clifton, near the park');
    await gp.check('#checkoutForm input[value="cod"]');
    await gp.screenshot({ path: path.join(SHOTS, 'checkout-guest-mobile.png'), fullPage: false });
    await Promise.all([gp.waitForURL(/route=order/), gp.click('#checkoutForm button[type="submit"]')]);
    check(7, 'order confirmation page shown', await gp.locator('h1', { hasText: 'Your order is confirmed' }).isVisible());
    guestOrder = await gp.locator('.confirm-head strong.ink').textContent();
    check(7, 'unique order number generated (ZC-…)', /^ZC-\d{6}-\d{5}$/.test(guestOrder), guestOrder);
    check(7, 'confirmation explains guest tracking', await gp.locator('[data-guest-order]').isVisible());
  });
  await scenario(8, 'Guest order stored correctly', async () => {
    const o = sql(`SELECT IFNULL(customer_id,'NULL'), checkout_type, customer_name, phone, city, status, payment_method, total FROM orders WHERE order_number='${guestOrder}'`).split('\t');
    check(8, 'customer_id is NULL', o[0] === 'NULL', o.join(','));
    check(8, 'checkout_type = guest, details on the order', o[1] === 'guest' && o[2] === 'Guest Buyer' && o[3] === '03331234567' && o[4] === 'Karachi');
    check(8, 'status pending, COD', o[5] === 'pending' && o[6] === 'cod');
    const items = sql(`SELECT quantity, size_name, color_name FROM order_items oi JOIN orders o ON o.id=oi.order_id WHERE o.order_number='${guestOrder}'`);
    check(8, 'order line stored with size/colour snapshot', items === '2\tM\tCamel', items);
    check('18', 'stock deducted after the guest order (10 → 8)', sql(`SELECT stock FROM product_variants WHERE id=${vid}`) === '8');
    check('18', 'inventory ledger records the sale', sql(`SELECT change_qty FROM inventory i JOIN orders o ON o.id=i.order_id WHERE o.order_number='${guestOrder}'`) === '-2');
    check(8, 'no customer record is created for the guest', sql("SELECT COUNT(*) FROM customers WHERE phone='03331234567'") === '0');
    // tracking with order number + phone
    const tctx = await browser.newContext(); const tp = await tctx.newPage();
    await tp.goto(U('track')); await tp.fill('input[name="order_number"]', guestOrder); await tp.fill('input[name="phone"]', '03009999999');
    await Promise.all([tp.waitForNavigation(), tp.click('form:has(input[value="track"]) button')]);
    check(8, 'tracking with wrong phone is refused', await tp.locator('.flash', { hasText: 'could not find' }).isVisible());
    await tp.fill('input[name="order_number"]', guestOrder.toLowerCase()); await tp.fill('input[name="phone"]', '+92 333 1234567');
    await Promise.all([tp.waitForNavigation(), tp.click('form:has(input[value="track"]) button')]);
    check(8, 'tracking with order number + phone shows status timeline', await tp.locator('.track-line li.current', { hasText: 'Order placed' }).isVisible());
    await tp.goto(U('order', 'n=' + guestOrder + '&t=wrong'));
    check(8, 'order page without the secret token is not found', (await tp.title()).includes('not found'));
    await tctx.close();
  });
  await gctx.close();

  // ------------------------------------------------------------ 9 logged-in order
  await scenario(9, 'Logged-in order is associated with the customer', async () => {
    await mp.goto(U('account'));
    if (await mp.locator('#login input[name="identifier"]').isVisible()) { await mp.fill('#login input[name="identifier"]', cust.email); await mp.fill('#login input[name="password"]', cust.pass); await Promise.all([mp.waitForNavigation(), mp.click('#login button')]); }
    await mp.goto(U('product', 'slug=' + slug)); await mp.locator('.opt-size', { hasText: /^M$/ }).tap(); await mp.click('[data-add]'); await mp.waitForSelector('#cartDrawer:not([hidden])');
    await mp.goto(U('checkout'));
    check(9, 'checkout shows "Signed in as"', await mp.locator('.co-signed').isVisible());
    check(9, 'saved address prefilled', (await mp.inputValue('#checkoutForm textarea[name="address"]')).includes('Gulberg III'));
    await Promise.all([mp.waitForURL(/route=order/), mp.click('#checkoutForm button[type="submit"]')]);
    const num = await mp.locator('.confirm-head strong.ink').textContent();
    const cid = sql(`SELECT id FROM customers WHERE email='${cust.email}'`);
    const o = sql(`SELECT customer_id, checkout_type FROM orders WHERE order_number='${num}'`).split('\t');
    check(9, 'order.customer_id = customer id, checkout_type = account', o[0] === cid && o[1] === 'account', o.join(','));
    await mp.goto(U('account', 'tab=orders'));
    check(9, 'order appears in order history', await mp.locator('.order-card', { hasText: num }).isVisible());
  });

  // ------------------------------------------------------------ 10–17 admin AI workflow
  const actx = await browser.newContext({ viewport: { width: 1280, height: 900 } }); const ap = await actx.newPage(); watch(ap, 'admin');
  ap.on('dialog', d => d.accept());
  await ap.goto(BASE + '/admin.php'); await ap.fill('input[name="email"]', ADMIN_EMAIL); await ap.fill('input[name="password"]', ADMIN_PASS);
  await Promise.all([ap.waitForNavigation(), ap.click('button.btn-primary')]);
  if (fs.existsSync(MOCK_LOG)) fs.writeFileSync(MOCK_LOG, '');
  await scenario('11a', 'AI settings: provider, key storage, connection test, errors', async () => {
    await ap.goto(BASE + '/admin.php?p=settings#ai');
    await ap.selectOption('[data-ai-provider]', 'anthropic'); await ap.fill('#aiForm input[name="ai_key"]', 'sk-ant-bad-key-0000');
    await Promise.all([ap.waitForNavigation(), ap.click('#aiForm button.btn-primary')]);
    await ap.click('[data-ai-test]'); await ap.waitForFunction(() => /✓|✗/.test(document.querySelector('[data-ai-test-result]').textContent));
    check('11a', 'bad key gives a meaningful error', /rejected the API key/.test(await ap.textContent('[data-ai-test-result]')));
    await ap.fill('#aiForm input[name="ai_key"]', 'sk-ant-good-key-1234');
    await Promise.all([ap.waitForNavigation(), ap.click('#aiForm button.btn-primary')]);
    await ap.click('[data-ai-test]'); await ap.waitForFunction(() => /✓|✗/.test(document.querySelector('[data-ai-test-result]').textContent));
    check('11a', 'test connection succeeds and reports photo support', /Connected to Anthropic Claude \(claude-opus-5-5\).*can read product photos/.test(await ap.textContent('[data-ai-test-result]')), await ap.textContent('[data-ai-test-result]'));
    const page = await ap.content();
    check('11a', 'key is never shown back in the page', !page.includes('sk-ant-good-key-1234') && page.includes('••••••••1234'));
    check('11a', 'key not stored in the database', sql("SELECT COUNT(*) FROM store_settings WHERE svalue LIKE '%sk-ant-good%'") === '0');
    const sf = path.join(PRIVATE_DIR, 'secrets.php');
    check('11a', 'key stored in private dir outside web root, mode 0600', fs.existsSync(sf) && fs.readFileSync(sf, 'utf8').includes('sk-ant-good-key-1234') && (fs.statSync(sf).mode & 0o777) === 0o600 && !path.resolve(PRIVATE_DIR).startsWith(path.resolve(ROOT)));
    check('11a', 'no key file reachable inside the web folder', !fs.readdirSync(ROOT).some(f => /secret/i.test(f)));
  });
  let pid = null;
  const imgs = ['p-floral-dress.jpg', 'p-red-maxi.jpg', 'p-red-maxi-2.jpg'].map(f => path.join(ROOT, 'assets/seed', f));
  await scenario(10, 'Create product with only title + images, then AI GENERATE', async () => {
    await ap.goto(BASE + '/admin.php?p=product_new');
    check(10, 'start screen has only title + image inputs', (await ap.locator('#pnCard input:not([type=file])').count()) === 1 && (await ap.locator('#pnCard input[type=file]').count()) === 1);
    check(10, 'AI button disabled before title/image', await ap.locator('#pnGenerate').isDisabled());
    await ap.fill('#pnTitle', 'Premium Embroidered Lawn 3-Piece Suit');
    check(10, 'still disabled with title only', await ap.locator('#pnGenerate').isDisabled());
    await ap.setInputFiles('#pnFiles', imgs);
    await ap.waitForSelector('.pn-thumb >> nth=2');
    check(10, 'AI GENERATE PRODUCT enabled after title + images', await ap.locator('#pnGenerate').isEnabled());
    // reorder: make the 2nd photo the main one
    await ap.locator('.pn-thumb').nth(1).locator('[data-main]').click();
    await ap.screenshot({ path: path.join(SHOTS, 'admin-add-product.png') });
    await Promise.all([ap.waitForURL(/p=product&id=\d+/, { timeout: 30000 }), ap.click('#pnGenerate')]);
    pid = ap.url().match(/id=(\d+)/)[1];
    await ap.waitForSelector('#peModal:not([hidden])', { timeout: 30000 });
    const title = await ap.textContent('#peModalTitle');
    check(10, 'AI ran automatically and shows a review dialog', /AI/.test(title), title);
    check(10, 'admin title is protected: offered as a choice, unticked', await ap.locator('#peModal input[name="ow"][value="name"]').count() === 1 && !(await ap.locator('#peModal input[name="ow"][value="name"]').isChecked()));
    await ap.screenshot({ path: path.join(SHOTS, 'admin-ai-review.png') });
    await ap.check('#peModal input[name="ow"][value="name"]');
    await Promise.all([ap.waitForNavigation(), ap.click('#peModal .btn-primary')]);
    const imgsDb = sql(`SELECT COUNT(*) FROM product_images WHERE product_id=${pid}`);
    check(15, '3 product images stored for the draft', imgsDb === '3');
    const files = sql(`SELECT path FROM product_images WHERE product_id=${pid}`).split('\n');
    check(15, 'image files exist on disk (+ small copies)', files.every(f => fs.existsSync(path.join(ROOT, f)) && fs.existsSync(path.join(ROOT, f.replace(/\.(jpg|png|webp)$/, '-sm.$1')))));
    const main = sql(`SELECT path FROM product_images WHERE product_id=${pid} AND is_primary=1`);
    check(15, 'chosen main photo is primary', sql(`SELECT sort_order FROM product_images WHERE product_id=${pid} AND is_primary=1`) === '0' && !!main);
  });
  await scenario(11, 'AI generates clothing-specific content (with real image input)', async () => {
    const log = fs.readFileSync(MOCK_LOG, 'utf8').trim().split('\n').map(JSON.parse).filter(r => r.keys.includes('description'));
    const last = log[log.length - 1];
    check(11, 'request went to Anthropic Messages API with images attached', last && last.url === '/v1/messages' && last.images === 3 && last.firstImageBytes > 10000, JSON.stringify(last));
    check(11, 'uses claude-opus-5-5, API version header, JSON schema, refusal fallback', last.model === 'claude-opus-5-5' && last.version === '2026-10-21' && last.keys.includes('embroidery_print') && last.fallbacks === 'default');
    const p = sql(`SELECT name, slug, gender, IFNULL(fabric,''), IFNULL(care,''), meta_title, IFNULL(price,'NULL'), is_published, price_confirmed FROM products WHERE id=${pid}`).split('\t');
    const a = JSON.parse(sql(`SELECT attributes FROM products WHERE id=${pid}`));
    check(11, 'improved title applied (admin ticked it)', p[0] === 'Premium Embroidered Lawn Three-Piece Suit', p[0]);
    check(11, 'clothing fields: type, style, occasion, season, embroidery, colour', a.clothing_type === '3-piece suit' && a.occasion && a.season === 'Summer' && /embroidery/i.test(a.embroidery_print) && a.color_info, JSON.stringify(a).slice(0, 200));
    check(11, 'highlights, selling points, features, promo text', a.highlights.length >= 3 && a.selling_points.length && a.features.length && a.promo_text);
    check(11, 'fabric only from title ("Lawn"), no invented composition', p[3] === 'Lawn');
    const desc = sql(`SELECT description FROM products WHERE id=${pid}`);
    check(11, 'invented price & "100%/60/40" sentence stripped from description', !/Rs\.|100%|60\/40/.test(desc) && /tonal embroidery/.test(desc), desc.slice(0, 160));
    check(11, 'invented price stripped from highlights', !a.highlights.some(h => /Rs/.test(h)));
    check(11, 'SEO title + meta + keywords + alt text filled', p[5].length > 10 && sql(`SELECT COUNT(*) FROM product_images WHERE product_id=${pid} AND alt LIKE '%view%'`) >= '2');
    check(11, 'price NOT set by AI and product NOT published', p[6] === 'NULL' && p[7] === '0' && p[8] === '0');
    check(11, 'sizes/colours NOT created by AI (only suggested)', sql(`SELECT COUNT(*) FROM product_sizes WHERE product_id=${pid}`) === '0' && sql(`SELECT COUNT(*) FROM product_colors WHERE product_id=${pid}`) === '0');
    const sug = JSON.parse(sql(`SELECT ai_suggestions FROM products WHERE id=${pid}`));
    check(11, 'suggested sizes, colours, price range kept as suggestions', sug.suggested_sizes.length === 4 && sug.suggested_colors[0].name === 'Mint' && sug.price_min === 6000 && sug.meta.analyzed_images === true);
    check(11, 'editor shows "AI draft" badges and the photo analysis notice', (await ap.locator('.ai-badge').count()) > 5 && await ap.locator('.pe-ai-info', { hasText: 'analysed 3 photos' }).isVisible());
    check(11, 'AI price suggestion clearly marked "not applied"', (await ap.content()).includes('AI suggestion — not applied'));
    await ap.screenshot({ path: path.join(SHOTS, 'admin-editor-after-ai.png'), fullPage: true });
  });
  await scenario(12, 'Admin can edit each section independently', async () => {
    const nameBefore = sql(`SELECT name FROM products WHERE id=${pid}`);
    const desc = ap.locator('#sec-description');
    if (!(await desc.locator('.pe-sec-body').isVisible())) await desc.locator('.pe-sec-head').click();
    await desc.locator('textarea[name="short_description"]').fill('My own short description, written by the admin.');
    await desc.locator('[data-save]').click(); await desc.locator('[data-saved]', { hasText: 'Saved' }).waitFor();
    check(12, 'description section saved on its own', sql(`SELECT short_description FROM products WHERE id=${pid}`) === 'My own short description, written by the admin.');
    check(12, 'other sections untouched (title unchanged)', sql(`SELECT name FROM products WHERE id=${pid}`) === nameBefore);
    check(12, 'edited field is now owned by admin (AI badge removed)', !JSON.parse(sql(`SELECT ai_fields FROM products WHERE id=${pid}`)).includes('short_description'));
    const specs = ap.locator('#sec-specs'); await specs.locator('.pe-sec-head').click();
    await specs.locator('input[name="occasion"]').fill('Eid & wedding guest'); await specs.locator('[data-save]').click(); await specs.locator('[data-saved]', { hasText: 'Saved' }).waitFor();
    check(12, 'specifications section saved on its own', JSON.parse(sql(`SELECT attributes FROM products WHERE id=${pid}`)).occasion === 'Eid & wedding guest');
    const n = await ap.locator('.pe-sec').count();
    check(12, '10 sections, each with heading + status indicator', n === 10 && (await ap.locator('.pe-sec [data-pill]').count()) === 10);
  });
  await scenario(13, 'AI regeneration does not overwrite unrelated or admin-edited fields', async () => {
    const before = sql(`SELECT name, short_description, IFNULL(meta_title,''), description FROM products WHERE id=${pid}`);
    const occBefore = JSON.parse(sql(`SELECT attributes FROM products WHERE id=${pid}`)).occasion;
    const desc = ap.locator('#sec-description'); if (!(await desc.locator('.pe-sec-body').isVisible())) await desc.locator('.pe-sec-head').click();
    await desc.locator('[data-ai="description"]').click();
    await ap.waitForSelector('#peModal:not([hidden])');
    check(13, 'admin-edited short description listed as a conflict, unticked', await ap.locator('#peModal input[name="ow"][value="short_description"]').count() === 1 && !(await ap.locator('#peModal input[name="ow"][value="short_description"]').isChecked()));
    await Promise.all([ap.waitForNavigation(), ap.click('#peModal .btn-primary')]);
    const after = sql(`SELECT name, short_description, IFNULL(meta_title,''), description FROM products WHERE id=${pid}`);
    check(13, 'admin short description kept; title & SEO untouched', after.split('\t')[1] === 'My own short description, written by the admin.' && after.split('\t')[0] === before.split('\t')[0] && after.split('\t')[2] === before.split('\t')[2]);
    check(13, 'specs (other section) untouched', JSON.parse(sql(`SELECT attributes FROM products WHERE id=${pid}`)).occasion === occBefore);
    const lastReq = fs.readFileSync(MOCK_LOG, 'utf8').trim().split('\n').map(JSON.parse).pop();
    check(13, 'only description fields were requested from AI', lastReq.keys.sort().join(',') === ['description', 'needs_confirmation', 'promo_text', 'short_description'].join(','), lastReq.keys.join(','));
    // now explicitly allow the overwrite, then undo it
    await ap.locator('#sec-description [data-ai="description"]').click(); await ap.waitForSelector('#peModal:not([hidden])');
    await ap.check('#peModal input[name="ow"][value="short_description"]');
    await Promise.all([ap.waitForNavigation(), ap.click('#peModal .btn-primary')]);
    check(13, 'ticked field is replaced by AI', sql(`SELECT short_description FROM products WHERE id=${pid}`).startsWith('Improved:'));
    await ap.click('[data-ai-undo]'); await Promise.all([ap.waitForNavigation(), ap.click('#peModal .btn-primary')]);
    check(13, 'Undo AI changes restores the admin text', sql(`SELECT short_description FROM products WHERE id=${pid}`) === 'My own short description, written by the admin.');
    // regenerate title only
    await ap.locator('#sec-basic [data-ai="title"]').click(); await ap.waitForSelector('#peModal:not([hidden])');
    await Promise.all([ap.waitForNavigation(), ap.click('#peModal .btn-primary')]);
    check(13, '"Regenerate title" changes only the AI-owned title', sql(`SELECT name FROM products WHERE id=${pid}`).startsWith('Regenerated:') && sql(`SELECT short_description FROM products WHERE id=${pid}`) === 'My own short description, written by the admin.');
  });
  await scenario('13b', 'AI failure keeps all data; manual creation works without AI', async () => {
    await ap.goto(BASE + '/admin.php?p=product_new');
    await ap.fill('#pnTitle', 'FAILTEST Linen Kurta'); await ap.setInputFiles('#pnFiles', [imgs[0]]);
    await Promise.all([ap.waitForURL(/p=product&id=\d+/), ap.click('#pnGenerate')]);
    await ap.waitForSelector('#peModal:not([hidden])');
    check('13b', 'meaningful error message shown', /AI could not finish/.test(await ap.textContent('#peModalTitle')) && /overloaded/i.test(await ap.textContent('#peModal')));
    const fid = ap.url().match(/id=(\d+)/)[1];
    check('13b', 'draft with title and photo is kept', sql(`SELECT name FROM products WHERE id=${fid}`) === 'FAILTEST Linen Kurta' && sql(`SELECT COUNT(*) FROM product_images WHERE product_id=${fid}`) === '1');
    await ap.goto(BASE + '/admin.php?p=product_new'); await ap.fill('#pnTitle', 'Manual Cotton Shirt');
    await Promise.all([ap.waitForURL(/p=product&id=\d+/), ap.click('#pnManual')]);
    check('13b', 'manual product created without AI or photos', await ap.locator('.pe-h1', { hasText: 'Manual Cotton Shirt' }).isVisible() && fs.readFileSync(MOCK_LOG, 'utf8').trim().split('\n').map(JSON.parse).pop().title !== 'Manual Cotton Shirt');
    await ap.goto(BASE + '/admin.php?p=product&id=' + pid);
  });
  await scenario(14, 'Admin confirms pricing and inventory; publish is blocked until then', async () => {
    await ap.click('.pe-top [data-publish="1"]'); await ap.waitForSelector('#peModal:not([hidden])');
    const txt = await ap.textContent('#peModal');
    check(14, 'publishing blocked without confirmed price/stock', /can't publish/i.test(await ap.textContent('#peModalTitle')) && /Set the original price/.test(txt) && /Confirm the stock/.test(txt));
    await ap.click('#peModal .btn-primary');
    const v = ap.locator('#sec-variants'); await v.locator('.pe-sec-head').click();
    await v.locator('[data-add-size="Medium"]').click(); await v.locator('[data-add-size="Large"]').click(); await v.locator('[data-add-color="Mint"]').click();
    await Promise.all([ap.waitForNavigation(), v.locator('[data-save]').click()]);
    check(17, 'confirmed sizes × colours become variants (2)', sql(`SELECT COUNT(*) FROM product_variants WHERE product_id=${pid}`) === '2');
    const inv = ap.locator('#sec-inventory'); if (!(await inv.locator('.pe-sec-body').isVisible())) await inv.locator('.pe-sec-head').click();
    await inv.locator('[data-bulk-stock]').fill('5'); await inv.locator('[data-bulk-apply]').click(); await inv.locator('input[name="inventory_confirmed"]').check();
    await inv.locator('[data-save]').click(); await inv.locator('[data-saved]', { hasText: 'Saved' }).waitFor();
    check(14, 'inventory confirmed, 5 per variant', sql(`SELECT inventory_confirmed FROM products WHERE id=${pid}`) === '1' && sql(`SELECT SUM(stock) FROM product_variants WHERE product_id=${pid}`) === '10');
    const pr = ap.locator('#sec-pricing'); await pr.locator('.pe-sec-head').click();
    await pr.locator('input[name="price"]').fill('7500'); await pr.locator('input[name="sale_price"]').fill('6900');
    check(14, 'customer-pays preview updates', /6,900/.test(await pr.locator('[data-pay]').textContent()));
    await pr.locator('[data-save]').click(); await pr.locator('[data-saved]', { hasText: 'Saved' }).waitFor();
    check(14, 'saving price without confirmation leaves it unconfirmed', sql(`SELECT price_confirmed FROM products WHERE id=${pid}`) === '0');
    await pr.locator('input[name="price_confirmed"]').check(); await pr.locator('[data-save]').click(); await pr.locator('[data-saved]', { hasText: 'Saved' }).waitFor();
    check(14, 'prices confirmed by admin', sql(`SELECT CONCAT(price,'/',sale_price,'/',price_confirmed) FROM products WHERE id=${pid}`) === '7500.00/6900.00/1');
    const org = ap.locator('#sec-organization'); await org.locator('.pe-sec-head').click();
    check(14, 'AI category applied as checkboxes (Women + Dresses)', await org.locator('label:has-text("Dresses") input').isChecked() && await org.locator('label:has-text("Women") input').isChecked());
    await ap.click('.pe-top [data-publish="1"]'); await ap.waitForSelector('#peModal:not([hidden])');
    const t2 = await ap.textContent('#peModalTitle');
    check(14, 'publish shows review notes (AI fields not reviewed) instead of blocking', /Publish with these notes/.test(t2), t2);
    await Promise.all([ap.waitForNavigation(), ap.click('#peModal .btn-primary')]);
    check(14, 'product published', sql(`SELECT is_published FROM products WHERE id=${pid}`) === '1' && await ap.locator('[data-pub-badge]', { hasText: 'Published' }).isVisible());
  });
  let newSlug = sql(`SELECT slug FROM products WHERE id=${pid}`);
  await scenario(16, 'Product appears on storefront after publishing', async () => {
    const sctx = await browser.newContext({ ...devices['iPhone 13'] }); const sp = await sctx.newPage(); watch(sp, 'storefront-new');
    await sp.goto(U('shop', 'q=Embroidered'));
    check(16, 'found in storefront search', await sp.locator('.card-title', { hasText: 'Embroidered Lawn' }).isVisible());
    await sp.goto(U('product', 'slug=' + newSlug));
    check(16, 'product page shows title, sale price, highlights', await sp.locator('.pdp-title').isVisible() && /6,900/.test(await sp.locator('.pdp-price').textContent()) && (await sp.locator('.pdp-highlights li').count()) >= 3);
    const src = await sp.locator('.gallery-main .slide img').first().getAttribute('src');
    const main = sql(`SELECT path FROM product_images WHERE product_id=${pid} AND is_primary=1`);
    check(15, 'same uploaded main photo shown on storefront', src.endsWith(main), src + ' vs ' + main);
    const ok = (await sctx.request.get(new URL(src, BASE).toString())).status();
    check(15, 'image URL loads (200)', ok === 200);
    check(16, 'meta keywords & SEO title in <head>', (await sp.title()).includes('Embroidered Lawn 3-Piece Suit') && !!(await sp.locator('meta[name="keywords"]').getAttribute('content')));
    check(19, 'product page: no horizontal scroll on iPhone 13', await noHScroll(sp));
    await sp.screenshot({ path: path.join(SHOTS, 'storefront-new-product-mobile.png') });
    // 17: variants on storefront
    await sp.locator('.opt-size', { hasText: 'Large' }).tap();
    check(17, 'size selection resolves the variant (5 in stock)', /In stock/.test(await sp.locator('[data-stock-msg]').textContent()));
    await sp.locator('input[name="qty"]').fill('2'); await sp.click('[data-add]'); await sp.waitForSelector('#cartDrawer:not([hidden])');
    check(17, 'variant added to bag with size and colour', /Mint \/ Large/.test(await sp.locator('.line-var').first().textContent()));
    await sp.goto(U('checkout'));
    await sp.fill('#checkoutForm input[name="name"]', 'Second Guest'); await sp.fill('#checkoutForm input[name="phone"]', '03451234567'); await sp.fill('#checkoutForm input[name="city"]', 'Islamabad'); await sp.fill('#checkoutForm textarea[name="address"]', 'House 1, Street 2, F-7/2 Islamabad');
    await Promise.all([sp.waitForURL(/route=order/), sp.click('#checkoutForm button[type="submit"]')]);
    const lg = sql(`SELECT v.stock FROM product_variants v JOIN product_sizes s ON s.id=v.size_id WHERE v.product_id=${pid} AND s.name='Large'`);
    const md = sql(`SELECT v.stock FROM product_variants v JOIN product_sizes s ON s.id=v.size_id WHERE v.product_id=${pid} AND s.name='Medium'`);
    check(18, 'inventory: ordered variant 5 → 3, other variant unchanged (5)', lg === '3' && md === '5', lg + '/' + md);
    check(18, 'product sold_count updated', sql(`SELECT sold_count FROM products WHERE id=${pid}`) === '2');
    await sctx.close();
    // admin: cancelling the order restores stock
    const on = sql(`SELECT o.id FROM orders o JOIN order_items i ON i.order_id=o.id WHERE i.product_id=${pid} ORDER BY o.id DESC LIMIT 1`);
    await ap.goto(BASE + '/admin.php?p=order&id=' + on);
    await ap.selectOption('form:has(input[value="order_status"]) select[name="status"]', 'cancelled'); await Promise.all([ap.waitForNavigation(), ap.click('form:has(input[value="order_status"]) button')]);
    check(18, 'cancelling the order puts stock back (3 → 5)', sql(`SELECT v.stock FROM product_variants v JOIN product_sizes s ON s.id=v.size_id WHERE v.product_id=${pid} AND s.name='Large'`) === '5');
  });
  await scenario(12.5, 'Product management dashboard', async () => {
    await ap.goto(BASE + '/admin.php?p=products');
    const head = await ap.textContent('.tbl thead');
    check(12.5, 'list shows image, title, price, category, stock, status, date', ['Product', 'Status', 'Inventory', 'Category', 'Price', 'Added'].every(h => head.includes(h)));
    const acts = await ap.locator('.tbl .actions').first().textContent();
    check(12.5, 'actions: edit, duplicate, delete, preview, publish/unpublish', ['Edit', 'Duplicate', 'Delete', 'Preview', 'Publish'].every(a => acts.includes(a)), acts);
    await ap.goto(BASE + '/admin.php?p=products&status=draft');
    check(12.5, 'drafts filter shows the AI failure draft', await ap.locator('.tbl', { hasText: 'FAILTEST' }).isVisible());
    await ap.goto(BASE + '/admin.php?p=products&q=Manual');
    check(12.5, 'search works', (await ap.locator('.tbl tbody tr').count()) === 1);
    const fid = sql("SELECT id FROM products WHERE name='Manual Cotton Shirt'");
    await ap.locator('tr:has-text("Manual Cotton Shirt") button:has-text("Publish")').click(); await ap.waitForLoadState();
    check(12.5, 'publishing from the list is validated too (blocked)', sql(`SELECT is_published FROM products WHERE id=${fid}`) === '0' && await ap.locator('.alert-error', { hasText: "can't be published" }).isVisible());
    await ap.goto(BASE + '/admin.php?p=products&cat=' + sql("SELECT id FROM categories WHERE slug='dresses'"));
    check(12.5, 'category filter works', await ap.locator('.tbl', { hasText: 'Embroidered Lawn' }).isVisible());
  });
  await scenario('mob-admin', 'Admin product creation usable on a phone', async () => {
    const c = await browser.newContext({ ...devices['iPhone 13'] }); const p = await c.newPage(); watch(p, 'admin-mobile');
    await p.goto(BASE + '/admin.php'); await p.fill('input[name="email"]', ADMIN_EMAIL); await p.fill('input[name="password"]', ADMIN_PASS); await Promise.all([p.waitForNavigation(), p.click('button.btn-primary')]);
    await p.goto(BASE + '/admin.php?p=product_new');
    check('mob', 'new product screen fits the phone (no sideways scroll)', await noHScroll(p));
    await p.screenshot({ path: path.join(SHOTS, 'admin-add-product-mobile.png') });
    await p.goto(BASE + '/admin.php?p=product&id=' + pid);
    check('mob', 'editor fits the phone; sticky save/publish bar visible', await noHScroll(p) && await p.locator('.pe-mobile-bar').isVisible());
    await p.screenshot({ path: path.join(SHOTS, 'admin-editor-mobile.png') });
    await c.close();
  });

  // ------------------------------------------------------------ 19 mobile layout sweep
  await scenario(19, 'Mobile storefront has no layout problems', async () => {
    for (const w of [320, 360, 375, 390, 414, 768, 1024, 1180, 1280]) {
      const c = await browser.newContext({ viewport: { width: w, height: 760 }, isMobile: w < 700, hasTouch: true }); const p = await c.newPage(); watch(p, 'sweep' + w);
      const bad = [];
      for (const r of ['home', 'shop', 'product&slug=' + slug, 'cart', 'account', 'account&tab=register', 'track', 'forgot', 'wishlist', 'page&slug=about']) {
        await p.goto(BASE + '/index.php?route=' + r);
        if (!(await noHScroll(p))) bad.push(r);
        const hdrOk = await p.evaluate(() => ['[data-open-drawer]', '[data-open-search]', '.site-header .logo'].every(sel => { const el = document.querySelector(sel); if (!el) return false; const b = el.getBoundingClientRect(); return b.width > 0 && b.left >= -1 && b.right <= innerWidth + 1; }) && document.querySelector('.site-header .logo').getBoundingClientRect().right <= document.querySelector('.hdr-icons').getBoundingClientRect().left + 1);
        if (!hdrOk) bad.push(r + ' (header icons/logo)');
      }
      check(19, w + 'px: no horizontal overflow; logo, search & bag icons visible on 10 pages', bad.length === 0, bad.join(', '));
      await c.close();
    }
  });

  // ------------------------------------------------------------ branding
  await scenario('brand', 'ZAVI COLLECTION branding everywhere, no Germanyshop', async () => {
    const c = await browser.newContext(); const p = await c.newPage();
    const pages = ['home', 'account', 'checkout', 'track'];
    let gs = false, zv = true;
    for (const r of pages) { await p.goto(U(r)); const h = await p.content(); if (/germany/i.test(h)) gs = true; if (!h.includes('ZAVI COLLECTION')) zv = false; }
    await p.goto(BASE + '/admin.php'); const h = await p.content(); if (/germany/i.test(h)) gs = true;
    check('brand', 'store pages and admin login show ZAVI COLLECTION', zv && h.includes('ZAVI COLLECTION'));
    check('brand', '"Germanyshop" appears nowhere', !gs);
    check('brand', 'favicon present', !!(await p.locator('link[rel="icon"]').getAttribute('href')));
    const src = spawnSync('grep', ['-ril', 'germany', ROOT, '--exclude-dir=tests', '--include=*.php', '--include=*.js', '--include=*.css', '--include=*.sql'], { encoding: 'utf8' }).stdout.trim();
    check('brand', 'no "Germanyshop" in any code file', src === '', src);
    await c.close();
  });

  // ------------------------------------------------------------ 20 isolation
  await scenario(20, 'Old Germanyshop data remains untouched', async () => {
    check(20, 'germanyshop_db table checksum unchanged', sqlRaw('germanyshop_db', 'CHECKSUM TABLE products') === before.gsDb, before.gsDb);
    check(20, 'germanyshop_db row count unchanged', sqlRaw('germanyshop_db', 'SELECT COUNT(*) FROM products') === before.gsRows);
    if (before.gsJson !== null) check(20, 'old JSON data file unchanged', fs.readFileSync(process.env.GS_JSON, 'utf8') === before.gsJson);
    const tables = sqlRaw('information_schema', "SELECT COUNT(*) FROM tables WHERE table_schema='germanyshop_db'");
    check(20, 'no tables added to the old database', tables === '1');
    const req = ['customers', 'admins', 'products', 'product_images', 'product_variants', 'categories', 'inventory', 'carts', 'cart_items', 'orders', 'order_items', 'addresses', 'wishlists', 'coupons', 'store_settings'];
    const have = sql("SELECT table_name FROM information_schema.tables WHERE table_schema='clothing_store_db'").split('\n');
    check(20, 'all 15 required tables exist in clothing_store_db', req.every(t => have.includes(t)), req.filter(t => !have.includes(t)).join(','));
    check(20, 'orders.customer_id is nullable', sql("SELECT is_nullable FROM information_schema.columns WHERE table_schema='clothing_store_db' AND table_name='orders' AND column_name='customer_id'") === 'YES');
  });

  check('js', 'no JavaScript errors on any page during the run', jsErrors.length === 0, jsErrors.slice(0, 5).join(' | '));
  await browser.close();
  const failed = results.filter(r => !r.ok);
  fs.writeFileSync(path.join(__dirname, 'e2e-results.json'), JSON.stringify(results, null, 2));
  console.log('\n' + (results.length - failed.length) + '/' + results.length + ' checks passed');
  if (failed.length) { console.log('FAILED:'); failed.forEach(f => console.log(' - [' + f.scenario + '] ' + f.name + ' — ' + f.detail)); process.exit(1); }
})();
