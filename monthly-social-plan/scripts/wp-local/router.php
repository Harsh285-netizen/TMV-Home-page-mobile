<?php
// Router for `php -S`: serve real files, send everything else to WordPress.
$path = parse_url( $_SERVER['REQUEST_URI'], PHP_URL_PATH );
$file = __DIR__ . $path;
if ( '/' !== $path && is_file( $file ) && ! preg_match( '/\.php$/', $path ) ) {
	return false;
}
if ( preg_match( '#^/(wp-admin|wp-login\.php|wp-cron\.php|xmlrpc\.php)#', $path ) ) {
	if ( is_dir( $file ) ) {
		$file = rtrim( $file, '/' ) . '/index.php';
	}
	if ( is_file( $file ) ) {
		chdir( dirname( $file ) );
		require $file;
		return;
	}
}
require __DIR__ . '/index.php';
