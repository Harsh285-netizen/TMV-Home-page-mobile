<?php
/**
 * Removes the plugin's tables, options and roles when it is deleted from
 * Plugins → Delete. Uploaded images stay in the Media Library.
 */
if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}
global $wpdb;
foreach ( array( 'msp_docs', 'msp_seq', 'msp_activity' ) as $t ) {
	$wpdb->query( 'DROP TABLE IF EXISTS ' . $wpdb->prefix . $t ); // phpcs:ignore
}
delete_option( 'msp_options' );
delete_option( 'msp_db_version' );
delete_option( 'msp_delivery_log' );
remove_role( 'msp_client' );
remove_role( 'msp_team' );
foreach ( array( 'administrator', 'editor' ) as $r ) {
	$role = get_role( $r );
	if ( $role ) {
		$role->remove_cap( 'msp_team' );
	}
}
delete_metadata( 'user', 0, 'msp_client_ids', '', true );
