<?php
/**
 * Plugin settings store.
 *
 * @package BtaliDealerDistribution
 */

defined( 'ABSPATH' ) || exit;

/**
 * Settings accessor. Secrets can be supplied as wp-config.php constants instead of the database.
 */
class Btali_DD_Settings {

	const OPTION = 'btali_dd_settings';

	/**
	 * Secret keys that must never be sent to the browser.
	 */
	const SECRET_KEYS = array( 'razorpay_key_secret', 'razorpay_webhook_secret' );

	/**
	 * Map of secret settings to overriding constants.
	 */
	const CONSTANTS = array(
		'razorpay_key_id'         => 'BTALI_RAZORPAY_KEY_ID',
		'razorpay_key_secret'     => 'BTALI_RAZORPAY_KEY_SECRET',
		'razorpay_webhook_secret' => 'BTALI_RAZORPAY_WEBHOOK_SECRET',
	);

	/**
	 * Runtime cache.
	 *
	 * @var array|null
	 */
	private static $cache = null;

	/**
	 * Defaults.
	 *
	 * @return array
	 */
	public static function defaults() {
		return array(
			// PIN code experience.
			'popup_enabled'                  => 1,
			'header_bar_enabled'             => 1,
			'pin_cookie_days'                => 30,
			'territory_priority'             => 0,
			// Inventory & availability.
			'default_low_stock_threshold'    => 5,
			'show_exact_stock'               => 0,
			'dealer_can_add_products'        => 1,
			// Reservations.
			'reservation_minutes'            => 10,
			'order_hold_hours'               => 72,
			// Orders.
			'test_mode'                      => 1,
			'require_invoice_before_dispatch' => 1,
			'dealer_can_mark_delivered'      => 1,
			'complete_wc_order_on_delivery'  => 1,
			'dispatch_sla_days'              => 3,
			'acceptance_sla_hours'           => 24,
			'invoice_sla_days'               => 2,
			// Invoices.
			'invoice_max_mb'                 => 5,
			'dealer_can_replace_invoice'     => 0,
			// Notifications.
			'admin_notification_email'       => '',
			'disabled_events'                => array(),
			// Payments (disabled until Razorpay Route is approved).
			'payment_provider'               => 'manual',
			'razorpay_enabled'               => 0,
			'razorpay_mode'                  => 'test',
			'razorpay_key_id'                => '',
			'razorpay_key_secret'            => '',
			'razorpay_webhook_secret'        => '',
			'route_enabled'                  => 0,
			'route_share_percent'            => 100,
			'route_fixed_deduction'          => 0,
			'route_include_shipping'         => 1,
			'route_include_tax'              => 1,
			'route_on_hold'                  => 0,
			'route_settlement_delay_days'    => 2,
			// Housekeeping.
			'delete_data_on_uninstall'       => 0,
		);
	}

	/**
	 * All settings merged with defaults.
	 *
	 * @return array
	 */
	public static function all() {
		if ( null === self::$cache ) {
			$stored      = get_option( self::OPTION, array() );
			self::$cache = wp_parse_args( is_array( $stored ) ? $stored : array(), self::defaults() );
		}
		return self::$cache;
	}

	/**
	 * Get a setting. Secrets defined as constants win over stored values.
	 *
	 * @param string $key     Key.
	 * @param mixed  $default Fallback.
	 * @return mixed
	 */
	public static function get( $key, $default = null ) {
		if ( isset( self::CONSTANTS[ $key ] ) && defined( self::CONSTANTS[ $key ] ) ) {
			return constant( self::CONSTANTS[ $key ] );
		}
		$all = self::all();
		return array_key_exists( $key, $all ) ? $all[ $key ] : $default;
	}

	/**
	 * Integer setting.
	 *
	 * @param string $key Key.
	 * @return int
	 */
	public static function int( $key ) {
		return (int) self::get( $key, 0 );
	}

	/**
	 * Boolean setting.
	 *
	 * @param string $key Key.
	 * @return bool
	 */
	public static function bool( $key ) {
		return (bool) self::get( $key, false );
	}

	/**
	 * Whether a secret is supplied by a wp-config constant.
	 *
	 * @param string $key Key.
	 * @return bool
	 */
	public static function is_constant( $key ) {
		return isset( self::CONSTANTS[ $key ] ) && defined( self::CONSTANTS[ $key ] );
	}

	/**
	 * Persist settings (already sanitised by caller).
	 *
	 * @param array $values Values.
	 */
	public static function update( array $values ) {
		$merged = wp_parse_args( $values, self::all() );
		update_option( self::OPTION, $merged );
		self::$cache = null;
	}

	/**
	 * Reset runtime cache (used by tests and after updates).
	 */
	public static function flush() {
		self::$cache = null;
	}
}
