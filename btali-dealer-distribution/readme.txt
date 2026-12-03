=== Btali Dealer Distribution Manager ===
Contributors: btali
Tags: woocommerce, dealers, pincode, inventory, distribution
Requires at least: 6.4
Tested up to: 7.1
Requires PHP: 7.4
Requires Plugins: woocommerce
WC requires at least: 8.2
WC tested up to: 11.3
Stable tag: 1.0.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

PIN-code based dealer distribution for WooCommerce: dealer-wise stock, single-dealer carts, order allocation, dealer portal, GST invoice upload, dispatch tracking and payment-provider abstraction.

== Description ==

Customers verify their delivery PIN code. The plugin finds the active dealer serving that PIN, shows availability from that dealer's stock (labels only), and keeps every cart to one dealer. Stock is reserved atomically during checkout, so it cannot be oversold.

Each order is allocated to its dealer. The dealer works it in a mobile-friendly portal at /dealer-dashboard/:
* accept the order;
* upload their own GST invoice PDF (issued under the dealer's GSTIN);
* add courier and tracking details;
* mark it delivered.

Administrators get 16 management screens, reports with CSV export, notifications and a full audit log.

Payments:
* Payments go through a provider abstraction. The manual/offline provider is active by default.
* A Razorpay Checkout + Route provider is included but disabled until it is configured and approved.
* Test orders are never marked paid.

Compatible with WooCommerce HPOS and the Cart/Checkout blocks.

== Installation ==

1. Back up the site. Install on staging first.
2. Upload the ZIP under Plugins → Add New → Upload, and activate it. WooCommerce must be active.
3. Go to Settings → Permalinks and click Save.
4. Configure under Dealer Distribution → Settings. Test mode is ON by default.
5. Add dealers, PIN codes, products and stock.

Full guides are in the plugin's docs/ folder:
* installation.md
* configuration.md
* troubleshooting-and-upgrade.md
* security-and-compatibility.md
* razorpay-route-integration.md
* testing-checklist.md
* development-log.md

== Frequently Asked Questions ==

= Does it need Razorpay? =
No. Razorpay is optional and disabled by default. Orders are paid only through a gateway's verified payment, or an administrator-verified bank/UPI reference.

= Does it change WooCommerce product stock? =
No. Dealer stock is kept in the plugin's own tables.

= Is data deleted on uninstall? =
Only if "Delete all plugin data on uninstall" is ticked under Settings → Advanced.

== Changelog ==

= 1.0.0 =
* Initial release: PIN popup and session, dealers, dealer inventory, atomic reservations, single-dealer cart, allocation with 11 fulfilment statuses, dealer portal, GST invoice upload, dispatch tracking, payment abstraction with disabled Razorpay/Route provider, admin screens, reports, notifications, migrations, WP-CLI.
