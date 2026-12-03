<?php
/**
 * Dispatch & tracking.
 *
 * @package BtaliDealerDistribution
 */

defined( 'ABSPATH' ) || exit;

/**
 * Courier/tracking records per order (one row per order).
 */
class Btali_DD_Dispatch_Manager {

	/**
	 * Dispatch row.
	 *
	 * @param int $order_id Order.
	 * @return object|null
	 */
	public static function get( $order_id ) {
		global $wpdb;
		$t   = Btali_DD_Database::table( 'dispatch_details' );
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$t} WHERE order_id = %d", $order_id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		return $row ? $row : null;
	}

	/**
	 * Validate a Y-m-d date string.
	 *
	 * @param string $date Date.
	 * @return string|null
	 */
	private static function clean_date( $date ) {
		$date = sanitize_text_field( (string) $date );
		if ( '' === $date ) {
			return null;
		}
		$dt = DateTime::createFromFormat( 'Y-m-d', $date );
		return ( $dt && $dt->format( 'Y-m-d' ) === $date ) ? $date : null;
	}

	/**
	 * Save dispatch details (create or update). Ownership must already be verified by the caller.
	 *
	 * @param int   $order_id  Order.
	 * @param int   $dealer_id Dealer.
	 * @param array $raw       Raw input (unslashed).
	 * @return true|WP_Error
	 */
	public static function save( $order_id, $dealer_id, array $raw ) {
		global $wpdb;
		$courier  = sanitize_text_field( $raw['courier_name'] ?? '' );
		$tracking = preg_replace( '/[^A-Za-z0-9\-\/ ]/', '', sanitize_text_field( $raw['tracking_number'] ?? '' ) );
		$url      = esc_url_raw( trim( (string) ( $raw['tracking_url'] ?? '' ) ), array( 'http', 'https' ) );
		$dispatch = self::clean_date( $raw['dispatch_date'] ?? '' );
		$eta      = self::clean_date( $raw['estimated_delivery'] ?? '' );
		$remarks  = sanitize_textarea_field( $raw['remarks'] ?? '' );

		if ( '' === $courier || '' === $tracking ) {
			return new WP_Error( 'required', __( 'Courier company and tracking number are required.', 'btali-dealer-distribution' ) );
		}
		if ( ! $dispatch ) {
			$dispatch = wp_date( 'Y-m-d' );
		}
		if ( $eta && $eta < $dispatch ) {
			return new WP_Error( 'eta', __( 'Estimated delivery cannot be before the dispatch date.', 'btali-dealer-distribution' ) );
		}
		$t        = Btali_DD_Database::table( 'dispatch_details' );
		$now      = Btali_DD_Database::now();
		$existing = self::get( $order_id );
		$data     = array(
			'dealer_id'          => (int) $dealer_id,
			'courier_name'       => substr( $courier, 0, 100 ),
			'tracking_number'    => substr( $tracking, 0, 100 ),
			'tracking_url'       => substr( $url, 0, 500 ),
			'dispatch_date'      => $dispatch,
			'estimated_delivery' => $eta,
			'remarks'            => $remarks,
			'updated_by'         => get_current_user_id(),
			'updated_at'         => $now,
		);
		if ( $existing ) {
			$wpdb->update( $t, $data, array( 'order_id' => (int) $order_id ) );
		} else {
			$data['order_id']   = (int) $order_id;
			$data['created_at'] = $now;
			$wpdb->insert( $t, $data );
		}
		$order = wc_get_order( $order_id );
		if ( $order ) {
			$order->add_order_note(
				/* translators: 1: courier, 2: tracking number */
				sprintf( __( 'Shipment details: %1$s, tracking %2$s.', 'btali-dealer-distribution' ), $courier, $tracking ),
				0
			);
		}
		Btali_DD_Audit_Log::log( $existing ? 'dispatch.updated' : 'dispatch.created', 'order', $order_id, array( 'courier' => $courier, 'tracking' => $tracking ), $dealer_id );
		do_action( 'btali_dd_tracking_updated', (int) $order_id, (bool) $existing );
		return true;
	}

	/**
	 * Record the delivery date.
	 *
	 * @param int    $order_id Order.
	 * @param string $date     Y-m-d (defaults to today).
	 */
	public static function mark_delivered( $order_id, $date = '' ) {
		global $wpdb;
		$date = self::clean_date( $date );
		$wpdb->update(
			Btali_DD_Database::table( 'dispatch_details' ),
			array(
				'delivered_date' => $date ? $date : wp_date( 'Y-m-d' ),
				'updated_at'     => Btali_DD_Database::now(),
			),
			array( 'order_id' => (int) $order_id )
		);
	}
}
