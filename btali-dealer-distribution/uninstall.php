<?php
/**
 * Uninstall: removes data only when "Delete all plugin data on uninstall" is enabled.
 *
 * @package BtaliDealerDistribution
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

$btali_dd_settings = get_option( 'btali_dd_settings', array() );

// Roles and caps are always removed (they grant nothing without the plugin).
remove_role( 'btali_dealer' );
foreach ( array( 'administrator', 'shop_manager' ) as $btali_dd_role ) {
	$btali_dd_r = get_role( $btali_dd_role );
	if ( $btali_dd_r ) {
		$btali_dd_r->remove_cap( 'btali_manage_distribution' );
	}
}

if ( function_exists( 'as_unschedule_all_actions' ) ) {
	foreach ( array( 'btali_dd_cleanup_reservations', 'btali_dd_purge_sessions', 'btali_dd_sla_reminders', 'btali_dd_send_notification', 'btali_dd_create_transfers' ) as $btali_dd_hook ) {
		as_unschedule_all_actions( $btali_dd_hook );
	}
}

if ( empty( $btali_dd_settings['delete_data_on_uninstall'] ) ) {
	return;
}

global $wpdb;
$btali_dd_tables = array( 'dealers', 'dealer_pincodes', 'dealer_inventory', 'inventory_log', 'stock_reservations', 'customer_sessions', 'order_allocations', 'order_allocation_items', 'dealer_invoices', 'dispatch_details', 'route_transfers', 'payment_transactions', 'dealer_activity', 'notifications', 'support_tickets' );
foreach ( $btali_dd_tables as $btali_dd_t ) {
	$wpdb->query( 'DROP TABLE IF EXISTS `' . esc_sql( $wpdb->prefix . 'btali_' . $btali_dd_t ) . '`' ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.DirectDatabaseQuery.SchemaChange
}
foreach ( array( 'btali_dd_settings', 'btali_dd_db_version', 'btali_dd_migrations_done', 'btali_dd_pin_salt' ) as $btali_dd_opt ) {
	delete_option( $btali_dd_opt );
}
$wpdb->query( "DELETE FROM {$wpdb->usermeta} WHERE meta_key = '_btali_dd_pincode'" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery

// Private invoice files.
$btali_dd_dir = defined( 'BTALI_DD_PRIVATE_DIR' ) ? BTALI_DD_PRIVATE_DIR : trailingslashit( wp_upload_dir( null, false )['basedir'] ) . 'btali-private';
if ( is_dir( $btali_dd_dir ) && false !== strpos( wp_normalize_path( $btali_dd_dir ), 'btali' ) ) {
	$btali_dd_it = new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $btali_dd_dir, FilesystemIterator::SKIP_DOTS ), RecursiveIteratorIterator::CHILD_FIRST );
	foreach ( $btali_dd_it as $btali_dd_f ) {
		$btali_dd_f->isDir() ? rmdir( $btali_dd_f->getPathname() ) : wp_delete_file( $btali_dd_f->getPathname() ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_rmdir
	}
	rmdir( $btali_dd_dir ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_rmdir
}
