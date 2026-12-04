# Noor Atelier — Testing report and known limitations

Date: 2026-12-04

## 0. What was and was not tested

**Not tested:** no real Shopify store, store credentials or Shopify CLI login were available. So **the theme has not been uploaded to Shopify, previewed in the real theme editor, or taken through a real checkout.** Nothing in this report claims otherwise.

**Tested:**

1. **Shopify Theme Check:** the official linter (`@shopify/theme-check-node` 4.1.0, recommended config) was run on the theme source **and** on the extracted ZIP.
2. **Local render harness** (`dev-preview/`): the theme's real Liquid, CSS and JS rendered with LiquidJS 10.31, against fictional test fixtures (12 test products, 10 collections, menus, pages). A Node server mocks Shopify's storefront endpoints:
   - `/cart/add.js`, `/cart/change.js` and `/cart/update.js`, including the Section Rendering `sections` parameter and inventory 422 errors;
   - `?section_id=` rendering;
   - `/search/suggest`;
   - `/recommendations/products`;
   - storefront filters and sorting;
   - `paginate`.
3. **Browser tests:** headless Chromium driven by Playwright 1.63, run against the harness:
   - functional tests;
   - responsive overflow checks at 9 widths;
   - screenshots reviewed by eye;
   - an axe-core accessibility scan (WCAG 2.0/2.1 A and AA, plus best practices).

The harness only approximates Shopify. It shows that the theme's Liquid renders without errors, its JS works, and its layouts hold up in a real browser. It cannot prove behaviour that depends on Shopify's servers. Section 5 lists what still has to be checked in a real store.

## 1. Theme Check

| Target | Result |
|---|---|
| `theme/` source | **0 offenses** |
| Extracted `dist/noor-atelier-theme.zip` | **0 offenses** (the extracted files are byte-identical to `theme/`, checked with `diff -r`) |

To confirm the checker was really catching problems, it was also run on a deliberately broken copy. It reported each of the injected errors: an invalid settings key, a missing section, a missing template, an unknown filter, and a missing translation key.

Issues the checker found during development, all fixed:

- a `preconnect` to cdn.shopify.com;
- the font preload format;
- an unused variable;
- a dynamically built translation key.

## 2. Functional tests: 30/30 passing

Run with `NODE_PATH=$(npm root -g) npm run test:functional` in `dev-preview/`.

| # | Test | Result |
|---|---|---|
| 1 | Product: variant change updates price, SKU, `?variant=` URL and availability (sold-out XL/Maroon disables the button; switching back re-enables it) | Pass |
| 2 | Product: sold-out option values are marked unavailable | Pass |
| 3 | Product: add to cart → cart drawer opens with the line item; header count updates | Pass |
| 4 | Cart drawer: quantity + then remove (cart state verified via the server) | Pass |
| 5 | Cart drawer: focus moves into the drawer; Escape closes it; focus returns to the cart icon | Pass |
| 6 | Quantity above stock → Shopify-style 422 error shown, nothing added | Pass |
| 7 | Cart page: line rendered; quantity change re-renders totals (Rs.17,900) | Pass |
| 8 | Quick add (single-variant product card) | Pass |
| 9 | Quick view modal: loads the product, selects a variant, adds to cart | Pass |
| 10 | Predictive search: results appear; ArrowDown sets `aria-activedescendant` | Pass |
| 11 | Collection filter (availability): count 12 → 11; URL updated | Pass |
| 12 | Collection sort (price ascending): URL updated; cheapest product first | Pass |
| 13 | Load more (8 per page): 8 → 12 products | Pass |
| 14 | Mega menu opens on hover | Pass |
| 15 | Mega menu keyboard: ArrowDown opens it and focuses the first link; Escape closes it | Pass |
| 16 | Mobile menu drawer opens; submenu and Back work | Pass |
| 17 | Slideshow: dot navigation changes slide | Pass |
| 18 | Trending tabs: switching tab shows exactly one panel; `aria-selected` set | Pass |
| 19 | Size chart modal opens with the page's table | Pass |
| 20 | Gallery thumbnail + lightbox open | Pass |
| 21 | Recently viewed shows a previously visited product | Pass |
| 22 | Product recommendations lazy-load | Pass |
| 23 | Urdu: `dir="rtl"`, `lang="ur"`, no horizontal overflow | Pass |
| 24 | Newsletter and contact forms post to Shopify's `/contact` endpoint | Pass |
| 25 | Floating WhatsApp button links to the configured number | Pass |
| 26 | Search modal: focus moves to the input; Escape closes it; focus returns | Pass |
| 27 | Cart page: remove → empty state | Pass |
| 28 | Sold-out product: add button disabled | Pass |
| 29 | 404 status and customer login form render | Pass |
| 30 | Header: no gap above the hero; header stays stuck while scrolling | Pass |

**Browser console during the run:** no JavaScript errors. Two network-status entries appeared, and both were expected:

- the 422 response from the over-stock test (#6);
- the 404 from the not-found test (#29).

**Liquid render errors** across all templates in English and Urdu: none. This was checked with the harness's `/__errors` endpoint.

## 3. Responsive checks

Run with `npm run test:responsive`.

- **Coverage:** 11 pages were loaded at each of **320, 375, 390, 430, 768, 1024, 1280, 1440 and 1920 px**, scrolled fully, and checked for horizontal overflow. That is 99 page/width combinations.
  - **Pages:** home, product, collection, cart, search, contact, login, blog and 404.
  - **Urdu (RTL):** home and collection.
- **Result: 0 combinations with horizontal overflow.**
- **Manual review:** I looked at screenshots of the home, product, collection, cart drawer and Urdu home pages at mobile and desktop widths.

Problems these checks found, all fixed:

| Problem | Fix |
|---|---|
| Collection grid and toolbar touched the screen edges: custom elements are `display: inline` by default, so `.page-width` had no effect | Base `display: block` for all theme custom elements |
| Footer overflowed at 320 px: an implicit `auto` grid column grew to fit the newsletter field | `grid-template-columns: minmax(0, 1fr)` on single-column grids (footer, product, cart, contact, collection, search, forms) |
| Product page overflowed at 320 px | Same `minmax(0, 1fr)` fix |
| Screen-reader-only text inside color swatches was stretched to swatch size and overflowed | Swatch rule now targets only the swatch's own span |
| Share links overflowed on narrow screens | Share links now wrap |
| A 36 px white gap under the header | The header's schema class collided with the `.section-header` utility class; the schema class was renamed |
| Sticky header didn't stick: `position: sticky` was on an element whose parent was exactly its own height | Stickiness moved to the Shopify section wrapper |
| Hero image didn't fill the slide: `<picture>` had no height | `<picture>` set to fill the slide |
| In RTL, chevron icons pointed the wrong way | All horizontal chevron and arrow icons mirrored |

## 4. Accessibility: axe-core

Run with `npm run test:a11y`. Ten pages were scanned at 1280 px and 390 px, including Urdu.

**Found and fixed:**

| Problem | Fix |
|---|---|
| Sort `<select>` had no accessible name on mobile (label hidden with `display: none`) | Label is now visually hidden but still read by screen readers |
| Breadcrumb contrast on the product page was too low (an opacity stacked on the secondary color) | Opacity removed |
| Floating WhatsApp button sat outside any landmark | Wrapped in `<aside>` |
| Heading levels skipped (h1 → h3) on the collection and blog grids | Visually hidden, translated `<h2>` added |
| Invalid `role="listitem"` on gallery thumbnail buttons | Changed to a button group |

**Remaining:** `image-redundant-alt`, minor, on 2 home-page images. A mock image's alt text repeats the caption next to it. The alt text comes from the merchant's image data, so merchants should write alt text that describes the image rather than repeating the title.

**Behavioural accessibility checks:** these are covered by the functional tests (#5, #10, #15, #26):

- focus moves into overlays and returns to the opener when they close;
- Escape closes overlays;
- the combobox announces the active result;
- the mega menu works by keyboard.

**JavaScript bugs found by these tests, all fixed:**

| Bug | Fix |
|---|---|
| Drawer and modal focus failed because `focus()` ran before the open class made the panel visible | Open class applied synchronously before focusing |
| Mega menu focus failed: a running `visibility` transition left the panel hidden | Visibility now switches immediately on open and is delayed only on close |
| Product recommendations never loaded: IntersectionObserver was watching an empty `display: none` element | Observer now watches the section wrapper |

## 5. Must be verified in a real Shopify store (not testable here)

1. Uploading the ZIP: **Online Store → Themes → Add theme → Upload zip file**. Theme Check passing and the root structure make problems unlikely, but the upload itself was not done.
2. Theme editor behaviour: section and block previews, the `shopify:section:load` and `shopify:block:select` events, and settings defaults as shown in the editor.
3. **Checkout, payment methods, COD, shipping rates and taxes.** These are Shopify-hosted and were not tested.
4. **Dynamic checkout buttons.** The harness only renders a placeholder for `payment_button`.
5. **Real storefront filters:** filters come from the Search & Discovery app configuration. The harness reproduced the data shape of `collection.filters`.
6. **Predictive Search API relevance and recommendations quality.** The harness returns simple matches.
7. **Size chart via the `custom.size_chart` metafield.** The page-based size chart was tested; the metafield path (page, file or text types) was not exercised.
8. **Real Urdu content.** Shopify's language switching (`/ur` URLs, Translate & Adapt) has to be checked on a store with Urdu published. A native speaker should review the Urdu text.
9. **Customer account templates** with real customers and orders. Only the login and register forms were rendered in the harness.
10. Gift card page, password page with a real password, contact and newsletter submissions (captcha, emails).
11. Lighthouse and Core Web Vitals on real Shopify hosting and CDN.
12. Real devices and browsers: Safari/iOS, Firefox and Samsung Internet. Only Chromium was used here.

## 6. Known limitations

| Area | Limitation |
|---|---|
| **Reference site** | mariab.pk could not be reached from the build sandbox (DNS blocked). The design follows general, publicly known conventions of Pakistani luxury-fashion stores, not a live inspection. Nothing from that site was copied. |
| **Wishlist** | Not included, because no real wishlist could be built without an app. Use a wishlist app if needed. |
| **Instagram** | The Social gallery uses images you upload. There is **no live Instagram sync**; that needs an Instagram feed app. |
| **Product ratings** | Ratings show only when a reviews app writes Shopify's standard `reviews.rating` metafield, for example Shopify Product Reviews, Judge.me or Loox. |
| **Complementary products** | Need the Search & Discovery app, where you set the complementary products. Without it the section stays hidden. |
| **Filters** | Need the Search & Discovery app, which is free, to choose which filters appear. |
| **Translations** | `ur.json` covers theme text only. Product, collection and page content need Translate & Adapt. The Urdu text should be reviewed by a native speaker. |
| **Customer accounts** | Templates are for classic customer accounts. New customer accounts are hosted by Shopify and don't use them. |
| **COD and WhatsApp** | These are notices and links only, and both are off by default. The theme cannot detect whether COD is enabled in your payment settings. |
| **Delivery and payment info** | Deliberately not hard-coded. Configure shipping and payments in Shopify admin. |
| **Theme blocks** | No `blocks/` folder; the sections use their own blocks. |
| **Harness** | `dev-preview/` is a developer test tool. It is not part of the uploaded theme and does not replace testing in a real store. |
