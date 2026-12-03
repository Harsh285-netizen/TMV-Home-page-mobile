<?php
/**
 * Admin dispatch monitoring.
 *
 * @package BtaliDealerDistribution
 */

defined( 'ABSPATH' ) || exit;
$dealer_id = absint( Btali_DD_Admin_UI::get( 'dealer_id' ) );
$sla       = max( 1, Btali_DD_Settings::int( 'dispatch_sla_days' ) );
$delayed   = Btali_DD_Order_Manager::query( array( 'delayed' => 1, 'dealer_id' => $dealer_id, 'per_page' => 200, 'orderby' => 'date', 'order' => 'asc' ) );
$transit   = Btali_DD_Order_Manager::query( array( 'status' => array( 'dispatched' ), 'dealer_id' => $dealer_id, 'per_page' => 200, 'orderby' => 'date', 'order' => 'asc' ) );
$table     = static function ( $rows, $transit_mode ) {
	echo '<table class="widefat striped btali-table"><thead><tr><th>' . esc_html__( 'Order', 'btali-dealer-distribution' ) . '</th><th>' . esc_html__( 'Dealer', 'btali-dealer-distribution' ) . '</th><th>' . esc_html__( 'PIN', 'btali-dealer-distribution' ) . '</th><th>' . esc_html__( 'Accepted', 'btali-dealer-distribution' ) . '</th><th>' . ( $transit_mode ? esc_html__( 'Courier / tracking', 'btali-dealer-distribution' ) : esc_html__( 'Status', 'btali-dealer-distribution' ) ) . '</th><th>' . esc_html__( 'Days', 'btali-dealer-distribution' ) . '</th></tr></thead><tbody>';
	if ( ! $rows ) {
		echo '<tr><td colspan="6">' . esc_html__( 'None.', 'btali-dealer-distribution' ) . '</td></tr>';
	}
	foreach ( $rows as $o ) {
		$from = $transit_mode ? ( $o->dispatched_at ? $o->dispatched_at : $o->accepted_at ) : $o->accepted_at;
		$days = $from ? round( ( time() - strtotime( $from . ' UTC' ) ) / DAY_IN_SECONDS, 1 ) : 0;
		echo '<tr><td>' . Btali_DD_Admin_UI::order_link( (int) $o->order_id, '#' . $o->order_number ) . '</td><td>' . esc_html( $o->business_name ) . '</td><td>' . esc_html( $o->pincode ) . '</td><td>' . esc_html( Btali_DD_Utils::format_datetime( $o->accepted_at ) ) . '</td><td>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		if ( $transit_mode ) {
			echo $o->tracking_url ? '<a href="' . esc_url( $o->tracking_url ) . '" target="_blank" rel="noopener noreferrer">' . esc_html( $o->courier_name . ' ' . $o->tracking_number ) . '</a>' : esc_html( $o->courier_name . ' ' . $o->tracking_number );
		} else {
			echo Btali_DD_Admin_UI::badge( $o->fulfilment_status, Btali_DD_Order_Manager::label( $o->fulfilment_status ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		}
		echo '</td><td>' . esc_html( (string) $days ) . '</td></tr>';
	}
	echo '</tbody></table>';
};
?>
<?php Btali_DD_Admin_UI::filters_open( 'btali-dd-dispatch' ); ?>
<?php Btali_DD_Admin_UI::select( 'dealer_id', Btali_DD_Admin_UI::dealer_options(), (string) $dealer_id, __( 'All dealers', 'btali-dealer-distribution' ) ); ?>
<?php Btali_DD_Admin_UI::filters_close( 'btali-dd-dispatch', Btali_DD_Admin_UI::export_url( 'dispatch_delays', array( 'dealer_id' => $dealer_id ? (string) $dealer_id : '' ) ) ); ?>
<h2><?php echo esc_html( sprintf( /* translators: %d days */ __( 'Not dispatched within %d days of acceptance', 'btali-dealer-distribution' ), $sla ) ); ?> (<?php echo esc_html( (string) $delayed['total'] ); ?>)</h2>
<?php $table( $delayed['rows'], false ); ?>
<h2><?php esc_html_e( 'In transit', 'btali-dealer-distribution' ); ?> (<?php echo esc_html( (string) $transit['total'] ); ?>)</h2>
<?php $table( $transit['rows'], true ); ?>
