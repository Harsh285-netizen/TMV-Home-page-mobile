<?php
/**
 * Plugin Name:       Btali Dealer Distribution Manager
 * Plugin URI:        https://btaliinternational.com
 * Description:       Dealer-based distribution and order management for Btali International: PIN-code territories, dealer-wise inventory, single-dealer carts, order allocation, dealer portal, GST invoices, dispatch tracking, reporting and a payment-provider layer ready for Razorpay Route.
 * Version:           1.0.0
 * Requires at least: 6.4
 * Requires PHP:      7.4
 * Requires Plugins:  woocommerce
 * WC requires at least: 8.2
 * WC tested up to:   11.3
 * Author:            Btali International
 * Text Domain:       btali-dealer-distribution
 * Domain Path:       /languages
 * License:           GPL-2.0-or-later
 *
 * @package BtaliDealerDistribution
 */

defined( 'ABSPATH' ) || exit;

define( 'BTALI_DD_VERSION', '1.0.0' );
define( 'BTALI_DD_DB_VERSION', '1.0.0' );
define( 'BTALI_DD_FILE', __FILE__ );
define( 'BTALI_DD_PATH', plugin_dir_path( __FILE__ ) );
define( 'BTALI_DD_URL', plugin_dir_url( __FILE__ ) );
define( 'BTALI_DD_BASENAME', plugin_basename( __FILE__ ) );

/**
 * Class autoloader: Btali_DD_Foo_Bar => class-foo-bar.php in one of the plugin's source folders.
 */
spl_autoload_register(
	static function ( $class ) {
		if ( 0 !== strpos( $class, 'Btali_DD_' ) ) {
			return;
		}
		$slug = strtolower( str_replace( '_', '-', substr( $class, 9 ) ) );
		$dirs = array( 'includes/', 'includes/payments/', 'admin/', 'dealer/', 'frontend/' );
		foreach ( $dirs as $dir ) {
			foreach ( array( 'class-', 'interface-' ) as $prefix ) {
				$file = BTALI_DD_PATH . $dir . $prefix . $slug . '.php';
				if ( is_readable( $file ) ) {
					require_once $file;
					return;
				}
			}
		}
	}
);

register_activation_hook( __FILE__, array( 'Btali_DD_Installer', 'activate' ) );
register_deactivation_hook( __FILE__, array( 'Btali_DD_Installer', 'deactivate' ) );

// Declare WooCommerce feature compatibility (HPOS + Cart/Checkout blocks).
add_action(
	'before_woocommerce_init',
	static function () {
		if ( class_exists( '\Automattic\WooCommerce\Utilities\FeaturesUtil' ) ) {
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', __FILE__, true );
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'cart_checkout_blocks', __FILE__, true );
		}
	}
);

add_action(
	'plugins_loaded',
	static function () {
		load_plugin_textdomain( 'btali-dealer-distribution', false, dirname( BTALI_DD_BASENAME ) . '/languages' );
		if ( ! class_exists( 'WooCommerce' ) ) {
			add_action(
				'admin_notices',
				static function () {
					echo '<div class="notice notice-error"><p>' . esc_html__( 'Btali Dealer Distribution Manager requires WooCommerce to be installed and active.', 'btali-dealer-distribution' ) . '</p></div>';
				}
			);
			return;
		}
		Btali_DD_Plugin::instance()->boot();
	},
	20
);

/**
 * Convenience accessor.
 *
 * @return Btali_DD_Plugin
 */
function btali_dd() {
	return Btali_DD_Plugin::instance();
}
