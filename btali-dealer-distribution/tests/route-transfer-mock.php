<?php
// Usage (STAGING ONLY): wp eval-file tests/route-transfer-mock.php <paid_real_order_id> <test_order_id>
// All Razorpay HTTP calls are intercepted by pre_http_request; nothing leaves the server.
// Staging-only: exercises Route transfer logic with Razorpay HTTP responses mocked (no network calls).
if ( in_array( wp_parse_url( home_url(), PHP_URL_HOST ), array( 'btaliinternational.com', 'www.btaliinternational.com' ), true ) ) {
	WP_CLI::error( 'Staging only.' );
}
global $wpdb;
$calls = array(); $fail = true;
add_filter( 'pre_http_request', function ( $pre, $args, $url ) use ( &$calls, &$fail ) {
	if ( false === strpos( $url, 'api.razorpay.com' ) ) { return $pre; }
	$calls[] = array( $url, json_decode( $args['body'] ?? 'null', true ), $args['headers']['Authorization'] ?? '' );
	if ( $fail ) { return array( 'response' => array( 'code' => 400, 'message' => 'Bad' ), 'body' => '{"error":{"description":"Linked account not activated"}}', 'headers' => array(), 'cookies' => array() ); }
	return array( 'response' => array( 'code' => 200, 'message' => 'OK' ), 'body' => wp_json_encode( array( 'items' => array( array( 'id' => 'trf_MOCK123', 'status' => 'created', 'on_hold' => 0 ) ) ) ), 'headers' => array(), 'cookies' => array() );
}, 10, 3 );
Btali_DD_Settings::update( array( 'payment_provider' => 'razorpay', 'razorpay_enabled' => 1, 'razorpay_key_id' => 'rzp_test_mock', 'razorpay_key_secret' => 'mock', 'route_enabled' => 1, 'route_share_percent' => 90, 'route_fixed_deduction' => 50, 'route_include_shipping' => 1, 'route_include_tax' => 1 ) );
$wpdb->update( Btali_DD_Database::table( 'dealers' ), array( 'razorpay_account_id' => 'acc_MOCKDEALER' ), array( 'id' => 1 ) );
$res = array();
try {
$o2 = (int) $args[0]; $test_oid = (int) $args[1];
$order = wc_get_order( $o2 );
$p = Btali_DD_Payment_Manager::provider( 'razorpay' );
$res['amount_paise'] = $p->transfer_amount( $order );
$res['expected']     = (int) floor( round( ( (float) $order->get_total() * 0.9 - 50 ) * 100, 4 ) );
$r = $p->create_transfers( $o2 ); $res['first_failed'] = is_wp_error( $r ) ? $r->get_error_message() : 'ok';
$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . Btali_DD_Database::table( 'route_transfers' ) . ' WHERE order_id=%d', $o2 ) );
$res['row_after_fail'] = $row->status . '/' . $row->attempts;
$fail = false;
$r = $p->create_transfers( $o2 ); $res['retry'] = is_wp_error( $r ) ? $r->get_error_message() : 'ok';
$r = $p->create_transfers( $o2 ); $res['third_call'] = is_wp_error( $r ) ? $r->get_error_message() : 'ok';
$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . Btali_DD_Database::table( 'route_transfers' ) . ' WHERE order_id=%d', $o2 ) );
$res['row_final'] = $row->status . '/' . $row->transfer_id . '/attempts=' . $row->attempts . '/rows=' . $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM ' . Btali_DD_Database::table( 'route_transfers' ) . ' WHERE order_id=%d', $o2 ) );
$res['api_calls'] = count( $calls );
$res['request_body'] = $calls[1][1]['transfers'][0] ?? null;
$res['basic_auth'] = 0 === strpos( $calls[0][2], 'Basic ' );
$r = $p->create_transfers( $test_oid ); $res['test_order'] = is_wp_error( $r ) ? $r->get_error_code() : 'CREATED!';
$res['calls_after_test_order'] = count( $calls );
} finally {
// restore safe defaults
Btali_DD_Settings::update( array( 'payment_provider' => 'manual', 'razorpay_enabled' => 0, 'razorpay_key_id' => '', 'razorpay_key_secret' => '', 'route_enabled' => 0, 'route_share_percent' => 100, 'route_fixed_deduction' => 0 ) );
}
echo wp_json_encode( $res, JSON_PRETTY_PRINT );
