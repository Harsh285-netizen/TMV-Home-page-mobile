<?php
/**
 * PIN code territories.
 *
 * @package BtaliDealerDistribution
 */

defined( 'ABSPATH' ) || exit;

/**
 * Assign PIN codes to dealers and resolve the responsible dealer for a PIN.
 */
class Btali_DD_Pincode_Manager {

	const CACHE_GROUP = 'btali_dd_pin';

	/**
	 * Cache salt; bumped whenever territories or dealer statuses change.
	 *
	 * @return string
	 */
	private static function salt() {
		$salt = wp_cache_get( 'salt', self::CACHE_GROUP );
		if ( false === $salt ) {
			$salt = (string) get_option( 'btali_dd_pin_salt', '1' );
			wp_cache_set( 'salt', $salt, self::CACHE_GROUP );
		}
		return $salt;
	}

	/**
	 * Invalidate resolution cache.
	 */
	public static function flush_cache() {
		$salt = (string) microtime( true );
		update_option( 'btali_dd_pin_salt', $salt, false );
		wp_cache_set( 'salt', $salt, self::CACHE_GROUP );
	}

	/**
	 * The active dealer responsible for a PIN, or null.
	 * With territory priority enabled the lowest priority number wins; otherwise conflicts are prevented at write time.
	 *
	 * @param string $pincode PIN.
	 * @return object|null Dealer row.
	 */
	public static function resolve_dealer( $pincode ) {
		global $wpdb;
		if ( ! Btali_DD_Utils::is_valid_pincode( $pincode ) ) {
			return null;
		}
		$key    = 'r_' . $pincode . '_' . self::salt();
		$cached = wp_cache_get( $key, self::CACHE_GROUP );
		if ( false !== $cached ) {
			return $cached ? Btali_DD_Dealer_Manager::get( (int) $cached ) : null;
		}
		$pins    = Btali_DD_Database::table( 'dealer_pincodes' );
		$dealers = Btali_DD_Database::table( 'dealers' );
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$dealer_id = (int) $wpdb->get_var( $wpdb->prepare( "SELECT d.id FROM {$pins} p INNER JOIN {$dealers} d ON d.id = p.dealer_id WHERE p.pincode = %s AND p.is_active = 1 AND d.status = 'active' ORDER BY p.priority ASC, d.id ASC LIMIT 1", $pincode ) );
		wp_cache_set( $key, $dealer_id, self::CACHE_GROUP, 300 );
		return $dealer_id ? Btali_DD_Dealer_Manager::get( $dealer_id ) : null;
	}

	/**
	 * Does this dealer serve this PIN (assignment active)?
	 *
	 * @param int    $dealer_id Dealer.
	 * @param string $pincode   PIN.
	 * @return bool
	 */
	public static function dealer_serves( $dealer_id, $pincode ) {
		global $wpdb;
		$pins = Btali_DD_Database::table( 'dealer_pincodes' );
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		return (bool) $wpdb->get_var( $wpdb->prepare( "SELECT 1 FROM {$pins} WHERE dealer_id = %d AND pincode = %s AND is_active = 1", $dealer_id, $pincode ) );
	}

	/**
	 * PIN codes for a dealer.
	 *
	 * @param int  $dealer_id   Dealer.
	 * @param bool $active_only Only active assignments.
	 * @return array Rows.
	 */
	public static function for_dealer( $dealer_id, $active_only = false ) {
		global $wpdb;
		$pins = Btali_DD_Database::table( 'dealer_pincodes' );
		$sql  = "SELECT * FROM {$pins} WHERE dealer_id = %d" . ( $active_only ? ' AND is_active = 1' : '' ) . ' ORDER BY pincode ASC';
		return $wpdb->get_results( $wpdb->prepare( $sql, $dealer_id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
	}

	/**
	 * Other active dealers already serving a PIN.
	 *
	 * @param string $pincode   PIN.
	 * @param int    $except_id Dealer to exclude.
	 * @return array Rows with dealer_id, business_name, priority.
	 */
	public static function active_holders( $pincode, $except_id = 0 ) {
		global $wpdb;
		$pins    = Btali_DD_Database::table( 'dealer_pincodes' );
		$dealers = Btali_DD_Database::table( 'dealers' );
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		return $wpdb->get_results( $wpdb->prepare( "SELECT p.dealer_id, p.priority, d.business_name, d.dealer_code FROM {$pins} p INNER JOIN {$dealers} d ON d.id = p.dealer_id WHERE p.pincode = %s AND p.is_active = 1 AND d.status = 'active' AND p.dealer_id <> %d", $pincode, $except_id ) );
	}

	/**
	 * Would assigning $pincode at $priority to $dealer_id conflict with another active dealer?
	 *
	 * @param string $pincode   PIN.
	 * @param int    $dealer_id Dealer.
	 * @param int    $priority  Priority.
	 * @return string|null Conflict description.
	 */
	public static function conflict_for( $pincode, $dealer_id, $priority ) {
		$holders = self::active_holders( $pincode, $dealer_id );
		if ( ! $holders ) {
			return null;
		}
		$priority_mode = Btali_DD_Settings::bool( 'territory_priority' );
		foreach ( $holders as $h ) {
			if ( ! $priority_mode || (int) $h->priority === (int) $priority ) {
				return sprintf( '%s (%s)', $pincode, $h->business_name );
			}
		}
		return null;
	}

	/**
	 * Conflicts that would arise if this dealer became active.
	 *
	 * @param int $dealer_id Dealer.
	 * @return string[]
	 */
	public static function activation_conflicts( $dealer_id ) {
		$out = array();
		foreach ( self::for_dealer( $dealer_id, true ) as $row ) {
			$c = self::conflict_for( $row->pincode, $dealer_id, (int) $row->priority );
			if ( $c ) {
				$out[] = $c;
			}
		}
		return $out;
	}

	/**
	 * Assign PIN codes to a dealer. Conflicting PINs (served by another active dealer) are skipped, never silently shared.
	 *
	 * @param int      $dealer_id Dealer.
	 * @param string[] $pincodes  Valid PINs.
	 * @param int      $priority  Priority (lower wins; only meaningful with territory priority enabled).
	 * @return array{added: string[], skipped: string[], conflicts: string[]}
	 */
	public static function assign( $dealer_id, array $pincodes, $priority = 10 ) {
		global $wpdb;
		$dealer = Btali_DD_Dealer_Manager::get( $dealer_id, true );
		$result = array(
			'added'     => array(),
			'skipped'   => array(),
			'conflicts' => array(),
		);
		if ( ! $dealer ) {
			return $result;
		}
		$table          = Btali_DD_Database::table( 'dealer_pincodes' );
		$dealer_active  = 'active' === $dealer->status;
		$priority       = max( 1, min( 999, (int) $priority ) );
		foreach ( $pincodes as $pin ) {
			if ( ! Btali_DD_Utils::is_valid_pincode( $pin ) ) {
				$result['skipped'][] = $pin;
				continue;
			}
			// Conflicts matter whenever either side is (or may become) active; we check against active holders now,
			// and activation_conflicts() re-checks when an inactive dealer is activated later.
			if ( $dealer_active ) {
				$conflict = self::conflict_for( $pin, $dealer_id, $priority );
				if ( $conflict ) {
					$result['conflicts'][] = $conflict;
					continue;
				}
			}
			// Idempotent upsert on (dealer_id, pincode).
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$wpdb->query( $wpdb->prepare( "INSERT INTO {$table} (dealer_id, pincode, priority, is_active, created_at) VALUES (%d, %s, %d, 1, %s) ON DUPLICATE KEY UPDATE is_active = 1, priority = VALUES(priority)", $dealer_id, $pin, $priority, Btali_DD_Database::now() ) );
			$result['added'][] = $pin;
		}
		if ( $result['added'] ) {
			self::flush_cache();
			Btali_DD_Audit_Log::log( 'pincode.assigned', 'dealer', $dealer_id, array( 'pincodes' => $result['added'] ), $dealer_id );
		}
		return $result;
	}

	/**
	 * Remove PIN assignments from a dealer.
	 *
	 * @param int      $dealer_id Dealer.
	 * @param string[] $pincodes  PINs.
	 * @return int Rows removed.
	 */
	public static function unassign( $dealer_id, array $pincodes ) {
		global $wpdb;
		$table   = Btali_DD_Database::table( 'dealer_pincodes' );
		$removed = 0;
		foreach ( $pincodes as $pin ) {
			$removed += (int) $wpdb->delete(
				$table,
				array(
					'dealer_id' => (int) $dealer_id,
					'pincode'   => (string) $pin,
				)
			);
		}
		if ( $removed ) {
			self::flush_cache();
			Btali_DD_Audit_Log::log( 'pincode.unassigned', 'dealer', $dealer_id, array( 'pincodes' => array_values( $pincodes ) ), $dealer_id );
		}
		return $removed;
	}

	/**
	 * Replace a dealer's PIN list with exactly $pincodes (adds new, removes missing).
	 *
	 * @param int      $dealer_id Dealer.
	 * @param string[] $pincodes  PINs.
	 * @param int      $priority  Priority for new assignments.
	 * @return array Result from assign() plus 'removed'.
	 */
	public static function sync( $dealer_id, array $pincodes, $priority = 10 ) {
		$current = wp_list_pluck( self::for_dealer( $dealer_id ), 'pincode' );
		$remove  = array_diff( $current, $pincodes );
		$removed = $remove ? self::unassign( $dealer_id, $remove ) : 0;
		$result  = self::assign( $dealer_id, array_values( array_diff( $pincodes, $current ) ), $priority );
		// Also re-assert existing ones (priority updates) without logging duplicates.
		$result['removed'] = $removed;
		return $result;
	}

	/**
	 * Paged listing for admin.
	 *
	 * @param array $args dealer_id, search, page, per_page.
	 * @return array{rows: array, total: int}
	 */
	public static function query( array $args ) {
		global $wpdb;
		$pins    = Btali_DD_Database::table( 'dealer_pincodes' );
		$dealers = Btali_DD_Database::table( 'dealers' );
		$where   = array( '1=1' );
		$vals    = array();
		if ( ! empty( $args['dealer_id'] ) ) {
			$where[] = 'p.dealer_id = %d';
			$vals[]  = (int) $args['dealer_id'];
		}
		if ( ! empty( $args['search'] ) ) {
			$where[] = 'p.pincode LIKE %s';
			$vals[]  = $wpdb->esc_like( Btali_DD_Utils::normalize_pincode( $args['search'] ) ) . '%';
		}
		$w        = implode( ' AND ', $where );
		$per_page = max( 1, (int) ( $args['per_page'] ?? 50 ) );
		$page     = max( 1, (int) ( $args['page'] ?? 1 ) );
		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$count = "SELECT COUNT(*) FROM {$pins} p WHERE {$w}";
		$total = (int) $wpdb->get_var( $vals ? $wpdb->prepare( $count, $vals ) : $count );
		$sql   = "SELECT p.*, d.business_name, d.dealer_code, d.status AS dealer_status,
			(SELECT COUNT(*) FROM {$pins} p2 INNER JOIN {$dealers} d2 ON d2.id = p2.dealer_id WHERE p2.pincode = p.pincode AND p2.is_active = 1 AND d2.status = 'active') AS active_dealers
			FROM {$pins} p INNER JOIN {$dealers} d ON d.id = p.dealer_id WHERE {$w} ORDER BY p.pincode ASC, p.priority ASC LIMIT %d OFFSET %d";
		$rows  = $wpdb->get_results( $wpdb->prepare( $sql, array_merge( $vals, array( $per_page, ( $page - 1 ) * $per_page ) ) ) );
		// phpcs:enable
		return array(
			'rows'  => $rows,
			'total' => $total,
		);
	}

	/**
	 * Count distinct PINs covered by active dealers.
	 *
	 * @return int
	 */
	public static function covered_count() {
		global $wpdb;
		$pins    = Btali_DD_Database::table( 'dealer_pincodes' );
		$dealers = Btali_DD_Database::table( 'dealers' );
		return (int) $wpdb->get_var( "SELECT COUNT(DISTINCT p.pincode) FROM {$pins} p INNER JOIN {$dealers} d ON d.id = p.dealer_id WHERE p.is_active = 1 AND d.status = 'active'" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	}
}
