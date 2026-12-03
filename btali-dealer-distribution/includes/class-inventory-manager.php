<?php
/**
 * Dealer-wise inventory.
 *
 * @package BtaliDealerDistribution
 */

defined( 'ABSPATH' ) || exit;

/**
 * Independent stock per dealer per product (or variation). WooCommerce global stock is not used for availability.
 * Available to sell = physical stock − reserved stock.
 */
class Btali_DD_Inventory_Manager {

	/**
	 * Inventory row.
	 *
	 * @param int $dealer_id  Dealer.
	 * @param int $product_id Product or variation ID.
	 * @param bool $for_update Lock the row (inside a transaction).
	 * @return object|null
	 */
	public static function get( $dealer_id, $product_id, $for_update = false ) {
		global $wpdb;
		$table = Btali_DD_Database::table( 'dealer_inventory' );
		$sql   = "SELECT * FROM {$table} WHERE dealer_id = %d AND product_id = %d" . ( $for_update ? ' FOR UPDATE' : '' );
		$row   = $wpdb->get_row( $wpdb->prepare( $sql, $dealer_id, $product_id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		return $row ? $row : null;
	}

	/**
	 * Units available to sell.
	 *
	 * @param int $dealer_id  Dealer.
	 * @param int $product_id Product/variation.
	 * @return int
	 */
	public static function available( $dealer_id, $product_id ) {
		$row = self::get( $dealer_id, $product_id );
		if ( ! $row || ! $row->is_enabled ) {
			return 0;
		}
		return max( 0, (int) $row->physical_stock - (int) $row->reserved_stock );
	}

	/**
	 * Availability status key for a row.
	 *
	 * @param object|null $row Inventory row.
	 * @return string in_stock|limited|out_of_stock
	 */
	public static function status_for( $row ) {
		if ( ! $row || ! $row->is_enabled ) {
			return 'out_of_stock';
		}
		$available = (int) $row->physical_stock - (int) $row->reserved_stock;
		if ( $available <= 0 ) {
			return 'out_of_stock';
		}
		return $available <= (int) $row->low_stock_threshold ? 'limited' : 'in_stock';
	}

	/**
	 * Create the inventory row if missing (idempotent).
	 *
	 * @param int $dealer_id  Dealer.
	 * @param int $product_id Product/variation.
	 * @return bool True when created.
	 */
	public static function ensure_row( $dealer_id, $product_id ) {
		global $wpdb;
		$product = wc_get_product( $product_id );
		if ( ! $product || $product->is_type( 'variable' ) || $product->is_type( 'grouped' ) ) {
			return false;
		}
		$table = Btali_DD_Database::table( 'dealer_inventory' );
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$res = $wpdb->query( $wpdb->prepare( "INSERT IGNORE INTO {$table} (dealer_id, product_id, sku, physical_stock, reserved_stock, low_stock_threshold, is_enabled, updated_at) VALUES (%d, %d, %s, 0, 0, %d, 1, %s)", $dealer_id, $product_id, (string) $product->get_sku(), Btali_DD_Settings::int( 'default_low_stock_threshold' ), Btali_DD_Database::now() ) );
		if ( $res ) {
			Btali_DD_Audit_Log::log( 'inventory.product_mapped', 'product', $product_id, array(), $dealer_id );
		}
		return (bool) $res;
	}

	/**
	 * Set physical stock to an absolute value.
	 *
	 * @param int    $dealer_id  Dealer.
	 * @param int    $product_id Product/variation.
	 * @param int    $new_qty    New physical quantity.
	 * @param string $note       Note.
	 * @param bool   $override   Admin override: allow going below reserved quantity.
	 * @return true|WP_Error
	 */
	public static function set_stock( $dealer_id, $product_id, $new_qty, $note = '', $override = false ) {
		$new_qty = (int) $new_qty;
		if ( $new_qty < 0 ) {
			return new WP_Error( 'negative', __( 'Stock cannot be negative.', 'btali-dealer-distribution' ) );
		}
		return self::mutate(
			$dealer_id,
			$product_id,
			static function ( $row ) use ( $new_qty ) {
				return $new_qty - (int) $row->physical_stock;
			},
			$override ? 'admin_override' : 'set',
			$note,
			'',
			$override
		);
	}

	/**
	 * Increase/decrease physical stock by a delta.
	 *
	 * @param int    $dealer_id  Dealer.
	 * @param int    $product_id Product/variation.
	 * @param int    $delta      Change (+/-).
	 * @param string $type       Change type for history.
	 * @param string $note       Note.
	 * @param string $reference  Reference (e.g. order:123).
	 * @return true|WP_Error
	 */
	public static function adjust( $dealer_id, $product_id, $delta, $type = 'adjust', $note = '', $reference = '' ) {
		$delta = (int) $delta;
		return self::mutate(
			$dealer_id,
			$product_id,
			static function () use ( $delta ) {
				return $delta;
			},
			$type,
			$note,
			$reference,
			false
		);
	}

	/**
	 * Update threshold / enabled flag.
	 *
	 * @param int  $dealer_id  Dealer.
	 * @param int  $product_id Product.
	 * @param int  $threshold  Low stock threshold.
	 * @param bool $enabled    Listed for sale.
	 */
	public static function update_meta( $dealer_id, $product_id, $threshold, $enabled ) {
		global $wpdb;
		$wpdb->update(
			Btali_DD_Database::table( 'dealer_inventory' ),
			array(
				'low_stock_threshold' => max( 0, (int) $threshold ),
				'is_enabled'          => $enabled ? 1 : 0,
				'updated_at'          => Btali_DD_Database::now(),
			),
			array(
				'dealer_id'  => (int) $dealer_id,
				'product_id' => (int) $product_id,
			)
		);
	}

	/**
	 * Transactional row mutation with history logging.
	 *
	 * @param int      $dealer_id  Dealer.
	 * @param int      $product_id Product.
	 * @param callable $delta_fn   Receives locked row, returns delta.
	 * @param string   $type       Change type.
	 * @param string   $note       Note.
	 * @param string   $reference  Reference.
	 * @param bool     $override   Allow below reserved.
	 * @return true|WP_Error
	 */
	private static function mutate( $dealer_id, $product_id, callable $delta_fn, $type, $note, $reference, $override ) {
		global $wpdb;
		self::ensure_row( $dealer_id, $product_id );
		$table = Btali_DD_Database::table( 'dealer_inventory' );
		$wpdb->query( 'START TRANSACTION' );
		$row = self::get( $dealer_id, $product_id, true );
		if ( ! $row ) {
			$wpdb->query( 'ROLLBACK' );
			return new WP_Error( 'no_row', __( 'This product is not in the dealer catalogue.', 'btali-dealer-distribution' ) );
		}
		$delta = (int) $delta_fn( $row );
		$after = (int) $row->physical_stock + $delta;
		if ( $after < 0 ) {
			$wpdb->query( 'ROLLBACK' );
			return new WP_Error( 'negative', __( 'Stock cannot go below zero.', 'btali-dealer-distribution' ) );
		}
		if ( ! $override && $delta < 0 && $after < (int) $row->reserved_stock ) {
			$wpdb->query( 'ROLLBACK' );
			return new WP_Error(
				'reserved',
				sprintf(
					/* translators: %d: reserved units */
					__( 'Cannot reduce stock below %d unit(s) currently reserved for checkouts and open orders.', 'btali-dealer-distribution' ),
					(int) $row->reserved_stock
				)
			);
		}
		if ( 0 === $delta ) {
			$wpdb->query( 'COMMIT' );
			return true;
		}
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$wpdb->query( $wpdb->prepare( "UPDATE {$table} SET physical_stock = %d, updated_at = %s WHERE id = %d", $after, Btali_DD_Database::now(), $row->id ) );
		self::log( $dealer_id, $product_id, $type, $delta, (int) $row->physical_stock, $after, $reference, $note );
		$wpdb->query( 'COMMIT' );

		if ( $after <= (int) $row->low_stock_threshold && (int) $row->physical_stock > (int) $row->low_stock_threshold ) {
			do_action( 'btali_dd_low_stock', (int) $dealer_id, (int) $product_id, $after );
		}
		Btali_DD_Audit_Log::log(
			'inventory.' . $type,
			'product',
			$product_id,
			array(
				'before' => (int) $row->physical_stock,
				'after'  => $after,
				'ref'    => $reference,
			),
			$dealer_id
		);
		return true;
	}

	/**
	 * Inventory history entry.
	 *
	 * @param int    $dealer_id  Dealer.
	 * @param int    $product_id Product.
	 * @param string $type       Type.
	 * @param int    $delta      Change.
	 * @param int    $before     Before.
	 * @param int    $after      After.
	 * @param string $reference  Reference.
	 * @param string $note       Note.
	 */
	public static function log( $dealer_id, $product_id, $type, $delta, $before, $after, $reference = '', $note = '' ) {
		global $wpdb;
		$wpdb->insert(
			Btali_DD_Database::table( 'inventory_log' ),
			array(
				'dealer_id'       => (int) $dealer_id,
				'product_id'      => (int) $product_id,
				'change_type'     => substr( $type, 0, 30 ),
				'quantity_change' => (int) $delta,
				'physical_before' => (int) $before,
				'physical_after'  => (int) $after,
				'reference'       => substr( (string) $reference, 0, 100 ),
				'note'            => substr( sanitize_text_field( (string) $note ), 0, 255 ),
				'user_id'         => get_current_user_id(),
				'created_at'      => Btali_DD_Database::now(),
			)
		);
	}

	/**
	 * Inventory listing with product names.
	 *
	 * @param array $args dealer_id, product_id, search, status (low|out|in), orderby, order, page, per_page.
	 * @return array{rows: array, total: int}
	 */
	public static function query( array $args ) {
		global $wpdb;
		$inv     = Btali_DD_Database::table( 'dealer_inventory' );
		$dealers = Btali_DD_Database::table( 'dealers' );
		$where   = array( '1=1' );
		$vals    = array();
		if ( ! empty( $args['dealer_id'] ) ) {
			$where[] = 'i.dealer_id = %d';
			$vals[]  = (int) $args['dealer_id'];
		}
		if ( ! empty( $args['product_id'] ) ) {
			$where[] = 'i.product_id = %d';
			$vals[]  = (int) $args['product_id'];
		}
		if ( ! empty( $args['search'] ) ) {
			$like    = '%' . $wpdb->esc_like( $args['search'] ) . '%';
			$where[] = '(p.post_title LIKE %s OR i.sku LIKE %s)';
			$vals[]  = $like;
			$vals[]  = $like;
		}
		$status = $args['status'] ?? '';
		if ( 'out' === $status ) {
			$where[] = '(i.physical_stock - i.reserved_stock) <= 0';
		} elseif ( 'low' === $status ) {
			$where[] = '(i.physical_stock - i.reserved_stock) > 0 AND (i.physical_stock - i.reserved_stock) <= i.low_stock_threshold';
		} elseif ( 'low_or_out' === $status ) {
			$where[] = '(i.physical_stock - i.reserved_stock) <= i.low_stock_threshold';
		} elseif ( 'in' === $status ) {
			$where[] = '(i.physical_stock - i.reserved_stock) > i.low_stock_threshold';
		}
		$orderby_map = array(
			'product'   => 'p.post_title',
			'sku'       => 'i.sku',
			'physical'  => 'i.physical_stock',
			'available' => 'available',
			'reserved'  => 'i.reserved_stock',
			'updated'   => 'i.updated_at',
			'dealer'    => 'd.business_name',
		);
		$orderby  = $orderby_map[ $args['orderby'] ?? '' ] ?? 'p.post_title';
		$order    = ( isset( $args['order'] ) && 'desc' === strtolower( $args['order'] ) ) ? 'DESC' : 'ASC';
		$per_page = max( 1, (int) ( $args['per_page'] ?? 25 ) );
		$page     = max( 1, (int) ( $args['page'] ?? 1 ) );
		$w        = implode( ' AND ', $where );
		$from     = "FROM {$inv} i INNER JOIN {$dealers} d ON d.id = i.dealer_id LEFT JOIN {$wpdb->posts} p ON p.ID = i.product_id";
		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$total = (int) $wpdb->get_var( $vals ? $wpdb->prepare( "SELECT COUNT(*) {$from} WHERE {$w}", $vals ) : "SELECT COUNT(*) {$from} WHERE {$w}" );
		$sql   = "SELECT i.*, (i.physical_stock - i.reserved_stock) AS available, p.post_title AS product_name, p.post_parent, p.post_type, d.business_name, d.dealer_code {$from} WHERE {$w} ORDER BY {$orderby} {$order}, i.id ASC LIMIT %d OFFSET %d";
		$rows  = $wpdb->get_results( $wpdb->prepare( $sql, array_merge( $vals, array( $per_page, ( $page - 1 ) * $per_page ) ) ) );
		// phpcs:enable
		foreach ( $rows as $r ) {
			$r->product_label = self::product_label( (int) $r->product_id, $r->product_name );
			$r->status_key    = self::status_for( $r );
		}
		return array(
			'rows'  => $rows,
			'total' => $total,
		);
	}

	/**
	 * Inventory history.
	 *
	 * @param array $args dealer_id, product_id, page, per_page.
	 * @return array{rows: array, total: int}
	 */
	public static function history( array $args ) {
		global $wpdb;
		$log   = Btali_DD_Database::table( 'inventory_log' );
		$where = array( '1=1' );
		$vals  = array();
		if ( ! empty( $args['dealer_id'] ) ) {
			$where[] = 'l.dealer_id = %d';
			$vals[]  = (int) $args['dealer_id'];
		}
		if ( ! empty( $args['product_id'] ) ) {
			$where[] = 'l.product_id = %d';
			$vals[]  = (int) $args['product_id'];
		}
		$per_page = max( 1, (int) ( $args['per_page'] ?? 25 ) );
		$page     = max( 1, (int) ( $args['page'] ?? 1 ) );
		$w        = implode( ' AND ', $where );
		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$total = (int) $wpdb->get_var( $vals ? $wpdb->prepare( "SELECT COUNT(*) FROM {$log} l WHERE {$w}", $vals ) : "SELECT COUNT(*) FROM {$log} l WHERE {$w}" );
		$rows  = $wpdb->get_results( $wpdb->prepare( "SELECT l.*, p.post_title AS product_name, u.display_name AS user_name FROM {$log} l LEFT JOIN {$wpdb->posts} p ON p.ID = l.product_id LEFT JOIN {$wpdb->users} u ON u.ID = l.user_id WHERE {$w} ORDER BY l.id DESC LIMIT %d OFFSET %d", array_merge( $vals, array( $per_page, ( $page - 1 ) * $per_page ) ) ) );
		// phpcs:enable
		foreach ( $rows as $r ) {
			$r->product_label = self::product_label( (int) $r->product_id, $r->product_name );
		}
		return array(
			'rows'  => $rows,
			'total' => $total,
		);
	}

	/**
	 * Products eligible for dealer catalogues (simple products and variations; not variable parents).
	 *
	 * @param int $exclude_dealer Exclude products already mapped to this dealer.
	 * @return array id => label
	 */
	public static function mappable_products( $exclude_dealer = 0 ) {
		global $wpdb;
		$inv = Btali_DD_Database::table( 'dealer_inventory' );
		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$sql = "SELECT p.ID, p.post_title, p.post_type, p.post_parent FROM {$wpdb->posts} p
			WHERE p.post_status = 'publish' AND p.post_type IN ('product','product_variation')
			AND NOT EXISTS (SELECT 1 FROM {$wpdb->posts} c WHERE c.post_parent = p.ID AND c.post_type = 'product_variation')";
		if ( $exclude_dealer ) {
			$sql .= $wpdb->prepare( " AND p.ID NOT IN (SELECT product_id FROM {$inv} WHERE dealer_id = %d)", $exclude_dealer );
		}
		$sql .= ' ORDER BY p.post_title ASC LIMIT 2000';
		$rows = $wpdb->get_results( $sql ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		// phpcs:enable
		$out = array();
		foreach ( $rows as $r ) {
			if ( 'product' === $r->post_type ) {
				$type = WC_Product_Factory::get_product_type( $r->ID );
				if ( in_array( $type, array( 'variable', 'grouped', 'external' ), true ) ) {
					continue;
				}
			}
			$out[ (int) $r->ID ] = self::product_label( (int) $r->ID, $r->post_title );
		}
		asort( $out );
		return $out;
	}

	/**
	 * Display label (variation attributes appended, SKU included).
	 *
	 * @param int    $product_id ID.
	 * @param string $fallback   Fallback title.
	 * @return string
	 */
	public static function product_label( $product_id, $fallback = '' ) {
		$product = wc_get_product( $product_id );
		if ( ! $product ) {
			/* translators: %d: product ID */
			return $fallback ? $fallback : sprintf( __( 'Deleted product #%d', 'btali-dealer-distribution' ), $product_id );
		}
		$name = $product->get_name();
		$sku  = $product->get_sku();
		return $sku ? $name . ' (' . $sku . ')' : $name;
	}

	/**
	 * Count low/out-of-stock rows for a dealer (or all).
	 *
	 * @param int $dealer_id Dealer (0 = all).
	 * @return int
	 */
	public static function low_stock_count( $dealer_id = 0 ) {
		global $wpdb;
		$inv = Btali_DD_Database::table( 'dealer_inventory' );
		$sql = "SELECT COUNT(*) FROM {$inv} WHERE is_enabled = 1 AND (physical_stock - reserved_stock) <= low_stock_threshold";
		if ( $dealer_id ) {
			$sql .= $wpdb->prepare( ' AND dealer_id = %d', $dealer_id );
		}
		return (int) $wpdb->get_var( $sql ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
	}
}
