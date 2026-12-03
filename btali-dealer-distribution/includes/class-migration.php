<?php
/**
 * Versioned database migrations.
 *
 * @package BtaliDealerDistribution
 */

defined( 'ABSPATH' ) || exit;

/**
 * Migration runner. Schema is applied with dbDelta (idempotent); data migrations are keyed by
 * version and recorded so they never run twice.
 */
class Btali_DD_Migration {

	const VERSION_OPTION = 'btali_dd_db_version';
	const DONE_OPTION    = 'btali_dd_migrations_done';
	const LOCK           = 'btali_dd_migration_lock';

	/**
	 * Run migrations only when the stored version differs from the code version.
	 */
	public static function maybe_migrate() {
		if ( get_option( self::VERSION_OPTION ) === BTALI_DD_DB_VERSION ) {
			return;
		}
		self::migrate();
	}

	/**
	 * Data migrations, keyed by an identifier. Add new entries at the end; never edit shipped ones.
	 *
	 * @return array<string,callable>
	 */
	private static function data_migrations() {
		return array(
			'1.0.0-settings-defaults' => static function () {
				$current = get_option( Btali_DD_Settings::OPTION, array() );
				update_option( Btali_DD_Settings::OPTION, wp_parse_args( is_array( $current ) ? $current : array(), Btali_DD_Settings::defaults() ) );
			},
		);
	}

	/**
	 * Apply schema + pending data migrations under a short lock.
	 */
	public static function migrate() {
		if ( get_transient( self::LOCK ) ) {
			return;
		}
		set_transient( self::LOCK, 1, 5 * MINUTE_IN_SECONDS );

		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		foreach ( Btali_DD_Database::schema() as $sql ) {
			dbDelta( $sql );
		}

		$done = get_option( self::DONE_OPTION, array() );
		$done = is_array( $done ) ? $done : array();
		foreach ( self::data_migrations() as $id => $callback ) {
			if ( in_array( $id, $done, true ) ) {
				continue;
			}
			call_user_func( $callback );
			$done[] = $id;
			update_option( self::DONE_OPTION, $done, false );
		}

		update_option( self::VERSION_OPTION, BTALI_DD_DB_VERSION );
		delete_transient( self::LOCK );
	}
}
