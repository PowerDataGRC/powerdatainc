<?php
/**
 * Creates (or updates) the /cyber-insurance-readiness/ offer page (issue #27).
 *
 * Source of truth for the page body is ../page-cyber-insurance-readiness-blocks.html:
 * edit that file, then re-run this script. It also:
 *   - uploads offers/cyber-insurance-readiness.pdf to the Media Library (or
 *     refreshes the file if already uploaded) and points the page's
 *     "Download the one-page overview" links at the Media Library copy
 *   - sets the excerpt / AIOSEO title + meta description
 *   - sets the share card (assets/og-cyber-insurance-readiness.png) for
 *     both the theme fallback and AIOSEO
 *   - hides the default page title (the hero has its own H1)
 *
 * Run:  wp eval-file wp-content/themes/powerdata-theme/dev/create-cyber-insurance-readiness-page.php
 *       optional args: publish (publish a new page instead of saving a draft),
 *                      link-consulting (add the offer band to the live Consulting page)
 *       e.g. wp eval-file …/create-cyber-insurance-readiness-page.php publish link-consulting
 * New pages are created as drafts; re-runs keep the page's current status.
 */

if ( ! defined( 'ABSPATH' ) ) {
	echo "This file must be run via WP-CLI (wp eval-file ...).\n";
	exit( 1 );
}

require_once ABSPATH . 'wp-admin/includes/media.php';
require_once ABSPATH . 'wp-admin/includes/file.php';
require_once ABSPATH . 'wp-admin/includes/image.php';

$slug        = 'cyber-insurance-readiness';
$title       = 'Cyber Insurance Readiness Review';
$seo_title   = 'Cyber Insurance Readiness Review | PowerData Solutions';
$description = 'Check every answer on your cyber insurance application against how your systems actually work, and close the gaps before you sign. Book a 20-minute call.';
$share_card  = 'assets/og-cyber-insurance-readiness.png';
$theme_dir   = get_stylesheet_directory();
$theme_pdf   = '/wp-content/themes/powerdata-theme/offers/cyber-insurance-readiness.pdf';
$publish     = in_array( 'publish', (array) ( $args ?? [] ), true );

// ── Page body ────────────────────────────────────────────────────────────────
$source = $theme_dir . '/page-cyber-insurance-readiness-blocks.html';
if ( ! file_exists( $source ) ) {
	WP_CLI::error( 'page-cyber-insurance-readiness-blocks.html not found in the theme.' );
}
// Drop the developer header comment at the top of the file.
$content = preg_replace( '/\A\s*<!-- =+.*?=+ -->\s*/s', '', file_get_contents( $source ) );

// ── One-pager PDF → Media Library ────────────────────────────────────────────
$pdf_path = $theme_dir . '/offers/cyber-insurance-readiness.pdf';
$pdf_url  = '';
if ( ! file_exists( $pdf_path ) ) {
	WP_CLI::warning( 'offers/cyber-insurance-readiness.pdf missing (run node offers/render.js) — keeping the theme link.' );
} else {
	$existing = get_posts( [
		'post_type'   => 'attachment',
		'post_status' => 'inherit',
		'meta_key'    => '_pd_onepager',
		'meta_value'  => $slug,
		'numberposts' => 1,
	] );

	if ( $existing ) {
		$att_id = $existing[0]->ID;
		copy( $pdf_path, get_attached_file( $att_id ) ); // refresh the file in place, same URL
		WP_CLI::log( "One-pager already in the Media Library (ID $att_id) — file refreshed." );
	} else {
		$upload_dir = wp_upload_dir();
		$tmp        = $upload_dir['path'] . '/powerdata-cyber-insurance-readiness-review.pdf';
		copy( $pdf_path, $tmp );
		$att_id = media_handle_sideload(
			[ 'name' => basename( $tmp ), 'tmp_name' => $tmp ],
			0,
			'PowerData — Cyber Insurance Readiness Review (one-page overview)'
		);
		if ( is_wp_error( $att_id ) ) {
			@unlink( $tmp );
			WP_CLI::warning( 'PDF upload failed: ' . $att_id->get_error_message() . ' — keeping the theme link.' );
			$att_id = 0;
		} else {
			update_post_meta( $att_id, '_pd_onepager', $slug );
			WP_CLI::log( "Uploaded the one-pager (attachment ID $att_id)." );
		}
	}

	if ( $att_id ) {
		$pdf_url = wp_get_attachment_url( $att_id );
		$content = str_replace( $theme_pdf, wp_make_link_relative( $pdf_url ), $content );
	}
}

// ── Create / update the page ─────────────────────────────────────────────────
// No user is logged in under WP-CLI, so KSES would strip the page's <style>,
// <form> and <input> tags on save. This is trusted, version-controlled markup.
kses_remove_filters();

$page    = get_page_by_path( $slug, OBJECT, 'page' );
$postarr = [
	'post_type'    => 'page',
	'post_title'   => $title,
	'post_name'    => $slug,
	'post_content' => $content,
	'post_excerpt' => $description,
];

if ( $page ) {
	$postarr['ID'] = $page->ID;
	$page_id       = wp_update_post( wp_slash( $postarr ), true );
	$verb          = 'Updated';
} else {
	$postarr['post_status'] = $publish ? 'publish' : 'draft';
	$page_id                = wp_insert_post( wp_slash( $postarr ), true );
	$verb                   = 'Created';
}

if ( is_wp_error( $page_id ) ) {
	WP_CLI::error( $page_id->get_error_message() );
}

update_post_meta( $page_id, '_pd_hide_title', '1' );
update_post_meta( $page_id, '_pd_share_image', $share_card );

// ── All in One SEO (title, description, share image) ────────────────────────
if ( class_exists( '\AIOSEO\Plugin\Common\Models\Post' ) ) {
	try {
		$card_url = get_stylesheet_directory_uri() . '/' . $share_card;
		$seo      = \AIOSEO\Plugin\Common\Models\Post::getPost( $page_id );
		$seo->post_id             = $page_id;
		$seo->title               = $seo_title;
		$seo->description         = $description;
		$seo->og_title            = $title;
		$seo->og_description      = $description;
		$seo->og_image_type       = 'custom_image';
		$seo->og_image_custom_url = $card_url;
		$seo->og_image_width      = 1200;
		$seo->og_image_height     = 627;
		$seo->twitter_use_og      = true;
		$seo->save();
		WP_CLI::log( 'AIOSEO title, description and share image set.' );
	} catch ( \Throwable $e ) {
		WP_CLI::warning( 'Could not set AIOSEO fields (' . $e->getMessage() . '). Set them in the page editor: title "' . $seo_title . '", description as in this script.' );
	}
} else {
	WP_CLI::log( 'AIOSEO not active — the theme prints OG tags from the excerpt and share card.' );
}

// ── Optional: add the offer band to the live Consulting page ─────────────────
// "link-consulting" copies the CYBER INSURANCE READINESS band from
// ../page-consulting-blocks.html into the Consulting page, just above
// "How we work", unless the page already links here.
if ( in_array( 'link-consulting', (array) ( $args ?? [] ), true ) ) {
	$consulting = get_page_by_path( 'consulting', OBJECT, 'page' );
	$ref        = file_get_contents( $theme_dir . '/page-consulting-blocks.html' );
	$marker     = '<!-- HOW WE WORK';
	if ( ! $consulting ) {
		WP_CLI::warning( 'No page with slug "consulting" — skipped.' );
	} elseif ( false !== strpos( $consulting->post_content, '/cyber-insurance-readiness/' ) ) {
		WP_CLI::log( 'Consulting page already links to the offer — left as is.' );
	} elseif ( ! preg_match( '/<!-- CYBER INSURANCE READINESS.*?<!-- \/wp:html -->\s*/s', $ref, $band ) ) {
		WP_CLI::warning( 'Band not found in page-consulting-blocks.html — skipped.' );
	} elseif ( false === strpos( $consulting->post_content, $marker ) ) {
		WP_CLI::warning( 'Live Consulting page has no "HOW WE WORK" section marker — paste the band from page-consulting-blocks.html by hand.' );
	} else {
		$pos     = strpos( $consulting->post_content, $marker );
		$updated = substr_replace( $consulting->post_content, $band[0], $pos, 0 );
		$res     = wp_update_post( wp_slash( [ 'ID' => $consulting->ID, 'post_content' => $updated ] ), true );
		is_wp_error( $res )
			? WP_CLI::warning( 'Consulting page update failed: ' . $res->get_error_message() )
			: WP_CLI::log( 'Added the offer band to the Consulting page.' );
	}
}

WP_CLI::success( sprintf(
	'%s "%s" (ID %d, status %s): %s%s',
	$verb,
	$title,
	$page_id,
	get_post_status( $page_id ),
	get_permalink( $page_id ),
	$pdf_url ? "\n  One-pager: $pdf_url" : ''
) );
if ( ! defined( 'POWERDATA_BOOKINGS_URL' ) ) {
	WP_CLI::warning( "POWERDATA_BOOKINGS_URL isn't defined in wp-config.php — the \"Book a 20-minute call\" buttons jump to the page's question form until it is." );
}
