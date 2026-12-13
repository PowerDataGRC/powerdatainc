<?php
/**
 * Rebuilds the article "Cybersecurity Plan for Small Businesses"
 * (/articles/cybersecurity-interactive-plan-for-small-businesses/) with core
 * blocks only, so Genesis Blocks and The Icon Block can be retired before the
 * WordPress 7.2 upgrade (issue #34).
 *
 * Source of truth for the body: ../article-cybersecurity-plan-blocks.html.
 * Only the body changes. Title, slug, date, categories, excerpt, SEO fields
 * and comments stay as they are.
 *
 * Run from ~/domains/powerdatainc.com/public_html:
 *   wp eval-file wp-content/themes/powerdata-theme/dev/rebuild-cybersecurity-plan-article.php
 *       (no argument = check only: changes nothing; lists every post, page or
 *        reusable block, in any status, that still uses either plugin)
 *   … rebuild-cybersecurity-plan-article.php apply
 *       (saves the current body in the post's private meta, then replaces it)
 *   … rebuild-cybersecurity-plan-article.php restore
 *       (puts the body saved by "apply" back)
 */

if ( ! defined( 'ABSPATH' ) || ! class_exists( 'WP_CLI' ) ) {
	echo "This file must be run via WP-CLI (wp eval-file ...).\n";
	exit( 1 );
}

$slug       = 'cybersecurity-interactive-plan-for-small-businesses';
$backup_key = '_pd_body_before_core_rebuild';
$mode       = ( (array) ( $args ?? [] ) )[0] ?? 'check';
$plugin_re  = '#<!-- wp:(genesis-blocks/|outermost/icon-block)#';

if ( ! in_array( $mode, [ 'check', 'apply', 'restore' ], true ) ) {
	WP_CLI::error( "Unknown argument \"$mode\". Use no argument (check), apply or restore." );
}

$post = get_page_by_path( $slug, OBJECT, 'post' );
if ( ! $post ) {
	WP_CLI::error( "No post with slug \"$slug\"." );
}

// ── New body ─────────────────────────────────────────────────────────────────
$source = get_stylesheet_directory() . '/article-cybersecurity-plan-blocks.html';
if ( ! file_exists( $source ) ) {
	WP_CLI::error( 'article-cybersecurity-plan-blocks.html not found in the theme. Deploy the theme first.' );
}
$new = trim( preg_replace( '/\A\s*<!-- =+.*?=+ -->\s*/s', '', file_get_contents( $source ) ) ) . "\n";

// Every block must be a registered core block, and none may come from either plugin.
$unknown = [];
$walk    = function ( $blocks ) use ( &$walk, &$unknown ) {
	foreach ( $blocks as $b ) {
		if ( $b['blockName'] && ( 0 !== strpos( $b['blockName'], 'core/' ) || ! WP_Block_Type_Registry::get_instance()->is_registered( $b['blockName'] ) ) ) {
			$unknown[] = $b['blockName'];
		}
		$walk( $b['innerBlocks'] );
	}
};
$walk( parse_blocks( $new ) );
if ( $unknown || preg_match( $plugin_re, $new ) ) {
	WP_CLI::error( 'The new body uses non-core blocks: ' . implode( ', ', array_unique( $unknown ) ) );
}

// ── Mode: restore ────────────────────────────────────────────────────────────
if ( 'restore' === $mode ) {
	$old = get_post_meta( $post->ID, $backup_key, true );
	if ( '' === $old ) {
		WP_CLI::error( 'No saved body to restore. "apply" has not been run on this site.' );
	}
	$res = wp_update_post( wp_slash( [ 'ID' => $post->ID, 'post_content' => $old ] ), true );
	is_wp_error( $res ) && WP_CLI::error( $res->get_error_message() );
	WP_CLI::success( "Restored the previous body of post {$post->ID}. Purge LiteSpeed Cache." );
	return;
}

// ── Mode: apply ──────────────────────────────────────────────────────────────
if ( 'apply' === $mode ) {
	if ( trim( $post->post_content ) === trim( $new ) ) {
		WP_CLI::log( "Post {$post->ID} already has the rebuilt body. Nothing to do." );
	} else {
		// Keep the first original only: re-running apply after edits mustn't overwrite it.
		if ( '' === get_post_meta( $post->ID, $backup_key, true ) ) {
			update_post_meta( $post->ID, $backup_key, wp_slash( $post->post_content ) );
		}
		$res = wp_update_post( wp_slash( [ 'ID' => $post->ID, 'post_content' => $new ] ), true );
		is_wp_error( $res ) && WP_CLI::error( $res->get_error_message() );
		WP_CLI::log( "Rebuilt post {$post->ID}: " . get_permalink( $post->ID ) );
		WP_CLI::log( "Previous body saved in post meta $backup_key (undo: run this script with restore)." );
	}
}

// ── Always: report anything still using either plugin ───────────────────────
global $wpdb;
$rows = $wpdb->get_results(
	"SELECT ID, post_type, post_status, post_title FROM {$wpdb->posts}
	 WHERE post_type NOT IN ('revision')
	   AND ( post_content LIKE '%<!-- wp:genesis-blocks/%' OR post_content LIKE '%<!-- wp:outermost/icon-block%' )
	 ORDER BY post_type, ID"
);

if ( 'check' === $mode ) {
	WP_CLI::log( trim( $post->post_content ) === trim( $new )
		? "Post {$post->ID} already has the rebuilt body."
		: "Post {$post->ID} still has its old body. Run with \"apply\" to rebuild it." );
}

if ( ! $rows ) {
	WP_CLI::success( 'No posts, pages or reusable blocks use Genesis Blocks or The Icon Block. Both plugins can be deactivated.' );
	return;
}
WP_CLI::warning( count( $rows ) . ' item(s) still use Genesis Blocks or The Icon Block:' );
WP_CLI\Utils\format_items( 'table', array_map( 'get_object_vars', $rows ), [ 'ID', 'post_type', 'post_status', 'post_title' ] );
