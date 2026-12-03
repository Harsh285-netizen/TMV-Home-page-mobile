<?php
/**
 * Dealer order actions.
 *
 * @package BtaliDealerDistribution
 */

defined( 'ABSPATH' ) || exit;

/**
 * Every handler receives the dealer resolved from the logged-in user; the order is always re-checked against it.
 */
class Btali_DD_Dealer_Orders {

	/**
	 * Fulfilment action.
	 *
	 * @param object $dealer Dealer.
	 * @param array  $input  Input.
	 * @return array{0: true|WP_Error, 1: string}
	 */
	public static function handle_action( $dealer, array $input ) {
		$order_id = absint( $input['order_id'] ?? 0 );
		$action   = sanitize_key( $input['order_action'] ?? '' );
		$res      = Btali_DD_Order_Manager::dealer_action( (int) $dealer->id, $order_id, $action, $input );
		$msgs     = array(
			'accept'             => __( 'Order accepted. Stock is now held for this order.', 'btali-dealer-distribution' ),
			'start_processing'   => __( 'Order marked as processing.', 'btali-dealer-distribution' ),
			'ready_for_dispatch' => __( 'Order marked ready for dispatch.', 'btali-dealer-distribution' ),
			'dispatch'           => __( 'Order dispatched. The customer has been notified with tracking details.', 'btali-dealer-distribution' ),
			'deliver'            => __( 'Order marked as delivered.', 'btali-dealer-distribution' ),
			'report_stock_issue' => __( 'Stock issue reported to the administrator.', 'btali-dealer-distribution' ),
			'request_admin'      => __( 'The administrator has been asked to intervene.', 'btali-dealer-distribution' ),
		);
		return array( $res, $msgs[ $action ] ?? __( 'Saved.', 'btali-dealer-distribution' ) );
	}

	/**
	 * Invoice upload.
	 *
	 * @param object $dealer Dealer.
	 * @param array  $input  Input.
	 * @param array  $file   $_FILES entry.
	 * @return array
	 */
	public static function handle_invoice( $dealer, array $input, array $file ) {
		$res = Btali_DD_Dealer_Invoice::upload( (int) $dealer->id, absint( $input['order_id'] ?? 0 ), $file, $input );
		return array( is_wp_error( $res ) ? $res : true, __( 'GST invoice uploaded. The customer can now download it.', 'btali-dealer-distribution' ) );
	}

	/**
	 * Tracking update after dispatch.
	 *
	 * @param object $dealer Dealer.
	 * @param array  $input  Input.
	 * @return array
	 */
	public static function handle_tracking( $dealer, array $input ) {
		$order_id = absint( $input['order_id'] ?? 0 );
		$alloc    = Btali_DD_Order_Allocation::get( $order_id, true );
		if ( ! $alloc || (int) $alloc->dealer_id !== (int) $dealer->id ) {
			return array( new WP_Error( 'forbidden', __( 'Order not found.', 'btali-dealer-distribution' ) ), '' );
		}
		if ( ! in_array( $alloc->fulfilment_status, array( 'dispatched', 'ready_for_dispatch', 'invoice_uploaded', 'processing' ), true ) ) {
			return array( new WP_Error( 'state', __( 'Tracking can be updated only for orders being dispatched.', 'btali-dealer-distribution' ) ), '' );
		}
		$res = Btali_DD_Dispatch_Manager::save( $order_id, (int) $dealer->id, $input );
		return array( $res, __( 'Tracking details updated.', 'btali-dealer-distribution' ) );
	}

	/**
	 * Single order for a dealer, or null if it belongs to someone else.
	 *
	 * @param int $dealer_id Dealer.
	 * @param int $order_id  Order.
	 * @return array|null
	 */
	public static function get_for_dealer( $dealer_id, $order_id ) {
		$alloc = Btali_DD_Order_Allocation::get( $order_id, true );
		if ( ! $alloc || (int) $alloc->dealer_id !== (int) $dealer_id ) {
			return null;
		}
		return array(
			'alloc'    => $alloc,
			'order'    => wc_get_order( $order_id ),
			'items'    => Btali_DD_Order_Allocation::items( $order_id ),
			'invoice'  => Btali_DD_Dealer_Invoice::current( $order_id ),
			'dispatch' => Btali_DD_Dispatch_Manager::get( $order_id ),
		);
	}

	/**
	 * Dealer CSV export of their own orders (admin-post).
	 */
	public static function export() {
		$dealer = Btali_DD_Permissions::current_dealer();
		if ( ! $dealer ) {
			wp_die( esc_html__( 'Not allowed.', 'btali-dealer-distribution' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( 'btali_dd_dealer_export' );
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- verified above.
		$from = sanitize_text_field( wp_unslash( $_GET['date_from'] ?? '' ) );
		$to   = sanitize_text_field( wp_unslash( $_GET['date_to'] ?? '' ) );
		$type = sanitize_key( $_GET['type'] ?? 'orders' );
		// phpcs:enable
		$from = preg_match( '/^\d{4}-\d{2}-\d{2}$/', $from ) ? $from : '';
		$to   = preg_match( '/^\d{4}-\d{2}-\d{2}$/', $to ) ? $to : '';
		Btali_DD_Audit_Log::log( 'report.exported', 'report', 0, array( 'type' => $type ), (int) $dealer->id );
		if ( 'product_sales' === $type || 'inventory' === $type ) {
			$r = Btali_DD_Report_Manager::build(
				$type,
				array(
					'date_from'    => $from,
					'date_to'      => $to,
					'dealer_id'    => (int) $dealer->id,
					'include_test' => true,
				)
			);
			Btali_DD_Utils::send_csv( 'btali-' . $type . '-' . wp_date( 'Ymd' ) . '.csv', $r['headers'], $r['rows'] );
		}
		$res  = Btali_DD_Order_Manager::query(
			array(
				'dealer_id' => (int) $dealer->id,
				'date_from' => $from,
				'date_to'   => $to,
				'no_limit'  => true,
			)
		);
		$rows = array();
		foreach ( $res['rows'] as $o ) {
			$rows[] = array( $o->order_number, $o->customer_name, $o->customer_phone, $o->pincode, $o->order_subtotal, $o->order_tax, $o->order_total, Btali_DD_Order_Manager::label( $o->fulfilment_status ), $o->invoice_status, $o->courier_name, $o->tracking_number, $o->is_test ? 'yes' : 'no', Btali_DD_Utils::format_datetime( $o->created_at, 'Y-m-d H:i' ) );
		}
		Btali_DD_Utils::send_csv( 'btali-my-orders-' . wp_date( 'Ymd' ) . '.csv', array( 'Order', 'Customer', 'Phone', 'PIN', 'Subtotal', 'Tax', 'Total', 'Status', 'Invoice', 'Courier', 'Tracking', 'Test', 'Created' ), $rows );
	}
}
