<?php
/**
 * Atomic stock reservations.
 *
 * @package BtaliDealerDistribution
 */

defined( 'ABSPATH' ) || exit;

/**
 * Reservation lifecycle:
 *   active      – held for a checkout session (expires after N minutes)
 *   order_hold  – converted to an order, awaiting payment/acceptance (expires after N hours; no expiry once accepted)
 *   committed   – sale confirmed; physical stock reduced
 *   released    – given back (cart change, cancellation)
 *   expired     – timed out and given back
 *
 * Every transition locks the reservation row (SELECT … FOR UPDATE) and moves stock with a conditional UPDATE, so the
 * same reservation can never be applied or released twice and two shoppers can never take the same last unit.
 */
class Btali_DD_Stock_Reservation {

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'btali_dd_cleanup_reservations', array( __CLASS__, 'cleanup_expired' ) );
	}

	/**
	 * Reservation key for a checkout session line.
	 *
	 * @param string $session_key Session.
	 * @param int    $dealer_id   Dealer.
	 * @param int    $product_id  Product.
	 * @return string
	 */
	public static function session_reservation_key( $session_key, $dealer_id, $product_id ) {
		return 'sess:' . $session_key . ':' . (int) $dealer_id . ':' . (int) $product_id;
	}

	/**
	 * Reserve (or adjust) exactly the given quantities for a session. Lines not listed are released.
	 *
	 * @param string $session_key Session key.
	 * @param int    $dealer_id   Dealer.
	 * @param array  $items       product_id => qty.
	 * @return true|WP_Error Error data contains 'failed' => [product_id => available].
	 */
	public static function reserve_for_session( $session_key, $dealer_id, array $items ) {
		if ( '' === $session_key || ! $dealer_id ) {
			return new WP_Error( 'no_session', __( 'Please verify your delivery PIN code before checkout.', 'btali-dealer-distribution' ) );
		}
		$expires = gmdate( 'Y-m-d H:i:s', time() + max( 1, Btali_DD_Settings::int( 'reservation_minutes' ) ) * MINUTE_IN_SECONDS );
		$failed  = array();
		foreach ( $items as $product_id => $qty ) {
			$key = self::session_reservation_key( $session_key, $dealer_id, $product_id );
			$res = self::hold( $key, $session_key, $dealer_id, (int) $product_id, (int) $qty, 'active', 0, $expires );
			if ( is_wp_error( $res ) ) {
				$failed[ (int) $product_id ] = Btali_DD_Inventory_Manager::available( $dealer_id, $product_id ) + self::held_qty( $key );
			}
		}
		// Release session lines no longer in the cart (or for a different dealer).
		foreach ( self::session_rows( $session_key ) as $row ) {
			$still_needed = (int) $row->dealer_id === (int) $dealer_id && isset( $items[ (int) $row->product_id ] );
			if ( ! $still_needed ) {
				self::release_row( (int) $row->id, 'released' );
			}
		}
		if ( $failed ) {
			return new WP_Error( 'insufficient_stock', __( 'Some items are no longer available in the requested quantity.', 'btali-dealer-distribution' ), array( 'failed' => $failed ) );
		}
		return true;
	}

	/**
	 * Lock-protected hold/adjust of a single reservation row.
	 *
	 * @param string      $key         Reservation key.
	 * @param string      $session_key Session.
	 * @param int         $dealer_id   Dealer.
	 * @param int         $product_id  Product.
	 * @param int         $qty         Desired held quantity.
	 * @param string      $status      Target status (active|order_hold).
	 * @param int         $order_id    Order.
	 * @param string|null $expires     Expiry (UTC) or null for none.
	 * @return true|WP_Error
	 */
	private static function hold( $key, $session_key, $dealer_id, $product_id, $qty, $status, $order_id, $expires ) {
		global $wpdb;
		$rt  = Btali_DD_Database::table( 'stock_reservations' );
		$inv = Btali_DD_Database::table( 'dealer_inventory' );
		$now = Btali_DD_Database::now();

		$wpdb->query( 'START TRANSACTION' );
		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$wpdb->query( $wpdb->prepare( "INSERT IGNORE INTO {$rt} (reservation_key, session_key, dealer_id, product_id, quantity, status, order_id, expires_at, created_at, updated_at) VALUES (%s, %s, %d, %d, 0, 'released', %d, %s, %s, %s)", $key, $session_key, $dealer_id, $product_id, $order_id, $now, $now, $now ) );
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$rt} WHERE reservation_key = %s FOR UPDATE", $key ) );
		if ( ! $row || in_array( $row->status, array( 'committed' ), true ) ) {
			$wpdb->query( 'ROLLBACK' );
			return new WP_Error( 'locked', 'Reservation already committed.' );
		}
		$held  = in_array( $row->status, array( 'active', 'order_hold' ), true ) ? (int) $row->quantity : 0;
		$delta = $qty - $held;
		if ( $delta > 0 ) {
			$ok = $wpdb->query( $wpdb->prepare( "UPDATE {$inv} SET reserved_stock = reserved_stock + %d WHERE dealer_id = %d AND product_id = %d AND is_enabled = 1 AND (physical_stock - reserved_stock) >= %d", $delta, $dealer_id, $product_id, $delta ) );
			if ( 1 !== (int) $ok ) {
				$wpdb->query( 'ROLLBACK' );
				return new WP_Error( 'insufficient_stock', __( 'Insufficient stock.', 'btali-dealer-distribution' ) );
			}
		} elseif ( $delta < 0 ) {
			$wpdb->query( $wpdb->prepare( "UPDATE {$inv} SET reserved_stock = GREATEST(reserved_stock - %d, 0) WHERE dealer_id = %d AND product_id = %d", -$delta, $dealer_id, $product_id ) );
		}
		$new_status = $qty > 0 ? $status : 'released';
		$wpdb->query( $wpdb->prepare( "UPDATE {$rt} SET quantity = %d, status = %s, order_id = %d, expires_at = %s, updated_at = %s WHERE id = %d", $qty, $new_status, $order_id, $expires, $now, $row->id ) );
		if ( null === $expires ) {
			$wpdb->query( $wpdb->prepare( "UPDATE {$rt} SET expires_at = NULL WHERE id = %d", $row->id ) );
		}
		// phpcs:enable
		$wpdb->query( 'COMMIT' );
		return true;
	}

	/**
	 * Release a reservation row (idempotent).
	 *
	 * @param int    $id         Row ID.
	 * @param string $new_status released|expired.
	 * @return bool True when stock was given back.
	 */
	public static function release_row( $id, $new_status = 'released' ) {
		global $wpdb;
		$rt  = Btali_DD_Database::table( 'stock_reservations' );
		$inv = Btali_DD_Database::table( 'dealer_inventory' );
		$wpdb->query( 'START TRANSACTION' );
		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$rt} WHERE id = %d FOR UPDATE", $id ) );
		if ( ! $row || ! in_array( $row->status, array( 'active', 'order_hold' ), true ) ) {
			$wpdb->query( 'ROLLBACK' );
			return false;
		}
		if ( (int) $row->quantity > 0 ) {
			$wpdb->query( $wpdb->prepare( "UPDATE {$inv} SET reserved_stock = GREATEST(reserved_stock - %d, 0) WHERE dealer_id = %d AND product_id = %d", $row->quantity, $row->dealer_id, $row->product_id ) );
		}
		$wpdb->query( $wpdb->prepare( "UPDATE {$rt} SET status = %s, updated_at = %s WHERE id = %d", $new_status, Btali_DD_Database::now(), $row->id ) );
		// phpcs:enable
		$wpdb->query( 'COMMIT' );
		return true;
	}

	/**
	 * Release all active reservations of a session (cart emptied, PIN changed).
	 *
	 * @param string $session_key Session.
	 * @return int Rows released.
	 */
	public static function release_session( $session_key ) {
		$n = 0;
		if ( '' === $session_key ) {
			return 0;
		}
		foreach ( self::session_rows( $session_key ) as $row ) {
			$n += self::release_row( (int) $row->id, 'released' ) ? 1 : 0;
		}
		return $n;
	}

	/**
	 * Move a session's holds onto an order. Missing/expired lines are re-reserved if stock still allows.
	 *
	 * @param string $session_key Session.
	 * @param int    $dealer_id   Dealer.
	 * @param int    $order_id    Order.
	 * @param array  $items       product_id => qty.
	 * @return true|WP_Error
	 */
	public static function convert_to_order( $session_key, $dealer_id, $order_id, array $items ) {
		$hours   = max( 1, Btali_DD_Settings::int( 'order_hold_hours' ) );
		$expires = gmdate( 'Y-m-d H:i:s', time() + $hours * HOUR_IN_SECONDS );
		$failed  = array();
		foreach ( $items as $product_id => $qty ) {
			$order_key = self::order_reservation_key( $order_id, $product_id );
			$sess_key  = self::session_reservation_key( $session_key, $dealer_id, $product_id );
			if ( ! self::rekey( $sess_key, $order_key, $order_id, $expires ) ) {
				// No usable session hold; try a fresh order hold.
				$res = self::hold( $order_key, $session_key, $dealer_id, (int) $product_id, (int) $qty, 'order_hold', $order_id, $expires );
				if ( is_wp_error( $res ) ) {
					$failed[] = (int) $product_id;
					continue;
				}
			}
			// Make sure the order hold matches the ordered quantity exactly.
			$res = self::hold( $order_key, $session_key, $dealer_id, (int) $product_id, (int) $qty, 'order_hold', $order_id, $expires );
			if ( is_wp_error( $res ) ) {
				$failed[] = (int) $product_id;
			}
		}
		return $failed ? new WP_Error( 'insufficient_stock', __( 'Stock could not be held for every item.', 'btali-dealer-distribution' ), array( 'failed' => $failed ) ) : true;
	}

	/**
	 * Ensure an order's holds exist (e.g. dealer accepting after the hold expired) and optionally remove expiry.
	 *
	 * @param int        $order_id Order.
	 * @param bool       $no_expiry Hold until dispatch/cancellation.
	 * @return true|WP_Error
	 */
	public static function ensure_order_hold( $order_id, $no_expiry = true ) {
		$alloc = Btali_DD_Order_Allocation::get( $order_id );
		if ( ! $alloc ) {
			return new WP_Error( 'no_alloc', 'No allocation.' );
		}
		if ( $alloc->stock_committed ) {
			return true;
		}
		$expires = $no_expiry ? null : gmdate( 'Y-m-d H:i:s', time() + max( 1, Btali_DD_Settings::int( 'order_hold_hours' ) ) * HOUR_IN_SECONDS );
		$failed  = array();
		foreach ( Btali_DD_Order_Allocation::stock_lines( $order_id ) as $product_id => $qty ) {
			$res = self::hold( self::order_reservation_key( $order_id, $product_id ), '', (int) $alloc->dealer_id, (int) $product_id, (int) $qty, 'order_hold', (int) $order_id, $expires );
			if ( is_wp_error( $res ) ) {
				$failed[] = (int) $product_id;
			}
		}
		return $failed ? new WP_Error( 'insufficient_stock', __( 'Stock is no longer available for one or more items in this order.', 'btali-dealer-distribution' ), array( 'failed' => $failed ) ) : true;
	}

	/**
	 * Confirm the sale: reduce physical stock and consume the holds. Idempotent (guarded by allocations.stock_committed).
	 *
	 * @param int    $order_id Order.
	 * @param string $reason   Why (payment, dispatch, admin).
	 * @return true|WP_Error WP_Error when some lines could not be fulfilled from stock.
	 */
	public static function commit_order( $order_id, $reason = 'payment' ) {
		global $wpdb;
		$alloc_t = Btali_DD_Database::table( 'order_allocations' );
		$rt      = Btali_DD_Database::table( 'stock_reservations' );
		$inv     = Btali_DD_Database::table( 'dealer_inventory' );
		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$claimed = $wpdb->query( $wpdb->prepare( "UPDATE {$alloc_t} SET stock_committed = 1, updated_at = %s WHERE order_id = %d AND stock_committed = 0", Btali_DD_Database::now(), $order_id ) );
		if ( 1 !== (int) $claimed ) {
			return true; // Already committed (or no allocation) — never deduct twice.
		}
		$alloc  = Btali_DD_Order_Allocation::get( $order_id, true );
		$failed = array();
		foreach ( Btali_DD_Order_Allocation::stock_lines( $order_id ) as $product_id => $qty ) {
			$wpdb->query( 'START TRANSACTION' );
			$inv_row = Btali_DD_Inventory_Manager::get( (int) $alloc->dealer_id, (int) $product_id, true );
			$hold    = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$rt} WHERE reservation_key = %s FOR UPDATE", self::order_reservation_key( $order_id, $product_id ) ) );
			$held    = ( $hold && 'order_hold' === $hold->status ) ? (int) $hold->quantity : 0;
			$extra   = max( 0, $qty - $held ); // Units not covered by a hold must come from free stock.
			$free    = $inv_row ? (int) $inv_row->physical_stock - (int) $inv_row->reserved_stock : 0;
			if ( ! $inv_row || $extra > $free ) {
				$wpdb->query( 'ROLLBACK' );
				$failed[] = (int) $product_id;
				continue;
			}
			$before = (int) $inv_row->physical_stock;
			$wpdb->query( $wpdb->prepare( "UPDATE {$inv} SET physical_stock = physical_stock - %d, reserved_stock = GREATEST(reserved_stock - %d, 0), updated_at = %s WHERE id = %d", $qty, $held, Btali_DD_Database::now(), $inv_row->id ) );
			if ( $hold ) {
				$wpdb->query( $wpdb->prepare( "UPDATE {$rt} SET status = 'committed', updated_at = %s WHERE id = %d", Btali_DD_Database::now(), $hold->id ) );
			}
			Btali_DD_Inventory_Manager::log( (int) $alloc->dealer_id, (int) $product_id, 'sale', -$qty, $before, $before - $qty, 'order:' . $order_id, $reason );
			$wpdb->query( 'COMMIT' );
			if ( $before - $qty <= (int) $inv_row->low_stock_threshold ) {
				do_action( 'btali_dd_low_stock', (int) $alloc->dealer_id, (int) $product_id, $before - $qty );
			}
		}
		// phpcs:enable
		Btali_DD_Audit_Log::log( 'stock.committed', 'order', $order_id, array( 'reason' => $reason, 'failed' => $failed ), (int) $alloc->dealer_id );
		if ( $failed ) {
			return new WP_Error( 'stock_issue', __( 'Stock could not be confirmed for some items.', 'btali-dealer-distribution' ), array( 'failed' => $failed ) );
		}
		return true;
	}

	/**
	 * Release an order's holds; optionally restock if the sale had already been committed (cancellation/refund).
	 *
	 * @param int  $order_id Order.
	 * @param bool $restock  Return committed units to physical stock.
	 * @return int Units released/restocked.
	 */
	public static function release_order( $order_id, $restock = true ) {
		global $wpdb;
		$rt      = Btali_DD_Database::table( 'stock_reservations' );
		$alloc_t = Btali_DD_Database::table( 'order_allocations' );
		$n       = 0;
		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$ids = $wpdb->get_col( $wpdb->prepare( "SELECT id FROM {$rt} WHERE order_id = %d AND status IN ('active','order_hold')", $order_id ) );
		foreach ( $ids as $id ) {
			$n += self::release_row( (int) $id, 'released' ) ? 1 : 0;
		}
		if ( $restock ) {
			$unclaimed = $wpdb->query( $wpdb->prepare( "UPDATE {$alloc_t} SET stock_committed = 0, updated_at = %s WHERE order_id = %d AND stock_committed = 1", Btali_DD_Database::now(), $order_id ) );
			if ( 1 === (int) $unclaimed ) {
				$alloc = Btali_DD_Order_Allocation::get( $order_id, true );
				foreach ( Btali_DD_Order_Allocation::stock_lines( $order_id ) as $product_id => $qty ) {
					$r = Btali_DD_Inventory_Manager::adjust( (int) $alloc->dealer_id, (int) $product_id, (int) $qty, 'restock', __( 'Order cancelled/refunded', 'btali-dealer-distribution' ), 'order:' . $order_id );
					$n += is_wp_error( $r ) ? 0 : 1;
				}
			}
		}
		// phpcs:enable
		return $n;
	}

	/**
	 * Release expired holds (scheduled every few minutes).
	 *
	 * @return int Rows expired.
	 */
	public static function cleanup_expired() {
		global $wpdb;
		$rt  = Btali_DD_Database::table( 'stock_reservations' );
		$ids = $wpdb->get_col( $wpdb->prepare( "SELECT id FROM {$rt} WHERE status IN ('active','order_hold') AND expires_at IS NOT NULL AND expires_at < %s ORDER BY id ASC LIMIT 500", Btali_DD_Database::now() ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$n   = 0;
		foreach ( $ids as $id ) {
			$n += self::release_row( (int) $id, 'expired' ) ? 1 : 0;
		}
		// Prune old finished rows to keep the table small.
		$wpdb->query( $wpdb->prepare( "DELETE FROM {$rt} WHERE status IN ('released','expired') AND updated_at < %s LIMIT 2000", gmdate( 'Y-m-d H:i:s', time() - 30 * DAY_IN_SECONDS ) ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		return $n;
	}

	/**
	 * Quantity currently held under a key.
	 *
	 * @param string $key Key.
	 * @return int
	 */
	public static function held_qty( $key ) {
		global $wpdb;
		$rt = Btali_DD_Database::table( 'stock_reservations' );
		return (int) $wpdb->get_var( $wpdb->prepare( "SELECT quantity FROM {$rt} WHERE reservation_key = %s AND status IN ('active','order_hold')", $key ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	}

	/**
	 * Active session rows.
	 *
	 * @param string $session_key Session.
	 * @return array
	 */
	public static function session_rows( $session_key ) {
		global $wpdb;
		$rt = Btali_DD_Database::table( 'stock_reservations' );
		return $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$rt} WHERE session_key = %s AND status = 'active' AND order_id = 0", $session_key ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	}

	/**
	 * Order reservation key.
	 *
	 * @param int $order_id   Order.
	 * @param int $product_id Product.
	 * @return string
	 */
	public static function order_reservation_key( $order_id, $product_id ) {
		return 'order:' . (int) $order_id . ':' . (int) $product_id;
	}

	/**
	 * Atomically re-key an active session hold to an order hold.
	 *
	 * @param string $from     Session key.
	 * @param string $to       Order key.
	 * @param int    $order_id Order.
	 * @param string $expires  Expiry.
	 * @return bool
	 */
	private static function rekey( $from, $to, $order_id, $expires ) {
		global $wpdb;
		$rt = Btali_DD_Database::table( 'stock_reservations' );
		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$exists = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$rt} WHERE reservation_key = %s", $to ) );
		if ( $exists ) {
			return true; // Already converted (idempotent re-run).
		}
		$res = $wpdb->query( $wpdb->prepare( "UPDATE {$rt} SET reservation_key = %s, status = 'order_hold', order_id = %d, expires_at = %s, updated_at = %s WHERE reservation_key = %s AND status = 'active'", $to, $order_id, $expires, Btali_DD_Database::now(), $from ) );
		// phpcs:enable
		return 1 === (int) $res;
	}
}
