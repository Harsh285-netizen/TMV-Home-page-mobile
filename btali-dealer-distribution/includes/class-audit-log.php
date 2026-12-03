<?php
/**
 * Audit log.
 *
 * @package BtaliDealerDistribution
 */

defined( 'ABSPATH' ) || exit;

/**
 * Append-only activity/audit trail.
 */
class Btali_DD_Audit_Log {

	/**
	 * Record an action.
	 *
	 * @param string $action      Machine action, e.g. 'order.accepted'.
	 * @param string $object_type Object type (order, dealer, inventory...).
	 * @param int    $object_id   Object ID.
	 * @param array  $details     Extra context (no secrets).
	 * @param int    $dealer_id   Related dealer.
	 */
	public static function log( $action, $object_type = '', $object_id = 0, array $details = array(), $dealer_id = 0 ) {
		global $wpdb;
		$user_id = get_current_user_id();
		if ( ! $user_id ) {
			$actor = 'system';
		} elseif ( Btali_DD_Permissions::is_admin_user() ) {
			$actor = 'admin';
		} elseif ( Btali_DD_Permissions::is_dealer_user() ) {
			$actor = 'dealer';
		} else {
			$actor = 'customer';
		}
		$wpdb->insert(
			Btali_DD_Database::table( 'dealer_activity' ),
			array(
				'user_id'     => $user_id,
				'actor_type'  => $actor,
				'dealer_id'   => (int) $dealer_id,
				'object_type' => substr( (string) $object_type, 0, 40 ),
				'object_id'   => (int) $object_id,
				'action'      => substr( (string) $action, 0, 60 ),
				'details'     => $details ? wp_json_encode( $details ) : null,
				'ip_address'  => Btali_DD_Utils::client_ip(),
				'created_at'  => Btali_DD_Database::now(),
			),
			array( '%d', '%s', '%d', '%s', '%d', '%s', '%s', '%s', '%s' )
		);
	}

	/**
	 * Query log entries.
	 *
	 * @param array $args Filters: dealer_id, action, object_type, object_id, search, date_from, date_to, per_page, page.
	 * @return array{rows: array, total: int}
	 */
	public static function query( array $args ) {
		global $wpdb;
		$table = Btali_DD_Database::table( 'dealer_activity' );
		$where = array( '1=1' );
		$vals  = array();
		if ( ! empty( $args['dealer_id'] ) ) {
			$where[] = 'dealer_id = %d';
			$vals[]  = (int) $args['dealer_id'];
		}
		if ( ! empty( $args['object_type'] ) ) {
			$where[] = 'object_type = %s';
			$vals[]  = $args['object_type'];
		}
		if ( ! empty( $args['object_id'] ) ) {
			$where[] = 'object_id = %d';
			$vals[]  = (int) $args['object_id'];
		}
		if ( ! empty( $args['search'] ) ) {
			$like    = '%' . $wpdb->esc_like( $args['search'] ) . '%';
			$where[] = '(action LIKE %s OR details LIKE %s)';
			$vals[]  = $like;
			$vals[]  = $like;
		}
		if ( ! empty( $args['date_from'] ) ) {
			$where[] = 'created_at >= %s';
			$vals[]  = get_gmt_from_date( $args['date_from'] . ' 00:00:00' );
		}
		if ( ! empty( $args['date_to'] ) ) {
			$where[] = 'created_at <= %s';
			$vals[]  = get_gmt_from_date( $args['date_to'] . ' 23:59:59' );
		}
		$per_page = max( 1, (int) ( $args['per_page'] ?? 50 ) );
		$page     = max( 1, (int) ( $args['page'] ?? 1 ) );
		$sql_w    = implode( ' AND ', $where );
		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table/where built from whitelisted fragments.
		$total = (int) $wpdb->get_var( $vals ? $wpdb->prepare( "SELECT COUNT(*) FROM {$table} WHERE {$sql_w}", $vals ) : "SELECT COUNT(*) FROM {$table} WHERE {$sql_w}" );
		$q     = "SELECT * FROM {$table} WHERE {$sql_w} ORDER BY id DESC LIMIT %d OFFSET %d";
		$rows  = $wpdb->get_results( $wpdb->prepare( $q, array_merge( $vals, array( $per_page, ( $page - 1 ) * $per_page ) ) ) );
		// phpcs:enable
		return array(
			'rows'  => $rows,
			'total' => $total,
		);
	}
}
