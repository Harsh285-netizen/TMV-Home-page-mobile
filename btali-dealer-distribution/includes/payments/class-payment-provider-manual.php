<?php
/**
 * Offline / test provider (default during development).
 *
 * @package BtaliDealerDistribution
 */

defined( 'ABSPATH' ) || exit;

/**
 * No money moves. Orders stay "Payment Pending" (or "Test Order – No Payment") until a verified confirmation is
 * recorded by an administrator with a reference (e.g. bank UTR), or a real gateway confirms payment.
 */
class Btali_DD_Payment_Provider_Manual implements Btali_DD_Payment_Provider {

	/** @inheritDoc */
	public function get_id() {
		return 'manual';
	}

	/** @inheritDoc */
	public function get_name() {
		return __( 'Offline / manual confirmation (no live payments)', 'btali-dealer-distribution' );
	}

	/** @inheritDoc */
	public function is_enabled() {
		return true;
	}

	/** @inheritDoc */
	public function supports_transfers() {
		return false;
	}

	/** @inheritDoc */
	public function create_transfers( $order_id ) {
		return new WP_Error( 'unsupported', __( 'Dealer transfers are not available until Razorpay Route is enabled.', 'btali-dealer-distribution' ) );
	}

	/** @inheritDoc */
	public function reverse_transfer( $transfer, $amount = null ) {
		return new WP_Error( 'unsupported', __( 'Transfers are not supported by the manual provider.', 'btali-dealer-distribution' ) );
	}

	/** @inheritDoc */
	public function verify_webhook( $raw_body, array $headers ) {
		return new WP_Error( 'unsupported', 'Webhooks are not supported by the manual provider.' );
	}

	/** @inheritDoc */
	public function handle_event( array $event ) {
		return new WP_Error( 'unsupported', 'Webhooks are not supported by the manual provider.' );
	}
}
