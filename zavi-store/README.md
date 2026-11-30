# ZAVI COLLECTION — Classic single-file store (admin.php)

This is your original single-file admin, rebranded to **ZAVI COLLECTION** and made safe:

- **Card / CVV capture removed.** The storefront no longer shows any credit/debit card form and never
  collects card numbers or CVV (that was payment phishing). Payment methods are **Cash on Delivery** and
  **JazzCash / Easypaisa** (manual transfer: the customer sends money to your wallet number and uploads a
  screenshot). The admin "Payments" (captured cards) tab has been removed.
- **Secrets removed.** The old admin password, staff password, API key and wallet numbers were taken out.
  - Admin password is now **`admin123`** and staff **`staff123`** — change them at the top of `admin.php`
    (`$ADMIN_PASS`, `$STAFF_PASS`) before going live.
  - The old Groq API key that was in the file is gone. **Revoke it at console.groq.com** and paste a new
    one in `$GROQ_API_KEY` (or add it in the admin's *Free AI Settings*).
- **No fake tracking / claims.** The storefront's auto-firing Facebook pixel, the fake "imported from
  Germany/USA" claims and the country-restriction popup were removed.

## Install
1. Upload `admin.php`, `live-edit.php`, `index.php` into a folder on your hosting.
2. Open `admin.php`, log in with `admin123`, and change the password.
3. Add your Groq (free) or Gemini key in *Free AI Settings* to use "AI Se Karo Fill".
4. Set your JazzCash / Easypaisa holder name and number in the order/payment settings.

The admin creates products ("posts"), each with its own order page at `admin.php?order=<slug>`.
Product data is stored as JSON in a `data/` folder it creates automatically.
