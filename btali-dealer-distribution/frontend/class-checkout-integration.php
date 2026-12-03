<?php
/**
 * Checkout page integration.
 *
 * @package BtaliDealerDistribution
 */

defined( 'ABSPATH' ) || exit;

/**
 * Reserves stock when the customer reaches checkout, pre-fills the verified PIN as the delivery postcode and
 * explains the reservation window.
 */
class Btali_DD_Checkout_Integration {

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'template_redirect', array( __CLASS__, 'reserve_on_checkout' ), 20 );
		add_filter( 'woocommerce_checkout_get_value', array( __CLASS__, 'prefill_postcode' ), 20, 2 );
		add_filter( 'woocommerce_checkout_fields', array( __CLASS__, 'describe_postcode' ), 200 );
		add_action( 'woocommerce_review_order_before_payment', array( __CLASS__, 'reservation_notice' ) );
	}

	/**
	 * Hold stock for this session while the customer completes checkout.
	 */
	public static function reserve_on_checkout() {
		if ( ! function_exists( 'is_checkout' ) || ! is_checkout() || is_order_received_page() || is_checkout_pay_page() || ! WC()->cart || WC()->cart->is_empty() ) {
			return;
		}
		Btali_DD_Utils::no_cache( 'btali checkout' );
		if ( Btali_DD_Cart_Validation::cart_errors() ) {
			return; // Shown by woocommerce_check_cart_items; checkout form is blocked.
		}
		$state = Btali_DD_Customer_Session::current();
		$res   = Btali_DD_Stock_Reservation::reserve_for_session( $state['session_key'], (int) $state['dealer_id'], Btali_DD_Cart_Validation::cart_stock_lines() );
		if ( is_wp_error( $res ) ) {
			wc_add_notice( esc_html__( 'Some items in your cart are no longer available in the requested quantity. Please review your cart.', 'btali-dealer-distribution' ), 'error' );
			wp_safe_redirect( wc_get_cart_url() );
			exit;
		}
	}

	/**
	 * Default the delivery postcode to the verified PIN.
	 *
	 * @param mixed  $value Value.
	 * @param string $input Field key.
	 * @return mixed
	 */
	public static function prefill_postcode( $value, $input ) {
		if ( in_array( $input, array( 'billing_postcode', 'shipping_postcode' ), true ) ) {
			$pin = Btali_DD_Customer_Session::pincode();
			if ( $pin && ( empty( $value ) || $value !== $pin ) && 'billing_postcode' === $input ) {
				return $pin;
			}
			if ( $pin && empty( $value ) ) {
				return $pin;
			}
		}
		return $value;
	}

	/**
	 * Explain that the postcode must match the verified PIN.
	 *
	 * @param array $fields Fields.
	 * @return array
	 */
	public static function describe_postcode( $fields ) {
		$pin = Btali_DD_Customer_Session::pincode();
		if ( ! $pin ) {
			return $fields;
		}
		foreach ( array( 'billing', 'shipping' ) as $group ) {
			if ( isset( $fields[ $group ][ $group . '_postcode' ] ) ) {
				/* translators: %s PIN */
				$fields[ $group ][ $group . '_postcode' ]['description'] = sprintf( __( 'Must match your verified delivery PIN code (%s). Change it from the header if needed.', 'btali-dealer-distribution' ), $pin );
			}
		}
		return $fields;
	}

	/**
	 * Reservation window notice + test-mode label.
	 */
	public static function reservation_notice() {
		$mins = Btali_DD_Settings::int( 'reservation_minutes' );
		echo '<p class="btali-reservation-note">' . esc_html( sprintf( /* translators: %d minutes */ __( 'Items in your cart are reserved for %d minutes while you complete your order.', 'btali-dealer-distribution' ), $mins ) ) . '</p>';
		if ( Btali_DD_Payment_Manager::is_test_order_context() ) {
			echo '<p class="btali-test-note">' . esc_html__( 'Test mode: orders placed now are recorded as test orders. No payment is collected.', 'btali-dealer-distribution' ) . '</p>';
		}
	}
}
