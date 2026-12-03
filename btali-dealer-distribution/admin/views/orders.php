<?php
/**
 * Admin orders list / detail.
 *
 * @package BtaliDealerDistribution
 */

defined( 'ABSPATH' ) || exit;
if ( absint( Btali_DD_Admin_UI::get( 'order' ) ) ) {
	include __DIR__ . '/order-detail.php';
	return;
}
$per  = 25;
$args = array(
	'dealer_id'       => absint( Btali_DD_Admin_UI::get( 'dealer_id' ) ),
	'status'          => Btali_DD_Admin_UI::get( 'status' ) ? array( Btali_DD_Admin_UI::get( 'status' ) ) : array(),
	'payment_status'  => Btali_DD_Admin_UI::get( 'payment_status' ),
	'is_test'         => Btali_DD_Admin_UI::get( 'is_test' ),
	'search'          => Btali_DD_Admin_UI::get( 's' ),
	'date_from'       => Btali_DD_Admin_UI::get_date( 'date_from' ),
	'date_to'         => Btali_DD_Admin_UI::get_date( 'date_to' ),
	'delayed'         => Btali_DD_Admin_UI::get( 'delayed' ),
	'missing_invoice' => Btali_DD_Admin_UI::get( 'missing_invoice' ),
	'orderby'         => Btali_DD_Admin_UI::get( 'orderby' ),
	'order'           => Btali_DD_Admin_UI::get( 'order' ),
	'page'            => Btali_DD_Admin_UI::paged(),
	'per_page'        => $per,
);
$res  = Btali_DD_Order_Manager::query( $args );
?>
<?php Btali_DD_Admin_UI::filters_open( 'btali-dd-orders' ); ?>
<?php Btali_DD_Admin_UI::input( 's', __( 'Order, customer, phone, PIN, AWB', 'btali-dealer-distribution' ) ); ?>
<?php Btali_DD_Admin_UI::select( 'dealer_id', Btali_DD_Admin_UI::dealer_options(), (string) $args['dealer_id'], __( 'All dealers', 'btali-dealer-distribution' ) ); ?>
<?php Btali_DD_Admin_UI::select( 'status', Btali_DD_Order_Manager::statuses(), Btali_DD_Admin_UI::get( 'status' ), __( 'All fulfilment statuses', 'btali-dealer-distribution' ) ); ?>
<?php Btali_DD_Admin_UI::select( 'payment_status', Btali_DD_Order_Manager::payment_statuses(), $args['payment_status'], __( 'Any payment', 'btali-dealer-distribution' ) ); ?>
<?php Btali_DD_Admin_UI::select( 'is_test', array( '0' => __( 'Real orders', 'btali-dealer-distribution' ), '1' => __( 'Test orders', 'btali-dealer-distribution' ) ), $args['is_test'], __( 'Real + test', 'btali-dealer-distribution' ) ); ?>
<label><?php esc_html_e( 'From', 'btali-dealer-distribution' ); ?> <input type="date" name="date_from" value="<?php echo esc_attr( $args['date_from'] ); ?>"></label>
<label><?php esc_html_e( 'To', 'btali-dealer-distribution' ); ?> <input type="date" name="date_to" value="<?php echo esc_attr( $args['date_to'] ); ?>"></label>
<?php Btali_DD_Admin_UI::filters_close( 'btali-dd-orders', Btali_DD_Admin_UI::export_url( 'orders', array( 'dealer_id' => $args['dealer_id'] ? (string) $args['dealer_id'] : '', 'date_from' => $args['date_from'], 'date_to' => $args['date_to'], 'include_test' => '1' === $args['is_test'] || '' === $args['is_test'] ? '1' : '' ) ) ); ?>

<table class="widefat striped btali-table">
	<thead><tr>
		<?php echo Btali_DD_Admin_UI::th( __( 'Order', 'btali-dealer-distribution' ), 'order' ) . Btali_DD_Admin_UI::th( __( 'Date', 'btali-dealer-distribution' ), 'date' ) . Btali_DD_Admin_UI::th( __( 'Dealer', 'btali-dealer-distribution' ), 'dealer' ) . Btali_DD_Admin_UI::th( __( 'Customer', 'btali-dealer-distribution' ), 'customer' ) . Btali_DD_Admin_UI::th( __( 'PIN', 'btali-dealer-distribution' ), 'pincode' ) . Btali_DD_Admin_UI::th( __( 'Total', 'btali-dealer-distribution' ), 'total' ) . Btali_DD_Admin_UI::th( __( 'Payment', 'btali-dealer-distribution' ) ) . Btali_DD_Admin_UI::th( __( 'Fulfilment', 'btali-dealer-distribution' ), 'status' ) . Btali_DD_Admin_UI::th( __( 'Invoice', 'btali-dealer-distribution' ) ) . Btali_DD_Admin_UI::th( __( 'Tracking', 'btali-dealer-distribution' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
	</tr></thead>
	<tbody>
	<?php if ( ! $res['rows'] ) : ?><tr><td colspan="10"><?php esc_html_e( 'No orders found.', 'btali-dealer-distribution' ); ?></td></tr><?php endif; ?>
	<?php foreach ( $res['rows'] as $o ) : ?>
		<tr>
			<td><strong><?php echo Btali_DD_Admin_UI::order_link( (int) $o->order_id, '#' . $o->order_number ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></strong><?php echo $o->is_test ? ' ' . Btali_DD_Admin_UI::badge( 'test', 'TEST' ) : ''; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></td>
			<td><?php echo esc_html( Btali_DD_Utils::format_datetime( $o->created_at ) ); ?></td>
			<td><?php echo esc_html( $o->business_name ); ?></td>
			<td><?php echo esc_html( $o->customer_name ); ?><br><small><?php echo esc_html( $o->customer_phone ); ?></small></td>
			<td><?php echo esc_html( $o->pincode ); ?></td>
			<td><?php echo esc_html( Btali_DD_Utils::money( $o->order_total, $o->currency ) ); ?><br><small><?php echo esc_html( $o->payment_method ); ?></small></td>
			<td><?php echo Btali_DD_Admin_UI::badge( 'pay-' . $o->payment_status, Btali_DD_Order_Manager::payment_statuses()[ $o->payment_status ] ?? $o->payment_status ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></td>
			<td><?php echo Btali_DD_Admin_UI::badge( $o->fulfilment_status, Btali_DD_Order_Manager::label( $o->fulfilment_status ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></td>
			<td><?php echo esc_html( 'uploaded' === $o->invoice_status ? __( 'Uploaded', 'btali-dealer-distribution' ) : __( 'Pending', 'btali-dealer-distribution' ) ); ?></td>
			<td><?php echo esc_html( $o->tracking_number ? $o->courier_name . ' ' . $o->tracking_number : '—' ); ?></td>
		</tr>
	<?php endforeach; ?>
	</tbody>
</table>
<?php Btali_DD_Admin_UI::pagination( $res['total'], $per ); ?>
