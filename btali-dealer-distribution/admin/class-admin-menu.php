<?php
/**
 * Admin menu and page router.
 *
 * @package BtaliDealerDistribution
 */

defined( 'ABSPATH' ) || exit;

/**
 * Registers the "Dealer Distribution" admin area.
 */
class Btali_DD_Admin_Menu {

	const SLUG = 'btali-dd';

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'register' ), 56 );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
		add_action( 'admin_post_btali_dd_admin', array( 'Btali_DD_Admin_Actions', 'dispatch' ) );
		add_action( 'admin_notices', array( __CLASS__, 'global_notices' ) );
		add_filter( 'plugin_action_links_' . BTALI_DD_BASENAME, array( __CLASS__, 'action_links' ) );
	}

	/**
	 * Page definitions: slug => [menu label, view file].
	 *
	 * @return array
	 */
	public static function pages() {
		return array(
			self::SLUG                   => array( __( 'Overview', 'btali-dealer-distribution' ), 'overview' ),
			'btali-dd-dealers'           => array( __( 'Dealers', 'btali-dealer-distribution' ), 'dealers' ),
			'btali-dd-pincodes'          => array( __( 'PIN Codes', 'btali-dealer-distribution' ), 'pincodes' ),
			'btali-dd-products'          => array( __( 'Products', 'btali-dealer-distribution' ), 'products' ),
			'btali-dd-inventory'         => array( __( 'Dealer Inventory', 'btali-dealer-distribution' ), 'inventory' ),
			'btali-dd-orders'            => array( __( 'Orders', 'btali-dealer-distribution' ), 'orders' ),
			'btali-dd-allocation'        => array( __( 'Order Allocation', 'btali-dealer-distribution' ), 'allocation' ),
			'btali-dd-invoices'          => array( __( 'GST Invoices', 'btali-dealer-distribution' ), 'invoices' ),
			'btali-dd-dispatch'          => array( __( 'Dispatch Monitoring', 'btali-dealer-distribution' ), 'dispatch' ),
			'btali-dd-payments'          => array( __( 'Payments', 'btali-dealer-distribution' ), 'payments' ),
			'btali-dd-settlements'       => array( __( 'Dealer Settlements', 'btali-dealer-distribution' ), 'settlements' ),
			'btali-dd-reports'           => array( __( 'Reports', 'btali-dealer-distribution' ), 'reports' ),
			'btali-dd-notifications'     => array( __( 'Notifications', 'btali-dealer-distribution' ), 'notifications' ),
			'btali-dd-support'           => array( __( 'Support Requests', 'btali-dealer-distribution' ), 'support' ),
			'btali-dd-settings'          => array( __( 'Settings', 'btali-dealer-distribution' ), 'settings' ),
			'btali-dd-audit'             => array( __( 'Audit Logs', 'btali-dealer-distribution' ), 'audit' ),
		);
	}

	/**
	 * Register menu pages.
	 */
	public static function register() {
		$cap   = Btali_DD_Permissions::ADMIN_CAP;
		$count = self::attention_count();
		$badge = $count ? ' <span class="awaiting-mod"><span class="pending-count">' . (int) $count . '</span></span>' : '';
		add_menu_page(
			__( 'Dealer Distribution', 'btali-dealer-distribution' ),
			__( 'Dealer Distribution', 'btali-dealer-distribution' ) . $badge,
			$cap,
			self::SLUG,
			array( __CLASS__, 'render' ),
			'dashicons-networking',
			56
		);
		foreach ( self::pages() as $slug => $info ) {
			add_submenu_page( self::SLUG, $info[0] . ' – ' . __( 'Dealer Distribution', 'btali-dealer-distribution' ), $info[0], $cap, $slug, array( __CLASS__, 'render' ) );
		}
	}

	/**
	 * Orders needing admin attention.
	 *
	 * @return int
	 */
	public static function attention_count() {
		$cached = wp_cache_get( 'attention', 'btali_dd' );
		if ( false !== $cached ) {
			return (int) $cached;
		}
		$c = Btali_DD_Order_Manager::status_counts();
		$n = (int) $c['stock_issue'] + (int) $c['admin_intervention'];
		wp_cache_set( 'attention', $n, 'btali_dd', 60 );
		return $n;
	}

	/**
	 * Whether the current screen is ours.
	 *
	 * @return string Page slug or ''.
	 */
	public static function current_page() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$page = isset( $_GET['page'] ) ? sanitize_key( $_GET['page'] ) : '';
		return isset( self::pages()[ $page ] ) ? $page : '';
	}

	/**
	 * Enqueue admin assets on our pages (and the order screen meta box).
	 *
	 * @param string $hook Hook suffix.
	 */
	public static function assets( $hook ) {
		$ours = self::current_page();
		if ( ! $ours && false === strpos( (string) $hook, 'wc-orders' ) && 'post.php' !== $hook ) {
			return;
		}
		wp_enqueue_style( 'btali-dd-admin', BTALI_DD_URL . 'assets/css/admin.css', array(), BTALI_DD_VERSION );
		wp_enqueue_script( 'btali-dd-admin', BTALI_DD_URL . 'assets/js/admin.js', array(), BTALI_DD_VERSION, true );
		wp_localize_script(
			'btali-dd-admin',
			'btaliDDAdmin',
			array(
				'confirm' => __( 'Are you sure?', 'btali-dealer-distribution' ),
			)
		);
	}

	/**
	 * Render a page.
	 */
	public static function render() {
		if ( ! Btali_DD_Permissions::is_admin_user() ) {
			wp_die( esc_html__( 'You do not have permission to access this page.', 'btali-dealer-distribution' ) );
		}
		$page  = self::current_page() ? self::current_page() : self::SLUG;
		$pages = self::pages();
		$view  = BTALI_DD_PATH . 'admin/views/' . $pages[ $page ][1] . '.php';
		echo '<div class="wrap btali-dd-admin">';
		echo '<h1 class="wp-heading-inline">' . esc_html( $pages[ $page ][0] ) . '</h1>';
		if ( Btali_DD_Settings::bool( 'test_mode' ) ) {
			echo ' <span class="btali-badge btali-badge--test">' . esc_html__( 'TEST MODE', 'btali-dealer-distribution' ) . '</span>';
		}
		echo '<hr class="wp-header-end">';
		Btali_DD_Admin_UI::print_notice();
		if ( is_readable( $view ) ) {
			include $view;
		}
		echo '</div>';
	}

	/**
	 * Site-wide notices for administrators.
	 */
	public static function global_notices() {
		if ( ! Btali_DD_Permissions::is_admin_user() ) {
			return;
		}
		if ( ! get_option( 'permalink_structure' ) && self::current_page() ) {
			echo '<div class="notice notice-warning"><p>' . esc_html__( 'Dealer Distribution: pretty permalinks are off, so the dealer portal uses query-string URLs. Enable a permalink structure for /dealer-dashboard/ and /dealer-login/.', 'btali-dealer-distribution' ) . '</p></div>';
		}
		if ( ! Btali_DD_Dealer_Invoice::ensure_private_dir() && self::current_page() ) {
			echo '<div class="notice notice-error"><p>' . esc_html__( 'Dealer Distribution: the private invoice directory is not writable. Dealers cannot upload invoices.', 'btali-dealer-distribution' ) . '</p></div>';
		} elseif ( self::current_page() && 'exposed' === Btali_DD_Dealer_Invoice::public_access_status() ) {
			echo '<div class="notice notice-error"><p>' . esc_html__( 'Dealer Distribution: files in the private invoice directory can be opened directly over HTTP (your web server ignores the .htaccess deny rule). Add a deny rule for /wp-content/uploads/btali-private/ to the server configuration, or define BTALI_DD_PRIVATE_DIR in wp-config.php pointing to a folder outside the web root. Invoice file names are random, but do not rely on that alone.', 'btali-dealer-distribution' ) . '</p></div>';
		}
	}

	/**
	 * Plugin row links.
	 *
	 * @param array $links Links.
	 * @return array
	 */
	public static function action_links( $links ) {
		array_unshift( $links, '<a href="' . esc_url( admin_url( 'admin.php?page=btali-dd-settings' ) ) . '">' . esc_html__( 'Settings', 'btali-dealer-distribution' ) . '</a>' );
		return $links;
	}
}
