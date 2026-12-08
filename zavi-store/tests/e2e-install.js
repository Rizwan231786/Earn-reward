// First-run installer on a FRESH copy (no store/config.local.php).
// Usage: node tests/e2e-install.js http://127.0.0.1:8099 /path/to/fresh/copy
// Needs a MySQL user zvtest / TestPass123 allowed on database zv_install_test (which should not exist yet).
const { chromium } = require('playwright');
const fs = require('fs'), path = require('path'), { execSync } = require('child_process');
const BASE = (process.argv[2] || 'http://127.0.0.1:8099').replace(/\/$/, '');
const DIR = process.argv[3];
let pass = 0, fail = 0;
const ok = (c, m) => { if (c) { pass++; console.log('  ok  ' + m); } else { fail++; console.log('  FAIL ' + m); } };

(async () => {
  const b = await chromium.launch();
  const p = await b.newPage({ viewport: { width: 390, height: 900 } });
  const errs = []; p.on('pageerror', e => errs.push(e.message));

  console.log('# before setup');
  await p.goto(BASE + '/');
  ok((await p.textContent('body')).includes('opening soon'), 'storefront says opening soon (no "few minutes" error)');
  await p.goto(BASE + '/admin.php');
  ok(await p.isVisible('input[name=zv_install]') === false && await p.isVisible('form input[name=host]'), 'admin.php shows the Setup form');
  ok(!(await p.$('input[name=do_login]')), 'no login form before setup');

  const fill = async (o) => {
    await p.fill('[name=host]', 'localhost'); await p.fill('[name=name]', 'zv_install_test'); await p.fill('[name=user]', 'zvtest');
    await p.fill('[name=pass]', o.dbpass); await p.fill('[name=admin_user]', 'owner');
    await p.fill('[name=admin_pass]', o.ap); await p.fill('[name=admin_pass2]', o.ap2); await p.fill('[name=staff_pass]', o.sp || '');
    await p.click('button[type=submit]'); await p.waitForLoadState('networkidle');
  };
  console.log('# validation');
  await fill({ dbpass: 'wrong', ap: 'MyShop2026', ap2: 'MyShop2026' });
  ok((await p.textContent('.err')).includes('password galat'), 'wrong DB password -> clear message');
  await fill({ dbpass: 'TestPass123', ap: 'MyShop2026', ap2: 'Different1' });
  ok((await p.textContent('.err')).includes('same nahi'), 'admin passwords must match');

  console.log('# install');
  await fill({ dbpass: 'TestPass123', ap: 'MyShop2026', ap2: 'MyShop2026', sp: 'StaffOnly26' });
  ok(await p.isVisible('.sb-nav'), 'installed and logged straight into the Germanyshop admin');
  const cfgFile = path.join(DIR, 'store/config.local.php');
  const cfg = fs.readFileSync(cfgFile, 'utf8');
  ok(cfg.includes("'db_name' => 'zv_install_test'") && !cfg.includes('MyShop2026') && /\$2y\$/.test(cfg), 'config saved; admin password stored only as a hash');
  const tables = execSync('mysql -uroot -N -e "SHOW TABLES FROM zv_install_test"').toString();
  ok(['zv_products', 'zv_orders', 'zv_customers', 'zv_content'].every(t => tables.includes(t)), 'database + tables created');

  console.log('# logins after setup');
  const login = async (u, pw) => {
    const c = await b.newContext(); const q = await c.newPage();
    await q.goto(BASE + '/admin.php'); await q.fill('input[name=user]', u); await q.fill('input[name=pass]', pw);
    await q.click('button[type=submit]'); await q.waitForLoadState('networkidle');
    const r = await q.isVisible('.sb-nav'); await c.close(); return r;
  };
  ok(await login('owner', 'MyShop2026'), 'new admin login works');
  ok(!(await login('admin', 'admin123')), 'old admin/admin123 no longer works');
  ok(!(await login('staff', 'staff123')), 'old staff123 no longer works');
  ok(await login('staff', 'StaffOnly26'), 'new staff password works');
  const api = await (await fetch(BASE + '/admin.php?action=delete_post&slug=anything&pass=admin123')).text();
  ok(!/"success":\s*true/.test(api), 'API refuses the old admin123 password');
  await p.goto(BASE + '/admin.php?logout=1');
  await p.goto(BASE + '/admin.php');
  ok(!!(await p.$('input[name=pass]')) && !(await p.$('form input[name=host]')), 'installer switched off; normal login screen shown');

  console.log('# storefront');
  await p.goto(BASE + '/', { waitUntil: 'networkidle' });
  ok(await p.isVisible('.hdr .logo') && await p.isVisible('.hero'), 'website loads from the new database');
  ok(errs.length === 0, 'no JavaScript errors' + (errs.length ? ': ' + errs.join(' | ') : ''));
  console.log(`\n${pass} passed, ${fail} failed`);
  await b.close(); process.exit(fail ? 1 : 0);
})().catch(e => { console.error(e); process.exit(1); });
