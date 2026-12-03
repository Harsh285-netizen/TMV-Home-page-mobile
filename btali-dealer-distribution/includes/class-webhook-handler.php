<?php
/**
 * Inbound payment webhooks.
 *
 * @package BtaliDealerDistribution
 */

defined( 'ABSPATH' ) || exit;

/**
 * POST /wp-json/btali/v1/webhooks/{provider}
 * Signature is verified by the provider; each event ID is processed exactly once.
 */
class Btali_DD_Webhook_Handler {

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'rest_api_init', array( __CLASS__, 'register' ) );
	}

	/**
	 * Route.
	 */
	public static function register() {
		register_rest_route(
			'btali/v1',
			'/webhooks/(?P<provider>[a-z0-9_-]+)',
			array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'handle' ),
				// Authentication is the HMAC signature, verified in handle().
				'permission_callback' => '__return_true',
			)
		);
	}

	/**
	 * Process a webhook.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function handle( WP_REST_Request $request ) {
		$provider = Btali_DD_Payment_Manager::provider( (string) $request['provider'] );
		if ( ! $provider || ! $provider->is_enabled() ) {
			return new WP_Error( 'disabled', 'Provider not enabled.', array( 'status' => 404 ) );
		}
		$headers = array();
		foreach ( $request->get_headers() as $k => $v ) {
			$headers[ strtolower( str_replace( '_', '-', $k ) ) ] = is_array( $v ) ? (string) reset( $v ) : (string) $v;
		}
		$raw   = (string) $request->get_body();
		$event = $provider->verify_webhook( $raw, $headers );
		if ( is_wp_error( $event ) ) {
			Btali_DD_Audit_Log::log( 'webhook.rejected', 'webhook', 0, array( 'provider' => $provider->get_id(), 'reason' => $event->get_error_code() ) );
			return $event;
		}
		$event_key = $provider->get_id() . ':evt:' . $event['_event_id'];
		$first     = Btali_DD_Payment_Manager::record_transaction(
			array(
				'event_key' => $event_key,
				'provider'  => $provider->get_id(),
				'type'      => 'webhook:' . substr( (string) $event['event'], 0, 30 ),
				'status'    => 'received',
				'verified'  => 1,
				'raw'       => $raw,
			)
		);
		if ( ! $first ) {
			return new WP_REST_Response( array( 'status' => 'duplicate' ), 200 );
		}
		$result = $provider->handle_event( $event );
		if ( is_wp_error( $result ) ) {
			// Forget the event so the provider's retry is processed.
			global $wpdb;
			$wpdb->delete( Btali_DD_Database::table( 'payment_transactions' ), array( 'event_key' => $event_key ) );
			return new WP_Error( 'processing_failed', $result->get_error_message(), array( 'status' => 500 ) );
		}
		return new WP_REST_Response( array( 'status' => 'ok' ), 200 );
	}
}
