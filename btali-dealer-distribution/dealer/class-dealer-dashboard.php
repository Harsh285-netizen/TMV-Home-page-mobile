<?php
/**
 * Dealer portal router and renderer.
 *
 * @package BtaliDealerDistribution
 */

defined( 'ABSPATH' ) || exit;

/**
 * /dealer-dashboard/{tab}/ and /dealer-login/ — rendered as standalone pages (no theme), uncached.
 */
class Btali_DD_Dealer_Dashboard {

	const QV_PORTAL = 'btali_portal';
	const QV_TAB    = 'btali_tab';

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'init', array( __CLASS__, 'add_rewrite_rules' ) );
		add_filter( 'query_vars', array( __CLASS__, 'query_vars' ) );
		add_action( 'template_redirect', array( __CLASS__, 'route' ), 1 );
		add_action( 'admin_post_btali_dd_dealer_export', array( 'Btali_DD_Dealer_Orders', 'export' ) );
	}

	/**
	 * Tabs.
	 *
	 * @return array slug => [label, icon]
	 */
	public static function tabs() {
		return array(
			'overview'  => array( __( 'Overview', 'btali-dealer-distribution' ), 'grid' ),
			'orders'    => array( __( 'My Orders', 'btali-dealer-distribution' ), 'box' ),
			'inventory' => array( __( 'Inventory Management', 'btali-dealer-distribution' ), 'stack' ),
			'products'  => array( __( 'My Products', 'btali-dealer-distribution' ), 'tag' ),
			'pincodes'  => array( __( 'My PIN Codes', 'btali-dealer-distribution' ), 'pin' ),
			'invoices'  => array( __( 'GST Invoices', 'btali-dealer-distribution' ), 'file' ),
			'dispatch'  => array( __( 'Dispatch & Tracking', 'btali-dealer-distribution' ), 'truck' ),
			'payments'  => array( __( 'Payments & Settlements', 'btali-dealer-distribution' ), 'rupee' ),
			'reports'   => array( __( 'Reports', 'btali-dealer-distribution' ), 'chart' ),
			'profile'   => array( __( 'Dealer Profile', 'btali-dealer-distribution' ), 'user' ),
			'support'   => array( __( 'Support', 'btali-dealer-distribution' ), 'help' ),
		);
	}

	/**
	 * Rewrite rules.
	 */
	public static function add_rewrite_rules() {
		add_rewrite_rule( '^dealer-dashboard/?$', 'index.php?' . self::QV_PORTAL . '=dashboard', 'top' );
		add_rewrite_rule( '^dealer-dashboard/([a-z]+)/?$', 'index.php?' . self::QV_PORTAL . '=dashboard&' . self::QV_TAB . '=$matches[1]', 'top' );
		add_rewrite_rule( '^dealer-login/?$', 'index.php?' . self::QV_PORTAL . '=login', 'top' );
	}

	/**
	 * Register query vars.
	 *
	 * @param array $vars Vars.
	 * @return array
	 */
	public static function query_vars( $vars ) {
		$vars[] = self::QV_PORTAL;
		$vars[] = self::QV_TAB;
		return $vars;
	}

	/**
	 * Is this request for the dealer portal?
	 *
	 * @return bool
	 */
	public static function is_portal_request() {
		return (bool) get_query_var( self::QV_PORTAL );
	}

	/**
	 * Portal URL.
	 *
	 * @param string $tab  Tab.
	 * @param array  $args Query args.
	 * @return string
	 */
	public static function url( $tab = '', array $args = array() ) {
		$path = 'dealer-dashboard/' . ( $tab && 'overview' !== $tab ? $tab . '/' : '' );
		$url  = get_option( 'permalink_structure' ) ? home_url( '/' . $path ) : add_query_arg( array( self::QV_PORTAL => 'dashboard', self::QV_TAB => $tab ), home_url( '/' ) );
		return $args ? add_query_arg( $args, $url ) : $url;
	}

	/**
	 * Login URL.
	 *
	 * @return string
	 */
	public static function login_url() {
		return get_option( 'permalink_structure' ) ? home_url( '/dealer-login/' ) : add_query_arg( self::QV_PORTAL, 'login', home_url( '/' ) );
	}

	/**
	 * Route portal requests.
	 */
	public static function route() {
		$portal = get_query_var( self::QV_PORTAL );
		if ( ! $portal ) {
			return;
		}
		Btali_DD_Utils::no_cache( 'btali dealer portal' );
		header( 'X-Frame-Options: SAMEORIGIN' );
		header( 'Referrer-Policy: same-origin' );

		if ( 'login' === $portal ) {
			Btali_DD_Dealer_Auth::render_login();
			exit;
		}

		$dealer = Btali_DD_Permissions::current_dealer();
		if ( ! $dealer ) {
			if ( is_user_logged_in() && Btali_DD_Permissions::is_admin_user() ) {
				wp_safe_redirect( admin_url( 'admin.php?page=btali-dd' ) );
				exit;
			}
			wp_safe_redirect( add_query_arg( 'redirect_to', rawurlencode( self::url() ), self::login_url() ) );
			exit;
		}
		if ( in_array( $dealer->status, array( 'suspended', 'inactive' ), true ) ) {
			wp_logout();
			wp_safe_redirect( add_query_arg( 'btali_err', 'inactive', self::login_url() ) );
			exit;
		}

		$tab = sanitize_key( get_query_var( self::QV_TAB ) );
		if ( ! isset( self::tabs()[ $tab ] ) ) {
			$tab = 'overview';
		}

		if ( 'POST' === ( $_SERVER['REQUEST_METHOD'] ?? '' ) ) { // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
			self::handle_post( $dealer, $tab );
			exit;
		}

		$flash = get_transient( 'btali_dd_flash_' . get_current_user_id() );
		if ( $flash ) {
			delete_transient( 'btali_dd_flash_' . get_current_user_id() );
		}

		wp_register_style( 'btali-dd-dealer', BTALI_DD_URL . 'assets/css/dealer.css', array(), BTALI_DD_VERSION );
		wp_register_script( 'btali-dd-dealer', BTALI_DD_URL . 'assets/js/dealer.js', array(), BTALI_DD_VERSION, true );

		Btali_DD_Plugin::render(
			'dealer-dashboard.php',
			array(
				'dealer' => $dealer,
				'tab'    => $tab,
				'tabs'   => self::tabs(),
				'flash'  => $flash,
				'unread' => Btali_DD_Notifications::unread_count( (int) $dealer->id ),
			)
		);
		exit;
	}

	/**
	 * Store a one-time message and redirect (POST/Redirect/GET).
	 *
	 * @param string $type    success|error.
	 * @param string $message Message.
	 * @param string $url     Redirect target.
	 */
	public static function flash_redirect( $type, $message, $url ) {
		set_transient(
			'btali_dd_flash_' . get_current_user_id(),
			array(
				'type'    => $type,
				'message' => $message,
			),
			5 * MINUTE_IN_SECONDS
		);
		wp_safe_redirect( $url );
		exit;
	}

	/**
	 * Dispatch POST actions to the module that owns them.
	 *
	 * @param object $dealer Dealer.
	 * @param string $tab    Current tab.
	 */
	private static function handle_post( $dealer, $tab ) {
		$action = isset( $_POST['btali_action'] ) ? sanitize_key( wp_unslash( $_POST['btali_action'] ) ) : '';
		if ( ! $action || ! isset( $_POST['_btali_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['_btali_nonce'] ) ), 'btali_dealer_' . $action ) ) {
			self::flash_redirect( 'error', __( 'Your session expired. Please try again.', 'btali-dealer-distribution' ), self::url( $tab ) );
		}
		$back = wp_get_referer() ? wp_get_referer() : self::url( $tab );
		if ( in_array( $dealer->status, array( 'pending' ), true ) && ! in_array( $action, array( 'profile', 'support', 'mark_read' ), true ) ) {
			self::flash_redirect( 'error', __( 'Your dealer account is pending verification.', 'btali-dealer-distribution' ), $back );
		}
		$result = new WP_Error( 'unknown', __( 'Unknown action.', 'btali-dealer-distribution' ) );
		$ok     = __( 'Saved.', 'btali-dealer-distribution' );
		$input  = wp_unslash( $_POST ); // Each handler sanitises the fields it uses.

		switch ( $action ) {
			case 'order':
				list( $result, $ok ) = Btali_DD_Dealer_Orders::handle_action( $dealer, $input );
				break;
			case 'invoice':
				list( $result, $ok ) = Btali_DD_Dealer_Orders::handle_invoice( $dealer, $input, $_FILES['invoice_file'] ?? array() ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- validated in Btali_DD_Dealer_Invoice.
				break;
			case 'tracking':
				list( $result, $ok ) = Btali_DD_Dealer_Orders::handle_tracking( $dealer, $input );
				break;
			case 'stock':
			case 'stock_bulk':
			case 'add_product':
				list( $result, $ok ) = Btali_DD_Dealer_Inventory::handle( $dealer, $action, $input );
				break;
			case 'profile':
			case 'support':
			case 'mark_read':
				list( $result, $ok ) = Btali_DD_Dealer_Profile::handle( $dealer, $action, $input );
				break;
		}
		if ( is_wp_error( $result ) ) {
			self::flash_redirect( 'error', $result->get_error_message(), $back );
		}
		self::flash_redirect( 'success', $ok, $back );
	}

	/**
	 * Simple pagination links.
	 *
	 * @param int    $total    Total rows.
	 * @param int    $per_page Per page.
	 * @param int    $page     Current page.
	 * @param string $tab      Tab.
	 * @param array  $args     Persisted args.
	 */
	public static function pagination( $total, $per_page, $page, $tab, array $args = array() ) {
		$pages = (int) ceil( $total / max( 1, $per_page ) );
		if ( $pages <= 1 ) {
			return;
		}
		echo '<nav class="bd-pager" aria-label="' . esc_attr__( 'Pagination', 'btali-dealer-distribution' ) . '">';
		if ( $page > 1 ) {
			echo '<a class="bd-pager__link" href="' . esc_url( self::url( $tab, array_merge( $args, array( 'pg' => $page - 1 ) ) ) ) . '">&larr; ' . esc_html__( 'Previous', 'btali-dealer-distribution' ) . '</a>';
		}
		/* translators: 1: page, 2: pages */
		echo '<span class="bd-pager__info">' . esc_html( sprintf( __( 'Page %1$d of %2$d', 'btali-dealer-distribution' ), $page, $pages ) ) . '</span>';
		if ( $page < $pages ) {
			echo '<a class="bd-pager__link" href="' . esc_url( self::url( $tab, array_merge( $args, array( 'pg' => $page + 1 ) ) ) ) . '">' . esc_html__( 'Next', 'btali-dealer-distribution' ) . ' &rarr;</a>';
		}
		echo '</nav>';
	}

	/**
	 * Hidden fields for a portal form.
	 *
	 * @param string $action Action key.
	 */
	public static function form_fields( $action ) {
		echo '<input type="hidden" name="btali_action" value="' . esc_attr( $action ) . '">';
		echo '<input type="hidden" name="_btali_nonce" value="' . esc_attr( wp_create_nonce( 'btali_dealer_' . $action ) ) . '">';
	}

	/**
	 * Status pill HTML.
	 *
	 * @param string $status Status key.
	 * @param string $label  Label.
	 * @return string
	 */
	public static function pill( $status, $label ) {
		return '<span class="bd-pill bd-pill--' . esc_attr( $status ) . '">' . esc_html( $label ) . '</span>';
	}

	/**
	 * Inline SVG icon.
	 *
	 * @param string $name Icon name.
	 * @return string
	 */
	public static function icon( $name ) {
		$paths = array(
			'grid'  => 'M3 3h8v8H3zM13 3h8v8h-8zM3 13h8v8H3zM13 13h8v8h-8z',
			'box'   => 'M21 8l-9-5-9 5v8l9 5 9-5zM3.3 7.6L12 12l8.7-4.4M12 22V12',
			'stack' => 'M12 2l10 5-10 5L2 7zM2 12l10 5 10-5M2 17l10 5 10-5',
			'tag'   => 'M20.6 13.4l-7.2 7.2a2 2 0 0 1-2.8 0L2 12V2h10l8.6 8.6a2 2 0 0 1 0 2.8zM7 7h.01',
			'pin'   => 'M12 22s7-7.75 7-13a7 7 0 0 0-14 0c0 5.25 7 13 7 13zM12 11.5a2.5 2.5 0 1 0 0-5 2.5 2.5 0 0 0 0 5z',
			'file'  => 'M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8zM14 2v6h6M8 13h8M8 17h8',
			'truck' => 'M1 3h15v13H1zM16 8h4l3 3v5h-7zM5.5 21a2.5 2.5 0 1 0 0-5 2.5 2.5 0 0 0 0 5zM18.5 21a2.5 2.5 0 1 0 0-5 2.5 2.5 0 0 0 0 5z',
			'rupee' => 'M6 3h12M6 8h12M6 13l8.5 8M6 13h3a5 5 0 0 0 0-10',
			'chart' => 'M3 3v18h18M7 15l4-4 3 3 6-6',
			'user'  => 'M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2M12 11a4 4 0 1 0 0-8 4 4 0 0 0 0 8z',
			'help'  => 'M12 22a10 10 0 1 0 0-20 10 10 0 0 0 0 20zM9.1 9a3 3 0 0 1 5.8 1c0 2-3 3-3 3M12 17h.01',
			'bell'  => 'M18 8a6 6 0 0 0-12 0c0 7-3 9-3 9h18s-3-2-3-9M13.7 21a2 2 0 0 1-3.4 0',
			'out'   => 'M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4M16 17l5-5-5-5M21 12H9',
			'menu'  => 'M3 6h18M3 12h18M3 18h18',
		);
		$d = $paths[ $name ] ?? $paths['grid'];
		return '<svg class="bd-icon" viewBox="0 0 24 24" width="20" height="20" aria-hidden="true" focusable="false" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="' . esc_attr( $d ) . '"/></svg>';
	}
}
