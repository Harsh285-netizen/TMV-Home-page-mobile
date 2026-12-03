<?php
/**
 * Payment provider contract.
 *
 * @package BtaliDealerDistribution
 */

defined( 'ABSPATH' ) || exit;

/**
 * Every payment/settlement provider implements this. The core never talks to a gateway directly.
 */
interface Btali_DD_Payment_Provider {

	/**
	 * Provider ID (e.g. manual, razorpay).
	 *
	 * @return string
	 */
	public function get_id();

	/**
	 * Human name.
	 *
	 * @return string
	 */
	public function get_name();

	/**
	 * Is the provider configured and switched on?
	 *
	 * @return bool
	 */
	public function is_enabled();

	/**
	 * Does this provider move money to dealers (split settlements)?
	 *
	 * @return bool
	 */
	public function supports_transfers();

	/**
	 * Create dealer transfer(s) for a verified, paid order. Must be idempotent.
	 *
	 * @param int $order_id Order.
	 * @return true|WP_Error
	 */
	public function create_transfers( $order_id );

	/**
	 * Reverse a transfer (full or partial, amount in paise).
	 *
	 * @param object   $transfer Transfer row.
	 * @param int|null $amount   Amount in paise (null = full).
	 * @return true|WP_Error
	 */
	public function reverse_transfer( $transfer, $amount = null );

	/**
	 * Verify an inbound webhook and return the decoded event.
	 *
	 * @param string $raw_body Raw request body.
	 * @param array  $headers  Lower-cased headers.
	 * @return array|WP_Error
	 */
	public function verify_webhook( $raw_body, array $headers );

	/**
	 * Process a verified webhook event.
	 *
	 * @param array $event Decoded event.
	 * @return true|WP_Error
	 */
	public function handle_event( array $event );
}
