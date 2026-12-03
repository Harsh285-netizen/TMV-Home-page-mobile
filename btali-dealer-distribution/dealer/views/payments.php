<?php
/**
 * Dealer payments & settlements.
 *
 * @package BtaliDealerDistribution
 * @var object $dealer
 */

defined( 'ABSPATH' ) || exit;
$did      = (int) $dealer->id;
$provider = Btali_DD_Payment_Manager::active();
$sum      = Btali_DD_Reconciliation::dealer_summary( $did );
$paid     = Btali_DD_Order_Manager::query( array( 'dealer_id' => $did, 'payment_status' => 'paid', 'per_page' => 50 ) );
$status_l = array(
	'pending'    => __( 'Pending', 'btali-dealer-distribution' ),
	'created'    => __( 'Created', 'btali-dealer-distribution' ),
	'processing' => __( 'Processing', 'btali-dealer-distribution' ),
	'processed'  => __( 'Settled', 'btali-dealer-distribution' ),
	'failed'     => __( 'Failed', 'btali-dealer-distribution' ),
	'reversed'   => __( 'Reversed', 'btali-dealer-distribution' ),
);
?>
<?php if ( ! $provider->supports_transfers() ) : ?>
	<div class="bd-alert"><?php esc_html_e( 'Automatic online settlements are not active yet. Payments for your orders are currently settled offline by Btali International. Settlement details will appear here once online transfers are enabled.', 'btali-dealer-distribution' ); ?></div>
<?php elseif ( empty( $dealer->razorpay_account_id ) ) : ?>
	<div class="bd-alert bd-alert--warn"><?php esc_html_e( 'Your settlement account is not linked yet. Contact Btali International to complete payout onboarding.', 'btali-dealer-distribution' ); ?></div>
<?php endif; ?>

<section class="bd-cards">
	<div class="bd-card"><span class="bd-card__label"><?php esc_html_e( 'Paid orders value', 'btali-dealer-distribution' ); ?></span><span class="bd-card__value"><?php echo esc_html( Btali_DD_Utils::money( $sum['paid_orders_value'] ) ); ?></span></div>
	<div class="bd-card"><span class="bd-card__label"><?php esc_html_e( 'Settled to you', 'btali-dealer-distribution' ); ?></span><span class="bd-card__value"><?php echo esc_html( Btali_DD_Utils::money( $sum['settled'] ) ); ?></span></div>
	<div class="bd-card"><span class="bd-card__label"><?php esc_html_e( 'Pending settlement', 'btali-dealer-distribution' ); ?></span><span class="bd-card__value"><?php echo esc_html( Btali_DD_Utils::money( $sum['pending'] ) ); ?></span></div>
	<div class="bd-card<?php echo $sum['failed'] ? ' bd-card--warn' : ''; ?>"><span class="bd-card__label"><?php esc_html_e( 'Failed transfers', 'btali-dealer-distribution' ); ?></span><span class="bd-card__value"><?php echo esc_html( Btali_DD_Utils::money( $sum['failed'] ) ); ?></span></div>
</section>

<?php
if ( $provider->supports_transfers() ) :
	$transfers = Btali_DD_Reconciliation::transfers( $did, 100 );
	?>
	<section class="bd-panel">
		<div class="bd-panel__head"><h2><?php esc_html_e( 'Settlement transfers', 'btali-dealer-distribution' ); ?></h2></div>
		<?php if ( ! $transfers ) : ?>
			<div class="bd-empty"><p><?php esc_html_e( 'No transfers yet.', 'btali-dealer-distribution' ); ?></p></div>
		<?php else : ?>
			<div class="bd-table-wrap"><table class="bd-table">
				<thead><tr><th><?php esc_html_e( 'Order', 'btali-dealer-distribution' ); ?></th><th><?php esc_html_e( 'Amount', 'btali-dealer-distribution' ); ?></th><th><?php esc_html_e( 'Reversed', 'btali-dealer-distribution' ); ?></th><th><?php esc_html_e( 'Status', 'btali-dealer-distribution' ); ?></th><th><?php esc_html_e( 'On hold until', 'btali-dealer-distribution' ); ?></th><th><?php esc_html_e( 'Settled', 'btali-dealer-distribution' ); ?></th></tr></thead>
				<tbody>
				<?php foreach ( $transfers as $t ) : ?>
					<tr>
						<td data-label="<?php esc_attr_e( 'Order', 'btali-dealer-distribution' ); ?>">#<?php echo esc_html( (string) $t->order_id ); ?></td>
						<td data-label="<?php esc_attr_e( 'Amount', 'btali-dealer-distribution' ); ?>"><?php echo esc_html( Btali_DD_Utils::money( $t->amount / 100, $t->currency ) ); ?></td>
						<td data-label="<?php esc_attr_e( 'Reversed', 'btali-dealer-distribution' ); ?>"><?php echo esc_html( $t->reversed_amount ? Btali_DD_Utils::money( $t->reversed_amount / 100, $t->currency ) : '—' ); ?></td>
						<td data-label="<?php esc_attr_e( 'Status', 'btali-dealer-distribution' ); ?>"><?php echo Btali_DD_Dealer_Dashboard::pill( 'tr-' . $t->status, $status_l[ $t->status ] ?? $t->status ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></td>
						<td data-label="<?php esc_attr_e( 'On hold until', 'btali-dealer-distribution' ); ?>"><?php echo esc_html( $t->on_hold && $t->on_hold_until ? Btali_DD_Utils::format_datetime( $t->on_hold_until ) : '—' ); ?></td>
						<td data-label="<?php esc_attr_e( 'Settled', 'btali-dealer-distribution' ); ?>"><?php echo esc_html( Btali_DD_Utils::format_datetime( $t->settled_at ) ); ?></td>
					</tr>
				<?php endforeach; ?>
				</tbody>
			</table></div>
		<?php endif; ?>
	</section>
<?php endif; ?>

<section class="bd-panel">
	<div class="bd-panel__head"><h2><?php esc_html_e( 'Paid orders', 'btali-dealer-distribution' ); ?></h2></div>
	<?php if ( ! $paid['rows'] ) : ?>
		<div class="bd-empty"><p><?php esc_html_e( 'No verified payments yet. Cash-on-delivery orders are recorded as paid only when the administrator confirms collection.', 'btali-dealer-distribution' ); ?></p></div>
	<?php else : ?>
		<div class="bd-table-wrap"><table class="bd-table">
			<thead><tr><th><?php esc_html_e( 'Order', 'btali-dealer-distribution' ); ?></th><th><?php esc_html_e( 'Total', 'btali-dealer-distribution' ); ?></th><th><?php esc_html_e( 'Method', 'btali-dealer-distribution' ); ?></th><th><?php esc_html_e( 'Paid on', 'btali-dealer-distribution' ); ?></th></tr></thead>
			<tbody>
			<?php foreach ( $paid['rows'] as $o ) : ?>
				<tr>
					<td data-label="<?php esc_attr_e( 'Order', 'btali-dealer-distribution' ); ?>">#<?php echo esc_html( $o->order_number ); ?></td>
					<td data-label="<?php esc_attr_e( 'Total', 'btali-dealer-distribution' ); ?>"><?php echo esc_html( Btali_DD_Utils::money( $o->order_total, $o->currency ) ); ?></td>
					<td data-label="<?php esc_attr_e( 'Method', 'btali-dealer-distribution' ); ?>"><?php echo esc_html( $o->payment_method ); ?></td>
					<td data-label="<?php esc_attr_e( 'Paid on', 'btali-dealer-distribution' ); ?>"><?php echo esc_html( Btali_DD_Utils::format_datetime( $o->paid_at ) ); ?></td>
				</tr>
			<?php endforeach; ?>
			</tbody>
		</table></div>
	<?php endif; ?>
</section>
