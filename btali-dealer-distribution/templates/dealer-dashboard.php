<?php
/**
 * Dealer dashboard layout (standalone page; the theme is not loaded).
 *
 * @package BtaliDealerDistribution
 *
 * @var object     $dealer
 * @var string     $tab
 * @var array      $tabs
 * @var array|null $flash
 * @var int        $unread
 */

defined( 'ABSPATH' ) || exit;
$logo_id  = (int) get_theme_mod( 'custom_logo' );
$logo_url = $logo_id ? wp_get_attachment_image_url( $logo_id, 'medium' ) : '';
$view     = BTALI_DD_PATH . 'dealer/views/' . $tab . '.php';
?><!DOCTYPE html>
<html <?php language_attributes(); ?>>
<head>
	<meta charset="<?php bloginfo( 'charset' ); ?>">
	<meta name="viewport" content="width=device-width, initial-scale=1">
	<meta name="robots" content="noindex, nofollow">
	<title><?php echo esc_html( $tabs[ $tab ][0] . ' – ' . __( 'Dealer Portal', 'btali-dealer-distribution' ) ); ?></title>
	<?php wp_print_styles( array( 'btali-dd-dealer' ) ); ?>
</head>
<body class="bd-app">
<a class="bd-skip" href="#bd-main"><?php esc_html_e( 'Skip to content', 'btali-dealer-distribution' ); ?></a>
<div class="bd-shell">
	<aside class="bd-sidebar" id="bd-sidebar" aria-label="<?php esc_attr_e( 'Dealer navigation', 'btali-dealer-distribution' ); ?>">
		<div class="bd-sidebar__brand">
			<?php if ( $logo_url ) : ?>
				<img src="<?php echo esc_url( $logo_url ); ?>" alt="<?php echo esc_attr( get_bloginfo( 'name' ) ); ?>">
			<?php else : ?>
				<strong><?php echo esc_html( get_bloginfo( 'name' ) ); ?></strong>
			<?php endif; ?>
			<span class="bd-sidebar__tag"><?php esc_html_e( 'Dealer Portal', 'btali-dealer-distribution' ); ?></span>
		</div>
		<nav>
			<ul class="bd-nav">
				<?php foreach ( $tabs as $slug => $info ) : ?>
					<li><a class="bd-nav__link<?php echo $slug === $tab ? ' is-active' : ''; ?>" href="<?php echo esc_url( Btali_DD_Dealer_Dashboard::url( $slug ) ); ?>"<?php echo $slug === $tab ? ' aria-current="page"' : ''; ?>><?php echo Btali_DD_Dealer_Dashboard::icon( $info[1] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?><span><?php echo esc_html( $info[0] ); ?></span></a></li>
				<?php endforeach; ?>
			</ul>
		</nav>
	</aside>
	<div class="bd-backdrop" data-bd-close-nav hidden></div>
	<div class="bd-main-wrap">
		<header class="bd-topbar">
			<button type="button" class="bd-iconbtn bd-topbar__menu" data-bd-toggle-nav aria-controls="bd-sidebar" aria-expanded="false" aria-label="<?php esc_attr_e( 'Menu', 'btali-dealer-distribution' ); ?>"><?php echo Btali_DD_Dealer_Dashboard::icon( 'menu' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></button>
			<div class="bd-topbar__title">
				<span class="bd-topbar__dealer"><?php echo esc_html( $dealer->business_name ); ?></span>
				<span class="bd-topbar__code"><?php echo esc_html( $dealer->dealer_code ); ?></span>
			</div>
			<div class="bd-topbar__actions">
				<a class="bd-iconbtn" href="<?php echo esc_url( Btali_DD_Dealer_Dashboard::url( 'overview', array( 'notifications' => 1 ) ) ); ?>#bd-notifications" aria-label="<?php echo esc_attr( sprintf( /* translators: %d count */ _n( '%d unread notification', '%d unread notifications', $unread, 'btali-dealer-distribution' ), $unread ) ); ?>">
					<?php echo Btali_DD_Dealer_Dashboard::icon( 'bell' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
					<?php if ( $unread ) : ?><span class="bd-badge"><?php echo esc_html( $unread > 99 ? '99+' : (string) $unread ); ?></span><?php endif; ?>
				</a>
				<a class="bd-iconbtn" href="<?php echo esc_url( Btali_DD_Dealer_Auth::logout_url() ); ?>" aria-label="<?php esc_attr_e( 'Log out', 'btali-dealer-distribution' ); ?>" title="<?php esc_attr_e( 'Log out', 'btali-dealer-distribution' ); ?>"><?php echo Btali_DD_Dealer_Dashboard::icon( 'out' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></a>
			</div>
		</header>
		<main class="bd-main" id="bd-main" tabindex="-1">
			<h1 class="bd-page-title"><?php echo esc_html( $tabs[ $tab ][0] ); ?></h1>
			<?php if ( 'pending' === $dealer->status ) : ?>
				<div class="bd-alert bd-alert--warn"><?php esc_html_e( 'Your dealer account is pending verification. You will start receiving orders once Btali International activates it.', 'btali-dealer-distribution' ); ?></div>
			<?php endif; ?>
			<?php if ( $flash ) : ?>
				<div class="bd-alert bd-alert--<?php echo 'error' === $flash['type'] ? 'error' : 'success'; ?>" role="<?php echo 'error' === $flash['type'] ? 'alert' : 'status'; ?>" data-bd-flash><?php echo esc_html( $flash['message'] ); ?></div>
			<?php endif; ?>
			<?php
			if ( is_readable( $view ) ) {
				include $view;
			}
			?>
		</main>
	</div>
</div>
<?php wp_print_scripts( array( 'btali-dd-dealer' ) ); ?>
</body>
</html>
