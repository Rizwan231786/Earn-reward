// Local preview harness for the Noor Atelier theme.
// Renders the real theme files with LiquidJS plus Shopify-like tags, filters,
// objects, the Section Rendering API and an in-memory AJAX cart.
// It is a test tool only: Shopify's own renderer is the source of truth.
import http from 'node:http';
import fs from 'node:fs';
import path from 'node:path';
import { fileURLToPath } from 'node:url';
import { Liquid, Tag, Hash, Drop, Value, evalToken, Tokenizer } from 'liquidjs';
import * as M from './mock-data.mjs';

const __dirname = path.dirname(fileURLToPath(import.meta.url));
const THEME = path.resolve(__dirname, '../theme');
const PORT = Number(process.env.PORT || 9292);
const read = (p) => fs.readFileSync(path.join(THEME, p), 'utf8');
const readJSON = (p) => JSON.parse(read(p).replace(/^﻿/, ''));
export const renderErrors = [];

/* ---------------- settings & schema helpers ---------------- */
class Color extends Drop {
  constructor(hex) { super(); this.hex = hex; const n = parseInt(hex.slice(1), 16); this.red = (n >> 16) & 255; this.green = (n >> 8) & 255; this.blue = n & 255; }
  valueOf() { return this.hex; } toString() { return this.hex; }
}
const FONTS = {
  playfair_display_n4: { family: '"Playfair Display"', fallback_families: 'serif', weight: 400, style: 'normal', 'system?': false },
  jost_n4: { family: 'Jost', fallback_families: 'sans-serif', weight: 400, style: 'normal', 'system?': false },
  montserrat_n4: { family: 'Montserrat', fallback_families: 'sans-serif', weight: 400, style: 'normal', 'system?': false, file: 400 },
  montserrat_n5: { family: 'Montserrat', fallback_families: 'sans-serif', weight: 500, style: 'normal', 'system?': false, file: 500 }
};
// Stand-in for Shopify's font CDN: Montserrat from the @fontsource package (harness only).
const FONT_WEIGHTS = { normal: 400, bold: 700, bolder: 700 };
const schemaOf = (file) => { const m = read(file).match(/{%-?\s*schema\s*-?%}([\s\S]*?){%-?\s*endschema\s*-?%}/); return m ? JSON.parse(m[1]) : null; };

function resolveSetting(def, value) {
  if (value === undefined) value = def.default;
  switch (def.type) {
    case 'color': return value ? new Color(value) : '';
    case 'font_picker': return FONTS[value] || FONTS.jost_n4;
    case 'collection': return value ? M.collectionByHandle(value) || null : null;
    case 'product_list': return (value || []).map((h) => M.products.find((p) => p.handle === h)).filter(Boolean);
    case 'link_list': return value ? M.linklists[value] || null : null;
    case 'image_picker': {
      if (!value) return null;
      if (typeof value === 'object') return value;
      const mm = String(value).match(/^mock:(\w+):(\d+)$/);
      return mm ? M[mm[1]][Number(mm[2])] : M.images.get(String(value)) || null;
    }
    case 'page': return value ? M.pages[value] || null : null;
    case 'video': return null;
    default: return value === undefined ? null : value;
  }
}
function resolveSettings(defs = [], values = {}) {
  const out = {};
  for (const d of defs) if (d.id) out[d.id] = resolveSetting(d, d.id in values ? values[d.id] : (d.default ?? (d.type === "checkbox" ? false : undefined)));
  return out;
}
const globalSchema = readJSON('config/settings_schema.json');
const themeSettings = () => resolveSettings(globalSchema.flatMap((g) => g.settings || []), {
  social_instagram: 'https://instagram.com/', social_facebook: 'https://facebook.com/',
  store_phone: '+92 300 0000000', whatsapp_number: '923000000000', whatsapp_floating: true, cod_notice_enabled: true, wishlist_page: 'wishlist'
});

/* ---------------- translations ---------------- */
const locales = { en: readJSON('locales/en.default.json'), ur: readJSON('locales/ur.json') };
function translate(key, vars, lang) {
  const look = (dict) => key.split('.').reduce((o, k) => (o ? o[k] : undefined), dict);
  let v = look(locales[lang]) ?? look(locales.en);
  if (v === undefined) { renderErrors.push(`missing translation ${key}`); return `translation missing: ${key}`; }
  if (typeof v === 'object') v = vars.count === 1 ? v.one : v.other;
  return String(v).replace(/\{\{\s*(\w+)\s*\}\}/g, (_, k) => (vars[k] ?? ''));
}

/* ---------------- money ---------------- */
const money = (c) => 'Rs.' + Math.round(Number(c || 0) / 100).toLocaleString('en-US');

/* ---------------- engine ---------------- */
const engine = new Liquid({ root: [path.join(THEME, 'snippets')], extname: '.liquid', strictFilters: true, jsTruthy: false, dynamicPartials: true, relativeReference: false });

const attrs = (o) => Object.entries(o).filter(([, v]) => v !== undefined && v !== null && v !== false).map(([k, v]) => (v === true ? ` ${k}` : ` ${k}="${String(v).replace(/"/g, '&quot;')}"`)).join('');
const imageUrl = (image, opts = {}) => {
  if (!image) return '';
  const src = typeof image === 'string' ? image : image.src || String(image);
  return `${src}?width=${opts.width || 800}`;
};
engine.registerFilter('image_url', (image, ...args) => { const o = Object.fromEntries(args.filter(Array.isArray)); return image ? { __img: image, url: imageUrl(image, o), toString() { return this.url; } } : ''; });
engine.registerFilter('image_tag', (u, ...args) => {
  if (!u) return '';
  const o = Object.fromEntries(args.filter(Array.isArray));
  const image = u.__img || {};
  const widths = (o.widths || '').split(',').map((s) => s.trim()).filter(Boolean);
  const srcset = widths.length ? widths.map((w) => `${imageUrl(image, { width: w })} ${w}w`).join(', ') : undefined;
  const alt = o.alt !== undefined ? o.alt : image.alt || '';
  const rest = { ...o }; delete rest.widths; delete rest.alt;
  return `<img src="${u.url}"${attrs({ alt, srcset, width: image.width, height: image.height, ...rest })}>`;
});
engine.registerFilter('placeholder_svg_tag', (name, cls) => `<svg class="${cls || ''}" viewBox="0 0 525 525" xmlns="http://www.w3.org/2000/svg" preserveAspectRatio="xMidYMid slice"><rect width="525" height="525" fill="#ECE7E1"/><text x="50%" y="50%" text-anchor="middle" font-size="22" fill="#9A9087">${name}</text></svg>`);
engine.registerFilter('money', money);
engine.registerFilter('money_with_currency', (c) => `${money(c)} PKR`);
engine.registerFilter('money_without_currency', (c) => (Number(c || 0) / 100).toFixed(2));
engine.registerFilter('t', function (key, ...args) { const vars = Object.fromEntries(args.filter(Array.isArray)); return translate(key, vars, this.context.getSync(['request', 'locale', 'iso_code']) || 'en'); });
engine.registerFilter('asset_url', (f) => `/assets/${f}`);
engine.registerFilter('shopify_asset_url', (f) => `/shopify-assets/${f}`);
engine.registerFilter('stylesheet_tag', (u) => `<link rel="stylesheet" href="${u}">`);
engine.registerFilter('font_face', (f) => (f && f.family === 'Montserrat' ? `@font-face { font-family: Montserrat; font-weight: ${f.weight}; font-style: ${f.style}; font-display: swap; src: url(/fonts/montserrat-latin-${f.weight}-${f.style}.woff2) format('woff2'); }` : ''));
engine.registerFilter('font_url', (f) => (f && f.family === 'Montserrat' ? `/fonts/montserrat-latin-${f.weight}-${f.style}.woff2` : ''));
engine.registerFilter('font_modify', (f, prop, val) => {
  if (!f || f.family !== 'Montserrat') return f;
  if (prop === 'weight') { const w = val === 'bolder' ? Math.min(f.weight + 300, 900) : val === 'lighter' ? Math.max(f.weight - 300, 100) : Number(val) || FONT_WEIGHTS[val] || f.weight; return { ...f, weight: w }; }
  if (prop === 'style') return { ...f, style: val === 'normal' ? 'normal' : 'italic' };
  return f;
});
engine.registerFilter('preload_tag', () => '');
engine.registerFilter('json', (v) => JSON.stringify(v ?? null));
engine.registerFilter('handle', (s) => String(s ?? '').toLowerCase().replace(/['"]/g, '').replace(/[^a-z0-9]+/g, '-').replace(/(^-|-$)/g, ''));
engine.registerFilter('within', (u) => u);
engine.registerFilter('link_to', (text, url) => `<a href="${url}">${text}</a>`);
engine.registerFilter('payment_type_svg_tag', (t) => `<svg class="payment-icon" viewBox="0 0 38 24" width="38" height="24" role="img" aria-label="${t}"><rect width="38" height="24" rx="3" fill="#fff" stroke="#ccc"/><text x="19" y="15" font-size="7" text-anchor="middle">${t}</text></svg>`);
engine.registerFilter('payment_button', () => '<div class="shopify-payment-button"><button type="button" class="shopify-payment-button__button shopify-payment-button__button--unbranded">Buy it now</button></div>');
engine.registerFilter('payment_terms', () => '');
engine.registerFilter('structured_data', () => '{}');
engine.registerFilter('metafield_tag', (m) => String(m ?? ''));
engine.registerFilter('time_tag', (d) => `<time datetime="${d}">${new Date(d).toLocaleDateString('en-GB', { day: 'numeric', month: 'short', year: 'numeric' })}</time>`);
engine.registerFilter('default_errors', () => '<ul><li>Error</li></ul>');
engine.registerFilter('format_address', () => '<p>Test address</p>');
engine.registerFilter('format_code', (c) => c);
engine.registerFilter('video_tag', () => '<video></video>');
engine.registerFilter('external_video_url', (u) => u);
engine.registerFilter('external_video_tag', () => '<iframe></iframe>');
engine.registerFilter('model_viewer_tag', () => '<model-viewer></model-viewer>');
engine.registerFilter('powered_by_link', () => '<a href="#">Powered by Shopify</a>');

/* {% schema %} — ignored at render time */
engine.registerTag('schema', class extends Tag {
  constructor(token, remain, liquid) { super(token, remain, liquid); while (remain.length) { const t = remain.shift(); if (t.name === 'endschema') return; } }
  * render() { return ''; }
});
/* {% style %} */
engine.registerTag('style', class extends Tag {
  constructor(token, remain, liquid) { super(token, remain, liquid); this.tpls = []; const s = liquid.parser.parseStream(remain); s.on('tag:endstyle', () => s.stop()).on('template', (t) => this.tpls.push(t)).on('end', () => { throw new Error('tag style not closed'); }); s.start(); }
  * render(ctx, emitter) { emitter.write('<style>'); yield this.liquid.renderer.renderTemplates(this.tpls, ctx, emitter); emitter.write('</style>'); }
});

/* {% form 'type', obj, key: value ... %} */
const FORM_ACTIONS = { product: '/cart/add', customer: '/contact#newsletter', contact: '/contact', localization: '/localization', customer_login: '/account/login', create_customer: '/account', recover_customer_password: '/account/recover', storefront_password: '/password', new_comment: '#', customer_address: '/account/addresses', activate_customer_password: '/account/activate', reset_customer_password: '/account/reset', guest_login: '/account/login' };
engine.registerTag('form', class extends Tag {
  constructor(token, remain, liquid) {
    super(token, remain, liquid);
    const m = token.args.match(/^\s*'([^']+)'\s*(?:,\s*([a-z_.]+)(?=\s*(?:,|$)))?\s*,?\s*(.*)$/s);
    this.type = m[1];
    this.argPairs = [...(m[3] || '').matchAll(/([a-z][a-z0-9_-]*)\s*:\s*('[^']*'|[a-z_][a-z0-9_.]*)/gi)].map((x) => [x[1], x[2]]);
    this.tpls = [];
    const s = liquid.parser.parseStream(remain);
    s.on('tag:endform', () => s.stop()).on('template', (t) => this.tpls.push(t)).on('end', () => { throw new Error('form not closed'); });
    s.start();
  }
  * render(ctx, emitter) {
    const a = {};
    for (const [k, v] of this.argPairs) a[k] = v.startsWith("'") ? v.slice(1, -1) : yield this.liquid.evalValue(v, ctx);
    emitter.write(`<form method="post" action="${FORM_ACTIONS[this.type] || '#'}" accept-charset="UTF-8"${attrs(a)}><input type="hidden" name="form_type" value="${this.type}"><input type="hidden" name="utf8" value="✓">`);
    ctx.push({ form: { errors: null, 'posted_successfully?': false, email: '', password_needed: true } });
    yield this.liquid.renderer.renderTemplates(this.tpls, ctx, emitter);
    ctx.pop();
    emitter.write('</form>');
  }
});

/* {% paginate expr by n %} */
engine.registerTag('paginate', class extends Tag {
  constructor(token, remain, liquid) {
    super(token, remain, liquid);
    const m = token.args.match(/^\s*([\w.]+)\s+by\s+([\w.]+)/);
    this.path = m[1]; this.by = m[2]; this.tpls = [];
    const s = liquid.parser.parseStream(remain);
    s.on('tag:endpaginate', () => s.stop()).on('template', (t) => this.tpls.push(t)).on('end', () => { throw new Error('paginate not closed'); });
    s.start();
  }
  * render(ctx, emitter) {
    const all = (yield this.liquid.evalValue(this.path, ctx)) || [];
    const per = Number(yield this.liquid.evalValue(this.by, ctx)) || 20;
    const req = ctx.getSync(['request']);
    const page = Math.max(1, Number(req.query.page || 1));
    const pages = Math.max(1, Math.ceil(all.length / per));
    const slice = all.slice((page - 1) * per, page * per);
    const url = (p) => { const u = new URL(req.fullUrl); u.searchParams.set('page', p); u.searchParams.delete('section_id'); return u.pathname + u.search; };
    const parts = Array.from({ length: pages }, (_, i) => ({ title: i + 1, url: url(i + 1), is_link: i + 1 !== page }));
    const paginate = { pages, current_page: page, items: all.length, page_size: per, current_offset: (page - 1) * per, parts, next: page < pages ? { url: url(page + 1) } : null, previous: page > 1 ? { url: url(page - 1) } : null };
    const segs = this.path.split('.');
    const scope = { paginate };
    if (segs.length === 1) scope[segs[0]] = slice;
    else { const parent = yield this.liquid.evalValue(segs.slice(0, -1).join('.'), ctx); const clone = Object.create(parent); Object.defineProperty(clone, segs[segs.length - 1], { value: slice }); scope[segs[0]] = segs.length === 2 ? clone : parent; }
    ctx.push(scope);
    yield this.liquid.renderer.renderTemplates(this.tpls, ctx, emitter);
    ctx.pop();
  }
});

/* {% section 'name' %} and {% sections 'group' %} */
engine.registerTag('section', class extends Tag {
  constructor(token, remain, liquid) { super(token, remain, liquid); this.name = token.args.trim().replace(/['"]/g, ''); }
  * render(ctx, emitter) { emitter.write(yield renderSectionFile(this.name, this.name, {}, ctx.getAll ? ctx.getAll() : ctx.environments)); }
});
engine.registerTag('sections', class extends Tag {
  constructor(token, remain, liquid) { super(token, remain, liquid); this.name = token.args.trim().replace(/['"]/g, ''); }
  * render(ctx, emitter) {
    const group = readJSON(`sections/${this.name}.json`);
    for (const key of group.order) if (!group.sections[key].disabled) emitter.write(yield renderSectionFile(group.sections[key].type, `sections--${this.name}__${key}`, group.sections[key], ctx.getAll()));
  }
});
engine.registerTag('layout', class extends Tag { * render() { return ''; } });

/* ---------------- section rendering ---------------- */
let sectionIndex = 0;
async function renderSectionFile(type, sectionId, data, globals) {
  const file = `sections/${type}.liquid`;
  const schema = schemaOf(file) || {};
  const blockDefs = Object.fromEntries((schema.blocks || []).map((b) => [b.type, b]));
  const blocks = (data.block_order || []).map((k) => {
    const b = data.blocks[k];
    return { id: k, type: b.type, settings: resolveSettings(blockDefs[b.type]?.settings, b.settings || {}), shopify_attributes: '' };
  });
  sectionIndex += 1;
  const section = { id: sectionId, index: sectionIndex, settings: resolveSettings(schema.settings, data.settings || {}), blocks, shopify_attributes: '' };
  try {
    const html = await engine.parseAndRender(read(file), { section }, { globals });
    const tag = schema.tag || 'div';
    return `<${tag} id="shopify-section-${sectionId}" class="shopify-section ${schema.class || ''}">${html}</${tag}>`;
  } catch (e) {
    renderErrors.push(`${file}: ${e.message}`);
    return `<pre style="color:red">${file}: ${e.message}</pre>`;
  }
}

/* ---------------- cart ---------------- */
const cart = { items: [], note: '' };
const findVariant = (vid) => { for (const p of M.products) { const v = p.variants.find((x) => x.id === Number(vid)); if (v) return { p, v }; } return null; };
function cartObject() {
  const items = cart.items.map((it) => {
    const { p, v } = findVariant(it.variant_id);
    return {
      key: `${v.id}:abc`, id: v.id, variant_id: v.id, quantity: it.quantity, title: p.has_only_default_variant ? p.title : `${p.title} - ${v.title}`,
      product: p, variant: v, url: `${p.url}?variant=${v.id}`, image: p.featured_media, vendor: p.vendor,
      options_with_values: p.has_only_default_variant ? [] : p.options.map((n, i) => ({ name: n, value: v.options[i] })),
      properties: {}, final_price: v.price, final_line_price: v.price * it.quantity, original_line_price: v.price * it.quantity, line_level_discount_allocations: []
    };
  });
  const total = items.reduce((s, i) => s + i.final_line_price, 0);
  return { items, item_count: items.reduce((s, i) => s + i.quantity, 0), total_price: total, note: cart.note, 'empty?': items.length === 0, currency: { iso_code: 'PKR', symbol: 'Rs.' }, cart_level_discount_applications: [], taxes_included: false };
}

/* ---------------- filtering (Search & Discovery-like) ---------------- */
function filterProducts(list, q, baseUrl) {
  const sizes = q.getAll('filter.v.option.size');
  const avail = q.getAll('filter.v.availability');
  const types = q.getAll('filter.p.product_type');
  const gte = q.get('filter.v.price.gte'); const lte = q.get('filter.v.price.lte');
  let out = list.filter((p) =>
    (!sizes.length || p.variants.some((v) => sizes.includes(v.options[0]))) &&
    (!avail.length || avail.includes(p.available ? '1' : '0')) &&
    (!types.length || types.includes(p.type)) &&
    (!gte || p.price >= Number(gte) * 100) && (!lte || p.price <= Number(lte) * 100));
  const sort = q.get('sort_by') || 'manual';
  const sorters = { 'price-ascending': (a, b) => a.price - b.price, 'price-descending': (a, b) => b.price - a.price, 'title-ascending': (a, b) => a.title.localeCompare(b.title), 'title-descending': (a, b) => b.title.localeCompare(a.title), 'created-descending': (a, b) => new Date(b.published_at) - new Date(a.published_at) };
  if (sorters[sort]) out = [...out].sort(sorters[sort]);
  const urlWithout = (param, value) => { const u = new URLSearchParams(q); const vals = u.getAll(param).filter((x) => x !== value); u.delete(param); vals.forEach((x) => u.append(param, x)); u.delete('section_id'); u.delete('page'); return `${baseUrl}?${u}`; };
  const valueList = (param, label, values) => ({
    label, type: 'list', param_name: param, presentation: 'text',
    values: values.map((v) => ({ label: v.label, value: v.value, param_name: param, count: v.count, active: q.getAll(param).includes(v.value), url_to_remove: urlWithout(param, v.value) })),
    get active_values() { return this.values.filter((v) => v.active); }
  });
  const allSizes = [...new Set(list.flatMap((p) => (p.options[0] === 'Size' ? p.variants.map((v) => v.options[0]) : [])))];
  const filters = [
    valueList('filter.v.availability', 'Availability', [{ label: 'In stock', value: '1', count: list.filter((p) => p.available).length }, { label: 'Out of stock', value: '0', count: list.filter((p) => !p.available).length }]),
    valueList('filter.v.option.size', 'Size', allSizes.map((s) => ({ label: s, value: s, count: list.filter((p) => p.variants.some((v) => v.options[0] === s)).length }))),
    valueList('filter.p.product_type', 'Product type', [...new Set(list.map((p) => p.type))].map((t) => ({ label: t, value: t, count: list.filter((p) => p.type === t).length }))),
    { label: 'Price', type: 'price_range', param_name: 'filter.v.price', range_max: Math.max(...list.map((p) => p.price), 0), min_value: { param_name: 'filter.v.price.gte', value: gte ? Number(gte) * 100 : null }, max_value: { param_name: 'filter.v.price.lte', value: lte ? Number(lte) * 100 : null }, active_values: [], url_to_remove: urlWithout('filter.v.price.gte', gte) }
  ];
  return { products: out, filters, sort_by: sort };
}
const SORT_OPTIONS = [['manual', 'Featured'], ['best-selling', 'Best selling'], ['title-ascending', 'Alphabetically, A-Z'], ['title-descending', 'Alphabetically, Z-A'], ['price-ascending', 'Price, low to high'], ['price-descending', 'Price, high to low'], ['created-descending', 'Date, new to old']].map(([value, name]) => ({ value, name }));

/* ---------------- page context ---------------- */
function baseGlobals(req, url, pageType, extra = {}) {
  const lang = url.searchParams.get('locale') === 'ur' ? 'ur' : 'en';
  return {
    settings: themeSettings(),
    shop: { name: 'Noor Atelier', currency: 'PKR', money_format: 'Rs.{{amount_no_decimals}}', customer_accounts_enabled: true, enabled_payment_types: ['visa', 'master', 'cod'], policies: [{ title: 'Refund policy', url: '/policies/refund-policy' }, { title: 'Shipping policy', url: '/policies/shipping-policy' }], description: 'Test store', url: `http://localhost:${PORT}`, shipping_policy: { body: 'x', url: '/policies/shipping-policy' }, checkout: { guest_login: false } },
    cart: cartObject(),
    request: { page_type: pageType, design_mode: url.searchParams.has('design_mode'), locale: { iso_code: lang }, path: url.pathname, origin: `http://localhost:${PORT}`, query: Object.fromEntries(url.searchParams), fullUrl: url.toString() },
    routes: { root_url: '/', cart_url: '/cart', cart_add_url: '/cart/add', cart_change_url: '/cart/change', cart_update_url: '/cart/update', predictive_search_url: '/search/suggest', search_url: '/search', account_url: '/account', account_login_url: '/account/login', account_register_url: '/account/register', account_logout_url: '/account/logout', account_addresses_url: '/account/addresses', collections_url: '/collections', all_products_collection_url: '/collections/all', product_recommendations_url: '/recommendations/products' },
    localization: { available_countries: [{ iso_code: 'PK', name: 'Pakistan', currency: { iso_code: 'PKR', symbol: 'Rs.' } }], available_languages: [{ iso_code: 'en', endonym_name: 'English' }, { iso_code: 'ur', endonym_name: 'اردو' }], country: { iso_code: 'PK' }, language: { iso_code: lang } },
    linklists: M.linklists, collections: M.collections, pages: M.pages,
    canonical_url: url.toString(), page_title: extra.page_title || 'Noor Atelier', content_for_header: '', powered_by_link: '<a href="#">Powered by Shopify</a>',
    customer: null,
    ...extra
  };
}

async function renderTemplate(templateName, globals, onlySection) {
  sectionIndex = 0;
  const tpl = readJSON(fs.existsSync(path.join(__dirname, 'fixtures', `${templateName}.json`)) ? path.relative(THEME, path.join(__dirname, 'fixtures', `${templateName}.json`)) : `templates/${templateName}.json`);
  const parts = [];
  for (const key of tpl.order) {
    const id = `template--1__${key}`;
    if (onlySection && onlySection !== id) continue;
    parts.push(await renderSectionFile(tpl.sections[key].type, id, tpl.sections[key], globals));
  }
  if (onlySection) return parts.join('') || null;
  const layout = tpl.layout === 'password' ? 'layout/password.liquid' : 'layout/theme.liquid';
  try {
    return await engine.parseAndRender(read(layout), { content_for_layout: parts.join('\n') }, { globals });
  } catch (e) { renderErrors.push(`${layout}: ${e.message}`); return `<pre>${e.stack}</pre>`; }
}

function routeContext(req, url) {
  const p = url.pathname.replace(/\/$/, '') || '/';
  let m;
  if (p === '/') return { template: 'index', type: 'index' };
  if ((m = p.match(/^\/products\/([\w-]+)$/))) {
    const product = M.products.find((x) => x.handle === m[1]);
    if (!product) return { template: '404', type: '404' };
    const vid = url.searchParams.get('variant');
    const variant = vid && product.variants.find((v) => String(v.id) === vid);
    const prod = variant ? Object.assign(Object.create(product), { selected_or_first_available_variant: variant, selected_variant: variant }) : product;
    return { template: 'product', type: 'product', extra: { product: prod, page_title: product.title } };
  }
  if ((m = p.match(/^\/collections\/([\w-]+)$/))) {
    const c = M.collectionByHandle(m[1]);
    if (!c) return { template: '404', type: '404' };
    const f = filterProducts(c.all_products, url.searchParams, c.url);
    const collection = { ...c, products: f.products, products_count: f.products.length, filters: f.filters, sort_options: SORT_OPTIONS, sort_by: f.sort_by, default_sort_by: 'manual', description: c.description, image: c.image, featured_image: c.featured_image };
    return { template: 'collection', type: 'collection', extra: { collection, page_title: c.title } };
  }
  if (p === '/collections') return { template: 'list-collections', type: 'list-collections' };
  if (p === '/cart') return { template: 'cart', type: 'cart' };
  if (p === '/search') {
    const terms = url.searchParams.get('q') || '';
    const base = terms ? M.products.filter((x) => x.title.toLowerCase().includes(terms.toLowerCase()) || x.type.toLowerCase().includes(terms.toLowerCase())) : [];
    const f = filterProducts(base, url.searchParams, '/search');
    const results = f.products.map((x) => Object.assign(Object.create(x), { object_type: 'product' }));
    return { template: 'search', type: 'search', extra: { search: { performed: !!terms, terms, results, results_count: results.length, filters: f.filters, sort_options: SORT_OPTIONS.filter((s) => s.value !== 'manual').concat([{ value: 'relevance', name: 'Relevance' }]), sort_by: url.searchParams.get('sort_by') || 'relevance', default_sort_by: 'relevance', types: ['product'] } } };
  }
  if ((m = p.match(/^\/pages\/([\w-]+)$/))) {
    const page = M.pages[m[1]];
    if (!page) return { template: '404', type: '404' };
    return { template: page.template_suffix ? `page.${page.template_suffix}` : 'page', type: 'page', extra: { page, page_title: page.title } };
  }
  if (p === '/blogs/news') return { template: 'blog', type: 'blog', extra: { blog: { title: 'Journal', url: '/blogs/news', all_tags: ['Style', 'Bridal'], articles: [1, 2, 3, 4].map((i) => ({ title: `Styling note ${i}`, url: `/blogs/news/post-${i}`, image: M.promoImages[i % 4], published_at: new Date().toISOString(), author: 'Editor', excerpt: '', content: '<p>Test article body.</p>' })) } } };
  if (p === '/password') return { template: 'password', type: 'password' };
  if (p === '/account/login') return { template: 'customers/login', type: 'customers/login' };
  if (p === '/account/register') return { template: 'customers/register', type: 'customers/register' };
  return { template: '404', type: '404' };
}

/* ---------------- mock image SVG ---------------- */
function mockSvg(imgObj) {
  const w = imgObj.width, h = imgObj.height;
  return `<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 ${w} ${h}" width="${w}" height="${h}"><defs><linearGradient id="g" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="${imgObj.color}"/><stop offset="1" stop-color="#2b2420" stop-opacity="0.55"/></linearGradient></defs><rect width="100%" height="100%" fill="${imgObj.color}"/><rect width="100%" height="100%" fill="url(#g)"/><ellipse cx="${w / 2}" cy="${h * 0.32}" rx="${w * 0.09}" ry="${w * 0.11}" fill="#fff" fill-opacity="0.18"/><path d="M${w * 0.32} ${h * 0.95} L${w * 0.38} ${h * 0.45} Q${w / 2} ${h * 0.38} ${w * 0.62} ${h * 0.45} L${w * 0.68} ${h * 0.95}Z" fill="#fff" fill-opacity="0.16"/><text x="50%" y="${h - Math.min(w, h) * 0.06}" text-anchor="middle" font-family="sans-serif" font-size="${Math.min(w, h) * 0.035}" fill="#fff" fill-opacity="0.75">${imgObj.label}</text></svg>`;
}

/* ---------------- server ---------------- */
const send = (res, code, body, type = 'text/html; charset=utf-8') => { res.writeHead(code, { 'Content-Type': type }); res.end(body); };
const readBody = (req) => new Promise((r) => { let b = ''; req.on('data', (c) => (b += c)); req.on('end', () => r(b)); });

async function sectionsFor(ids, url) {
  const out = {};
  const ctx = routeContext(null, new URL(url));
  for (const sid of ids) {
    const g = baseGlobals(null, new URL(url), ctx.type, ctx.extra);
    if (sid.startsWith('template--')) out[sid] = await renderTemplate(ctx.template, g, sid);
    else out[sid] = await renderSectionFile(sid, sid, {}, g);
  }
  return out;
}

export const server = http.createServer(async (req, res) => {
  const url = new URL(req.url, `http://localhost:${PORT}`);
  try {
    if (url.pathname.startsWith('/assets/')) {
      const f = path.join(THEME, 'assets', path.basename(url.pathname));
      return send(res, 200, fs.readFileSync(f), f.endsWith('.css') ? 'text/css' : 'application/javascript');
    }
    if (url.pathname.startsWith('/fonts/')) {
      const f = path.join(__dirname, 'node_modules/@fontsource/montserrat/files', path.basename(url.pathname));
      return fs.existsSync(f) ? send(res, 200, fs.readFileSync(f), 'font/woff2') : send(res, 404, '');
    }
    if (url.pathname.startsWith('/mock-img/')) {
      const im = M.images.get(path.basename(url.pathname, '.svg'));
      return im ? send(res, 200, mockSvg(im), 'image/svg+xml') : send(res, 404, '');
    }
    if (req.method === 'POST' && url.pathname === '/cart/add.js') {
      const body = JSON.parse(await readBody(req));
      for (const it of body.items) {
        const found = findVariant(it.id);
        if (!found) return send(res, 404, JSON.stringify({ status: 404, message: 'Cart Error', description: 'Variant not found' }), 'application/json');
        if (!found.v.available) return send(res, 422, JSON.stringify({ status: 422, message: 'Cart Error', description: `${found.p.title} is sold out.` }), 'application/json');
        const ex = cart.items.find((x) => x.variant_id === found.v.id);
        const already = ex ? ex.quantity : 0;
        if (found.v.inventory_policy === 'deny' && already + it.quantity > found.v.inventory_quantity) return send(res, 422, JSON.stringify({ status: 422, message: 'Cart Error', description: `You can only add ${found.v.inventory_quantity} ${found.p.title} to the cart.` }), 'application/json');
        if (ex) ex.quantity += it.quantity; else cart.items.push({ variant_id: found.v.id, quantity: it.quantity });
      }
      const sections = await sectionsFor(body.sections || [], `http://localhost:${PORT}${body.sections_url || '/'}`);
      return send(res, 200, JSON.stringify({ items: body.items, sections }), 'application/json');
    }
    if (req.method === 'POST' && url.pathname === '/cart/change.js') {
      const body = JSON.parse(await readBody(req));
      const vid = Number(String(body.id).split(':')[0]);
      const ex = cart.items.find((x) => x.variant_id === vid);
      if (ex) {
        const fv = findVariant(vid);
        if (fv && fv.v.inventory_policy === 'deny' && body.quantity > fv.v.inventory_quantity) return send(res, 422, JSON.stringify({ status: 422, message: 'Cart Error', description: `You can only add ${fv.v.inventory_quantity} of this item.` }), 'application/json');
        if (body.quantity === 0) cart.items = cart.items.filter((x) => x !== ex); else ex.quantity = body.quantity;
      }
      const sections = await sectionsFor(body.sections || [], `http://localhost:${PORT}${body.sections_url || '/'}`);
      const c = cartObject();
      return send(res, 200, JSON.stringify({ item_count: c.item_count, total_price: c.total_price, sections }), 'application/json');
    }
    if (req.method === 'POST' && url.pathname === '/cart/update.js') { const b = JSON.parse(await readBody(req)); cart.note = b.note || ''; return send(res, 200, JSON.stringify(cartObject()), 'application/json'); }
    if (url.pathname === '/__cart') return send(res, 200, JSON.stringify(cart), 'application/json');
    if (url.pathname === '/__reset') { cart.items = []; renderErrors.length = 0; return send(res, 200, 'ok', 'text/plain'); }
    if (url.pathname === '/__errors') return send(res, 200, JSON.stringify(renderErrors), 'application/json');

    if (url.pathname === '/search/suggest') {
      const q = (url.searchParams.get('q') || '').toLowerCase();
      const prods = M.products.filter((p) => p.title.toLowerCase().includes(q)).slice(0, 8);
      const g = baseGlobals(req, url, 'search', { predictive_search: { performed: true, terms: q, resources: { products: prods, collections: M.collections.filter((c) => c.title.toLowerCase().includes(q)), queries: q ? [{ url: `/search?q=${q}`, styled_text: `<mark>${q}</mark>` }] : [], pages: [], articles: [] } } });
      return send(res, 200, await renderSectionFile('predictive-search', 'predictive-search', {}, g));
    }
    if (url.pathname === '/recommendations/products') {
      const pid = url.searchParams.get('product_id');
      const recs = M.products.filter((p) => String(p.id) !== pid).slice(0, Number(url.searchParams.get('limit') || 4));
      const g = baseGlobals(req, url, 'product', { product: M.products.find((p) => String(p.id) === pid), recommendations: { performed: true, products: recs, products_count: recs.length } });
      const tpl = readJSON('templates/product.json');
      const sid = url.searchParams.get('section_id');
      const key = sid.replace('template--1__', '');
      return send(res, 200, await renderSectionFile('product-recommendations', sid, tpl.sections[key] || {}, g));
    }

    const ctx = routeContext(req, url);
    const globals = baseGlobals(req, url, ctx.type, ctx.extra);
    const sid = url.searchParams.get('section_id');
    if (sid) {
      const html = sid.startsWith('template--') ? await renderTemplate(ctx.template, globals, sid) : await renderSectionFile(sid, sid, {}, globals);
      return send(res, html ? 200 : 404, html || 'not found');
    }
    const html = await renderTemplate(ctx.template, globals);
    return send(res, ctx.template === '404' && url.pathname !== '/404' ? 404 : 200, html);
  } catch (e) {
    renderErrors.push(`${url.pathname}: ${e.message}`);
    send(res, 500, `<pre>${e.stack}</pre>`);
  }
});

if (process.argv[1] === fileURLToPath(import.meta.url)) server.listen(PORT, () => console.log(`Noor Atelier preview on http://localhost:${PORT}`));
