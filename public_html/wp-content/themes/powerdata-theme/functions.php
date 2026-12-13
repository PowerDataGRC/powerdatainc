<?php
/**
 * PowerData Theme — functions.php
 * Genesis child theme for powerdatainc.com
 *
 * @package PowerData
 */

// ── 1. CONSTANTS ─────────────────────────────────────────────────────────────
define( 'POWERDATA_VERSION',   '1.3.1' );
define( 'POWERDATA_DIR',       get_stylesheet_directory() );
define( 'POWERDATA_URI',       get_stylesheet_directory_uri() );
define( 'POWERDATA_SITE_NAME', 'PowerData Solutions Inc.' );
define( 'POWERDATA_SITE_URL',  'https://powerdatainc.com' );

// ── 1b. PORTAL SUBDOMAIN REDIRECT WHITELIST ──────────────────────────────────
// wp_safe_redirect() blocks cross-subdomain redirects by default.
// Allow WP login to redirect back to admin.powerdatainc.com after authentication.
add_filter( 'allowed_redirect_hosts', function ( $hosts ) {
    $hosts[] = 'admin.powerdatainc.com';
    $hosts[] = 'portal.powerdatainc.com';
    return $hosts;
} );

// ── 1c. PORTAL CRON ──────────────────────────────────────────────────────────
$_pd_cron = ABSPATH . 'portal/pd-portal-cron.php';
if ( file_exists( $_pd_cron ) ) {
    require_once $_pd_cron;
}
unset( $_pd_cron );

// ── 1d. ARTICLE STATUS TAXONOMY (Archive / Unarchive) ────────────────────────
require_once POWERDATA_DIR . '/inc/taxonomies.php';
require_once POWERDATA_DIR . '/inc/queries.php';

// ── 1e. ARTICLE RENDER (single.php + page-article.php share this) ───────────
require_once POWERDATA_DIR . '/inc/article-render.php';

// ── 1f. URL MIGRATION REDIRECTS (old root-level post URLs) ───────────────────
require_once POWERDATA_DIR . '/inc/redirects.php';

// ── 1g. SHORTCODES ────────────────────────────────────────────────────────────
require_once POWERDATA_DIR . '/inc/shortcodes.php';

// ── 1h. ARTICLE COVER IMAGES ──────────────────────────────────────────────────
require_once POWERDATA_DIR . '/inc/covers.php';

// ── 1i. ARTICLE COMMENTS (Turnstile spam protection) ─────────────────────────
require_once POWERDATA_DIR . '/inc/comments.php';

// ── 2. GENESIS SETUP ─────────────────────────────────────────────────────────
add_action( 'genesis_setup', 'powerdata_genesis_setup', 15 );
function powerdata_genesis_setup() {

	// Support for custom logo
	add_theme_support( 'custom-logo', [
		'height'      => 74,
		'width'       => 394,
		'flex-height' => true,
		'flex-width'  => true,
		'header-text' => [ '.site-title', '.site-description' ],
	] );

	// HTML5 markup
	add_theme_support( 'html5', [
		'search-form', 'comment-form', 'comment-list',
		'gallery', 'caption', 'style', 'script',
	] );

	// Remove Genesis layout options we don't need
	genesis_unregister_layout( 'content-sidebar' );
	genesis_unregister_layout( 'sidebar-content' );
	genesis_unregister_layout( 'content-sidebar-sidebar' );
	genesis_unregister_layout( 'sidebar-content-sidebar' );
	genesis_unregister_layout( 'sidebar-sidebar-content' );

	// Default layout: full width
	add_theme_support( 'genesis-full-width-content' );

	// Structural wrap
	add_theme_support( 'genesis-structural-wrap', [
		'header', 'menu-primary', 'menu-secondary', 'footer-widgets', 'footer',
	] );

	// Remove the Altitude Pro / Genesis default breadcrumbs
	remove_action( 'genesis_before_loop', 'genesis_do_breadcrumbs' );

	// Force full-width layout site-wide. Using genesis_site_layout (not
	// genesis_pre_get_option_site_layout) so it overrides any per-page
	// _genesis_layout post meta that may have been saved by a previous theme.
	add_filter( 'genesis_site_layout', '__genesis_return_full_width_content' );

	// Move primary nav inside the header so logo and links share one bar.
	// Must run here (genesis_setup priority 15), AFTER Genesis has registered
	// genesis_do_nav on genesis_after_header during genesis_init.
	remove_action( 'genesis_after_header', 'genesis_do_nav' );
	add_action( 'genesis_header', 'genesis_do_nav', 12 );

	// Only register primary nav — disables the secondary nav menu and prevents
	// any old secondary/social menu widgets from rendering below the header.
	add_theme_support( 'genesis-menus', [ 'primary' => __( 'Primary Navigation', 'powerdata-theme' ) ] );
}

// Deregister the Genesis header-right sidebar so old social-link widgets
// from a previous theme don't appear in the header area.
add_action( 'widgets_init', function () {
	unregister_sidebar( 'header-right' );
}, 20 );

// ── 3. ENQUEUE STYLES & SCRIPTS ──────────────────────────────────────────────
// Genesis would enqueue this theme's style.css a second time (handle
// "powerdata-theme"); powerdata_enqueue_assets() below already loads it.
// Genesis adds that hook when the parent theme loads, after this file, so
// remove it once both themes are set up.
add_action( 'after_setup_theme', function () {
	remove_action( 'genesis_meta', 'genesis_load_stylesheet' );
} );

// Preload the heading font (Latin subset). The largest text on most pages
// is a heading, so it then draws once, in its final font, instead of
// swapping and re-laying out the page. Measured on throttled mobile:
// blocking time ~280 ms → ~35 ms, no layout shift. Preloading the body
// font as well made first paint slower without further gain. See style.css §2.
add_action( 'wp_head', function () {
	printf(
		'<link rel="preload" href="%s" as="font" type="font/woff2" crossorigin>' . "\n",
		esc_url( POWERDATA_URI . '/assets/fonts/schibsted-grotesk-normal-latin-var.woff2' )
	);
}, 2 );

add_action( 'wp_enqueue_scripts', 'powerdata_enqueue_assets' );
function powerdata_enqueue_assets() {

	// Fonts are self-hosted: @font-face rules at the top of style.css.

	// Genesis parent stylesheet (required)
	wp_enqueue_style(
		'genesis-style',
		get_template_directory_uri() . '/style.css',
		[],
		POWERDATA_VERSION
	);

	// Child theme stylesheet (after the Genesis parent styles)
	wp_enqueue_style(
		'powerdata-style',
		POWERDATA_URI . '/style.css',
		[ 'genesis-style' ],
		POWERDATA_VERSION
	);

	// Site JS (scroll reveal + mobile nav)
	wp_enqueue_script(
		'powerdata-site',
		POWERDATA_URI . '/assets/site.js',
		[],
		POWERDATA_VERSION,
		true
	);

	// Threaded replies move the comment form under the comment being answered.
	if ( is_singular( 'post' ) && comments_open() && get_option( 'thread_comments' ) ) {
		wp_enqueue_script( 'comment-reply' );
	}

	// Cloudflare Turnstile — load on pages/posts that have a contact/enroll form
	if ( powerdata_page_has_form() ) {
		wp_enqueue_script(
			'cf-turnstile',
			'https://challenges.cloudflare.com/turnstile/v0/api.js',
			[],
			null,
			true  // load in footer
		);
	}
}

/**
 * Decide which pages need Turnstile.
 * Checks for pages with slugs: home, consulting, training, contact,
 * or any page/post that has the [turnstile] shortcode in content.
 */
function powerdata_page_has_form() {
	if ( is_front_page() || is_home() ) return true;
	if ( is_page( [ 'consulting', 'training', 'contact' ] ) ) return true;
	global $post;
	if ( $post && has_shortcode( $post->post_content, 'pd_turnstile' ) ) return true;
	// Article comment form (inc/comments.php); logged-in users skip the challenge.
	if ( is_singular( 'post' ) && comments_open() && ! is_user_logged_in() ) return true;
	return false;
}

// ── 4. CLOUDFLARE TURNSTILE SHORTCODE ────────────────────────────────────────
/**
 * Usage in any Gutenberg HTML block or Classic block:
 *   [pd_turnstile]
 *
 * The site key is stored in wp-config.php or options table.
 * Add this to wp-config.php:
 *   define( 'CF_TURNSTILE_SITE_KEY',   'YOUR_SITE_KEY_HERE' );
 *   define( 'CF_TURNSTILE_SECRET_KEY', 'YOUR_SECRET_KEY_HERE' );
 */
add_shortcode( 'pd_turnstile', 'powerdata_turnstile_widget' );
function powerdata_turnstile_widget( $atts ) {
	$atts = shortcode_atts( [
		'theme'   => 'light',
		'size'    => 'normal',
		'action'  => '',
	], $atts, 'pd_turnstile' );

	$site_key = defined( 'CF_TURNSTILE_SITE_KEY' ) ? CF_TURNSTILE_SITE_KEY : get_option( 'cf_turnstile_site_key', '' );

	if ( empty( $site_key ) ) {
		if ( current_user_can( 'manage_options' ) ) {
			return '<p style="color:red;font-size:13px;">⚠ Turnstile: add CF_TURNSTILE_SITE_KEY to wp-config.php</p>';
		}
		return '';
	}

	return sprintf(
		'<div class="cf-turnstile" data-sitekey="%s" data-theme="%s" data-size="%s"%s></div>',
		esc_attr( $site_key ),
		esc_attr( $atts['theme'] ),
		esc_attr( $atts['size'] ),
		$atts['action'] ? ' data-action="' . esc_attr( $atts['action'] ) . '"' : ''
	);
}

/**
 * Server-side Turnstile verification (canonical siteverify, issue #38).
 *
 *   if ( ! powerdata_verify_turnstile( $token, 'contact' ) ) { ...reject... }
 *
 * Passes only when Cloudflare confirms the token AND it was issued by a
 * widget with the expected data-action AND on an allowed hostname. Tokens
 * are single-use: a second check of the same token fails.
 *
 * Allowed hostnames: CF_TURNSTILE_HOSTNAMES in wp-config.php (comma-separated),
 * or by default this site's own host (and its www./bare twin). So production
 * accepts powerdatainc.com, staging accepts staging.powerdatainc.com, and a
 * local copy accepts its local host — never each other's.
 *
 * Fails closed: no secret, no token, a network error or any mismatch → false.
 */
function powerdata_verify_turnstile( $token, $expected_action = '' ) {
	$secret = defined( 'CF_TURNSTILE_SECRET_KEY' ) ? CF_TURNSTILE_SECRET_KEY : get_option( 'cf_turnstile_secret_key', '' );

	if ( empty( $secret ) || ! is_string( $token ) || '' === $token || strlen( $token ) > 2048 ) {
		return false;
	}

	$response = wp_remote_post(
		'https://challenges.cloudflare.com/turnstile/v0/siteverify',
		[
			'timeout' => 10,
			'body'    => [
				'secret'   => $secret,
				'response' => $token,
				'remoteip' => powerdata_turnstile_client_ip(),
			],
		]
	);

	if ( is_wp_error( $response ) || 200 !== (int) wp_remote_retrieve_response_code( $response ) ) {
		return false;
	}

	$result = json_decode( wp_remote_retrieve_body( $response ), true );
	if ( ! is_array( $result ) || true !== ( $result['success'] ?? false ) ) {
		return false;
	}
	if ( '' !== $expected_action && ( $result['action'] ?? '' ) !== $expected_action ) {
		return false;
	}
	return in_array( strtolower( (string) ( $result['hostname'] ?? '' ) ), powerdata_turnstile_hostnames(), true );
}

/** Hostnames a Turnstile token may come from (see powerdata_verify_turnstile()). */
function powerdata_turnstile_hostnames() {
	if ( defined( 'CF_TURNSTILE_HOSTNAMES' ) && CF_TURNSTILE_HOSTNAMES ) {
		$hosts = explode( ',', CF_TURNSTILE_HOSTNAMES );
	} else {
		$host  = (string) wp_parse_url( home_url(), PHP_URL_HOST );
		$twin  = 0 === strpos( $host, 'www.' ) ? substr( $host, 4 ) : 'www.' . $host;
		$hosts = [ $host, $twin ];
	}
	return array_values( array_filter( array_map( function ( $h ) {
		return strtolower( trim( $h ) );
	}, $hosts ) ) );
}

/**
 * Visitor IP for siteverify (optional hint). REMOTE_ADDR only: the site isn't
 * behind Cloudflare's proxy, so a CF-Connecting-IP header could be forged.
 */
function powerdata_turnstile_client_ip() {
	$ip = isset( $_SERVER['REMOTE_ADDR'] ) ? trim( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
	return filter_var( $ip, FILTER_VALIDATE_IP ) ? $ip : '';
}

// ── 5. AJAX FORM HANDLERS ─────────────────────────────────────────────────────
/**
 * Contact form handler (homepage #contact section).
 * Called via fetch('/wp-admin/admin-ajax.php', { method:'POST', body: formData })
 */
add_action( 'wp_ajax_nopriv_pd_contact_form', 'powerdata_handle_contact_form' );
add_action( 'wp_ajax_pd_contact_form',        'powerdata_handle_contact_form' );
function powerdata_handle_contact_form() {
	check_ajax_referer( 'pd_contact_nonce', 'nonce' );

	// Turnstile check
	$token = sanitize_text_field( wp_unslash( $_POST['cf-turnstile-response'] ?? '' ) );
	if ( ! powerdata_verify_turnstile( $token, 'contact' ) ) {
		wp_send_json_error( [ 'message' => 'Human verification failed. Please try again.' ] );
	}

	$name    = sanitize_text_field( $_POST['pd_name']    ?? '' );
	$email   = sanitize_email(      $_POST['pd_email']   ?? '' );
	$message = sanitize_textarea_field( $_POST['pd_message'] ?? '' );
	// Optional hidden field set by offer pages, e.g. "Cyber Insurance Readiness Review".
	$topic   = sanitize_text_field( $_POST['pd_topic'] ?? '' );

	if ( empty( $name ) || ! is_email( $email ) || empty( $message ) ) {
		wp_send_json_error( [ 'message' => 'Please fill in all required fields.' ] );
	}

	$to      = POWERDATA_MAIL_TO;
	$subject = $topic
		? 'PowerData — ' . $topic . ' question from ' . $name
		: 'PowerData — New consultation request from ' . $name;
	$body    = "Name: {$name}\nEmail: {$email}\n"
		. ( $topic ? "Topic: {$topic}\n" : '' )
		. "\nMessage:\n{$message}";
	$headers = [
		'Content-Type: text/plain; charset=UTF-8',
		'From: PowerData Website <' . POWERDATA_MAIL_FROM . '>',
		'Reply-To: ' . $name . ' <' . $email . '>',
	];

	$sent = wp_mail( $to, $subject, $body, $headers );

	if ( $sent ) {
		wp_send_json_success( [ 'message' => "Thanks — we'll be in touch within one business day." ] );
	} else {
		wp_send_json_error( [ 'message' => 'Sorry, there was a problem sending your message. Please email us directly.' ] );
	}
}

/**
 * Training enrollment form handler.
 */
add_action( 'wp_ajax_nopriv_pd_enroll_form', 'powerdata_handle_enroll_form' );
add_action( 'wp_ajax_pd_enroll_form',        'powerdata_handle_enroll_form' );
function powerdata_handle_enroll_form() {
	check_ajax_referer( 'pd_enroll_nonce', 'nonce' );

	$token = sanitize_text_field( wp_unslash( $_POST['cf-turnstile-response'] ?? '' ) );
	if ( ! powerdata_verify_turnstile( $token, 'enroll' ) ) {
		wp_send_json_error( [ 'message' => 'Human verification failed. Please try again.' ] );
	}

	$name     = sanitize_text_field( $_POST['pd_name']     ?? '' );
	$email    = sanitize_email(      $_POST['pd_email']    ?? '' );
	$course   = sanitize_text_field( $_POST['pd_course']   ?? '' );
	$learners = sanitize_text_field( $_POST['pd_learners'] ?? '' );

	if ( empty( $name ) || ! is_email( $email ) ) {
		wp_send_json_error( [ 'message' => 'Please fill in your name and email.' ] );
	}

	$to      = POWERDATA_MAIL_TO;
	$subject = 'PowerData — New enrollment request: ' . $course;
	$body    = "Name: {$name}\nEmail: {$email}\nCourse: {$course}\nLearners: {$learners}";
	$headers = [
		'Content-Type: text/plain; charset=UTF-8',
		'From: PowerData Website <' . POWERDATA_MAIL_FROM . '>',
		'Reply-To: ' . $name . ' <' . $email . '>',
	];

	$sent = wp_mail( $to, $subject, $body, $headers );

	if ( $sent ) {
		wp_send_json_success( [ 'message' => "Thanks — we'll send enrollment details within one business day." ] );
	} else {
		wp_send_json_error( [ 'message' => 'Sorry, there was a problem. Please email us directly.' ] );
	}
}

// ── 5b. OUTBOUND SMTP ────────────────────────────────────────────────────────
// SendPulse SMTP, shared with priamtiv.com. The credentials are defined outside
// git in ~/priamtiv.wp-config-local.php (loaded by wp-config.php):
//   define( 'SENDPULSE_SMTP_USER', '...' );
//   define( 'SENDPULSE_SMTP_PASS', '...' );
// If port 465 is blocked, use ENCRYPTION_STARTTLS on port 587 (or 2525).
define( 'POWERDATA_MAIL_FROM', 'notalking@notify.priamtiv.com' ); // verified SendPulse sender
define( 'POWERDATA_MAIL_TO',   'letstalk@powerdatainc.com' );     // where form submissions go

add_action( 'phpmailer_init', 'powerdata_smtp_config' );
function powerdata_smtp_config( $phpmailer ) {
	$phpmailer->isSMTP();
	$phpmailer->Host       = 'smtp-pulse.com';
	$phpmailer->SMTPAuth   = true;
	$phpmailer->Username   = defined( 'SENDPULSE_SMTP_USER' ) ? SENDPULSE_SMTP_USER : '';
	$phpmailer->Password   = defined( 'SENDPULSE_SMTP_PASS' ) ? SENDPULSE_SMTP_PASS : '';
	$phpmailer->SMTPSecure = PHPMailer\PHPMailer\PHPMailer::ENCRYPTION_SMTPS;
	$phpmailer->Port       = 465;

	// Always send from the verified sender and keep the Return-Path on that
	// domain, never the visitor's address.
	$phpmailer->setFrom( POWERDATA_MAIL_FROM, $phpmailer->FromName, false );
	$phpmailer->Sender = POWERDATA_MAIL_FROM;
}

// ── 6. LOCALIZE AJAX DATA FOR JS ─────────────────────────────────────────────
add_action( 'wp_enqueue_scripts', 'powerdata_localize_ajax' );
function powerdata_localize_ajax() {
	wp_localize_script( 'powerdata-site', 'pdAjax', [
		'url'           => admin_url( 'admin-ajax.php' ),
		'contactNonce'  => wp_create_nonce( 'pd_contact_nonce' ),
		'enrollNonce'   => wp_create_nonce( 'pd_enroll_nonce' ),
	] );
}

// ── 7. JSON-LD STRUCTURED DATA ────────────────────────────────────────────────
add_action( 'wp_head', 'powerdata_json_ld', 5 );
function powerdata_json_ld() {
	$schema = [
		'@context' => 'https://schema.org',
		'@graph'   => [
			[
				'@type'  => 'Organization',
				'@id'    => POWERDATA_SITE_URL . '/#organization',
				'name'   => POWERDATA_SITE_NAME,
				'url'    => POWERDATA_SITE_URL,
				'logo'   => [
					'@type' => 'ImageObject',
					'url'    => POWERDATA_URI . '/assets/pd-logo-card.png',
					'width'  => 960,
					'height' => (int) ( @getimagesize( POWERDATA_DIR . '/assets/pd-logo-card.png' )[1] ?? 245 ),
				],
				'sameAs' => [
					'https://www.linkedin.com/company/powerdatasolutions/',
				],
				'contactPoint' => [
					'@type'       => 'ContactPoint',
					'contactType' => 'customer service',
					'url'         => POWERDATA_SITE_URL . '/#contact',
				],
				'description' => 'Practical training, product management consulting, and PRIAM — simple software for policies, risk, incidents, and assets. Built for small business owners.',
			],
			[
				'@type'           => 'WebSite',
				'@id'             => POWERDATA_SITE_URL . '/#website',
				'url'             => POWERDATA_SITE_URL,
				'name'            => POWERDATA_SITE_NAME,
				'publisher'       => [ '@id' => POWERDATA_SITE_URL . '/#organization' ],
				'potentialAction' => [
					'@type'       => 'SearchAction',
					'target'      => [
						'@type'       => 'EntryPoint',
						'urlTemplate' => POWERDATA_SITE_URL . '/?s={search_term_string}',
					],
					'query-input' => 'required name=search_term_string',
				],
			],
		],
	];

	// On individual pages, add WebPage schema
	if ( is_singular() ) {
		global $post;
		$schema['@graph'][] = [
			'@type'           => 'WebPage',
			'@id'             => get_permalink() . '#webpage',
			'url'             => get_permalink(),
			'name'            => wp_get_document_title(),
			'description'     => wp_strip_all_tags( get_the_excerpt( $post ) ),
			'isPartOf'        => [ '@id' => POWERDATA_SITE_URL . '/#website' ],
			'about'           => [ '@id' => POWERDATA_SITE_URL . '/#organization' ],
			'datePublished'   => get_the_date( 'c', $post ),
			'dateModified'    => get_the_modified_date( 'c', $post ),
			'inLanguage'      => 'en-US',
		];

		// Add Service schema on service pages
		if ( is_page( 'consulting' ) ) {
			$schema['@graph'][] = [
				'@type'       => 'Service',
				'@id'         => POWERDATA_SITE_URL . '/consulting/#service',
				'name'        => 'Product Management Consulting',
				'provider'    => [ '@id' => POWERDATA_SITE_URL . '/#organization' ],
				'description' => 'Business organization and planning, risk assessment, business continuity, and Microsoft 365 / Google Workspace setup for small businesses.',
				'areaServed'  => 'US',
				'url'         => POWERDATA_SITE_URL . '/consulting/',
				'serviceType' => 'Business Consulting',
			];
		}

		if ( is_page( 'cyber-insurance-readiness' ) ) {
			$schema['@graph'][] = [
				'@type'       => 'Service',
				'@id'         => POWERDATA_SITE_URL . '/cyber-insurance-readiness/#service',
				'name'        => 'Cyber Insurance Readiness Review',
				'provider'    => [ '@id' => POWERDATA_SITE_URL . '/#organization' ],
				'description' => 'An answer-by-answer check of a cyber insurance application or renewal questionnaire against how the organization\'s systems actually work, with a prioritized gap list and an evidence folder.',
				'areaServed'  => 'US',
				'url'         => POWERDATA_SITE_URL . '/cyber-insurance-readiness/',
				'serviceType' => 'Cybersecurity Consulting',
			];
		}

		if ( is_page( 'training' ) ) {
			$schema['@graph'][] = [
				'@type'       => 'Course',
				'@id'         => POWERDATA_SITE_URL . '/training/#course-cyber',
				'name'        => 'Cyber Security Awareness',
				'provider'    => [ '@id' => POWERDATA_SITE_URL . '/#organization' ],
				'description' => 'Cyber awareness training for non-technical small business teams. Covers phishing, passwords, safe browsing, and incident reporting.',
				'url'         => POWERDATA_SITE_URL . '/training/',
				'offers'      => [
					'@type'         => 'Offer',
					'price'         => '149.00',
					'priceCurrency' => 'USD',
					'category'      => 'per learner',
				],
			];
		}
	}

	echo '<script type="application/ld+json">' . wp_json_encode( $schema, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT ) . '</script>' . "\n";
}

// ── 8. SEO META TAGS (Open Graph + Twitter Card) ─────────────────────────────
// Share image (LinkedIn, Facebook, X), most specific first:
//   0. a page's own card, set in the _pd_share_image meta (offer pages)
//   1. the post's real Featured Image
//   2. its category cover as a 1200×627 card (covers/*-og.png — the same
//      cover the article page shows; see inc/covers.php)
//   3. the site-wide card, assets/og-default.png
// Both cards are built by covers/render (npm run render).
//
// All in One SEO prints its own OG/Twitter tags; when it's active the theme
// must not print a second set (LinkedIn picks between duplicates
// unpredictably). Instead we only swap in our image where AIOSEO's is
// missing or too small for a large preview card — e.g. its fallback to the
// 250×50 header logo, which LinkedIn upscales and crops.

/** @return array{0:string,1:int,2:int} [url, width, height] */
function powerdata_share_image() {
	if ( is_singular() ) {
		$post_id = get_queried_object_id();
		// Per-page card shipped with the theme, e.g. an offer page's 1200×627
		// PNG. Meta value is a theme-relative path (assets/og-….png).
		$card = (string) get_post_meta( $post_id, '_pd_share_image', true );
		if ( $card && file_exists( POWERDATA_DIR . '/' . ltrim( $card, '/' ) ) ) {
			return [ POWERDATA_URI . '/' . ltrim( $card, '/' ), 1200, 627 ];
		}
		if ( has_post_thumbnail( $post_id ) ) {
			$img = wp_get_attachment_image_src( get_post_thumbnail_id( $post_id ), 'large' );
			if ( $img ) {
				return [ $img[0], (int) $img[1], (int) $img[2] ];
			}
		}
		$cover = pd_cover_og_url( $post_id );
		if ( $cover ) {
			return [ $cover, 1200, 627 ];
		}
	}
	return [ POWERDATA_URI . '/assets/og-default.png', 1200, 627 ];
}

function powerdata_aioseo_active() {
	return defined( 'AIOSEO_VERSION' ) || function_exists( 'aioseo' );
}

/**
 * True when a share image can't make a good large preview: none at all, or
 * narrower than 600px (LinkedIn/Facebook then upscale + crop it). Width comes
 * from the tag when AIOSEO gives one, else from the Media Library.
 */
function powerdata_share_image_unusable( $url, $width = 0 ) {
	if ( ! $url ) {
		return true;
	}
	$width = (int) $width;
	if ( ! $width ) {
		$id   = attachment_url_to_postid( $url );
		$meta = $id ? wp_get_attachment_metadata( $id ) : null;
		$width = (int) ( $meta['width'] ?? 0 );
	}
	return $width > 0 && $width < 600;
}

add_filter( 'aioseo_facebook_tags', 'powerdata_aioseo_facebook_image' );
function powerdata_aioseo_facebook_image( $tags ) {
	if ( ! is_array( $tags ) || ! powerdata_share_image_unusable( $tags['og:image'] ?? '', $tags['og:image:width'] ?? 0 ) ) {
		return $tags;
	}
	[ $url, $w, $h ] = powerdata_share_image();
	$tags['og:image']            = $url;
	$tags['og:image:secure_url'] = is_ssl() ? $url : '';
	$tags['og:image:width']      = $w;
	$tags['og:image:height']     = $h;
	return $tags;
}

add_filter( 'aioseo_twitter_tags', 'powerdata_aioseo_twitter_image' );
function powerdata_aioseo_twitter_image( $tags ) {
	if ( ! is_array( $tags ) || ! powerdata_share_image_unusable( $tags['twitter:image'] ?? '' ) ) {
		return $tags;
	}
	$tags['twitter:image'] = powerdata_share_image()[0];
	return $tags;
}

// Fallback tags only when AIOSEO isn't running.
add_action( 'wp_head', 'powerdata_og_meta', 2 );
function powerdata_og_meta() {
	if ( powerdata_aioseo_active() ) {
		return;
	}
	global $post;

	$title       = wp_get_document_title();
	$description = get_bloginfo( 'description' );
	$url         = home_url( '/' );
	$type        = is_singular( 'post' ) ? 'article' : 'website';
	[ $image, $img_w, $img_h ] = powerdata_share_image();

	if ( is_singular() && $post ) {
		$description = wp_strip_all_tags( get_the_excerpt( $post ) ) ?: $description;
		$url         = get_permalink();
	}
	?>
<meta property="og:type"         content="<?php echo esc_attr( $type ); ?>">
<meta property="og:site_name"    content="<?php echo esc_attr( POWERDATA_SITE_NAME ); ?>">
<meta property="og:title"        content="<?php echo esc_attr( $title ); ?>">
<meta property="og:description"  content="<?php echo esc_attr( $description ); ?>">
<meta property="og:url"          content="<?php echo esc_url( $url ); ?>">
<meta property="og:image"        content="<?php echo esc_url( $image ); ?>">
<meta property="og:image:width"  content="<?php echo (int) $img_w; ?>">
<meta property="og:image:height" content="<?php echo (int) $img_h; ?>">
<meta name="twitter:card"        content="summary_large_image">
<meta name="twitter:title"       content="<?php echo esc_attr( $title ); ?>">
<meta name="twitter:description" content="<?php echo esc_attr( $description ); ?>">
<meta name="twitter:image"       content="<?php echo esc_url( $image ); ?>">
	<?php
}

// ── 9. REGISTER BLOCK PATTERNS ───────────────────────────────────────────────
add_action( 'init', 'powerdata_register_block_patterns' );
function powerdata_register_block_patterns() {

	register_block_pattern_category( 'powerdata', [
		'label' => 'PowerData',
	] );

	// Auto-load all .php files from the patterns directory
	$pattern_dir = POWERDATA_DIR . '/patterns';
	if ( is_dir( $pattern_dir ) ) {
		foreach ( glob( $pattern_dir . '/*.php' ) as $pattern_file ) {
			require $pattern_file;
		}
	}
}

// ── 10. TEMPLATE HELPERS ─────────────────────────────────────────────────────

/**
 * Estimate reading time in minutes.
 * Used in the article template (page-article.php).
 * Assumes ~200 words per minute average reading speed.
 *
 * @param  string $content Raw post content (may include HTML).
 * @return int             Minutes rounded up; 0 when content is empty.
 */
function pd_reading_time_minutes( $content ) {
	$words = str_word_count( wp_strip_all_tags( $content ) );
	return $words > 0 ? max( 1, (int) ceil( $words / 200 ) ) : 0;
}

// ── 10c. REMOVE SITEORIGIN PAGE BUILDER ──────────────────────────────────────
/**
 * Deactivate SiteOrigin Page Builder gracefully.
 * Once new pages are live, you can deactivate/delete the plugin from
 * Plugins > Installed Plugins. This filter prevents it from loading
 * its scripts on the front end in the meantime.
 */
add_action( 'wp_enqueue_scripts', 'powerdata_dequeue_siteorigin', 100 );
function powerdata_dequeue_siteorigin() {
	// SiteOrigin Page Builder scripts/styles
	wp_dequeue_script( 'siteorigin-panels-front-styles' );
	wp_dequeue_style(  'siteorigin-panels-front' );
	wp_dequeue_style(  'siteorigin-panels-front-flex' );
}

// ── 11. GENESIS HEADER / NAV TWEAKS ──────────────────────────────────────────
// Site logo: version-controlled files in assets/, built by dev/logo/build-logo.js
// from the designer's SVG. The header uses the compact version (no tagline,
// which would be ~6px tall at header size); the footer shows the full logo.
// The Customizer → Site Identity logo is no longer used.
function powerdata_logo_img( $variant = 'header' ) {
	$file = 'full' === $variant ? 'pd-logo.svg' : 'pd-logo-header.svg';
	// width/height attributes from the SVG's viewBox, so a rebuilt logo with
	// new proportions needs no code change (CSS sets the displayed height).
	[ $w, $h ] = [ 600, 100 ];
	$svg = @file_get_contents( POWERDATA_DIR . '/assets/' . $file, false, null, 0, 2048 );
	if ( $svg && preg_match( '/viewBox="[\d.\-]+ [\d.\-]+ ([\d.]+) ([\d.]+)"/', $svg, $m ) ) {
		[ $w, $h ] = [ (int) round( $m[1] ), (int) round( $m[2] ) ];
	}
	return sprintf(
		'<img class="pd-logo pd-logo-%1$s" src="%2$s" width="%3$d" height="%4$d" alt="%5$s">',
		esc_attr( $variant ),
		esc_url( POWERDATA_URI . '/assets/' . $file . '?v=' . POWERDATA_VERSION ),
		$w,
		$h,
		esc_attr( POWERDATA_SITE_NAME )
	);
}

// Site icon (browser tab, home-screen, Windows tile): also shipped with the
// theme, built by dev/logo/build-icon.js. Filtering get_site_icon_url makes
// WordPress print its usual icon tags (32, 180, 192, 270px) and serve
// /favicon.ico from these files; the Customizer "Site Icon" is ignored.
add_filter( 'get_site_icon_url', 'powerdata_site_icon_url', 10, 2 );
function powerdata_site_icon_url( $url, $size ) {
	foreach ( [ 32, 180, 192, 270, 512 ] as $s ) {
		if ( (int) $size <= $s ) {
			return POWERDATA_URI . "/assets/pd-site-icon-{$s}.png?v=" . POWERDATA_VERSION;
		}
	}
	return POWERDATA_URI . '/assets/pd-site-icon-512.png?v=' . POWERDATA_VERSION;
}

// Scalable version for browsers that support SVG icons; printed just before
// WordPress's PNG tags (wp_site_icon runs at wp_head priority 99).
add_action( 'wp_head', 'powerdata_svg_site_icon', 98 );
function powerdata_svg_site_icon() {
	printf( '<link rel="icon" href="%s" type="image/svg+xml" sizes="any">' . "\n", esc_url( POWERDATA_URI . '/assets/pd-site-icon.svg?v=' . POWERDATA_VERSION ) );
}

add_filter( 'genesis_seo_title', 'powerdata_custom_title_html', 10, 3 );
function powerdata_custom_title_html( $title, $inside, $wrap ) {
	return '<' . $wrap . ' class="site-title"><a class="pd-logo-link" href="' . esc_url( home_url( '/' ) ) . '" rel="home">' . powerdata_logo_img( 'header' ) . '</a></' . $wrap . '>';
}
remove_action( 'genesis_site_description', 'genesis_seo_site_description' );

// ── 11b. MOBILE NAVIGATION ────────────────────────────────────────────────
add_action( 'genesis_header', 'powerdata_mobile_nav_toggle', 13 );
function powerdata_mobile_nav_toggle() {
    ?>
    <button class="pd-nav-toggle" data-menu-toggle aria-expanded="false" aria-controls="pd-mobile-menu" aria-label="Open navigation">
        <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
            <line x1="3" y1="6" x2="21" y2="6"/><line x1="3" y1="12" x2="21" y2="12"/><line x1="3" y1="18" x2="21" y2="18"/>
        </svg>
    </button>
    <?php
}

add_action( 'genesis_after_header', 'powerdata_mobile_menu', 4 );
function powerdata_mobile_menu() {
    ?>
    <nav id="pd-mobile-menu" aria-label="Mobile navigation">
        <?php wp_nav_menu( [
            'theme_location' => 'primary',
            'container'      => false,
        ] ); ?>
        <a class="btn btn-primary" href="<?php echo esc_url( home_url( '/#contact' ) ); ?>" style="margin-top:16px;width:100%;justify-content:center;display:inline-flex;">Let's Talk →</a>
    </nav>
    <?php
}

// ── 11c. ANCHOR LINKS IN MENUS (About → /#about, Let's Talk → /#contact) ───
// WordPress drops the #fragment when it decides which menu item is current,
// so on the home page every "/#…" item matched the home URL and all of them
// were highlighted at once. Anchor items are never "current" server-side;
// site.js highlights the one matching location.hash instead.
add_filter( 'nav_menu_css_class', 'powerdata_nav_anchor_item_classes', 10, 2 );
function powerdata_nav_anchor_item_classes( $classes, $item ) {
	if ( false === strpos( (string) $item->url, '#' ) ) {
		return $classes;
	}
	$classes   = array_diff( (array) $classes, [
		'current-menu-item',
		'current_page_item',
		'current-menu-parent',
		'current_page_parent',
		'current-menu-ancestor',
		'current_page_ancestor',
	] );
	$classes[] = 'pd-anchor-item';
	return $classes;
}

add_filter( 'nav_menu_link_attributes', 'powerdata_nav_anchor_link_attributes', 10, 2 );
function powerdata_nav_anchor_link_attributes( $atts, $item ) {
	if ( false !== strpos( (string) $item->url, '#' ) ) {
		unset( $atts['aria-current'] );
	}
	return $atts;
}

// ── 12. REMOVE GENESIS FEATURES WE DON'T USE ────────────────────────────────
remove_action( 'genesis_before_loop', 'genesis_do_breadcrumbs' );
add_filter( 'genesis_footer_backtotop_text', '__return_empty_string' );
add_filter( 'genesis_footer_creds_text',     '__return_empty_string' );
remove_action( 'genesis_footer', 'genesis_footer_markup_open', 5 );
remove_action( 'genesis_footer', 'genesis_do_footer' );
remove_action( 'genesis_footer', 'genesis_footer_markup_close', 15 );

// Add custom footer
add_action( 'genesis_footer', 'powerdata_custom_footer', 10 );
function powerdata_custom_footer() {
	?>
	<footer class="site-footer" itemscope itemtype="https://schema.org/WPFooter">
		<div class="pd-wrap">
			<div class="pd-footer-top">
				<div>
					<div style="margin-bottom:16px;">
						<a class="pd-logo-link" href="<?php echo esc_url( home_url( '/' ) ); ?>"><?php echo powerdata_logo_img( 'full' ); ?></a>
					</div>
					<p class="pd-foot-desc">Practical cyber protection training, business planning consulting, and PRIAM — simple software for policies, risk, incidents, and assets. Built for small business owners.</p>
				</div>
				<div>
					<h5>Offerings</h5>
					<ul>
						<li><a href="<?php echo home_url( '/training/' ); ?>">Training</a></li>
						<li><a href="<?php echo home_url( '/consulting/' ); ?>">Consulting</a></li>
						<li><a href="<?php echo home_url( '/cyber-insurance-readiness/' ); ?>">Cyber Insurance Readiness</a></li>
						<li><a href="<?php echo home_url( '/priam/' ); ?>">PRIAM Platform</a></li>
					</ul>
				</div>
				<div>
					<h5>Company</h5>
					<ul>
						<li><a href="<?php echo home_url( '/#about' ); ?>">About</a></li>
						<li><a href="<?php echo home_url( '/#articles' ); ?>">Articles</a></li>
						<li><a href="<?php echo home_url( '/#contact' ); ?>">Let's Talk</a></li>
						<li><a href="https://www.linkedin.com/company/powerdatasolutions/" target="_blank" rel="noopener">LinkedIn ↗</a></li>
					</ul>
				</div>
				<div>
					<h5>PRIAM</h5>
					<ul>
						<li><a href="<?php echo home_url( '/priam/' ); ?>">Overview</a></li>
						<li><a href="https://priamtiv.com" target="_blank" rel="noopener">priamtiv.com ↗</a></li>
						<li><a href="https://priamtiv.com/hello" target="_blank" rel="noopener">Book a walkthrough ↗</a></li>
					</ul>
				</div>
			</div>
			<div class="pd-footer-bottom">
				<span>© <?php echo esc_html( date( 'Y' ) ); ?> PowerData Solutions Inc. All rights reserved.</span>
				<div class="links">
					<a href="https://priamtiv.com/privacy-policy" target="_blank" rel="noopener">Privacy</a>
					<a href="https://priamtiv.com/terms" target="_blank" rel="noopener">Terms</a>
				</div>
			</div>
		</div>
	</footer>
	<?php
}

// ── 13. GUTENBERG / BLOCK EDITOR SUPPORT ─────────────────────────────────────
add_theme_support( 'align-wide' );
add_theme_support( 'editor-styles' );
add_theme_support( 'responsive-embeds' );
add_theme_support( 'wp-block-styles' );

// Load editor styles that mirror front-end
add_editor_style( 'assets/editor-style.css' );

// Remove inline block CSS that conflicts with our design system
add_filter( 'should_load_separate_core_block_assets', '__return_false' );

// ── 14. HIDE PAGE TITLE OPTION ────────────────────────────────────────────────
add_action( 'add_meta_boxes', 'powerdata_add_page_options_box' );
function powerdata_add_page_options_box() {
	add_meta_box(
		'powerdata-page-options',
		'Page Options',
		'powerdata_page_options_html',
		[ 'page', 'post' ],
		'side',
		'default'
	);
}

function powerdata_page_options_html( $post ) {
	wp_nonce_field( 'powerdata_page_options', 'powerdata_page_options_nonce' );
	$hide = get_post_meta( $post->ID, '_pd_hide_title', true );
	echo '<label style="display:flex;align-items:center;gap:8px;font-size:13px;">';
	echo '<input type="checkbox" name="pd_hide_title" value="1" ' . checked( $hide, '1', false ) . '>';
	echo 'Hide page title</label>';
}

add_action( 'save_post', 'powerdata_save_page_options' );
function powerdata_save_page_options( $post_id ) {
	if ( ! isset( $_POST['powerdata_page_options_nonce'] ) ) return;
	if ( ! wp_verify_nonce( $_POST['powerdata_page_options_nonce'], 'powerdata_page_options' ) ) return;
	if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) return;
	if ( ! current_user_can( 'edit_post', $post_id ) ) return;

	update_post_meta( $post_id, '_pd_hide_title', isset( $_POST['pd_hide_title'] ) ? '1' : '' );
}

add_filter( 'genesis_post_title_output', 'powerdata_maybe_hide_title' );
function powerdata_maybe_hide_title( $title ) {
	if ( get_post_meta( get_the_ID(), '_pd_hide_title', true ) ) {
		return '';
	}
	return $title;
}
