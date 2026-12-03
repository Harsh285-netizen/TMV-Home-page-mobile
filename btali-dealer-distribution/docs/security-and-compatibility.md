# Security and compatibility

## Security controls

### Access control
- Three audiences with separate capabilities:
  - **Administrator / Shop Manager** has `btali_manage_distribution`.
  - **Dealer** has the role `btali_dealer` and cap `btali_dealer_portal`.
  - **Customer** has no capability.
- Every dealer query is scoped to the dealer linked to the signed-in user. An order, invoice, ticket or inventory row is loaded **and** checked against that dealer ID. Guessing another order ID returns "Order not found" (tested: case 15).
- Dealers are redirected out of `wp-admin`. They cannot reach plugin admin pages, admin-post handlers, or WooCommerce settings and REST endpoints (tested: case 16). Suspended or inactive dealers are signed out of the portal on their next request.
- Dealers cannot change their GSTIN, PAN, PIN codes or status. Only contact details are editable.

### Request integrity
- Every state change is a POST with a WordPress nonce bound to the user and the action:
  - dealer portal: `btali_dealer_{action}`;
  - admin: `btali_dd_admin_{do}`;
  - exports and invoice downloads by logged-in users: their own nonces.
- The redirect target after an admin action is checked with `wp_validate_redirect`.
- Storefront REST writes (`/btali/v1/pincode`) need the `X-Btali-Nonce` header **and** a same-site `Origin`/`Referer`. The guest nonce is shared by all logged-out visitors (WordPress behaviour), so the origin check is the real cross-site guard; the action itself only stores the visitor's own PIN.
- State changes use Post/Redirect/Get, so a refresh never repeats an action.
- Fulfilment transitions are guarded by an allowed-from list. The status update is conditional on the expected current status, so two dealers or tabs cannot both apply a change.

### Stock integrity
- Reservations use one database transaction per line:
  - `INSERT IGNORE` on a unique reservation key, then `SELECT … FOR UPDATE`;
  - a conditional `UPDATE … SET reserved_stock = reserved_stock + n WHERE physical_stock - reserved_stock >= n`;
  - so oversell is impossible even with parallel checkouts (tested with 12 parallel processes racing for 3 units).
- `wp btali-dd verify_reservations` detects and repairs counter drift; repairs are audited.

### Payments
- No payment credential is ever sent to the browser.
- Secrets are write-only in the admin (never rendered back), masked in the audit log, and can be supplied through `wp-config.php` constants instead of the database.
- An order is **paid** only on:
  1. a gateway's verified `payment_complete()` for an electronic gateway; COD, cheque and BACS are excluded; or
  2. a Razorpay webhook with a valid HMAC-SHA256 signature **and** matching amount and currency; or
  3. an administrator recording a bank/UPI reference after ticking "I have verified this payment".
- **Test orders are never marked paid by any path.** A verified payment on a test order is recorded in the ledger and the order is flagged *Admin Intervention Required*.
- Webhooks are idempotent: each event ID is stored once, and a duplicate returns `{"status":"duplicate"}`. A failed handler releases the event so the provider's retry is processed.
- One ledger row per payment: a manual or webhook payment that then calls `payment_complete()` does not add a second row.
- Route transfers are idempotent per order and dealer. A worker must claim the row before calling the API, and a transfer is never created twice. Transfers are only ever created for verified, paid, non-test orders.

### Files
- Invoices must be real PDFs: the `%PDF-` signature, the `finfo` MIME type and a size limit are all checked, not just the extension. They are stored under random names in a private folder with deny rules for Apache, LiteSpeed and IIS, or outside the web root via `BTALI_DD_PRIVATE_DIR`.
- Downloads stream through `admin-post.php` after a permission check:
  - admin;
  - the owning dealer;
  - the customer of the order (logged in, or holding the order key).
- Each download is audited, and the path is resolved with `realpath` and confined to the private folder.
- The admin shows an error if the private folder can be opened over HTTP. It checks by writing a probe file and requesting it.

### Privacy and abuse
- The PIN session cookie holds only a random token. The server stores its SHA-256 hash, and the cookie is `HttpOnly` and `SameSite=Lax` (`Secure` on HTTPS). A second, display-only cookie holds just the 6-digit PIN so the header can paint before the REST call.
- Customers never see dealer stock quantities, unless the admin enables it.
- Dealers see only the customer details needed for delivery on their own orders. PAN is masked in the profile.
- Rate limits:
  - PIN verification: 60 per IP per minute;
  - dealer login: 5 failed attempts per username + IP lock that pair for 15 minutes;
  - dealer applications: 3 per IP per hour, plus a honeypot field.
- Output is escaped with `esc_html`, `esc_attr`, `esc_url` and `wp_kses`. All SQL is prepared; the only non-prepared lists are integer-cast.

### Data protection
- The plugin never edits WordPress or WooCommerce core files or the theme.
- It creates its own tables and never deletes WooCommerce orders or products.
- Uninstall keeps all data unless explicitly told otherwise.

## Compatibility

| Area | Status |
|---|---|
| WooCommerce HPOS (custom order tables) | Declared compatible. All tests pass with HPOS **on and off**, including compatibility-mode sync. **The live site currently runs with HPOS off.** |
| Cart & Checkout blocks (Store API) | Declared compatible. Add-to-cart, cart item validation and checkout are enforced through Store API hooks (tested). |
| Classic / shortcode checkout | Supported (tested). The live checkout page "Submit Request" is an Elementor/Essential Addons checkout widget on top of the classic checkout, which uses these hooks. |
| Variable products | Stock is tracked per variation. |
| LiteSpeed Cache | Pages stay cacheable: per-visitor state comes from no-store REST calls. The portal, cart, checkout and downloads send `litespeed_control_set_nocache` and `nocache_headers()`. |
| Elementor / theme "Manufacturer" | No template overrides. The popup and the PIN bar are printed in `wp_footer`, and the bar is moved to the top of `<body>` by script. Use `[btali_pincode]` and `[btali_product_availability]` in Elementor templates where needed. |
| Multisite | Not tested. |
| PHP | 7.4 – 8.3 (lint clean on 8.3; staging run on 8.3; live is 8.2). |

### Live site plugin review

Taken from a read-only inspection of the live site (WordPress 7.1.5, PHP 8.2, WooCommerce 11.3.0, 35 active plugins). Nothing was changed on the live site.

| Plugin | Interaction | Action |
|---|---|---|
| Checkout Field Editor for WooCommerce | Can remove or rename postcode fields | Keep `billing_postcode` (and `shipping_postcode`) enabled and required. Verify on staging. |
| Essential Addons for Elementor (Woo Checkout widget) | Renders the classic checkout | Run a staging checkout through this exact page. |
| OneClick Chat to Order | Orders by WhatsApp bypass the cart, so no PIN check or allocation | Such orders, if converted to WooCommerce orders, appear under *Allocation → without a dealer*. Decide whether to keep the button on dealer-served products. |
| LiteSpeed Cache | See above | Purge the cache after activation. |
| Agile Store Locator | Independent | Optional: list active dealers as stores. |
| Google for WooCommerce, Site Kit | Product feed stock is global WooCommerce stock, not dealer stock | Keep WooCommerce stock settings as they are. Dealer stock is separate by design. |
| All-in-One WP Migration | Backups | Use it for the pre-deployment backup. |
| WooCommerce Legacy REST API | No interaction | – |

## Known limitations

- WooCommerce's own product stock is not changed by dealer inventory. Dealer stock lives in the plugin tables, and customer-facing availability comes from the dealer serving the verified PIN.
- One dealer per order. A cart is limited to one dealer, as the specification requires.
- The pincode → dealer lookup does not geolocate. Customers enter their PIN.
- WhatsApp notifications are a registered extension point (`btali_dd_notification_channels`). No WhatsApp provider is bundled.
