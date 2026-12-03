<?php
/**
 * Payment status layer and provider registry.
 *
 * @package BtaliDealerDistribution
 */

defined( 'ABSPATH' ) || exit;

/**
 * Keeps payment state separate from fulfilment and from WooCommerce's own status. An allocation becomes "paid" only
 * through (a) a gateway that verified the payment server-side and called WC_Order::payment_complete(), (b) a signed
 * provider webhook, or (c) an administrator recording an offline confirmation with a reference. Test orders can never
 * become paid.
 */
class Btali_DD_Payment_Manager {

	/**
	 * Provider instances.
	 *
	 * @var Btali_DD_Payment_Provider[]|null
	 */
	private static $providers = null;

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'woocommerce_payment_complete', array( __CLASS__, 'on_payment_complete' ), 20 );
		add_action( 'btali_dd_create_transfers', array( __CLASS__, 'run_transfers' ) );
	}

	/**
	 * Registered providers.
	 *
	 * @return Btali_DD_Payment_Provider[]
	 */
	public static function providers() {
		if ( null === self::$providers ) {
			$list = array(
				'manual'   => new Btali_DD_Payment_Provider_Manual(),
				'razorpay' => new Btali_DD_Razorpay_Route(),
			);
			/**
			 * Register additional payment providers implementing Btali_DD_Payment_Provider.
			 */
			$list            = apply_filters( 'btali_dd_payment_providers', $list );
			self::$providers = array_filter(
				$list,
				static function ( $p ) {
					return $p instanceof Btali_DD_Payment_Provider;
				}
			);
		}
		return self::$providers;
	}

	/**
	 * Provider by ID.
	 *
	 * @param string $id ID.
	 * @return Btali_DD_Payment_Provider|null
	 */
	public static function provider( $id ) {
		$all = self::providers();
		return $all[ $id ] ?? null;
	}

	/**
	 * Active provider (falls back to manual when the configured one is not enabled).
	 *
	 * @return Btali_DD_Payment_Provider
	 */
	public static function active() {
		$p = self::provider( (string) Btali_DD_Settings::get( 'payment_provider', 'manual' ) );
		return ( $p && $p->is_enabled() ) ? $p : self::provider( 'manual' );
	}

	/**
	 * Are new orders created as test orders?
	 *
	 * @return bool
	 */
	public static function is_test_order_context() {
		return (bool) apply_filters( 'btali_dd_is_test_order', Btali_DD_Settings::bool( 'test_mode' ) );
	}

	/**
	 * Update allocation payment status.
	 *
	 * @param int    $order_id Order.
	 * @param string $status   Status.
	 * @return bool
	 */
	public static function set_payment_status( $order_id, $status ) {
		global $wpdb;
		if ( ! isset( Btali_DD_Order_Manager::payment_statuses()[ $status ] ) ) {
			return false;
		}
		$alloc = Btali_DD_Order_Allocation::get( $order_id, true );
		if ( ! $alloc || $alloc->payment_status === $status ) {
			return false;
		}
		$data = array(
			'payment_status' => $status,
			'updated_at'     => Btali_DD_Database::now(),
		);
		if ( 'paid' === $status ) {
			$data['paid_at'] = Btali_DD_Database::now();
		}
		$wpdb->update( Btali_DD_Database::table( 'order_allocations' ), $data, array( 'order_id' => (int) $order_id ) );
		Btali_DD_Order_Allocation::forget( $order_id );
		Btali_DD_Audit_Log::log( 'payment.status.' . $status, 'order', $order_id, array( 'from' => $alloc->payment_status ), (int) $alloc->dealer_id );
		do_action( 'btali_dd_payment_status_changed', (int) $order_id, $status, $alloc->payment_status );
		return true;
	}

	/**
	 * Record a transaction/event once (idempotent on event_key).
	 *
	 * @param array $data event_key, order_id, provider, type, provider_payment_id, provider_order_id, amount (paise), currency, status, verified, raw.
	 * @return bool True if this is the first time the event was recorded.
	 */
	public static function record_transaction( array $data ) {
		global $wpdb;
		$t = Btali_DD_Database::table( 'payment_transactions' );
		$r = $wpdb->query(
			$wpdb->prepare(
				// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				"INSERT IGNORE INTO {$t} (event_key, order_id, provider, type, provider_payment_id, provider_order_id, amount, currency, status, verified, raw, created_by, created_at) VALUES (%s, %d, %s, %s, %s, %s, %d, %s, %s, %d, %s, %d, %s)",
				substr( (string) $data['event_key'], 0, 120 ),
				(int) ( $data['order_id'] ?? 0 ),
				(string) ( $data['provider'] ?? 'manual' ),
				(string) ( $data['type'] ?? 'payment' ),
				(string) ( $data['provider_payment_id'] ?? '' ),
				(string) ( $data['provider_order_id'] ?? '' ),
				(int) ( $data['amount'] ?? 0 ),
				(string) ( $data['currency'] ?? 'INR' ),
				(string) ( $data['status'] ?? '' ),
				! empty( $data['verified'] ) ? 1 : 0,
				isset( $data['raw'] ) ? ( is_string( $data['raw'] ) ? $data['raw'] : wp_json_encode( $data['raw'] ) ) : null,
				get_current_user_id(),
				Btali_DD_Database::now()
			)
		);
		return 1 === (int) $r;
	}

	/**
	 * Mark an allocation paid after a verified confirmation. Idempotent.
	 *
	 * @param int    $order_id Order.
	 * @param string $source   Source description.
	 * @return true|WP_Error
	 */
	public static function mark_paid( $order_id, $source ) {
		$alloc = Btali_DD_Order_Allocation::get( $order_id, true );
		if ( ! $alloc ) {
			return new WP_Error( 'no_alloc', 'No allocation.' );
		}
		if ( 'paid' === $alloc->payment_status ) {
			return true;
		}
		if ( $alloc->is_test ) {
			// Test orders are never marked paid. A verified payment against one stays in the transaction ledger and is flagged for review.
			if ( 'admin_intervention' !== $alloc->fulfilment_status ) {
				Btali_DD_Order_Manager::set_fulfilment_status( $order_id, 'admin_intervention', __( 'A verified payment was received for an order created in test mode. The order was NOT marked paid; please review and refund or recreate it as a real order.', 'btali-dealer-distribution' ) );
			}
			return new WP_Error( 'test_order', __( 'Test orders can never be marked as paid.', 'btali-dealer-distribution' ) );
		}
		self::set_payment_status( $order_id, 'paid' );
		$commit = Btali_DD_Stock_Reservation::commit_order( $order_id, 'payment:' . $source );
		if ( is_wp_error( $commit ) ) {
			Btali_DD_Order_Manager::set_fulfilment_status( $order_id, 'stock_issue', __( 'Payment confirmed but dealer stock was no longer available (delayed confirmation).', 'btali-dealer-distribution' ) );
		}
		if ( self::active()->supports_transfers() ) {
			self::schedule_transfers( $order_id );
		}
		return true;
	}

	/**
	 * Does the order already have a verified, captured payment in the ledger?
	 *
	 * @param int $order_id Order.
	 * @return bool
	 */
	public static function has_captured_payment( $order_id ) {
		global $wpdb;
		$t = Btali_DD_Database::table( 'payment_transactions' );
		return (bool) $wpdb->get_var( $wpdb->prepare( "SELECT 1 FROM {$t} WHERE order_id = %d AND type = 'payment' AND status = 'captured' AND verified = 1 LIMIT 1", $order_id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	}

	/**
	 * Hook: woocommerce_payment_complete — gateways call this only after verifying the payment.
	 *
	 * @param int $order_id Order.
	 */
	public static function on_payment_complete( $order_id ) {
		$order = wc_get_order( $order_id );
		if ( ! $order || ! Btali_DD_Order_Allocation::get( $order_id, true ) || ! $order->is_paid() ) {
			return;
		}
		/**
		 * Gateways whose payment_complete() call is not a verified electronic payment (offline methods).
		 */
		$offline = apply_filters( 'btali_dd_unverified_gateways', array( 'cod', 'cheque', 'bacs' ) );
		if ( in_array( $order->get_payment_method(), $offline, true ) && ! $order->get_meta( '_btali_manual_payment_ref' ) ) {
			return;
		}
		// Already recorded by a webhook or a manual confirmation (which then calls payment_complete()): never count twice.
		if ( self::has_captured_payment( $order_id ) ) {
			self::mark_paid( $order_id, 'gateway:' . $order->get_payment_method() );
			return;
		}
		self::record_transaction(
			array(
				'event_key'           => 'wc:payment_complete:' . $order_id,
				'order_id'            => $order_id,
				'provider'            => $order->get_payment_method(),
				'type'                => 'payment',
				'provider_payment_id' => (string) $order->get_transaction_id(),
				'amount'              => (int) round( (float) $order->get_total() * 100 ),
				'currency'            => $order->get_currency(),
				'status'              => 'captured',
				'verified'            => 1,
			)
		);
		self::mark_paid( $order_id, 'gateway:' . $order->get_payment_method() );
	}

	/**
	 * Administrator records an offline payment confirmation (e.g. bank transfer UTR).
	 *
	 * @param int    $order_id  Order.
	 * @param string $reference Bank/UPI reference.
	 * @param float  $amount    Amount received.
	 * @return true|WP_Error
	 */
	public static function record_manual_payment( $order_id, $reference, $amount ) {
		if ( ! Btali_DD_Permissions::is_admin_user() ) {
			return new WP_Error( 'forbidden', __( 'Not allowed.', 'btali-dealer-distribution' ) );
		}
		$order = wc_get_order( $order_id );
		$alloc = Btali_DD_Order_Allocation::get( $order_id, true );
		if ( ! $order || ! $alloc ) {
			return new WP_Error( 'invalid', __( 'Order not found.', 'btali-dealer-distribution' ) );
		}
		if ( $alloc->is_test ) {
			return new WP_Error( 'test', __( 'Test orders can never be marked as paid.', 'btali-dealer-distribution' ) );
		}
		$reference = sanitize_text_field( $reference );
		if ( strlen( $reference ) < 6 ) {
			return new WP_Error( 'reference', __( 'Enter the bank/UPI transaction reference (UTR) of the verified payment.', 'btali-dealer-distribution' ) );
		}
		if ( abs( (float) $amount - (float) $order->get_total() ) > 0.009 ) {
			return new WP_Error( 'amount', __( 'The amount received must equal the order total.', 'btali-dealer-distribution' ) );
		}
		$first = self::record_transaction(
			array(
				'event_key'           => 'manual:' . $order_id,
				'order_id'            => $order_id,
				'provider'            => 'manual',
				'type'                => 'payment',
				'provider_payment_id' => $reference,
				'amount'              => (int) round( (float) $amount * 100 ),
				'currency'            => $order->get_currency(),
				'status'              => 'captured',
				'verified'            => 1,
			)
		);
		if ( ! $first ) {
			return new WP_Error( 'duplicate', __( 'A payment has already been recorded for this order.', 'btali-dealer-distribution' ) );
		}
		$order->update_meta_data( '_btali_manual_payment_ref', $reference );
		/* translators: %s: reference */
		$order->add_order_note( sprintf( __( 'Offline payment verified by administrator. Reference: %s', 'btali-dealer-distribution' ), $reference ) );
		$order->save();
		$res = self::mark_paid( $order_id, 'manual' );
		if ( ! $order->is_paid() ) {
			$order->payment_complete( $reference );
		}
		return $res;
	}

	/**
	 * Queue transfer creation in the background.
	 *
	 * @param int $order_id Order.
	 */
	public static function schedule_transfers( $order_id ) {
		if ( function_exists( 'as_enqueue_async_action' ) ) {
			as_enqueue_async_action( 'btali_dd_create_transfers', array( (int) $order_id ), Btali_DD_Scheduler::GROUP, true );
		} else {
			self::run_transfers( $order_id );
		}
	}

	/**
	 * Background job: create dealer transfers for a paid order.
	 *
	 * @param int $order_id Order.
	 */
	public static function run_transfers( $order_id ) {
		$provider = self::active();
		if ( ! $provider->supports_transfers() ) {
			return;
		}
		$res = $provider->create_transfers( (int) $order_id );
		if ( is_wp_error( $res ) ) {
			do_action( 'btali_dd_transfer_failed', (int) $order_id, $res->get_error_message() );
		}
	}
}
