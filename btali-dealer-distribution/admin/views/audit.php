<?php
/**
 * Admin audit log.
 *
 * @package BtaliDealerDistribution
 */

defined( 'ABSPATH' ) || exit;
$per  = 50;
$args = array(
	'dealer_id'   => absint( Btali_DD_Admin_UI::get( 'dealer_id' ) ),
	'object_type' => sanitize_key( Btali_DD_Admin_UI::get( 'object_type' ) ),
	'search'      => Btali_DD_Admin_UI::get( 's' ),
	'date_from'   => Btali_DD_Admin_UI::get_date( 'date_from' ),
	'date_to'     => Btali_DD_Admin_UI::get_date( 'date_to' ),
	'page'        => Btali_DD_Admin_UI::paged(),
	'per_page'    => $per,
);
$res  = Btali_DD_Audit_Log::query( $args );
$types = array( 'dealer' => 'dealer', 'order' => 'order', 'product' => 'product', 'pincode' => 'pincode', 'invoice' => 'invoice', 'ticket' => 'ticket', 'settings' => 'settings', 'report' => 'report', 'user' => 'user', 'webhook' => 'webhook' );
?>
<?php Btali_DD_Admin_UI::filters_open( 'btali-dd-audit' ); ?>
<?php Btali_DD_Admin_UI::input( 's', __( 'Action or details', 'btali-dealer-distribution' ) ); ?>
<?php Btali_DD_Admin_UI::select( 'dealer_id', Btali_DD_Admin_UI::dealer_options(), (string) $args['dealer_id'], __( 'All dealers', 'btali-dealer-distribution' ) ); ?>
<?php Btali_DD_Admin_UI::select( 'object_type', $types, $args['object_type'], __( 'All objects', 'btali-dealer-distribution' ) ); ?>
<label><?php esc_html_e( 'From', 'btali-dealer-distribution' ); ?> <input type="date" name="date_from" value="<?php echo esc_attr( $args['date_from'] ); ?>"></label>
<label><?php esc_html_e( 'To', 'btali-dealer-distribution' ); ?> <input type="date" name="date_to" value="<?php echo esc_attr( $args['date_to'] ); ?>"></label>
<?php Btali_DD_Admin_UI::filters_close( 'btali-dd-audit', Btali_DD_Admin_UI::export_url( 'audit', array( 'dealer_id' => $args['dealer_id'] ? (string) $args['dealer_id'] : '', 'date_from' => $args['date_from'], 'date_to' => $args['date_to'] ) ) ); ?>
<table class="widefat striped btali-table">
	<thead><tr><th><?php esc_html_e( 'Time', 'btali-dealer-distribution' ); ?></th><th><?php esc_html_e( 'Actor', 'btali-dealer-distribution' ); ?></th><th><?php esc_html_e( 'Action', 'btali-dealer-distribution' ); ?></th><th><?php esc_html_e( 'Object', 'btali-dealer-distribution' ); ?></th><th><?php esc_html_e( 'Dealer', 'btali-dealer-distribution' ); ?></th><th><?php esc_html_e( 'Details', 'btali-dealer-distribution' ); ?></th><th>IP</th></tr></thead>
	<tbody>
	<?php if ( ! $res['rows'] ) : ?><tr><td colspan="7"><?php esc_html_e( 'No entries.', 'btali-dealer-distribution' ); ?></td></tr><?php endif; ?>
	<?php
	foreach ( $res['rows'] as $l ) :
		$u = $l->user_id ? get_userdata( (int) $l->user_id ) : null;
		?>
		<tr>
			<td><?php echo esc_html( Btali_DD_Utils::format_datetime( $l->created_at ) ); ?></td>
			<td><?php echo esc_html( $l->actor_type . ( $u ? ': ' . $u->user_login : '' ) ); ?></td>
			<td><code><?php echo esc_html( $l->action ); ?></code></td>
			<td><?php echo 'order' === $l->object_type && $l->object_id ? Btali_DD_Admin_UI::order_link( (int) $l->object_id, 'order #' . $l->object_id ) : esc_html( $l->object_type . ( $l->object_id ? ' #' . $l->object_id : '' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></td>
			<td><?php echo $l->dealer_id ? esc_html( (string) $l->dealer_id ) : '—'; ?></td>
			<td><small class="btali-json"><?php echo esc_html( wp_html_excerpt( (string) $l->details, 300, '…' ) ); ?></small></td>
			<td><small><?php echo esc_html( $l->ip_address ); ?></small></td>
		</tr>
	<?php endforeach; ?>
	</tbody>
</table>
<?php Btali_DD_Admin_UI::pagination( $res['total'], $per ); ?>
