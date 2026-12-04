<?php
/**
 * Serves the planning page at /{slug}/ (default /plan/), or as the site's
 * front page when that option is on (e.g. a site at plan.finomes.com).
 * Visitors who are not logged in go to a Finomes-branded login.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class MSP_App {

	public static function hooks() {
		add_action( 'init', array( __CLASS__, 'add_rewrite' ) );
		add_filter( 'query_vars', array( __CLASS__, 'query_vars' ) );
		add_action( 'template_redirect', array( __CLASS__, 'maybe_serve' ), 0 );
		add_action( 'login_enqueue_scripts', array( __CLASS__, 'login_style' ) );
		add_filter( 'login_headerurl', array( __CLASS__, 'login_logo_url' ) );
		add_filter( 'login_headertext', array( __CLASS__, 'login_logo_text' ) );
	}

	public static function slug() {
		return trim( sanitize_title( (string) MSP_Options::get( 'app_slug' ) ), '/' );
	}

	public static function url() {
		if ( MSP_Options::get( 'app_on_front' ) ) {
			return home_url( '/' );
		}
		if ( ! get_option( 'permalink_structure' ) ) {
			return add_query_arg( 'msp_app', '1', home_url( '/' ) );
		}
		return home_url( '/' . ( self::slug() ? self::slug() : 'plan' ) . '/' );
	}

	public static function add_rewrite() {
		$slug = self::slug() ? self::slug() : 'plan';
		add_rewrite_rule( '^' . preg_quote( $slug, '/' ) . '/?$', 'index.php?msp_app=1', 'top' );
	}

	public static function query_vars( $vars ) {
		$vars[] = 'msp_app';
		return $vars;
	}

	public static function maybe_serve() {
		$is_app = get_query_var( 'msp_app' ) || ( MSP_Options::get( 'app_on_front' ) && ( is_front_page() || is_home() ) );
		if ( ! $is_app ) {
			return;
		}
		nocache_headers();
		header( 'X-Frame-Options: SAMEORIGIN' );
		header( 'Referrer-Policy: same-origin' );
		if ( ! is_user_logged_in() ) {
			wp_safe_redirect( wp_login_url( self::url() ) );
			exit;
		}
		if ( ! MSP_Roles::has_access() ) {
			self::no_access();
			exit;
		}
		echo self::html(); // phpcs:ignore WordPress.Security.EscapeOutput -- built from the plugin's own files, values escaped below
		exit;
	}

	/** The page: app/index.html with the WordPress connection added. */
	public static function html() {
		$file = MSP_DIR . 'app/index.html';
		$html = file_exists( $file ) ? file_get_contents( $file ) : ''; // phpcs:ignore
		if ( '' === $html ) {
			return 'The app files are missing from the plugin. Re-install it from the Finomes Social Plan zip.';
		}
		$base = MSP_URL . 'app/';
		$v    = rawurlencode( MSP_VERSION );
		$me   = MSP_Rest::me();
		$cfg  = array(
			'rest'      => esc_url_raw( rest_url( MSP_Rest::NS ) ),
			'nonce'     => wp_create_nonce( 'wp_rest' ),
			'ajax'      => admin_url( 'admin-ajax.php' ),
			'appUrl'    => self::url(),
			'assetBase' => $base,
			'logoutUrl' => wp_logout_url( self::url() ),
			'profileUrl'=> MSP_Roles::is_team() ? admin_url( 'profile.php' ) : '',
			'adminUrl'  => MSP_Roles::is_team() ? admin_url( 'admin.php?page=msp' ) : '',
			'agency'    => (string) MSP_Options::get( 'agency_name' ),
			'maxUploadMb' => (int) MSP_Options::get( 'max_upload_mb' ),
			'me'        => $me,
		);
		$inject = '<script>window.MSP_WP = ' . wp_json_encode( $cfg, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT ) . ';</script>'
			. '<script src="' . esc_url( $base . 'wp-adapter.js?ver=' . $v ) . '"></script>';
		$html   = str_replace( '<script src="renderer.js"></script>', $inject . '<script src="' . esc_url( $base . 'renderer.js?ver=' . $v ) . '"></script>', $html );
		$html   = str_replace( '<script src="app.js"></script>', '<script src="' . esc_url( $base . 'app.js?ver=' . $v ) . '"></script>', $html );
		$title  = esc_html( $cfg['agency'] . ' · Social Plan' );
		$html   = preg_replace( '#<title>.*?</title>#s', '<title>' . $title . '</title><link rel="icon" href="' . esc_url( $base . 'icon.svg' ) . '">', $html, 1 );
		if ( false === strpos( $html, '<!doctype' ) && false === strpos( $html, '<!DOCTYPE' ) ) {
			$html = "<!doctype html>\n<html lang=\"en\"><head><meta charset=\"utf-8\"><meta name=\"viewport\" content=\"width=device-width, initial-scale=1, viewport-fit=cover\"><meta name=\"robots\" content=\"noindex, nofollow\">" . $html . '</html>';
		}
		return $html;
	}

	private static function no_access() {
		status_header( 403 );
		$agency = esc_html( (string) MSP_Options::get( 'agency_name' ) );
		echo '<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><meta name="robots" content="noindex"><title>' . $agency . ' · Social Plan</title></head>'
			. '<body style="margin:0;min-height:100vh;display:grid;place-items:center;background:#F7EFE8;font:16px/1.5 system-ui,sans-serif;color:#231b2e">'
			. '<div style="max-width:420px;padding:32px;background:#fff;border-radius:18px;text-align:center">'
			. '<h1 style="font:600 24px Georgia,serif;margin:0 0 8px">No access yet</h1>'
			. '<p>Your account is signed in but hasn\'t been given access to ' . $agency . '\'s Social Plan. Ask your contact at ' . $agency . ' to add you.</p>'
			. '<p><a href="' . esc_url( wp_logout_url( self::url() ) ) . '" style="color:#3B1A6B">Log out</a></p></div></body></html>';
	}

	// ------------------------------------------------------------------ login page

	public static function login_style() {
		if ( ! MSP_Options::get( 'brand_login' ) ) {
			return;
		}
		echo '<style>
			body.login{background:#F7EFE8;font-family:Inter,system-ui,sans-serif}
			body.login h1 a{background:none!important;text-indent:0;width:auto;height:auto;font:600 30px/1.2 Georgia,serif;color:#3B1A6B;margin-bottom:6px}
			body.login h1 a:after{content:"Social Plan";display:block;font:500 13px/1.6 Inter,system-ui,sans-serif;letter-spacing:.08em;text-transform:uppercase;color:#6b6177}
			.login form{border:0;border-radius:18px;box-shadow:0 10px 30px rgba(59,26,107,.08)}
			.login .button-primary{background:#3B1A6B!important;border-color:#3B1A6B!important;border-radius:999px;padding:0 20px!important}
			.login input[type=text]:focus,.login input[type=password]:focus{border-color:#3B1A6B;box-shadow:0 0 0 1px #3B1A6B}
			.login #nav a,.login #backtoblog a{color:#3B1A6B}
		</style>';
	}

	public static function login_logo_url() {
		return MSP_Options::get( 'brand_login' ) ? self::url() : home_url( '/' );
	}

	public static function login_logo_text( $text ) {
		return MSP_Options::get( 'brand_login' ) ? (string) MSP_Options::get( 'agency_name' ) : $text;
	}
}
