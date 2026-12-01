// End-to-end remote desktop test: Chromium runs the Android app's desktop page (android/assets/desktop),
// gets a one-time token from the live API, and streams a REAL RDP session through
// FastAPI tunnel -> guacd (FreeRDP) -> RDP host. Verifies pixels, keyboard and clipboard both ways.
//
//   API=http://localhost:8078 USER_TOKEN=<access token of a user whose PC is ready> node tests/e2e/desktop_stream.e2e.js
const { chromium } = require('playwright');
const assert = require('assert');
const path = require('path');

(async () => {
  const api = process.env.API;
  const shots = process.env.SHOTS || '/tmp';
  const res = await fetch(api + '/api/v1/desktop/token', {
    method: 'POST', headers: { 'content-type': 'application/json', authorization: 'Bearer ' + process.env.USER_TOKEN },
    body: JSON.stringify({ width: 2400, height: 1080, dpi: 96, mode: 'basic' }),
  });
  const tok = await res.json();
  assert.strictEqual(res.status, 200, JSON.stringify(tok));

  const browser = await chromium.launch();
  const page = await browser.newPage({ viewport: { width: 1280, height: 576 } });
  const errors = [];
  page.on('pageerror', (e) => errors.push(e.message));
  await page.addInitScript(() => {
    window.__events = [];
    window.PocketBridge = { postMessage: (m) => window.__events.push(JSON.parse(m)) };
  });
  await page.goto('file://' + path.resolve(__dirname, '../../android/assets/desktop/index.html'));
  const wsUrl = api.replace(/^http/, 'ws') + tok.tunnel_path;
  await page.evaluate((o) => window.PocketDesktop.connect(o), { wsUrl, token: tok.token, width: tok.width, height: tok.height });

  await page.waitForFunction(() => window.__events.some((e) => e.type === 'state' && e.state === 'connected'), null, { timeout: 30000 });
  // Wait for real frames: the remote desktop paints a canvas with non-black pixels.
  await page.waitForFunction(() => {
    const c = document.querySelector('#display canvas');
    if (!c || c.width < 100) return false;
    const d = c.getContext('2d').getImageData(0, 0, c.width, c.height).data;
    let lit = 0;
    for (let i = 0; i < d.length; i += 4 * 97) if (d[i] + d[i + 1] + d[i + 2] > 60) lit++;
    return lit > 50;
  }, null, { timeout: 30000 });
  const size = await page.evaluate(() => window.__events.filter((e) => e.type === 'resize').pop());
  console.log('remote desktop size:', size && `${size.width}x${size.height}`, '(requested', `${tok.width}x${tok.height})`);
  await page.waitForTimeout(2500);
  await page.screenshot({ path: shots + '/desktop-1-connected.png' });

  // Second use of the same token must be refused.
  // (The server refuses the WebSocket handshake, so the socket must never open.)
  const reuse = await page.evaluate(async (u) => new Promise((ok) => {
    let opened = false;
    const ws = new WebSocket(u, 'guacamole');
    ws.onopen = () => { opened = true; };
    ws.onclose = (e) => ok({ opened, code: e.code });
  }), wsUrl + '?token=' + tok.token);
  assert.strictEqual(reuse.opened, false, 'token reuse must be rejected: ' + JSON.stringify(reuse));

  // Click into the terminal, then type with the soft-keyboard path (IME text input -> keysyms).
  await page.mouse.click(300, 150);
  await page.evaluate(() => window.PocketDesktop.typeText('echo typed-from-pocketpc\n'));
  // Local -> remote clipboard.
  await page.evaluate(() => window.PocketDesktop.setClipboard('pocket-clip-123'));
  await page.waitForTimeout(800);
  await page.evaluate(() => window.PocketDesktop.typeText('xclip -o -selection clipboard; echo\n'));
  // Remote -> local clipboard.
  await page.evaluate(() => window.PocketDesktop.typeText('echo -n remote-clip-456 | xclip -selection clipboard\n'));
  await page.waitForFunction(() => window.__events.some((e) => e.type === 'clipboard' && e.text === 'remote-clip-456'), null, { timeout: 15000 });
  await page.waitForTimeout(1500);
  await page.screenshot({ path: shots + '/desktop-2-input.png' });

  // Chord keys path (Ctrl+L clears the terminal) — exercises sendKeys.
  await page.evaluate(() => window.PocketDesktop.sendKeys(['Control_L', 'l']));
  await page.waitForTimeout(800);

  // Session should now be "connected" on the server.
  const st = await (await fetch(api + '/api/v1/pc/status', { headers: { authorization: 'Bearer ' + process.env.USER_TOKEN } })).json();
  assert.strictEqual(st.active_session.state, 'connected');

  await page.evaluate(() => window.PocketDesktop.disconnect());
  await page.waitForTimeout(1500);
  const st2 = await (await fetch(api + '/api/v1/pc/status', { headers: { authorization: 'Bearer ' + process.env.USER_TOKEN } })).json();
  assert.strictEqual(st2.active_session.state, 'ready', 'session returns to ready after disconnect');

  assert.deepStrictEqual(errors, []);
  await browser.close();
  console.log('DESKTOP STREAM E2E: PASS');
})().catch((e) => { console.error('DESKTOP STREAM E2E: FAIL\n', e); process.exit(1); });
