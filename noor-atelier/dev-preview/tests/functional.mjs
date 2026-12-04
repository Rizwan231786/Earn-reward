// Functional browser tests against the local preview harness (node server.mjs must be running).
import { createRequire } from 'module';
const { chromium } = createRequire(import.meta.url)('playwright');
const BASE = process.env.BASE || 'http://localhost:9292';
const results = [];
const consoleErrors = [];
async function test(name, fn) {
  try { await fn(); results.push({ name, ok: true }); console.log('PASS', name); }
  catch (e) { results.push({ name, ok: false, err: String(e.message || e).split('\n')[0] }); console.log('FAIL', name, '—', String(e.message || e).split('\n')[0]); }
}
const assert = (c, m) => { if (!c) throw new Error(m); };
const browser = await chromium.launch();
const ctx = await browser.newContext({ viewport: { width: 1280, height: 900 } });
const page = await ctx.newPage();
page.on('pageerror', (e) => consoleErrors.push(`${page.url()} pageerror: ${e.message}`));
page.on('console', (m) => { if (m.type() === 'error' && !/favicon/.test(m.text())) consoleErrors.push(`${page.url()} console: ${m.text()}`); });
const reset = () => fetch(BASE + '/__reset');
const cart = () => fetch(BASE + '/__cart').then((r) => r.json()).then((c) => ({ ...c, item_count: c.items.reduce((n, i) => n + i.quantity, 0) }));
const go = (p) => page.goto(BASE + p, { waitUntil: 'networkidle' });

await reset();
await test('product: variant change updates price/SKU/URL/availability', async () => {
  await go('/products/emerald-embroidered-formal');
  const sku0 = await page.locator('[data-sku]').first().textContent();
  await page.locator('variant-picker label', { hasText: 'M' }).first().click();
  await page.waitForTimeout(300);
  const sku1 = await page.locator('[data-sku]').first().textContent();
  assert(sku0 !== sku1, `SKU unchanged (${sku0})`);
  assert(/variant=\d+/.test(page.url()), 'URL lacks ?variant');
  // XL / Maroon is sold out
  await page.locator('variant-picker label', { hasText: 'XL' }).first().click();
  await page.locator('variant-picker input[value="Maroon"]').check({ force: true });
  await page.waitForTimeout(300);
  const btn = page.locator('[data-add-button]').first();
  assert(await btn.isDisabled(), 'add button enabled for sold-out XL/Maroon');
  const label = await btn.textContent();
  assert(/sold out/i.test(label), `button label: ${label.trim()}`);
  await page.locator('variant-picker input[value="Emerald"]').check({ force: true });
  await page.waitForTimeout(300);
  assert(!(await btn.isDisabled()), 'add button disabled for XL/Emerald');
  assert(await page.locator('[data-price-wrapper] s, [data-price-wrapper] .price__compare').count() > 0, 'compare-at price missing');
});
await test('product: sold-out option values are marked unavailable', async () => {
  await go('/products/ivory-chikankari-kurta-set');
  assert(await page.locator('variant-picker input[value="XS"].is-unavailable').count() === 1, 'XS not marked unavailable');
});
await test('product: add to cart opens drawer with line item', async () => {
  await reset();
  await go('/products/emerald-embroidered-formal');
  await page.locator('variant-picker label', { hasText: 'S' }).first().click();
  await page.locator('[data-add-button]').first().click();
  await page.waitForSelector('cart-drawer[open], cart-drawer.is-open, cart-drawer [data-cart-item]', { timeout: 5000 });
  await page.waitForTimeout(400);
  const c = await cart();
  assert(c.item_count === 1, `cart item_count ${c.item_count}`);
  assert(await page.locator('cart-drawer [data-cart-item]').count() === 1, 'drawer line missing');
  assert(await page.locator('cart-drawer').isVisible(), 'drawer not visible');
  const count = await page.locator('[data-cart-count]').first().textContent();
  assert(count.includes('1'), `header count "${count}"`);
});
await test('cart drawer: quantity +, then remove', async () => {
  await page.locator('cart-drawer quantity-input button[name="plus"]').first().click();
  await page.waitForTimeout(900);
  let c = await cart();
  assert(c.item_count === 2, `after plus item_count ${c.item_count}`);
  await page.locator('cart-drawer [data-remove]').first().click();
  await page.waitForTimeout(900);
  c = await cart();
  assert(c.item_count === 0, `after remove item_count ${c.item_count}`);
  assert(await page.locator('cart-drawer [data-cart-item]').count() === 0, 'line still rendered');
});
await test('cart drawer: Escape closes, header icon reopens', async () => {
  await page.keyboard.press('Escape');
  await page.waitForTimeout(400);
  await page.locator('[data-cart-open]:visible').first().click();
  await page.waitForTimeout(300);
  assert(await page.evaluate(() => !!document.activeElement.closest('cart-drawer')), 'focus not moved into drawer');
  await page.keyboard.press('Escape');
  await page.waitForTimeout(600);
  assert(await page.evaluate(() => document.activeElement.id === 'CartIcon'), 'focus not returned to cart icon');
  assert(!(await page.locator('cart-drawer .drawer__panel, cart-drawer [role=dialog]').first().isVisible()), 'drawer still visible');
});
await test('quantity limit: cannot exceed inventory (cart error shown)', async () => {
  await reset();
  await go('/products/ivory-chikankari-kurta-set');
  const q = page.locator('product-info quantity-input input, .product__info quantity-input input').first();
  await q.fill('99');
  await page.locator('[data-add-button]').first().click();
  await page.waitForTimeout(900);
  const err = await page.locator('[data-form-error]').first();
  const c = await cart();
  assert(c.item_count === 0 || (await err.isVisible()), 'no error and items added beyond stock');
  assert(await err.isVisible(), `form error not visible (cart has ${c.item_count})`);
});
await test('cart page: renders line, quantity change syncs totals', async () => {
  await reset();
  await go('/products/three-piece-lawn-unstitched');
  await page.locator('[data-add-button]').first().click();
  await page.waitForTimeout(800);
  await go('/cart');
  assert(await page.locator('cart-page [data-cart-item], [data-cart-page-inner] [data-cart-item]').count() === 1, 'no cart line');
  const before = await page.locator('main').textContent();
  await page.locator('main quantity-input button[name="plus"]').first().click();
  await page.waitForTimeout(1000);
  const c = await cart();
  assert(c.item_count === 2, `item_count ${c.item_count}`);
  const after = await page.locator('main').textContent();
  assert(after.includes('17,900') || after.includes('17900'), 'subtotal did not update to Rs.17,900');
  assert(before !== after, 'page did not change');
});
await test('wishlist: heart on card saves, counts, persists, drawer + page list it', async () => {
  await go('/collections/all');
  await page.evaluate(() => localStorage.removeItem('noor:wishlist'));
  await go('/collections/all');
  const heart = page.locator('[data-product-card] [data-wishlist-toggle]').first();
  const handle = await heart.getAttribute('data-wishlist-toggle');
  await heart.click();
  assert((await heart.getAttribute('aria-pressed')) === 'true', 'aria-pressed not true');
  const stored = await page.evaluate(() => JSON.parse(localStorage.getItem('noor:wishlist')));
  assert(stored.length === 1 && stored[0] === handle, `stored ${JSON.stringify(stored)}`);
  assert((await page.locator('header-component [data-wishlist-count]').textContent()).trim() === '1', 'header count not 1');
  await go('/');
  await page.locator('header-component [data-wishlist-link]').click();
  await page.waitForSelector('wishlist-drawer.is-open wishlist-items [data-product-card]', { timeout: 5000 });
  const inDrawer = page.locator(`wishlist-drawer [data-wishlist-toggle="${handle}"]`);
  assert((await inDrawer.getAttribute('aria-pressed')) === 'true', 'drawer card heart not pressed');
  await page.keyboard.press('Escape');
  await go('/pages/wishlist');
  await page.waitForSelector('.wishlist-page [data-product-card]', { timeout: 5000 });
  await page.locator(`.wishlist-page [data-wishlist-toggle="${handle}"]`).click();
  await page.waitForTimeout(400);
  assert(await page.locator('.wishlist-page [data-product-card]').count() === 0, 'card not removed');
  assert(await page.locator('.wishlist-page [data-empty]').isVisible(), 'empty state not shown');
});
await test('quick view modal opens, selects variant, adds to cart', async () => {
  await reset();
  await go('/collections/all');
  const btn = page.locator('[data-quick-view]').first();
  await btn.click({ force: true });
  await page.waitForSelector('quick-view-modal [data-add-button]', { timeout: 5000 });
  await page.waitForTimeout(300);
  const opt = page.locator('quick-view-modal variant-picker label').nth(1);
  if (await opt.count()) await opt.click();
  await page.locator('quick-view-modal [data-add-button]').click();
  await page.waitForTimeout(1000);
  const c = await cart();
  assert(c.item_count === 1, `item_count ${c.item_count}`);
});
await test('predictive search shows results and keyboard nav', async () => {
  await go('/');
  await page.locator('[data-search-open]:visible').first().click();
  await page.waitForTimeout(300);
  const input = page.locator('predictive-search input[type=search]').first();
  await input.fill('kurta');
  await page.waitForSelector('#PredictiveSearchResults a[href*="/products/"]', { timeout: 5000 });
  const n = await page.locator('#PredictiveSearchResults a[href*="/products/"]').count();
  assert(n >= 1, 'no product results');
  await input.press('ArrowDown');
  const ad = await input.getAttribute('aria-activedescendant');
  assert(ad, 'aria-activedescendant not set');
});
await test('collection: filter by availability updates grid + URL', async () => {
  await go('/collections/all');
  const countText = () => page.locator('[data-product-count]').first().textContent();
  const before = await countText();
  const filterOpen = page.locator('[data-filter-open]').first();
  if (await filterOpen.isVisible()) { await filterOpen.click(); await page.waitForTimeout(300); }
  const avail = page.locator('input[name="filter.v.availability"][value="1"]').first();
  await avail.check({ force: true });
  await page.waitForTimeout(1200);
  const after = await countText();
  assert(page.url().includes('filter.v.availability=1'), `URL ${page.url()}`);
  assert(/11/.test(after) && /12/.test(before), `count "${before.trim()}" -> "${after.trim()}"`);
});
await test('collection: sort by price ascending', async () => {
  await go('/collections/all');
  await page.locator('[data-sort]').first().selectOption('price-ascending');
  await page.waitForTimeout(1200);
  assert(page.url().includes('sort_by=price-ascending'), 'URL lacks sort');
  const first = await page.locator('[data-results] [data-product-card] .card__title, [data-results] [data-product-card] a').first().textContent();
  assert(/Printed Lawn/.test(first), `first card "${first.trim()}"`);
});
await test('collection: pagination / load more (page size small)', async () => {
  await go('/collections/all');
  const n0 = await page.locator('[data-results] [data-product-card]').count();
  assert(n0 === 8, `first page shows ${n0}`);
  const lm = page.locator('[data-load-more-button]').first();
  if (await lm.count()) { await lm.click(); await page.waitForTimeout(1200); }
  else { await page.locator('.pagination a').last().click(); await page.waitForLoadState('networkidle'); }
  const n1 = await page.locator('[data-results] [data-product-card]').count();
  assert(n1 === 12 || n1 === 4, `after next: ${n1}`);
});
await test('header: mega menu opens on hover', async () => {
  await go('/');
  const item = page.locator('.main-nav__item', { hasText: 'Luxury Pret' }).first();
  await item.hover();
  await page.waitForTimeout(400);
  const panel = item.locator('.mega-menu, .main-nav__panel, [class*=dropdown], [class*=mega]').first();
  assert(await panel.isVisible(), 'mega panel not visible on hover');
});
await test('mobile: menu drawer tabs switch and accordions expand', async () => {
  await page.setViewportSize({ width: 390, height: 800 });
  await go('/');
  await page.locator('header-component [data-menu-open]').first().click();
  await page.waitForTimeout(400);
  const tabs = page.locator('menu-drawer [role=tab]');
  assert(await tabs.count() >= 2, 'menu tabs missing');
  await tabs.nth(1).click();
  assert((await tabs.nth(1).getAttribute('aria-selected')) === 'true', 'tab not selected');
  assert(await page.locator('menu-drawer [role=tabpanel]:visible').count() === 1, 'expected one visible panel');
  await tabs.nth(0).click();
  const acc = page.locator('menu-drawer [role=tabpanel]:visible details.menu-list__item > summary').first();
  await acc.click();
  assert(await page.locator('menu-drawer [role=tabpanel]:visible details.menu-list__item[open] .menu-list__sub a').first().isVisible(), 'submenu links not visible');
  await page.keyboard.press('Escape');
  await page.setViewportSize({ width: 1280, height: 900 });
});
await test('mobile bottom nav: search, favourites and bag open their overlays', async () => {
  await reset();
  await page.setViewportSize({ width: 390, height: 800 });
  await go('/collections/all');
  const nav = page.locator('nav.bottom-nav');
  assert(await nav.isVisible(), 'bottom nav hidden');
  await nav.locator('[data-search-open]').click();
  await page.waitForTimeout(300);
  assert(await page.locator('search-modal.is-open').count() === 1, 'search did not open');
  await page.keyboard.press('Escape');
  await nav.locator('[data-wishlist-open]').click();
  await page.waitForTimeout(300);
  assert(await page.locator('wishlist-drawer.is-open').count() === 1, 'wishlist drawer did not open');
  await page.keyboard.press('Escape');
  await nav.locator('[data-cart-open]').click();
  await page.waitForTimeout(300);
  assert(await page.locator('cart-drawer.is-open').count() === 1, 'cart drawer did not open');
  await page.keyboard.press('Escape');
  await page.setViewportSize({ width: 1280, height: 900 });
  assert(!(await nav.isVisible()), 'bottom nav should be hidden on desktop');
});
await test('collection: 4-column density hides card details', async () => {
  await page.setViewportSize({ width: 390, height: 800 });
  await go('/collections/all');
  await page.locator('[data-density="4"]').click();
  const cols = await page.locator('[data-product-grid]').evaluate((g) => getComputedStyle(g).gridTemplateColumns.split(' ').length);
  assert(cols === 4, `columns ${cols}`);
  assert(!(await page.locator('[data-product-grid] .card__info').first().isVisible()), 'card info still visible');
  await page.locator('[data-density="2"]').click();
  await page.evaluate(() => localStorage.removeItem('noor:density'));
  await page.setViewportSize({ width: 1280, height: 900 });
});
await test('slideshow: next/dot changes active slide', async () => {
  await go('/');
  const ss = page.locator('slide-show').first();
  const dots = ss.locator('button[aria-controls], .slideshow__dot, [data-dot]');
  assert(await dots.count() >= 2, `dots ${await dots.count()}`);
  await dots.nth(1).click();
  await page.waitForTimeout(900);
  const sl = await ss.evaluate((el) => (el.querySelector('[data-track], .slideshow__track, ul') || el).scrollLeft);
  assert(Math.abs(sl) > 100, `scrollLeft ${sl}`);
});
await test('tabs: switching tab shows other panel', async () => {
  await go('/');
  const tabs = page.locator('.product-tabs-section tabs-component [role=tab]');
  assert(await tabs.count() >= 2, 'tabs missing');
  await tabs.nth(1).click();
  assert((await tabs.nth(1).getAttribute('aria-selected')) === 'true', 'aria-selected not set');
  const panels = page.locator('.product-tabs-section tabs-component [role=tabpanel]:visible');
  assert(await panels.count() === 1, `visible panels ${await panels.count()}`);
});
await test('product: size chart modal opens with page content', async () => {
  await go('/products/ivory-chikankari-kurta-set');
  await page.locator('[data-modal-open]').first().click();
  await page.waitForTimeout(400);
  const m = page.locator('modal-dialog table').first();
  assert(await m.isVisible(), 'size table not visible');
  await page.keyboard.press('Escape');
});
await test('product: gallery thumbnail + lightbox', async () => {
  await go('/products/ivory-chikankari-kurta-set');
  const thumbs = page.locator('product-gallery [data-thumb]');
  if (await thumbs.count() > 1) await thumbs.nth(1).click();
  await page.locator('product-gallery [data-zoom-trigger]:visible').first().click();
  await page.waitForTimeout(400);
  assert(await page.locator('[class*=lightbox]:visible, dialog[open]').count() >= 1, 'lightbox not visible');
});
await test('recently viewed renders previously visited product', async () => {
  await go('/products/mint-printed-silk-co-ord');
  await go('/products/gold-kundan-jhumkas');
  await page.locator('recently-viewed').scrollIntoViewIfNeeded().catch(() => {});
  await page.waitForTimeout(1500);
  assert(await page.locator('recently-viewed a[href*="mint-printed-silk"]').count() >= 1, 'mint not in recently viewed');
});
await test('product: quantity stepper and wishlist button work', async () => {
  await go('/products/emerald-embroidered-formal');
  await page.evaluate(() => localStorage.removeItem('noor:wishlist'));
  await page.locator('.product__qty-row [name=plus]').click();
  assert((await page.locator('.product__qty-row input').inputValue()) === '2', 'quantity not 2');
  const heart = page.locator('.product__wishlist');
  await heart.click();
  assert((await heart.getAttribute('aria-pressed')) === 'true', 'wishlist not pressed');
  const label = await heart.getAttribute('aria-label');
  assert(/Remove/.test(label), `label ${label}`);
  await heart.click();
  assert((await heart.getAttribute('aria-pressed')) === 'false', 'wishlist not released');
  assert(await page.locator('.product__info-row').isVisible(), 'shipping time row missing');
});
await test('home: new sections render; share button copies the product link', async () => {
  await ctx.grantPermissions(['clipboard-read', 'clipboard-write'], { origin: BASE });
  await go('/');
  for (const sel of ['.collection-carousel-section .col-card', '.category-tiles .tile', '.showcase-section .showcase__link', '.ugc-section .ugc-card']) {
    assert(await page.locator(sel).count() > 0, `missing ${sel}`);
  }
  const tile = await page.locator('.category-tiles .tile').first().getAttribute('href');
  assert(/\/collections\//.test(tile), `tile href ${tile}`);
  const share = page.locator('.ugc-section share-button').first();
  await share.scrollIntoViewIfNeeded();
  const url = await share.getAttribute('data-url');
  await page.evaluate(() => { delete navigator.share; });
  await share.locator('button').click();
  await page.waitForTimeout(300);
  const clip = await page.evaluate(() => navigator.clipboard.readText());
  assert(clip === url, `clipboard ${clip} vs ${url}`);
});
await test('product recommendations load', async () => {
  await go('/products/mint-printed-silk-co-ord');
  await page.evaluate(() => document.querySelector('#shopify-section-template--1__recommendations').scrollIntoView());
  await page.waitForTimeout(1500);
  assert(await page.locator('product-recommendations [data-product-card]').count() >= 1, 'no recommendations');
});
await test('Urdu locale sets dir=rtl + lang=ur, no RTL overflow', async () => {
  await go('/?locale=ur');
  assert((await page.locator('html').getAttribute('dir')) === 'rtl', 'dir not rtl');
  assert((await page.locator('html').getAttribute('lang')) === 'ur', 'lang not ur');
  const sw = await page.evaluate(() => document.documentElement.scrollWidth - innerWidth);
  assert(sw <= 1, `horizontal overflow ${sw}px in RTL`);
});
await test('newsletter + contact forms post to Shopify endpoints', async () => {
  await go('/');
  assert(await page.locator('form[action="/contact#Newsletter"], form[action*="/contact"] input[name="contact[email]"]').count() >= 1, 'newsletter form missing');
  await go('/pages/contact');
  assert(await page.locator('form[action*="/contact"] textarea').count() >= 1, 'contact form missing');
});
await test('WhatsApp float links to configured number', async () => {
  await go('/');
  const href = await page.locator('a.whatsapp-float').getAttribute('href');
  assert(href.startsWith('https://wa.me/923000000000'), href);
});
await test('search modal: Escape closes and returns focus', async () => {
  await go('/');
  await page.locator('[data-search-open]:visible').first().click();
  await page.waitForTimeout(300);
  assert(await page.evaluate(() => document.activeElement.id === 'SearchModalInput'), 'focus not in search input');
  await page.keyboard.press('Escape');
  await page.waitForTimeout(500);
  assert(await page.evaluate(() => !document.querySelector('search-modal').classList.contains('is-open')), 'still open');
  assert(await page.evaluate(() => document.activeElement.hasAttribute('data-search-open')), 'focus not returned');
});
await test('cart page: remove empties cart and shows empty state', async () => {
  await reset();
  await go('/products/gold-kundan-jhumkas');
  await page.locator('[data-add-button]').first().click();
  await page.waitForTimeout(800);
  await go('/cart');
  await page.locator('main [data-remove]').first().click();
  await page.waitForTimeout(1000);
  assert((await cart()).item_count === 0, 'not removed');
  assert(await page.locator('main [data-cart-item]').count() === 0, 'line still shown');
});
await test('sold-out product: add button disabled', async () => {
  await reset();
  await go('/products/black-velvet-shawl-ensemble');
  assert(await page.locator('[data-add-button]').first().isDisabled(), 'button enabled');
});
await test('404 page and customer login render forms', async () => {
  const r = await page.goto(BASE + '/does-not-exist');
  assert(r.status() === 404, `status ${r.status()}`);
  await go('/account/login');
  assert(await page.locator('form input[type=email]').count() >= 1, 'no login email field');
});
await test('header: no gap above hero, header sticks while scrolling', async () => {
  await go('/');
  const gap = await page.evaluate(() => document.querySelector('#MainContent').getBoundingClientRect().top - document.querySelector('.section-site-header').getBoundingClientRect().bottom);
  assert(Math.abs(gap) < 1, `gap ${gap}px between header and main`);
  await page.evaluate(() => scrollTo(0, 1500));
  await page.waitForTimeout(400);
  const top = await page.evaluate(() => document.querySelector('.header-wrapper').getBoundingClientRect().top);
  assert(Math.abs(top) < 2, `header top after scroll ${top}`);
});
await test('header: mega menu keyboard (ArrowDown opens + focuses, Escape closes)', async () => {
  await page.setViewportSize({ width: 1280, height: 900 });
  await go('/');
  const item = page.locator('[data-nav-item]', { hasText: 'Luxury Pret' }).first();
  await item.locator(':scope > a').focus();
  await page.keyboard.press('ArrowDown');
  await page.waitForTimeout(300);
  assert(await item.evaluate((el) => el.classList.contains('is-open')), 'not open');
  assert(await item.evaluate((el) => el.contains(document.activeElement) && document.activeElement.closest('[data-panel]')), 'focus not in panel');
  await page.keyboard.press('Escape');
  await page.waitForTimeout(200);
  assert(!(await item.evaluate((el) => el.classList.contains('is-open'))), 'still open after Escape');
});
await browser.close();
const fails = results.filter((r) => !r.ok);
console.log(`\nSUMMARY ${results.length - fails.length}/${results.length} passed`);
console.log('JS errors:', consoleErrors.length ? consoleErrors.join('\n') : 'none');
