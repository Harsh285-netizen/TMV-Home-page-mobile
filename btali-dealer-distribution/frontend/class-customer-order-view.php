<?php
/**
 * Customer order details: fulfilment, invoice, tracking.
 *
 * @package BtaliDealerDistribution
 */

defined( 'ABSPATH' ) || exit;

/**
 * Shown on My Account → View order and on the order-received page.
 */
class Btali_DD_Customer_Order_View {

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'woocommerce_order_details_after_order_table', array( __CLASS__, 'render' ), 5 );
		add_shortcode( 'btali_dealer_application', array( 'Btali_DD_Dealer_Application', 'shortcode' ) );
		add_action( 'admin_post_btali_dd_apply', array( 'Btali_DD_Dealer_Application', 'handle' ) );
		add_action( 'admin_post_nopriv_btali_dd_apply', array( 'Btali_DD_Dealer_Application', 'handle' ) );
	}

	/**
	 * Render the panel.
	 *
	 * @param WC_Order $order Order.
	 */
	public static function render( $order ) {
		if ( ! $order instanceof WC_Order ) {
			return;
		}
		$alloc = Btali_DD_Order_Allocation::get( $order->get_id() );
		if ( ! $alloc ) {
			return;
		}
		// Guests reach this only via a valid order-received URL (WooCommerce checks the key); pass it for the invoice link.
		$key = '';
		if ( ! is_user_logged_in() && isset( $_GET['key'] ) && hash_equals( $order->get_order_key(), sanitize_text_field( wp_unslash( $_GET['key'] ) ) ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			$key = $order->get_order_key();
		}
		$invoice = Btali_DD_Dealer_Invoice::current( $order->get_id() );
		Btali_DD_Plugin::render(
			'customer-order-details.php',
			array(
				'order'    => $order,
				'alloc'    => $alloc,
				'dealer'   => Btali_DD_Dealer_Manager::get( (int) $alloc->dealer_id ),
				'invoice'  => $invoice,
				'invoice_url' => $invoice ? Btali_DD_Dealer_Invoice::download_url( $invoice, $key ) : '',
				'dispatch' => Btali_DD_Dispatch_Manager::get( $order->get_id() ),
				'steps'    => self::steps( $alloc->fulfilment_status ),
			)
		);
	}

	/**
	 * Progress steps for the tracker.
	 *
	 * @param string $status Current status.
	 * @return array
	 */
	public static function steps( $status ) {
		$order = array(
			'placed'     => __( 'Order placed', 'btali-dealer-distribution' ),
			'accepted'   => __( 'Accepted by dealer', 'btali-dealer-distribution' ),
			'processing' => __( 'Processing', 'btali-dealer-distribution' ),
			'dispatched' => __( 'Dispatched', 'btali-dealer-distribution' ),
			'delivered'  => __( 'Delivered', 'btali-dealer-distribution' ),
		);
		$map = array(
			'new'                 => 0,
			'awaiting_acceptance' => 0,
			'stock_issue'         => 0,
			'admin_intervention'  => 0,
			'accepted'            => 1,
			'processing'          => 2,
			'invoice_uploaded'    => 2,
			'ready_for_dispatch'  => 2,
			'dispatched'          => 3,
			'delivered'           => 4,
		);
		$reached = $map[ $status ] ?? 0;
		$out     = array();
		$i       = 0;
		foreach ( $order as $key => $label ) {
			$out[] = array(
				'label' => $label,
				'done'  => $i <= $reached && 'cancelled' !== $status,
			);
			++$i;
		}
		return $out;
	}
}
