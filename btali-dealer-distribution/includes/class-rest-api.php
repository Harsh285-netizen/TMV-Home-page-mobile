<?php
/**
 * Public REST endpoints for the storefront.
 *
 * @package BtaliDealerDistribution
 */

defined( 'ABSPATH' ) || exit;

/**
 * btali/v1/pincode (GET status, POST verify, DELETE clear) and btali/v1/availability.
 * All responses are marked uncacheable (LiteSpeed caches REST GETs by default).
 */
class Btali_DD_Rest_Api {

	const NS           = 'btali/v1';
	const NONCE_ACTION = 'btali_dd_public';

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'rest_api_init', array( __CLASS__, 'register' ) );
	}

	/**
	 * Routes.
	 */
	public static function register() {
		register_rest_route(
			self::NS,
			'/pincode',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( __CLASS__, 'status' ),
					'permission_callback' => '__return_true',
				),
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( __CLASS__, 'verify' ),
					'permission_callback' => array( __CLASS__, 'check_write' ),
					'args'                => array(
						'pincode' => array(
							'type'     => 'string',
							'required' => true,
						),
						'confirm' => array(
							'type'    => 'boolean',
							'default' => false,
						),
					),
				),
				array(
					'methods'             => WP_REST_Server::DELETABLE,
					'callback'            => array( __CLASS__, 'clear' ),
					'permission_callback' => array( __CLASS__, 'check_write' ),
				),
			)
		);
		register_rest_route(
			self::NS,
			'/availability',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( __CLASS__, 'availability' ),
				'permission_callback' => '__return_true',
				'args'                => array(
					'ids' => array(
						'type'     => 'string',
						'required' => true,
					),
				),
			)
		);
	}

	/**
	 * Write permission: same-site request carrying our nonce.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return true|WP_Error
	 */
	public static function check_write( WP_REST_Request $request ) {
		$nonce = (string) $request->get_header( 'x_btali_nonce' );
		if ( ! wp_verify_nonce( $nonce, self::NONCE_ACTION ) ) {
			return new WP_Error( 'btali_bad_nonce', __( 'Your session has expired. Please try again.', 'btali-dealer-distribution' ), array( 'status' => 403 ) );
		}
		$origin = (string) ( $request->get_header( 'origin' ) ? $request->get_header( 'origin' ) : $request->get_header( 'referer' ) );
		if ( '' !== $origin ) {
			$site = wp_parse_url( home_url(), PHP_URL_HOST );
			if ( wp_parse_url( $origin, PHP_URL_HOST ) !== $site ) {
				return new WP_Error( 'btali_cross_site', 'Cross-site request refused.', array( 'status' => 403 ) );
			}
		}
		return true;
	}

	/**
	 * Load WooCommerce cart/session in REST context.
	 */
	private static function load_cart() {
		if ( function_exists( 'wc_load_cart' ) && ( ! WC()->cart || ! WC()->session ) ) {
			wc_load_cart();
		}
	}

	/**
	 * Payload describing the current PIN state.
	 *
	 * @return array
	 */
	public static function state_payload() {
		$s = Btali_DD_Customer_Session::current();
		return array(
			'pincode'     => $s ? $s['pincode'] : '',
			'verified'    => (bool) $s,
			'serviceable' => $s ? (bool) $s['serviceable'] : false,
			'message'     => $s ? ( $s['serviceable'] ? sprintf( /* translators: %s PIN */ __( 'Delivery available to %s', 'btali-dealer-distribution' ), $s['pincode'] ) : __( 'Delivery is currently unavailable at this PIN code.', 'btali-dealer-distribution' ) ) : '',
			'nonce'       => wp_create_nonce( self::NONCE_ACTION ),
		);
	}

	/**
	 * Uncacheable response.
	 *
	 * @param array $data   Data.
	 * @param int   $status Status.
	 * @return WP_REST_Response
	 */
	private static function respond( array $data, $status = 200 ) {
		Btali_DD_Utils::no_cache( 'btali rest' );
		$r = new WP_REST_Response( $data, $status );
		$r->header( 'Cache-Control', 'no-store, no-cache, must-revalidate, private' );
		$r->header( 'X-LiteSpeed-Cache-Control', 'no-cache' );
		$r->header( 'Vary', 'Cookie' );
		return $r;
	}

	/**
	 * GET /pincode.
	 *
	 * @return WP_REST_Response
	 */
	public static function status() {
		return self::respond( self::state_payload() );
	}

	/**
	 * Per-IP throttle against PIN enumeration (fixed one-minute windows). The default is generous because
	 * many mobile customers in India share carrier-grade NAT addresses.
	 *
	 * @return bool True if allowed.
	 */
	private static function throttle() {
		$key   = 'btali_dd_pin_rl_' . md5( Btali_DD_Utils::client_ip() ) . '_' . (int) floor( time() / MINUTE_IN_SECONDS );
		$count = (int) get_transient( $key );
		if ( $count >= (int) apply_filters( 'btali_dd_pincode_rate_limit', 60 ) ) {
			return false;
		}
		set_transient( $key, $count + 1, 2 * MINUTE_IN_SECONDS );
		return true;
	}

	/**
	 * POST /pincode — verify and store.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response
	 */
	public static function verify( WP_REST_Request $request ) {
		if ( ! self::throttle() ) {
			return self::respond(
				array(
					'code'    => 'rate_limited',
					'message' => __( 'Too many attempts. Please wait a minute and try again.', 'btali-dealer-distribution' ),
				),
				429
			);
		}
		$pin = Btali_DD_Utils::normalize_pincode( (string) $request['pincode'] );
		if ( ! Btali_DD_Utils::is_valid_pincode( $pin ) ) {
			return self::respond(
				array(
					'code'    => 'invalid_pincode',
					'message' => __( 'Please enter a valid 6-digit PIN code.', 'btali-dealer-distribution' ),
				),
				400
			);
		}
		self::load_cart();
		$old_state  = Btali_DD_Customer_Session::current();
		$new_dealer = Btali_DD_Pincode_Manager::resolve_dealer( $pin );
		$new_id     = $new_dealer ? (int) $new_dealer->id : 0;
		$cart       = WC()->cart;
		$conflict   = $cart && ! $cart->is_empty() && $new_id && Btali_DD_Cart_Validation::cart_has_other_dealer( $new_id, $cart );

		if ( $conflict && ! $request['confirm'] ) {
			return self::respond(
				array(
					'code'    => 'cart_conflict',
					'message' => __( 'Your current cart contains products supplied by another dealer. Would you like to clear your existing cart and continue with the selected PIN code?', 'btali-dealer-distribution' ),
					'pincode' => $pin,
				),
				409
			);
		}

		$old_session_key = $old_state ? $old_state['session_key'] : '';
		$state           = Btali_DD_Customer_Session::set_pincode( $pin );
		if ( is_wp_error( $state ) ) {
			return self::respond(
				array(
					'code'    => $state->get_error_code(),
					'message' => $state->get_error_message(),
				),
				400
			);
		}
		$cart_cleared = false;
		if ( ! $old_state || (int) $old_state['dealer_id'] !== $new_id ) {
			Btali_DD_Stock_Reservation::release_session( $old_session_key );
		}
		if ( $conflict ) {
			$cart->empty_cart();
			$cart_cleared = true;
		} elseif ( $cart && ! $cart->is_empty() && $new_id ) {
			// Same/untagged dealer: re-tag lines so the cart belongs to the verified dealer.
			foreach ( $cart->cart_contents as $key => $item ) {
				$cart->cart_contents[ $key ]['btali_dealer_id'] = $new_id;
				$cart->cart_contents[ $key ]['btali_pincode']   = $pin;
			}
			$cart->set_session();
		}
		Btali_DD_Audit_Log::log( 'pincode.verified', 'session', 0, array( 'pincode' => $pin, 'serviceable' => (bool) $new_id ) );

		$payload                 = self::state_payload();
		$payload['cart_cleared'] = $cart_cleared;
		$payload['cart_errors']  = ( $cart && ! $cart->is_empty() ) ? array_map( 'wp_strip_all_tags', Btali_DD_Cart_Validation::cart_errors( $cart ) ) : array();
		return self::respond( $payload );
	}

	/**
	 * DELETE /pincode.
	 *
	 * @return WP_REST_Response
	 */
	public static function clear() {
		Btali_DD_Stock_Reservation::release_session( Btali_DD_Customer_Session::session_key() );
		Btali_DD_Customer_Session::clear();
		return self::respond( self::state_payload() );
	}

	/**
	 * GET /availability?ids=1,2,3.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response
	 */
	public static function availability( WP_REST_Request $request ) {
		$ids = array_slice( array_unique( array_filter( array_map( 'absint', explode( ',', (string) $request['ids'] ) ) ) ), 0, 100 );
		$out = array();
		foreach ( $ids as $id ) {
			$out[ $id ] = Btali_DD_Product_Availability::for_product( $id );
		}
		$payload          = self::state_payload();
		$payload['items'] = (object) $out;
		return self::respond( $payload );
	}
}
