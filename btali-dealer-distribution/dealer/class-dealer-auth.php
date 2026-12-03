<?php
/**
 * Dealer login.
 *
 * @package BtaliDealerDistribution
 */

defined( 'ABSPATH' ) || exit;

/**
 * Branded login at /dealer-login/ using WordPress authentication, with per-IP+username rate limiting.
 * Password reset uses the standard WordPress flow.
 */
class Btali_DD_Dealer_Auth {

	const MAX_ATTEMPTS = 5;
	const LOCK_MINUTES = 15;

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'admin_post_btali_dd_logout', array( __CLASS__, 'logout' ) );
	}

	/**
	 * Throttle key.
	 *
	 * @param string $username Username.
	 * @return string
	 */
	private static function key( $username ) {
		return 'btali_dd_login_' . md5( strtolower( $username ) . '|' . Btali_DD_Utils::client_ip() );
	}

	/**
	 * Render (and process) the login page.
	 */
	public static function render_login() {
		if ( is_user_logged_in() && Btali_DD_Permissions::current_dealer() ) {
			wp_safe_redirect( Btali_DD_Dealer_Dashboard::url() );
			exit;
		}
		$error    = '';
		$username = '';
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( isset( $_GET['btali_err'] ) && 'inactive' === $_GET['btali_err'] ) {
			$error = __( 'Your dealer account is not active. Please contact Btali International.', 'btali-dealer-distribution' );
		}
		if ( 'POST' === ( $_SERVER['REQUEST_METHOD'] ?? '' ) ) { // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
			$result = self::process();
			if ( is_wp_error( $result ) ) {
				$error    = $result->get_error_message();
				$username = isset( $_POST['log'] ) ? sanitize_user( wp_unslash( $_POST['log'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- nonce checked in process().
			} else {
				$redirect = isset( $_REQUEST['redirect_to'] ) ? wp_validate_redirect( esc_url_raw( wp_unslash( $_REQUEST['redirect_to'] ) ), Btali_DD_Dealer_Dashboard::url() ) : Btali_DD_Dealer_Dashboard::url(); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
				wp_safe_redirect( $redirect );
				exit;
			}
		}
		wp_register_style( 'btali-dd-dealer', BTALI_DD_URL . 'assets/css/dealer.css', array(), BTALI_DD_VERSION );
		Btali_DD_Plugin::render(
			'dealer-login.php',
			array(
				'error'    => $error,
				'username' => $username,
			)
		);
	}

	/**
	 * Authenticate a dealer.
	 *
	 * @return true|WP_Error
	 */
	private static function process() {
		if ( ! isset( $_POST['_btali_login_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['_btali_login_nonce'] ) ), 'btali_dd_dealer_login' ) ) {
			return new WP_Error( 'nonce', __( 'Your session expired. Please try again.', 'btali-dealer-distribution' ) );
		}
		$username = isset( $_POST['log'] ) ? sanitize_user( wp_unslash( $_POST['log'] ) ) : '';
		$password = isset( $_POST['pwd'] ) ? (string) wp_unslash( $_POST['pwd'] ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- passwords are not sanitised.
		$remember = ! empty( $_POST['rememberme'] );
		if ( '' === $username || '' === $password ) {
			return new WP_Error( 'empty', __( 'Enter your username/email and password.', 'btali-dealer-distribution' ) );
		}
		$key      = self::key( $username );
		$attempts = (int) get_transient( $key );
		if ( $attempts >= self::MAX_ATTEMPTS ) {
			/* translators: %d minutes */
			return new WP_Error( 'locked', sprintf( __( 'Too many failed attempts. Please try again in %d minutes or reset your password.', 'btali-dealer-distribution' ), self::LOCK_MINUTES ) );
		}
		$user = wp_authenticate( $username, $password ); // Fires wp_login_failed, so other security plugins also see failures.
		if ( is_wp_error( $user ) ) {
			set_transient( $key, $attempts + 1, self::LOCK_MINUTES * MINUTE_IN_SECONDS );
			return new WP_Error( 'auth', __( 'The username or password is incorrect.', 'btali-dealer-distribution' ) );
		}
		if ( ! $user->has_cap( Btali_DD_Permissions::DEALER_CAP ) ) {
			set_transient( $key, $attempts + 1, self::LOCK_MINUTES * MINUTE_IN_SECONDS );
			return new WP_Error( 'not_dealer', __( 'This account is not registered as a Btali dealer.', 'btali-dealer-distribution' ) );
		}
		$dealer = Btali_DD_Dealer_Manager::get_by_user( $user->ID );
		if ( ! $dealer || in_array( $dealer->status, array( 'suspended', 'inactive' ), true ) ) {
			return new WP_Error( 'inactive', __( 'Your dealer account is not active. Please contact Btali International.', 'btali-dealer-distribution' ) );
		}
		delete_transient( $key );
		wp_set_current_user( $user->ID );
		wp_set_auth_cookie( $user->ID, $remember, is_ssl() );
		do_action( 'wp_login', $user->user_login, $user ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- core hook.
		Btali_DD_Audit_Log::log( 'dealer.login', 'dealer', (int) $dealer->id, array(), (int) $dealer->id );
		return true;
	}

	/**
	 * Logout handler.
	 */
	public static function logout() {
		check_admin_referer( 'btali_dd_logout' );
		wp_logout();
		wp_safe_redirect( Btali_DD_Dealer_Dashboard::login_url() );
		exit;
	}

	/**
	 * Logout URL.
	 *
	 * @return string
	 */
	public static function logout_url() {
		return wp_nonce_url( admin_url( 'admin-post.php?action=btali_dd_logout' ), 'btali_dd_logout' );
	}
}
