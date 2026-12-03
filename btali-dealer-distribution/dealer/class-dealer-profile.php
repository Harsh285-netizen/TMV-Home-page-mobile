<?php
/**
 * Dealer profile, support and notifications.
 *
 * @package BtaliDealerDistribution
 */

defined( 'ABSPATH' ) || exit;

/**
 * Profile edits are limited to contact fields; identity, GST/PAN, status and payment account IDs are admin-only.
 */
class Btali_DD_Dealer_Profile {

	/**
	 * Handle action.
	 *
	 * @param object $dealer Dealer.
	 * @param string $action profile|support|mark_read.
	 * @param array  $input  Input.
	 * @return array{0: true|WP_Error, 1: string}
	 */
	public static function handle( $dealer, $action, array $input ) {
		global $wpdb;
		switch ( $action ) {
			case 'profile':
				return array( Btali_DD_Dealer_Manager::update_profile_by_dealer( (int) $dealer->id, $input ), __( 'Profile updated.', 'btali-dealer-distribution' ) );

			case 'support':
				$subject  = sanitize_text_field( $input['subject'] ?? '' );
				$message  = sanitize_textarea_field( $input['message'] ?? '' );
				$order_id = absint( $input['order_id'] ?? 0 );
				if ( '' === $subject || '' === $message ) {
					return array( new WP_Error( 'required', __( 'Subject and message are required.', 'btali-dealer-distribution' ) ), '' );
				}
				if ( $order_id ) {
					$alloc = Btali_DD_Order_Allocation::get( $order_id );
					if ( ! $alloc || (int) $alloc->dealer_id !== (int) $dealer->id ) {
						$order_id = 0;
					}
				}
				$now = Btali_DD_Database::now();
				$wpdb->insert(
					Btali_DD_Database::table( 'support_tickets' ),
					array(
						'dealer_id'      => (int) $dealer->id,
						'user_id'        => get_current_user_id(),
						'order_id'       => $order_id,
						'requester_type' => 'dealer',
						'subject'        => substr( $subject, 0, 191 ),
						'message'        => $message,
						'status'         => 'open',
						'created_at'     => $now,
						'updated_at'     => $now,
					)
				);
				Btali_DD_Audit_Log::log( 'support.created', 'ticket', (int) $wpdb->insert_id, array( 'subject' => $subject ), (int) $dealer->id );
				Btali_DD_Notifications::notify(
					'admin_intervention',
					'admin',
					0,
					Btali_DD_Notifications::admin_email(),
					/* translators: 1: dealer, 2: subject */
					sprintf( __( 'Support request from %1$s: %2$s', 'btali-dealer-distribution' ), $dealer->business_name, $subject ),
					'<p>' . nl2br( esc_html( $message ) ) . '</p><p><a href="' . esc_url( admin_url( 'admin.php?page=btali-dd-support' ) ) . '">' . esc_html__( 'Open support requests', 'btali-dealer-distribution' ) . '</a></p>',
					$order_id
				);
				return array( true, __( 'Your request has been sent to Btali International.', 'btali-dealer-distribution' ) );

			case 'mark_read':
				Btali_DD_Notifications::mark_read( (int) $dealer->id );
				return array( true, __( 'Notifications marked as read.', 'btali-dealer-distribution' ) );
		}
		return array( new WP_Error( 'unknown', __( 'Unknown action.', 'btali-dealer-distribution' ) ), '' );
	}

	/**
	 * Tickets for a dealer.
	 *
	 * @param int $dealer_id Dealer.
	 * @return array
	 */
	public static function tickets( $dealer_id ) {
		global $wpdb;
		$t = Btali_DD_Database::table( 'support_tickets' );
		return $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$t} WHERE dealer_id = %d ORDER BY id DESC LIMIT 50", $dealer_id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	}
}
