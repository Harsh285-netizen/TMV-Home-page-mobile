# Testing checklist

**Environment for the recorded results:**
- Isolated staging install: WordPress 7.1.5, WooCommerce 11.3.1, PHP 8.3, MariaDB.
- Currency INR, COD enabled, plugin test mode ON.
- Pilot dealer Darbar Traders (BTD-0001) serving 452001 and 452002, plus a second pending dealer serving 400001.
- No live data was used, and the live site was not modified.

**Result (3 Dec 2026):** all **26 mandatory cases pass**.
- The automated suite `tests/e2e/run.sh` passes **173 checks** (HPOS on). Its predecessor scripts also passed with HPOS **off** (legacy order storage, which the live site uses).
- The PHP debug log stayed empty across all runs.
- Each case lists the automated checks that cover it (script and check ID).

| # | Mandatory test case | Covered by | Result |
|---|---|---|---|
| 1 | First-time visitor sees PIN popup | `e2e.py` T01; Playwright iPhone 13 screenshot (popup opens automatically) | Pass |
| 2 | Visitor can browse without selecting a PIN | `e2e.py` T02, T02b | Pass |
| 3 | Add to Cart is blocked until PIN verification | `e2e.py` T03 (Store API/blocks), T03b (classic `?add-to-cart`) | Pass |
| 4 | Valid PIN identifies the correct dealer | `e2e.py` T06; `e2e2.py` T14/T14d (order allocated to Darbar); `e2e.py` T10 (other PIN → other dealer) | Pass |
| 5 | Invalid PIN displays the correct message | `e2e.py` T04 (malformed), T05 ("Delivery is currently unavailable at this PIN code.") | Pass |
| 6 | Unsupported PIN blocks checkout | `e2e.py` T05b; `e2e2.py` T12 and `e2e3.py` C3 (address PIN ≠ verified PIN); `e2e8.py` M18 (suspended dealer's PIN) | Pass |
| 7 | Returning visitor retains their PIN | `e2e10.py` TC7 (new browser session with the same cookies) | Pass |
| 8 | Customer can change PIN | `e2e.py` T10–T10d (confirmation when the cart has another dealer's items; cart cleared only after confirm) | Pass |
| 9 | Dealer-specific stock is displayed correctly | `e2e10.py` TC9 (In Stock / Limited / Out of stock from dealer stock), TC9b (no quantities exposed), TC9c | Pass |
| 10 | Out-of-stock products cannot be purchased | `e2e10.py` TC10 (add blocked), TC10b (stock gone after add → checkout blocked); `e2e.py` T09 | Pass |
| 11 | Two dealers cannot be mixed in one cart | `e2e.py` T10/T10b/T10c (409 + exact message; mixed cart never formed) | Pass |
| 12 | Stock reservation prevents overselling | `e2e6.py` R1–R5 (6 shoppers, 1 unit, exactly 1 order); 12 parallel PHP processes racing for 3 units gave exactly 3 holds; `e2e2.py` T11–T11c | Pass |
| 13 | Expired reservations are released | `e2e2.py` T16 (cleanup returns stock; counters consistent) | Pass |
| 14 | Order is assigned to the correct dealer | `e2e2.py` T13–T14d (Store API), `e2e3.py` C4–C5 (classic), `e2e9.py` U1–U4 (admin-created orders) | Pass |
| 15 | Dealer cannot view another dealer's orders | `e2e4.py` D15 | Pass |
| 16 | Dealer cannot modify global settings | `e2e10.py` TC16 (even replaying an admin nonce), TC16b, TC16c (WooCommerce settings API); `e2e7.py` "dealer blocked from admin" | Pass |
| 17 | Dealer can update their inventory | `e2e8.py` M10 (bulk update), M11 (cannot go below reserved) | Pass |
| 18 | Dealer can upload an invoice | `e2e4.py` D5 (hidden before acceptance), D7 (fake PDF rejected), D9 (PDF accepted); D10 file not public (with `BTALI_DD_PRIVATE_DIR`) | Pass |
| 19 | Customer can download their invoice | `e2e4.py` D18 (order key) and D16/D17 (denied without the right key), D18b (dealer's own download) | Pass |
| 20 | Dealer can update dispatch and tracking | `e2e4.py` D8 (blocked before invoice), D11–D14 (tracking saved, stock committed, delivered) | Pass |
| 21 | Administrator can view all dealers and orders | `e2e7.py` (all 16 admin pages + 11 reports + exports render with no PHP notices); `e2e8.py` M1–M9 | Pass |
| 22 | Duplicate order processing is prevented | `e2e10.py` TC22 (allocation idempotent), TC22b (repeated `payment_complete` → one ledger row), TC22c; `e2e4.py` D19 (no-nonce replay refused) | Pass |
| 23 | Payment-pending test orders are not incorrectly marked paid | `e2e5.py` W3–W5 (signed webhook and manual payment on a TEST order → not paid, flagged); `e2e2.py` T14/T15 | Pass |
| 24 | Future webhook processing is idempotent | `e2e5.py` W1–W2 (bad signatures), W8–W9b (duplicate event ignored, one transaction), W13 (disabled provider → 404); `tests/route-transfer-mock.php` (transfer idempotency) | Pass |
| 25 | The system works with WooCommerce HPOS | Full suite with HPOS **on**; repeated with HPOS **off** (legacy storage), including the allocation and order-list screens | Pass |
| 26 | The system remains functional on mobile devices | `tests/e2e/shots.js` on iPhone 13 emulation: popup, verification, dealer login, overview, orders, order detail, inventory, nav drawer; no JS errors and no horizontal overflow on five portal pages | Pass (emulated; see below) |

## Additional automated coverage

- **Payments.** Amount mismatch is flagged and not paid (W7). A currency mismatch was found and confirmed during testing, before staging was set to INR. Manual payments need an admin (W10), a UTR (W11) and verification (W12/W12b). The webhook endpoint returns 404 while Razorpay is disabled.
- **Admin forms.** PIN conflict and invalid reporting, CSV import, stock adjustments with audit, status override needing a reason, settings secrets (never echoed, blank keeps, clear works, masked in the audit), and partial requests leaving other settings untouched. Admin forms refuse requests without a nonce.
- **Dealer portal.** Wrong password, login, CSRF refusal, profile update, support ticket with admin reply, CSV export, and suspended dealer locked out.
- **Dealer application form.** Honeypot, GSTIN validation, pending status, admin notification, and rate limit (`e2e11.py`).
- **PIN verification rate limit** (T17).

## Still to verify manually before go-live (cannot be automated here)

- [ ] On the staging copy of the **live** site: checkout through the actual *Submit Request* page (Essential Addons widget), with *Checkout Field Editor* settings and LiteSpeed Cache active.
- [ ] A physical Android phone and iPhone (Chrome and Safari): popup, keyboard, dealer upload from the phone camera roll (PDF), and date pickers.
- [ ] Email deliverability from the live mail setup (SPF/DKIM). Staging logged emails instead of sending them.
- [ ] WP-Cron or real cron on the host: confirm *Overview → System* shows upcoming runs.
- [ ] Razorpay test-mode end to end, once credentials exist (`razorpay-route-integration.md` §6).

## Pilot sign-off (Darbar Traders, test orders only)

- [ ] Dealer created, PINs assigned, products mapped, opening stock entered.
- [ ] Dealer can sign in on their phone.
- [ ] 3–5 test orders across both PINs, including a variable product.
- [ ] Each test order is accepted, invoiced (dealer's own GSTIN), dispatched with tracking, and marked delivered.
- [ ] Customer sees status, tracking and invoice on *My Account → Orders*.
- [ ] Stock and reports match after the pilot. `wp btali-dd verify_reservations` shows no drift.
- [ ] Test orders cancelled or kept as TEST. Test mode stays ON until go-live approval.
