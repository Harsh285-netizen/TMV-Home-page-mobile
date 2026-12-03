<?php
/**
 * Razorpay + Razorpay Route provider (disabled until the business account and Route are approved).
 *
 * @package BtaliDealerDistribution
 */

defined( 'ABSPATH' ) || exit;

/**
 * Customer payments are collected by a Razorpay checkout gateway (e.g. the official "Razorpay for WooCommerce"
 * plugin) which verifies the payment and calls payment_complete(). This provider then:
 *  - verifies signed webhooks (payment.captured / payment.failed / transfer.* / refund.*),
 *  - transfers each dealer's eligible proceeds to their Route linked account,
 *  - tracks transfer status, reversals and settlement for reconciliation.
 * Nothing here is called unless "Enable Razorpay" and API keys are configured.
 */
class Btali_DD_Razorpay_Route implements Btali_DD_Payment_Provider {

	const API = 'https://api.razorpay.com/v1';

	/** @inheritDoc */
	public function get_id() {
		return 'razorpay';
	}

	/** @inheritDoc */
	public function get_name() {
		return __( 'Razorpay (Checkout + Route)', 'btali-dealer-distribution' );
	}

	/** @inheritDoc */
	public function is_enabled() {
		return Btali_DD_Settings::bool( 'razorpay_enabled' )
			&& '' !== (string) Btali_DD_Settings::get( 'razorpay_key_id' )
			&& '' !== (string) Btali_DD_Settings::get( 'razorpay_key_secret' );
	}

	/** @inheritDoc */
	public function supports_transfers() {
		return $this->is_enabled() && Btali_DD_Settings::bool( 'route_enabled' );
	}

	/**
	 * Authenticated API call.
	 *
	 * @param string     $method HTTP method.
	 * @param string     $path   Path beginning with /.
	 * @param array|null $body   JSON body.
	 * @return array|WP_Error Decoded response.
	 */
	public function request( $method, $path, $body = null ) {
		if ( ! $this->is_enabled() ) {
			return new WP_Error( 'disabled', __( 'Razorpay is not enabled.', 'btali-dealer-distribution' ) );
		}
		$args = array(
			'method'  => $method,
			'timeout' => 30,
			'headers' => array(
				// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- HTTP Basic auth.
				'Authorization' => 'Basic ' . base64_encode( Btali_DD_Settings::get( 'razorpay_key_id' ) . ':' . Btali_DD_Settings::get( 'razorpay_key_secret' ) ),
				'Content-Type'  => 'application/json',
			),
		);
		if ( null !== $body ) {
			$args['body'] = wp_json_encode( $body );
		}
		$response = wp_remote_request( self::API . $path, $args );
		if ( is_wp_error( $response ) ) {
			return $response;
		}
		$code = (int) wp_remote_retrieve_response_code( $response );
		$data = json_decode( wp_remote_retrieve_body( $response ), true );
		if ( $code < 200 || $code >= 300 ) {
			$msg = is_array( $data ) && isset( $data['error']['description'] ) ? $data['error']['description'] : 'HTTP ' . $code;
			return new WP_Error( 'razorpay_api', $msg, array( 'status' => $code ) );
		}
		return is_array( $data ) ? $data : array();
	}

	/**
	 * Dealer's share of an order in paise, from configurable commercial terms (nothing hard-coded).
	 *
	 * @param WC_Order $order Order.
	 * @return int
	 */
	public function transfer_amount( WC_Order $order ) {
		$base = (float) $order->get_total() - (float) $order->get_total_refunded();
		if ( ! Btali_DD_Settings::bool( 'route_include_shipping' ) ) {
			$base -= (float) $order->get_shipping_total() + (float) $order->get_shipping_tax();
		}
		if ( ! Btali_DD_Settings::bool( 'route_include_tax' ) ) {
			$base -= (float) $order->get_total_tax() - ( Btali_DD_Settings::bool( 'route_include_shipping' ) ? 0 : (float) $order->get_shipping_tax() );
		}
		$share  = max( 0, min( 100, (float) Btali_DD_Settings::get( 'route_share_percent', 100 ) ) );
		$amount = $base * $share / 100 - (float) Btali_DD_Settings::get( 'route_fixed_deduction', 0 );
		$paise  = (int) floor( round( $amount * 100, 4 ) );
		/**
		 * Final say on the dealer transfer amount (paise).
		 */
		return max( 0, (int) apply_filters( 'btali_dd_route_transfer_amount', $paise, $order ) );
	}

	/**
	 * Razorpay payment ID for an order.
	 *
	 * @param WC_Order $order Order.
	 * @return string
	 */
	public function payment_id( WC_Order $order ) {
		$id = (string) $order->get_transaction_id();
		if ( ! preg_match( '/^pay_[A-Za-z0-9]+$/', $id ) ) {
			$id = (string) $order->get_meta( '_btali_razorpay_payment_id' );
		}
		return (string) apply_filters( 'btali_dd_razorpay_payment_id', $id, $order );
	}

	/**
	 * Unix timestamp N working days (Mon–Fri) from now, for on_hold_until.
	 *
	 * @param int $days Working days.
	 * @return int
	 */
	public static function working_days_from_now( $days ) {
		$ts = time();
		while ( $days > 0 ) {
			$ts += DAY_IN_SECONDS;
			if ( (int) wp_date( 'N', $ts ) < 6 ) {
				--$days;
			}
		}
		return $ts;
	}

	/** @inheritDoc */
	public function create_transfers( $order_id ) {
		global $wpdb;
		if ( ! $this->supports_transfers() ) {
			return new WP_Error( 'disabled', __( 'Razorpay Route is not enabled.', 'btali-dealer-distribution' ) );
		}
		$order = wc_get_order( $order_id );
		$alloc = Btali_DD_Order_Allocation::get( $order_id, true );
		if ( ! $order || ! $alloc || 'paid' !== $alloc->payment_status || $alloc->is_test ) {
			return new WP_Error( 'not_paid', __( 'Transfers are created only for verified, paid, non-test orders.', 'btali-dealer-distribution' ) );
		}
		$dealer = Btali_DD_Dealer_Manager::get( (int) $alloc->dealer_id, true );
		if ( ! $dealer || '' === $dealer->razorpay_account_id ) {
			return new WP_Error( 'no_account', __( 'Dealer has no Razorpay linked account.', 'btali-dealer-distribution' ) );
		}
		$payment_id = $this->payment_id( $order );
		if ( '' === $payment_id ) {
			return new WP_Error( 'no_payment', __( 'Razorpay payment ID not found on the order.', 'btali-dealer-distribution' ) );
		}
		$amount = $this->transfer_amount( $order );
		if ( $amount <= 0 ) {
			return new WP_Error( 'amount', __( 'Calculated transfer amount is zero.', 'btali-dealer-distribution' ) );
		}
		$t   = Btali_DD_Database::table( 'route_transfers' );
		$key = 'order:' . (int) $order_id . ':dealer:' . (int) $dealer->id;
		$now = Btali_DD_Database::now();
		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$wpdb->query( $wpdb->prepare( "INSERT IGNORE INTO {$t} (idempotency_key, order_id, dealer_id, linked_account_id, provider, payment_id, amount, currency, status, created_at, updated_at) VALUES (%s, %d, %d, %s, 'razorpay', %s, %d, %s, 'pending', %s, %s)", $key, $order_id, $dealer->id, $dealer->razorpay_account_id, $payment_id, $amount, $order->get_currency(), $now, $now ) );
		// Claim the row: only one worker may call the API, and never after a transfer was created.
		$claimed = $wpdb->query( $wpdb->prepare( "UPDATE {$t} SET status = 'processing', attempts = attempts + 1, updated_at = %s WHERE idempotency_key = %s AND status IN ('pending','failed') AND transfer_id = ''", $now, $key ) );
		// phpcs:enable
		if ( 1 !== (int) $claimed ) {
			return true; // Already in flight or created — duplicate transfer prevented.
		}
		$transfer = array(
			'account'              => $dealer->razorpay_account_id,
			'amount'               => $amount,
			'currency'             => $order->get_currency(),
			'notes'                => array(
				'woocommerce_order_id' => (string) $order_id,
				'dealer_code'          => $dealer->dealer_code,
			),
			'linked_account_notes' => array( 'woocommerce_order_id' ),
			'on_hold'              => Btali_DD_Settings::bool( 'route_on_hold' ),
		);
		$delay = Btali_DD_Settings::int( 'route_settlement_delay_days' );
		if ( $transfer['on_hold'] && $delay > 0 ) {
			$transfer['on_hold_until'] = self::working_days_from_now( $delay );
		}
		$res = $this->request( 'POST', '/payments/' . rawurlencode( $payment_id ) . '/transfers', array( 'transfers' => array( $transfer ) ) );
		if ( is_wp_error( $res ) ) {
			$wpdb->update( $t, array( 'status' => 'failed', 'last_error' => $res->get_error_message(), 'updated_at' => Btali_DD_Database::now() ), array( 'idempotency_key' => $key ) );
			Btali_DD_Audit_Log::log( 'transfer.failed', 'order', $order_id, array( 'error' => $res->get_error_message() ), (int) $dealer->id );
			return $res;
		}
		$item = $res['items'][0] ?? array();
		$wpdb->update(
			$t,
			array(
				'transfer_id'   => (string) ( $item['id'] ?? '' ),
				'status'        => (string) ( $item['status'] ?? 'created' ),
				'on_hold'       => ! empty( $item['on_hold'] ) ? 1 : 0,
				'on_hold_until' => ! empty( $item['on_hold_until'] ) ? gmdate( 'Y-m-d H:i:s', (int) $item['on_hold_until'] ) : null,
				'last_error'    => null,
				'updated_at'    => Btali_DD_Database::now(),
			),
			array( 'idempotency_key' => $key )
		);
		/* translators: 1: amount, 2: transfer id */
		$order->add_order_note( sprintf( __( 'Razorpay Route transfer of %1$s created to dealer (%2$s).', 'btali-dealer-distribution' ), Btali_DD_Utils::money( $amount / 100, $order->get_currency() ), $item['id'] ?? '' ) );
		Btali_DD_Audit_Log::log( 'transfer.created', 'order', $order_id, array( 'transfer' => $item['id'] ?? '', 'amount' => $amount ), (int) $dealer->id );
		return true;
	}

	/** @inheritDoc */
	public function reverse_transfer( $transfer, $amount = null ) {
		global $wpdb;
		if ( empty( $transfer->transfer_id ) ) {
			return new WP_Error( 'no_transfer', __( 'Transfer has not been created.', 'btali-dealer-distribution' ) );
		}
		$remaining = (int) $transfer->amount - (int) $transfer->reversed_amount;
		$amount    = null === $amount ? $remaining : min( (int) $amount, $remaining );
		if ( $amount <= 0 ) {
			return new WP_Error( 'amount', __( 'Nothing left to reverse.', 'btali-dealer-distribution' ) );
		}
		$res = $this->request( 'POST', '/transfers/' . rawurlencode( $transfer->transfer_id ) . '/reversals', array( 'amount' => $amount ) );
		if ( is_wp_error( $res ) ) {
			return $res;
		}
		$reversed = (int) $transfer->reversed_amount + $amount;
		$wpdb->update(
			Btali_DD_Database::table( 'route_transfers' ),
			array(
				'reversed_amount' => $reversed,
				'status'          => $reversed >= (int) $transfer->amount ? 'reversed' : 'partially_reversed',
				'updated_at'      => Btali_DD_Database::now(),
			),
			array( 'id' => (int) $transfer->id )
		);
		Btali_DD_Audit_Log::log( 'transfer.reversed', 'order', (int) $transfer->order_id, array( 'amount' => $amount ), (int) $transfer->dealer_id );
		return true;
	}

	/** @inheritDoc */
	public function verify_webhook( $raw_body, array $headers ) {
		$secret = (string) Btali_DD_Settings::get( 'razorpay_webhook_secret' );
		if ( '' === $secret ) {
			return new WP_Error( 'no_secret', 'Webhook secret not configured.', array( 'status' => 503 ) );
		}
		$signature = (string) ( $headers['x-razorpay-signature'] ?? '' );
		$expected  = hash_hmac( 'sha256', $raw_body, $secret );
		if ( '' === $signature || ! hash_equals( $expected, $signature ) ) {
			return new WP_Error( 'bad_signature', 'Invalid webhook signature.', array( 'status' => 401 ) );
		}
		$event = json_decode( $raw_body, true );
		if ( ! is_array( $event ) || empty( $event['event'] ) ) {
			return new WP_Error( 'bad_payload', 'Malformed payload.', array( 'status' => 400 ) );
		}
		$event['_event_id'] = (string) ( $headers['x-razorpay-event-id'] ?? hash( 'sha256', $raw_body ) );
		return $event;
	}

	/**
	 * Find the WooCommerce order for a Razorpay payment entity.
	 *
	 * @param array $payment Payment entity.
	 * @return WC_Order|null
	 */
	private function order_for_payment( array $payment ) {
		$notes = $payment['notes'] ?? array();
		$id    = absint( $notes['woocommerce_order_id'] ?? 0 );
		if ( $id ) {
			$order = wc_get_order( $id );
			if ( $order ) {
				return $order;
			}
		}
		if ( ! empty( $payment['order_id'] ) ) {
			foreach ( array( '_razorpay_order_id', '_btali_razorpay_order_id' ) as $meta_key ) {
				$found = wc_get_orders(
					array(
						'limit'      => 1,
						'meta_key'   => $meta_key, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
						'meta_value' => $payment['order_id'], // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value
					)
				);
				if ( $found ) {
					return $found[0];
				}
			}
		}
		return null;
	}

	/** @inheritDoc */
	public function handle_event( array $event ) {
		global $wpdb;
		$type    = (string) $event['event'];
		$payload = $event['payload'] ?? array();
		switch ( $type ) {
			case 'payment.captured':
			case 'order.paid':
				$payment = $payload['payment']['entity'] ?? array();
				$order   = $this->order_for_payment( $payment );
				if ( ! $order || ! Btali_DD_Order_Allocation::get( $order->get_id(), true ) ) {
					return true; // Not one of ours.
				}
				$expected = (int) round( (float) $order->get_total() * 100 );
				if ( (int) ( $payment['amount'] ?? 0 ) !== $expected || strtoupper( (string) ( $payment['currency'] ?? '' ) ) !== $order->get_currency() ) {
					Btali_DD_Order_Manager::set_fulfilment_status( $order->get_id(), 'admin_intervention', __( 'Razorpay captured amount does not match the order total.', 'btali-dealer-distribution' ) );
					return true;
				}
				Btali_DD_Payment_Manager::record_transaction(
					array(
						'event_key'           => 'rzp:pay:' . ( $payment['id'] ?? '' ),
						'order_id'            => $order->get_id(),
						'provider'            => 'razorpay',
						'type'                => 'payment',
						'provider_payment_id' => (string) ( $payment['id'] ?? '' ),
						'provider_order_id'   => (string) ( $payment['order_id'] ?? '' ),
						'amount'              => (int) $payment['amount'],
						'currency'            => (string) $payment['currency'],
						'status'              => 'captured',
						'verified'            => 1,
					)
				);
				$order->update_meta_data( '_btali_razorpay_payment_id', (string) ( $payment['id'] ?? '' ) );
				$order->save();
				if ( Btali_DD_Order_Allocation::get( $order->get_id(), true )->is_test ) {
					Btali_DD_Payment_Manager::mark_paid( $order->get_id(), 'razorpay_webhook' ); // Flags for review; never marks a test order paid.
					return true;
				}
				if ( ! $order->is_paid() ) {
					$order->payment_complete( (string) ( $payment['id'] ?? '' ) );
				}
				Btali_DD_Payment_Manager::mark_paid( $order->get_id(), 'razorpay_webhook' );
				return true;

			case 'payment.failed':
				$payment = $payload['payment']['entity'] ?? array();
				$order   = $this->order_for_payment( $payment );
				if ( $order ) {
					$alloc = Btali_DD_Order_Allocation::get( $order->get_id(), true );
					if ( $alloc && 'paid' !== $alloc->payment_status ) {
						Btali_DD_Payment_Manager::set_payment_status( $order->get_id(), 'failed' );
						do_action( 'btali_dd_payment_failed', $order->get_id(), (string) ( $payment['error_description'] ?? '' ) );
					}
				}
				return true;

			case 'transfer.processed':
			case 'transfer.failed':
			case 'transfer.reversed':
				$transfer = $payload['transfer']['entity'] ?? array();
				if ( empty( $transfer['id'] ) ) {
					return true;
				}
				$status = str_replace( 'transfer.', '', $type );
				$t      = Btali_DD_Database::table( 'route_transfers' );
				$data   = array(
					'status'     => $status,
					'updated_at' => Btali_DD_Database::now(),
				);
				if ( ! empty( $transfer['processed_at'] ) ) {
					$data['settled_at'] = gmdate( 'Y-m-d H:i:s', (int) $transfer['processed_at'] );
				}
				if ( isset( $transfer['amount_reversed'] ) ) {
					$data['reversed_amount'] = (int) $transfer['amount_reversed'];
				}
				$wpdb->update( $t, $data, array( 'transfer_id' => (string) $transfer['id'] ) );
				if ( 'failed' === $status ) {
					$row = $wpdb->get_row( $wpdb->prepare( "SELECT order_id FROM {$t} WHERE transfer_id = %s", $transfer['id'] ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
					do_action( 'btali_dd_transfer_failed', $row ? (int) $row->order_id : 0, (string) ( $transfer['error']['description'] ?? 'transfer.failed' ) );
				}
				return true;

			case 'refund.processed':
				$refund = $payload['refund']['entity'] ?? array();
				$pay_id = (string) ( $refund['payment_id'] ?? '' );
				$tx     = Btali_DD_Database::table( 'payment_transactions' );
				$oid    = (int) $wpdb->get_var( $wpdb->prepare( "SELECT order_id FROM {$tx} WHERE provider_payment_id = %s AND type = 'payment' LIMIT 1", $pay_id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				if ( $oid ) {
					Btali_DD_Payment_Manager::record_transaction(
						array(
							'event_key'           => 'rzp:refund:' . ( $refund['id'] ?? '' ),
							'order_id'            => $oid,
							'provider'            => 'razorpay',
							'type'                => 'refund',
							'provider_payment_id' => $pay_id,
							'amount'              => (int) ( $refund['amount'] ?? 0 ),
							'status'              => 'processed',
							'verified'            => 1,
						)
					);
					$order = wc_get_order( $oid );
					if ( $order && (int) ( $refund['amount'] ?? 0 ) >= (int) round( (float) $order->get_total() * 100 ) ) {
						Btali_DD_Payment_Manager::set_payment_status( $oid, 'refunded' );
					}
				}
				return true;
		}
		return true; // Unhandled events are acknowledged.
	}
}
