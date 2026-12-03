<?php
/**
 * Dealer login page (standalone).
 *
 * @package BtaliDealerDistribution
 *
 * @var string $error
 * @var string $username
 */

defined( 'ABSPATH' ) || exit;
$logo_id  = (int) get_theme_mod( 'custom_logo' );
$logo_url = $logo_id ? wp_get_attachment_image_url( $logo_id, 'medium' ) : '';
// phpcs:ignore WordPress.Security.NonceVerification.Recommended
$redirect = isset( $_GET['redirect_to'] ) ? wp_validate_redirect( esc_url_raw( wp_unslash( $_GET['redirect_to'] ) ), '' ) : '';
?><!DOCTYPE html>
<html <?php language_attributes(); ?>>
<head>
	<meta charset="<?php bloginfo( 'charset' ); ?>">
	<meta name="viewport" content="width=device-width, initial-scale=1">
	<meta name="robots" content="noindex, nofollow">
	<title><?php echo esc_html__( 'Dealer Login', 'btali-dealer-distribution' ) . ' – ' . esc_html( get_bloginfo( 'name' ) ); ?></title>
	<?php wp_print_styles( array( 'btali-dd-dealer' ) ); ?>
</head>
<body class="bd-auth">
	<main class="bd-auth__card">
		<div class="bd-auth__brand">
			<?php if ( $logo_url ) : ?>
				<img src="<?php echo esc_url( $logo_url ); ?>" alt="<?php echo esc_attr( get_bloginfo( 'name' ) ); ?>" class="bd-auth__logo">
			<?php else : ?>
				<span class="bd-auth__wordmark"><?php echo esc_html( get_bloginfo( 'name' ) ); ?></span>
			<?php endif; ?>
		</div>
		<h1 class="bd-auth__title"><?php esc_html_e( 'Dealer Portal', 'btali-dealer-distribution' ); ?></h1>
		<p class="bd-auth__sub"><?php esc_html_e( 'Sign in to manage your orders, inventory and invoices.', 'btali-dealer-distribution' ); ?></p>
		<?php if ( $error ) : ?>
			<div class="bd-alert bd-alert--error" role="alert"><?php echo esc_html( $error ); ?></div>
		<?php endif; ?>
		<form method="post" class="bd-form" novalidate>
			<?php wp_nonce_field( 'btali_dd_dealer_login', '_btali_login_nonce' ); ?>
			<?php if ( $redirect ) : ?>
				<input type="hidden" name="redirect_to" value="<?php echo esc_url( $redirect ); ?>">
			<?php endif; ?>
			<div class="bd-field">
				<label for="bd-log"><?php esc_html_e( 'Username or email', 'btali-dealer-distribution' ); ?></label>
				<input id="bd-log" name="log" type="text" autocomplete="username" required value="<?php echo esc_attr( $username ); ?>" autofocus>
			</div>
			<div class="bd-field">
				<label for="bd-pwd"><?php esc_html_e( 'Password', 'btali-dealer-distribution' ); ?></label>
				<input id="bd-pwd" name="pwd" type="password" autocomplete="current-password" required>
			</div>
			<div class="bd-field bd-field--inline">
				<label><input type="checkbox" name="rememberme" value="1"> <?php esc_html_e( 'Keep me signed in', 'btali-dealer-distribution' ); ?></label>
				<a href="<?php echo esc_url( wp_lostpassword_url( home_url( '/dealer-login/' ) ) ); ?>"><?php esc_html_e( 'Forgot password?', 'btali-dealer-distribution' ); ?></a>
			</div>
			<button type="submit" class="bd-btn bd-btn--primary bd-btn--block"><?php esc_html_e( 'Sign in', 'btali-dealer-distribution' ); ?></button>
		</form>
		<p class="bd-auth__foot"><a href="<?php echo esc_url( home_url( '/' ) ); ?>">&larr; <?php echo esc_html( get_bloginfo( 'name' ) ); ?></a></p>
	</main>
</body>
</html>
