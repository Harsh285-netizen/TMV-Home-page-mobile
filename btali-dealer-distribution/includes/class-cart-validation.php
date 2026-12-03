<?php
/**
 * Single-dealer cart rules.
 *
 * @package BtaliDealerDistribution
 */

defined( 'ABSPATH' ) || exit;

/**
 * Enforces: verified PIN, active dealer, dealer-specific stock, and one dealer per cart — on add-to-cart,
 * quantity updates, cart/checkout page loads and the Store API (Cart/Checkout blocks).
 */
class Btali_DD_Cart_Validation {

	/**
	 * Hooks.
	 */
	public static function init() {
		add_filter( 'woocommerce_add_to_cart_validation', array( __CLASS__, 'validate_add_to_cart' ), 20, 4 );
		add_filter( 'woocommerce_add_cart_item_data', array( __CLASS__, 'add_cart_item_data' ), 10, 3 );
		add_filter( 'woocommerce_get_cart_item_from_session', array( __CLASS__, 'restore_cart_item' ), 10, 2 );
		add_filter( 'woocommerce_update_cart_validation', array( __CLASS__, 'validate_quantity_update' ), 20, 4 );
		add_action( 'woocommerce_check_cart_items', array( __CLASS__, 'check_cart_items' ) );
		add_action( 'woocommerce_store_api_validate_add_to_cart', array( __CLASS__, 'store_api_validate_add_to_cart' ), 10, 2 );
		add_action( 'woocommerce_store_api_validate_cart_item', array( __CLASS__, 'store_api_validate_cart_item' ), 10, 2 );
	}

	/**
	 * Stock-tracked ID for a cart line (variation if present).
	 *
	 * @param int $product_id   Product.
	 * @param int $variation_id Variation.
	 * @return int
	 */
	public static function stock_id( $product_id, $variation_id = 0 ) {
		return $variation_id ? (int) $variation_id : (int) $product_id;
	}

	/**
	 * Aggregated quantities per stock product in the cart.
	 *
	 * @param WC_Cart|null $cart Cart.
	 * @return array product_id => qty
	 */
	public static function cart_stock_lines( $cart = null ) {
		$cart  = $cart ? $cart : ( function_exists( 'WC' ) ? WC()->cart : null );
		$lines = array();
		if ( ! $cart ) {
			return $lines;
		}
		foreach ( $cart->get_cart() as $item ) {
			$id           = self::stock_id( $item['product_id'], $item['variation_id'] ?? 0 );
			$lines[ $id ] = ( $lines[ $id ] ?? 0 ) + (int) $item['quantity'];
		}
		return $lines;
	}

	/**
	 * Dealer IDs present in the cart.
	 *
	 * @param WC_Cart|null $cart Cart.
	 * @return int[]
	 */
	public static function cart_dealer_ids( $cart = null ) {
		$cart = $cart ? $cart : ( function_exists( 'WC' ) ? WC()->cart : null );
		$ids  = array();
		if ( $cart ) {
			foreach ( $cart->get_cart() as $item ) {
				$ids[ (int) ( $item['btali_dealer_id'] ?? 0 ) ] = true;
			}
		}
		return array_keys( $ids );
	}

	/**
	 * Does the cart contain lines from a dealer other than $dealer_id?
	 *
	 * @param int          $dealer_id Dealer.
	 * @param WC_Cart|null $cart      Cart.
	 * @return bool
	 */
	public static function cart_has_other_dealer( $dealer_id, $cart = null ) {
		foreach ( self::cart_dealer_ids( $cart ) as $id ) {
			// Untagged lines (added before the plugin was active) are validated against the current dealer instead.
			if ( 0 !== (int) $id && (int) $id !== (int) $dealer_id ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Units this session may still claim: free stock + what the session already holds.
	 *
	 * @param int $dealer_id  Dealer.
	 * @param int $product_id Stock product.
	 * @return int
	 */
	public static function claimable( $dealer_id, $product_id ) {
		$session = Btali_DD_Customer_Session::session_key();
		$held    = $session ? Btali_DD_Stock_Reservation::held_qty( Btali_DD_Stock_Reservation::session_reservation_key( $session, $dealer_id, $product_id ) ) : 0;
		return Btali_DD_Inventory_Manager::available( $dealer_id, $product_id ) + $held;
	}

	/**
	 * Shared add-to-cart rule check.
	 *
	 * @param int $product_id   Product.
	 * @param int $variation_id Variation.
	 * @param int $qty          Quantity being added.
	 * @return true|WP_Error
	 */
	public static function check_add( $product_id, $variation_id, $qty ) {
		$state = Btali_DD_Customer_Session::current();
		if ( ! $state ) {
			return new WP_Error( 'pin_required', __( 'Please enter and verify your delivery PIN code before adding products to your cart.', 'btali-dealer-distribution' ) );
		}
		if ( ! $state['serviceable'] ) {
			return new WP_Error( 'not_serviceable', __( 'Delivery is currently unavailable at this PIN code.', 'btali-dealer-distribution' ) );
		}
		$dealer_id = (int) $state['dealer_id'];
		if ( ! Btali_DD_Dealer_Manager::is_active( $dealer_id ) ) {
			return new WP_Error( 'dealer_inactive', __( 'Delivery is currently unavailable at this PIN code.', 'btali-dealer-distribution' ) );
		}
		if ( self::cart_has_other_dealer( $dealer_id ) ) {
			return new WP_Error( 'mixed_dealer', self::mixed_dealer_message() );
		}
		$stock_id = self::stock_id( $product_id, $variation_id );
		$product  = wc_get_product( $stock_id );
		if ( ! $product || $product->is_type( 'variable' ) ) {
			return true; // WooCommerce itself will ask for a variation.
		}
		$in_cart = self::cart_stock_lines()[ $stock_id ] ?? 0;
		$can     = self::claimable( $dealer_id, $stock_id );
		if ( $can <= 0 ) {
			return new WP_Error( 'out_of_stock', sprintf( /* translators: %s product */ __( '%s is currently unavailable for delivery to your PIN code.', 'btali-dealer-distribution' ), $product->get_name() ) );
		}
		if ( $in_cart + (int) $qty > $can ) {
			return new WP_Error(
				'insufficient_stock',
				Btali_DD_Settings::bool( 'show_exact_stock' )
					/* translators: 1: product, 2: available qty */
					? sprintf( __( 'Only %2$d unit(s) of %1$s can be delivered to your PIN code.', 'btali-dealer-distribution' ), $product->get_name(), $can )
					/* translators: %s product */
					: sprintf( __( 'The requested quantity of %s is not available for delivery to your PIN code.', 'btali-dealer-distribution' ), $product->get_name() )
			);
		}
		return true;
	}

	/**
	 * Mixed-dealer message with a one-click resolution link.
	 *
	 * @return string HTML.
	 */
	public static function mixed_dealer_message() {
		$url = wp_nonce_url( add_query_arg( 'btali_dd_clear_cart', '1', wc_get_cart_url() ), 'btali_dd_clear_cart' );
		return esc_html__( 'Your current cart contains products supplied by another dealer. Would you like to clear your existing cart and continue with the selected PIN code?', 'btali-dealer-distribution' )
			. ' <a class="button btali-clear-cart" href="' . esc_url( $url ) . '">' . esc_html__( 'Clear cart and continue', 'btali-dealer-distribution' ) . '</a>';
	}

	/**
	 * Classic add-to-cart validation.
	 *
	 * @param bool $passed       Passed.
	 * @param int  $product_id   Product.
	 * @param int  $quantity     Qty.
	 * @param int  $variation_id Variation.
	 * @return bool
	 */
	public static function validate_add_to_cart( $passed, $product_id, $quantity, $variation_id = 0 ) {
		if ( ! $passed ) {
			return $passed;
		}
		$res = self::check_add( (int) $product_id, (int) $variation_id, (int) $quantity );
		if ( is_wp_error( $res ) ) {
			wc_add_notice( 'mixed_dealer' === $res->get_error_code() ? $res->get_error_message() : esc_html( $res->get_error_message() ), 'error', array( 'btali' => $res->get_error_code() ) );
			return false;
		}
		return true;
	}

	/**
	 * Tag each cart line with the dealer it was priced/stocked against.
	 *
	 * @param array $data         Item data.
	 * @param int   $product_id   Product.
	 * @param int   $variation_id Variation.
	 * @return array
	 */
	public static function add_cart_item_data( $data, $product_id, $variation_id ) {
		$data['btali_dealer_id'] = Btali_DD_Customer_Session::dealer_id();
		$data['btali_pincode']   = Btali_DD_Customer_Session::pincode();
		return $data;
	}

	/**
	 * Restore our keys from the session.
	 *
	 * @param array $item   Item.
	 * @param array $values Session values.
	 * @return array
	 */
	public static function restore_cart_item( $item, $values ) {
		foreach ( array( 'btali_dealer_id', 'btali_pincode' ) as $k ) {
			if ( isset( $values[ $k ] ) ) {
				$item[ $k ] = $values[ $k ];
			}
		}
		return $item;
	}

	/**
	 * Quantity update validation.
	 *
	 * @param bool   $passed   Passed.
	 * @param string $key      Cart item key.
	 * @param array  $values   Item.
	 * @param int    $quantity New qty.
	 * @return bool
	 */
	public static function validate_quantity_update( $passed, $key, $values, $quantity ) {
		if ( ! $passed ) {
			return $passed;
		}
		$dealer_id = Btali_DD_Customer_Session::dealer_id();
		if ( ! $dealer_id ) {
			wc_add_notice( esc_html__( 'Please verify your delivery PIN code.', 'btali-dealer-distribution' ), 'error' );
			return false;
		}
		$stock_id = self::stock_id( $values['product_id'], $values['variation_id'] ?? 0 );
		$others   = 0;
		foreach ( WC()->cart->get_cart() as $k => $item ) {
			if ( $k !== $key && self::stock_id( $item['product_id'], $item['variation_id'] ?? 0 ) === $stock_id ) {
				$others += (int) $item['quantity'];
			}
		}
		if ( $others + (int) $quantity > self::claimable( $dealer_id, $stock_id ) ) {
			wc_add_notice( esc_html( sprintf( /* translators: %s product */ __( 'The requested quantity of %s is not available for delivery to your PIN code.', 'btali-dealer-distribution' ), $values['data']->get_name() ) ), 'error' );
			return false;
		}
		return true;
	}

	/**
	 * Full cart revalidation (cart + checkout pages). WooCommerce blocks checkout while error notices exist.
	 *
	 * @param WC_Cart|null $cart Cart.
	 * @return string[] Error messages (HTML-safe).
	 */
	public static function cart_errors( $cart = null ) {
		$cart = $cart ? $cart : WC()->cart;
		if ( ! $cart || $cart->is_empty() ) {
			return array();
		}
		$state = Btali_DD_Customer_Session::current();
		if ( ! $state ) {
			return array( esc_html__( 'Please enter and verify your delivery PIN code to continue.', 'btali-dealer-distribution' ) );
		}
		if ( ! $state['serviceable'] ) {
			return array( esc_html__( 'Delivery is currently unavailable at this PIN code.', 'btali-dealer-distribution' ) );
		}
		$dealer_id = (int) $state['dealer_id'];
		if ( self::cart_has_other_dealer( $dealer_id, $cart ) ) {
			return array( self::mixed_dealer_message() );
		}
		$errors = array();
		foreach ( self::cart_stock_lines( $cart ) as $product_id => $qty ) {
			if ( $qty > self::claimable( $dealer_id, $product_id ) ) {
				$p        = wc_get_product( $product_id );
				$errors[] = esc_html( sprintf( /* translators: %s product */ __( '%s is not available in the requested quantity for your PIN code. Please reduce the quantity or remove it.', 'btali-dealer-distribution' ), $p ? $p->get_name() : '#' . $product_id ) );
			}
		}
		return $errors;
	}

	/**
	 * Hook: woocommerce_check_cart_items.
	 */
	public static function check_cart_items() {
		foreach ( self::cart_errors() as $msg ) {
			wc_add_notice( $msg, 'error' );
		}
	}

	/**
	 * Store API (blocks) add-to-cart.
	 *
	 * @param WC_Product      $product Product.
	 * @param array|WP_REST_Request $request Add-to-cart request data (an array in current WooCommerce).
	 * @throws \Automattic\WooCommerce\StoreApi\Exceptions\RouteException When blocked.
	 */
	public static function store_api_validate_add_to_cart( $product, $request ) {
		$qty          = is_array( $request ) ? (int) ( $request['quantity'] ?? 1 ) : (int) $request->get_param( 'quantity' );
		$variation_id = $product->is_type( 'variation' ) ? $product->get_id() : 0;
		$parent_id    = $product->is_type( 'variation' ) ? $product->get_parent_id() : $product->get_id();
		$res          = self::check_add( $parent_id, $variation_id, max( 1, $qty ) );
		if ( is_wp_error( $res ) ) {
			throw new \Automattic\WooCommerce\StoreApi\Exceptions\RouteException( 'btali_' . esc_attr( $res->get_error_code() ), wp_strip_all_tags( $res->get_error_message() ), 400 );
		}
	}

	/**
	 * Store API (blocks) cart item validation.
	 *
	 * @param WC_Product $product   Product.
	 * @param array      $cart_item Item.
	 * @throws \Automattic\WooCommerce\StoreApi\Exceptions\RouteException When invalid.
	 */
	public static function store_api_validate_cart_item( $product, $cart_item ) {
		$errors = self::cart_errors();
		if ( $errors ) {
			throw new \Automattic\WooCommerce\StoreApi\Exceptions\RouteException( 'btali_cart_invalid', wp_strip_all_tags( $errors[0] ), 409 );
		}
	}
}
