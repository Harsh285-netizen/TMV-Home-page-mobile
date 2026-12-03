<?php
/**
 * PIN-code dialog. Override by copying to yourtheme/btali-dealer-distribution/pincode-popup.php.
 *
 * @package BtaliDealerDistribution
 */

defined( 'ABSPATH' ) || exit;
?>
<div class="btali-pin-modal" id="btali-pin-modal" hidden>
	<div class="btali-pin-modal__backdrop" data-btali-close></div>
	<div class="btali-pin-modal__dialog" role="dialog" aria-modal="true" aria-labelledby="btali-pin-title" aria-describedby="btali-pin-desc">
		<button type="button" class="btali-pin-modal__close" data-btali-close aria-label="<?php esc_attr_e( 'Close', 'btali-dealer-distribution' ); ?>">&times;</button>
		<div class="btali-pin-modal__icon" aria-hidden="true">
			<svg viewBox="0 0 24 24" width="28" height="28" focusable="false"><path fill="currentColor" d="M12 2a7 7 0 0 0-7 7c0 5.25 7 13 7 13s7-7.75 7-13a7 7 0 0 0-7-7zm0 9.5A2.5 2.5 0 1 1 12 6.5a2.5 2.5 0 0 1 0 5z"/></svg>
		</div>
		<h2 class="btali-pin-modal__title" id="btali-pin-title"><?php esc_html_e( 'Enter Your PIN Code', 'btali-dealer-distribution' ); ?></h2>
		<p class="btali-pin-modal__desc" id="btali-pin-desc"><?php esc_html_e( 'We deliver through authorised Btali dealers. Enter your delivery PIN code to see availability in your area.', 'btali-dealer-distribution' ); ?></p>
		<form class="btali-pin-form" data-btali-pin-form novalidate>
			<label class="screen-reader-text" for="btali-pin-input"><?php esc_html_e( 'Delivery PIN code', 'btali-dealer-distribution' ); ?></label>
			<div class="btali-pin-form__row">
				<input id="btali-pin-input" class="btali-pin-form__input" type="text" inputmode="numeric" autocomplete="postal-code" maxlength="6" pattern="[1-9][0-9]{5}" placeholder="<?php esc_attr_e( 'e.g. 400001', 'btali-dealer-distribution' ); ?>" required aria-describedby="btali-pin-msg">
				<button type="submit" class="btali-pin-form__submit"><?php esc_html_e( 'Verify', 'btali-dealer-distribution' ); ?></button>
			</div>
			<p class="btali-pin-form__msg" id="btali-pin-msg" role="status" aria-live="polite"></p>
			<div class="btali-pin-form__confirm" data-btali-confirm hidden>
				<button type="button" class="btali-btn btali-btn--primary" data-btali-confirm-yes><?php esc_html_e( 'Clear cart and continue', 'btali-dealer-distribution' ); ?></button>
				<button type="button" class="btali-btn btali-btn--ghost" data-btali-confirm-no><?php esc_html_e( 'Keep current PIN', 'btali-dealer-distribution' ); ?></button>
			</div>
		</form>
		<button type="button" class="btali-pin-modal__skip" data-btali-close><?php esc_html_e( 'Continue browsing', 'btali-dealer-distribution' ); ?></button>
	</div>
</div>
