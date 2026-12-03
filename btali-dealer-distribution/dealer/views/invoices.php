<?php
/**
 * Dealer GST invoices.
 *
 * @package BtaliDealerDistribution
 * @var object $dealer
 */

defined( 'ABSPATH' ) || exit;
// phpcs:disable WordPress.Security.NonceVerification.Recommended
$pg = max( 1, absint( $_GET['pg'] ?? 1 ) );
$s  = isset( $_GET['s'] ) ? sanitize_text_field( wp_unslash( $_GET['s'] ) ) : '';
// phpcs:enable
$did     = (int) $dealer->id;
$per     = 20;
$pending = Btali_DD_Order_Manager::query( array( 'dealer_id' => $did, 'missing_invoice' => 1, 'per_page' => 50 ) );
$res     = Btali_DD_Dealer_Invoice::query( array( 'dealer_id' => $did, 'search' => $s, 'page' => $pg, 'per_page' => $per ) );
?>
<section class="bd-panel">
	<div class="bd-panel__head"><h2><?php esc_html_e( 'Awaiting invoice upload', 'btali-dealer-distribution' ); ?></h2></div>
	<?php if ( ! $pending['rows'] ) : ?>
		<div class="bd-empty"><p><?php esc_html_e( 'No accepted orders are waiting for an invoice.', 'btali-dealer-distribution' ); ?></p></div>
	<?php else : ?>
		<div class="bd-table-wrap"><table class="bd-table">
			<thead><tr><th><?php esc_html_e( 'Order', 'btali-dealer-distribution' ); ?></th><th><?php esc_html_e( 'Customer', 'btali-dealer-distribution' ); ?></th><th><?php esc_html_e( 'Total', 'btali-dealer-distribution' ); ?></th><th><?php esc_html_e( 'Accepted', 'btali-dealer-distribution' ); ?></th><th></th></tr></thead>
			<tbody>
			<?php foreach ( $pending['rows'] as $o ) : ?>
				<tr>
					<td data-label="<?php esc_attr_e( 'Order', 'btali-dealer-distribution' ); ?>">#<?php echo esc_html( $o->order_number ); ?></td>
					<td data-label="<?php esc_attr_e( 'Customer', 'btali-dealer-distribution' ); ?>"><?php echo esc_html( $o->customer_name ); ?></td>
					<td data-label="<?php esc_attr_e( 'Total', 'btali-dealer-distribution' ); ?>"><?php echo esc_html( Btali_DD_Utils::money( $o->order_total, $o->currency ) ); ?></td>
					<td data-label="<?php esc_attr_e( 'Accepted', 'btali-dealer-distribution' ); ?>"><?php echo esc_html( Btali_DD_Utils::format_datetime( $o->accepted_at ) ); ?></td>
					<td><a class="bd-btn bd-btn--small bd-btn--primary" href="<?php echo esc_url( Btali_DD_Dealer_Dashboard::url( 'orders', array( 'order' => $o->order_id ) ) . '#invoice' ); ?>"><?php esc_html_e( 'Upload', 'btali-dealer-distribution' ); ?></a></td>
				</tr>
			<?php endforeach; ?>
			</tbody>
		</table></div>
	<?php endif; ?>
</section>

<section class="bd-panel">
	<div class="bd-panel__head"><h2><?php esc_html_e( 'Uploaded invoices', 'btali-dealer-distribution' ); ?></h2>
		<form method="get" action="<?php echo esc_url( Btali_DD_Dealer_Dashboard::url( 'invoices' ) ); ?>" class="bd-search-inline" role="search">
			<?php if ( ! get_option( 'permalink_structure' ) ) : ?><input type="hidden" name="btali_portal" value="dashboard"><input type="hidden" name="btali_tab" value="invoices"><?php endif; ?>
			<label class="screen-reader-text" for="inv-q"><?php esc_html_e( 'Search invoices', 'btali-dealer-distribution' ); ?></label>
			<input id="inv-q" type="search" name="s" value="<?php echo esc_attr( $s ); ?>" placeholder="<?php esc_attr_e( 'Invoice or order no.', 'btali-dealer-distribution' ); ?>">
		</form>
	</div>
	<?php if ( ! $res['rows'] ) : ?>
		<div class="bd-empty"><p><?php esc_html_e( 'No invoices uploaded yet.', 'btali-dealer-distribution' ); ?></p></div>
	<?php else : ?>
		<div class="bd-table-wrap"><table class="bd-table">
			<thead><tr><th><?php esc_html_e( 'Invoice no.', 'btali-dealer-distribution' ); ?></th><th><?php esc_html_e( 'Date', 'btali-dealer-distribution' ); ?></th><th><?php esc_html_e( 'Order', 'btali-dealer-distribution' ); ?></th><th><?php esc_html_e( 'Amount', 'btali-dealer-distribution' ); ?></th><th><?php esc_html_e( 'Version', 'btali-dealer-distribution' ); ?></th><th></th></tr></thead>
			<tbody>
			<?php foreach ( $res['rows'] as $i ) : ?>
				<tr>
					<td data-label="<?php esc_attr_e( 'Invoice no.', 'btali-dealer-distribution' ); ?>"><?php echo esc_html( $i->invoice_number ); ?></td>
					<td data-label="<?php esc_attr_e( 'Date', 'btali-dealer-distribution' ); ?>"><?php echo esc_html( $i->invoice_date ? date_i18n( get_option( 'date_format' ), strtotime( $i->invoice_date ) ) : '—' ); ?></td>
					<td data-label="<?php esc_attr_e( 'Order', 'btali-dealer-distribution' ); ?>"><a href="<?php echo esc_url( Btali_DD_Dealer_Dashboard::url( 'orders', array( 'order' => $i->order_id ) ) ); ?>">#<?php echo esc_html( $i->order_number ? $i->order_number : $i->order_id ); ?></a></td>
					<td data-label="<?php esc_attr_e( 'Amount', 'btali-dealer-distribution' ); ?>"><?php echo esc_html( Btali_DD_Utils::money( $i->invoice_amount ) ); ?></td>
					<td data-label="<?php esc_attr_e( 'Version', 'btali-dealer-distribution' ); ?>"><?php echo esc_html( (string) $i->version ); ?></td>
					<td><a class="bd-btn bd-btn--small" href="<?php echo esc_url( Btali_DD_Dealer_Invoice::download_url( $i ) ); ?>"><?php esc_html_e( 'Download', 'btali-dealer-distribution' ); ?></a></td>
				</tr>
			<?php endforeach; ?>
			</tbody>
		</table></div>
		<?php Btali_DD_Dealer_Dashboard::pagination( $res['total'], $per, $pg, 'invoices', array_filter( array( 's' => $s ) ) ); ?>
	<?php endif; ?>
</section>
