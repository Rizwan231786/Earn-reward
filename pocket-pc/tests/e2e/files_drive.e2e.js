// Phone <-> PC file exchange through RDP drive redirection, end to end:
//   1. upload a file with the REST API (what the Android file manager does)
//   2. open the real remote desktop through the tunnel; the user's storage is redirected as the "Pocket PC" drive
//   3. inside the remote session, read the uploaded file and write a new one onto the redirected drive
//   4. the new file appears in the REST listing and downloads with the right content
//
//   API=... USER_TOKEN=... DRIVE_GLOB='~/thinclient_drives/*' node tests/e2e/files_drive.e2e.js
const { chromium } = require('playwright');
const assert = require('assert');
const path = require('path');

(async () => {
  const api = process.env.API, H = { authorization: 'Bearer ' + process.env.USER_TOKEN };
  const shots = process.env.SHOTS || '/tmp';
  const drive = process.env.DRIVE_GLOB || '~/thinclient_drives/*';
  const stamp = Date.now();
  let r = await fetch(`${api}/api/v1/files/content?path=/from-phone-${stamp}.txt`, { method: 'PUT', headers: H, body: `uploaded from phone ${stamp}\n` });
  assert.strictEqual(r.status, 201, await r.text());

  const tok = await (await fetch(api + '/api/v1/desktop/token', { method: 'POST', headers: { ...H, 'content-type': 'application/json' },
    body: JSON.stringify({ width: 1280, height: 720, dpi: 96, mode: 'basic' }) })).json();
  const browser = await chromium.launch();
  const page = await browser.newPage({ viewport: { width: 1280, height: 720 } });
  await page.addInitScript(() => { window.__events = []; window.PocketBridge = { postMessage: (m) => window.__events.push(JSON.parse(m)) }; });
  await page.goto('file://' + path.resolve(__dirname, '../../android/assets/desktop/index.html'));
  await page.evaluate((o) => window.PocketDesktop.connect(o), { wsUrl: api.replace(/^http/, 'ws') + tok.tunnel_path, token: tok.token, width: tok.width, height: tok.height });
  await page.waitForFunction(() => window.__events.some((e) => e.type === 'state' && e.state === 'connected'), null, { timeout: 30000 });
  await page.waitForTimeout(4000);
  await page.mouse.click(300, 150);
  await page.evaluate((cmd) => window.PocketDesktop.typeText(cmd), `clear; cd ${drive} && cat from-phone-${stamp}.txt && echo "written on the PC ${stamp}" > from-pc-${stamp}.txt && ls; cd\n`);

  let found = null;
  for (let i = 0; i < 30 && !found; i++) {
    await page.waitForTimeout(1000);
    const list = await (await fetch(api + '/api/v1/files?path=/', { headers: H })).json();
    found = list.entries.find((e) => e.name === `from-pc-${stamp}.txt`);
  }
  await page.screenshot({ path: shots + '/files-drive.png' });
  assert.ok(found, 'file written inside the remote desktop must appear in the phone file manager');
  const body = await (await fetch(`${api}/api/v1/files/content?path=/from-pc-${stamp}.txt`, { headers: H })).text();
  assert.strictEqual(body, `written on the PC ${stamp}\n`);
  await page.evaluate(() => window.PocketDesktop.disconnect());
  await browser.close();
  console.log('FILES DRIVE E2E: PASS');
})().catch((e) => { console.error('FILES DRIVE E2E: FAIL\n', e); process.exit(1); });
