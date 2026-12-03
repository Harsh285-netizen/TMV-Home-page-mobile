<?php
/**
 * Admin GST invoices.
 *
 * @package BtaliDealerDistribution
 */

defined( 'ABSPATH' ) || exit;
$per       = 25;
$dealer_id = absint( Btali_DD_Admin_UI::get( 'dealer_id' ) );
$missing   = Btali_DD_Order_Manager::query( array( 'missing_invoice' => 1, 'dealer_id' => $dealer_id, 'per_page' => 100, 'orderby' => 'date', 'order' => 'asc' ) );
$res       = Btali_DD_Dealer_Invoice::query( array( 'dealer_id' => $dealer_id, 'search' => Btali_DD_Admin_UI::get( 's' ), 'page' => Btali_DD_Admin_UI::paged(), 'per_page' => $per ) );
$sla       = max( 1, Btali_DD_Settings::int( 'invoice_sla_days' ) );
?>
<p class="description"><?php esc_html_e( 'Dealers issue GST invoices under their own GSTIN and upload them as PDFs. Btali International never generates invoices for dealer sales. Files are stored outside the public uploads path and served only to the admin, the dealer and the order’s customer.', 'btali-dealer-distribution' ); ?></p>
<?php Btali_DD_Admin_UI::filters_open( 'btali-dd-invoices' ); ?>
<?php Btali_DD_Admin_UI::input( 's', __( 'Invoice or order number', 'btali-dealer-distribution' ) ); ?>
<?php Btali_DD_Admin_UI::select( 'dealer_id', Btali_DD_Admin_UI::dealer_options(), (string) $dealer_id, __( 'All dealers', 'btali-dealer-distribution' ) ); ?>
<?php Btali_DD_Admin_UI::filters_close( 'btali-dd-invoices', Btali_DD_Admin_UI::export_url( 'invoices' ) ); ?>

<h2><?php esc_html_e( 'Missing invoices', 'btali-dealer-distribution' ); ?> (<?php echo esc_html( (string) $missing['total'] ); ?>)</h2>
<table class="widefat striped btali-table">
	<thead><tr><th><?php esc_html_e( 'Order', 'btali-dealer-distribution' ); ?></th><th><?php esc_html_e( 'Dealer', 'btali-dealer-distribution' ); ?></th><th><?php esc_html_e( 'Accepted', 'btali-dealer-distribution' ); ?></th><th><?php esc_html_e( 'Status', 'btali-dealer-distribution' ); ?></th></tr></thead>
	<tbody>
	<?php if ( ! $missing['rows'] ) : ?><tr><td colspan="4"><?php esc_html_e( 'All accepted orders have invoices.', 'btali-dealer-distribution' ); ?></td></tr><?php endif; ?>
	<?php
	foreach ( $missing['rows'] as $o ) :
		$late = $o->accepted_at && strtotime( $o->accepted_at . ' UTC' ) < time() - $sla * DAY_IN_SECONDS;
		?>
		<tr class="<?php echo $late ? 'btali-row-warn' : ''; ?>"><td><?php echo Btali_DD_Admin_UI::order_link( (int) $o->order_id, '#' . $o->order_number ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></td><td><?php echo esc_html( $o->business_name ); ?></td><td><?php echo esc_html( Btali_DD_Utils::format_datetime( $o->accepted_at ) ); ?><?php echo $late ? ' <strong>' . esc_html__( 'overdue', 'btali-dealer-distribution' ) . '</strong>' : ''; ?></td><td><?php echo Btali_DD_Admin_UI::badge( $o->fulfilment_status, Btali_DD_Order_Manager::label( $o->fulfilment_status ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></td></tr>
	<?php endforeach; ?>
	</tbody>
</table>

<h2><?php esc_html_e( 'Uploaded invoices', 'btali-dealer-distribution' ); ?></h2>
<table class="widefat striped btali-table">
	<thead><tr><th><?php esc_html_e( 'Invoice no.', 'btali-dealer-distribution' ); ?></th><th><?php esc_html_e( 'Date', 'btali-dealer-distribution' ); ?></th><th><?php esc_html_e( 'Order', 'btali-dealer-distribution' ); ?></th><th><?php esc_html_e( 'Dealer', 'btali-dealer-distribution' ); ?></th><th><?php esc_html_e( 'Invoice amount', 'btali-dealer-distribution' ); ?></th><th><?php esc_html_e( 'Order total', 'btali-dealer-distribution' ); ?></th><th><?php esc_html_e( 'Version', 'btali-dealer-distribution' ); ?></th><th><?php esc_html_e( 'Uploaded', 'btali-dealer-distribution' ); ?></th><th></th></tr></thead>
	<tbody>
	<?php if ( ! $res['rows'] ) : ?><tr><td colspan="9"><?php esc_html_e( 'No invoices.', 'btali-dealer-distribution' ); ?></td></tr><?php endif; ?>
	<?php foreach ( $res['rows'] as $i ) : ?>
		<tr class="<?php echo abs( (float) $i->invoice_amount - (float) $i->order_total ) > 1 ? 'btali-row-warn' : ''; ?>">
			<td><?php echo esc_html( $i->invoice_number ); ?></td>
			<td><?php echo esc_html( (string) $i->invoice_date ); ?></td>
			<td><?php echo Btali_DD_Admin_UI::order_link( (int) $i->order_id, '#' . ( $i->order_number ? $i->order_number : $i->order_id ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></td>
			<td><?php echo esc_html( $i->business_name ); ?></td>
			<td><?php echo esc_html( Btali_DD_Utils::money( $i->invoice_amount ) ); ?></td>
			<td><?php echo esc_html( Btali_DD_Utils::money( $i->order_total ) ); ?></td>
			<td><?php echo esc_html( (string) $i->version ); ?></td>
			<td><?php echo esc_html( Btali_DD_Utils::format_datetime( $i->created_at ) ); ?></td>
			<td><a class="button button-small" href="<?php echo esc_url( Btali_DD_Dealer_Invoice::download_url( $i ) ); ?>"><?php esc_html_e( 'Download', 'btali-dealer-distribution' ); ?></a></td>
		</tr>
	<?php endforeach; ?>
	</tbody>
</table>
<?php Btali_DD_Admin_UI::pagination( $res['total'], $per ); ?>
