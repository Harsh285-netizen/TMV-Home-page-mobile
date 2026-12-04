<?php
/**
 * Plugin options, stored as one array in wp_options.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class MSP_Options {

	const KEY = 'msp_options';

	/** Keys whose values are secrets: never printed back into forms. */
	const SECRETS = array( 'wa_meta_token', 'wa_interakt_key', 'wa_aisensy_key' );

	public static function defaults() {
		return array(
			'app_slug'          => 'plan',
			'app_on_front'      => 0,
			'brand_login'       => 1,
			'agency_name'       => 'Finomes',
			'max_upload_mb'     => 50,
			// email
			'email_enabled'     => 1,
			'email_from_name'   => 'Finomes',
			'email_from'        => '',
			'team_inbox'        => '',
			'digest_minutes'    => 3,
			// whatsapp
			'wa_provider'       => 'none', // none | meta | interakt | aisensy
			'wa_country_code'   => '91',
			'wa_template'       => 'plan_update',
			'wa_language'       => 'en',
			'wa_meta_phone_id'  => '',
			'wa_meta_token'     => '',
			'wa_interakt_key'   => '',
			'wa_aisensy_key'    => '',
			'wa_aisensy_campaign' => 'plan_update',
		);
	}

	public static function all() {
		$saved = get_option( self::KEY, array() );
		return array_merge( self::defaults(), is_array( $saved ) ? $saved : array() );
	}

	public static function get( $key ) {
		$all = self::all();
		return isset( $all[ $key ] ) ? $all[ $key ] : null;
	}

	public static function update( array $values ) {
		$all = self::all();
		foreach ( $values as $k => $v ) {
			if ( array_key_exists( $k, self::defaults() ) ) {
				$all[ $k ] = $v;
			}
		}
		update_option( self::KEY, $all, false );
	}
}
