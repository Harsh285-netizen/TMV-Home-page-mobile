<?php
/**
 * WP-CLI commands: `wp btali-dd …`.
 *
 * @package BtaliDealerDistribution
 */

defined( 'ABSPATH' ) || exit;

/**
 * Operational commands for staging, pilots and maintenance.
 */
class Btali_DD_Cli {

	/**
	 * Register.
	 */
	public static function register() {
		WP_CLI::add_command( 'btali-dd', __CLASS__ );
	}

	/**
	 * Show system status.
	 *
	 * ## EXAMPLES
	 *
	 *     wp btali-dd status
	 *
	 * @when after_wp_load
	 */
	public function status() {
		$c = Btali_DD_Order_Manager::status_counts();
		WP_CLI::log( 'Plugin ' . BTALI_DD_VERSION . ', DB ' . get_option( 'btali_dd_db_version' ) );
		WP_CLI::log( 'Test mode: ' . ( Btali_DD_Settings::bool( 'test_mode' ) ? 'ON' : 'off' ) . ' | Provider: ' . Btali_DD_Payment_Manager::active()->get_id() . ' | Transfers: ' . ( Btali_DD_Payment_Manager::active()->supports_transfers() ? 'on' : 'off' ) );
		WP_CLI::log( 'Serviceable PINs: ' . Btali_DD_Pincode_Manager::covered_count() );
		foreach ( $c as $k => $v ) {
			WP_CLI::log( sprintf( '  %-20s %d', $k, $v ) );
		}
	}

	/**
	 * Create a dealer (pending unless --activate).
	 *
	 * ## OPTIONS
	 *
	 * --name=<name>
	 * : Name.
	 *
	 * --email=<email>
	 * : Email.
	 *
	 * [--gstin=<gstin>]
	 * : Gstin.
	 *
	 * [--mobile=<mobile>]
	 * : Mobile.
	 *
	 * [--city=<city>]
	 * : City.
	 *
	 * [--state=<state>]
	 * : State.
	 *
	 * [--pincodes=<list>]
	 * : Comma-separated PIN codes.
	 *
	 * [--login=<username>]
	 * : Login.
	 *
	 * [--activate]
	 * : Activate.
	 *
	 * @when after_wp_load
	 * @param array $args  Args.
	 * @param array $assoc Assoc.
	 */
	public function create_dealer( $args, $assoc ) {
		$data = Btali_DD_Dealer_Manager::validate(
			array(
				'business_name' => $assoc['name'],
				'email'         => $assoc['email'],
				'gstin'         => $assoc['gstin'] ?? '',
				'mobile'        => $assoc['mobile'] ?? '',
				'city'          => $assoc['city'] ?? '',
				'state'         => $assoc['state'] ?? '',
				'status'        => 'pending',
			)
		);
		if ( is_wp_error( $data ) ) {
			WP_CLI::error( implode( ' ', $data->get_error_messages() ) );
		}
		$id = Btali_DD_Dealer_Manager::create( $data );
		if ( is_wp_error( $id ) ) {
			WP_CLI::error( $id->get_error_message() );
		}
		if ( ! empty( $assoc['pincodes'] ) ) {
			$p = Btali_DD_Utils::parse_pincode_list( $assoc['pincodes'] );
			$r = Btali_DD_Pincode_Manager::assign( $id, $p['valid'] );
			WP_CLI::log( 'PINs assigned: ' . count( $r['added'] ) . ( $p['invalid'] ? ' invalid: ' . implode( ',', $p['invalid'] ) : '' ) );
		}
		if ( ! empty( $assoc['login'] ) ) {
			$u = Btali_DD_Dealer_Manager::link_user( $id, $assoc['login'] );
			if ( is_wp_error( $u ) ) {
				WP_CLI::warning( $u->get_error_message() );
			}
		}
		if ( ! empty( $assoc['activate'] ) ) {
			$s = Btali_DD_Dealer_Manager::set_status( $id, 'active' );
			if ( is_wp_error( $s ) ) {
				WP_CLI::warning( $s->get_error_message() );
			}
		}
		WP_CLI::success( 'Dealer ' . Btali_DD_Dealer_Manager::get( $id, true )->dealer_code . ' created (ID ' . $id . ').' );
	}

	/**
	 * Assign PIN codes to a dealer.
	 *
	 * ## OPTIONS
	 *
	 * <dealer_code>
	 * : Dealer code.
	 *
	 * <pincodes>
	 * : Comma-separated.
	 *
	 * @when after_wp_load
	 * @param array $args Args.
	 */
	public function assign_pincodes( $args ) {
		$dealer = Btali_DD_Dealer_Manager::get_by_code( $args[0] );
		if ( ! $dealer ) {
			WP_CLI::error( 'Unknown dealer code.' );
		}
		$p = Btali_DD_Utils::parse_pincode_list( $args[1] );
		$r = Btali_DD_Pincode_Manager::assign( (int) $dealer->id, $p['valid'] );
		WP_CLI::success( sprintf( 'Added %d, conflicts %d, invalid %d.', count( $r['added'] ), count( $r['conflicts'] ), count( $p['invalid'] ) + count( $r['skipped'] ) ) );
		foreach ( $r['conflicts'] as $c ) {
			WP_CLI::warning( 'Conflict: ' . $c );
		}
	}

	/**
	 * Set dealer stock for a product (by ID or SKU).
	 *
	 * ## OPTIONS
	 *
	 * <dealer_code>
	 * : Dealer code.
	 *
	 * <product>
	 * : Product/variation ID or SKU.
	 *
	 * <qty>
	 * : Qty.
	 *
	 * @when after_wp_load
	 * @param array $args Args.
	 */
	public function set_stock( $args ) {
		$dealer = Btali_DD_Dealer_Manager::get_by_code( $args[0] );
		if ( ! $dealer ) {
			WP_CLI::error( 'Unknown dealer code.' );
		}
		$pid = ctype_digit( (string) $args[1] ) ? (int) $args[1] : (int) wc_get_product_id_by_sku( $args[1] );
		if ( ! $pid ) {
			WP_CLI::error( 'Product not found.' );
		}
		Btali_DD_Inventory_Manager::ensure_row( (int) $dealer->id, $pid );
		$r = Btali_DD_Inventory_Manager::set_stock( (int) $dealer->id, $pid, (int) $args[2], 'WP-CLI' );
		if ( is_wp_error( $r ) ) {
			WP_CLI::error( $r->get_error_message() );
		}
		WP_CLI::success( 'Stock set.' );
	}

	/**
	 * Seed the pilot dealer "Darbar Traders" (pending, test-safe). Idempotent.
	 *
	 * ## OPTIONS
	 *
	 * --email=<email>
	 * : Dealer email address.
	 *
	 * --pincodes=<list>
	 * : PIN codes the pilot dealer serves.
	 *
	 * [--gstin=<gstin>]
	 * : Dealer GSTIN (required to activate).
	 *
	 * [--stock=<qty>]
	 * : Opening stock for every mappable product (default 0).
	 *
	 * [--activate]
	 * : Activate.
	 *
	 * @when after_wp_load
	 * @param array $args  Args.
	 * @param array $assoc Assoc.
	 */
	public function seed_pilot( $args, $assoc ) {
		if ( ! Btali_DD_Settings::bool( 'test_mode' ) ) {
			WP_CLI::error( 'Refusing to seed the pilot while test mode is off.' );
		}
		global $wpdb;
		$t  = Btali_DD_Database::table( 'dealers' );
		$id = (int) $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$t} WHERE business_name = %s", 'Darbar Traders' ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		if ( ! $id ) {
			$data = Btali_DD_Dealer_Manager::validate(
				array(
					'business_name' => 'Darbar Traders',
					'email'         => $assoc['email'],
					'gstin'         => $assoc['gstin'] ?? '',
					'status'        => 'pending',
					'notes'         => 'Pilot dealer (test orders only).',
				)
			);
			if ( is_wp_error( $data ) ) {
				WP_CLI::error( implode( ' ', $data->get_error_messages() ) );
			}
			$id = Btali_DD_Dealer_Manager::create( $data );
			if ( is_wp_error( $id ) ) {
				WP_CLI::error( $id->get_error_message() );
			}
		}
		$p = Btali_DD_Utils::parse_pincode_list( $assoc['pincodes'] );
		$r = Btali_DD_Pincode_Manager::assign( $id, $p['valid'] );
		$q = max( 0, (int) ( $assoc['stock'] ?? 0 ) );
		$n = 0;
		foreach ( array_keys( Btali_DD_Inventory_Manager::mappable_products() ) as $pid ) {
			Btali_DD_Inventory_Manager::ensure_row( $id, $pid );
			if ( $q ) {
				$row = Btali_DD_Inventory_Manager::get( $id, $pid );
				if ( $row && (int) $row->physical_stock < $q ) {
					Btali_DD_Inventory_Manager::set_stock( $id, $pid, $q, 'Pilot seed' );
				}
			}
			++$n;
		}
		if ( ! empty( $assoc['activate'] ) ) {
			$s = Btali_DD_Dealer_Manager::set_status( $id, 'active' );
			if ( is_wp_error( $s ) ) {
				WP_CLI::warning( $s->get_error_message() );
			}
		}
		WP_CLI::success( sprintf( 'Darbar Traders (ID %d): %d PINs, %d products mapped, conflicts %d.', $id, count( $r['added'] ), $n, count( $r['conflicts'] ) ) );
	}

	/**
	 * Release expired reservations and purge expired sessions.
	 *
	 * @when after_wp_load
	 */
	public function cleanup() {
		$n = Btali_DD_Stock_Reservation::cleanup_expired();
		Btali_DD_Customer_Session::purge_expired();
		WP_CLI::success( "Released {$n} expired reservations." );
	}

	/**
	 * Check reserved_stock counters against active reservations (and optionally fix drift).
	 *
	 * ## OPTIONS
	 *
	 * [--fix]
	 * : Fix.
	 *
	 * @when after_wp_load
	 * @param array $args  Args.
	 * @param array $assoc Assoc.
	 */
	public function verify_reservations( $args, $assoc ) {
		global $wpdb;
		$inv  = Btali_DD_Database::table( 'dealer_inventory' );
		$rt   = Btali_DD_Database::table( 'stock_reservations' );
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$rows = $wpdb->get_results( "SELECT i.id, i.dealer_id, i.product_id, i.reserved_stock, COALESCE(SUM(r.quantity),0) AS held FROM {$inv} i LEFT JOIN {$rt} r ON r.dealer_id = i.dealer_id AND r.product_id = i.product_id AND r.status IN ('active','order_hold') GROUP BY i.id HAVING i.reserved_stock <> held" );
		if ( ! $rows ) {
			WP_CLI::success( 'Reserved counters match active reservations.' );
			return;
		}
		foreach ( $rows as $r ) {
			WP_CLI::warning( sprintf( 'dealer %d product %d: counter %d, reservations %d', $r->dealer_id, $r->product_id, $r->reserved_stock, $r->held ) );
			if ( ! empty( $assoc['fix'] ) ) {
				$wpdb->update( $inv, array( 'reserved_stock' => (int) $r->held ), array( 'id' => (int) $r->id ) );
				Btali_DD_Audit_Log::log( 'inventory.reserved_resync', 'product', (int) $r->product_id, array( 'from' => (int) $r->reserved_stock, 'to' => (int) $r->held ), (int) $r->dealer_id );
			}
		}
		if ( ! empty( $assoc['fix'] ) ) {
			WP_CLI::success( 'Fixed ' . count( $rows ) . ' rows.' );
		}
	}
}
