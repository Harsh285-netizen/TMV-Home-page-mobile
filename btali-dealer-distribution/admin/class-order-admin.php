<?php
/**
 * WooCommerce order screens: dealer column + meta box (HPOS and legacy).
 *
 * @package BtaliDealerDistribution
 */

defined( 'ABSPATH' ) || exit;

/**
 * Order admin integration.
 */
class Btali_DD_Order_Admin {

	/**
	 * Hooks.
	 */
	public static function init() {
		// HPOS list.
		add_filter( 'manage_woocommerce_page_wc-orders_columns', array( __CLASS__, 'columns' ), 20 );
		add_action( 'manage_woocommerce_page_wc-orders_custom_column', array( __CLASS__, 'column_hpos' ), 10, 2 );
		// Legacy list.
		add_filter( 'manage_edit-shop_order_columns', array( __CLASS__, 'columns' ), 20 );
		add_action( 'manage_shop_order_posts_custom_column', array( __CLASS__, 'column_legacy' ), 10, 2 );
		add_action( 'add_meta_boxes', array( __CLASS__, 'meta_box' ), 30 );
	}

	/**
	 * Add the column after the status column.
	 *
	 * @param array $cols Columns.
	 * @return array
	 */
	public static function columns( $cols ) {
		$out = array();
		foreach ( $cols as $k => $v ) {
			$out[ $k ] = $v;
			if ( 'order_status' === $k ) {
				$out['btali_dealer'] = __( 'Dealer / fulfilment', 'btali-dealer-distribution' );
			}
		}
		if ( ! isset( $out['btali_dealer'] ) ) {
			$out['btali_dealer'] = __( 'Dealer / fulfilment', 'btali-dealer-distribution' );
		}
		return $out;
	}

	/**
	 * HPOS column.
	 *
	 * @param string   $col   Column.
	 * @param WC_Order $order Order.
	 */
	public static function column_hpos( $col, $order ) {
		if ( 'btali_dealer' === $col ) {
			self::cell( $order->get_id() );
		}
	}

	/**
	 * Legacy column.
	 *
	 * @param string $col     Column.
	 * @param int    $post_id Order ID.
	 */
	public static function column_legacy( $col, $post_id ) {
		if ( 'btali_dealer' === $col ) {
			self::cell( (int) $post_id );
		}
	}

	/**
	 * Column cell.
	 *
	 * @param int $order_id Order.
	 */
	private static function cell( $order_id ) {
		$alloc = Btali_DD_Order_Allocation::get( $order_id );
		if ( ! $alloc ) {
			echo '<span class="btali-muted">—</span>';
			return;
		}
		$dealer = Btali_DD_Dealer_Manager::get( (int) $alloc->dealer_id );
		echo esc_html( $dealer ? $dealer->business_name : '#' . $alloc->dealer_id ) . '<br>';
		echo Btali_DD_Admin_UI::badge( $alloc->fulfilment_status, Btali_DD_Order_Manager::label( $alloc->fulfilment_status ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		if ( $alloc->is_test ) {
			echo ' ' . Btali_DD_Admin_UI::badge( 'test', 'TEST' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		}
	}

	/**
	 * Register the meta box on both order screens.
	 */
	public static function meta_box() {
		$screens = array( 'shop_order' );
		if ( function_exists( 'wc_get_page_screen_id' ) ) {
			$screens[] = wc_get_page_screen_id( 'shop-order' );
		}
		foreach ( array_unique( $screens ) as $screen ) {
			add_meta_box( 'btali-dd-order', __( 'Dealer fulfilment', 'btali-dealer-distribution' ), array( __CLASS__, 'render_box' ), $screen, 'side', 'high' );
		}
	}

	/**
	 * Meta box body.
	 *
	 * @param WP_Post|WC_Order $obj Post or order.
	 */
	public static function render_box( $obj ) {
		$order = $obj instanceof WC_Order ? $obj : wc_get_order( $obj->ID );
		if ( ! $order ) {
			return;
		}
		$alloc = Btali_DD_Order_Allocation::get( $order->get_id() );
		if ( ! $alloc ) {
			echo '<p>' . esc_html__( 'Not allocated to a dealer.', 'btali-dealer-distribution' ) . '</p>';
		} else {
			$dealer = Btali_DD_Dealer_Manager::get( (int) $alloc->dealer_id );
			echo '<p><strong>' . esc_html( $dealer ? $dealer->business_name . ' (' . $dealer->dealer_code . ')' : '#' . $alloc->dealer_id ) . '</strong><br>';
			echo esc_html__( 'PIN', 'btali-dealer-distribution' ) . ': ' . esc_html( $alloc->pincode ) . '</p>';
			echo '<p>' . Btali_DD_Admin_UI::badge( $alloc->fulfilment_status, Btali_DD_Order_Manager::label( $alloc->fulfilment_status ) ) . ' ' . Btali_DD_Admin_UI::badge( 'pay-' . $alloc->payment_status, Btali_DD_Order_Manager::payment_statuses()[ $alloc->payment_status ] ?? $alloc->payment_status ) . ( $alloc->is_test ? ' ' . Btali_DD_Admin_UI::badge( 'test', 'TEST' ) : '' ) . '</p>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			echo '<p>' . esc_html__( 'Invoice', 'btali-dealer-distribution' ) . ': ' . esc_html( 'uploaded' === $alloc->invoice_status ? __( 'uploaded', 'btali-dealer-distribution' ) : __( 'pending', 'btali-dealer-distribution' ) ) . '</p>';
		}
		echo '<p><a class="button" href="' . esc_url( Btali_DD_Admin_UI::url( 'btali-dd-orders', array( 'order' => $order->get_id() ) ) ) . '">' . esc_html__( 'Manage fulfilment', 'btali-dealer-distribution' ) . '</a></p>';
	}
}
