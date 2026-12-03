<?php
/**
 * Admin settings.
 *
 * @package BtaliDealerDistribution
 */

defined( 'ABSPATH' ) || exit;
$s        = Btali_DD_Settings::all();
$disabled = (array) $s['disabled_events'];
$cb       = static function ( $key, $label, $help = '' ) use ( $s ) {
	echo '<tr><th scope="row">' . esc_html( $label ) . '</th><td><input type="hidden" name="s[' . esc_attr( $key ) . ']" value="0"><label><input type="checkbox" name="s[' . esc_attr( $key ) . ']" value="1"' . checked( ! empty( $s[ $key ] ), true, false ) . '> ' . esc_html__( 'Enabled', 'btali-dealer-distribution' ) . '</label>' . ( $help ? '<p class="description">' . esc_html( $help ) . '</p>' : '' ) . '</td></tr>';
};
$num      = static function ( $key, $label, $help = '', $step = '1' ) use ( $s ) {
	echo '<tr><th scope="row"><label for="s-' . esc_attr( $key ) . '">' . esc_html( $label ) . '</label></th><td><input id="s-' . esc_attr( $key ) . '" type="number" step="' . esc_attr( $step ) . '" class="small-text" name="s[' . esc_attr( $key ) . ']" value="' . esc_attr( (string) $s[ $key ] ) . '">' . ( $help ? '<p class="description">' . esc_html( $help ) . '</p>' : '' ) . '</td></tr>';
};
$secret   = static function ( $key, $label ) use ( $s ) {
	$const = Btali_DD_Settings::is_constant( $key );
	$set   = '' !== (string) Btali_DD_Settings::get( $key );
	echo '<tr><th scope="row"><label for="s-' . esc_attr( $key ) . '">' . esc_html( $label ) . '</label></th><td>';
	if ( $const ) {
		echo '<em>' . esc_html__( 'Defined in wp-config.php (recommended).', 'btali-dealer-distribution' ) . '</em>';
	} else {
		echo '<input id="s-' . esc_attr( $key ) . '" type="password" autocomplete="new-password" class="regular-text" name="s[' . esc_attr( $key ) . ']" value="" placeholder="' . esc_attr( $set ? '•••••••• ' . __( '(saved – leave blank to keep)', 'btali-dealer-distribution' ) : '' ) . '">';
		if ( $set ) {
			echo ' <label><input type="checkbox" name="s[' . esc_attr( $key ) . '_clear]" value="1"> ' . esc_html__( 'Clear', 'btali-dealer-distribution' ) . '</label>';
		}
	}
	echo '</td></tr>';
};
$providers = array();
foreach ( Btali_DD_Payment_Manager::providers() as $id => $p ) {
	$providers[ $id ] = $p->get_name();
}
?>
<?php Btali_DD_Admin_UI::form_open( 'settings_save', array(), 'btali-settings' ); ?>
<nav class="nav-tab-wrapper btali-tabs" data-btali-tabs>
	<a href="#general" class="nav-tab nav-tab-active"><?php esc_html_e( 'General', 'btali-dealer-distribution' ); ?></a>
	<a href="#orders" class="nav-tab"><?php esc_html_e( 'Orders & SLAs', 'btali-dealer-distribution' ); ?></a>
	<a href="#notifications" class="nav-tab"><?php esc_html_e( 'Notifications', 'btali-dealer-distribution' ); ?></a>
	<a href="#payments" class="nav-tab"><?php esc_html_e( 'Payments', 'btali-dealer-distribution' ); ?></a>
	<a href="#advanced" class="nav-tab"><?php esc_html_e( 'Advanced', 'btali-dealer-distribution' ); ?></a>
</nav>

<section id="general" class="btali-tab-panel">
	<h2><?php esc_html_e( 'PIN code experience', 'btali-dealer-distribution' ); ?></h2>
	<table class="form-table" role="presentation">
		<?php
		$cb( 'popup_enabled', __( 'PIN code popup for first-time visitors', 'btali-dealer-distribution' ), __( 'Visitors can always dismiss it and browse; add-to-cart and checkout still require a verified PIN.', 'btali-dealer-distribution' ) );
		$cb( 'header_bar_enabled', __( 'Delivery PIN bar at the top of the site', 'btali-dealer-distribution' ), __( 'Disable if you place the [btali_pincode] shortcode in your header instead.', 'btali-dealer-distribution' ) );
		$num( 'pin_cookie_days', __( 'Remember PIN for (days)', 'btali-dealer-distribution' ) );
		$cb( 'territory_priority', __( 'Territory priority', 'btali-dealer-distribution' ), __( 'Allow several active dealers on one PIN; the lowest priority number serves it. When off, overlapping assignments are refused.', 'btali-dealer-distribution' ) );
		?>
	</table>
	<h2><?php esc_html_e( 'Inventory', 'btali-dealer-distribution' ); ?></h2>
	<table class="form-table" role="presentation">
		<?php
		$num( 'default_low_stock_threshold', __( 'Default low-stock threshold', 'btali-dealer-distribution' ) );
		$cb( 'show_exact_stock', __( 'Show exact quantities to customers', 'btali-dealer-distribution' ), __( 'Off by default: customers only see In Stock / Limited Availability / Currently Unavailable.', 'btali-dealer-distribution' ) );
		$cb( 'dealer_can_add_products', __( 'Dealers can add products to their catalogue', 'btali-dealer-distribution' ) );
		$num( 'reservation_minutes', __( 'Cart reservation (minutes)', 'btali-dealer-distribution' ), __( 'Stock is held for a shopper during checkout for this long.', 'btali-dealer-distribution' ) );
		$num( 'order_hold_hours', __( 'Unpaid order hold (hours)', 'btali-dealer-distribution' ), __( 'Stock for a pending/unpaid order is held this long; late payments re-check stock.', 'btali-dealer-distribution' ) );
		?>
	</table>
</section>

<section id="orders" class="btali-tab-panel" hidden>
	<table class="form-table" role="presentation">
		<?php
		$cb( 'test_mode', __( 'Test mode', 'btali-dealer-distribution' ), __( 'New orders are flagged as test orders: never marked paid, no transfers, excluded from reports. Keep ON for the pilot.', 'btali-dealer-distribution' ) );
		$cb( 'require_invoice_before_dispatch', __( 'Require GST invoice before dispatch', 'btali-dealer-distribution' ) );
		$cb( 'dealer_can_mark_delivered', __( 'Dealers can mark orders delivered', 'btali-dealer-distribution' ) );
		$cb( 'complete_wc_order_on_delivery', __( 'Complete the WooCommerce order on delivery (paid orders only)', 'btali-dealer-distribution' ) );
		$num( 'acceptance_sla_hours', __( 'Acceptance SLA (hours)', 'btali-dealer-distribution' ) );
		$num( 'invoice_sla_days', __( 'Invoice upload SLA (days)', 'btali-dealer-distribution' ) );
		$num( 'dispatch_sla_days', __( 'Dispatch SLA (days after acceptance)', 'btali-dealer-distribution' ) );
		$num( 'invoice_max_mb', __( 'Maximum invoice PDF size (MB)', 'btali-dealer-distribution' ) );
		$cb( 'dealer_can_replace_invoice', __( 'Dealers can replace invoices freely', 'btali-dealer-distribution' ), __( 'When off, a replacement needs per-order admin permission. All versions are kept.', 'btali-dealer-distribution' ) );
		?>
	</table>
</section>

<section id="notifications" class="btali-tab-panel" hidden>
	<table class="form-table" role="presentation">
		<tr><th scope="row"><label for="s-ane"><?php esc_html_e( 'Admin notification email', 'btali-dealer-distribution' ); ?></label></th><td><input id="s-ane" type="email" class="regular-text" name="s[admin_notification_email]" value="<?php echo esc_attr( (string) $s['admin_notification_email'] ); ?>" placeholder="<?php echo esc_attr( (string) get_option( 'admin_email' ) ); ?>"></td></tr>
		<tr><th scope="row"><?php esc_html_e( 'Events', 'btali-dealer-distribution' ); ?></th><td>
			<input type="hidden" name="s[_events_present]" value="1">
			<?php foreach ( Btali_DD_Notifications::events() as $k => $e ) : ?>
				<label class="btali-check"><input type="checkbox" name="s[enabled_events][]" value="<?php echo esc_attr( $k ); ?>" <?php checked( ! in_array( $k, $disabled, true ) ); ?>> <strong><?php echo esc_html( ucfirst( $e[1] ) ); ?>:</strong> <?php echo esc_html( $e[0] ); ?></label><br>
			<?php endforeach; ?>
			<p class="description"><?php esc_html_e( 'Email is the default channel. Additional channels (e.g. WhatsApp) can be registered with the btali_dd_notification_channels filter.', 'btali-dealer-distribution' ); ?></p>
		</td></tr>
	</table>
</section>

<section id="payments" class="btali-tab-panel" hidden>
	<div class="notice notice-info inline"><p><?php esc_html_e( 'Razorpay is not required. Keep the provider on “Manual” until Razorpay Route is approved for your account and tested in test mode. Store secrets in wp-config.php constants where possible (BTALI_RAZORPAY_KEY_ID, BTALI_RAZORPAY_KEY_SECRET, BTALI_RAZORPAY_WEBHOOK_SECRET).', 'btali-dealer-distribution' ); ?></p></div>
	<table class="form-table" role="presentation">
		<tr><th scope="row"><?php esc_html_e( 'Payment provider', 'btali-dealer-distribution' ); ?></th><td><?php Btali_DD_Admin_UI::select( 's[payment_provider]', $providers, (string) $s['payment_provider'] ); ?></td></tr>
		<?php $cb( 'razorpay_enabled', __( 'Razorpay enabled', 'btali-dealer-distribution' ) ); ?>
		<tr><th scope="row"><?php esc_html_e( 'Razorpay mode', 'btali-dealer-distribution' ); ?></th><td><?php Btali_DD_Admin_UI::select( 's[razorpay_mode]', array( 'test' => 'Test', 'live' => 'Live' ), (string) $s['razorpay_mode'] ); ?> <label><input type="checkbox" name="s[confirm_live]" value="1"> <?php esc_html_e( 'I confirm switching to LIVE (requires written approval).', 'btali-dealer-distribution' ); ?></label></td></tr>
		<tr><th scope="row"><label for="s-rk"><?php esc_html_e( 'Key ID', 'btali-dealer-distribution' ); ?></label></th><td><?php if ( Btali_DD_Settings::is_constant( 'razorpay_key_id' ) ) : ?><em><?php esc_html_e( 'Defined in wp-config.php.', 'btali-dealer-distribution' ); ?></em><?php else : ?><input id="s-rk" class="regular-text code" name="s[razorpay_key_id]" value="<?php echo esc_attr( (string) $s['razorpay_key_id'] ); ?>" placeholder="rzp_test_…"><?php endif; ?></td></tr>
		<?php
		$secret( 'razorpay_key_secret', __( 'Key secret', 'btali-dealer-distribution' ) );
		$secret( 'razorpay_webhook_secret', __( 'Webhook secret', 'btali-dealer-distribution' ) );
		?>
		<tr><th scope="row"><?php esc_html_e( 'Webhook URL', 'btali-dealer-distribution' ); ?></th><td><code><?php echo esc_html( rest_url( 'btali/v1/webhooks/razorpay' ) ); ?></code><p class="description"><?php esc_html_e( 'Events: payment.captured, payment.failed, order.paid, transfer.processed, transfer.failed, transfer.reversed, refund.processed.', 'btali-dealer-distribution' ); ?></p></td></tr>
	</table>
	<h2><?php esc_html_e( 'Route transfers to dealers', 'btali-dealer-distribution' ); ?></h2>
	<table class="form-table" role="presentation">
		<?php
		$cb( 'route_enabled', __( 'Create Route transfers', 'btali-dealer-distribution' ), __( 'Only possible when the provider is Razorpay and Razorpay is enabled. Transfers are never created for test orders.', 'btali-dealer-distribution' ) );
		$num( 'route_share_percent', __( 'Dealer share of the order (%)', 'btali-dealer-distribution' ), __( 'Commercial terms are yours to define; nothing is hard-coded.', 'btali-dealer-distribution' ), '0.01' );
		$num( 'route_fixed_deduction', __( 'Fixed deduction per order (₹)', 'btali-dealer-distribution' ), '', '0.01' );
		$cb( 'route_include_shipping', __( 'Include shipping in the transfer base', 'btali-dealer-distribution' ) );
		$cb( 'route_include_tax', __( 'Include tax in the transfer base', 'btali-dealer-distribution' ) );
		$cb( 'route_on_hold', __( 'Create transfers on hold', 'btali-dealer-distribution' ) );
		$num( 'route_settlement_delay_days', __( 'Hold for (working days)', 'btali-dealer-distribution' ), __( 'Your own business rule; Razorpay settlement timing depends on your account terms.', 'btali-dealer-distribution' ) );
		?>
	</table>
</section>

<section id="advanced" class="btali-tab-panel" hidden>
	<table class="form-table" role="presentation">
		<?php $cb( 'delete_data_on_uninstall', __( 'Delete all plugin data on uninstall', 'btali-dealer-distribution' ), __( 'Drops the dealer tables and private invoice files when the plugin is deleted. Leave OFF unless you are sure.', 'btali-dealer-distribution' ) ); ?>
		<tr><th scope="row"><?php esc_html_e( 'Private invoice directory', 'btali-dealer-distribution' ); ?></th><td><code><?php echo esc_html( Btali_DD_Dealer_Invoice::private_dir() ); ?></code><p class="description"><?php esc_html_e( 'Override with the BTALI_DD_PRIVATE_DIR constant to store outside the web root.', 'btali-dealer-distribution' ); ?></p></td></tr>
	</table>
</section>
<?php submit_button(); ?>
</form>
