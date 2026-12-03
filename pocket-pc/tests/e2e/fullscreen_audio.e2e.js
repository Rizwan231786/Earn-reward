// Full-screen accuracy, rotation, text size and audio negotiation on the app's real desktop page.
//   API=http://localhost:8000 USER_TOKEN=<token of a user whose PC is ready> node tests/e2e/fullscreen_audio.e2e.js
const { chromium } = require('playwright');
const assert = require('assert');
const path = require('path');

const PHONE_LANDSCAPE = { width: 915, height: 412 }; // a typical 20:9 phone in logical points
const SCALE = 1.5;

async function token(api, w, h) {
  const r = await fetch(api + '/api/v1/desktop/token', {
    method: 'POST', headers: { 'content-type': 'application/json', authorization: 'Bearer ' + process.env.USER_TOKEN },
    body: JSON.stringify({ width: Math.round(w * SCALE), height: Math.round(h * SCALE), dpi: 96, mode: 'balanced' }),
  });
  const body = await r.text();
  assert.strictEqual(r.status, 200, body);
  return JSON.parse(body);
}

// How much of the screen the remote desktop covers (1.0 = edge to edge on the limiting side, both sides ~1 = exact).
const coverage = () => {
  const el = document.querySelector('#display > div');
  const r = el.getBoundingClientRect();
  return { w: r.width / window.innerWidth, h: r.height / window.innerHeight, m: window.PocketDesktop.metrics() };
};

(async () => {
  const api = process.env.API;
  const shots = process.env.SHOTS || '/tmp';
  const tok = await token(api, PHONE_LANDSCAPE.width, PHONE_LANDSCAPE.height);
  console.log('token size', `${tok.width}x${tok.height}`, 'cap', `${tok.max_width}x${tok.max_height}`);

  const browser = await chromium.launch();
  const page = await browser.newPage({ viewport: PHONE_LANDSCAPE, hasTouch: true, isMobile: true, deviceScaleFactor: 2.625 });
  const errors = [];
  page.on('pageerror', (e) => errors.push(e.message));
  await page.addInitScript(() => { window.__events = []; window.PocketBridge = { postMessage: (m) => window.__events.push(JSON.parse(m)) }; });
  await page.goto('file://' + path.resolve(__dirname, '../../android/assets/desktop/index.html'));
  await page.evaluate((o) => window.PocketDesktop.connect(o), {
    wsUrl: api.replace(/^http/, 'ws') + tok.tunnel_path, token: tok.token, width: tok.width, height: tok.height,
    scale: SCALE, maxWidth: tok.max_width, maxHeight: tok.max_height,
  });
  await page.waitForFunction(() => window.__events.some((e) => e.type === 'state' && e.state === 'connected'), null, { timeout: 30000 });
  await page.waitForTimeout(3000);

  // 1. Landscape: the desktop has the phone's exact shape and fills the screen edge to edge.
  let c = await page.evaluate(coverage);
  console.log('landscape coverage', c.w.toFixed(3), c.h.toFixed(3), 'remote', c.m.remote);
  assert.ok(c.w > 0.99 && c.h > 0.99, 'desktop must fill the whole landscape screen, got ' + JSON.stringify(c));
  await page.screenshot({ path: shots + '/fullscreen-landscape.png' });

  // 2. Rotate to portrait: Windows is asked to resize to the new exact shape.
  await page.setViewportSize({ width: PHONE_LANDSCAPE.height, height: PHONE_LANDSCAPE.width });
  await page.waitForFunction(() => {
    const m = window.PocketDesktop.metrics();
    return Math.abs(m.remote.w - m.target.w) <= 2 && Math.abs(m.remote.h - m.target.h) <= 2 && m.remote.h > m.remote.w;
  }, null, { timeout: 20000 });
  await page.waitForTimeout(1000);
  c = await page.evaluate(coverage);
  console.log('portrait coverage', c.w.toFixed(3), c.h.toFixed(3), 'remote', c.m.remote);
  assert.ok(c.w > 0.99 && c.h > 0.99, 'desktop must fill the whole portrait screen after rotation');
  await page.screenshot({ path: shots + '/fullscreen-portrait.png' });

  // 3. Text size: Large text = fewer remote pixels (bigger UI), still edge to edge.
  await page.setViewportSize(PHONE_LANDSCAPE);
  await page.waitForTimeout(800);
  await page.evaluate(() => window.PocketDesktop.setScale(1.0));
  await page.waitForFunction(() => {
    const m = window.PocketDesktop.metrics();
    return m.remote.w === m.target.w && m.remote.w < 1000;
  }, null, { timeout: 20000 });
  c = await page.evaluate(coverage);
  console.log('large-text remote', c.m.remote, 'coverage', c.w.toFixed(3), c.h.toFixed(3));
  assert.ok(c.w > 0.99 && c.h > 0.99);

  // 4. Audio: Web Audio is available to the page, and any audio stream the server opens gets a player.
  const audio = await page.evaluate(() => ({
    webAudio: !!(window.AudioContext || window.webkitAudioContext),
    types: Guacamole.AudioPlayer.getSupportedTypes(),
    streams: window.__events.filter((e) => e.type === 'audio'),
  }));
  console.log('audio', JSON.stringify(audio));
  assert.ok(audio.webAudio && audio.types.includes('audio/L16'));
  assert.ok(audio.streams.every((s) => s.supported), 'every server audio stream must be playable');

  assert.deepStrictEqual(errors, []);
  await page.evaluate(() => window.PocketDesktop.disconnect());
  await browser.close();
  console.log('FULLSCREEN/AUDIO E2E: PASS');
})().catch((e) => { console.error('FULLSCREEN/AUDIO E2E: FAIL\n', e); process.exit(1); });
