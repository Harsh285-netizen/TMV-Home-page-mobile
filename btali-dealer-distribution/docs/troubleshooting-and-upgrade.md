# Troubleshooting and upgrades

## Quick diagnostics

- **Dealer Distribution → Overview → System** shows the plugin and DB versions, HPOS state, test mode, and the next run of each scheduled job.
- **Audit Log** records every dealer, admin and system action (stock changes, status changes, invoice uploads and downloads, webhooks, settings changes with secrets masked).
- **Notifications** lists every email with status and error, and lets you resend.
- WP-CLI: `wp btali-dd status` and `wp btali-dd verify_reservations`.
- Payment and webhook events are in **Payments → transaction log**.

## Common problems

| Symptom | Likely cause | Fix |
|---|---|---|
| `/dealer-login/` or `/dealer-dashboard/` shows 404 | Rewrite rules not flushed, or "Plain" permalinks | *Settings → Permalinks → Save*. With plain permalinks the portal falls back to `?btali_portal=login`. |
| PIN popup never appears | Popup turned off; the visitor dismissed it this session; or a page-cache/minify plugin dropped `frontend.js` | Check *Settings → General*. In LiteSpeed, exclude `btali-dealer-distribution/assets/js/frontend.js` from JS combine if needed, and purge the cache. |
| Every PIN says "Delivery is currently unavailable" | No **active** dealer serves it, or the dealer is suspended or inactive | *PIN Codes → Check a PIN code*. Activate the dealer. |
| "Too many attempts. Please wait a minute" for many customers at once | All visitors appear to share one IP (proxy or CDN) | See `configuration.md → Client IP behind a proxy`. The limit is 60/min per IP, filterable. |
| Checkout error "Your delivery PIN code (…) does not match the verified PIN code" | Address postcode differs from the verified PIN | Expected. The customer changes the PIN from the header or corrects the address. If the postcode field is missing, re-enable it in *Checkout Field Editor*. |
| "Some items in your cart are no longer available" at checkout | Another shopper reserved the last units, or the dealer lowered stock | Expected. Stock is re-checked atomically at checkout. |
| Reserved stock never goes down | WP-Cron is not running, so cleanup jobs don't fire | Set up a real cron (installation guide §2), or use *Overview → Run cleanup now*. `wp btali-dd verify_reservations --fix` repairs any counter drift and logs it. |
| Emails not received | Mail transport, or the event is disabled | *Notifications* shows `failed` with the error. Check *Settings → Notifications*. Install an SMTP plugin. |
| Dealer sees "Upload the GST invoice for this order first" | *Require GST invoice before dispatch* is on | Upload the PDF first, or switch the setting off. |
| Invoice upload rejected | Not a real PDF, larger than the limit, or replacement not allowed | Upload a PDF under the size limit. Admins can allow a replacement per order. |
| Admin notice "files in the private invoice directory can be opened directly" | The server ignores `.htaccess` (nginx) | Add a deny rule, or define `BTALI_DD_PRIVATE_DIR` outside the web root (installation guide §4). |
| Dealer redirected away from wp-admin | By design | Dealers use `/dealer-dashboard/`. |
| Order shows under *Allocation → WooCommerce orders without a dealer* | Created in wp-admin, by another plugin (e.g. chat-to-order), or before activation | Allocate it from that screen. The suggested dealer is the one serving the shipping PIN. |
| Order flagged *Admin Intervention Required* after a payment | Amount or currency mismatch, or a verified payment arrived for a TEST order | Review the order and refund if needed. Test orders are never marked paid. |
| Webhook returns 401 | Wrong webhook secret | Re-enter the secret (write-only). Each event is processed once (`event_key`). |
| Webhook returns 404 | Razorpay provider not enabled | Expected until Razorpay is configured and approved. |

## Debug logging (staging)

```php
define( 'WP_DEBUG', true );
define( 'WP_DEBUG_LOG', true );
define( 'WP_DEBUG_DISPLAY', false );
```
Store API failures are also written to *WooCommerce → Status → Logs* (source `store-api`).

## Upgrading the plugin

1. Back up files and database.
2. Upgrade on **staging** first. Run the checks in `testing-checklist.md` (at least `tests/e2e/run.sh`).
3. On live: upload the new ZIP. WordPress offers to *Replace current with uploaded*.
4. The schema upgrades itself. On the first request after the update, `Btali_DD_Migration::maybe_migrate()` compares `btali_dd_db_version` with the plugin's DB version and runs `dbDelta` (which only adds tables and columns, never drops them) plus any not-yet-applied data migrations. A transient lock prevents parallel runs. Completed migrations are listed in the `btali_dd_migrations_done` option.
5. Check *Overview → System* shows the new DB version.

Plugin developers adding a schema change should:
- bump `BTALI_DD_DB_VERSION`;
- update `Btali_DD_Database::schema()`;
- add any data step to `Btali_DD_Migration::data_migrations()` with a unique id. Each step must be safe to run on a partially upgraded site.

## Deactivate, uninstall, restore

- **Deactivate**: scheduled jobs stop. Data, roles and files stay. WooCommerce orders and checkout keep working without dealer rules.
- **Delete** (uninstall): removes roles, capabilities and scheduled jobs. Tables, settings and invoice files are deleted **only** if *Advanced → Delete all plugin data on uninstall* was ticked.
- **Restore**: restore the database backup. The plugin keeps no state outside its own tables, its `btali_dd_*` options and the private folder.
