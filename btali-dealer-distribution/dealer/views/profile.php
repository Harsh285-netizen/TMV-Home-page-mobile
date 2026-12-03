<?php
/**
 * Dealer profile.
 *
 * @package BtaliDealerDistribution
 * @var object $dealer
 */

defined( 'ABSPATH' ) || exit;
$states = Btali_DD_Utils::states();
$labels = Btali_DD_Dealer_Manager::status_labels();
$user   = wp_get_current_user();
?>
<div class="bd-grid-2">
	<section class="bd-panel">
		<div class="bd-panel__head"><h2><?php esc_html_e( 'Business details', 'btali-dealer-distribution' ); ?></h2></div>
		<p class="bd-muted"><?php esc_html_e( 'Business, tax and settlement details are verified by Btali International. Contact support to change them.', 'btali-dealer-distribution' ); ?></p>
		<dl class="bd-dl">
			<dt><?php esc_html_e( 'Dealer code', 'btali-dealer-distribution' ); ?></dt><dd><?php echo esc_html( $dealer->dealer_code ); ?></dd>
			<dt><?php esc_html_e( 'Business name', 'btali-dealer-distribution' ); ?></dt><dd><?php echo esc_html( $dealer->business_name ); ?></dd>
			<dt><?php esc_html_e( 'Status', 'btali-dealer-distribution' ); ?></dt><dd><?php echo esc_html( $labels[ $dealer->status ] ?? $dealer->status ); ?></dd>
			<dt><?php esc_html_e( 'GSTIN', 'btali-dealer-distribution' ); ?></dt><dd><?php echo esc_html( $dealer->gstin ? $dealer->gstin : '—' ); ?></dd>
			<dt><?php esc_html_e( 'PAN', 'btali-dealer-distribution' ); ?></dt><dd><?php echo esc_html( $dealer->pan ? substr( $dealer->pan, 0, 2 ) . str_repeat( '•', 6 ) . substr( $dealer->pan, -2 ) : '—' ); ?></dd>
			<dt><?php esc_html_e( 'Email', 'btali-dealer-distribution' ); ?></dt><dd><?php echo esc_html( $dealer->email ); ?></dd>
			<dt><?php esc_html_e( 'State', 'btali-dealer-distribution' ); ?></dt><dd><?php echo esc_html( $states[ $dealer->state ] ?? $dealer->state ); ?></dd>
			<dt><?php esc_html_e( 'PIN code', 'btali-dealer-distribution' ); ?></dt><dd><?php echo esc_html( $dealer->dealer_pincode ); ?></dd>
			<dt><?php esc_html_e( 'Settlement account', 'btali-dealer-distribution' ); ?></dt><dd><?php echo $dealer->razorpay_account_id ? esc_html__( 'Linked', 'btali-dealer-distribution' ) : esc_html__( 'Not linked', 'btali-dealer-distribution' ); ?></dd>
		</dl>
	</section>

	<section class="bd-panel">
		<div class="bd-panel__head"><h2><?php esc_html_e( 'Contact details', 'btali-dealer-distribution' ); ?></h2></div>
		<form method="post" class="bd-form">
			<?php Btali_DD_Dealer_Dashboard::form_fields( 'profile' ); ?>
			<div class="bd-field"><label for="p-cp"><?php esc_html_e( 'Contact person', 'btali-dealer-distribution' ); ?></label><input id="p-cp" name="contact_person" maxlength="191" value="<?php echo esc_attr( $dealer->contact_person ); ?>" required></div>
			<div class="bd-field"><label for="p-mob"><?php esc_html_e( 'Mobile number', 'btali-dealer-distribution' ); ?></label><input id="p-mob" name="mobile" type="tel" inputmode="numeric" maxlength="13" value="<?php echo esc_attr( $dealer->mobile ); ?>" required></div>
			<div class="bd-field"><label for="p-addr"><?php esc_html_e( 'Business address', 'btali-dealer-distribution' ); ?></label><textarea id="p-addr" name="address" rows="3"><?php echo esc_textarea( (string) $dealer->address ); ?></textarea></div>
			<div class="bd-field"><label for="p-city"><?php esc_html_e( 'City', 'btali-dealer-distribution' ); ?></label><input id="p-city" name="city" maxlength="100" value="<?php echo esc_attr( $dealer->city ); ?>"></div>
			<button class="bd-btn bd-btn--primary" type="submit"><?php esc_html_e( 'Save changes', 'btali-dealer-distribution' ); ?></button>
		</form>
		<hr class="bd-hr">
		<p class="bd-muted"><?php echo esc_html( sprintf( /* translators: %s username */ __( 'Signed in as %s.', 'btali-dealer-distribution' ), $user->user_login ) ); ?> <a href="<?php echo esc_url( wp_lostpassword_url( Btali_DD_Dealer_Dashboard::login_url() ) ); ?>"><?php esc_html_e( 'Change password', 'btali-dealer-distribution' ); ?></a></p>
	</section>
</div>
