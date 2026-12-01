# Google Play subscriptions

## One-time setup (operator)
1. **Play Console → Monetize → Subscriptions**: create `pocketpc_premium_8` and `pocketpc_premium_16` (or your own ids)
   and put the same ids in each plan's *Google Play product id* (admin panel → Plans). Prices shown in the app come
   from Google Play (localised); the plan's own price is used only for reporting.
2. **Google Cloud**: create a service account, download its JSON key, and in **Play Console → Users and permissions**
   invite the service-account email with *View financial data* and *Manage orders and subscriptions* for the app.
3. **Admin panel → Cloud provider → Google Play billing**: paste the JSON (encrypted at rest, never shown again),
   package name `com.pocketpc.app`, then **Validate** (obtains an `androidpublisher` token).
4. **Real-time developer notifications**: create a Pub/Sub topic, grant `google-play-developer-notifications@system.gserviceaccount.com`
   the Publisher role, set it in Play Console → Monetization setup, and add a **push** subscription to
   `https://<api>/api/v1/billing/google-play/rtdn?token=<PLAY_RTDN_SECRET>`.

## How a purchase works
1. The app fetches `GET /billing/account-id` and starts the Play purchase with it as `obfuscatedAccountId`.
2. Play returns a purchase token; the app sends it to `POST /billing/google-play/verify`.
3. The server asks Google (`purchases.subscriptionsv2.get`) for the real state, checks the account id matches,
   maps the product to a plan, switches the user's subscription, records the payment (once per order id) and
   **acknowledges** the purchase. Only then does the app mark the purchase complete.
4. Renewals, grace periods, holds, cancellations, expiry and refunds arrive as RTDN messages; the server re-reads the
   token from Google and updates the plan. An hourly job re-checks subscriptions whose period has ended.

| Google state | Pocket PC |
|---|---|
| ACTIVE | plan active |
| IN_GRACE_PERIOD | plan active, marked `past_due` |
| CANCELED (before expiry) | active until expiry, `cancel_at_period_end` |
| ON_HOLD, PAUSED, EXPIRED | back to Free |
| PENDING | nothing granted until Google confirms |
| voided (refund) | payment `refunded`, back to Free |

Machines and files are never deleted because of a plan change.
