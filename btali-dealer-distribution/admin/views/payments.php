<?php
/**
 * Admin payments: provider status and verified transactions.
 *
 * @package BtaliDealerDistribution
 */

defined( 'ABSPATH' ) || exit;
global $wpdb;
$tx       = Btali_DD_Database::table( 'payment_transactions' );
$per      = 50;
$paged    = Btali_DD_Admin_UI::paged();
$total    = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$tx}" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
$rows     = $wpdb->get_results( $wpdb->prepare( "SELECT id, event_key, order_id, provider, type, provider_payment_id, amount, currency, status, verified, created_by, created_at FROM {$tx} ORDER BY id DESC LIMIT %d OFFSET %d", $per, ( $paged - 1 ) * $per ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
$provider = Btali_DD_Payment_Manager::active();
$pending  = Btali_DD_Order_Manager::query( array( 'payment_status' => 'pending', 'is_test' => 0, 'per_page' => 50 ) );
?>
<div class="btali-cards">
	<div class="btali-card"><span class="btali-card__label"><?php esc_html_e( 'Active payment provider', 'btali-dealer-distribution' ); ?></span><span class="btali-card__value btali-card__value--sm"><?php echo esc_html( $provider->get_name() ); ?></span></div>
	<div class="btali-card"><span class="btali-card__label"><?php esc_html_e( 'Dealer transfers', 'btali-dealer-distribution' ); ?></span><span class="btali-card__value btali-card__value--sm"><?php echo $provider->supports_transfers() ? esc_html__( 'Enabled', 'btali-dealer-distribution' ) : esc_html__( 'Disabled', 'btali-dealer-distribution' ); ?></span></div>
	<div class="btali-card"><span class="btali-card__label"><?php esc_html_e( 'Unpaid real orders', 'btali-dealer-distribution' ); ?></span><span class="btali-card__value"><?php echo esc_html( (string) $pending['total'] ); ?></span></div>
</div>
<p class="description"><?php esc_html_e( 'An order is marked paid only from a verified source: a gateway that completes the WooCommerce payment, a signed provider webhook, or an administrator recording a verified offline payment. Cash-on-delivery and bank-transfer orders stay unpaid until recorded. Test orders can never be paid.', 'btali-dealer-distribution' ); ?></p>

<h2><?php esc_html_e( 'Unpaid orders', 'btali-dealer-distribution' ); ?></h2>
<table class="widefat striped btali-table">
	<thead><tr><th><?php esc_html_e( 'Order', 'btali-dealer-distribution' ); ?></th><th><?php esc_html_e( 'Dealer', 'btali-dealer-distribution' ); ?></th><th><?php esc_html_e( 'Method', 'btali-dealer-distribution' ); ?></th><th><?php esc_html_e( 'Total', 'btali-dealer-distribution' ); ?></th><th><?php esc_html_e( 'Fulfilment', 'btali-dealer-distribution' ); ?></th></tr></thead>
	<tbody>
	<?php if ( ! $pending['rows'] ) : ?><tr><td colspan="5"><?php esc_html_e( 'None.', 'btali-dealer-distribution' ); ?></td></tr><?php endif; ?>
	<?php foreach ( $pending['rows'] as $o ) : ?>
		<tr><td><?php echo Btali_DD_Admin_UI::order_link( (int) $o->order_id, '#' . $o->order_number ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></td><td><?php echo esc_html( $o->business_name ); ?></td><td><?php echo esc_html( $o->payment_method ); ?></td><td><?php echo esc_html( Btali_DD_Utils::money( $o->order_total, $o->currency ) ); ?></td><td><?php echo Btali_DD_Admin_UI::badge( $o->fulfilment_status, Btali_DD_Order_Manager::label( $o->fulfilment_status ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></td></tr>
	<?php endforeach; ?>
	</tbody>
</table>

<h2><?php esc_html_e( 'Payment events', 'btali-dealer-distribution' ); ?></h2>
<table class="widefat striped btali-table">
	<thead><tr><th><?php esc_html_e( 'Time', 'btali-dealer-distribution' ); ?></th><th><?php esc_html_e( 'Order', 'btali-dealer-distribution' ); ?></th><th><?php esc_html_e( 'Provider / type', 'btali-dealer-distribution' ); ?></th><th><?php esc_html_e( 'Reference', 'btali-dealer-distribution' ); ?></th><th><?php esc_html_e( 'Amount', 'btali-dealer-distribution' ); ?></th><th><?php esc_html_e( 'Status', 'btali-dealer-distribution' ); ?></th><th><?php esc_html_e( 'Verified', 'btali-dealer-distribution' ); ?></th></tr></thead>
	<tbody>
	<?php if ( ! $rows ) : ?><tr><td colspan="7"><?php esc_html_e( 'No payment events yet.', 'btali-dealer-distribution' ); ?></td></tr><?php endif; ?>
	<?php foreach ( $rows as $t ) : ?>
		<tr><td><?php echo esc_html( Btali_DD_Utils::format_datetime( $t->created_at ) ); ?></td><td><?php echo $t->order_id ? Btali_DD_Admin_UI::order_link( (int) $t->order_id ) : '—'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></td><td><?php echo esc_html( $t->provider . ' / ' . $t->type ); ?></td><td><code><?php echo esc_html( $t->provider_payment_id ); ?></code></td><td><?php echo esc_html( $t->amount ? Btali_DD_Utils::money( $t->amount / 100, $t->currency ) : '—' ); ?></td><td><?php echo esc_html( $t->status ); ?></td><td><?php echo $t->verified ? '✓' : '—'; ?></td></tr>
	<?php endforeach; ?>
	</tbody>
</table>
<?php Btali_DD_Admin_UI::pagination( $total, $per ); ?>
