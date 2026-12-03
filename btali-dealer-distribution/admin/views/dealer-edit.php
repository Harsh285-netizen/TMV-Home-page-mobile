<?php
/**
 * Admin dealer add/edit form.
 *
 * @package BtaliDealerDistribution
 * @var string $edit
 */

defined( 'ABSPATH' ) || exit;
$dealer = 'new' === $edit ? null : Btali_DD_Dealer_Manager::get( absint( $edit ), true );
if ( 'new' !== $edit && ! $dealer ) {
	echo '<div class="notice notice-error"><p>' . esc_html__( 'Dealer not found.', 'btali-dealer-distribution' ) . '</p></div>';
	return;
}
$v      = static function ( $k ) use ( $dealer ) {
	return $dealer ? (string) $dealer->$k : '';
};
$pins   = $dealer ? Btali_DD_Pincode_Manager::for_dealer( (int) $dealer->id ) : array();
$pin_tx = implode( "\n", wp_list_pluck( $pins, 'pincode' ) );
$prio   = $pins ? (int) $pins[0]->priority : 10;
$user   = $dealer && $dealer->user_id ? get_userdata( (int) $dealer->user_id ) : null;
?>
<p><a href="<?php echo esc_url( Btali_DD_Admin_UI::url( 'btali-dd-dealers' ) ); ?>">&larr; <?php esc_html_e( 'All dealers', 'btali-dealer-distribution' ); ?></a></p>
<h2><?php echo $dealer ? esc_html( $dealer->business_name . ' (' . $dealer->dealer_code . ')' ) : esc_html__( 'New dealer', 'btali-dealer-distribution' ); ?></h2>

<?php Btali_DD_Admin_UI::form_open( 'dealer_save', array( 'dealer_id' => $dealer ? $dealer->id : 0 ), 'btali-form' ); ?>
<div class="btali-cols">
	<div class="btali-col">
		<h3><?php esc_html_e( 'Business', 'btali-dealer-distribution' ); ?></h3>
		<table class="form-table" role="presentation">
			<tr><th><label for="d-bn"><?php esc_html_e( 'Business name', 'btali-dealer-distribution' ); ?> *</label></th><td><input class="regular-text" id="d-bn" name="business_name" required value="<?php echo esc_attr( $v( 'business_name' ) ); ?>"></td></tr>
			<tr><th><label for="d-cp"><?php esc_html_e( 'Contact person', 'btali-dealer-distribution' ); ?></label></th><td><input class="regular-text" id="d-cp" name="contact_person" value="<?php echo esc_attr( $v( 'contact_person' ) ); ?>"></td></tr>
			<tr><th><label for="d-em"><?php esc_html_e( 'Email', 'btali-dealer-distribution' ); ?> *</label></th><td><input class="regular-text" type="email" id="d-em" name="email" required value="<?php echo esc_attr( $v( 'email' ) ); ?>"></td></tr>
			<tr><th><label for="d-mo"><?php esc_html_e( 'Mobile', 'btali-dealer-distribution' ); ?></label></th><td><input class="regular-text" type="tel" id="d-mo" name="mobile" value="<?php echo esc_attr( $v( 'mobile' ) ); ?>"></td></tr>
			<tr><th><label for="d-ad"><?php esc_html_e( 'Address', 'btali-dealer-distribution' ); ?></label></th><td><textarea class="large-text" rows="3" id="d-ad" name="address"><?php echo esc_textarea( $v( 'address' ) ); ?></textarea></td></tr>
			<tr><th><label for="d-ci"><?php esc_html_e( 'City', 'btali-dealer-distribution' ); ?></label></th><td><input class="regular-text" id="d-ci" name="city" value="<?php echo esc_attr( $v( 'city' ) ); ?>"></td></tr>
			<tr><th><label for="d-st"><?php esc_html_e( 'State', 'btali-dealer-distribution' ); ?></label></th><td><?php Btali_DD_Admin_UI::select( 'state', Btali_DD_Utils::states(), $v( 'state' ), __( '— Select —', 'btali-dealer-distribution' ), array( 'id' => 'd-st' ) ); ?></td></tr>
			<tr><th><label for="d-pc"><?php esc_html_e( 'Business PIN code', 'btali-dealer-distribution' ); ?></label></th><td><input id="d-pc" name="dealer_pincode" maxlength="6" inputmode="numeric" value="<?php echo esc_attr( $v( 'dealer_pincode' ) ); ?>"></td></tr>
			<tr><th><label for="d-gs"><?php esc_html_e( 'GSTIN', 'btali-dealer-distribution' ); ?></label></th><td><input id="d-gs" name="gstin" maxlength="15" class="regular-text btali-upper" value="<?php echo esc_attr( $v( 'gstin' ) ); ?>"><p class="description"><?php esc_html_e( 'Required before activation. Dealers issue GST invoices under this GSTIN.', 'btali-dealer-distribution' ); ?></p></td></tr>
			<tr><th><label for="d-pa"><?php esc_html_e( 'PAN', 'btali-dealer-distribution' ); ?></label></th><td><input id="d-pa" name="pan" maxlength="10" class="btali-upper" value="<?php echo esc_attr( $v( 'pan' ) ); ?>"></td></tr>
			<tr><th><label for="d-no"><?php esc_html_e( 'Internal notes', 'btali-dealer-distribution' ); ?></label></th><td><textarea class="large-text" rows="3" id="d-no" name="notes"><?php echo esc_textarea( $v( 'notes' ) ); ?></textarea></td></tr>
		</table>
	</div>
	<div class="btali-col">
		<h3><?php esc_html_e( 'Status & territory', 'btali-dealer-distribution' ); ?></h3>
		<table class="form-table" role="presentation">
			<tr><th><label for="d-ss"><?php esc_html_e( 'Status', 'btali-dealer-distribution' ); ?></label></th><td><?php Btali_DD_Admin_UI::select( 'status', Btali_DD_Dealer_Manager::status_labels(), $dealer ? $dealer->status : 'pending', '', array( 'id' => 'd-ss' ) ); ?><p class="description"><?php esc_html_e( 'Only active dealers receive orders. Activation is refused if a PIN code is already served by another active dealer.', 'btali-dealer-distribution' ); ?></p></td></tr>
			<tr><th><label for="d-pins"><?php esc_html_e( 'Serviceable PIN codes', 'btali-dealer-distribution' ); ?></label></th><td><textarea class="large-text code" rows="8" id="d-pins" name="pincodes" placeholder="452001, 452002&#10;452003"><?php echo esc_textarea( $pin_tx ); ?></textarea><p class="description"><?php esc_html_e( 'One per line or comma-separated. Saving replaces the list (removed PINs are unassigned).', 'btali-dealer-distribution' ); ?> <?php echo esc_html( sprintf( /* translators: %d count */ __( 'Currently %d.', 'btali-dealer-distribution' ), count( $pins ) ) ); ?></p></td></tr>
			<?php if ( Btali_DD_Settings::bool( 'territory_priority' ) ) : ?>
				<tr><th><label for="d-pr"><?php esc_html_e( 'Territory priority', 'btali-dealer-distribution' ); ?></label></th><td><input id="d-pr" type="number" min="1" max="999" name="priority" value="<?php echo esc_attr( (string) $prio ); ?>"><p class="description"><?php esc_html_e( 'Lower number wins when two active dealers share a PIN code.', 'btali-dealer-distribution' ); ?></p></td></tr>
			<?php endif; ?>
		</table>
		<h3><?php esc_html_e( 'Dealer login', 'btali-dealer-distribution' ); ?></h3>
		<table class="form-table" role="presentation">
			<tr><th><?php esc_html_e( 'Linked user', 'btali-dealer-distribution' ); ?></th><td><?php echo $user ? '<a href="' . esc_url( get_edit_user_link( $user->ID ) ) . '">' . esc_html( $user->user_login ) . '</a>' : '<em>' . esc_html__( 'None', 'btali-dealer-distribution' ) . '</em>'; ?></td></tr>
			<tr><th><label for="d-lu"><?php echo $user ? esc_html__( 'Change login', 'btali-dealer-distribution' ) : esc_html__( 'Create / link login', 'btali-dealer-distribution' ); ?></label></th><td><input class="regular-text" id="d-lu" name="link_login" placeholder="<?php esc_attr_e( 'new username, or existing username/email', 'btali-dealer-distribution' ); ?>"><p class="description"><?php esc_html_e( 'A new account gets the Dealer role and a password-setup email to the dealer email address.', 'btali-dealer-distribution' ); ?></p></td></tr>
		</table>
		<h3><?php esc_html_e( 'Payouts (Razorpay Route)', 'btali-dealer-distribution' ); ?></h3>
		<table class="form-table" role="presentation">
			<tr><th><label for="d-acc"><?php esc_html_e( 'Linked account ID', 'btali-dealer-distribution' ); ?></label></th><td><input class="regular-text code" id="d-acc" name="razorpay_account_id" placeholder="acc_XXXXXXXXXXXXXX" value="<?php echo esc_attr( $v( 'razorpay_account_id' ) ); ?>"></td></tr>
			<tr><th><label for="d-ob"><?php esc_html_e( 'Onboarding status', 'btali-dealer-distribution' ); ?></label></th><td><?php Btali_DD_Admin_UI::select( 'onboarding_status', Btali_DD_Dealer_Manager::onboarding_labels(), $dealer ? $dealer->onboarding_status : 'not_started', '', array( 'id' => 'd-ob' ) ); ?></td></tr>
		</table>
	</div>
</div>
<?php submit_button( $dealer ? __( 'Save dealer', 'btali-dealer-distribution' ) : __( 'Create dealer', 'btali-dealer-distribution' ) ); ?>
</form>

<?php
if ( $dealer ) :
	$log = Btali_DD_Audit_Log::query( array( 'dealer_id' => (int) $dealer->id, 'per_page' => 15 ) );
	?>
	<h3><?php esc_html_e( 'Recent activity', 'btali-dealer-distribution' ); ?></h3>
	<table class="widefat striped"><tbody>
		<?php foreach ( $log['rows'] as $l ) : ?>
			<tr><td><?php echo esc_html( Btali_DD_Utils::format_datetime( $l->created_at ) ); ?></td><td><code><?php echo esc_html( $l->action ); ?></code></td><td><?php echo esc_html( $l->object_type . ' #' . $l->object_id ); ?></td><td><small><?php echo esc_html( wp_html_excerpt( (string) $l->details, 160, '…' ) ); ?></small></td></tr>
		<?php endforeach; ?>
		<?php if ( ! $log['rows'] ) : ?><tr><td><?php esc_html_e( 'No activity yet.', 'btali-dealer-distribution' ); ?></td></tr><?php endif; ?>
	</tbody></table>
	<p><a href="<?php echo esc_url( Btali_DD_Admin_UI::url( 'btali-dd-audit', array( 'dealer_id' => $dealer->id ) ) ); ?>"><?php esc_html_e( 'Full audit log', 'btali-dealer-distribution' ); ?></a></p>
<?php endif; ?>
