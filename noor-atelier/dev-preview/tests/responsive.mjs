// Responsive checks: horizontal overflow + offending elements at each breakpoint; optional screenshots.
import { createRequire } from 'module';
const { chromium } = createRequire(import.meta.url)('playwright');
const BASE = process.env.BASE || 'http://localhost:9292';
const OUT = process.env.SHOTS; // directory for screenshots (optional)
const WIDTHS = [320, 375, 390, 430, 768, 1024, 1280, 1440, 1920];
const PAGES = ['/', '/products/emerald-embroidered-formal', '/collections/all', '/cart', '/search?q=kurta', '/pages/contact', '/account/login', '/?locale=ur', '/collections/all?locale=ur', '/blogs/news', '/does-not-exist'];
const browser = await chromium.launch();
let problems = 0;
for (const w of WIDTHS) {
  const ctx = await browser.newContext({ viewport: { width: w, height: 900 }, deviceScaleFactor: 1, reducedMotion: 'reduce' });
  const page = await ctx.newPage();
  for (const p of PAGES) {
    await page.goto(BASE + p, { waitUntil: 'networkidle' });
    await page.evaluate(async () => { for (let y = 0; y < document.body.scrollHeight; y += 600) { scrollTo(0, y); await new Promise((r) => setTimeout(r, 30)); } scrollTo(0, 0); });
    await page.waitForTimeout(300);
    const r = await page.evaluate(() => {
      const vw = document.documentElement.clientWidth;
      const over = document.documentElement.scrollWidth - vw;
      const bad = [];
      if (over > 0) for (const el of document.querySelectorAll('body *')) {
        const b = el.getBoundingClientRect();
        if (b.width && (b.right > vw + 1 || b.left < -1)) {
          let clipped = false; for (let a = el.parentElement; a && a !== document.body; a = a.parentElement) { const ov = getComputedStyle(a).overflowX; if (ov !== 'visible') { clipped = true; break; } }
          if (!clipped && getComputedStyle(el).position !== 'fixed') bad.push(`${el.tagName.toLowerCase()}.${[...el.classList].join('.')} [${Math.round(b.left)},${Math.round(b.right)}]`);
        }
      }
      return { over, bad: bad.slice(0, 6) };
    });
    if (r.over > 0) { problems++; console.log(`OVERFLOW ${w}px ${p}: +${r.over}px`, r.bad); }
    if (OUT) await page.screenshot({ path: `${OUT}/${w}${p.replace(/[^a-z0-9]+/gi, '_')}.png`, fullPage: true });
  }
  await ctx.close();
}
await browser.close();
console.log(`SUMMARY ${WIDTHS.length * PAGES.length} page/width combinations, ${problems} with horizontal overflow`);
