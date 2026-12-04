<?php
// Test only: write outgoing mail to wp-content/mail.log instead of sending.
add_filter( 'pre_wp_mail', function ( $null, $atts ) {
	$line = wp_json_encode( array( 'to' => $atts['to'], 'subject' => $atts['subject'], 'message' => $atts['message'], 'from' => apply_filters( 'wp_mail_from', 'wordpress@localhost' ), 'from_name' => apply_filters( 'wp_mail_from_name', 'WordPress' ) ) );
	file_put_contents( WP_CONTENT_DIR . '/mail.log', $line . "\n", FILE_APPEND );
	return true;
}, 10, 2 );
// Test only: capture WhatsApp API calls instead of sending them.
add_filter( 'pre_http_request', function ( $pre, $args, $url ) {
	if ( preg_match( '#graph\.facebook\.com|api\.interakt\.ai|backend\.aisensy\.com#', $url ) ) {
		file_put_contents( WP_CONTENT_DIR . '/wa.log', wp_json_encode( array( 'url' => $url, 'headers' => $args['headers'], 'body' => json_decode( $args['body'], true ) ) ) . "\n", FILE_APPEND );
		return array( 'headers' => array(), 'body' => '{"messages":[{"id":"test"}]}', 'response' => array( 'code' => 200, 'message' => 'OK' ), 'cookies' => array(), 'filename' => null );
	}
	return $pre;
}, 10, 3 );
