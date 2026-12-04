// Mock Shopify storefront data for the local preview harness.
// Products, prices and images are fictional test fixtures that exist only in
// this harness; they never ship with the theme.
import { Drop } from 'liquidjs';

let nextId = 1000;
const id = () => ++nextId;

const PALETTE = ['#C9B8A6', '#9C7F64', '#E7DCCF', '#6E5A4B', '#B9A79A', '#D8C3B0', '#8F8378', '#EADFD3', '#A8907A', '#5E4E44'];

export class MockImage {
  constructor(label, w = 1200, h = 1800, color) {
    this.id = id();
    this.label = label;
    this.width = w;
    this.height = h;
    this.aspect_ratio = +(w / h).toFixed(4);
    this.alt = label;
    this.media_type = 'image';
    this.color = color || PALETTE[this.id % PALETTE.length];
    this.src = `/mock-img/${this.id}.svg`;
    this.presentation = { focal_point: '50% 50%' };
    Object.defineProperty(this, 'preview_image', { get: () => this, enumerable: false });
  }
  toString() { return this.src; }
  toJSON() { return { id: this.id, src: this.src, width: this.width, height: this.height, alt: this.alt, aspect_ratio: this.aspect_ratio }; }
}

export const images = new Map();
export const img = (label, w, h, color) => { const i = new MockImage(label, w, h, color); images.set(String(i.id), i); return i; };

class OptionValue extends Drop {
  constructor(name, available, variant, swatch) { super(); this.name = name; this.available = available; this.variant = variant; this.swatch = swatch; }
  valueOf() { return this.name; }
  toString() { return this.name; }
  toJSON() { return this.name; }
}

const COLOR_HEX = { Ivory: '#F3EDE2', Black: '#151515', Emerald: '#1F5A46', Maroon: '#6B1E2A', Mint: '#BFDCCB', Blush: '#E8C4C0' };

function makeProduct({ title, type, vendor = 'Noor Atelier', price, compare, sizes, colors, soldOut = [], tags = [], days = 60, imgCount = 3, description }) {
  const handle = title.toLowerCase().replace(/[^a-z0-9]+/g, '-').replace(/(^-|-$)/g, '');
  const media = Array.from({ length: imgCount }, (_, i) => img(`${title} ${i + 1}`));
  const optNames = [];
  if (sizes) optNames.push('Size');
  if (colors) optNames.push('Color');
  const combos = [];
  const s = sizes || [null];
  const c = colors || [null];
  for (const cc of c) for (const ss of s) combos.push([ss, cc].filter((x) => x !== null));
  const variants = (combos.length ? combos : [[]]).map((opts, i) => {
    const vid = id();
    const key = opts.join(' / ');
    const available = !soldOut.includes(key) && !soldOut.includes('*');
    const colorIdx = colors ? colors.indexOf(opts[opts.length - 1]) : 0;
    return {
      id: vid,
      title: opts.length ? key : 'Default Title',
      options: opts.length ? opts : ['Default Title'],
      option1: opts[0] || 'Default Title', option2: opts[1] || null, option3: null,
      available,
      price,
      compare_at_price: compare || null,
      sku: `NA-${handle.slice(0, 6).toUpperCase()}-${i + 1}`,
      featured_media: colors ? { id: media[Math.min(colorIdx, media.length - 1)].id } : null,
      inventory_management: 'shopify',
      inventory_policy: 'deny',
      inventory_quantity: available ? (i % 4 === 0 ? 3 : 12) : 0,
      quantity_rule: { min: 1, max: null, increment: 1 },
      unit_price_measurement: null,
      url: `/products/${handle}?variant=${vid}`
    };
  });
  const options_with_values = optNames.map((name, idx) => {
    const vals = [...new Set(variants.map((v) => v.options[idx]))];
    return {
      name, position: idx + 1,
      selected_value: null,
      values: vals.map((v) => new OptionValue(v, variants.some((vv) => vv.options[idx] === v && vv.available), variants.find((vv) => vv.options[idx] === v), name === 'Color' ? { color: COLOR_HEX[v] || null } : null))
    };
  });
  const first = variants.find((v) => v.available) || variants[0];
  options_with_values.forEach((o, idx) => { o.selected_value = first.options[idx]; });
  const p = {
    id: id(), title, handle, vendor, type, tags,
    url: `/products/${handle}`,
    description: description || `<p>${title} in a refined silhouette with hand-finished detailing. This is test copy for the local preview harness.</p><ul><li>Fabric: fictional test fabric</li><li>Fit: relaxed</li></ul>`,
    price, price_min: price, price_max: price, compare_at_price: compare || null, compare_at_price_min: compare || 0,
    price_varies: false,
    available: variants.some((v) => v.available),
    has_only_default_variant: !sizes && !colors,
    published_at: new Date(Date.now() - days * 86400000).toISOString(),
    media, featured_media: media[0], images: media,
    options: optNames, options_with_values,
    variants,
    selected_or_first_available_variant: first,
    selected_variant: null,
    metafields: {}
  };
  variants.forEach((v) => Object.defineProperty(v, 'product', { value: p, enumerable: false }));
  return p;
}

const SIZES = ['XS', 'S', 'M', 'L', 'XL'];
export const products = [
  makeProduct({ title: 'Ivory Chikankari Kurta Set', type: 'Luxury Pret', price: 1850000, sizes: SIZES, soldOut: ['XS'], tags: ['new'], days: 5 }),
  makeProduct({ title: 'Emerald Embroidered Formal', type: 'Luxury Formals', price: 4250000, compare: 5600000, sizes: SIZES, colors: ['Emerald', 'Maroon'], soldOut: ['XL / Maroon'], days: 20 }),
  makeProduct({ title: 'Blush Organza Dupatta Suit', type: 'Stitched', price: 2290000, sizes: SIZES, days: 8 }),
  makeProduct({ title: 'Three Piece Lawn Unstitched', type: 'Unstitched', price: 895000, compare: 1190000, days: 90 }),
  makeProduct({ title: 'Black Velvet Shawl Ensemble', type: 'Luxury Formals', price: 3650000, sizes: SIZES, soldOut: ['*'], days: 120 }),
  makeProduct({ title: 'Mint Printed Silk Co-ord', type: 'Luxury Pret', price: 1590000, sizes: SIZES, colors: ['Mint', 'Ivory', 'Blush'], days: 3 }),
  makeProduct({ title: 'Gold Kundan Jhumkas', type: 'Jewelry', price: 690000, days: 45, imgCount: 2 }),
  makeProduct({ title: 'Embellished Clutch', type: 'Accessories', price: 1190000, compare: 1490000, days: 70, imgCount: 2 }),
  makeProduct({ title: 'Kids Festive Frock', type: 'Kids', price: 790000, sizes: ['2-3Y', '4-5Y', '6-7Y'], days: 15 }),
  makeProduct({ title: 'Maroon Bridal Lehenga With An Extra Long Product Title For Wrapping Tests', type: 'Luxury Formals', price: 18500000, sizes: SIZES, days: 200 }),
  makeProduct({ title: 'Ivory Cotton Net Kurta', type: 'Luxury Pret', price: 1290000, sizes: SIZES, days: 30 }),
  makeProduct({ title: 'Printed Lawn Two Piece', type: 'Unstitched', price: 650000, days: 10 })
];

const coll = (title, filterFn, opts = {}) => {
  const handle = title.toLowerCase().replace(/[^a-z0-9]+/g, '-');
  const list = products.filter(filterFn);
  return { id: id(), title, handle, url: `/collections/${handle}`, all_products: list, products: list, products_count: list.length, all_products_count: list.length, description: opts.description || '', image: opts.image === false ? null : img(`${title} banner`, 2400, 900), get featured_image() { return this.image || (list[0] && list[0].featured_media); } };
};
export const collections = [
  coll('All', () => true, { image: false }),
  coll('New Arrivals', (p) => Date.now() - new Date(p.published_at) < 31 * 86400000, { description: '<p>The latest pieces from our atelier.</p>' }),
  coll('Luxury Pret', (p) => p.type === 'Luxury Pret'),
  coll('Luxury Formals', (p) => p.type === 'Luxury Formals'),
  coll('Stitched', (p) => ['Stitched', 'Luxury Pret'].includes(p.type)),
  coll('Unstitched', (p) => p.type === 'Unstitched'),
  coll('Jewelry', (p) => p.type === 'Jewelry'),
  coll('Accessories', (p) => p.type === 'Accessories'),
  coll('Kids', (p) => p.type === 'Kids'),
  coll('Sale', (p) => p.compare_at_price > p.price)
];
export const collectionByHandle = (h) => collections.find((c) => c.handle === h);

const link = (title, url, links = []) => ({ title, url, handle: title.toLowerCase().replace(/[^a-z0-9]+/g, '-'), links, levels: links.length ? (links.some((l) => l.links.length) ? 2 : 1) : 0, current: false, child_active: false });
export const linklists = {
  'main-menu': {
    title: 'Main menu',
    links: [
      link('Women', '/collections/all', [
        link('New In', '/collections/new-arrivals'),
        link('Luxury Pret', '/collections/luxury-pret', [link('Kurtas', '/collections/luxury-pret'), link('Co-ords', '/collections/luxury-pret'), link('Two piece', '/collections/luxury-pret')]),
        link('Luxury Formals', '/collections/luxury-formals', [link('Evening', '/collections/luxury-formals'), link('Velvet', '/collections/luxury-formals')]),
        link('Unstitched', '/collections/unstitched', [link('Silk', '/collections/unstitched'), link('Lawn', '/collections/unstitched')]),
        link('Accessories', '/collections/accessories', [link('Jewelry', '/collections/jewelry'), link('Clutches', '/collections/accessories')]),
        link('Sale', '/collections/sale')
      ]),
      link('Kids', '/collections/kids', [link('Girls', '/collections/kids'), link('Festive kids', '/collections/kids')]),
      link('Brides', '/collections/luxury-formals', [link('Bridal couture', '/collections/luxury-formals'), link('Mehndi', '/collections/luxury-formals')]),
      link('Sale', '/collections/sale')
    ]
  },
  'luxury-pret': { title: 'Luxury Pret', links: [link('Kurtas', '/collections/luxury-pret'), link('Co-ords', '/collections/luxury-pret'), link('Two piece', '/collections/luxury-pret'), link('Festive', '/collections/luxury-pret')] },
  'top-bar': { title: 'Utility links', links: [link('Order tracking', '/pages/contact'), link('Store locations', '/pages/about')] },
  footer: { title: 'Customer care', links: [link('Search', '/search'), link('Contact us', '/pages/contact'), link('About us', '/pages/about'), link('Shipping policy', '/policies/shipping-policy')] }
};

export const pages = {
  about: { title: 'About us', handle: 'about', url: '/pages/about', content: '<p>Test copy about the brand for the preview harness.</p>', template_suffix: 'about' },
  wishlist: { title: 'Wishlist', handle: 'wishlist', url: '/pages/wishlist', content: '', template_suffix: 'wishlist' },
  contact: { title: 'Contact us', handle: 'contact', url: '/pages/contact', content: '<p>We would love to hear from you.</p>', template_suffix: 'contact' },
  'size-guide': { title: 'Size guide', handle: 'size-guide', url: '/pages/size-guide', content: '<table><thead><tr><th>Size</th><th>Bust (in)</th><th>Waist (in)</th><th>Hip (in)</th><th>Length (in)</th></tr></thead><tbody><tr><td>XS</td><td>32</td><td>26</td><td>35</td><td>40</td></tr><tr><td>S</td><td>34</td><td>28</td><td>37</td><td>41</td></tr><tr><td>M</td><td>36</td><td>30</td><td>39</td><td>42</td></tr><tr><td>L</td><td>39</td><td>33</td><td>42</td><td>43</td></tr><tr><td>XL</td><td>42</td><td>36</td><td>45</td><td>44</td></tr></tbody></table>' }
};

export const heroImages = [img('Hero festive', 2880, 1400, '#7D6552'), img('Hero pret', 2880, 1400, '#A78B73')];
export const heroMobile = [img('Hero festive mobile', 1100, 1650, '#7D6552'), img('Hero pret mobile', 1100, 1650, '#A78B73')];
export const promoImages = [img('Promo formals', 1200, 1600, '#8A7464'), img('Promo pret', 1200, 1600, '#BCA796'), img('Banner wedding', 2880, 1234, '#5E4B3E'), img('Brand story', 1200, 1500, '#9F8A78')];
export const galleryImages = Array.from({ length: 6 }, (_, i) => img(`Social ${i + 1}`, 800, 800));

// Extra fictional placeholder art for the redesigned homepage sections (harness only).
const tones = ['#8A7464', '#6E5A4C', '#B49C86', '#4F4038', '#9C8573', '#C3AE9A'];
export const cardImages = tones.map((c, i) => img(`Collection card ${i + 1}`, 1000, 1500, c));
export const tileImages = [img('Tile pret', 1600, 1200, '#7B6656'), img('Tile couture', 1600, 1200, '#5C4A3E'), img('Tile jewelry', 900, 1200, '#A38D78'), img('Tile accessories', 900, 1200, '#8F7A68')];
export const bannerImages = [img('Banner edit', 2880, 1300, '#6A5546'), img('Banner bridal', 2880, 1300, '#4A3A30')];
export const bannerMobile = [img('Banner edit mobile', 1100, 1400, '#6A5546'), img('Banner bridal mobile', 1100, 1300, '#4A3A30')];
export const ugcImages = tones.slice(0, 5).map((c, i) => img(`Customer photo ${i + 1}`, 900, 1100, c));
