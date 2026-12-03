<?php
/**
 * Slim "Deliver to" bar (moved to the top of the page by JavaScript).
 *
 * @package BtaliDealerDistribution
 */

defined( 'ABSPATH' ) || exit;
?>
<div class="btali-pin-bar" id="btali-pin-bar" data-btali-pin-bar>
	<div class="btali-pin-bar__inner">
		<?php echo Btali_DD_Pincode_Header::button_html( __( 'Deliver to', 'btali-dealer-distribution' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in button_html(). ?>
		<span class="btali-pin-bar__status" data-btali-pin-status></span>
	</div>
</div>
