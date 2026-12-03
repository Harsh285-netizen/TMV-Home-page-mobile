<?php
/**
 * Activation / deactivation.
 *
 * @package BtaliDealerDistribution
 */

defined( 'ABSPATH' ) || exit;

/**
 * Installer.
 */
class Btali_DD_Installer {

	/**
	 * Activation: schema, roles, private storage, rewrite rules. Safe to run repeatedly.
	 */
	public static function activate() {
		Btali_DD_Migration::migrate();
		Btali_DD_Permissions::add_roles();
		Btali_DD_Dealer_Invoice::ensure_private_dir();
		Btali_DD_Dealer_Dashboard::add_rewrite_rules();
		if ( false === get_option( Btali_DD_Settings::OPTION, false ) ) {
			add_option( Btali_DD_Settings::OPTION, Btali_DD_Settings::defaults() );
		}
		flush_rewrite_rules();
		update_option( 'btali_dd_activated_at', time() );
	}

	/**
	 * Deactivation: unschedule jobs, flush rewrites. Data and roles are kept.
	 */
	public static function deactivate() {
		if ( function_exists( 'as_unschedule_all_actions' ) ) {
			foreach ( Btali_DD_Scheduler::recurring_hooks() as $hook ) {
				as_unschedule_all_actions( $hook, array(), Btali_DD_Scheduler::GROUP );
			}
		}
		flush_rewrite_rules();
	}
}
