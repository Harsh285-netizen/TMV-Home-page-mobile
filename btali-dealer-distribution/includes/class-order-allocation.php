<?php
/**
 * Order → dealer allocation.
 *
 * @package BtaliDealerDistribution
 */

defined( 'ABSPATH' ) || exit;

/**
 * Validates checkout against the verified PIN/dealer, then records an allocation (stored independently of order meta)
 * with a snapshot of line items for reporting.
 */
class Btali_DD_Order_Allocation {

	const META_DEALER  = '_btali_dealer_id';
	const META_PINCODE = '_btali_pincode';
	const META_TEST    = '_btali_test_order';

	/**
	 * Request cache.
	 *
	 * @var array
	 */
	private static $cache = array();

	/**
	 * Hooks.
	 */
	public static function init() {
		// Classic checkout.
		add_action( 'woocommerce_after_checkout_validation', array( __CLASS__, 'validate_checkout' ), 20, 2 );
		add_action( 'woocommerce_checkout_create_order', array( __CLASS__, 'stamp_order' ), 20, 2 );
		add_action( 'woocommerce_checkout_order_created', array( __CLASS__, 'on_order_created' ), 20 );
		// Cart/Checkout blocks (Store API).
		add_action( 'woocommerce_store_api_checkout_update_order_from_request', array( __CLASS__, 'store_api_validate_order' ), 20, 2 );
		add_action( 'woocommerce_store_api_checkout_order_processed', array( __CLASS__, 'on_order_created' ), 20 );
	}

	/**
	 * Allocation row for an order.
	 *
	 * @param int  $order_id Order.
	 * @param bool $fresh    Bypass cache.
	 * @return object|null
	 */
	public static function get( $order_id, $fresh = false ) {
		global $wpdb;
		$order_id = (int) $order_id;
		if ( ! $fresh && array_key_exists( $order_id, self::$cache ) ) {
			return self::$cache[ $order_id ];
		}
		$t                         = Btali_DD_Database::table( 'order_allocations' );
		$row                       = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$t} WHERE order_id = %d", $order_id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		self::$cache[ $order_id ] = $row ? $row : null;
		return self::$cache[ $order_id ];
	}

	/**
	 * Forget cached row.
	 *
	 * @param int $order_id Order.
	 */
	public static function forget( $order_id ) {
		unset( self::$cache[ (int) $order_id ] );
	}

	/**
	 * Allocation items.
	 *
	 * @param int $order_id Order.
	 * @return array
	 */
	public static function items( $order_id ) {
		global $wpdb;
		$t = Btali_DD_Database::table( 'order_allocation_items' );
		return $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$t} WHERE order_id = %d ORDER BY id ASC", $order_id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	}

	/**
	 * Stock product => qty for an order.
	 *
	 * @param int $order_id Order.
	 * @return array
	 */
	public static function stock_lines( $order_id ) {
		$lines = array();
		foreach ( self::items( $order_id ) as $i ) {
			$lines[ (int) $i->stock_product_id ] = ( $lines[ (int) $i->stock_product_id ] ?? 0 ) + (int) $i->quantity;
		}
		return $lines;
	}

	/**
	 * Delivery postcode the customer entered.
	 *
	 * @param array $data Posted checkout data.
	 * @return string
	 */
	private static function posted_delivery_postcode( array $data ) {
		$ship_diff = ! empty( $data['ship_to_different_address'] ) && ! empty( $data['shipping_postcode'] );
		return Btali_DD_Utils::normalize_pincode( $ship_diff ? $data['shipping_postcode'] : ( $data['billing_postcode'] ?? '' ) );
	}

	/**
	 * Common server-side checkout rules.
	 *
	 * @param string $delivery_pin Delivery postcode on the order.
	 * @return true|WP_Error
	 */
	public static function check_checkout( $delivery_pin ) {
		$cart_errors = Btali_DD_Cart_Validation::cart_errors();
		if ( $cart_errors ) {
			return new WP_Error( 'cart', $cart_errors[0] );
		}
		$state = Btali_DD_Customer_Session::current();
		if ( ! $state || ! $state['serviceable'] ) {
			return new WP_Error( 'pin', esc_html__( 'Delivery is currently unavailable at this PIN code.', 'btali-dealer-distribution' ) );
		}
		if ( $delivery_pin !== $state['pincode'] ) {
			return new WP_Error(
				'pin_mismatch',
				esc_html(
					sprintf(
						/* translators: 1: verified PIN, 2: entered PIN */
						__( 'Your delivery PIN code (%2$s) does not match the verified PIN code (%1$s). Please change your PIN code from the header or correct the address.', 'btali-dealer-distribution' ),
						$state['pincode'],
						$delivery_pin ? $delivery_pin : '—'
					)
				)
			);
		}
		$res = Btali_DD_Stock_Reservation::reserve_for_session( $state['session_key'], (int) $state['dealer_id'], Btali_DD_Cart_Validation::cart_stock_lines() );
		if ( is_wp_error( $res ) ) {
			return new WP_Error( 'stock', esc_html__( 'Some items in your cart are no longer available in the requested quantity. Please review your cart.', 'btali-dealer-distribution' ) );
		}
		return true;
	}

	/**
	 * Classic checkout validation.
	 *
	 * @param array    $data   Posted data.
	 * @param WP_Error $errors Errors.
	 */
	public static function validate_checkout( $data, $errors ) {
		if ( $errors->has_errors() ) {
			return;
		}
		$res = self::check_checkout( self::posted_delivery_postcode( (array) $data ) );
		if ( is_wp_error( $res ) ) {
			$errors->add( 'btali_' . $res->get_error_code(), $res->get_error_message() );
		}
	}

	/**
	 * Stamp dealer + PIN on the order before it is saved. Re-derived from the server session, never from the request.
	 *
	 * @param WC_Order $order Order.
	 * @param array    $data  Data.
	 * @throws Exception When the session is no longer valid.
	 */
	public static function stamp_order( $order, $data = array() ) {
		$state = Btali_DD_Customer_Session::current();
		if ( ! $state || ! $state['serviceable'] || ! Btali_DD_Dealer_Manager::is_active( (int) $state['dealer_id'] ) ) {
			throw new Exception( esc_html__( 'Delivery is currently unavailable at this PIN code.', 'btali-dealer-distribution' ) );
		}
		$order->update_meta_data( self::META_DEALER, (int) $state['dealer_id'] );
		$order->update_meta_data( self::META_PINCODE, $state['pincode'] );
		if ( Btali_DD_Payment_Manager::is_test_order_context() ) {
			$order->update_meta_data( self::META_TEST, 'yes' );
		}
	}

	/**
	 * Store API order validation.
	 *
	 * @param WC_Order        $order   Order.
	 * @param WP_REST_Request $request Request.
	 * @throws \Automattic\WooCommerce\StoreApi\Exceptions\RouteException When invalid.
	 */
	public static function store_api_validate_order( $order, $request ) {
		$pin = Btali_DD_Utils::normalize_pincode( $order->get_shipping_postcode() ? $order->get_shipping_postcode() : $order->get_billing_postcode() );
		$res = self::check_checkout( $pin );
		if ( ! is_wp_error( $res ) ) {
			try {
				self::stamp_order( $order );
			} catch ( Exception $e ) {
				$res = new WP_Error( 'pin', $e->getMessage() );
			}
		}
		if ( is_wp_error( $res ) ) {
			throw new \Automattic\WooCommerce\StoreApi\Exceptions\RouteException( 'btali_' . esc_attr( $res->get_error_code() ), wp_strip_all_tags( $res->get_error_message() ), 409 );
		}
	}

	/**
	 * After the order is saved: create the allocation and move stock holds onto the order.
	 *
	 * @param WC_Order $order Order.
	 */
	public static function on_order_created( $order ) {
		if ( ! $order instanceof WC_Order ) {
			$order = wc_get_order( $order );
		}
		if ( ! $order || self::get( $order->get_id(), true ) ) {
			return;
		}
		$dealer_id = (int) $order->get_meta( self::META_DEALER );
		if ( ! $dealer_id ) {
			return;
		}
		self::allocate( $order, $dealer_id, Btali_DD_Customer_Session::session_key() );
	}

	/**
	 * Create the allocation (idempotent on order_id).
	 *
	 * @param WC_Order $order       Order.
	 * @param int      $dealer_id   Dealer.
	 * @param string   $session_key Reservation session (empty for admin allocations).
	 * @return object|WP_Error Allocation row.
	 */
	public static function allocate( WC_Order $order, $dealer_id, $session_key = '' ) {
		global $wpdb;
		$existing = self::get( $order->get_id(), true );
		if ( $existing ) {
			return $existing;
		}
		$dealer = Btali_DD_Dealer_Manager::get( $dealer_id );
		if ( ! $dealer ) {
			return new WP_Error( 'dealer', __( 'Dealer not found.', 'btali-dealer-distribution' ) );
		}
		$t       = Btali_DD_Database::table( 'order_allocations' );
		$now     = Btali_DD_Database::now();
		$is_test = 'yes' === $order->get_meta( self::META_TEST );
		$pin     = (string) $order->get_meta( self::META_PINCODE );
		if ( '' === $pin ) {
			$pin = Btali_DD_Utils::normalize_pincode( $order->get_shipping_postcode() ? $order->get_shipping_postcode() : $order->get_billing_postcode() );
		}
		$inserted = $wpdb->query(
			$wpdb->prepare(
				// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				"INSERT IGNORE INTO {$t} (order_id, order_number, dealer_id, pincode, customer_id, customer_name, customer_email, customer_phone, order_subtotal, order_tax, order_shipping, order_total, currency, payment_method, payment_status, fulfilment_status, invoice_status, is_test, created_at, updated_at)
				VALUES (%d, %s, %d, %s, %d, %s, %s, %s, %f, %f, %f, %f, %s, %s, %s, %s, 'pending', %d, %s, %s)",
				$order->get_id(),
				$order->get_order_number(),
				$dealer_id,
				$pin,
				$order->get_customer_id(),
				trim( $order->get_formatted_billing_full_name() ),
				$order->get_billing_email(),
				$order->get_billing_phone(),
				(float) $order->get_subtotal(),
				(float) $order->get_total_tax(),
				(float) $order->get_shipping_total(),
				(float) $order->get_total(),
				$order->get_currency(),
				$order->get_payment_method(),
				$is_test ? 'test' : 'pending',
				'awaiting_acceptance',
				$is_test ? 1 : 0,
				$now,
				$now
			)
		);
		if ( 1 !== (int) $inserted ) {
			return self::get( $order->get_id(), true ); // Concurrent request won the race.
		}
		$alloc_id = (int) $wpdb->insert_id;
		$items_t  = Btali_DD_Database::table( 'order_allocation_items' );
		$lines    = array();
		foreach ( $order->get_items() as $item_id => $item ) {
			/** @var WC_Order_Item_Product $item */
			$product_id   = (int) $item->get_product_id();
			$variation_id = (int) $item->get_variation_id();
			$stock_id     = Btali_DD_Cart_Validation::stock_id( $product_id, $variation_id );
			$product      = $item->get_product();
			$wpdb->query(
				$wpdb->prepare(
					// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
					"INSERT IGNORE INTO {$items_t} (allocation_id, order_id, order_item_id, dealer_id, product_id, stock_product_id, sku, product_name, quantity, line_subtotal, line_tax, line_total) VALUES (%d, %d, %d, %d, %d, %d, %s, %s, %d, %f, %f, %f)",
					$alloc_id,
					$order->get_id(),
					$item_id,
					$dealer_id,
					$product_id,
					$stock_id,
					$product ? (string) $product->get_sku() : '',
					$item->get_name(),
					(int) $item->get_quantity(),
					(float) $item->get_subtotal(),
					(float) $item->get_total_tax(),
					(float) $item->get_total()
				)
			);
			$lines[ $stock_id ] = ( $lines[ $stock_id ] ?? 0 ) + (int) $item->get_quantity();
		}
		self::forget( $order->get_id() );

		$hold = Btali_DD_Stock_Reservation::convert_to_order( $session_key, $dealer_id, $order->get_id(), $lines );
		if ( is_wp_error( $hold ) ) {
			Btali_DD_Order_Manager::set_fulfilment_status( $order->get_id(), 'stock_issue', __( 'Stock could not be held at order creation.', 'btali-dealer-distribution' ), true );
		}
		if ( $session_key ) {
			Btali_DD_Stock_Reservation::release_session( $session_key );
		}

		$order->add_order_note(
			sprintf(
				/* translators: 1: dealer, 2: code, 3: PIN */
				__( 'Allocated to dealer %1$s (%2$s) for PIN %3$s. Awaiting dealer acceptance.', 'btali-dealer-distribution' ),
				$dealer->business_name,
				$dealer->dealer_code,
				$pin
			)
		);
		if ( $is_test ) {
			$order->add_order_note( __( 'TEST ORDER — created while Btali test mode is on. No payment has been collected and it must not be treated as paid.', 'btali-dealer-distribution' ) );
		}
		$alloc = self::get( $order->get_id(), true );
		Btali_DD_Audit_Log::log( 'order.allocated', 'order', $order->get_id(), array( 'pincode' => $pin, 'test' => $is_test ), $dealer_id );
		do_action( 'btali_dd_order_allocated', $order->get_id(), $dealer_id, $alloc );
		return $alloc;
	}

	/**
	 * Admin: allocate an order that has no allocation (e.g. created in wp-admin) or reassign before acceptance.
	 *
	 * @param int $order_id  Order.
	 * @param int $dealer_id New dealer.
	 * @return true|WP_Error
	 */
	public static function admin_assign( $order_id, $dealer_id ) {
		global $wpdb;
		$order  = wc_get_order( $order_id );
		$dealer = Btali_DD_Dealer_Manager::get( $dealer_id, true );
		if ( ! $order || ! $dealer ) {
			return new WP_Error( 'invalid', __( 'Invalid order or dealer.', 'btali-dealer-distribution' ) );
		}
		if ( 'active' !== $dealer->status ) {
			return new WP_Error( 'inactive', __( 'Orders can only be allocated to active dealers.', 'btali-dealer-distribution' ) );
		}
		$alloc = self::get( $order_id, true );
		if ( ! $alloc ) {
			$order->update_meta_data( self::META_DEALER, $dealer_id );
			$order->save();
			$res = self::allocate( $order, $dealer_id, '' );
			return is_wp_error( $res ) ? $res : true;
		}
		if ( (int) $alloc->dealer_id === (int) $dealer_id ) {
			return true;
		}
		if ( $alloc->stock_committed || in_array( $alloc->fulfilment_status, array( 'dispatched', 'delivered', 'cancelled' ), true ) ) {
			return new WP_Error( 'locked', __( 'This order has already been fulfilled or cancelled and cannot be reassigned.', 'btali-dealer-distribution' ) );
		}
		$old = (int) $alloc->dealer_id;
		Btali_DD_Stock_Reservation::release_order( $order_id, false );
		$wpdb->update( Btali_DD_Database::table( 'order_allocations' ), array( 'dealer_id' => $dealer_id, 'fulfilment_status' => 'awaiting_acceptance', 'accepted_at' => null, 'updated_at' => Btali_DD_Database::now() ), array( 'order_id' => $order_id ) );
		$wpdb->update( Btali_DD_Database::table( 'order_allocation_items' ), array( 'dealer_id' => $dealer_id ), array( 'order_id' => $order_id ) );
		$wpdb->update( Btali_DD_Database::table( 'dispatch_details' ), array( 'dealer_id' => $dealer_id ), array( 'order_id' => $order_id ) );
		self::forget( $order_id );
		$order->update_meta_data( self::META_DEALER, $dealer_id );
		/* translators: %s: dealer name */
		$order->add_order_note( sprintf( __( 'Reassigned by administrator to dealer %s.', 'btali-dealer-distribution' ), $dealer->business_name ) );
		$order->save();
		$hold = Btali_DD_Stock_Reservation::ensure_order_hold( $order_id, false );
		if ( is_wp_error( $hold ) ) {
			Btali_DD_Order_Manager::set_fulfilment_status( $order_id, 'stock_issue', __( 'New dealer does not have enough stock.', 'btali-dealer-distribution' ), true );
		}
		Btali_DD_Audit_Log::log( 'order.reassigned', 'order', $order_id, array( 'from' => $old, 'to' => $dealer_id ), $dealer_id );
		do_action( 'btali_dd_order_allocated', $order_id, $dealer_id, self::get( $order_id, true ) );
		return true;
	}
}
