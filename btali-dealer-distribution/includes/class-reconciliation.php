<?php
/**
 * Payment ↔ transfer reconciliation.
 *
 * @package BtaliDealerDistribution
 */

defined( 'ABSPATH' ) || exit;

/**
 * Compares verified payments against dealer transfers and flags anything that needs attention.
 */
class Btali_DD_Reconciliation {

	/**
	 * Reconciliation rows for paid orders.
	 *
	 * @param array $args dealer_id, date_from, date_to, issues_only.
	 * @return array
	 */
	public static function rows( array $args = array() ) {
		global $wpdb;
		$a     = Btali_DD_Database::table( 'order_allocations' );
		$r     = Btali_DD_Database::table( 'route_transfers' );
		$d     = Btali_DD_Database::table( 'dealers' );
		$where = array( "a.payment_status IN ('paid','refunded')" );
		$vals  = array();
		if ( ! empty( $args['dealer_id'] ) ) {
			$where[] = 'a.dealer_id = %d';
			$vals[]  = (int) $args['dealer_id'];
		}
		if ( ! empty( $args['date_from'] ) ) {
			$where[] = 'a.paid_at >= %s';
			$vals[]  = get_gmt_from_date( $args['date_from'] . ' 00:00:00' );
		}
		if ( ! empty( $args['date_to'] ) ) {
			$where[] = 'a.paid_at <= %s';
			$vals[]  = get_gmt_from_date( $args['date_to'] . ' 23:59:59' );
		}
		$w   = implode( ' AND ', $where );
		$sql = "SELECT a.order_id, a.order_number, a.dealer_id, d.business_name, d.razorpay_account_id, a.order_total, a.payment_status, a.paid_at, a.fulfilment_status,
			r.id AS transfer_row, r.transfer_id, r.amount AS transfer_amount, r.reversed_amount, r.status AS transfer_status, r.last_error, r.on_hold_until, r.settled_at
			FROM {$a} a INNER JOIN {$d} d ON d.id = a.dealer_id LEFT JOIN {$r} r ON r.order_id = a.order_id
			WHERE {$w} ORDER BY a.paid_at DESC LIMIT 1000";
		$rows = $wpdb->get_results( $vals ? $wpdb->prepare( $sql, $vals ) : $sql ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared

		$provider  = Btali_DD_Payment_Manager::active();
		$route     = $provider instanceof Btali_DD_Razorpay_Route ? $provider : null;
		$transfers = $provider->supports_transfers();
		$out       = array();
		foreach ( $rows as $row ) {
			$issues   = array();
			$expected = null;
			if ( $route ) {
				$order    = wc_get_order( $row->order_id );
				$expected = $order ? $route->transfer_amount( $order ) : null;
			}
			if ( $transfers && 'paid' === $row->payment_status && ! $row->transfer_row ) {
				$issues[] = 'missing_transfer';
			}
			if ( $row->transfer_row && in_array( $row->transfer_status, array( 'failed' ), true ) ) {
				$issues[] = 'transfer_failed';
			}
			if ( $row->transfer_row && null !== $expected && (int) $row->transfer_amount !== (int) $expected && 'refunded' !== $row->payment_status ) {
				$issues[] = 'amount_mismatch';
			}
			if ( 'refunded' === $row->payment_status && $row->transfer_row && (int) $row->reversed_amount < (int) $row->transfer_amount ) {
				$issues[] = 'refund_not_reversed';
			}
			if ( '' === (string) $row->razorpay_account_id && $transfers ) {
				$issues[] = 'no_linked_account';
			}
			$row->expected_transfer = $expected;
			$row->issues            = $issues;
			if ( ! empty( $args['issues_only'] ) && ! $issues ) {
				continue;
			}
			$out[] = $row;
		}
		return $out;
	}

	/**
	 * Issue labels.
	 *
	 * @return array
	 */
	public static function issue_labels() {
		return array(
			'missing_transfer'    => __( 'Paid but no transfer', 'btali-dealer-distribution' ),
			'transfer_failed'     => __( 'Transfer failed', 'btali-dealer-distribution' ),
			'amount_mismatch'     => __( 'Transfer amount differs from configured share', 'btali-dealer-distribution' ),
			'refund_not_reversed' => __( 'Refunded but transfer not reversed', 'btali-dealer-distribution' ),
			'no_linked_account'   => __( 'Dealer has no linked account', 'btali-dealer-distribution' ),
		);
	}

	/**
	 * Settlement summary for a dealer (amounts in rupees).
	 *
	 * @param int $dealer_id Dealer.
	 * @return array
	 */
	public static function dealer_summary( $dealer_id ) {
		global $wpdb;
		$r   = Btali_DD_Database::table( 'route_transfers' );
		$a   = Btali_DD_Database::table( 'order_allocations' );
		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$t   = $wpdb->get_row( $wpdb->prepare( "SELECT COALESCE(SUM(CASE WHEN status IN ('processed') THEN amount - reversed_amount ELSE 0 END),0) AS settled, COALESCE(SUM(CASE WHEN status IN ('pending','processing','created') THEN amount ELSE 0 END),0) AS pending, COALESCE(SUM(CASE WHEN status = 'failed' THEN amount ELSE 0 END),0) AS failed FROM {$r} WHERE dealer_id = %d", $dealer_id ) );
		$pd  = (float) $wpdb->get_var( $wpdb->prepare( "SELECT COALESCE(SUM(order_total),0) FROM {$a} WHERE dealer_id = %d AND payment_status = 'paid'", $dealer_id ) );
		// phpcs:enable
		return array(
			'paid_orders_value' => $pd,
			'settled'           => (int) $t->settled / 100,
			'pending'           => (int) $t->pending / 100,
			'failed'            => (int) $t->failed / 100,
		);
	}

	/**
	 * Transfers for a dealer or all.
	 *
	 * @param int $dealer_id Dealer (0 = all).
	 * @param int $limit     Limit.
	 * @return array
	 */
	public static function transfers( $dealer_id = 0, $limit = 200 ) {
		global $wpdb;
		$r   = Btali_DD_Database::table( 'route_transfers' );
		$d   = Btali_DD_Database::table( 'dealers' );
		$sql = "SELECT r.*, d.business_name FROM {$r} r INNER JOIN {$d} d ON d.id = r.dealer_id";
		if ( $dealer_id ) {
			$sql .= $wpdb->prepare( ' WHERE r.dealer_id = %d', $dealer_id );
		}
		$sql .= $wpdb->prepare( ' ORDER BY r.id DESC LIMIT %d', $limit );
		return $wpdb->get_results( $sql ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
	}
}
