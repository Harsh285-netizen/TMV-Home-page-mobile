<?php
/**
 * Admin support requests.
 *
 * @package BtaliDealerDistribution
 */

defined( 'ABSPATH' ) || exit;
global $wpdb;
$t      = Btali_DD_Database::table( 'support_tickets' );
$d      = Btali_DD_Database::table( 'dealers' );
$status = Btali_DD_Admin_UI::get( 'status', 'open' );
$where  = in_array( $status, array( 'open', 'answered', 'closed' ), true ) ? $wpdb->prepare( 'WHERE t.status = %s', $status ) : '';
$rows   = $wpdb->get_results( "SELECT t.*, d.business_name FROM {$t} t LEFT JOIN {$d} d ON d.id = t.dealer_id {$where} ORDER BY t.id DESC LIMIT 200" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQL.NotPrepared
$labels = array(
	'open'     => __( 'Open', 'btali-dealer-distribution' ),
	'answered' => __( 'Answered', 'btali-dealer-distribution' ),
	'closed'   => __( 'Closed', 'btali-dealer-distribution' ),
	'all'      => __( 'All', 'btali-dealer-distribution' ),
);
?>
<ul class="subsubsub">
	<?php foreach ( $labels as $k => $l ) : ?>
		<li><a class="<?php echo $status === $k ? 'current' : ''; ?>" href="<?php echo esc_url( Btali_DD_Admin_UI::url( 'btali-dd-support', array( 'status' => $k ) ) ); ?>"><?php echo esc_html( $l ); ?></a><?php echo 'all' !== $k ? ' |' : ''; ?></li>
	<?php endforeach; ?>
</ul>
<br class="clear">
<?php if ( ! $rows ) : ?><p><?php esc_html_e( 'No support requests.', 'btali-dealer-distribution' ); ?></p><?php endif; ?>
<?php foreach ( $rows as $r ) : ?>
	<div class="btali-box">
		<h3><?php echo esc_html( $r->subject ); ?> <?php echo Btali_DD_Admin_UI::badge( 'ticket-' . $r->status, $labels[ $r->status ] ?? $r->status ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></h3>
		<p class="description"><?php echo esc_html( ( $r->business_name ? $r->business_name : __( 'Unknown dealer', 'btali-dealer-distribution' ) ) . ' · ' . Btali_DD_Utils::format_datetime( $r->created_at ) ); ?><?php echo $r->order_id ? ' · ' . Btali_DD_Admin_UI::order_link( (int) $r->order_id ) : ''; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></p>
		<p><?php echo nl2br( esc_html( $r->message ) ); ?></p>
		<?php Btali_DD_Admin_UI::form_open( 'ticket_reply', array( 'ticket_id' => $r->id ) ); ?>
			<p><textarea name="admin_reply" rows="3" class="large-text" placeholder="<?php esc_attr_e( 'Reply to the dealer (emailed and shown in the portal)', 'btali-dealer-distribution' ); ?>"><?php echo esc_textarea( (string) $r->admin_reply ); ?></textarea></p>
			<p><?php Btali_DD_Admin_UI::select( 'status', array_slice( $labels, 0, 3, true ), $r->admin_reply ? $r->status : 'answered' ); ?> <button class="button button-primary" type="submit"><?php esc_html_e( 'Save', 'btali-dealer-distribution' ); ?></button></p>
		</form>
	</div>
<?php endforeach; ?>
