<?php
/**
 * Server-side PIN-code session.
 *
 * @package BtaliDealerDistribution
 */

defined( 'ABSPATH' ) || exit;

/**
 * Stores the customer's verified PIN and assigned dealer on the server. The browser only holds an opaque random
 * token (HttpOnly cookie); the database stores its SHA-256 hash. Dealer assignment is always re-derived from the
 * PIN on the server, so tampering with cookies or requests cannot select a different dealer.
 */
class Btali_DD_Customer_Session {

	const COOKIE         = 'btali_dd_pin';
	const DISPLAY_COOKIE = 'btali_dd_pin_display';
	const USER_META      = '_btali_dd_pincode';

	/**
	 * Request cache.
	 *
	 * @var array|null|false False = not loaded yet.
	 */
	private static $current = false;

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'wp_login', array( __CLASS__, 'on_login' ), 10, 2 );
	}

	/**
	 * Current state.
	 *
	 * @return array{pincode: string, dealer_id: int, serviceable: bool, verified: bool, session_key: string, expires_at: string}|null
	 */
	public static function current() {
		if ( false !== self::$current ) {
			return self::$current;
		}
		self::$current = null;
		$row           = self::load_row();

		if ( ! $row && is_user_logged_in() ) {
			// Returning customer on a new device: restore their last verified PIN.
			$saved = get_user_meta( get_current_user_id(), self::USER_META, true );
			if ( $saved && Btali_DD_Utils::is_valid_pincode( $saved ) && ! headers_sent() ) {
				$state = self::set_pincode( $saved );
				return is_wp_error( $state ) ? null : $state;
			}
		}
		if ( ! $row ) {
			return null;
		}
		self::$current = self::revalidate( $row );
		return self::$current;
	}

	/**
	 * Verified, serviceable dealer ID for the current visitor (0 if none).
	 *
	 * @return int
	 */
	public static function dealer_id() {
		$s = self::current();
		return ( $s && $s['serviceable'] ) ? (int) $s['dealer_id'] : 0;
	}

	/**
	 * Verified PIN (may be non-serviceable).
	 *
	 * @return string
	 */
	public static function pincode() {
		$s = self::current();
		return $s ? $s['pincode'] : '';
	}

	/**
	 * Stable session key used to own stock reservations.
	 *
	 * @return string
	 */
	public static function session_key() {
		$s = self::current();
		return $s ? $s['session_key'] : '';
	}

	/**
	 * Verify a PIN and store the result server-side.
	 *
	 * @param string $raw_pin Raw input.
	 * @return array|WP_Error State (see current()).
	 */
	public static function set_pincode( $raw_pin ) {
		global $wpdb;
		$pin = Btali_DD_Utils::normalize_pincode( $raw_pin );
		if ( ! Btali_DD_Utils::is_valid_pincode( $pin ) ) {
			return new WP_Error( 'invalid_pincode', __( 'Please enter a valid 6-digit PIN code.', 'btali-dealer-distribution' ) );
		}
		$dealer    = Btali_DD_Pincode_Manager::resolve_dealer( $pin );
		$dealer_id = $dealer ? (int) $dealer->id : 0;
		$days      = max( 1, Btali_DD_Settings::int( 'pin_cookie_days' ) );
		$now       = Btali_DD_Database::now();
		$expires   = gmdate( 'Y-m-d H:i:s', time() + $days * DAY_IN_SECONDS );
		$table     = Btali_DD_Database::table( 'customer_sessions' );
		$row       = self::load_row();

		$data = array(
			'pincode'    => $pin,
			'dealer_id'  => $dealer_id,
			'verified'   => 1,
			'user_id'    => get_current_user_id(),
			'updated_at' => $now,
			'expires_at' => $expires,
		);
		if ( $row ) {
			$wpdb->update( $table, $data, array( 'id' => (int) $row->id ) );
			$token_hash = $row->token_hash;
			$token      = null; // Cookie value unchanged; refresh its expiry below.
		} else {
			$token      = bin2hex( random_bytes( 32 ) );
			$token_hash = hash( 'sha256', $token );
			$wpdb->insert(
				$table,
				array_merge(
					$data,
					array(
						'token_hash' => $token_hash,
						'ip_hash'    => hash( 'sha256', Btali_DD_Utils::client_ip() . wp_salt( 'auth' ) ),
						'created_at' => $now,
					)
				)
			);
		}
		$cookie_token = $token ? $token : self::cookie_token();
		self::set_cookies( $cookie_token, $pin, $days );

		if ( is_user_logged_in() ) {
			update_user_meta( get_current_user_id(), self::USER_META, $pin );
		}

		self::$current = array(
			'pincode'     => $pin,
			'dealer_id'   => $dealer_id,
			'serviceable' => $dealer_id > 0,
			'verified'    => true,
			'session_key' => substr( $token_hash, 0, 40 ),
			'expires_at'  => $expires,
		);
		return self::$current;
	}

	/**
	 * Forget the PIN for this browser.
	 */
	public static function clear() {
		global $wpdb;
		$row = self::load_row();
		if ( $row ) {
			$wpdb->delete( Btali_DD_Database::table( 'customer_sessions' ), array( 'id' => (int) $row->id ) );
		}
		self::set_cookies( '', '', -1 );
		if ( is_user_logged_in() ) {
			delete_user_meta( get_current_user_id(), self::USER_META );
		}
		self::$current = null;
	}

	/**
	 * Purge expired sessions (scheduled).
	 *
	 * @return int Rows deleted.
	 */
	public static function purge_expired() {
		global $wpdb;
		$table = Btali_DD_Database::table( 'customer_sessions' );
		return (int) $wpdb->query( $wpdb->prepare( "DELETE FROM {$table} WHERE expires_at < %s LIMIT 5000", Btali_DD_Database::now() ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	}

	/**
	 * Attach session to user on login.
	 *
	 * @param string  $login Login.
	 * @param WP_User $user  User.
	 */
	public static function on_login( $login, $user ) {
		global $wpdb;
		$row = self::load_row();
		if ( $row && $user instanceof WP_User ) {
			$wpdb->update( Btali_DD_Database::table( 'customer_sessions' ), array( 'user_id' => $user->ID ), array( 'id' => (int) $row->id ) );
			update_user_meta( $user->ID, self::USER_META, $row->pincode );
		}
	}

	/**
	 * Reset request cache (tests / after mutation).
	 */
	public static function reset_cache() {
		self::$current = false;
	}

	/**
	 * Re-derive the dealer from the PIN so deactivated dealers or re-assigned territories take effect immediately.
	 *
	 * @param object $row Session row.
	 * @return array
	 */
	private static function revalidate( $row ) {
		global $wpdb;
		$dealer    = Btali_DD_Pincode_Manager::resolve_dealer( $row->pincode );
		$dealer_id = $dealer ? (int) $dealer->id : 0;
		if ( $dealer_id !== (int) $row->dealer_id ) {
			$wpdb->update(
				Btali_DD_Database::table( 'customer_sessions' ),
				array(
					'dealer_id'  => $dealer_id,
					'updated_at' => Btali_DD_Database::now(),
				),
				array( 'id' => (int) $row->id )
			);
		}
		return array(
			'pincode'     => $row->pincode,
			'dealer_id'   => $dealer_id,
			'serviceable' => $dealer_id > 0 && (bool) $row->verified,
			'verified'    => (bool) $row->verified,
			'session_key' => substr( $row->token_hash, 0, 40 ),
			'expires_at'  => $row->expires_at,
		);
	}

	/**
	 * Raw cookie token if well-formed.
	 *
	 * @return string
	 */
	private static function cookie_token() {
		$token = isset( $_COOKIE[ self::COOKIE ] ) ? sanitize_text_field( wp_unslash( $_COOKIE[ self::COOKIE ] ) ) : '';
		return preg_match( '/^[a-f0-9]{64}$/', $token ) ? $token : '';
	}

	/**
	 * Load the unexpired session row for the cookie.
	 *
	 * @return object|null
	 */
	private static function load_row() {
		global $wpdb;
		$token = self::cookie_token();
		if ( '' === $token ) {
			return null;
		}
		$table = Btali_DD_Database::table( 'customer_sessions' );
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE token_hash = %s AND expires_at > %s", hash( 'sha256', $token ), Btali_DD_Database::now() ) );
		return $row ? $row : null;
	}

	/**
	 * Write cookies (and mirror into $_COOKIE for the rest of this request).
	 *
	 * @param string $token Token ('' to delete).
	 * @param string $pin   PIN for display cookie.
	 * @param int    $days  Lifetime in days (negative deletes).
	 */
	private static function set_cookies( $token, $pin, $days ) {
		$expire = $days > 0 ? time() + $days * DAY_IN_SECONDS : time() - YEAR_IN_SECONDS;
		$secure = is_ssl();
		$path   = COOKIEPATH ? COOKIEPATH : '/';
		if ( ! headers_sent() ) {
			setcookie(
				self::COOKIE,
				$token,
				array(
					'expires'  => $expire,
					'path'     => $path,
					'domain'   => COOKIE_DOMAIN,
					'secure'   => $secure,
					'httponly' => true,
					'samesite' => 'Lax',
				)
			);
			// Display-only hint so cached pages can render the header PIN instantly. Never trusted by the server.
			setcookie(
				self::DISPLAY_COOKIE,
				$pin,
				array(
					'expires'  => $expire,
					'path'     => $path,
					'domain'   => COOKIE_DOMAIN,
					'secure'   => $secure,
					'httponly' => false,
					'samesite' => 'Lax',
				)
			);
		}
		if ( $days > 0 ) {
			$_COOKIE[ self::COOKIE ]         = $token;
			$_COOKIE[ self::DISPLAY_COOKIE ] = $pin;
		} else {
			unset( $_COOKIE[ self::COOKIE ], $_COOKIE[ self::DISPLAY_COOKIE ] );
		}
	}
}
