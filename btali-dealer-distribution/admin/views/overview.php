<?php
/**
 * Admin overview.
 *
 * @package BtaliDealerDistribution
 */

defined( 'ABSPATH' ) || exit;
global $wpdb;
$counts   = Btali_DD_Order_Manager::status_counts();
$totals   = Btali_DD_Report_Manager::totals();
$dealers  = Btali_DD_Dealer_Manager::query( array( 'per_page' => 1 ) );
$active   = Btali_DD_Dealer_Manager::query( array( 'status' => 'active', 'per_page' => 1 ) );
$pending  = Btali_DD_Dealer_Manager::query( array( 'status' => 'pending', 'per_page' => 1 ) );
$delayed  = Btali_DD_Order_Manager::query( array( 'delayed' => 1, 'per_page' => 1 ) );
$missing  = Btali_DD_Order_Manager::query( array( 'missing_invoice' => 1, 'per_page' => 1 ) );
$a        = Btali_DD_Database::table( 'order_allocations' );
$unalloc  = Btali_DD_Order_Manager::query( array( 'status' => array( 'stock_issue', 'admin_intervention' ), 'per_page' => 1 ) );
$provider = Btali_DD_Payment_Manager::active();
$recon    = $provider->supports_transfers() ? count( Btali_DD_Reconciliation::rows( array( 'issues_only' => 1 ) ) ) : 0;
$cards    = array(
	array( __( 'Active dealers', 'btali-dealer-distribution' ), $active['total'] . ' / ' . $dealers['total'], Btali_DD_Admin_UI::url( 'btali-dd-dealers' ) ),
	array( __( 'Dealers pending verification', 'btali-dealer-distribution' ), $pending['total'], Btali_DD_Admin_UI::url( 'btali-dd-dealers', array( 'status' => 'pending' ) ), $pending['total'] ? 'warn' : '' ),
	array( __( 'Serviceable PIN codes', 'btali-dealer-distribution' ), number_format_i18n( Btali_DD_Pincode_Manager::covered_count() ), Btali_DD_Admin_UI::url( 'btali-dd-pincodes' ) ),
	array( __( 'Total orders', 'btali-dealer-distribution' ), number_format_i18n( $totals['orders'] ), Btali_DD_Admin_UI::url( 'btali-dd-orders' ) ),
	array( __( 'Awaiting dealer acceptance', 'btali-dealer-distribution' ), $counts['awaiting_acceptance'] + $counts['new'], Btali_DD_Admin_UI::url( 'btali-dd-orders', array( 'status' => 'awaiting_acceptance' ) ) ),
	array( __( 'Needs admin attention', 'btali-dealer-distribution' ), $unalloc['total'], Btali_DD_Admin_UI::url( 'btali-dd-allocation' ), $unalloc['total'] ? 'err' : '' ),
	array( __( 'Dispatch delayed', 'btali-dealer-distribution' ), $delayed['total'], Btali_DD_Admin_UI::url( 'btali-dd-dispatch' ), $delayed['total'] ? 'warn' : '' ),
	array( __( 'Missing GST invoices', 'btali-dealer-distribution' ), $missing['total'], Btali_DD_Admin_UI::url( 'btali-dd-invoices' ), $missing['total'] ? 'warn' : '' ),
	array( __( 'Low-stock dealer products', 'btali-dealer-distribution' ), Btali_DD_Inventory_Manager::low_stock_count(), Btali_DD_Admin_UI::url( 'btali-dd-inventory', array( 'stock' => 'low_or_out' ) ) ),
	array( __( 'Sales value (excl. test & cancelled)', 'btali-dealer-distribution' ), Btali_DD_Utils::money( $totals['sales'] ), Btali_DD_Admin_UI::url( 'btali-dd-reports' ) ),
);
if ( $provider->supports_transfers() ) {
	$cards[] = array( __( 'Settlement issues', 'btali-dealer-distribution' ), $recon, Btali_DD_Admin_UI::url( 'btali-dd-settlements', array( 'issues' => 1 ) ), $recon ? 'err' : '' );
}
$recent = Btali_DD_Order_Manager::query( array( 'per_page' => 10 ) );
?>
<?php if ( Btali_DD_Settings::bool( 'test_mode' ) ) : ?>
	<div class="notice notice-info inline"><p><?php esc_html_e( 'Test mode is ON: every new order is flagged as a test order, can never be marked paid, and creates no dealer transfers. Turn it off in Settings only after the pilot has been signed off.', 'btali-dealer-distribution' ); ?></p></div>
<?php endif; ?>
<div class="notice notice-<?php echo $provider->supports_transfers() ? 'success' : 'warning'; ?> inline"><p>
	<?php
	if ( $provider->supports_transfers() ) {
		esc_html_e( 'Razorpay Route transfers are enabled.', 'btali-dealer-distribution' );
	} else {
		esc_html_e( 'Online dealer settlements are disabled (Razorpay not connected). Payments are verified manually; no transfers are created.', 'btali-dealer-distribution' );
	}
	?>
</p></div>

<div class="btali-cards">
	<?php foreach ( $cards as $c ) : ?>
		<a class="btali-card<?php echo ! empty( $c[3] ) ? ' btali-card--' . esc_attr( $c[3] ) : ''; ?>" href="<?php echo esc_url( $c[2] ); ?>">
			<span class="btali-card__label"><?php echo esc_html( $c[0] ); ?></span>
			<span class="btali-card__value"><?php echo esc_html( (string) $c[1] ); ?></span>
		</a>
	<?php endforeach; ?>
</div>

<h2><?php esc_html_e( 'Orders by fulfilment status', 'btali-dealer-distribution' ); ?></h2>
<ul class="btali-status-strip">
	<?php foreach ( Btali_DD_Order_Manager::statuses() as $k => $l ) : ?>
		<li><a href="<?php echo esc_url( Btali_DD_Admin_UI::url( 'btali-dd-orders', array( 'status' => $k ) ) ); ?>"><?php echo Btali_DD_Admin_UI::badge( $k, $l ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?> <strong><?php echo esc_html( (string) $counts[ $k ] ); ?></strong></a></li>
	<?php endforeach; ?>
</ul>

<h2><?php esc_html_e( 'Latest orders', 'btali-dealer-distribution' ); ?></h2>
<table class="widefat striped">
	<thead><tr><th><?php esc_html_e( 'Order', 'btali-dealer-distribution' ); ?></th><th><?php esc_html_e( 'Dealer', 'btali-dealer-distribution' ); ?></th><th><?php esc_html_e( 'PIN', 'btali-dealer-distribution' ); ?></th><th><?php esc_html_e( 'Total', 'btali-dealer-distribution' ); ?></th><th><?php esc_html_e( 'Payment', 'btali-dealer-distribution' ); ?></th><th><?php esc_html_e( 'Fulfilment', 'btali-dealer-distribution' ); ?></th><th><?php esc_html_e( 'Created', 'btali-dealer-distribution' ); ?></th></tr></thead>
	<tbody>
	<?php if ( ! $recent['rows'] ) : ?>
		<tr><td colspan="7"><?php esc_html_e( 'No dealer orders yet.', 'btali-dealer-distribution' ); ?></td></tr>
	<?php endif; ?>
	<?php foreach ( $recent['rows'] as $o ) : ?>
		<tr>
			<td><?php echo Btali_DD_Admin_UI::order_link( (int) $o->order_id, '#' . $o->order_number ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?><?php echo $o->is_test ? ' ' . Btali_DD_Admin_UI::badge( 'test', 'TEST' ) : ''; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></td>
			<td><?php echo esc_html( $o->business_name ); ?></td>
			<td><?php echo esc_html( $o->pincode ); ?></td>
			<td><?php echo esc_html( Btali_DD_Utils::money( $o->order_total, $o->currency ) ); ?></td>
			<td><?php echo Btali_DD_Admin_UI::badge( 'pay-' . $o->payment_status, Btali_DD_Order_Manager::payment_statuses()[ $o->payment_status ] ?? $o->payment_status ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></td>
			<td><?php echo Btali_DD_Admin_UI::badge( $o->fulfilment_status, Btali_DD_Order_Manager::label( $o->fulfilment_status ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></td>
			<td><?php echo esc_html( Btali_DD_Utils::format_datetime( $o->created_at ) ); ?></td>
		</tr>
	<?php endforeach; ?>
	</tbody>
</table>

<h2><?php esc_html_e( 'System', 'btali-dealer-distribution' ); ?></h2>
<table class="widefat striped btali-kv">
	<tr><th><?php esc_html_e( 'Plugin / DB version', 'btali-dealer-distribution' ); ?></th><td><?php echo esc_html( BTALI_DD_VERSION . ' / ' . get_option( 'btali_dd_db_version', '—' ) ); ?></td></tr>
	<tr><th><?php esc_html_e( 'Order storage', 'btali-dealer-distribution' ); ?></th><td><?php echo esc_html( class_exists( '\Automattic\WooCommerce\Utilities\OrderUtil' ) && \Automattic\WooCommerce\Utilities\OrderUtil::custom_orders_table_usage_is_enabled() ? __( 'High-performance order storage (HPOS)', 'btali-dealer-distribution' ) : __( 'WordPress posts (legacy)', 'btali-dealer-distribution' ) ); ?></td></tr>
	<tr><th><?php esc_html_e( 'Background jobs', 'btali-dealer-distribution' ); ?></th><td>
		<?php
		foreach ( Btali_DD_Scheduler::recurring_hooks() as $hook ) {
			$next = function_exists( 'as_next_scheduled_action' ) ? as_next_scheduled_action( $hook, array(), Btali_DD_Scheduler::GROUP ) : false;
			echo '<code>' . esc_html( $hook ) . '</code>: ' . esc_html( is_int( $next ) ? Btali_DD_Utils::format_datetime( gmdate( 'Y-m-d H:i:s', $next ) ) : ( true === $next ? __( 'running', 'btali-dealer-distribution' ) : __( 'not scheduled', 'btali-dealer-distribution' ) ) ) . '<br>';
		}
		?>
		<?php Btali_DD_Admin_UI::form_open( 'run_cleanup', array(), 'btali-inline' ); ?><button class="button button-small" type="submit"><?php esc_html_e( 'Release expired reservations now', 'btali-dealer-distribution' ); ?></button></form>
	</td></tr>
	<tr><th><?php esc_html_e( 'Dealer portal', 'btali-dealer-distribution' ); ?></th><td><a href="<?php echo esc_url( Btali_DD_Dealer_Dashboard::login_url() ); ?>" target="_blank" rel="noopener"><?php echo esc_html( Btali_DD_Dealer_Dashboard::login_url() ); ?></a></td></tr>
	<tr><th><?php esc_html_e( 'Webhook URL (Razorpay)', 'btali-dealer-distribution' ); ?></th><td><code><?php echo esc_html( rest_url( 'btali/v1/webhooks/razorpay' ) ); ?></code></td></tr>
</table>
