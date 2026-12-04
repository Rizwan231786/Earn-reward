// Accessibility scan (axe-core, WCAG 2.1 A/AA + best practices) against the preview harness.
import { createRequire } from 'module';
import fs from 'fs';
const { chromium } = createRequire(import.meta.url)('playwright');
const axe = fs.readFileSync(new URL('../node_modules/axe-core/axe.min.js', import.meta.url), 'utf8');
const b = await chromium.launch();
const pages = ['/', '/products/emerald-embroidered-formal', '/collections/all', '/cart', '/search?q=kurta', '/pages/contact', '/account/login', '/account/register', '/blogs/news', '/?locale=ur'];
for (const w of [1280, 390]) for (const u of pages) {
  const p = await b.newPage({ viewport: { width: w, height: 900 }, reducedMotion: 'reduce' });
  await p.goto('http://localhost:9292' + u, { waitUntil: 'networkidle' });
  await p.addScriptTag({ content: axe });
  const r = await p.evaluate(() => axe.run(document, { runOnly: ['wcag2a', 'wcag2aa', 'wcag21aa', 'best-practice'] }));
  for (const v of r.violations) console.log(`${w} ${u} [${v.impact}] ${v.id}: ${v.nodes.length} — ${v.nodes.slice(0, 2).map(n => n.target.join(' ')).join(' | ')}`);
  await p.close();
}
await b.close();
