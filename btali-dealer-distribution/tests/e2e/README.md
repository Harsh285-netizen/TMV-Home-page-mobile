# End-to-end tests (staging only)

These scripts drive a **staging** WordPress site over HTTP, the way a shopper, a dealer and an administrator would. They also use WP-CLI to check database state.

> They change settings, stock, dealers and orders on the target site. **Never point them at the live store.** `e2e.py` refuses to run against `btaliinternational.com`.

## Prerequisites on the staging site

- WooCommerce active, currency **INR**, Cash on Delivery enabled, pretty permalinks (`/%postname%/`), store not in "Coming soon" mode.
- Btali Dealer Distribution active with **Test mode ON**.
- Products: IDs 10 and 11 (simple), 12 (variable) with variations 13 and 14. Darbar Traders (`BTD-0001`, active) serves 452001 and 452002 and has stock on 10, 11, 13 and 14. A second, pending dealer serves 400001. Use `wp btali-dd seed_pilot` and `wp btali-dd create_dealer` for this; see `docs/installation.md`.
- Users: `admin` (administrator) and `darbar` (linked to Darbar Traders).
- Pages: `/classic-checkout/` containing `[woocommerce_checkout]`, and `/become-a-dealer/` containing `[btali_dealer_application]`.
- Python 3 with `requests`, plus Node with Playwright for `shots.js`.

## Run

```bash
export BTALI_E2E_URL=https://staging.example.com
export BTALI_E2E_WP="wp --path=/var/www/staging"   # wp-cli for the STAGING install
export BTALI_E2E_ADMIN_PASS=...  BTALI_E2E_DEALER_PASS=...
./run.sh                       # exits non-zero if any check fails
node shots.js                  # mobile screenshots into ./shots, prints JS errors / overflow
python3 e2e9.py <order_id>     # admin allocation of an order created in wp-admin
wp eval-file ../route-transfer-mock.php <paid_order_id> <test_order_id>   # Route logic, HTTP mocked
```

## What each script covers

| Script | Area |
|---|---|
| `e2e.py` | PIN popup, browsing, add-to-cart gating (Store API and classic), invalid and unserviceable PINs, availability labels, PIN change with a mixed-dealer cart, rate limit |
| `e2e2.py` | Reservations at checkout, PIN mismatch, Store API checkout, allocation, order holds, expiry cleanup |
| `e2e3.py` | Classic (shortcode) checkout |
| `e2e4.py` | Dealer login, accept, invoice validation and upload, dispatch, stock commit, deliver, cross-dealer isolation, invoice download access, CSRF |
| `e2e5.py` | Webhook signature, idempotency, amount and currency mismatch, test orders never paid, manual payment rules, one ledger row per payment |
| `e2e6.py` | Racing checkouts for the last unit |
| `e2e7.py` | Every admin page and dealer tab renders without PHP notices; exports; dealer kept out of wp-admin |
| `e2e8.py` | Admin forms (PINs, CSV import, stock, status override, settings and secrets), dealer forms, support tickets, suspension |
| `e2e10.py` | Mandatory cases 7, 9, 10, 16 and 22 |
| `e2e11.py` | Dealer application form (honeypot, validation, pending status, rate limit) |

`docs/testing-checklist.md` maps the 26 mandatory test cases to these checks and records the results.
