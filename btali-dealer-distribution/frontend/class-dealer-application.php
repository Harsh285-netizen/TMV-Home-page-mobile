<?php
/**
 * Public dealer application form.
 *
 * @package BtaliDealerDistribution
 */

defined( 'ABSPATH' ) || exit;

/**
 * [btali_dealer_application] — creates a dealer in "Pending Verification" and alerts the administrator.
 * No login, territory or activation is granted automatically.
 */
class Btali_DD_Dealer_Application {

	/**
	 * Shortcode output.
	 *
	 * @return string
	 */
	public static function shortcode() {
		wp_enqueue_style( 'btali-dd-frontend', BTALI_DD_URL . 'assets/css/frontend.css', array(), BTALI_DD_VERSION );
		ob_start();
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$status = isset( $_GET['btali_applied'] ) ? sanitize_key( $_GET['btali_applied'] ) : '';
		if ( 'ok' === $status ) {
			echo '<div class="btali-notice btali-notice--success">' . esc_html__( 'Thank you! Your dealer application has been received. Our team will contact you after verification.', 'btali-dealer-distribution' ) . '</div>';
			return ob_get_clean();
		}
		if ( 'error' === $status ) {
			$err = get_transient( 'btali_dd_apply_err_' . md5( Btali_DD_Utils::client_ip() ) );
			echo '<div class="btali-notice btali-notice--error">' . esc_html( $err ? $err : __( 'Please check the form and try again.', 'btali-dealer-distribution' ) ) . '</div>';
		}
		?>
		<form class="btali-apply" method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<input type="hidden" name="action" value="btali_dd_apply">
			<?php wp_nonce_field( 'btali_dd_apply' ); ?>
			<input type="hidden" name="return" value="<?php echo esc_url( get_permalink() ); ?>">
			<p class="btali-hp" aria-hidden="true"><label>Website <input type="text" name="website" tabindex="-1" autocomplete="off"></label></p>
			<p><label for="ba-business"><?php esc_html_e( 'Business name', 'btali-dealer-distribution' ); ?> *</label><input id="ba-business" name="business_name" required maxlength="191"></p>
			<p><label for="ba-contact"><?php esc_html_e( 'Contact person', 'btali-dealer-distribution' ); ?> *</label><input id="ba-contact" name="contact_person" required maxlength="191"></p>
			<p><label for="ba-email"><?php esc_html_e( 'Email', 'btali-dealer-distribution' ); ?> *</label><input id="ba-email" type="email" name="email" required></p>
			<p><label for="ba-mobile"><?php esc_html_e( 'Mobile', 'btali-dealer-distribution' ); ?> *</label><input id="ba-mobile" type="tel" name="mobile" required inputmode="numeric" pattern="[0-9+ ]{10,14}"></p>
			<p><label for="ba-city"><?php esc_html_e( 'City', 'btali-dealer-distribution' ); ?> *</label><input id="ba-city" name="city" required></p>
			<p><label for="ba-state"><?php esc_html_e( 'State', 'btali-dealer-distribution' ); ?> *</label>
				<select id="ba-state" name="state" required><option value=""><?php esc_html_e( 'Select…', 'btali-dealer-distribution' ); ?></option>
				<?php foreach ( Btali_DD_Utils::states() as $code => $name ) : ?>
					<option value="<?php echo esc_attr( $code ); ?>"><?php echo esc_html( $name ); ?></option>
				<?php endforeach; ?>
				</select></p>
			<p><label for="ba-gstin"><?php esc_html_e( 'GSTIN', 'btali-dealer-distribution' ); ?> *</label><input id="ba-gstin" name="gstin" required maxlength="15" style="text-transform:uppercase"></p>
			<p><label for="ba-address"><?php esc_html_e( 'Business address', 'btali-dealer-distribution' ); ?></label><textarea id="ba-address" name="address" rows="3"></textarea></p>
			<p><label for="ba-pins"><?php esc_html_e( 'PIN codes you can serve (comma separated)', 'btali-dealer-distribution' ); ?></label><textarea id="ba-pins" name="pincodes" rows="2"></textarea></p>
			<p><button type="submit" class="button btali-btn"><?php esc_html_e( 'Apply to become a dealer', 'btali-dealer-distribution' ); ?></button></p>
		</form>
		<?php
		return ob_get_clean();
	}

	/**
	 * Handle submission.
	 */
	public static function handle() {
		check_admin_referer( 'btali_dd_apply' );
		$return = isset( $_POST['return'] ) ? esc_url_raw( wp_unslash( $_POST['return'] ) ) : home_url( '/' );
		$return = wp_validate_redirect( $return, home_url( '/' ) );
		$fail   = static function ( $msg ) use ( $return ) {
			set_transient( 'btali_dd_apply_err_' . md5( Btali_DD_Utils::client_ip() ), $msg, 5 * MINUTE_IN_SECONDS );
			wp_safe_redirect( add_query_arg( 'btali_applied', 'error', $return ) );
			exit;
		};
		if ( ! empty( $_POST['website'] ) ) { // Honeypot.
			wp_safe_redirect( add_query_arg( 'btali_applied', 'ok', $return ) );
			exit;
		}
		$rl = 'btali_dd_apply_rl_' . md5( Btali_DD_Utils::client_ip() );
		if ( (int) get_transient( $rl ) >= 3 ) {
			$fail( __( 'Too many applications from your network. Please try again later.', 'btali-dealer-distribution' ) );
		}
		$raw              = wp_unslash( $_POST );
		$raw['status']    = 'pending';
		$pins             = Btali_DD_Utils::parse_pincode_list( (string) ( $raw['pincodes'] ?? '' ) );
		$raw['notes']     = $pins['valid'] ? 'Requested PIN codes: ' . implode( ', ', $pins['valid'] ) : '';
		unset( $raw['razorpay_account_id'], $raw['onboarding_status'] );
		$data = Btali_DD_Dealer_Manager::validate( $raw );
		if ( is_wp_error( $data ) ) {
			$fail( $data->get_error_message() );
		}
		if ( '' === $data['gstin'] || '' === $data['mobile'] ) {
			$fail( __( 'GSTIN and a valid mobile number are required.', 'btali-dealer-distribution' ) );
		}
		$data['status'] = 'pending';
		$id             = Btali_DD_Dealer_Manager::create( $data );
		if ( is_wp_error( $id ) ) {
			$fail( $id->get_error_message() );
		}
		set_transient( $rl, (int) get_transient( $rl ) + 1, HOUR_IN_SECONDS );
		do_action( 'btali_dd_dealer_registered', (int) $id );
		wp_safe_redirect( add_query_arg( 'btali_applied', 'ok', $return ) );
		exit;
	}
}
