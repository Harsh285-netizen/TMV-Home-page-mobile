<?php
// Installs WordPress, activates the plugin, creates test users.
$wpdir = $argv[1];
define( 'WP_INSTALLING', true );
$_SERVER['HTTP_HOST'] = 'localhost';
require $wpdir . '/wp-load.php';
require_once ABSPATH . 'wp-admin/includes/upgrade.php';
require_once ABSPATH . 'wp-admin/includes/plugin.php';
wp_install( 'Finomes Plan', 'admin', 'admin@example.test', true, '', 'admin-pass-123' );
update_option( 'permalink_structure', '/%postname%/' );
$r = activate_plugin( 'finomes-social-plan/finomes-social-plan.php' );
if ( is_wp_error( $r ) ) { fwrite( STDERR, $r->get_error_message() . "\n" ); exit( 1 ); }
MSP_Plugin::activate();
MSP_Options::update( array( 'digest_minutes' => 0, 'email_from' => 'hello@finomes.test', 'email_from_name' => 'Finomes', 'wa_provider' => 'meta', 'wa_meta_phone_id' => '123', 'wa_meta_token' => 'test-token' ) );
$team = wp_insert_user( array( 'user_login' => 'riya', 'user_email' => 'riya@example.test', 'user_pass' => 'team-pass-123', 'display_name' => 'Riya Team', 'first_name' => 'Riya', 'last_name' => 'Team', 'role' => 'msp_team' ) );
$cli  = wp_insert_user( array( 'user_login' => 'kavya', 'user_email' => 'kavya@example.test', 'user_pass' => 'client-pass-123', 'display_name' => 'Kavya Client', 'first_name' => 'Kavya', 'last_name' => 'Client', 'role' => 'msp_client' ) );
$cli2 = wp_insert_user( array( 'user_login' => 'other', 'user_email' => 'other@example.test', 'user_pass' => 'other-pass-123', 'display_name' => 'Other Client', 'role' => 'msp_client' ) );
MSP_Roles::set_client_ids( $cli, array( 'diya-dusk' ) );
MSP_Roles::set_client_ids( $cli2, array( 'pao-republic' ) );
update_user_meta( $cli, 'msp_whatsapp', '9812345678' );
// application password for the Claude sync test
$ap = WP_Application_Passwords::create_new_application_password( 1, array( 'name' => 'Claude' ) );
file_put_contents( WP_CONTENT_DIR . '/app-password.txt', $ap[0] );
// seed the plan with the sample bundle
$b = json_decode( file_get_contents( WP_PLUGIN_DIR . '/finomes-social-plan/app/seed.json' ), true );
$batch = array( array( 'op' => 'set', 'path' => 'settings/app', 'data' => $b['settings'] ) );
foreach ( $b['clients'] as $c ) { $batch[] = array( 'op' => 'set', 'path' => 'clients/' . $c['id'], 'data' => $c ); }
foreach ( $b['plans'] as $p ) {
	$pid = $p['id']; $posts = $p['posts']; unset( $p['posts'] );
	$batch[] = array( 'op' => 'set', 'path' => 'plans/' . $pid, 'data' => $p );
	foreach ( $posts as $post ) { $batch[] = array( 'op' => 'set', 'path' => 'plans/' . $pid . '/posts/' . $post['id'], 'data' => $post ); }
}
$res = MSP_Store::batch( $batch, 1 );
if ( is_wp_error( $res ) ) { fwrite( STDERR, $res->get_error_message() . "\n" ); exit( 1 ); }
echo 'Installed. Seeded ' . count( $res ) . " documents.\n";
