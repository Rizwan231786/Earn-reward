# Noor Atelier — Shopify Online Store 2.0 theme

Noor Atelier is a theme for luxury Pakistani fashion stores. Its mobile-first layout follows the look and feel of the merchant's reference screenshots of mariab.pk: Montserrat type, rounded cards, a floating bottom bar, tabbed menu drawer and big uppercase section headings. It is still an original implementation. It contains no code, logos, trademarks, photography or brand assets from that site or any other brand. The theme also ships with no products, prices or images. Everything a shopper sees comes from your own Shopify admin.

| What | Where |
|---|---|
| **Upload-ready theme ZIP** | `noor-atelier/dist/noor-atelier-theme.zip` (theme folders at the ZIP root) |
| Theme source | `noor-atelier/theme/` |
| Customization guide | `noor-atelier/docs/CUSTOMIZATION_GUIDE.md` |
| Testing report and known limitations | `noor-atelier/docs/TESTING_REPORT.md` |
| Design spec | `noor-atelier/docs/DESIGN_SPEC.md` |
| Local test harness (not part of the theme) | `noor-atelier/dev-preview/` |

## Features

- **Utility bar and mobile bottom bar:** a thin black links bar (for example Order tracking | Store locations) and, on phones, a floating bottom bar with Home, Search, Favourite and My bag.
- **Wishlist:** heart buttons on cards and the product page, a wishlist drawer and an optional wishlist page. No app needed; saved in the shopper's browser on that device only.
- **Header:** an announcement bar that rotates messages (off by default), and a sticky header. Stickiness can be always on, on scroll-up only, or off, and the header can be transparent over the hero.
  - The mega menu supports three levels, with optional images and products per menu item.
  - On mobile, a menu drawer with top-level tabs (WOMEN | KIDS | BRIDES …), **+** accordions and optional promo cards.
- **Search:** a search overlay with predictive search (products, collections, pages, articles and query suggestions). It supports keyboard navigation (ARIA combobox).
- **Homepage sections:**
  - Hero slideshow, with separate mobile images, video, autoplay, a pause control and segmented pagination.
  - Collection carousel (title and ↗ on the image, or below; centred peek on mobile).
  - Category tiles (full or half width on mobile).
  - Collection showcase (banner with heading and "View all", then a product carousel).
  - Customer photos ("Worn & Loved" cards with Share and Shop now; images you upload).
  - Shop by category.
  - New arrivals (carousel or grid).
  - Trending tabs.
  - Promotional images (1–3 columns).
  - Featured collections.
  - Image with text (editorial).
  - Social gallery (images you upload).
  - Newsletter and rich text.
- **Product page:**
  - **Variants:** real variant logic, including unavailable-combination states, closest-available fallback, and URL, price, SKU and stock updates.
  - **Media:** gallery with thumbnails, swipe and lightbox zoom; video and 3D media support.
  - **Size chart:** a modal fed by a product metafield, a page, or an image.
  - **Buying:** quantity, AJAX add to cart, dynamic checkout buttons and a low-stock message.
  - **Content:** collapsible tabs, sharing, a WhatsApp enquiry button and a custom Liquid block.
- **Related products:** product recommendations, plus complementary products when the Search & Discovery app provides them. Recently viewed products are stored in the shopper's browser.
- **Product cards:** rounded images, "New" and sale-percentage pills, round heart (wishlist) and quick-view buttons.
- **Collection page:**
  - Shopify's native storefront filters (availability, price range, variant options, product type, vendor and metafields, as configured in Search & Discovery).
  - Sorting and active filter chips.
  - Filters open in a drawer or a desktop sidebar.
  - Grid density toggle.
  - Pagination as numbered pages or a "Load more" button.
  - Filtering, sorting and Load more update the page without a reload, and the URL stays shareable.
- **Cart:** an AJAX cart drawer and a cart page with quantity changes, removal, order notes and errors from Shopify's cart API. You can switch to a page-only cart.
- **All templates:** product, collection, collection list, search, cart, page (default, contact, about, policy), blog, article, 404, password and gift card, plus the customer templates: login, register, account, order, addresses, activate account and reset password.
- **Theme settings:** colors, fonts, layout widths, buttons, product cards, badges, cart, search, social links and animations. Every section has top and bottom padding (desktop and mobile separately), a background choice, and show/hide toggles for desktop and mobile.
- **Pakistan-ready:**
  - Prices use your store's PKR money format.
  - A WhatsApp floating button and enquiry button, both off by default.
  - A cash-on-delivery notice, off by default. Turn it on only if you offer COD.
  - An Urdu translation, with right-to-left layout when the store language is Urdu.
- **Performance:** one CSS file and one deferred JS file of plain custom elements, with no jQuery or frameworks (about 14 KB of CSS and 15 KB of JS gzipped). Images are responsive (`srcset`) and lazy-loaded, and fonts are preloaded.
- **Accessibility:**
  - Skip link, landmarks and visible focus styles.
  - Focus is trapped in drawers and modals and returned to the opener when they close.
  - Escape closes overlays, and dynamic updates are announced through a live region.
  - Animations respect reduced-motion settings.

## Install (upload the theme)

1. In Shopify admin go to **Online Store → Themes**.
2. Under **Theme library**, click **Add theme → Upload zip file**.
3. Select `dist/noor-atelier-theme.zip` and upload it. The ZIP is about 160 KB and has `assets/ config/ layout/ locales/ sections/ snippets/ templates/` at its root, which is the structure Shopify expects.
4. When the upload finishes, click **Customize** on the new theme to set it up. Click **Publish** when you are ready to make it live.

Shopify CLI alternative, for developers: `cd noor-atelier/theme && shopify theme push --unpublished` (or `shopify theme dev` for a live preview). This needs the Shopify CLI and access to your store.

## First-time setup checklist

1. **Logo and favicon:** Theme settings → *Logo & favicon*. Header logo width is under the *Header* section.
2. **Colors and fonts:** Theme settings → *Colors* and *Typography*.
3. **Menus:** Shopify admin → **Content → Menus** (older admins: **Online Store → Navigation**). Build `main-menu` and `footer`, then pick them in the Header and Footer sections. See the guide for mega menus.
4. **Collections and products:** create them in the admin, then choose them in the homepage sections.
5. **Filters:** install Shopify's free **Search & Discovery** app and add filters such as Availability, Price, Size, Color and Product type.
6. **Homepage banners:** upload images in the *Hero slideshow*, *Promotional images* and *Shop by category* sections.
7. **Pakistan options:** Theme settings → *Pakistan store options* (WhatsApp number, floating button, COD notice).
8. **Languages:** to offer Urdu, add Urdu under **Settings → Languages** and publish it. The included `ur.json` translates theme text, and the layout switches to right-to-left automatically. To translate your products and pages, use Shopify's **Translate & Adapt** app.
9. **Shipping, payments and taxes** are set in Shopify admin → Settings. The theme never hard-codes delivery charges or payment methods.

See **docs/CUSTOMIZATION_GUIDE.md** for step-by-step instructions on every section.

## Running the local test harness (optional, for developers)

`dev-preview/` renders the theme's real Liquid, CSS and JS with LiquidJS against **fictional test fixtures**, without a Shopify store. The fixtures exist only in the harness and are not part of the theme. The harness also mocks the cart, predictive search and recommendations APIs.

```bash
cd noor-atelier/dev-preview
npm install
npm start                    # http://localhost:9292  (add ?locale=ur for Urdu/RTL)
NODE_PATH=$(npm root -g) npm run test:functional   # needs Playwright + Chromium
NODE_PATH=$(npm root -g) npm run test:responsive
NODE_PATH=$(npm root -g) npm run test:a11y
```

The harness is an approximation of Shopify, not Shopify itself. See the testing report for what it can and cannot prove.
