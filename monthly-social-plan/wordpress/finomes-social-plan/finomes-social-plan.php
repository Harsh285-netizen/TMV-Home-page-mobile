<?php
/**
 * Plugin Name:       Finomes Social Plan
 * Description:       Monthly Instagram content plans for agency clients: plan, design, approve and export posts on one live page. Team and client logins, email and WhatsApp updates.
 * Version:           1.0.0
 * Requires at least: 6.2
 * Requires PHP:      7.4
 * Author:            Finomes
 * License:           GPL-2.0-or-later
 * Text Domain:       finomes-social-plan
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'MSP_VERSION', '1.0.0' );
define( 'MSP_DB_VERSION', '1' );
define( 'MSP_FILE', __FILE__ );
define( 'MSP_DIR', plugin_dir_path( __FILE__ ) );
define( 'MSP_URL', plugin_dir_url( __FILE__ ) );

require_once MSP_DIR . 'includes/class-msp-options.php';
require_once MSP_DIR . 'includes/class-msp-roles.php';
require_once MSP_DIR . 'includes/class-msp-store.php';
require_once MSP_DIR . 'includes/class-msp-events.php';
require_once MSP_DIR . 'includes/class-msp-notify.php';
require_once MSP_DIR . 'includes/class-msp-rest.php';
require_once MSP_DIR . 'includes/class-msp-app.php';
require_once MSP_DIR . 'includes/class-msp-admin.php';

register_activation_hook( __FILE__, array( 'MSP_Plugin', 'activate' ) );
register_deactivation_hook( __FILE__, array( 'MSP_Plugin', 'deactivate' ) );

final class MSP_Plugin {

	public static function activate() {
		MSP_Store::install();
		MSP_Roles::install();
		MSP_App::add_rewrite();
		flush_rewrite_rules();
		if ( ! wp_next_scheduled( 'msp_daily_cleanup' ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', 'msp_daily_cleanup' );
		}
	}

	public static function deactivate() {
		wp_clear_scheduled_hook( 'msp_daily_cleanup' );
		wp_clear_scheduled_hook( MSP_Notify::CRON_HOOK );
		flush_rewrite_rules();
	}

	public static function boot() {
		if ( get_option( 'msp_db_version' ) !== MSP_DB_VERSION ) {
			MSP_Store::install();
			MSP_Roles::install();
		}
		MSP_Roles::hooks();
		MSP_Notify::hooks();
		MSP_Rest::hooks();
		MSP_App::hooks();
		if ( is_admin() ) {
			MSP_Admin::hooks();
		}
		add_action( 'msp_daily_cleanup', array( 'MSP_Store', 'cleanup' ) );
	}
}
add_action( 'plugins_loaded', array( 'MSP_Plugin', 'boot' ) );
