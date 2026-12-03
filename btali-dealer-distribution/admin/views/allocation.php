<?php
/**
 * Admin order allocation: unallocated orders and orders needing intervention.
 *
 * @package BtaliDealerDistribution
 */

defined( 'ABSPATH' ) || exit;
$issues  = Btali_DD_Order_Manager::query( array( 'status' => array( 'stock_issue', 'admin_intervention' ), 'per_page' => 100, 'order' => 'asc' ) );
$waiting = Btali_DD_Order_Manager::query( array( 'status' => array( 'new', 'awaiting_acceptance' ), 'per_page' => 100, 'order' => 'asc' ) );
// Recent open orders, minus those with an allocation row. Works on both HPOS and legacy order storage.
$recent_ids = wc_get_orders(
	array(
		'limit'   => 200,
		'orderby' => 'date',
		'order'   => 'DESC',
		'status'  => array( 'wc-pending', 'wc-processing', 'wc-on-hold' ),
		'return'  => 'ids',
	)
);
$unalloc = array();
if ( $recent_ids ) {
	global $wpdb;
	$alloc_t   = Btali_DD_Database::table( 'order_allocations' );
	$allocated = $wpdb->get_col( 'SELECT order_id FROM ' . $alloc_t . ' WHERE order_id IN (' . implode( ',', array_map( 'absint', $recent_ids ) ) . ')' ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- integers only.
	foreach ( array_slice( array_values( array_diff( $recent_ids, array_map( 'intval', $allocated ) ) ), 0, 50 ) as $uid ) {
		$o = wc_get_order( $uid );
		if ( $o ) {
			$unalloc[] = $o;
		}
	}
}
$active  = Btali_DD_Admin_UI::dealer_options( true );
$sla_h   = max( 1, Btali_DD_Settings::int( 'acceptance_sla_hours' ) );
$render  = static function ( $rows, $show_reason ) use ( $active, $sla_h ) {
	echo '<table class="widefat striped btali-table"><thead><tr><th>' . esc_html__( 'Order', 'btali-dealer-distribution' ) . '</th><th>' . esc_html__( 'Created', 'btali-dealer-distribution' ) . '</th><th>' . esc_html__( 'Dealer', 'btali-dealer-distribution' ) . '</th><th>' . esc_html__( 'PIN', 'btali-dealer-distribution' ) . '</th><th>' . esc_html__( 'Status', 'btali-dealer-distribution' ) . '</th>' . ( $show_reason ? '<th>' . esc_html__( 'Latest note', 'btali-dealer-distribution' ) . '</th>' : '' ) . '<th>' . esc_html__( 'Reassign', 'btali-dealer-distribution' ) . '</th></tr></thead><tbody>';
	if ( ! $rows ) {
		echo '<tr><td colspan="7">' . esc_html__( 'Nothing here.', 'btali-dealer-distribution' ) . '</td></tr>';
	}
	foreach ( $rows as $o ) {
		$late = strtotime( $o->created_at . ' UTC' ) < time() - $sla_h * HOUR_IN_SECONDS;
		echo '<tr' . ( $late && ! $show_reason ? ' class="btali-row-warn"' : '' ) . '><td>' . Btali_DD_Admin_UI::order_link( (int) $o->order_id, '#' . $o->order_number ) . ( $o->is_test ? ' ' . Btali_DD_Admin_UI::badge( 'test', 'TEST' ) : '' ) . '</td>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		echo '<td>' . esc_html( Btali_DD_Utils::format_datetime( $o->created_at ) ) . ( $late && ! $show_reason ? ' <strong>' . esc_html__( '(SLA exceeded)', 'btali-dealer-distribution' ) . '</strong>' : '' ) . '</td>';
		echo '<td>' . esc_html( $o->business_name ) . '</td><td>' . esc_html( $o->pincode ) . '</td>';
		echo '<td>' . Btali_DD_Admin_UI::badge( $o->fulfilment_status, Btali_DD_Order_Manager::label( $o->fulfilment_status ) ) . '</td>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		if ( $show_reason ) {
			$notes = wc_get_order_notes( array( 'order_id' => (int) $o->order_id, 'limit' => 1 ) );
			echo '<td><small>' . esc_html( $notes ? wp_html_excerpt( wp_strip_all_tags( $notes[0]->content ), 140, '…' ) : '' ) . '</small></td>';
		}
		echo '<td>';
		Btali_DD_Admin_UI::form_open( 'order_assign', array( 'order_id' => $o->order_id ), 'btali-inline' );
		Btali_DD_Admin_UI::select( 'dealer_id', $active, (string) $o->dealer_id );
		echo '<button class="button button-small" type="submit">' . esc_html__( 'Assign', 'btali-dealer-distribution' ) . '</button></form></td></tr>';
	}
	echo '</tbody></table>';
};
?>
<p class="description"><?php esc_html_e( 'Orders are allocated automatically to the dealer serving the verified PIN code at checkout. Use this page to resolve exceptions. Reassignment is possible until stock is committed (dispatch or verified payment).', 'btali-dealer-distribution' ); ?></p>

<h2><?php esc_html_e( 'Needs admin attention', 'btali-dealer-distribution' ); ?> (<?php echo esc_html( (string) $issues['total'] ); ?>)</h2>
<?php $render( $issues['rows'], true ); ?>

<h2><?php esc_html_e( 'Awaiting dealer acceptance', 'btali-dealer-distribution' ); ?> (<?php echo esc_html( (string) $waiting['total'] ); ?>)</h2>
<?php $render( $waiting['rows'], false ); ?>

<h2><?php esc_html_e( 'WooCommerce orders without a dealer', 'btali-dealer-distribution' ); ?></h2>
<p class="description"><?php esc_html_e( 'For example orders created in wp-admin, or placed before the plugin was activated.', 'btali-dealer-distribution' ); ?></p>
<table class="widefat striped btali-table">
	<thead><tr><th><?php esc_html_e( 'Order', 'btali-dealer-distribution' ); ?></th><th><?php esc_html_e( 'Date', 'btali-dealer-distribution' ); ?></th><th><?php esc_html_e( 'Shipping PIN', 'btali-dealer-distribution' ); ?></th><th><?php esc_html_e( 'Suggested dealer', 'btali-dealer-distribution' ); ?></th><th><?php esc_html_e( 'Allocate', 'btali-dealer-distribution' ); ?></th></tr></thead>
	<tbody>
	<?php if ( ! $unalloc ) : ?><tr><td colspan="5"><?php esc_html_e( 'None.', 'btali-dealer-distribution' ); ?></td></tr><?php endif; ?>
	<?php
	foreach ( $unalloc as $o ) :
		$pin  = Btali_DD_Utils::normalize_pincode( $o->get_shipping_postcode() ? $o->get_shipping_postcode() : $o->get_billing_postcode() );
		$sd   = Btali_DD_Utils::is_valid_pincode( $pin ) ? Btali_DD_Pincode_Manager::resolve_dealer( $pin ) : null;
		$sugg = $sd ? (int) $sd->id : 0;
		?>
		<tr>
			<td><a href="<?php echo esc_url( $o->get_edit_order_url() ); ?>">#<?php echo esc_html( $o->get_order_number() ); ?></a> <?php echo esc_html( wc_get_order_status_name( $o->get_status() ) ); ?></td>
			<td><?php echo esc_html( $o->get_date_created() ? $o->get_date_created()->date_i18n( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ) ) : '' ); ?></td>
			<td><?php echo esc_html( $pin ? $pin : '—' ); ?></td>
			<td><?php echo esc_html( $sugg ? ( $active[ $sugg ] ?? '' ) : __( 'No active dealer for this PIN', 'btali-dealer-distribution' ) ); ?></td>
			<td><?php Btali_DD_Admin_UI::form_open( 'order_assign', array( 'order_id' => $o->get_id() ), 'btali-inline' ); ?><?php Btali_DD_Admin_UI::select( 'dealer_id', $active, (string) $sugg, __( '— Select —', 'btali-dealer-distribution' ), array( 'required' => 'required' ) ); ?><button class="button button-small" type="submit"><?php esc_html_e( 'Allocate', 'btali-dealer-distribution' ); ?></button></form></td>
		</tr>
	<?php endforeach; ?>
	</tbody>
</table>
