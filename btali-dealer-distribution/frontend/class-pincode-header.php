<?php
/**
 * Header PIN selector.
 *
 * @package BtaliDealerDistribution
 */

defined( 'ABSPATH' ) || exit;

/**
 * [btali_pincode] shortcode (place it in the Elementor header) plus a menu-item helper class. The optional slim
 * top bar is rendered by Btali_DD_Pincode_Popup. Text is filled in by JavaScript so cached pages stay correct.
 */
class Btali_DD_Pincode_Header {

	/**
	 * Hooks.
	 */
	public static function init() {
		add_shortcode( 'btali_pincode', array( __CLASS__, 'shortcode' ) );
	}

	/**
	 * Shortcode output.
	 *
	 * @param array $atts Attributes: label.
	 * @return string
	 */
	public static function shortcode( $atts ) {
		$atts = shortcode_atts(
			array(
				'label' => __( 'Deliver to', 'btali-dealer-distribution' ),
			),
			$atts,
			'btali_pincode'
		);
		return self::button_html( $atts['label'], 'btali-pin-trigger--inline' );
	}

	/**
	 * Trigger button markup.
	 *
	 * @param string $label Label.
	 * @param string $class Extra class.
	 * @return string
	 */
	public static function button_html( $label, $class = '' ) {
		return '<button type="button" class="btali-pin-trigger ' . esc_attr( $class ) . '" data-btali-open-pin aria-haspopup="dialog">'
			. '<svg class="btali-pin-trigger__icon" viewBox="0 0 24 24" width="16" height="16" aria-hidden="true" focusable="false"><path fill="currentColor" d="M12 2a7 7 0 0 0-7 7c0 5.25 7 13 7 13s7-7.75 7-13a7 7 0 0 0-7-7zm0 9.5A2.5 2.5 0 1 1 12 6.5a2.5 2.5 0 0 1 0 5z"/></svg>'
			. '<span class="btali-pin-trigger__label">' . esc_html( $label ) . '</span> '
			. '<strong class="btali-pin-trigger__value" data-btali-pin-value>' . esc_html__( 'Select PIN code', 'btali-dealer-distribution' ) . '</strong>'
			. '<span class="btali-pin-trigger__change">' . esc_html__( 'Change', 'btali-dealer-distribution' ) . '</span>'
			. '</button>';
	}
}
