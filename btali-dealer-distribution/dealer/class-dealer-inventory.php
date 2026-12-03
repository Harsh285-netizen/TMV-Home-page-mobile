<?php
/**
 * Dealer inventory actions.
 *
 * @package BtaliDealerDistribution
 */

defined( 'ABSPATH' ) || exit;

/**
 * Dealers can only change rows keyed by their own dealer ID (never accepted from the form).
 */
class Btali_DD_Dealer_Inventory {

	/**
	 * Handle an inventory action.
	 *
	 * @param object $dealer Dealer.
	 * @param string $action stock|stock_bulk|add_product.
	 * @param array  $input  Input.
	 * @return array{0: true|WP_Error, 1: string}
	 */
	public static function handle( $dealer, $action, array $input ) {
		$dealer_id = (int) $dealer->id;
		switch ( $action ) {
			case 'add_product':
				if ( ! Btali_DD_Settings::bool( 'dealer_can_add_products' ) ) {
					return array( new WP_Error( 'forbidden', __( 'Products are assigned by the administrator.', 'btali-dealer-distribution' ) ), '' );
				}
				$product_id = absint( $input['product_id'] ?? 0 );
				if ( ! isset( Btali_DD_Inventory_Manager::mappable_products()[ $product_id ] ) ) {
					return array( new WP_Error( 'product', __( 'Select a valid product.', 'btali-dealer-distribution' ) ), '' );
				}
				Btali_DD_Inventory_Manager::ensure_row( $dealer_id, $product_id );
				$qty = max( 0, (int) ( $input['quantity'] ?? 0 ) );
				if ( $qty ) {
					$r = Btali_DD_Inventory_Manager::set_stock( $dealer_id, $product_id, $qty, __( 'Opening stock', 'btali-dealer-distribution' ) );
					if ( is_wp_error( $r ) ) {
						return array( $r, '' );
					}
				}
				return array( true, __( 'Product added to your catalogue.', 'btali-dealer-distribution' ) );

			case 'stock':
				$product_id = absint( $input['product_id'] ?? 0 );
				if ( ! Btali_DD_Inventory_Manager::get( $dealer_id, $product_id ) ) {
					return array( new WP_Error( 'forbidden', __( 'This product is not in your catalogue.', 'btali-dealer-distribution' ) ), '' );
				}
				$mode = sanitize_key( $input['mode'] ?? 'set' );
				$qty  = (int) ( $input['quantity'] ?? 0 );
				$note = sanitize_text_field( $input['note'] ?? '' );
				if ( $qty < 0 || $qty > 1000000 ) {
					return array( new WP_Error( 'qty', __( 'Enter a quantity between 0 and 1,000,000.', 'btali-dealer-distribution' ) ), '' );
				}
				if ( 'add' === $mode ) {
					$r = Btali_DD_Inventory_Manager::adjust( $dealer_id, $product_id, $qty, 'increase', $note );
				} elseif ( 'remove' === $mode ) {
					$r = Btali_DD_Inventory_Manager::adjust( $dealer_id, $product_id, -$qty, 'decrease', $note );
				} else {
					$r = Btali_DD_Inventory_Manager::set_stock( $dealer_id, $product_id, $qty, $note );
				}
				if ( ! is_wp_error( $r ) && isset( $input['low_stock_threshold'] ) ) {
					Btali_DD_Inventory_Manager::update_meta( $dealer_id, $product_id, absint( $input['low_stock_threshold'] ), ! empty( $input['is_enabled'] ) );
				}
				return array( $r, __( 'Stock updated.', 'btali-dealer-distribution' ) );

			case 'stock_bulk':
				$rows   = isset( $input['stock'] ) && is_array( $input['stock'] ) ? $input['stock'] : array();
				$errors = array();
				$n      = 0;
				foreach ( $rows as $product_id => $qty ) {
					$product_id = absint( $product_id );
					if ( '' === $qty || ! is_numeric( $qty ) || ! Btali_DD_Inventory_Manager::get( $dealer_id, $product_id ) ) {
						continue;
					}
					$row = Btali_DD_Inventory_Manager::get( $dealer_id, $product_id );
					if ( (int) $qty === (int) $row->physical_stock ) {
						continue;
					}
					$r = Btali_DD_Inventory_Manager::set_stock( $dealer_id, $product_id, (int) $qty, __( 'Bulk update', 'btali-dealer-distribution' ) );
					if ( is_wp_error( $r ) ) {
						$errors[] = Btali_DD_Inventory_Manager::product_label( $product_id ) . ': ' . $r->get_error_message();
					} else {
						++$n;
					}
				}
				if ( $errors ) {
					return array( new WP_Error( 'partial', implode( ' ', $errors ) ), '' );
				}
				/* translators: %d count */
				return array( true, sprintf( _n( '%d product updated.', '%d products updated.', $n, 'btali-dealer-distribution' ), $n ) );
		}
		return array( new WP_Error( 'unknown', __( 'Unknown action.', 'btali-dealer-distribution' ) ), '' );
	}
}
