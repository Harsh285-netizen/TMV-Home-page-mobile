<?php
/**
 * Dealer dispatch queue and tracking.
 *
 * @package BtaliDealerDistribution
 * @var object $dealer
 */

defined( 'ABSPATH' ) || exit;
$did     = (int) $dealer->id;
$queue   = Btali_DD_Order_Manager::query( array( 'dealer_id' => $did, 'status' => array( 'accepted', 'processing', 'invoice_uploaded', 'ready_for_dispatch' ), 'orderby' => 'date', 'order' => 'asc', 'per_page' => 100 ) );
$transit = Btali_DD_Order_Manager::query( array( 'dealer_id' => $did, 'status' => array( 'dispatched' ), 'per_page' => 100 ) );
$sla     = max( 1, Btali_DD_Settings::int( 'dispatch_sla_days' ) );
?>
<section class="bd-panel">
	<div class="bd-panel__head"><h2><?php esc_html_e( 'Ready to dispatch', 'btali-dealer-distribution' ); ?></h2></div>
	<p class="bd-muted"><?php echo esc_html( sprintf( /* translators: %d days */ _n( 'Orders should be dispatched within %d day of acceptance.', 'Orders should be dispatched within %d days of acceptance.', $sla, 'btali-dealer-distribution' ), $sla ) ); ?></p>
	<?php if ( ! $queue['rows'] ) : ?>
		<div class="bd-empty"><p><?php esc_html_e( 'Nothing to dispatch right now.', 'btali-dealer-distribution' ); ?></p></div>
	<?php else : ?>
		<div class="bd-table-wrap"><table class="bd-table">
			<thead><tr><th><?php esc_html_e( 'Order', 'btali-dealer-distribution' ); ?></th><th><?php esc_html_e( 'Customer / PIN', 'btali-dealer-distribution' ); ?></th><th><?php esc_html_e( 'Accepted', 'btali-dealer-distribution' ); ?></th><th><?php esc_html_e( 'Status', 'btali-dealer-distribution' ); ?></th><th><?php esc_html_e( 'Invoice', 'btali-dealer-distribution' ); ?></th><th></th></tr></thead>
			<tbody>
			<?php
			foreach ( $queue['rows'] as $o ) :
				$late = $o->accepted_at && strtotime( $o->accepted_at . ' UTC' ) < time() - $sla * DAY_IN_SECONDS;
				?>
				<tr class="<?php echo $late ? 'is-late' : ''; ?>">
					<td data-label="<?php esc_attr_e( 'Order', 'btali-dealer-distribution' ); ?>">#<?php echo esc_html( $o->order_number ); ?><?php echo $late ? ' <span class="bd-pill bd-pill--late">' . esc_html__( 'Delayed', 'btali-dealer-distribution' ) . '</span>' : ''; ?></td>
					<td data-label="<?php esc_attr_e( 'Customer / PIN', 'btali-dealer-distribution' ); ?>"><?php echo esc_html( $o->customer_name . ' · ' . $o->pincode ); ?></td>
					<td data-label="<?php esc_attr_e( 'Accepted', 'btali-dealer-distribution' ); ?>"><?php echo esc_html( Btali_DD_Utils::format_datetime( $o->accepted_at ) ); ?></td>
					<td data-label="<?php esc_attr_e( 'Status', 'btali-dealer-distribution' ); ?>"><?php echo Btali_DD_Dealer_Dashboard::pill( $o->fulfilment_status, Btali_DD_Order_Manager::label( $o->fulfilment_status ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></td>
					<td data-label="<?php esc_attr_e( 'Invoice', 'btali-dealer-distribution' ); ?>"><?php echo 'uploaded' === $o->invoice_status ? esc_html__( 'Uploaded', 'btali-dealer-distribution' ) : esc_html__( 'Pending', 'btali-dealer-distribution' ); ?></td>
					<td><a class="bd-btn bd-btn--small bd-btn--primary" href="<?php echo esc_url( Btali_DD_Dealer_Dashboard::url( 'orders', array( 'order' => $o->order_id ) ) . '#dispatch' ); ?>"><?php esc_html_e( 'Dispatch', 'btali-dealer-distribution' ); ?></a></td>
				</tr>
			<?php endforeach; ?>
			</tbody>
		</table></div>
	<?php endif; ?>
</section>

<section class="bd-panel">
	<div class="bd-panel__head"><h2><?php esc_html_e( 'In transit', 'btali-dealer-distribution' ); ?></h2></div>
	<?php if ( ! $transit['rows'] ) : ?>
		<div class="bd-empty"><p><?php esc_html_e( 'No orders in transit.', 'btali-dealer-distribution' ); ?></p></div>
	<?php else : ?>
		<div class="bd-table-wrap"><table class="bd-table">
			<thead><tr><th><?php esc_html_e( 'Order', 'btali-dealer-distribution' ); ?></th><th><?php esc_html_e( 'Courier', 'btali-dealer-distribution' ); ?></th><th><?php esc_html_e( 'Tracking', 'btali-dealer-distribution' ); ?></th><th><?php esc_html_e( 'Dispatched', 'btali-dealer-distribution' ); ?></th><th></th></tr></thead>
			<tbody>
			<?php foreach ( $transit['rows'] as $o ) : ?>
				<tr>
					<td data-label="<?php esc_attr_e( 'Order', 'btali-dealer-distribution' ); ?>">#<?php echo esc_html( $o->order_number ); ?></td>
					<td data-label="<?php esc_attr_e( 'Courier', 'btali-dealer-distribution' ); ?>"><?php echo esc_html( $o->courier_name ? $o->courier_name : '—' ); ?></td>
					<td data-label="<?php esc_attr_e( 'Tracking', 'btali-dealer-distribution' ); ?>"><?php echo $o->tracking_url ? '<a href="' . esc_url( $o->tracking_url ) . '" target="_blank" rel="noopener noreferrer">' . esc_html( $o->tracking_number ) . '</a>' : esc_html( $o->tracking_number ? $o->tracking_number : '—' ); ?></td>
					<td data-label="<?php esc_attr_e( 'Dispatched', 'btali-dealer-distribution' ); ?>"><?php echo esc_html( $o->dispatch_date ? date_i18n( get_option( 'date_format' ), strtotime( $o->dispatch_date ) ) : '—' ); ?></td>
					<td><a class="bd-btn bd-btn--small" href="<?php echo esc_url( Btali_DD_Dealer_Dashboard::url( 'orders', array( 'order' => $o->order_id ) ) . '#dispatch' ); ?>"><?php esc_html_e( 'Update', 'btali-dealer-distribution' ); ?></a></td>
				</tr>
			<?php endforeach; ?>
			</tbody>
		</table></div>
	<?php endif; ?>
</section>
