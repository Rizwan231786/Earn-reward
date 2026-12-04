# Noor Atelier — Customization guide

All of the setup below happens in Shopify admin. Most of it is in **Online Store → Themes → Customize**, also called the theme editor. Nothing in this guide requires editing code.

---

## 1. Using the theme editor

- Use the **page selector** at the top of the editor to switch between Home page, Products, Collections, Cart, Pages, Blogs and so on.
- The **left sidebar** lists the sections on the current page:
  - **Header group:** Announcement bar and Header.
  - **Template:** the page's own sections.
  - **Footer group:** Footer.
- Click **Add section** to insert a section. Drag the ⋮⋮ handle to reorder sections. Click the eye icon to hide one.
- **Theme settings** (the gear/brush icon) holds the store-wide options: logo, colors, typography, layout, buttons, product cards, cart, search, Pakistan options, social links and animations.

### Spacing and visibility, available on every section

Every section has a **Spacing & visibility** group at the bottom of its settings:

| Setting | Effect |
|---|---|
| Background | Primary, Secondary (soft beige), or a custom color |
| Top / bottom padding (desktop) | Space above and below the section on screens ≥ 750 px wide |
| Top / bottom padding (mobile) | Space above and below the section on phones |
| Show on desktop and tablet | Untick to hide the section on screens ≥ 750 px |
| Show on mobile | Untick to hide the section on phones |

This lets you show a different banner on mobile and on desktop. Add two banner sections, then hide one per device.

---

## 2. Logo, favicon, colors and fonts

- **Logo:** Theme settings → *Logo & favicon* → **Logo**. Upload a PNG or SVG with a transparent background. **Light logo** is used on the transparent header over dark hero images.
- **Logo width:** Header section → *Logo width (desktop)* and *Logo width (mobile)*. With no logo uploaded, the store name is shown in the heading font.
- **Favicon:** upload a square image of at least 64 × 64 px.
- **Colors:** Theme settings → *Colors*. The defaults are:

  | Role | Default |
  |---|---|
  | Background | white |
  | Secondary background | warm beige `#F6F4F1` |
  | Text | near-black `#111111` |
  | Accent | bronze `#8C6A3F` |
  | Sale | deep red `#A12C2C` |

  Header and footer colors are set separately.
- **Fonts:** Theme settings → *Typography*. Pick any font from the Shopify font library for **Heading font** and **Body font**. The defaults are Playfair Display and Jost. *Heading size scale* and *Body size scale* resize all type. Uppercase and letter-spacing toggles control the fashion-label look.
- **Urdu:** when the store language is Urdu, letter-spacing is removed automatically and line height is increased for Urdu script.

---

## 3. Menus and the mega menu

1. Shopify admin → **Content → Menus**. In older admins this is **Online Store → Navigation**.
2. Edit **Main menu** and drag items to nest them, up to 3 levels deep:

   ```
   Luxury Pret                 ← top level (shown in the header)
     Shop by type              ← column heading
       Kurtas                  ← links in the column
       Co-ords
     Shop by fabric
       Silk
   Sale
   ```

3. Header section → **Main menu**: choose the menu.
   - Top-level items with sub-links open a dropdown.
   - Items with sub-sub-links open a full-width **mega menu**.
4. **Highlighted menu items:** enter comma-separated menu item handles, such as `sale`, to show those items in the sale color.
5. **Images or products inside a mega menu:** in the Header section, click **Add block → Mega menu content**.
   - **Menu item:** type the top-level menu item's title exactly, for example `Luxury Pret`.
   - Add up to two promo images with captions and links, or choose a collection or up to 4 products to feature.
   - **Always show as mega menu** turns a simple dropdown into a mega panel.
   - **Show images in mobile menu** repeats the promo images in the mobile drawer.
6. **Footer menus:** in the Footer section, add **Menu** blocks and choose a menu for each column, such as `footer`.

On mobile the whole menu opens in a slide-in drawer. Nested levels slide in with a Back button.

---

## 4. Header and announcement bar

- **Announcement bar:**
  - Add one **Announcement** block per message, each with optional text and link.
  - Messages rotate automatically. Set the interval with *Change every*, and choose whether to show the arrows.
  - Background and text colors are adjustable.
- **Header:**
  - **Logo position:** center or left. **Navigation position:** below the logo or inline.
  - **Sticky header:** always, on scroll up, or off.
  - **Transparent over homepage hero:** use this with a full-width slideshow as the first homepage section, and upload a **Light logo**.
  - **Show account icon:** turn it off if customer accounts are disabled.

---

## 5. Homepage

The default homepage contains these sections. Each one can be removed, duplicated or reordered.

| Section | What to set |
|---|---|
| **Hero slideshow** | Add **Slide** blocks. In each, set a desktop image (2880 × 1400 px recommended) and an optional **Mobile image** (1100 × 1650 px portrait), or a video. Then set overlay, subheading, heading, buttons and content position for desktop and mobile. Section settings: height (adapt to image, or fixed heights), autoplay and speed, arrows, dots. |
| **Shop by category** | Add a **Category** block per collection. A custom image, title or link overrides the collection's own. Card style, image ratio, columns, and mobile layout (grid or swipe) are section settings. |
| **New arrivals** (Featured collection) | Choose a **Collection**, the max products, layout (carousel or grid) and products per row, plus a "View all" button. Tip: create an automated collection such as "New arrivals" with the condition *Product date added is in the last 30 days*. |
| **Trending tabs** | Add a **Tab** block for each collection, with a tab title. Shoppers switch tabs without a page reload. |
| **Promotional images** | 1–3 image tiles per row, with separate desktop and mobile images, text over or below the image, and a button or link. Use one full-width tile as a banner. |
| **Featured collections** | Add a **Collection** block per collection. You can show the product count and description. |
| **Image with text** | Editorial or brand story: image, heading, text, button, image position and width. |
| **Social gallery** | Upload images manually, one **Image** block each, and add your profile link. **It does not sync with Instagram automatically.** Live syncing needs an Instagram feed app from the Shopify App Store. |
| **Newsletter** | Heading, text, button label. Sign-ups are saved as customers who accepted email marketing, under Customers in the admin. |
| **Rich text** | Free-form heading, text and button blocks. |

**Image sizes:** use high-resolution images. Shopify serves resized versions automatically, and every image is responsive and lazy-loaded below the fold.

---

## 6. Products

### Creating products

Products, prices, variants, images and inventory all come from Shopify admin → **Products**. The theme displays exactly what you enter.

- **Options:** name them **Size** and **Color** so the theme recognizes them.
  - *Size* gets pill buttons and the size-chart link.
  - *Color* gets round swatches.
  - Extra color option names can be added in Theme settings → *Product cards* → **Color option names**, for example `Color,Colour,رنگ`.
- **Swatch colors:** use Shopify's built-in swatches. Go to Settings → Custom data → *Color* category metaobject, or set swatches per option value in the product editor. Without a swatch, the theme tries to use the value name as a CSS color.
- **Variant images:** assign an image to each color variant, and the gallery jumps to it when that color is selected.
- **Sold-out handling:** variants with no stock that don't allow overselling are shown as unavailable (crossed out), and the button reads *Sold out*.
- **Low stock:** a "Only N left" message appears below the *Low stock message threshold* in the Product information section. It needs inventory tracking.

### Size chart, three ways

The size-chart link appears next to the Size option when **Size chart** is added as a block in *Product information*.

1. **Per product, recommended:** create a product metafield definition in Settings → Custom data → Products.
   - **Namespace and key:** `custom.size_chart`.
   - **Type:** *Page* (a page containing a table), *File* (an image), or *Rich text* / *Multi-line text*.
   - Fill it in on each product. This takes priority over the options below.
2. **Shared page:** in the Size chart block, choose a **Page**, for example a "Size guide" page that contains a table.
3. **Image or text:** upload a size chart image or enter text in the block.

The chart opens in an accessible modal. Tables scroll horizontally on small screens.

### Product page layout

Template **Products → Default product** → section **Product information**:

- **Gallery:** thumbnails left, thumbnails below, or stacked. You can also set the image ratio, gallery width, lightbox zoom, and a sticky info column.
- **Blocks**, which can be reordered: Vendor, Title, Price, Product rating, SKU, Availability, Variant picker (buttons or dropdowns), Size chart, Buy buttons (quantity and dynamic checkout), Cash on delivery notice, Service highlights, Description, Collapsible tab (fabric, care, delivery; content from text or a page, and the text field can be connected to a product metafield with the dynamic-source button), Text, Tags, Share, WhatsApp enquiry, Custom Liquid.
- **Below the product information section:**
  - **Product recommendations:** "You may also like", from Shopify's recommendation engine.
  - **Complementary products:** set these in the **Search & Discovery** app.
  - **Recently viewed:** stored in the shopper's browser. Nothing is stored on a server.

To use a different layout for some products, create a template (Products → *Create template*), then assign it on the product in the admin.

---

## 7. Collections, filters and sorting

- Create collections in Shopify admin → **Products → Collections**. They can be manual or automated, for example by product type or tag.
- **Collection banner:** the collection's own image and description are shown at the top. You can override them in the *Product grid* section with *Banner image*.
- **Filters:** install **Search & Discovery**, a free app by Shopify. Then go to *Filters → Add filter* and add Availability, Price, Product type, Size, Color, Vendor, or product metafields. The theme renders whatever filters you configure there. Color filters show swatches.
- **Product grid section settings:**
  - Products per page, and columns on desktop and mobile.
  - Grid density toggle.
  - Filter layout: **drawer**, or a **sidebar** on desktop.
  - Number of filter groups open by default.
  - Sorting on or off.
  - Product count.
  - **Pagination type:** numbered pages, or a **Load more** button.
- **Collections list page** (`/collections`): this template shows every collection, sorted alphabetically or by product count.

---

## 8. Cart

- Theme settings → **Cart**:
  - **Cart type:** *Drawer* slides in after adding to cart; *Page* sends the shopper to `/cart`.
  - **Enable order notes.**
  - **Information under subtotal:** for example a taxes and shipping note. Do not state delivery fees here; Shopify calculates them at checkout.
  - **Empty cart collection link.**
- The cart page section can show accelerated checkout buttons (Shop Pay, Google Pay and others) when they are enabled in your payment settings.
- Quantity limits and stock errors come from Shopify's cart API and are shown next to the line item.

---

## 9. Pakistan store options

Theme settings → **Pakistan store options**:

| Setting | Notes |
|---|---|
| Customer care phone | Shown in the header drawer, footer and contact page. |
| WhatsApp number | International format, digits only, e.g. `923001234567`. |
| WhatsApp prefilled message | The text that opens in WhatsApp. |
| Show floating WhatsApp button | Off by default. Position: bottom left or right. |
| Show cash on delivery notice | **Off by default.** Enable it only if COD is set up under Settings → Payments → *Manual payment methods → Cash on Delivery (COD)*. The theme cannot detect this setting. |
| COD notice text | For example, "Cash on delivery available across Pakistan". |

- **Prices:** for prices in PKR, set the store currency under Settings → General → *Store defaults → Currency* to **Pakistani Rupee**. You can adjust the format under *Currency formatting*, for example `Rs.{{amount_no_decimals}}`.
- **Shipping and payments:** delivery charges, free-shipping thresholds and payment methods are configured in Settings → Shipping and Settings → Payments. The theme never hard-codes them.

---

## 10. Pages, blog, contact, policies

- **About:** create a page and choose the template **page.about**.
- **Contact:** create a page and choose **page.contact**. Messages go to the store's sender email.
- **Policy-style pages:** create a page and choose **page.policy**. It adds a sidebar that links to your Shopify policies.
- **Policies:** written under Settings → Policies. The footer can list them.
- **Blog:** Content → Blog posts. The blog template shows a grid of articles with tag filtering.

---

## 11. Languages (Urdu and RTL)

1. Settings → **Languages → Add language → Urdu**, then publish it.
2. The theme's `ur.json` translates all theme text: buttons, labels, cart and account pages. When Urdu is active, the theme sets `dir="rtl"` and mirrors the layout.
3. Translate your content (products, collections, pages, menus, section text) with Shopify's free **Translate & Adapt** app.
4. Add a **language selector** from the Footer section with *Show language/country selector*, or from the Header with *Show language/country selector in menu drawer*.

The Urdu theme text was written for this theme. Have a native speaker review it before launch.

---

## 12. Customer accounts

The customer templates (login, register, account, order, addresses, activate account, reset password) are styled for **classic customer accounts**. If your store uses the **new customer accounts**, Shopify hosts those pages itself and these templates are not used. The account icon then links to Shopify's account pages. Choose this under Settings → Customer accounts.

---

## 13. Gift cards and the password page

- **gift_card.liquid** styles the gift card page that customers receive. It shows the balance, the code, a QR code and an *Add to Apple Wallet* link where available.
- **Password page:** shown while the store is password-protected under Preferences. It has a newsletter sign-up and a store-owner login link.
