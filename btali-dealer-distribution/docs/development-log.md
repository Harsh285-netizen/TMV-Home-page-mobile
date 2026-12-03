# Development log: Btali Dealer Distribution Manager 1.0.0

Status as of 3 Dec 2026.
- All work was built and tested on an isolated staging install.
- The live site (btaliinternational.com) was only **inspected read-only**: versions, active plugins, checkout page, HPOS state. **Nothing was installed or changed there.**

## Completed (implemented and tested on staging)

| Area | Delivered |
|---|---|
| PIN code system | First-visit popup; browse without PIN; server-side PIN session (hashed token cookie); header bar and `[btali_pincode]`; change PIN with cart-conflict confirmation; rate limit |
| Dealers | Profile with GST/PAN/bank/contacts, statuses (pending/active/inactive/suspended), several PINs per dealer, territory-priority option, linked login, public application form |
| Dealer inventory | Per dealer/product/variation; physical, reserved and available stock; thresholds; audit history; CSV-friendly bulk update; customers see labels only |
| Reservations | Atomic transaction per line (no oversell under parallel load); 10-minute cart hold; unpaid-order hold; scheduled cleanup; `verify_reservations` drift repair |
| Cart and checkout | Single-dealer cart; PIN required to add to cart; address PIN must match the verified PIN; classic and block (Store API) checkout |
| Allocation | Automatic on order creation (classic, Store API, admin-created); idempotent; 11 fulfilment statuses with guarded transitions; admin reassignment and override with a reason |
| Dealer portal | `/dealer-login/`, `/dealer-dashboard/` with 11 tabs (overview, orders, order detail, inventory, products, invoices, dispatch, payments, reports, profile, support); mobile layout |
| GST invoices | Dealer uploads their **own** PDF invoice (dealer GSTIN, never Btali's); PDF content validation; private storage; permission-checked downloads for admin, dealer and customer; version history |
| Dispatch | Courier, AWB, tracking URL, dates; stock committed on dispatch; delivered status; customer sees tracking in *My Account* |
| Payments | Provider abstraction; Manual/offline provider active; Razorpay Checkout + Route provider implemented but **disabled**; signed, idempotent webhooks; ledger; transfer idempotency, retry, reversal; test orders never paid |
| Admin | 16 screens (overview, dealers, PIN codes, products, inventory, orders, order detail, allocation, invoices, dispatch, payments, settlements, reports, notifications, support, settings, audit log) |
| Notifications | Email to dealer, customer and admin per event; queued via Action Scheduler; log and resend; channel extension point |
| Reports | 11 reports with filters and CSV export; dealer-side reports |
| Platform | HPOS and Cart/Checkout blocks compatible; migrations with version tracking; WP-CLI; uninstall keeps data by default |
| Tests | 173 automated end-to-end checks; parallel reservation race; Route transfer mock; mobile emulation. See `testing-checklist.md` |
| Docs | Installation, configuration, troubleshooting and upgrade, security and compatibility, Razorpay/Route guide, testing checklist, this log |

### Bugs found by testing and fixed
- Store API add-to-cart validation crashed (500) because WooCommerce passes an array, not a request object.
- A verified payment on a TEST order could be marked paid via webhook. Now refused and flagged.
- A payment recorded by webhook or manually was written twice to the ledger when the gateway also completed it.
- The plugin's own wp-admin block for dealers also blocked dealer CSV exports and invoice downloads.
- Admin status override accepted an empty reason on the server side.
- Saving one settings tab could reset checkboxes and notification events on other tabs.
- Allocation screen fatal error (object vs ID), and its unallocated-orders query failed on legacy order storage.
- PIN check on the PIN Codes screen passed an object where an ID was expected.
- PIN rate limit counted a sliding window, so a busy IP could stay locked. Now fixed per-minute windows.
- Added a self-check that warns when invoice files are publicly reachable (e.g. nginx ignores `.htaccess`).

## Pending (can be done, not yet done)

- **Staging copy of the live site.** Install there and verify:
  - checkout through the real *Submit Request* page (Essential Addons widget);
  - *Checkout Field Editor* keeps the postcode fields;
  - LiteSpeed Cache behaviour;
  - existing products mapped to Darbar Traders.
- **Pilot with Darbar Traders.** Real dealer details, GSTIN, PINs, products and opening stock; dealer training; 3–5 TEST orders end to end (checklist in `testing-checklist.md`).
- **Real devices.** Android and iPhone checks (only emulated so far).
- **Email.** An SMTP/transactional mail plugin on live, and a deliverability check.
- **Cron.** Real server cron on the host, if WP-Cron traffic is low.
- **Decisions for Btali:**
  - what to do with *OneClick Chat to Order* orders, which bypass the PIN rules;
  - the dealer share and deduction terms.
- **WhatsApp notifications.** The extension point exists; a provider (e.g. WhatsApp Business API vendor) must be chosen and integrated.
- **Multisite.** Not tested (not needed for the current site).

## Blocked (waiting on someone else)

| Item | Waiting for |
|---|---|
| Razorpay Checkout and Route, live or test | Razorpay business account, Route approval, dealer linked accounts with KYC, test API keys. Code is ready and disabled; see `razorpay-route-integration.md` |
| Deployment to the live site | A full backup and **explicit written approval**, after the staging-copy checks pass |
| Turning off test mode / real orders | Successful pilot and approval |
| Live payment transfers | Must stay off until all of the above are done and approved |
