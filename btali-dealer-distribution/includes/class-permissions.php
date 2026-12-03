<?php
/**
 * Roles, capabilities and access guards.
 *
 * @package BtaliDealerDistribution
 */

defined( 'ABSPATH' ) || exit;

/**
 * Permissions.
 */
class Btali_DD_Permissions {

	const DEALER_ROLE = 'btali_dealer';
	const ADMIN_CAP   = 'btali_manage_distribution';
	const DEALER_CAP  = 'btali_dealer_portal';

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'admin_init', array( __CLASS__, 'block_wp_admin_for_dealers' ), 1 );
		add_filter( 'show_admin_bar', array( __CLASS__, 'hide_admin_bar_for_dealers' ) );
		add_filter( 'woocommerce_prevent_admin_access', array( __CLASS__, 'woo_prevent_admin_access' ) );
		add_filter( 'login_redirect', array( __CLASS__, 'login_redirect' ), 20, 3 );
	}

	/**
	 * Create the dealer role and grant admin capabilities. Idempotent.
	 */
	public static function add_roles() {
		remove_role( self::DEALER_ROLE );
		add_role(
			self::DEALER_ROLE,
			__( 'Btali Dealer', 'btali-dealer-distribution' ),
			array(
				'read'           => true,
				self::DEALER_CAP => true,
			)
		);
		foreach ( array( 'administrator', 'shop_manager' ) as $role_name ) {
			$role = get_role( $role_name );
			if ( $role ) {
				$role->add_cap( self::ADMIN_CAP );
			}
		}
	}

	/**
	 * Remove role and caps (uninstall).
	 */
	public static function remove_roles() {
		remove_role( self::DEALER_ROLE );
		foreach ( array( 'administrator', 'shop_manager' ) as $role_name ) {
			$role = get_role( $role_name );
			if ( $role ) {
				$role->remove_cap( self::ADMIN_CAP );
			}
		}
	}

	/**
	 * Can the current user administer the distribution network?
	 *
	 * @return bool
	 */
	public static function is_admin_user() {
		return current_user_can( self::ADMIN_CAP ) || current_user_can( 'manage_woocommerce' );
	}

	/**
	 * Is the user a dealer (and not also an administrator)?
	 *
	 * @param int $user_id User (defaults to current).
	 * @return bool
	 */
	public static function is_dealer_user( $user_id = 0 ) {
		$user = $user_id ? get_userdata( $user_id ) : wp_get_current_user();
		return $user && $user->exists() && $user->has_cap( self::DEALER_CAP );
	}

	/**
	 * Dealer record for the logged-in user, or null. Always resolved server-side from the session user —
	 * a dealer ID is never accepted from the request.
	 *
	 * @return object|null
	 */
	public static function current_dealer() {
		if ( ! is_user_logged_in() || ! self::is_dealer_user() ) {
			return null;
		}
		return Btali_DD_Dealer_Manager::get_by_user( get_current_user_id() );
	}

	/**
	 * Dealers never reach wp-admin (AJAX and admin-post are still allowed for their own handlers).
	 */
	public static function block_wp_admin_for_dealers() {
		if ( wp_doing_ajax() || ( defined( 'DOING_CRON' ) && DOING_CRON ) ) {
			return;
		}
		$script = isset( $_SERVER['SCRIPT_NAME'] ) ? basename( sanitize_text_field( wp_unslash( $_SERVER['SCRIPT_NAME'] ) ) ) : '';
		if ( 'admin-post.php' === $script ) {
			return;
		}
		if ( self::is_dealer_user() && ! current_user_can( 'edit_posts' ) && ! self::is_admin_user() ) {
			wp_safe_redirect( Btali_DD_Dealer_Dashboard::url() );
			exit;
		}
	}

	/**
	 * Hide the toolbar for dealer accounts.
	 *
	 * @param bool $show Show.
	 * @return bool
	 */
	public static function hide_admin_bar_for_dealers( $show ) {
		if ( self::is_dealer_user() && ! current_user_can( 'edit_posts' ) ) {
			return false;
		}
		return $show;
	}

	/**
	 * WooCommerce's own admin-access guard should also apply to dealers.
	 *
	 * @param bool $prevent Prevent.
	 * @return bool
	 */
	public static function woo_prevent_admin_access( $prevent ) {
		return self::is_dealer_user() && ! current_user_can( 'edit_posts' ) ? true : $prevent;
	}

	/**
	 * Dealers logging in through wp-login.php land on their dashboard.
	 *
	 * @param string           $redirect_to Target.
	 * @param string           $requested   Requested.
	 * @param WP_User|WP_Error $user        User.
	 * @return string
	 */
	public static function login_redirect( $redirect_to, $requested, $user ) {
		if ( $user instanceof WP_User && $user->has_cap( self::DEALER_CAP ) && ! $user->has_cap( 'edit_posts' ) ) {
			return Btali_DD_Dealer_Dashboard::url();
		}
		return $redirect_to;
	}
}
