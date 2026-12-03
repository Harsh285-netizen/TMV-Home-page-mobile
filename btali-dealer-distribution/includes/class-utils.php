<?php
/**
 * Shared helpers.
 *
 * @package BtaliDealerDistribution
 */

defined( 'ABSPATH' ) || exit;

/**
 * Utility functions.
 */
class Btali_DD_Utils {

	/**
	 * Valid six-digit Indian PIN code (first digit 1-9).
	 *
	 * @param string $pin PIN.
	 * @return bool
	 */
	public static function is_valid_pincode( $pin ) {
		return (bool) preg_match( '/^[1-9][0-9]{5}$/', (string) $pin );
	}

	/**
	 * Strip everything except digits.
	 *
	 * @param mixed $pin Raw.
	 * @return string
	 */
	public static function normalize_pincode( $pin ) {
		return substr( preg_replace( '/\D+/', '', (string) $pin ), 0, 6 );
	}

	/**
	 * Parse a free-text list of PIN codes (comma/space/newline separated).
	 *
	 * @param string $text Text.
	 * @return array{valid: string[], invalid: string[]}
	 */
	public static function parse_pincode_list( $text ) {
		$parts   = preg_split( '/[\s,;]+/', (string) $text, -1, PREG_SPLIT_NO_EMPTY );
		$valid   = array();
		$invalid = array();
		foreach ( $parts as $p ) {
			$p = trim( $p );
			if ( self::is_valid_pincode( $p ) ) {
				$valid[ $p ] = $p;
			} else {
				$invalid[] = $p;
			}
		}
		return array(
			'valid'   => array_values( $valid ),
			'invalid' => $invalid,
		);
	}

	/**
	 * GSTIN format check (15 chars, state code + PAN + entity + Z + checksum char).
	 *
	 * @param string $gstin GSTIN.
	 * @return bool
	 */
	public static function is_valid_gstin( $gstin ) {
		return (bool) preg_match( '/^[0-9]{2}[A-Z]{5}[0-9]{4}[A-Z][1-9A-Z]Z[0-9A-Z]$/', (string) $gstin );
	}

	/**
	 * PAN format check.
	 *
	 * @param string $pan PAN.
	 * @return bool
	 */
	public static function is_valid_pan( $pan ) {
		return (bool) preg_match( '/^[A-Z]{5}[0-9]{4}[A-Z]$/', (string) $pan );
	}

	/**
	 * Indian mobile number (10 digits, optional +91 / 0 prefix).
	 *
	 * @param string $mobile Mobile.
	 * @return string Normalised 10-digit number, or '' if invalid.
	 */
	public static function normalize_mobile( $mobile ) {
		$digits = preg_replace( '/\D+/', '', (string) $mobile );
		if ( strlen( $digits ) === 12 && 0 === strpos( $digits, '91' ) ) {
			$digits = substr( $digits, 2 );
		} elseif ( strlen( $digits ) === 11 && 0 === strpos( $digits, '0' ) ) {
			$digits = substr( $digits, 1 );
		}
		return preg_match( '/^[6-9][0-9]{9}$/', $digits ) ? $digits : '';
	}

	/**
	 * Best-effort client IP (REMOTE_ADDR only; proxy headers are spoofable).
	 *
	 * @return string
	 */
	public static function client_ip() {
		$ip = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
		/**
		 * Filter the detected client IP (e.g. to trust a known reverse proxy header).
		 */
		$ip = (string) apply_filters( 'btali_dd_client_ip', $ip );
		return filter_var( $ip, FILTER_VALIDATE_IP ) ? $ip : '';
	}

	/**
	 * Format a UTC datetime for display in the site timezone.
	 *
	 * @param string|null $utc    MySQL datetime (UTC).
	 * @param string      $format Format (defaults to site setting).
	 * @return string
	 */
	public static function format_datetime( $utc, $format = '' ) {
		if ( empty( $utc ) || '0000-00-00 00:00:00' === $utc ) {
			return '—';
		}
		$format = $format ? $format : get_option( 'date_format' ) . ' ' . get_option( 'time_format' );
		$ts     = strtotime( $utc . ' UTC' );
		return $ts ? wp_date( $format, $ts ) : '—';
	}

	/**
	 * Price for display.
	 *
	 * @param float  $amount   Amount.
	 * @param string $currency Currency.
	 * @return string Plain text.
	 */
	public static function money( $amount, $currency = 'INR' ) {
		return html_entity_decode( wp_strip_all_tags( wc_price( (float) $amount, array( 'currency' => $currency ) ) ), ENT_QUOTES, 'UTF-8' );
	}

	/**
	 * Indian states from WooCommerce.
	 *
	 * @return array
	 */
	public static function states() {
		if ( function_exists( 'WC' ) && WC()->countries ) {
			$states = WC()->countries->get_states( 'IN' );
			if ( is_array( $states ) ) {
				return $states;
			}
		}
		return array();
	}

	/**
	 * Escape a value for CSV so spreadsheet apps never evaluate it as a formula.
	 *
	 * @param mixed $value Value.
	 * @return string
	 */
	public static function csv_safe( $value ) {
		$value = (string) $value;
		if ( '' !== $value && in_array( $value[0], array( '=', '+', '-', '@', "\t", "\r" ), true ) && ! is_numeric( $value ) ) {
			$value = "'" . $value;
		}
		return $value;
	}

	/**
	 * Stream a CSV download and exit.
	 *
	 * @param string $filename File name.
	 * @param array  $headers  Header row.
	 * @param array  $rows     Rows (arrays).
	 */
	public static function send_csv( $filename, array $headers, array $rows ) {
		nocache_headers();
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="' . sanitize_file_name( $filename ) . '"' );
		header( 'X-Content-Type-Options: nosniff' );
		$out = fopen( 'php://output', 'w' );
		fwrite( $out, "\xEF\xBB\xBF" ); // UTF-8 BOM for Excel.
		fputcsv( $out, $headers );
		foreach ( $rows as $row ) {
			fputcsv( $out, array_map( array( __CLASS__, 'csv_safe' ), array_values( (array) $row ) ) );
		}
		fclose( $out ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
		exit;
	}

	/**
	 * Tell page caches (LiteSpeed, WP Super Cache, etc.) not to cache the current response.
	 *
	 * @param string $reason Reason for LiteSpeed's debug log.
	 */
	public static function no_cache( $reason = 'btali' ) {
		if ( ! defined( 'DONOTCACHEPAGE' ) ) {
			define( 'DONOTCACHEPAGE', true );
		}
		do_action( 'litespeed_control_set_nocache', $reason );
		if ( ! headers_sent() ) {
			nocache_headers();
		}
	}
}
