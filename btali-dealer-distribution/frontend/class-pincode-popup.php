<?php
/**
 * PIN-code popup and storefront assets.
 *
 * @package BtaliDealerDistribution
 */

defined( 'ABSPATH' ) || exit;

/**
 * Renders the PIN dialog markup on every storefront page and enqueues the storefront script. Whether to open it is
 * decided in the browser after asking the (uncached) REST endpoint, so it works behind full-page caching.
 */
class Btali_DD_Pincode_Popup {

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'enqueue' ) );
		add_action( 'wp_footer', array( __CLASS__, 'render' ), 5 );
	}

	/**
	 * Should storefront UI load on this request?
	 *
	 * @return bool
	 */
	public static function is_storefront() {
		return ! is_admin() && ! Btali_DD_Dealer_Dashboard::is_portal_request();
	}

	/**
	 * Enqueue storefront CSS/JS.
	 */
	public static function enqueue() {
		if ( ! self::is_storefront() ) {
			return;
		}
		wp_enqueue_style( 'btali-dd-frontend', BTALI_DD_URL . 'assets/css/frontend.css', array(), BTALI_DD_VERSION );
		wp_enqueue_script( 'btali-dd-frontend', BTALI_DD_URL . 'assets/js/frontend.js', array(), BTALI_DD_VERSION, true );
		wp_localize_script(
			'btali-dd-frontend',
			'btaliDD',
			array(
				'restUrl'      => esc_url_raw( rest_url( Btali_DD_Rest_Api::NS . '/' ) ),
				'wpNonce'      => is_user_logged_in() ? wp_create_nonce( 'wp_rest' ) : '',
				'popupEnabled' => Btali_DD_Settings::bool( 'popup_enabled' ),
				'headerBar'    => Btali_DD_Settings::bool( 'header_bar_enabled' ),
				'cartUrl'      => wc_get_cart_url(),
				'isCart'       => is_cart(),
				'isCheckout'   => is_checkout(),
				'labels'       => Btali_DD_Product_Availability::labels(),
				'i18n'         => array(
					'deliverTo'      => __( 'Deliver to', 'btali-dealer-distribution' ),
					'selectPin'      => __( 'Select delivery PIN code', 'btali-dealer-distribution' ),
					'change'         => __( 'Change', 'btali-dealer-distribution' ),
					'verifying'      => __( 'Verifying…', 'btali-dealer-distribution' ),
					'invalid'        => __( 'Please enter a valid 6-digit PIN code.', 'btali-dealer-distribution' ),
					'unavailable'    => __( 'Delivery is currently unavailable at this PIN code.', 'btali-dealer-distribution' ),
					'networkError'   => __( 'Something went wrong. Please check your connection and try again.', 'btali-dealer-distribution' ),
					'clearAndSwitch' => __( 'Clear cart and continue', 'btali-dealer-distribution' ),
					'keepCurrent'    => __( 'Keep current PIN', 'btali-dealer-distribution' ),
					'needPin'        => __( 'Please verify your delivery PIN code to add products to your cart.', 'btali-dealer-distribution' ),
					'checkPin'       => __( 'Enter PIN code to check availability', 'btali-dealer-distribution' ),
					'cartCleared'    => __( 'Your cart was cleared because the new PIN code is served by a different dealer.', 'btali-dealer-distribution' ),
				),
			)
		);
	}

	/**
	 * Dialog markup.
	 */
	public static function render() {
		if ( ! self::is_storefront() ) {
			return;
		}
		Btali_DD_Plugin::render( 'pincode-popup.php' );
		if ( Btali_DD_Settings::bool( 'header_bar_enabled' ) ) {
			Btali_DD_Plugin::render( 'pincode-bar.php' );
		}
	}
}
