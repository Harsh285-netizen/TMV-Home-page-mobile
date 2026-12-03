<?php
/**
 * Admin dealer settlements & reconciliation.
 *
 * @package BtaliDealerDistribution
 */

defined( 'ABSPATH' ) || exit;
$provider  = Btali_DD_Payment_Manager::active();
$dealer_id = absint( Btali_DD_Admin_UI::get( 'dealer_id' ) );
$args      = array(
	'dealer_id'   => $dealer_id,
	'date_from'   => Btali_DD_Admin_UI::get_date( 'date_from' ),
	'date_to'     => Btali_DD_Admin_UI::get_date( 'date_to' ),
	'issues_only' => Btali_DD_Admin_UI::get( 'issues' ),
);
$rows      = Btali_DD_Reconciliation::rows( $args );
$labels    = Btali_DD_Reconciliation::issue_labels();
?>
<?php if ( ! $provider->supports_transfers() ) : ?>
	<div class="notice notice-warning inline"><p><?php esc_html_e( 'Razorpay Route is not enabled, so no automatic dealer transfers are created. Paid orders below are listed for offline settlement. See docs/razorpay-route-integration.md before enabling.', 'btali-dealer-distribution' ); ?></p></div>
<?php endif; ?>
<?php Btali_DD_Admin_UI::filters_open( 'btali-dd-settlements' ); ?>
<?php Btali_DD_Admin_UI::select( 'dealer_id', Btali_DD_Admin_UI::dealer_options(), (string) $dealer_id, __( 'All dealers', 'btali-dealer-distribution' ) ); ?>
<label><?php esc_html_e( 'Paid from', 'btali-dealer-distribution' ); ?> <input type="date" name="date_from" value="<?php echo esc_attr( $args['date_from'] ); ?>"></label>
<label><?php esc_html_e( 'to', 'btali-dealer-distribution' ); ?> <input type="date" name="date_to" value="<?php echo esc_attr( $args['date_to'] ); ?>"></label>
<label><input type="checkbox" name="issues" value="1" <?php checked( (bool) $args['issues_only'] ); ?>> <?php esc_html_e( 'Only rows with issues', 'btali-dealer-distribution' ); ?></label>
<?php Btali_DD_Admin_UI::filters_close( 'btali-dd-settlements', Btali_DD_Admin_UI::export_url( 'reconciliation', array( 'dealer_id' => $dealer_id ? (string) $dealer_id : '', 'date_from' => $args['date_from'], 'date_to' => $args['date_to'] ) ) ); ?>

<table class="widefat striped btali-table">
	<thead><tr><th><?php esc_html_e( 'Order', 'btali-dealer-distribution' ); ?></th><th><?php esc_html_e( 'Dealer', 'btali-dealer-distribution' ); ?></th><th><?php esc_html_e( 'Order total', 'btali-dealer-distribution' ); ?></th><th><?php esc_html_e( 'Payment', 'btali-dealer-distribution' ); ?></th><th><?php esc_html_e( 'Expected transfer', 'btali-dealer-distribution' ); ?></th><th><?php esc_html_e( 'Transfer', 'btali-dealer-distribution' ); ?></th><th><?php esc_html_e( 'Status', 'btali-dealer-distribution' ); ?></th><th><?php esc_html_e( 'Issues', 'btali-dealer-distribution' ); ?></th><th><?php esc_html_e( 'Actions', 'btali-dealer-distribution' ); ?></th></tr></thead>
	<tbody>
	<?php if ( ! $rows ) : ?><tr><td colspan="9"><?php esc_html_e( 'No paid orders in this range.', 'btali-dealer-distribution' ); ?></td></tr><?php endif; ?>
	<?php foreach ( $rows as $r ) : ?>
		<tr class="<?php echo $r->issues ? 'btali-row-warn' : ''; ?>">
			<td><?php echo Btali_DD_Admin_UI::order_link( (int) $r->order_id, '#' . $r->order_number ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></td>
			<td><?php echo esc_html( $r->business_name ); ?></td>
			<td><?php echo esc_html( Btali_DD_Utils::money( $r->order_total ) ); ?></td>
			<td><?php echo esc_html( $r->payment_status ); ?><br><small><?php echo esc_html( Btali_DD_Utils::format_datetime( $r->paid_at ) ); ?></small></td>
			<td><?php echo null === $r->expected_transfer ? '—' : esc_html( Btali_DD_Utils::money( $r->expected_transfer / 100 ) ); ?></td>
			<td><?php echo $r->transfer_row ? esc_html( Btali_DD_Utils::money( $r->transfer_amount / 100 ) ) . '<br><code>' . esc_html( (string) $r->transfer_id ) . '</code>' : '—'; ?><?php echo $r->reversed_amount ? '<br><small>' . esc_html__( 'reversed', 'btali-dealer-distribution' ) . ' ' . esc_html( Btali_DD_Utils::money( $r->reversed_amount / 100 ) ) . '</small>' : ''; ?></td>
			<td><?php echo esc_html( (string) $r->transfer_status ); ?><?php echo $r->last_error ? '<br><small>' . esc_html( wp_html_excerpt( (string) $r->last_error, 120, '…' ) ) . '</small>' : ''; ?></td>
			<td><?php echo esc_html( implode( ', ', array_map( static function ( $i ) use ( $labels ) { return $labels[ $i ] ?? $i; }, $r->issues ) ) ); ?></td>
			<td>
				<?php if ( $provider->supports_transfers() && 'paid' === $r->payment_status && ( ! $r->transfer_row || 'failed' === $r->transfer_status ) ) : ?>
					<?php Btali_DD_Admin_UI::form_open( 'transfer_retry', array( 'order_id' => $r->order_id ), 'btali-inline' ); ?><button class="button button-small" type="submit"><?php echo $r->transfer_row ? esc_html__( 'Retry', 'btali-dealer-distribution' ) : esc_html__( 'Create transfer', 'btali-dealer-distribution' ); ?></button></form>
				<?php endif; ?>
				<?php if ( $provider->supports_transfers() && $r->transfer_id && (int) $r->reversed_amount < (int) $r->transfer_amount ) : ?>
					<?php Btali_DD_Admin_UI::form_open( 'transfer_reverse', array( 'transfer_row' => $r->transfer_row ), 'btali-inline' ); ?><input type="number" step="0.01" min="0" name="amount" placeholder="<?php esc_attr_e( 'full', 'btali-dealer-distribution' ); ?>" style="width:80px"><button class="button button-small button-link-delete" type="submit" data-btali-confirm><?php esc_html_e( 'Reverse', 'btali-dealer-distribution' ); ?></button></form>
				<?php endif; ?>
			</td>
		</tr>
	<?php endforeach; ?>
	</tbody>
</table>
