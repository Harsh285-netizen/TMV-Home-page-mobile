# Installation guide

Btali Dealer Distribution Manager 1.0.0. It requires WordPress 6.4+, PHP 7.4+ and WooCommerce 8.2+.
It was tested with WordPress 7.1.5, WooCommerce 11.3.1 and PHP 8.3, the same major versions the live site runs; the live site uses PHP 8.2.

> **Live site rule.** Do not install on https://btaliinternational.com until you have (1) a full backup, (2) completed the pilot on a staging copy, and (3) given explicit written approval for deployment. Every step below is written for **staging first**.

---

## 1. Prepare a staging copy

1. Back up the live site: files and database. All-in-One WP Migration is already installed on the live site, and your host's snapshot works too.
2. Create a staging copy (Hostinger: *Websites → Staging*, or restore the backup to a subdomain such as `staging.btaliinternational.com`).
3. On staging:
   - Block search engines: *Settings → Reading → Discourage search engines*.
   - Stop real customer emails. Use an SMTP plugin in "log only" mode, or a mail-catcher.
   - Make sure no real payment gateway is in live mode.

## 2. Check the site before you install

| Check | Why |
|---|---|
| *Settings → Permalinks* is not "Plain" | `/dealer-login/` and `/dealer-dashboard/` are pretty URLs. Query-string URLs are a fallback. |
| Checkout collects a **postcode** (billing, and shipping if used) | The postcode is compared with the verified PIN at checkout. *Checkout Field Editor* is active on the live site, so confirm `billing_postcode` (and `shipping_postcode`) are **enabled and required**. |
| WooCommerce currency is INR | Payment verification compares amount **and** currency. |
| WP-Cron runs, or a real cron calls `wp-cron.php` | Reservation cleanup (5 min), SLA reminders (hourly) and emails use Action Scheduler. On Hostinger, add a cron job: `wget -q -O - https://SITE/wp-cron.php?doing_wp_cron >/dev/null 2>&1` every 5 minutes, and set `define('DISABLE_WP_CRON', true);`. |
| PHP `memory_limit` ≥ 128M for WordPress | The live site reports `WP_MEMORY_LIMIT` 40M (PHP allows 1024M). Set `define('WP_MEMORY_LIMIT','256M');` in `wp-config.php`. |

## 3. Install

1. *Plugins → Add New → Upload Plugin* and choose `btali-dealer-distribution-1.0.0.zip`. Or upload the `btali-dealer-distribution` folder to `wp-content/plugins/`.
2. Activate. Activation:
   - creates 15 tables `{prefix}btali_*`. It only creates tables and never changes WooCommerce or WordPress core tables;
   - adds the role **Btali Dealer** (`btali_dealer`) and the capability `btali_manage_distribution` (given to administrators and shop managers);
   - creates `wp-content/uploads/btali-private/` with deny rules;
   - schedules Action Scheduler jobs and flushes rewrite rules once;
   - turns **Test mode ON** by default.
3. Open **Dealer Distribution → Overview** and check the *System* box: versions, HPOS state, the next scheduled jobs and the portal URLs.

## 4. Protect invoice files (important)

Dealer invoices are stored privately and served only through a permission-checked download link.
- **Apache / LiteSpeed** (Hostinger): the `.htaccess` deny rule written on activation protects the folder. The admin shows an error notice if the folder can still be reached over HTTP.
- **Nginx**, or for extra safety anywhere: keep the files outside the web root by adding this to `wp-config.php`:

  ```php
  define( 'BTALI_DD_PRIVATE_DIR', '/home/USER/btali-private/' ); // outside public_html
  ```
  Move any existing `uploads/btali-private/` contents there.

## 5. Caching (LiteSpeed Cache)

No LiteSpeed configuration is required. Pages stay cacheable because the PIN state is loaded per visitor from `/wp-json/btali/v1/…`, and that route sends `no-store`. The dealer portal, cart, checkout and invoice downloads send no-cache headers.
If you enable *ESI* or *Guest Mode*, make sure these are excluded from the cache:
- `/dealer-dashboard/`
- `/dealer-login/`
- `/wp-json/btali/`

If the site is behind Cloudflare or another proxy, see `configuration.md → Client IP behind a proxy`.

## 6. Pilot setup: Darbar Traders (staging, test orders only)

Using the admin screens:
1. **Dealers → Add dealer**: business name *Darbar Traders*, GSTIN, email, mobile, address, and the approved PIN codes (one per line or comma-separated). Status *Pending verification*.
2. **Users**: create a user for the dealer (or enter an existing username in *Link login*). The user gets the Btali Dealer role.
3. **Products**: map the products Darbar Traders will sell.
4. **Inventory**: enter opening stock for each mapped product.
5. Set the dealer to **Active**. Activation is refused if another active dealer already serves any of its PINs, unless *Territory priority* is on.

Using WP-CLI (equivalent):
```bash
wp btali-dd seed_pilot --email=darbar@example.com --gstin=23XXXXX0000X1Z5 --pincodes="452001,452002" --stock=10 --activate
wp user create darbar darbar@example.com --role=subscriber
wp eval 'Btali_DD_Dealer_Manager::link_user( 1, "darbar" );'
wp btali-dd status
```
`seed_pilot` refuses to run while Test mode is off, and it is safe to repeat.

Then run the journey on staging: verify a PIN, add to cart, place a COD order, have the dealer accept it, upload the invoice PDF, dispatch and deliver it, and download the invoice as the customer. `docs/testing-checklist.md` lists every check.

## 7. Dealer access

- Dealers sign in at **/dealer-login/** and work at **/dealer-dashboard/**. They are kept out of `wp-admin`.
- Optional: add a "Become a dealer" page containing `[btali_dealer_application]`. Applications create *pending* dealers and notify the admin.

## 8. Going live (only after approval)

1. Take a fresh backup of the live site.
2. Install and activate on live. Test mode stays **ON**.
3. Create the real dealers, PIN codes and stock. Do **not** copy staging orders.
4. Place one internal test order on live, then cancel it from *Dealer Distribution → Orders*.
5. Switch **Test mode OFF** under *Settings → Orders & SLAs* when you are ready to accept real orders.
6. Payment integration stays on *Manual / offline* until Razorpay is approved; see `razorpay-route-integration.md`.

To roll back, deactivate the plugin. WooCommerce orders are unaffected, and plugin data stays in its own tables until you choose to delete it (see `troubleshooting-and-upgrade.md`).
