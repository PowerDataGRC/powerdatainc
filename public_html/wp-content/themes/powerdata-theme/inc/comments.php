<?php
/**
 * Article comments: Cloudflare Turnstile spam protection (issue #33).
 *
 * - The comment form (../comments.php) gets a Turnstile widget above the
 *   submit button, for visitors who aren't logged in.
 * - Every new comment from a visitor who isn't logged in must carry a valid
 *   Turnstile token, or it's rejected before it reaches the database. This
 *   runs on preprocess_comment, so it also stops bots posting straight to
 *   wp-comments-post.php, and pingback/trackback spam (those can't pass a
 *   challenge, so they're effectively turned off).
 * - Logged-in users (editors replying from the dashboard, for example) skip
 *   the challenge.
 *
 * Keys: CF_TURNSTILE_SITE_KEY / CF_TURNSTILE_SECRET_KEY in wp-config.php, the
 * same as the contact forms. Without them every visitor comment is rejected
 * (fail closed) and the form shows a warning to admins.
 *
 * @package PowerData
 */

// Website field invites link spam and nobody needs it here.
add_filter( 'comment_form_default_fields', function ( $fields ) {
	unset( $fields['url'] );
	if ( isset( $fields['cookies'] ) ) { // WordPress's text still mentions the website field
		$fields['cookies'] = str_replace( 'name, email, and website', 'name and email', $fields['cookies'] );
	}
	return $fields;
} );

// Widget just above the submit button.
add_filter( 'comment_form_submit_field', function ( $submit_field ) {
	if ( is_user_logged_in() ) {
		return $submit_field;
	}
	return '<div class="pd-comment-turnstile">' . powerdata_turnstile_widget( [ 'action' => 'comment' ] ) . '</div>' . $submit_field;
} );

add_filter( 'preprocess_comment', 'powerdata_comment_require_turnstile', 1 );
function powerdata_comment_require_turnstile( $commentdata ) {
	if ( is_user_logged_in() ) {
		return $commentdata;
	}

	$token = isset( $_POST['cf-turnstile-response'] ) ? sanitize_text_field( wp_unslash( $_POST['cf-turnstile-response'] ) ) : '';
	if ( powerdata_verify_turnstile( $token, 'comment' ) ) {
		return $commentdata;
	}

	$type = $commentdata['comment_type'] ?? '';
	if ( in_array( $type, [ 'pingback', 'trackback' ], true ) ) {
		// No form, no challenge: refuse quietly.
		wp_die( esc_html__( 'Pingbacks and trackbacks are not accepted.', 'powerdata-theme' ), '', [ 'response' => 403 ] );
	}

	wp_die(
		esc_html__( 'We couldn’t confirm you’re human, so your comment wasn’t posted. Go back, complete the verification above the “Post comment” button, and try again.', 'powerdata-theme' ),
		esc_html__( 'Comment not posted', 'powerdata-theme' ),
		[ 'response' => 403, 'back_link' => true ]
	);
}
