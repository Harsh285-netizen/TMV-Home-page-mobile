<?php
/**
 * Dealer reports.
 *
 * @package BtaliDealerDistribution
 * @var object $dealer
 */

defined( 'ABSPATH' ) || exit;
// phpcs:disable WordPress.Security.NonceVerification.Recommended
$from = isset( $_GET['date_from'] ) && preg_match( '/^\d{4}-\d{2}-\d{2}$/', wp_unslash( $_GET['date_from'] ) ) ? sanitize_text_field( wp_unslash( $_GET['date_from'] ) ) : wp_date( 'Y-m-01' );
$to   = isset( $_GET['date_to'] ) && preg_match( '/^\d{4}-\d{2}-\d{2}$/', wp_unslash( $_GET['date_to'] ) ) ? sanitize_text_field( wp_unslash( $_GET['date_to'] ) ) : wp_date( 'Y-m-d' );
// phpcs:enable
$did   = (int) $dealer->id;
$args  = array( 'date_from' => $from, 'date_to' => $to, 'dealer_id' => $did );
$sales = Btali_DD_Report_Manager::build( 'dealer_sales', $args );
$prod  = Btali_DD_Report_Manager::build( 'product_sales', $args );
$perf  = Btali_DD_Report_Manager::build( 'fulfilment', $args );
$s     = $sales['rows'][0] ?? array();
$p     = $perf['rows'][0] ?? array();
$exp   = static function ( $type ) use ( $from, $to ) {
	return wp_nonce_url( add_query_arg( array( 'action' => 'btali_dd_dealer_export', 'type' => $type, 'date_from' => $from, 'date_to' => $to ), admin_url( 'admin-post.php' ) ), 'btali_dd_dealer_export' );
};
?>
<form class="bd-filters" method="get" action="<?php echo esc_url( Btali_DD_Dealer_Dashboard::url( 'reports' ) ); ?>">
	<?php if ( ! get_option( 'permalink_structure' ) ) : ?><input type="hidden" name="btali_portal" value="dashboard"><input type="hidden" name="btali_tab" value="reports"><?php endif; ?>
	<div class="bd-field"><label for="r-from"><?php esc_html_e( 'From', 'btali-dealer-distribution' ); ?></label><input id="r-from" type="date" name="date_from" value="<?php echo esc_attr( $from ); ?>"></div>
	<div class="bd-field"><label for="r-to"><?php esc_html_e( 'To', 'btali-dealer-distribution' ); ?></label><input id="r-to" type="date" name="date_to" value="<?php echo esc_attr( $to ); ?>"></div>
	<div class="bd-filters__actions"><button class="bd-btn bd-btn--primary" type="submit"><?php esc_html_e( 'Apply', 'btali-dealer-distribution' ); ?></button></div>
</form>
<p class="bd-muted"><?php esc_html_e( 'Test orders are excluded from these figures.', 'btali-dealer-distribution' ); ?></p>

<section class="bd-cards">
	<div class="bd-card"><span class="bd-card__label"><?php esc_html_e( 'Orders', 'btali-dealer-distribution' ); ?></span><span class="bd-card__value"><?php echo esc_html( number_format_i18n( (int) ( $s['orders'] ?? 0 ) ) ); ?></span></div>
	<div class="bd-card"><span class="bd-card__label"><?php esc_html_e( 'Sales (incl. tax)', 'btali-dealer-distribution' ); ?></span><span class="bd-card__value"><?php echo esc_html( Btali_DD_Utils::money( $s['total'] ?? 0 ) ); ?></span></div>
	<div class="bd-card"><span class="bd-card__label"><?php esc_html_e( 'Delivered', 'btali-dealer-distribution' ); ?></span><span class="bd-card__value"><?php echo esc_html( number_format_i18n( (int) ( $p['delivered'] ?? 0 ) ) ); ?></span></div>
	<div class="bd-card"><span class="bd-card__label"><?php esc_html_e( 'Avg hours to accept', 'btali-dealer-distribution' ); ?></span><span class="bd-card__value"><?php echo esc_html( isset( $p['avg_hours_to_accept'] ) && null !== $p['avg_hours_to_accept'] ? $p['avg_hours_to_accept'] : '—' ); ?></span></div>
	<div class="bd-card"><span class="bd-card__label"><?php esc_html_e( 'Avg hours to dispatch', 'btali-dealer-distribution' ); ?></span><span class="bd-card__value"><?php echo esc_html( isset( $p['avg_hours_to_dispatch'] ) && null !== $p['avg_hours_to_dispatch'] ? $p['avg_hours_to_dispatch'] : '—' ); ?></span></div>
</section>

<section class="bd-panel">
	<div class="bd-panel__head"><h2><?php esc_html_e( 'Product-wise sales', 'btali-dealer-distribution' ); ?></h2><a class="bd-btn bd-btn--small" href="<?php echo esc_url( $exp( 'product_sales' ) ); ?>"><?php esc_html_e( 'Export CSV', 'btali-dealer-distribution' ); ?></a></div>
	<?php if ( ! $prod['rows'] ) : ?>
		<div class="bd-empty"><p><?php esc_html_e( 'No sales in this period.', 'btali-dealer-distribution' ); ?></p></div>
	<?php else : ?>
		<div class="bd-table-wrap"><table class="bd-table">
			<thead><tr><th><?php esc_html_e( 'Product', 'btali-dealer-distribution' ); ?></th><th><?php esc_html_e( 'SKU', 'btali-dealer-distribution' ); ?></th><th><?php esc_html_e( 'Units', 'btali-dealer-distribution' ); ?></th><th><?php esc_html_e( 'Net sales', 'btali-dealer-distribution' ); ?></th><th><?php esc_html_e( 'Orders', 'btali-dealer-distribution' ); ?></th></tr></thead>
			<tbody>
			<?php foreach ( $prod['rows'] as $r ) : ?>
				<tr>
					<td data-label="<?php esc_attr_e( 'Product', 'btali-dealer-distribution' ); ?>"><?php echo esc_html( $r['product_name'] ); ?></td>
					<td data-label="<?php esc_attr_e( 'SKU', 'btali-dealer-distribution' ); ?>"><?php echo esc_html( $r['sku'] ? $r['sku'] : '—' ); ?></td>
					<td data-label="<?php esc_attr_e( 'Units', 'btali-dealer-distribution' ); ?>"><?php echo esc_html( (string) $r['qty'] ); ?></td>
					<td data-label="<?php esc_attr_e( 'Net sales', 'btali-dealer-distribution' ); ?>"><?php echo esc_html( Btali_DD_Utils::money( $r['net'] ) ); ?></td>
					<td data-label="<?php esc_attr_e( 'Orders', 'btali-dealer-distribution' ); ?>"><?php echo esc_html( (string) $r['orders'] ); ?></td>
				</tr>
			<?php endforeach; ?>
			</tbody>
		</table></div>
	<?php endif; ?>
</section>

<section class="bd-panel">
	<div class="bd-panel__head"><h2><?php esc_html_e( 'Downloads', 'btali-dealer-distribution' ); ?></h2></div>
	<div class="bd-actions">
		<a class="bd-btn" href="<?php echo esc_url( $exp( 'orders' ) ); ?>"><?php esc_html_e( 'Orders (CSV)', 'btali-dealer-distribution' ); ?></a>
		<a class="bd-btn" href="<?php echo esc_url( $exp( 'product_sales' ) ); ?>"><?php esc_html_e( 'Product sales (CSV)', 'btali-dealer-distribution' ); ?></a>
		<a class="bd-btn" href="<?php echo esc_url( $exp( 'inventory' ) ); ?>"><?php esc_html_e( 'Current inventory (CSV)', 'btali-dealer-distribution' ); ?></a>
	</div>
</section>
