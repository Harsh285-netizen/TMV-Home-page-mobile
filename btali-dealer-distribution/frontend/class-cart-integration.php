<?php
/**
 * Cart page integration.
 *
 * @package BtaliDealerDistribution
 */

defined( 'ABSPATH' ) || exit;

/**
 * Clear-cart action for dealer conflicts, delivery summary on the cart page, reservation release when emptied.
 */
class Btali_DD_Cart_Integration {

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'wp_loaded', array( __CLASS__, 'handle_clear_cart' ), 30 );
		add_action( 'woocommerce_before_cart', array( __CLASS__, 'delivery_summary' ), 5 );
		add_action( 'woocommerce_before_checkout_form', array( __CLASS__, 'delivery_summary' ), 5 );
		add_action( 'woocommerce_cart_emptied', array( __CLASS__, 'release_on_empty' ) );
		add_action( 'woocommerce_cart_item_removed', array( __CLASS__, 'release_on_empty' ) );
	}

	/**
	 * ?btali_dd_clear_cart=1&_wpnonce=… (link shown in the mixed-dealer message).
	 */
	public static function handle_clear_cart() {
		if ( empty( $_GET['btali_dd_clear_cart'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			return;
		}
		if ( ! isset( $_GET['_wpnonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_GET['_wpnonce'] ) ), 'btali_dd_clear_cart' ) ) {
			return;
		}
		if ( WC()->cart ) {
			WC()->cart->empty_cart();
			wc_add_notice( esc_html__( 'Your cart has been cleared. You can now add products available for your selected PIN code.', 'btali-dealer-distribution' ), 'notice' );
		}
		wp_safe_redirect( remove_query_arg( array( 'btali_dd_clear_cart', '_wpnonce' ) ) );
		exit;
	}

	/**
	 * Reservation cleanup when cart contents shrink.
	 */
	public static function release_on_empty() {
		if ( WC()->cart && WC()->cart->is_empty() ) {
			Btali_DD_Stock_Reservation::release_session( Btali_DD_Customer_Session::session_key() );
		}
	}

	/**
	 * "Delivering to PIN … by an authorised Btali dealer" banner.
	 */
	public static function delivery_summary() {
		Btali_DD_Utils::no_cache( 'btali cart' );
		$state = Btali_DD_Customer_Session::current();
		if ( ! $state ) {
			echo '<div class="btali-delivery-summary btali-delivery-summary--warn">' . esc_html__( 'Select your delivery PIN code to continue.', 'btali-dealer-distribution' ) . ' ' . Btali_DD_Pincode_Header::button_html( __( 'PIN code', 'btali-dealer-distribution' ) ) . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- button_html escapes.
			return;
		}
		$dealer = $state['serviceable'] ? Btali_DD_Dealer_Manager::get( (int) $state['dealer_id'] ) : null;
		echo '<div class="btali-delivery-summary' . ( $dealer ? '' : ' btali-delivery-summary--warn' ) . '">';
		if ( $dealer ) {
			/* translators: 1: PIN, 2: dealer */
			echo esc_html( sprintf( __( 'Delivering to PIN %1$s · Fulfilled by authorised dealer %2$s', 'btali-dealer-distribution' ), $state['pincode'], $dealer->business_name ) );
		} else {
			echo esc_html__( 'Delivery is currently unavailable at this PIN code.', 'btali-dealer-distribution' );
		}
		echo ' ' . Btali_DD_Pincode_Header::button_html( __( 'PIN', 'btali-dealer-distribution' ), 'btali-pin-trigger--compact' ) . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
	}
}
