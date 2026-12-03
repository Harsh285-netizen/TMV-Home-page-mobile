<?php
/**
 * Main plugin orchestrator.
 *
 * @package BtaliDealerDistribution
 */

defined( 'ABSPATH' ) || exit;

/**
 * Wires every module together. Each module registers its own hooks.
 */
final class Btali_DD_Plugin {

	/**
	 * Singleton.
	 *
	 * @var Btali_DD_Plugin|null
	 */
	private static $instance = null;

	/**
	 * Whether boot() already ran.
	 *
	 * @var bool
	 */
	private $booted = false;

	/**
	 * Get instance.
	 *
	 * @return Btali_DD_Plugin
	 */
	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * Register all modules.
	 */
	public function boot() {
		if ( $this->booted ) {
			return;
		}
		$this->booted = true;

		// Keep the schema current after plugin updates (activation hook does not run on update).
		Btali_DD_Migration::maybe_migrate();

		Btali_DD_Permissions::init();
		Btali_DD_Customer_Session::init();
		Btali_DD_Stock_Reservation::init();
		Btali_DD_Cart_Validation::init();
		Btali_DD_Order_Allocation::init();
		Btali_DD_Order_Manager::init();
		Btali_DD_Dealer_Invoice::init();
		Btali_DD_Notifications::init();
		Btali_DD_Payment_Manager::init();
		Btali_DD_Webhook_Handler::init();
		Btali_DD_Rest_Api::init();
		Btali_DD_Scheduler::init();
		Btali_DD_Report_Manager::init();

		// Customer-facing.
		Btali_DD_Pincode_Popup::init();
		Btali_DD_Pincode_Header::init();
		Btali_DD_Product_Availability::init();
		Btali_DD_Cart_Integration::init();
		Btali_DD_Checkout_Integration::init();
		Btali_DD_Customer_Order_View::init();

		// Dealer portal.
		Btali_DD_Dealer_Auth::init();
		Btali_DD_Dealer_Dashboard::init();

		if ( is_admin() ) {
			Btali_DD_Admin_Menu::init();
			Btali_DD_Order_Admin::init();
		}

		if ( defined( 'WP_CLI' ) && WP_CLI ) {
			Btali_DD_Cli::register();
		}

		/**
		 * Fires after every Btali module has been registered. Extensions (e.g. WhatsApp channel) hook here.
		 */
		do_action( 'btali_dd_loaded' );
	}

	/**
	 * Path to a template, overridable from a child theme at btali-dealer-distribution/{name}.
	 *
	 * @param string $name Template file name.
	 * @return string
	 */
	public static function template_path( $name ) {
		$override = locate_template( 'btali-dealer-distribution/' . $name );
		return $override ? $override : BTALI_DD_PATH . 'templates/' . $name;
	}

	/**
	 * Render a template with variables.
	 *
	 * @param string $name Template file.
	 * @param array  $vars Variables made available to the template.
	 */
	public static function render( $name, array $vars = array() ) {
		$file = self::template_path( $name );
		if ( ! is_readable( $file ) ) {
			return;
		}
		// phpcs:ignore WordPress.PHP.DontExtract.extract_extract -- controlled template variables.
		extract( $vars, EXTR_SKIP );
		include $file;
	}
}
