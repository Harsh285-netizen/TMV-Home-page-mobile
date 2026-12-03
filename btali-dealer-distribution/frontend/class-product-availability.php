<?php
/**
 * Dealer-based availability on product pages and listings.
 *
 * @package BtaliDealerDistribution
 */

defined( 'ABSPATH' ) || exit;

/**
 * Outputs placeholders that the storefront script fills from the REST endpoint, so cached pages still show
 * availability for the visitor's own dealer. Exact quantities are hidden unless enabled.
 */
class Btali_DD_Product_Availability {

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'woocommerce_single_product_summary', array( __CLASS__, 'single_placeholder' ), 25 );
		add_action( 'woocommerce_after_shop_loop_item', array( __CLASS__, 'loop_placeholder' ), 7 );
		add_shortcode( 'btali_product_availability', array( __CLASS__, 'shortcode' ) );
	}

	/**
	 * Labels.
	 *
	 * @return array
	 */
	public static function labels() {
		return array(
			'in_stock'          => __( 'In Stock', 'btali-dealer-distribution' ),
			'limited'           => __( 'Limited Availability', 'btali-dealer-distribution' ),
			'out_of_stock'      => __( 'Currently Unavailable', 'btali-dealer-distribution' ),
			'not_deliverable'   => __( 'Not Deliverable to Your PIN Code', 'btali-dealer-distribution' ),
			'pincode_required'  => __( 'Enter PIN code to check availability', 'btali-dealer-distribution' ),
		);
	}

	/**
	 * Availability for the current visitor.
	 *
	 * @param int $product_id Product (simple, variable parent or variation).
	 * @return array{status: string, label: string, purchasable: bool, quantity?: int, variations?: array}
	 */
	public static function for_product( $product_id ) {
		$labels  = self::labels();
		$state   = Btali_DD_Customer_Session::current();
		$product = wc_get_product( $product_id );
		if ( ! $product ) {
			return array( 'status' => 'out_of_stock', 'label' => $labels['out_of_stock'], 'purchasable' => false );
		}
		if ( ! $state ) {
			return array( 'status' => 'pincode_required', 'label' => $labels['pincode_required'], 'purchasable' => false );
		}
		if ( ! $state['serviceable'] ) {
			return array( 'status' => 'not_deliverable', 'label' => $labels['not_deliverable'], 'purchasable' => false );
		}
		$dealer_id = (int) $state['dealer_id'];

		if ( $product->is_type( 'variable' ) ) {
			$best       = 'out_of_stock';
			$rank       = array( 'out_of_stock' => 0, 'limited' => 1, 'in_stock' => 2 );
			$variations = array();
			foreach ( $product->get_children() as $vid ) {
				$st                       = Btali_DD_Inventory_Manager::status_for( Btali_DD_Inventory_Manager::get( $dealer_id, $vid ) );
				$variations[ (int) $vid ] = $st;
				if ( $rank[ $st ] > $rank[ $best ] ) {
					$best = $st;
				}
			}
			return array( 'status' => $best, 'label' => $labels[ $best ], 'purchasable' => 'out_of_stock' !== $best, 'variations' => $variations );
		}

		$row    = Btali_DD_Inventory_Manager::get( $dealer_id, $product_id );
		$status = Btali_DD_Inventory_Manager::status_for( $row );
		$out    = array( 'status' => $status, 'label' => $labels[ $status ], 'purchasable' => 'out_of_stock' !== $status );
		if ( Btali_DD_Settings::bool( 'show_exact_stock' ) && $row ) {
			$out['quantity'] = max( 0, (int) $row->physical_stock - (int) $row->reserved_stock );
		}
		return $out;
	}

	/**
	 * Placeholder markup.
	 *
	 * @param int    $product_id Product.
	 * @param string $context    single|loop.
	 * @return string
	 */
	public static function placeholder( $product_id, $context = 'single' ) {
		return '<div class="btali-availability btali-availability--' . esc_attr( $context ) . '" data-btali-availability="' . (int) $product_id . '" aria-live="polite"><span class="btali-availability__dot" aria-hidden="true"></span><span class="btali-availability__text"></span></div>';
	}

	/**
	 * Single product hook.
	 */
	public static function single_placeholder() {
		global $product;
		if ( $product instanceof WC_Product ) {
			echo self::placeholder( $product->get_id(), 'single' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in placeholder().
		}
	}

	/**
	 * Loop hook.
	 */
	public static function loop_placeholder() {
		global $product;
		if ( $product instanceof WC_Product ) {
			echo self::placeholder( $product->get_id(), 'loop' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		}
	}

	/**
	 * [btali_product_availability id="123"] (defaults to current product).
	 *
	 * @param array $atts Atts.
	 * @return string
	 */
	public static function shortcode( $atts ) {
		global $product;
		$atts = shortcode_atts( array( 'id' => 0 ), $atts, 'btali_product_availability' );
		$id   = absint( $atts['id'] );
		if ( ! $id && $product instanceof WC_Product ) {
			$id = $product->get_id();
		}
		return $id ? self::placeholder( $id, 'single' ) : '';
	}
}
