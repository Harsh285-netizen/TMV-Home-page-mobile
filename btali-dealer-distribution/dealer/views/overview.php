<?php
/**
 * Dealer overview.
 *
 * @package BtaliDealerDistribution
 * @var object $dealer
 */

defined( 'ABSPATH' ) || exit;
$did      = (int) $dealer->id;
$counts   = Btali_DD_Order_Manager::status_counts( $did );
$totals   = Btali_DD_Report_Manager::totals( $did );
$low      = Btali_DD_Inventory_Manager::low_stock_count( $did );
$recent   = Btali_DD_Order_Manager::query( array( 'dealer_id' => $did, 'per_page' => 6 ) );
$notes    = Btali_DD_Notifications::for_dealer( $did, 15 );
$provider = Btali_DD_Payment_Manager::active();
$cards    = array(
	array( __( 'Total orders', 'btali-dealer-distribution' ), number_format_i18n( $totals['orders'] ), 'orders', array() ),
	array( __( 'New orders', 'btali-dealer-distribution' ), number_format_i18n( $counts['new'] + $counts['awaiting_acceptance'] ), 'orders', array( 'status' => 'awaiting_acceptance' ), 'accent' ),
	array( __( 'Awaiting acceptance', 'btali-dealer-distribution' ), number_format_i18n( $counts['awaiting_acceptance'] ), 'orders', array( 'status' => 'awaiting_acceptance' ) ),
	array( __( 'Processing', 'btali-dealer-distribution' ), number_format_i18n( $counts['accepted'] + $counts['processing'] + $counts['invoice_uploaded'] + $counts['ready_for_dispatch'] ), 'dispatch', array() ),
	array( __( 'Dispatched', 'btali-dealer-distribution' ), number_format_i18n( $counts['dispatched'] ), 'orders', array( 'status' => 'dispatched' ) ),
	array( __( 'Delivered', 'btali-dealer-distribution' ), number_format_i18n( $counts['delivered'] ), 'orders', array( 'status' => 'delivered' ) ),
	array( __( 'Low-stock products', 'btali-dealer-distribution' ), number_format_i18n( $low ), 'inventory', array( 'stock' => 'low_or_out' ), $low ? 'warn' : '' ),
	array( __( 'Total sales value', 'btali-dealer-distribution' ), Btali_DD_Utils::money( $totals['sales'] ), 'reports', array() ),
	array( __( 'Pending invoice uploads', 'btali-dealer-distribution' ), number_format_i18n( $totals['pending_invoices'] ), 'invoices', array(), $totals['pending_invoices'] ? 'warn' : '' ),
);
if ( $provider->supports_transfers() ) {
	$sum     = Btali_DD_Reconciliation::dealer_summary( $did );
	$cards[] = array( __( 'Pending settlement', 'btali-dealer-distribution' ), Btali_DD_Utils::money( $sum['pending'] ), 'payments', array() );
}
?>
<section class="bd-cards" aria-label="<?php esc_attr_e( 'Summary', 'btali-dealer-distribution' ); ?>">
	<?php foreach ( $cards as $c ) : ?>
		<a class="bd-card<?php echo ! empty( $c[4] ) ? ' bd-card--' . esc_attr( $c[4] ) : ''; ?>" href="<?php echo esc_url( Btali_DD_Dealer_Dashboard::url( $c[2], $c[3] ) ); ?>">
			<span class="bd-card__label"><?php echo esc_html( $c[0] ); ?></span>
			<span class="bd-card__value"><?php echo esc_html( $c[1] ); ?></span>
		</a>
	<?php endforeach; ?>
</section>

<div class="bd-grid-2">
	<section class="bd-panel">
		<div class="bd-panel__head"><h2><?php esc_html_e( 'Recent orders', 'btali-dealer-distribution' ); ?></h2><a href="<?php echo esc_url( Btali_DD_Dealer_Dashboard::url( 'orders' ) ); ?>"><?php esc_html_e( 'View all', 'btali-dealer-distribution' ); ?></a></div>
		<?php if ( ! $recent['rows'] ) : ?>
			<div class="bd-empty"><p><?php esc_html_e( 'No orders yet. New orders for your PIN codes will appear here.', 'btali-dealer-distribution' ); ?></p></div>
		<?php else : ?>
			<div class="bd-table-wrap"><table class="bd-table">
				<thead><tr><th><?php esc_html_e( 'Order', 'btali-dealer-distribution' ); ?></th><th><?php esc_html_e( 'Customer', 'btali-dealer-distribution' ); ?></th><th><?php esc_html_e( 'Total', 'btali-dealer-distribution' ); ?></th><th><?php esc_html_e( 'Status', 'btali-dealer-distribution' ); ?></th></tr></thead>
				<tbody>
				<?php foreach ( $recent['rows'] as $o ) : ?>
					<tr>
						<td data-label="<?php esc_attr_e( 'Order', 'btali-dealer-distribution' ); ?>"><a href="<?php echo esc_url( Btali_DD_Dealer_Dashboard::url( 'orders', array( 'order' => $o->order_id ) ) ); ?>">#<?php echo esc_html( $o->order_number ); ?></a><?php echo $o->is_test ? ' <span class="bd-pill bd-pill--test">TEST</span>' : ''; ?></td>
						<td data-label="<?php esc_attr_e( 'Customer', 'btali-dealer-distribution' ); ?>"><?php echo esc_html( $o->customer_name ); ?></td>
						<td data-label="<?php esc_attr_e( 'Total', 'btali-dealer-distribution' ); ?>"><?php echo esc_html( Btali_DD_Utils::money( $o->order_total, $o->currency ) ); ?></td>
						<td data-label="<?php esc_attr_e( 'Status', 'btali-dealer-distribution' ); ?>"><?php echo Btali_DD_Dealer_Dashboard::pill( $o->fulfilment_status, Btali_DD_Order_Manager::label( $o->fulfilment_status ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></td>
					</tr>
				<?php endforeach; ?>
				</tbody>
			</table></div>
		<?php endif; ?>
	</section>

	<section class="bd-panel" id="bd-notifications">
		<div class="bd-panel__head"><h2><?php esc_html_e( 'Notifications', 'btali-dealer-distribution' ); ?></h2>
			<?php if ( $unread ) : ?>
				<form method="post"><?php Btali_DD_Dealer_Dashboard::form_fields( 'mark_read' ); ?><button class="bd-link" type="submit"><?php esc_html_e( 'Mark all read', 'btali-dealer-distribution' ); ?></button></form>
			<?php endif; ?>
		</div>
		<?php if ( ! $notes ) : ?>
			<div class="bd-empty"><p><?php esc_html_e( 'You are all caught up.', 'btali-dealer-distribution' ); ?></p></div>
		<?php else : ?>
			<ul class="bd-feed">
				<?php foreach ( $notes as $n ) : ?>
					<li class="bd-feed__item<?php echo $n->is_read ? '' : ' is-unread'; ?>">
						<?php if ( $n->order_id ) : ?>
							<a href="<?php echo esc_url( Btali_DD_Dealer_Dashboard::url( 'orders', array( 'order' => $n->order_id ) ) ); ?>"><?php echo esc_html( $n->subject ); ?></a>
						<?php else : ?>
							<span><?php echo esc_html( $n->subject ); ?></span>
						<?php endif; ?>
						<time><?php echo esc_html( Btali_DD_Utils::format_datetime( $n->created_at ) ); ?></time>
					</li>
				<?php endforeach; ?>
			</ul>
		<?php endif; ?>
	</section>
</div>
