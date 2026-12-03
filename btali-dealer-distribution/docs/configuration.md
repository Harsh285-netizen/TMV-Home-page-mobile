# Configuration

Everything is under **WP Admin → Dealer Distribution**. Administrators and Shop Managers can use it (capability `btali_manage_distribution`). Dealers never see these screens.

## Admin screens

| Screen | Purpose |
|---|---|
| Overview | Order counts by fulfilment status, latest orders, system status (versions, HPOS, scheduled jobs, portal and webhook URLs), "Run cleanup now" |
| Dealers | List, search, filter by status, export CSV; add or edit a dealer (business and GST details, status, PIN codes, linked login, Razorpay linked account) |
| PIN Codes | Assign PINs, CSV import (`pincode,dealer_code,priority`), "Check a PIN code", list and remove |
| Products | Choose which products each dealer may sell; coverage table |
| Inventory | Per-dealer stock with set/add/remove, low-stock threshold, enable/disable, history |
| Orders | All allocated orders with filters (dealer, fulfilment status, payment, test, dates) and CSV export; the order detail page has status override (reason required), reassignment, manual payment, invoices and tracking |
| Allocation | Orders needing attention, orders awaiting acceptance (SLA highlighted), and WooCommerce orders without a dealer (e.g. created in wp-admin), with a suggested dealer |
| Invoices | Missing invoices (overdue flag) and uploaded invoices |
| Dispatch | Delayed and in-transit orders |
| Payments | Provider status, unpaid real orders, payment transaction log |
| Settlements | Reconciliation per order: paid, dealer share, transfer status; retry and reverse (only with Razorpay Route enabled) |
| Reports | Dealer-wise sales, product-wise sales, PIN-code-wise orders, dealer inventory, low-stock, out-of-stock, fulfilment performance, dispatch delays, cancellations, invoice completion, dealer payments, each with a date range, dealer filter, optional test orders, and CSV export |
| Notifications | Sent and failed notifications with resend |
| Support | Dealer support requests, with replies |
| Settings | See below |
| Audit Log | Every dealer, admin and system action, with CSV export |

The WooCommerce order list gets a **Dealer / fulfilment** column, and the order edit screen gets a side box linking to the fulfilment page. Both work with HPOS on or off.

## Settings reference

### General
| Setting | Default | Notes |
|---|---|---|
| PIN code popup for first-time visitors | On | Visitors can dismiss it and browse. Add-to-cart and checkout still require a verified PIN. |
| Delivery PIN bar at the top of the site | On | Turn off if you place `[btali_pincode]` in the theme header instead. |
| Remember PIN for (days) | 30 | Lifetime of the server-side PIN session cookie. |
| Territory priority | Off | Off: a PIN can belong to only one active dealer, and overlapping activations are refused. On: several dealers may share a PIN and the lowest priority number serves it. |
| Show exact quantities to customers | Off | Customers see only *In Stock / Limited Availability / Currently Unavailable*. |
| Default low-stock threshold | 5 | Used for new inventory rows. Also decides when "Limited Availability" shows. |
| Dealers can add products to their catalogue | On | Dealers can add only products the admin has made mappable. |

### Orders & SLAs
| Setting | Default | Notes |
|---|---|---|
| Test mode | **On** | New orders are flagged TEST: never marked paid, no transfers, excluded from reports by default. Keep it on for the pilot. |
| Cart reservation (minutes) | 10 | Stock is held while the shopper is at checkout. Expired holds are released every 5 minutes. |
| Unpaid order hold (hours) | 72 | How long stock stays held for a pending or unpaid order. Late payments re-check stock. |
| Acceptance SLA (hours) | 24 | Reminder to the dealer, then admin escalation. |
| Invoice upload SLA (days) | 2 | |
| Dispatch SLA (days after acceptance) | 3 | Late orders show as *Delayed*. |
| Require GST invoice before dispatch | On | |
| Dealers can mark orders delivered | On | |
| Complete the WooCommerce order on delivery | On | Only for verified **paid** orders, so COD stays open until payment is recorded. |
| Maximum invoice PDF size (MB) | 5 | PDF only. Content is checked; the file extension alone is not trusted. |
| Dealers can replace invoices freely | Off | Off: the admin allows a replacement per order. Every version is kept. |

### Notifications
- Admin notification email: empty means the site admin email.
- Each event can be switched on or off: dealer, customer and admin events. Emails are queued through Action Scheduler and logged under *Notifications*.

### Payments
| Setting | Default | Notes |
|---|---|---|
| Payment provider | Manual / offline | Orders are paid only when a gateway verifies payment, or when an admin records a verified bank/UPI reference (UTR). |
| Razorpay enabled | Off | Leave off until the Razorpay business account and Route are approved. |
| Razorpay mode | Test | Switching to Live needs an explicit confirmation tick. |
| Key ID, Key secret, Webhook secret | empty | **Write-only**: never shown again after saving. Leave blank to keep the stored value, or tick *Clear*. Better: define them in `wp-config.php` (below). |
| Create Route transfers | Off | Only possible with Razorpay enabled and selected. Never runs for test orders. |
| Dealer share (%), Fixed deduction (₹), Include shipping, Include tax | 100, 0, on, on | Transfer amount = (total − refunds [− shipping] [− tax]) × share − deduction. These are commercial terms for you to decide. |
| Create transfers on hold, Hold for (working days) | Off, 2 | |

### Advanced
- *Delete all plugin data on uninstall*: **off**. When on, deleting the plugin drops its tables, options and private invoice files.

## wp-config.php constants

```php
define( 'BTALI_DD_PRIVATE_DIR', '/home/USER/btali-private/' );   // invoice storage outside the web root
define( 'BTALI_RAZORPAY_KEY_ID', 'rzp_test_xxx' );                 // override the stored values; never put these in theme or JS files
define( 'BTALI_RAZORPAY_KEY_SECRET', '...' );
define( 'BTALI_RAZORPAY_WEBHOOK_SECRET', '...' );
```
When a constant is defined, the setting shows "Defined in wp-config.php" and cannot be changed from the admin.

## Shortcodes

| Shortcode | Output |
|---|---|
| `[btali_pincode]` | Compact "Deliver to 452001 · Change" control, e.g. for the header |
| `[btali_product_availability id="123"]` | Availability badge for a product, e.g. in Elementor templates |
| `[btali_dealer_application]` | Public dealer application form. Creates *pending* dealers; honeypot and rate-limited. |

## Fulfilment statuses

New → Awaiting Dealer Acceptance → Accepted → Processing → Invoice Uploaded → Ready for Dispatch → Dispatched → Delivered, plus Cancelled, Stock Issue and Admin Intervention Required.
These are stored separately from the WooCommerce order status. Only the transitions listed in `Btali_DD_Order_Manager::dealer_actions()` are open to dealers; admins can override any status, with a mandatory reason.

## Developer hooks

Filters:
- `btali_dd_payment_providers`: register a provider implementing `Btali_DD_Payment_Provider`.
- `btali_dd_notification_channels`, `btali_dd_notification_channels_for`: add channels such as WhatsApp. A channel is a callable that receives the notification row and returns `true|WP_Error`.
- `btali_dd_unverified_gateways`: gateways whose `payment_complete()` is not proof of payment (default `cod`, `cheque`, `bacs`).
- `btali_dd_is_test_order`, `btali_dd_route_transfer_amount`, `btali_dd_razorpay_payment_id`.
- `btali_dd_pincode_rate_limit` (default 60 verifications per IP per minute).
- `btali_dd_client_ip`: see below.

Actions: `btali_dd_loaded`, `btali_dd_order_allocated`, `btali_dd_fulfilment_status_changed`, `btali_dd_invoice_uploaded`, `btali_dd_tracking_updated`, `btali_dd_low_stock`, `btali_dd_payment_status_changed`, `btali_dd_payment_failed`, `btali_dd_transfer_failed`, `btali_dd_dealer_registered`, `btali_dd_dealer_status_changed`.

### Client IP behind a proxy
Rate limits use `REMOTE_ADDR`, so request headers can't be used to fake an IP. If the site sits behind Cloudflare without IP restoration, every visitor appears to share the proxy's IP. In that case, trust the proxy header **only** for proxy addresses:

```php
add_filter( 'btali_dd_client_ip', function ( $ip ) {
	// Example for Cloudflare: verify $ip is in Cloudflare's published ranges before trusting the header.
	return ( btali_is_cloudflare_ip( $ip ) && ! empty( $_SERVER['HTTP_CF_CONNECTING_IP'] ) ) ? $_SERVER['HTTP_CF_CONNECTING_IP'] : $ip;
} );
```

## WP-CLI

```
wp btali-dd status
wp btali-dd create_dealer --name=<name> --email=<email> [--gstin=] [--mobile=] [--city=] [--state=] [--pincodes=] [--login=] [--activate]
wp btali-dd assign_pincodes <dealer_code> <pins>
wp btali-dd set_stock <dealer_code> <product_id|sku> <qty>
wp btali-dd seed_pilot --email=<email> --pincodes=<list> [--gstin=] [--stock=] [--activate]   # test mode only
wp btali-dd cleanup                          # release expired reservations now
wp btali-dd verify_reservations [--fix]      # compare reserved counters with active holds
```
