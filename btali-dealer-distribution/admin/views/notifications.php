<?php
/**
 * Admin notification log.
 *
 * @package BtaliDealerDistribution
 */

defined( 'ABSPATH' ) || exit;
global $wpdb;
$t      = Btali_DD_Database::table( 'notifications' );
$per    = 50;
$paged  = Btali_DD_Admin_UI::paged();
$status = Btali_DD_Admin_UI::get( 'status' );
$event  = Btali_DD_Admin_UI::get( 'event' );
$where  = array( '1=1' );
$vals   = array();
if ( in_array( $status, array( 'queued', 'sending', 'sent', 'failed' ), true ) ) {
	$where[] = 'status = %s';
	$vals[]  = $status;
}
$events = array_map(
	static function ( $e ) {
		return $e[0] . ' (' . $e[1] . ')';
	},
	Btali_DD_Notifications::events()
);
if ( isset( $events[ $event ] ) ) {
	$where[] = 'event = %s';
	$vals[]  = $event;
}
$w = implode( ' AND ', $where );
// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQL.NotPrepared
$total = (int) $wpdb->get_var( $vals ? $wpdb->prepare( "SELECT COUNT(*) FROM {$t} WHERE {$w}", $vals ) : "SELECT COUNT(*) FROM {$t} WHERE {$w}" );
$rows  = $wpdb->get_results( $wpdb->prepare( "SELECT id, event, recipient_type, recipient_address, channel, subject, order_id, status, error, created_at, sent_at FROM {$t} WHERE {$w} ORDER BY id DESC LIMIT %d OFFSET %d", array_merge( $vals, array( $per, ( $paged - 1 ) * $per ) ) ) );
// phpcs:enable
?>
<p class="description"><?php esc_html_e( 'Emails are queued and sent in the background. Dealers also see their notifications in the portal. Enable or disable events in Settings.', 'btali-dealer-distribution' ); ?></p>
<?php Btali_DD_Admin_UI::filters_open( 'btali-dd-notifications' ); ?>
<?php Btali_DD_Admin_UI::select( 'status', array( 'queued' => 'queued', 'sending' => 'sending', 'sent' => 'sent', 'failed' => 'failed' ), $status, __( 'Any status', 'btali-dealer-distribution' ) ); ?>
<?php Btali_DD_Admin_UI::select( 'event', $events, $event, __( 'All events', 'btali-dealer-distribution' ) ); ?>
<?php Btali_DD_Admin_UI::filters_close( 'btali-dd-notifications' ); ?>
<table class="widefat striped btali-table">
	<thead><tr><th><?php esc_html_e( 'Created', 'btali-dealer-distribution' ); ?></th><th><?php esc_html_e( 'Event', 'btali-dealer-distribution' ); ?></th><th><?php esc_html_e( 'To', 'btali-dealer-distribution' ); ?></th><th><?php esc_html_e( 'Channel', 'btali-dealer-distribution' ); ?></th><th><?php esc_html_e( 'Subject', 'btali-dealer-distribution' ); ?></th><th><?php esc_html_e( 'Order', 'btali-dealer-distribution' ); ?></th><th><?php esc_html_e( 'Status', 'btali-dealer-distribution' ); ?></th><th></th></tr></thead>
	<tbody>
	<?php if ( ! $rows ) : ?><tr><td colspan="8"><?php esc_html_e( 'No notifications.', 'btali-dealer-distribution' ); ?></td></tr><?php endif; ?>
	<?php foreach ( $rows as $n ) : ?>
		<tr class="<?php echo 'failed' === $n->status ? 'btali-row-warn' : ''; ?>">
			<td><?php echo esc_html( Btali_DD_Utils::format_datetime( $n->created_at ) ); ?></td>
			<td><?php echo esc_html( $events[ $n->event ] ?? $n->event ); ?></td>
			<td><?php echo esc_html( $n->recipient_type . ': ' . $n->recipient_address ); ?></td>
			<td><?php echo esc_html( $n->channel ); ?></td>
			<td><?php echo esc_html( $n->subject ); ?></td>
			<td><?php echo $n->order_id ? Btali_DD_Admin_UI::order_link( (int) $n->order_id ) : '—'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></td>
			<td><?php echo esc_html( $n->status ); ?><?php echo $n->error ? '<br><small>' . esc_html( $n->error ) . '</small>' : ''; ?></td>
			<td><?php if ( in_array( $n->status, array( 'failed', 'sent' ), true ) && 'email' === $n->channel ) : ?><?php Btali_DD_Admin_UI::form_open( 'notification_resend', array( 'notification_id' => $n->id ), 'btali-inline' ); ?><button class="button button-small" type="submit"><?php esc_html_e( 'Resend', 'btali-dealer-distribution' ); ?></button></form><?php endif; ?></td>
		</tr>
	<?php endforeach; ?>
	</tbody>
</table>
<?php Btali_DD_Admin_UI::pagination( $total, $per ); ?>
