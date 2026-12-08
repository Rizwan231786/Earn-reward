# Test results — ZAVI COLLECTION

Fresh install of `clothing_store_db` (MariaDB 10.11, PHP 8.3), browser: Chromium via Playwright with iPhone 13 / iPhone SE / Pixel 5 / Galaxy S9+ / iPad Mini device profiles. AI provider calls go to `tests/mock-ai-server.js` (no real API key was available in the test environment).

```
#1-2 Mobile menu on iPhone 13
  PASS [1] iPhone 13: hamburger visible
  PASS [1] iPhone 13: menu opens (class + aria-expanded)
  PASS [1] iPhone 13: drawer fully on screen
  PASS [1] iPhone 13: drawer is above all content (hit-test)
  PASS [1] iPhone 13: background scroll locked
  PASS [1] iPhone 13: has all 9 required items
  PASS [1] iPhone 13: Categories expands
  PASS [2] iPhone 13: close button closes, scroll position restored exactly
  PASS [2] iPhone 13: Escape closes
  PASS [2] iPhone 13: tap outside closes
  PASS [2] iPhone 13: link navigates; menu closed on new page
  PASS [2] iPhone 13: after Back the menu is closed
#1-2 Mobile menu on Pixel 5
  PASS [1] Pixel 5: hamburger visible
  PASS [1] Pixel 5: menu opens (class + aria-expanded)
  PASS [1] Pixel 5: drawer fully on screen
  PASS [1] Pixel 5: drawer is above all content (hit-test)
  PASS [1] Pixel 5: background scroll locked
  PASS [1] Pixel 5: has all 9 required items
  PASS [1] Pixel 5: Categories expands
  PASS [2] Pixel 5: close button closes, scroll position restored exactly
  PASS [2] Pixel 5: Escape closes
  PASS [2] Pixel 5: tap outside closes
  PASS [2] Pixel 5: link navigates; menu closed on new page
  PASS [2] Pixel 5: after Back the menu is closed
#1-2 Mobile menu on Galaxy S9+ (360px)
  PASS [1] Galaxy S9+ (360px): hamburger visible
  PASS [1] Galaxy S9+ (360px): menu opens (class + aria-expanded)
  PASS [1] Galaxy S9+ (360px): drawer fully on screen
  PASS [1] Galaxy S9+ (360px): drawer is above all content (hit-test)
  PASS [1] Galaxy S9+ (360px): background scroll locked
  PASS [1] Galaxy S9+ (360px): has all 9 required items
  PASS [1] Galaxy S9+ (360px): Categories expands
  PASS [2] Galaxy S9+ (360px): close button closes, scroll position restored exactly
  PASS [2] Galaxy S9+ (360px): Escape closes
  PASS [2] Galaxy S9+ (360px): tap outside closes
  PASS [2] Galaxy S9+ (360px): link navigates; menu closed on new page
  PASS [2] Galaxy S9+ (360px): after Back the menu is closed
#1-2 Mobile menu on iPhone SE
  PASS [1] iPhone SE: hamburger visible
  PASS [1] iPhone SE: menu opens (class + aria-expanded)
  PASS [1] iPhone SE: drawer fully on screen
  PASS [1] iPhone SE: drawer is above all content (hit-test)
  PASS [1] iPhone SE: background scroll locked
  PASS [1] iPhone SE: has all 9 required items
  PASS [1] iPhone SE: Categories expands
  PASS [2] iPhone SE: close button closes, scroll position restored exactly
  PASS [2] iPhone SE: Escape closes
  PASS [2] iPhone SE: tap outside closes
  PASS [2] iPhone SE: link navigates; menu closed on new page
  PASS [2] iPhone SE: after Back the menu is closed
#1-2 Mobile menu on iPad Mini (768px)
  PASS [1] iPad Mini (768px): hamburger visible
  PASS [1] iPad Mini (768px): menu opens (class + aria-expanded)
  PASS [1] iPad Mini (768px): drawer fully on screen
  PASS [1] iPad Mini (768px): drawer is above all content (hit-test)
  PASS [1] iPad Mini (768px): background scroll locked
  PASS [1] iPad Mini (768px): has all 9 required items
  PASS [1] iPad Mini (768px): Categories expands
  PASS [2] iPad Mini (768px): close button closes, scroll position restored exactly
  PASS [2] iPad Mini (768px): Escape closes
  PASS [2] iPad Mini (768px): tap outside closes
  PASS [2] iPad Mini (768px): link navigates; menu closed on new page
  PASS [2] iPad Mini (768px): after Back the menu is closed
#1-2 Desktop + resilience
  PASS [1] desktop: hamburger hidden, main nav visible
  PASS [2] resize to desktop closes the menu and unlocks scroll
  PASS [2] no JavaScript errors when the menu markup is missing
#3 Customer can register
  PASS [3] lands on account dashboard
  PASS [3] password stored as bcrypt/argon hash (not plain text)
  PASS [3] duplicate email is rejected with a message
#5 Customer can log out
  PASS [5] after logout the account page asks to sign in
#4 Customer can log in (email and mobile number)
  PASS [4] wrong password shows an error
  PASS [4] login with email works
  PASS [4] login with mobile number (+92 format) works
  PASS [4] customer can add a delivery address
  PASS [4] customer can update account information
#4b Forgot password → email link → new password
  PASS [4b] generic confirmation shown (does not reveal accounts)
  PASS [4b] reset email written (log transport)
  PASS [4b] email is branded ZAVI COLLECTION
  PASS [4b] token stored only as hash
  PASS [4b] password changed and signed in
  PASS [4b] link cannot be reused
#6 Customer can shop without login
  PASS [6] shop lists products
  PASS [6] size selection shows stock message
  PASS [6] item added to bag, drawer opens, count = 2
#7 Guest can complete checkout
  PASS [7] checkout offers "Continue as Guest" and "Login to Your Account"
  PASS [7] "Login" option reveals the login form
  PASS [7] "Guest" option hides it again
  PASS [7] checkout page has no horizontal scroll on mobile
  PASS [7] order confirmation page shown
  PASS [7] unique order number generated (ZC-…)
  PASS [7] confirmation explains guest tracking
#8 Guest order stored correctly
  PASS [8] customer_id is NULL
  PASS [8] checkout_type = guest, details on the order
  PASS [8] status pending, COD
  PASS [8] order line stored with size/colour snapshot
  PASS [18] stock deducted after the guest order (10 → 8)
  PASS [18] inventory ledger records the sale
  PASS [8] no customer record is created for the guest
  PASS [8] tracking with wrong phone is refused
  PASS [8] tracking with order number + phone shows status timeline
  PASS [8] order page without the secret token is not found
#9 Logged-in order is associated with the customer
  PASS [9] checkout shows "Signed in as"
  PASS [9] saved address prefilled
  PASS [9] order.customer_id = customer id, checkout_type = account
  PASS [9] order appears in order history
#11a AI settings: provider, key storage, connection test, errors
  PASS [11a] bad key gives a meaningful error
  PASS [11a] test connection succeeds and reports photo support
  PASS [11a] key is never shown back in the page
  PASS [11a] key not stored in the database
  PASS [11a] key stored in private dir outside web root, mode 0600
  PASS [11a] no key file reachable inside the web folder
#10 Create product with only title + images, then AI GENERATE
  PASS [10] start screen has only title + image inputs
  PASS [10] AI button disabled before title/image
  PASS [10] still disabled with title only
  PASS [10] AI GENERATE PRODUCT enabled after title + images
  PASS [10] AI ran automatically and shows a review dialog
  PASS [10] admin title is protected: offered as a choice, unticked
  PASS [15] 3 product images stored for the draft
  PASS [15] image files exist on disk (+ small copies)
  PASS [15] chosen main photo is primary
#11 AI generates clothing-specific content (with real image input)
  PASS [11] request went to Anthropic Messages API with images attached
  PASS [11] uses claude-opus-5-5, API version header, JSON schema, refusal fallback
  PASS [11] improved title applied (admin ticked it)
  PASS [11] clothing fields: type, style, occasion, season, embroidery, colour
  PASS [11] highlights, selling points, features, promo text
  PASS [11] fabric only from title ("Lawn"), no invented composition
  PASS [11] invented price & "100%/60/40" sentence stripped from description
  PASS [11] invented price stripped from highlights
  PASS [11] SEO title + meta + keywords + alt text filled
  PASS [11] price NOT set by AI and product NOT published
  PASS [11] sizes/colours NOT created by AI (only suggested)
  PASS [11] suggested sizes, colours, price range kept as suggestions
  PASS [11] editor shows "AI draft" badges and the photo analysis notice
  PASS [11] AI price suggestion clearly marked "not applied"
#12 Admin can edit each section independently
  PASS [12] description section saved on its own
  PASS [12] other sections untouched (title unchanged)
  PASS [12] edited field is now owned by admin (AI badge removed)
  PASS [12] specifications section saved on its own
  PASS [12] 10 sections, each with heading + status indicator
#13 AI regeneration does not overwrite unrelated or admin-edited fields
  PASS [13] admin-edited short description listed as a conflict, unticked
  PASS [13] admin short description kept; title & SEO untouched
  PASS [13] specs (other section) untouched
  PASS [13] only description fields were requested from AI
  PASS [13] ticked field is replaced by AI
  PASS [13] Undo AI changes restores the admin text
  PASS [13] "Regenerate title" changes only the AI-owned title
#13b AI failure keeps all data; manual creation works without AI
  PASS [13b] meaningful error message shown
  PASS [13b] draft with title and photo is kept
  PASS [13b] manual product created without AI or photos
#14 Admin confirms pricing and inventory; publish is blocked until then
  PASS [14] publishing blocked without confirmed price/stock
  PASS [17] confirmed sizes × colours become variants (2)
  PASS [14] inventory confirmed, 5 per variant
  PASS [14] customer-pays preview updates
  PASS [14] saving price without confirmation leaves it unconfirmed
  PASS [14] prices confirmed by admin
  PASS [14] AI category applied as checkboxes (Women + Dresses)
  PASS [14] publish shows review notes (AI fields not reviewed) instead of blocking
  PASS [14] product published
#16 Product appears on storefront after publishing
  PASS [16] found in storefront search
  PASS [16] product page shows title, sale price, highlights
  PASS [15] same uploaded main photo shown on storefront
  PASS [15] image URL loads (200)
  PASS [16] meta keywords & SEO title in <head>
  PASS [19] product page: no horizontal scroll on iPhone 13
  PASS [17] size selection resolves the variant (5 in stock)
  PASS [17] variant added to bag with size and colour
  PASS [18] inventory: ordered variant 5 → 3, other variant unchanged (5)
  PASS [18] product sold_count updated
  PASS [18] cancelling the order puts stock back (3 → 5)
#12.5 Product management dashboard
  PASS [12.5] list shows image, title, price, category, stock, status, date
  PASS [12.5] actions: edit, duplicate, delete, preview, publish/unpublish
  PASS [12.5] drafts filter shows the AI failure draft
  PASS [12.5] search works
  PASS [12.5] publishing from the list is validated too (blocked)
  PASS [12.5] category filter works
#mob-admin Admin product creation usable on a phone
  PASS [mob] new product screen fits the phone (no sideways scroll)
  PASS [mob] editor fits the phone; sticky save/publish bar visible
#19 Mobile storefront has no layout problems
  PASS [19] 320px: no horizontal overflow; logo, search & bag icons visible on 10 pages
  PASS [19] 360px: no horizontal overflow; logo, search & bag icons visible on 10 pages
  PASS [19] 375px: no horizontal overflow; logo, search & bag icons visible on 10 pages
  PASS [19] 390px: no horizontal overflow; logo, search & bag icons visible on 10 pages
  PASS [19] 414px: no horizontal overflow; logo, search & bag icons visible on 10 pages
  PASS [19] 768px: no horizontal overflow; logo, search & bag icons visible on 10 pages
  PASS [19] 1024px: no horizontal overflow; logo, search & bag icons visible on 10 pages
  PASS [19] 1180px: no horizontal overflow; logo, search & bag icons visible on 10 pages
  PASS [19] 1280px: no horizontal overflow; logo, search & bag icons visible on 10 pages
#brand ZAVI COLLECTION branding everywhere, no Germanyshop
  PASS [brand] store pages and admin login show ZAVI COLLECTION
  PASS [brand] "Germanyshop" appears nowhere
  PASS [brand] favicon present
  PASS [brand] no "Germanyshop" in any code file
#20 Old Germanyshop data remains untouched
  PASS [20] germanyshop_db table checksum unchanged
  PASS [20] germanyshop_db row count unchanged
  PASS [20] old JSON data file unchanged
  PASS [20] no tables added to the old database
  PASS [20] all 15 required tables exist in clothing_store_db
  PASS [20] orders.customer_id is nullable
  PASS [js] no JavaScript errors on any page during the run
194/194 checks passed
```
