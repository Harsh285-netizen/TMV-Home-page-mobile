# Razorpay Checkout and Razorpay Route: integration guide

**Current state:** Razorpay is **not connected** and is **disabled**. The plugin runs on the *Manual / offline* provider. No API keys are stored, the webhook endpoint answers 404, and no transfers are created. Nothing in the order flow depends on Razorpay.

Enable it only after:
1. the Razorpay business account and **Route** are approved;
2. each dealer's linked account has completed KYC;
3. the commercial terms (dealer share, deductions, settlement hold) are agreed in writing;
4. testing has been completed in Razorpay **Test mode** on staging;
5. explicit approval has been given to go live.

---

## 1. How it fits together

```
Customer ──pays──▶ Razorpay Checkout (gateway plugin) ──verified──▶ WooCommerce payment_complete()
                                                                    │
            Razorpay ──signed webhook──▶ /wp-json/btali/v1/webhooks/razorpay
                                                                    ▼
                                         Btali_DD_Payment_Manager::mark_paid()
                                           • commits dealer stock
                                           • queues btali_dd_create_transfers (Action Scheduler)
                                                                    ▼
                                         Btali_DD_Razorpay_Route::create_transfers()
                                           POST /v1/payments/{pay_id}/transfers → dealer linked account
```

- **Collecting payment** is the job of a Razorpay checkout gateway, normally the official *Razorpay for WooCommerce* plugin. It verifies the payment signature and calls `payment_complete()` with the `pay_…` ID as the transaction ID.
- **This plugin** marks the allocation paid, commits stock, records the transaction once, creates the Route transfer to the dealer, and tracks transfer status, reversals and refunds for reconciliation.
- The provider is an implementation of `Btali_DD_Payment_Provider` (`includes/payments/`). Another provider can be registered with the `btali_dd_payment_providers` filter without touching the rest of the plugin.

## 2. Razorpay dashboard preparation

1. Activate Route: *Dashboard → Route*.
2. Create a **linked account** for each dealer (*Route → Accounts*). Business type, GSTIN/PAN and settlement bank account belong to the **dealer**; the dealer issues GST invoices under their own GSTIN. Note each account ID (`acc_…`).
3. Generate **Test mode** API keys (*Settings → API Keys*).
4. Create a webhook (*Settings → Webhooks*):
   - URL: `https://<site>/wp-json/btali/v1/webhooks/razorpay`
   - Secret: a long random string
   - Events: `payment.captured`, `order.paid`, `payment.failed`, `transfer.processed`, `transfer.failed`, `transfer.reversed`, `refund.processed`

## 3. WordPress configuration (staging, test mode)

1. Install and configure the Razorpay checkout gateway plugin with the same **test** keys.
2. Add the keys to `wp-config.php`. Never put them in theme files or JavaScript.
   ```php
   define( 'BTALI_RAZORPAY_KEY_ID', 'rzp_test_xxxxxxxx' );
   define( 'BTALI_RAZORPAY_KEY_SECRET', 'xxxxxxxx' );
   define( 'BTALI_RAZORPAY_WEBHOOK_SECRET', 'xxxxxxxx' );
   ```
   Alternatively, enter them in *Settings → Payments*. They are write-only there and never displayed again.
3. *Dealer Distribution → Settings → Payments*:
   - Payment provider: **Razorpay (Checkout + Route)**
   - Razorpay enabled: on. Mode: **Test**.
   - Create Route transfers: leave **off** until steps 4–5 pass.
4. *Dealers → edit*: enter each dealer's **Razorpay linked account ID** (`acc_…`).
5. Test mode in the plugin decides whether orders are TEST orders. TEST orders are **never** marked paid and **never** transferred. To test Route end to end, use Razorpay *Test mode* keys with plugin test mode **off** on staging only.

## 4. Transfer amount

```
base   = order total − refunds
         − shipping (if "Include shipping" is off)
         − tax      (if "Include tax" is off)
amount = base × dealer share % − fixed deduction       (in paise, rounded down, never negative)
```
Use the `btali_dd_route_transfer_amount` filter for per-product or per-dealer commission rules. Settings *Create transfers on hold* and *Hold for (working days)* set Razorpay's `on_hold` and `on_hold_until`.

## 5. Safety properties (implemented and tested)

| Property | How |
|---|---|
| No fake success | Paid only via gateway `payment_complete()` (COD, cheque and BACS excluded), a signed webhook with matching amount **and** currency, or an admin-verified UTR |
| Test orders never paid or transferred | Enforced in `mark_paid()`, in the webhook handler before `payment_complete()`, and in `create_transfers()` |
| Webhook authenticity | HMAC-SHA256 of the raw body with the webhook secret, compared in constant time; 401 otherwise |
| Webhook idempotency | Event ID stored with a unique key; duplicates return `{"status":"duplicate"}`; a failed handler releases the event for Razorpay's retry |
| One ledger row per payment | `has_captured_payment()` check before recording |
| Transfer idempotency | One row per order and dealer (`idempotency_key`). A worker must claim the row (`pending/failed → processing`) before calling the API, so a created transfer is never repeated |
| Failure handling | Failed API call → row `failed` with the error, admin notification, *Settlements → Retry* |
| Reversals and refunds | *Settlements → Reverse* (partial or full) calls `/transfers/{id}/reversals`; `refund.processed` webhooks are recorded, and full refunds mark the allocation refunded |

Staging verification with Razorpay HTTP calls intercepted (`tests/route-transfer-mock.php`, no network access):
- the transfer amount matched the formula (90% share − ₹50 on ₹8,000 = ₹7,150, i.e. 715000 paise);
- a failed API response was recorded, and the retry created the transfer;
- a third call made **no** API request;
- a TEST order was refused before any API call;
- requests used Basic auth with the configured key.

Webhook signature, idempotency, amount/currency mismatch and test-order handling were tested over HTTP (`tests/e2e/e2e5.py`).

**Not yet verified, because Razorpay is not connected:**
- live API responses from Razorpay test mode;
- that the gateway plugin stores the `pay_…` ID as the transaction ID and sends `woocommerce_order_id` in payment notes. The plugin also matches on the `_razorpay_order_id` meta.

Verify both on staging with test keys before enabling Route.

## 6. Go-live checklist

- [ ] Route approved; every dealer's linked account is active with KYC complete.
- [ ] Commercial terms configured (share, deduction, tax/shipping, hold).
- [ ] Staging, Razorpay test mode: a successful payment marks the order paid, commits stock, and creates one transfer per order.
- [ ] Staging: a failed payment leaves the order unpaid and notifies admin and dealer.
- [ ] Staging: the same webhook delivered twice is processed once.
- [ ] Staging: a refund is recorded, and the transfer is reversed from *Settlements*.
- [ ] Backup of live taken; written approval received.
- [ ] Live: switch keys and webhook to **live** (*Razorpay mode → Live* requires the confirmation tick). Turn plugin test mode off. Enable *Create Route transfers* last.
- [ ] Monitor *Settlements* and *Payments → transaction log* daily during the first weeks.
