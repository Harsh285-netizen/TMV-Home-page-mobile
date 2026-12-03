<?php
/**
 * Dealer fulfilment workflow.
 *
 * @package BtaliDealerDistribution
 */

defined( 'ABSPATH' ) || exit;

/**
 * Fulfilment status is deliberately separate from the WooCommerce order/payment status.
 */
class Btali_DD_Order_Manager {

	/**
	 * Status labels.
	 *
	 * @return array
	 */
	public static function statuses() {
		return array(
			'new'                 => __( 'New Order', 'btali-dealer-distribution' ),
			'awaiting_acceptance' => __( 'Awaiting Dealer Acceptance', 'btali-dealer-distribution' ),
			'accepted'            => __( 'Accepted by Dealer', 'btali-dealer-distribution' ),
			'processing'          => __( 'Processing', 'btali-dealer-distribution' ),
			'invoice_uploaded'    => __( 'Invoice Uploaded', 'btali-dealer-distribution' ),
			'ready_for_dispatch'  => __( 'Ready for Dispatch', 'btali-dealer-distribution' ),
			'dispatched'          => __( 'Dispatched', 'btali-dealer-distribution' ),
			'delivered'           => __( 'Delivered', 'btali-dealer-distribution' ),
			'cancelled'           => __( 'Cancelled', 'btali-dealer-distribution' ),
			'stock_issue'         => __( 'Stock Issue', 'btali-dealer-distribution' ),
			'admin_intervention'  => __( 'Admin Intervention Required', 'btali-dealer-distribution' ),
		);
	}

	/**
	 * Payment status labels.
	 *
	 * @return array
	 */
	public static function payment_statuses() {
		return array(
			'pending'  => __( 'Payment Pending', 'btali-dealer-distribution' ),
			'test'     => __( 'Test Order – No Payment', 'btali-dealer-distribution' ),
			'paid'     => __( 'Paid (Verified)', 'btali-dealer-distribution' ),
			'failed'   => __( 'Payment Failed', 'btali-dealer-distribution' ),
			'refunded' => __( 'Refunded', 'btali-dealer-distribution' ),
		);
	}

	/**
	 * Label for a status.
	 *
	 * @param string $status Key.
	 * @return string
	 */
	public static function label( $status ) {
		$all = self::statuses();
		return $all[ $status ] ?? $status;
	}

	/**
	 * Dealer-allowed transitions: action => [from statuses, to status].
	 *
	 * @return array
	 */
	public static function dealer_actions() {
		return array(
			'accept'             => array( array( 'new', 'awaiting_acceptance' ), 'accepted' ),
			'start_processing'   => array( array( 'accepted' ), 'processing' ),
			'ready_for_dispatch' => array( array( 'processing', 'invoice_uploaded', 'accepted' ), 'ready_for_dispatch' ),
			'dispatch'           => array( array( 'ready_for_dispatch', 'invoice_uploaded', 'processing' ), 'dispatched' ),
			'deliver'            => array( array( 'dispatched' ), 'delivered' ),
			'report_stock_issue' => array( array( 'new', 'awaiting_acceptance', 'accepted', 'processing', 'invoice_uploaded', 'ready_for_dispatch' ), 'stock_issue' ),
			'request_admin'      => array( array( 'new', 'awaiting_acceptance', 'accepted', 'processing', 'invoice_uploaded', 'ready_for_dispatch', 'dispatched', 'stock_issue' ), 'admin_intervention' ),
		);
	}

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'woocommerce_order_status_changed', array( __CLASS__, 'on_wc_status_changed' ), 20, 4 );
	}

	/**
	 * Low-level status write with timestamps, order note, audit and action hook.
	 *
	 * @param int    $order_id Order.
	 * @param string $status   New status.
	 * @param string $note     Note.
	 * @param bool   $force    Skip "same status" short-circuit.
	 * @return bool
	 */
	public static function set_fulfilment_status( $order_id, $status, $note = '', $force = false ) {
		global $wpdb;
		$alloc = Btali_DD_Order_Allocation::get( $order_id, true );
		if ( ! $alloc || ! isset( self::statuses()[ $status ] ) ) {
			return false;
		}
		$old = $alloc->fulfilment_status;
		if ( $old === $status && ! $force ) {
			return true;
		}
		$now  = Btali_DD_Database::now();
		$data = array(
			'fulfilment_status' => $status,
			'updated_at'        => $now,
		);
		$ts   = array(
			'accepted'   => 'accepted_at',
			'dispatched' => 'dispatched_at',
			'delivered'  => 'delivered_at',
			'cancelled'  => 'cancelled_at',
		);
		if ( isset( $ts[ $status ] ) && empty( $alloc->{$ts[ $status ]} ) ) {
			$data[ $ts[ $status ] ] = $now;
		}
		// Optimistic concurrency: only move from the status we read.
		$updated = $wpdb->update(
			Btali_DD_Database::table( 'order_allocations' ),
			$data,
			array(
				'order_id'          => (int) $order_id,
				'fulfilment_status' => $old,
			)
		);
		if ( ! $updated ) {
			return false;
		}
		Btali_DD_Order_Allocation::forget( $order_id );
		$order = wc_get_order( $order_id );
		if ( $order ) {
			/* translators: 1: old status, 2: new status */
			$msg = sprintf( __( 'Dealer fulfilment status: %1$s → %2$s.', 'btali-dealer-distribution' ), self::label( $old ), self::label( $status ) );
			$order->add_order_note( $note ? $msg . ' ' . $note : $msg );
		}
		Btali_DD_Audit_Log::log(
			'order.status.' . $status,
			'order',
			$order_id,
			array(
				'from' => $old,
				'note' => $note,
			),
			(int) $alloc->dealer_id
		);
		do_action( 'btali_dd_fulfilment_status_changed', (int) $order_id, $status, $old, $note );
		return true;
	}

	/**
	 * Perform a dealer action with ownership and transition checks.
	 *
	 * @param int    $dealer_id Dealer (resolved server-side from the logged-in user).
	 * @param int    $order_id  Order.
	 * @param string $action    Action key.
	 * @param array  $input     Extra input (note, dispatch fields).
	 * @return true|WP_Error
	 */
	public static function dealer_action( $dealer_id, $order_id, $action, array $input = array() ) {
		$alloc = Btali_DD_Order_Allocation::get( $order_id, true );
		if ( ! $alloc || (int) $alloc->dealer_id !== (int) $dealer_id ) {
			return new WP_Error( 'forbidden', __( 'Order not found.', 'btali-dealer-distribution' ) );
		}
		$actions = self::dealer_actions();
		if ( ! isset( $actions[ $action ] ) ) {
			return new WP_Error( 'action', __( 'Unknown action.', 'btali-dealer-distribution' ) );
		}
		list( $from, $to ) = $actions[ $action ];
		if ( ! in_array( $alloc->fulfilment_status, $from, true ) ) {
			return new WP_Error( 'transition', sprintf( /* translators: %s status */ __( 'This action is not available while the order is "%s".', 'btali-dealer-distribution' ), self::label( $alloc->fulfilment_status ) ) );
		}
		$note = sanitize_textarea_field( $input['note'] ?? '' );

		switch ( $action ) {
			case 'accept':
				$hold = Btali_DD_Stock_Reservation::ensure_order_hold( $order_id, true );
				if ( is_wp_error( $hold ) ) {
					return new WP_Error( 'stock', __( 'Your stock for this order is no longer sufficient. Update your inventory or report a stock issue.', 'btali-dealer-distribution' ) );
				}
				break;
			case 'ready_for_dispatch':
			case 'dispatch':
				if ( Btali_DD_Settings::bool( 'require_invoice_before_dispatch' ) && 'uploaded' !== $alloc->invoice_status ) {
					return new WP_Error( 'invoice', __( 'Upload the GST invoice for this order first.', 'btali-dealer-distribution' ) );
				}
				if ( 'dispatch' === $action ) {
					$saved = Btali_DD_Dispatch_Manager::save( $order_id, $dealer_id, $input );
					if ( is_wp_error( $saved ) ) {
						return $saved;
					}
					$commit = Btali_DD_Stock_Reservation::commit_order( $order_id, 'dispatch' );
					if ( is_wp_error( $commit ) ) {
						self::set_fulfilment_status( $order_id, 'stock_issue', __( 'Stock could not be confirmed at dispatch.', 'btali-dealer-distribution' ) );
						return new WP_Error( 'stock', __( 'Stock could not be confirmed for this order. The administrator has been notified.', 'btali-dealer-distribution' ) );
					}
				}
				break;
			case 'deliver':
				if ( ! Btali_DD_Settings::bool( 'dealer_can_mark_delivered' ) ) {
					return new WP_Error( 'forbidden', __( 'Delivery confirmation is handled by the administrator.', 'btali-dealer-distribution' ) );
				}
				Btali_DD_Dispatch_Manager::mark_delivered( $order_id, $input['delivered_date'] ?? '' );
				break;
			case 'report_stock_issue':
			case 'request_admin':
				if ( '' === trim( $note ) ) {
					return new WP_Error( 'note', __( 'Please describe the issue for the administrator.', 'btali-dealer-distribution' ) );
				}
				break;
		}

		if ( ! self::set_fulfilment_status( $order_id, $to, $note ) ) {
			return new WP_Error( 'conflict', __( 'The order was updated by someone else. Please reload and try again.', 'btali-dealer-distribution' ) );
		}
		if ( 'delivered' === $to ) {
			self::maybe_complete_wc_order( $order_id );
		}
		return true;
	}

	/**
	 * Admin status override (any status) with side-effects.
	 *
	 * @param int    $order_id Order.
	 * @param string $status   Status.
	 * @param string $note     Note.
	 * @return true|WP_Error
	 */
	public static function admin_set_status( $order_id, $status, $note = '' ) {
		if ( ! isset( self::statuses()[ $status ] ) ) {
			return new WP_Error( 'status', __( 'Invalid status.', 'btali-dealer-distribution' ) );
		}
		if ( 'cancelled' === $status ) {
			Btali_DD_Stock_Reservation::release_order( $order_id, true );
		} elseif ( in_array( $status, array( 'dispatched', 'delivered' ), true ) ) {
			Btali_DD_Stock_Reservation::commit_order( $order_id, 'admin' );
		} elseif ( in_array( $status, array( 'accepted', 'processing', 'ready_for_dispatch' ), true ) ) {
			Btali_DD_Stock_Reservation::ensure_order_hold( $order_id, true );
		}
		if ( 'delivered' === $status ) {
			Btali_DD_Dispatch_Manager::mark_delivered( $order_id, '' );
		}
		self::set_fulfilment_status( $order_id, $status, $note ? '[' . __( 'Admin', 'btali-dealer-distribution' ) . '] ' . $note : '', true );
		if ( 'delivered' === $status ) {
			self::maybe_complete_wc_order( $order_id );
		}
		return true;
	}

	/**
	 * Mark WooCommerce order completed on delivery, only when payment is verified (never for test/unpaid orders).
	 *
	 * @param int $order_id Order.
	 */
	public static function maybe_complete_wc_order( $order_id ) {
		$alloc = Btali_DD_Order_Allocation::get( $order_id, true );
		if ( ! $alloc || 'paid' !== $alloc->payment_status || ! Btali_DD_Settings::bool( 'complete_wc_order_on_delivery' ) ) {
			return;
		}
		$order = wc_get_order( $order_id );
		if ( $order && ! $order->has_status( array( 'completed', 'cancelled', 'refunded' ) ) ) {
			$order->update_status( 'completed', __( 'Delivered by dealer.', 'btali-dealer-distribution' ) );
		}
	}

	/**
	 * Mirror WooCommerce cancellations/refunds/failures into the fulfilment layer.
	 *
	 * @param int      $order_id Order.
	 * @param string   $from     Old WC status.
	 * @param string   $to       New WC status.
	 * @param WC_Order $order    Order.
	 */
	public static function on_wc_status_changed( $order_id, $from, $to, $order ) {
		$alloc = Btali_DD_Order_Allocation::get( $order_id, true );
		if ( ! $alloc ) {
			return;
		}
		if ( in_array( $to, array( 'cancelled', 'failed', 'refunded' ), true ) && 'cancelled' !== $alloc->fulfilment_status ) {
			Btali_DD_Stock_Reservation::release_order( $order_id, true );
			if ( 'refunded' === $to ) {
				Btali_DD_Payment_Manager::set_payment_status( $order_id, 'refunded' );
			} elseif ( 'failed' === $to && 'test' !== $alloc->payment_status ) {
				Btali_DD_Payment_Manager::set_payment_status( $order_id, 'failed' );
			}
			/* translators: %s: WooCommerce status */
			self::set_fulfilment_status( $order_id, 'cancelled', sprintf( __( 'WooCommerce order status changed to %s.', 'btali-dealer-distribution' ), wc_get_order_status_name( $to ) ) );
		}
	}

	/**
	 * Orders listing (admin + dealer).
	 *
	 * @param array $args dealer_id, status, payment_status, search, date_from, date_to, is_test, orderby, order, page, per_page, delayed, missing_invoice.
	 * @return array{rows: array, total: int}
	 */
	public static function query( array $args ) {
		global $wpdb;
		$a       = Btali_DD_Database::table( 'order_allocations' );
		$d       = Btali_DD_Database::table( 'dealers' );
		$dp      = Btali_DD_Database::table( 'dispatch_details' );
		$where   = array( '1=1' );
		$vals    = array();
		if ( ! empty( $args['dealer_id'] ) ) {
			$where[] = 'a.dealer_id = %d';
			$vals[]  = (int) $args['dealer_id'];
		}
		if ( ! empty( $args['status'] ) ) {
			$statuses = array_intersect( (array) $args['status'], array_keys( self::statuses() ) );
			if ( $statuses ) {
				$where[] = 'a.fulfilment_status IN (' . implode( ',', array_fill( 0, count( $statuses ), '%s' ) ) . ')';
				$vals    = array_merge( $vals, array_values( $statuses ) );
			}
		}
		if ( ! empty( $args['payment_status'] ) ) {
			$where[] = 'a.payment_status = %s';
			$vals[]  = $args['payment_status'];
		}
		if ( isset( $args['is_test'] ) && '' !== $args['is_test'] ) {
			$where[] = 'a.is_test = %d';
			$vals[]  = (int) $args['is_test'];
		}
		if ( ! empty( $args['search'] ) ) {
			$like    = '%' . $wpdb->esc_like( $args['search'] ) . '%';
			$where[] = '(a.order_number LIKE %s OR a.customer_name LIKE %s OR a.customer_email LIKE %s OR a.customer_phone LIKE %s OR a.pincode LIKE %s OR dp.tracking_number LIKE %s)';
			array_push( $vals, $like, $like, $like, $like, $like, $like );
		}
		if ( ! empty( $args['date_from'] ) ) {
			$where[] = 'a.created_at >= %s';
			$vals[]  = get_gmt_from_date( $args['date_from'] . ' 00:00:00' );
		}
		if ( ! empty( $args['date_to'] ) ) {
			$where[] = 'a.created_at <= %s';
			$vals[]  = get_gmt_from_date( $args['date_to'] . ' 23:59:59' );
		}
		if ( ! empty( $args['delayed'] ) ) {
			$where[] = "a.fulfilment_status IN ('accepted','processing','invoice_uploaded','ready_for_dispatch') AND a.accepted_at < %s";
			$vals[]  = gmdate( 'Y-m-d H:i:s', time() - max( 1, Btali_DD_Settings::int( 'dispatch_sla_days' ) ) * DAY_IN_SECONDS );
		}
		if ( ! empty( $args['missing_invoice'] ) ) {
			$where[] = "a.invoice_status <> 'uploaded' AND a.fulfilment_status NOT IN ('cancelled','new','awaiting_acceptance')";
		}
		$orderby_map = array(
			'date'     => 'a.created_at',
			'order'    => 'a.order_id',
			'total'    => 'a.order_total',
			'status'   => 'a.fulfilment_status',
			'dealer'   => 'd.business_name',
			'pincode'  => 'a.pincode',
			'customer' => 'a.customer_name',
		);
		$orderby  = $orderby_map[ $args['orderby'] ?? '' ] ?? 'a.created_at';
		$order    = ( isset( $args['order'] ) && 'asc' === strtolower( $args['order'] ) ) ? 'ASC' : 'DESC';
		$per_page = max( 1, (int) ( $args['per_page'] ?? 20 ) );
		$page     = max( 1, (int) ( $args['page'] ?? 1 ) );
		$w        = implode( ' AND ', $where );
		$from     = "FROM {$a} a INNER JOIN {$d} d ON d.id = a.dealer_id LEFT JOIN {$dp} dp ON dp.order_id = a.order_id";
		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$total = (int) $wpdb->get_var( $vals ? $wpdb->prepare( "SELECT COUNT(*) {$from} WHERE {$w}", $vals ) : "SELECT COUNT(*) {$from} WHERE {$w}" );
		$sql   = "SELECT a.*, d.business_name, d.dealer_code, dp.courier_name, dp.tracking_number, dp.tracking_url, dp.dispatch_date {$from} WHERE {$w} ORDER BY {$orderby} {$order}, a.id DESC";
		if ( empty( $args['no_limit'] ) ) {
			$sql .= $wpdb->prepare( ' LIMIT %d OFFSET %d', $per_page, ( $page - 1 ) * $per_page );
		}
		$rows = $wpdb->get_results( $vals ? $wpdb->prepare( $sql, $vals ) : $sql );
		// phpcs:enable
		return array(
			'rows'  => $rows,
			'total' => $total,
		);
	}

	/**
	 * Count by fulfilment status.
	 *
	 * @param int $dealer_id Dealer (0 = all).
	 * @return array status => count
	 */
	public static function status_counts( $dealer_id = 0 ) {
		global $wpdb;
		$a   = Btali_DD_Database::table( 'order_allocations' );
		$sql = "SELECT fulfilment_status, COUNT(*) AS c FROM {$a}";
		if ( $dealer_id ) {
			$sql .= $wpdb->prepare( ' WHERE dealer_id = %d', $dealer_id );
		}
		$sql .= ' GROUP BY fulfilment_status';
		$out  = array_fill_keys( array_keys( self::statuses() ), 0 );
		foreach ( $wpdb->get_results( $sql ) as $r ) { // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
			$out[ $r->fulfilment_status ] = (int) $r->c;
		}
		return $out;
	}
}
