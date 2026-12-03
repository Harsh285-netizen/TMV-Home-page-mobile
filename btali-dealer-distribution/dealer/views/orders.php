<?php
/**
 * Dealer orders list (or single order when ?order= is present).
 *
 * @package BtaliDealerDistribution
 * @var object $dealer
 */

defined( 'ABSPATH' ) || exit;
// phpcs:disable WordPress.Security.NonceVerification.Recommended -- read-only filters.
if ( ! empty( $_GET['order'] ) ) {
	include __DIR__ . '/order-single.php';
	return;
}
$f = array(
	'status'    => isset( $_GET['status'] ) ? sanitize_key( $_GET['status'] ) : '',
	's'         => isset( $_GET['s'] ) ? sanitize_text_field( wp_unslash( $_GET['s'] ) ) : '',
	'date_from' => isset( $_GET['date_from'] ) && preg_match( '/^\d{4}-\d{2}-\d{2}$/', wp_unslash( $_GET['date_from'] ) ) ? sanitize_text_field( wp_unslash( $_GET['date_from'] ) ) : '',
	'date_to'   => isset( $_GET['date_to'] ) && preg_match( '/^\d{4}-\d{2}-\d{2}$/', wp_unslash( $_GET['date_to'] ) ) ? sanitize_text_field( wp_unslash( $_GET['date_to'] ) ) : '',
);
$pg = max( 1, absint( $_GET['pg'] ?? 1 ) );
// phpcs:enable
$per = 15;
$res = Btali_DD_Order_Manager::query(
	array(
		'dealer_id' => (int) $dealer->id,
		'status'    => $f['status'] ? array( $f['status'] ) : array(),
		'search'    => $f['s'],
		'date_from' => $f['date_from'],
		'date_to'   => $f['date_to'],
		'page'      => $pg,
		'per_page'  => $per,
	)
);
$export = wp_nonce_url( add_query_arg( array( 'action' => 'btali_dd_dealer_export', 'type' => 'orders', 'date_from' => $f['date_from'], 'date_to' => $f['date_to'] ), admin_url( 'admin-post.php' ) ), 'btali_dd_dealer_export' );
?>
<form class="bd-filters" method="get" action="<?php echo esc_url( Btali_DD_Dealer_Dashboard::url( 'orders' ) ); ?>" role="search">
	<?php if ( ! get_option( 'permalink_structure' ) ) : ?>
		<input type="hidden" name="btali_portal" value="dashboard"><input type="hidden" name="btali_tab" value="orders">
	<?php endif; ?>
	<div class="bd-field"><label for="f-s"><?php esc_html_e( 'Search', 'btali-dealer-distribution' ); ?></label><input id="f-s" type="search" name="s" value="<?php echo esc_attr( $f['s'] ); ?>" placeholder="<?php esc_attr_e( 'Order no., customer, phone, PIN, tracking', 'btali-dealer-distribution' ); ?>"></div>
	<div class="bd-field"><label for="f-status"><?php esc_html_e( 'Status', 'btali-dealer-distribution' ); ?></label>
		<select id="f-status" name="status"><option value=""><?php esc_html_e( 'All statuses', 'btali-dealer-distribution' ); ?></option>
			<?php foreach ( Btali_DD_Order_Manager::statuses() as $k => $label ) : ?>
				<option value="<?php echo esc_attr( $k ); ?>" <?php selected( $f['status'], $k ); ?>><?php echo esc_html( $label ); ?></option>
			<?php endforeach; ?>
		</select></div>
	<div class="bd-field"><label for="f-from"><?php esc_html_e( 'From', 'btali-dealer-distribution' ); ?></label><input id="f-from" type="date" name="date_from" value="<?php echo esc_attr( $f['date_from'] ); ?>"></div>
	<div class="bd-field"><label for="f-to"><?php esc_html_e( 'To', 'btali-dealer-distribution' ); ?></label><input id="f-to" type="date" name="date_to" value="<?php echo esc_attr( $f['date_to'] ); ?>"></div>
	<div class="bd-filters__actions"><button class="bd-btn bd-btn--primary" type="submit"><?php esc_html_e( 'Filter', 'btali-dealer-distribution' ); ?></button><a class="bd-btn" href="<?php echo esc_url( $export ); ?>"><?php esc_html_e( 'Export CSV', 'btali-dealer-distribution' ); ?></a></div>
</form>

<section class="bd-panel">
	<?php if ( ! $res['rows'] ) : ?>
		<div class="bd-empty"><p><?php esc_html_e( 'No orders match these filters.', 'btali-dealer-distribution' ); ?></p></div>
	<?php else : ?>
		<p class="bd-muted"><?php echo esc_html( sprintf( /* translators: %d count */ _n( '%d order', '%d orders', $res['total'], 'btali-dealer-distribution' ), $res['total'] ) ); ?></p>
		<div class="bd-table-wrap"><table class="bd-table">
			<thead><tr>
				<th><?php esc_html_e( 'Order', 'btali-dealer-distribution' ); ?></th>
				<th><?php esc_html_e( 'Date', 'btali-dealer-distribution' ); ?></th>
				<th><?php esc_html_e( 'Customer', 'btali-dealer-distribution' ); ?></th>
				<th><?php esc_html_e( 'PIN', 'btali-dealer-distribution' ); ?></th>
				<th><?php esc_html_e( 'Total', 'btali-dealer-distribution' ); ?></th>
				<th><?php esc_html_e( 'Payment', 'btali-dealer-distribution' ); ?></th>
				<th><?php esc_html_e( 'Status', 'btali-dealer-distribution' ); ?></th>
				<th><?php esc_html_e( 'Invoice', 'btali-dealer-distribution' ); ?></th>
				<th><span class="screen-reader-text"><?php esc_html_e( 'Actions', 'btali-dealer-distribution' ); ?></span></th>
			</tr></thead>
			<tbody>
			<?php foreach ( $res['rows'] as $o ) : ?>
				<tr>
					<td data-label="<?php esc_attr_e( 'Order', 'btali-dealer-distribution' ); ?>"><strong>#<?php echo esc_html( $o->order_number ); ?></strong><?php echo $o->is_test ? ' <span class="bd-pill bd-pill--test">TEST</span>' : ''; ?></td>
					<td data-label="<?php esc_attr_e( 'Date', 'btali-dealer-distribution' ); ?>"><?php echo esc_html( Btali_DD_Utils::format_datetime( $o->created_at ) ); ?></td>
					<td data-label="<?php esc_attr_e( 'Customer', 'btali-dealer-distribution' ); ?>"><?php echo esc_html( $o->customer_name ); ?></td>
					<td data-label="<?php esc_attr_e( 'PIN', 'btali-dealer-distribution' ); ?>"><?php echo esc_html( $o->pincode ); ?></td>
					<td data-label="<?php esc_attr_e( 'Total', 'btali-dealer-distribution' ); ?>"><?php echo esc_html( Btali_DD_Utils::money( $o->order_total, $o->currency ) ); ?></td>
					<td data-label="<?php esc_attr_e( 'Payment', 'btali-dealer-distribution' ); ?>"><?php echo Btali_DD_Dealer_Dashboard::pill( 'pay-' . $o->payment_status, Btali_DD_Order_Manager::payment_statuses()[ $o->payment_status ] ?? $o->payment_status ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></td>
					<td data-label="<?php esc_attr_e( 'Status', 'btali-dealer-distribution' ); ?>"><?php echo Btali_DD_Dealer_Dashboard::pill( $o->fulfilment_status, Btali_DD_Order_Manager::label( $o->fulfilment_status ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></td>
					<td data-label="<?php esc_attr_e( 'Invoice', 'btali-dealer-distribution' ); ?>"><?php echo 'uploaded' === $o->invoice_status ? esc_html__( 'Uploaded', 'btali-dealer-distribution' ) : esc_html__( 'Pending', 'btali-dealer-distribution' ); ?></td>
					<td><a class="bd-btn bd-btn--small" href="<?php echo esc_url( Btali_DD_Dealer_Dashboard::url( 'orders', array( 'order' => $o->order_id ) ) ); ?>"><?php esc_html_e( 'Open', 'btali-dealer-distribution' ); ?></a></td>
				</tr>
			<?php endforeach; ?>
			</tbody>
		</table></div>
		<?php Btali_DD_Dealer_Dashboard::pagination( $res['total'], $per, $pg, 'orders', array_filter( $f ) ); ?>
	<?php endif; ?>
</section>
