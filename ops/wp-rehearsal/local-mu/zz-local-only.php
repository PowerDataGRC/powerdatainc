<?php
/**
 * Local rehearsal only (never deployed; mounted by ops/wp-rehearsal/compose.yaml).
 * Catches all mail in wp-content/mail.log instead of sending it.
 */
add_filter( 'pre_wp_mail', function ( $null, $atts ) {
	$line = sprintf( "[%s] To: %s | Subject: %s\n", gmdate( 'c' ), implode( ',', (array) $atts['to'] ), $atts['subject'] );
	file_put_contents( WP_CONTENT_DIR . '/mail.log', $line, FILE_APPEND );
	return true;
}, 10, 2 );

/*
 * Turnstile stub. Cloudflare's test secret answers without an "action", which the
 * theme rightly requires, so every local form would fail. Here a token of the form
 * "local-test:<action>" gets a successful answer for that action and host
 * "localhost"; any other token fails. The theme's own checks (action, hostname,
 * length) still run on the answer.
 */
add_filter( 'pre_http_request', function ( $pre, $args, $url ) {
	if ( 0 !== strpos( $url, 'https://challenges.cloudflare.com/turnstile/v0/siteverify' ) ) {
		return $pre;
	}
	$token = (string) ( $args['body']['response'] ?? '' );
	$ok    = 0 === strpos( $token, 'local-test:' );
	$body  = [ 'success' => $ok, 'hostname' => 'localhost', 'action' => $ok ? substr( $token, 11 ) : '', 'error-codes' => $ok ? [] : [ 'invalid-input-response' ] ];
	return [ 'headers' => [], 'body' => wp_json_encode( $body ), 'response' => [ 'code' => 200, 'message' => 'OK' ], 'cookies' => [], 'filename' => null ];
}, 10, 3 );
