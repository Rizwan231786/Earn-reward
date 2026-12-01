// End-to-end test of the admin panel against a live backend.
//   ADMIN_URL=http://localhost:8077/admin/ ADMIN_EMAIL=... ADMIN_PASSWORD=... USER_EMAIL=... USER_PASSWORD=... node tests/e2e/admin_panel.e2e.js
const { chromium } = require('playwright');
const assert = require('assert');

(async () => {
  const url = process.env.ADMIN_URL;
  const browser = await chromium.launch();
  const page = await browser.newPage();
  const errors = [];
  page.on('pageerror', (e) => errors.push(e.message));
  page.on('console', (m) => m.type() === 'error' && errors.push(m.text()));

  // 1. A non-admin account is refused.
  await page.goto(url);
  await page.fill('#login-email', process.env.USER_EMAIL);
  await page.fill('#login-password', process.env.USER_PASSWORD);
  await page.click('#login-submit');
  await page.waitForSelector('#login-error:has-text("does not have administrator access")');

  // 2. Admin logs in and sees live stats.
  await page.fill('#login-email', process.env.ADMIN_EMAIL);
  await page.fill('#login-password', process.env.ADMIN_PASSWORD);
  await page.click('#login-submit');
  await page.waitForSelector('h1:has-text("Dashboard")');
  const usersCard = await page.locator('.card', { hasText: /^Users/ }).first().locator('.v').textContent();
  assert.ok(Number(usersCard) >= 2, 'users card shows real count, got ' + usersCard);

  // 3. Every page renders without errors.
  for (const r of ['users', 'pcs', 'sessions', 'plans', 'reports', 'costs', 'payments', 'support', 'settings', 'credentials', 'audit']) {
    await page.goto(url + '#/' + r);
    await page.waitForSelector('main h1');
    const err = await page.locator('main .err').count();
    assert.strictEqual(err, 0, `page ${r} shows an error: ` + (err ? await page.locator('main .err').first().textContent() : ''));
  }

  // 4. Search a user and open the detail drawer.
  await page.goto(url + '#/users');
  await page.fill('#user-search', process.env.USER_EMAIL.split('@')[0]);
  await page.click('button:has-text("Search")');
  await page.click(`a:has-text("${process.env.USER_EMAIL}")`);
  await page.waitForSelector('.drawer h2:has-text("' + process.env.USER_EMAIL + '")');

  // 5. Toggle a setting and verify it persisted via the audit log.
  await page.goto(url + '#/settings');
  await page.waitForSelector('#setting-maintenance_mode');
  await page.click('#setting-maintenance_mode'); // toggle, whatever the current value
  await page.click('#settings-save');
  await page.waitForSelector('.okmsg:has-text("Settings saved")');
  await page.goto(url + '#/audit');
  await page.waitForSelector('td:has-text("admin.settings.update")');

  // 6. Refresh token survives a reload (session restored via rotation).
  await page.reload();
  await page.waitForSelector('main h1:has-text("Audit log")');

  await page.screenshot({ path: process.env.SCREENSHOT || '/tmp/admin.png', fullPage: true });
  assert.deepStrictEqual(errors.filter((e) => !e.includes('401')), [], 'browser errors: ' + errors.join('\n'));
  await browser.close();
  console.log('ADMIN PANEL E2E: PASS');
})().catch((e) => { console.error('ADMIN PANEL E2E: FAIL\n', e); process.exit(1); });
