# Noor Atelier — Design Specification & Architecture

An original Shopify Online Store 2.0 theme for premium Pakistani fashion retail,
using the browsing experience of Maria.B (mariab.pk) as a reference for layout
and interaction patterns.

## 1. Reference research — method and limitation

The build environment's network policy blocks `www.mariab.pk` (DNS lookup fails),
so the reference could **not** be inspected live during development. The analysis
below draws on the well-known public layout conventions of that storefront and of
premium Pakistani fashion e-commerce in general (Maria.B, Sana Safinaz, Elan and
Zara Shahjahan share a common pattern). No source code, text, logos, photography
or brand assets were copied. Before launch, compare the theme with the reference
in a browser and adjust the settings.

### Observed / documented patterns of the reference category

| Area | Pattern | How Noor Atelier implements it |
|---|---|---|
| Announcement bar | Thin black strip, white uppercase tracked text, rotating messages (shipping, sale) | `announcement-bar` section, rotating blocks, arrows, per-device visibility |
| Header | White, sticky, logo centred, search left / account + cart right; nav row under logo, uppercase, letter-spaced, ~12–13px | `header` section with logo position (centre / left), nav below or inline, sticky + transparent options |
| Mega menu | Full-width panel: columns of sub-categories + 1–2 editorial images | Driven by Shopify menu (3 levels) plus `mega_menu` blocks for images, featured products |
| Mobile nav | Left slide-in drawer, nested levels with back buttons | `<menu-drawer>` with sliding sub-panels |
| Hero | Full-bleed slideshow, separate mobile crops (portrait), minimal overlay text, single CTA | `slideshow` section with desktop/mobile image, video, focal point, autoplay, dots, arrows |
| Categories | Image tiles, portrait, uppercase captions; horizontal scroll on mobile | `category-grid` section |
| Product rails | "New Arrivals", tabbed "Trending" carousels, 4 per row desktop, 2 mobile | `featured-collection`, `product-tabs` |
| Product cards | 2:3 portrait image, hover swaps to second image, title in uppercase small type, price; SALE / NEW badges; swatches | `product-card` snippet |
| Collection | Banner, filter drawer / sidebar, sort, 4-col grid (2 mobile), load more | `main-collection` with Shopify native filters |
| Product page | Large vertical gallery with thumbnails (desktop), swipe on mobile; title, price, size buttons, size chart link, ATC + Buy now, accordions (description, shipping, care) | `main-product` |
| Footer | Light grey/black background, 3–4 link columns, newsletter, social icons, payment icons | `footer` section, mobile accordions |

## 2. Design system

* Palette (default, fully editable): background `#FFFFFF`, secondary background
  `#F6F4F1` (warm ivory), text `#111111`, secondary text `#6B6B6B`, accent
  `#8C6A3F` (antique gold), border `#E5E1DB`, button `#111111` / `#FFFFFF`,
  sale `#A12C2C`.
* Typography: headings Playfair Display (editorial serif), body / UI Jost
  (geometric sans). Navigation, buttons and card titles are uppercase with
  0.08–0.14em tracking. Both fonts can be changed in **Theme settings → Typography**.
* Scale: heading scale and body scale sliders (percent) multiply a modular scale.
* Layout: max page width (1200–1920px), page gutters (desktop / mobile), section
  spacing, grid gaps.
* Shape: button radius, card radius, border thickness, image ratios
  (portrait 2:3 default, 3:4, square, natural).
* All values are emitted as CSS custom properties in `snippets/css-variables.liquid`;
  no section hardcodes colors (sections may override colors through their own settings).

### Breakpoints
`<375` small mobile · `375–749` mobile · `750–989` tablet · `990–1439` desktop · `≥1440` large.
Code uses `min-width: 750px` and `min-width: 990px` as primary switches, plus
`1440px` refinements. Mobile layout is designed for mobile, not shrunk desktop
(e.g. bottom-sheet filters, swipe gallery, horizontal-scroll rails).

## 3. Architecture

```
theme/
  layout/      theme.liquid, password.liquid
  config/      settings_schema.json, settings_data.json
  locales/     en.default.json, en.default.schema.json, ur.json
  sections/    header/footer groups, homepage sections, main-* template sections,
               rendering fragments (cart-drawer, predictive-search, quick-view …)
  snippets/    product-card, price, icon, facets, pagination, css-variables, …
  blocks/      (theme blocks reserved for future use; empty by design)
  assets/      base.css, theme.js
  templates/   JSON templates + gift_card.liquid + customers/*.json
```

JavaScript is a single deferred vanilla file (`theme.js`, custom elements, no
dependencies). All dynamic HTML (cart drawer, filtered grids, predictive search,
quick view, recently viewed) is produced by Liquid and fetched through Shopify's
Section Rendering API, so there is one source of truth for markup.

See `TESTING_REPORT.md` for the file manifest and verification results.
