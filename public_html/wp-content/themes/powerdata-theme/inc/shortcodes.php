<?php
/**
 * [pd_articles] — small in-content "related reading" shortcode.
 * Replaces Display Post Types for this use case: reuses content-card.php
 * (the single source of truth for card markup) and always excludes
 * archived posts.
 *
 * @package PowerData
 */

add_shortcode( 'pd_articles', function ( $atts ) {

	$a = shortcode_atts( [
		'count'    => 3,
		'category' => '',
		'exclude'  => get_the_ID(),
	], $atts, 'pd_articles' );

	$args = [
		'post_type'           => 'post',
		'posts_per_page'      => max( 1, (int) $a['count'] ),
		'post__not_in'        => array_filter( [ (int) $a['exclude'] ] ),
		'ignore_sticky_posts' => true,
		'no_found_rows'       => true, // not paginating — skip the COUNT query
		'tax_query'           => [ [
			'taxonomy' => 'article_status',
			'field'    => 'slug',
			'terms'    => [ 'archived' ],
			'operator' => 'NOT IN',
		] ],
	];

	if ( $a['category'] ) {
		$args['category_name'] = sanitize_title( $a['category'] );
	}

	$q = new WP_Query( $args );
	if ( ! $q->have_posts() ) {
		return '';
	}

	ob_start();
	echo '<div class="pd-grid pd-grid-3">';
	while ( $q->have_posts() ) {
		$q->the_post();
		get_template_part( 'template-parts/content-card', null, [ 'variant' => 'compact' ] );
	}
	echo '</div>';
	wp_reset_postdata();

	return ob_get_clean();
} );

/**
 * [pd_book_call class="btn btn-primary btn-lg"]Book a 20-minute call[/pd_book_call]
 *
 * Renders the "book a call" button. The Microsoft Bookings page lives in one
 * place: define POWERDATA_BOOKINGS_URL in wp-config.php, e.g.
 *   define( 'POWERDATA_BOOKINGS_URL', 'https://outlook.office.com/book/…/' );
 * Until it is set, the button falls back to `fallback` (default "#ask", the
 * question form on the offer page) so the call to action never breaks.
 */
add_shortcode( 'pd_book_call', function ( $atts, $content = '' ) {

	$a = shortcode_atts( [
		'class'    => 'btn btn-primary btn-lg',
		'fallback' => '#ask',
	], $atts, 'pd_book_call' );

	$url      = defined( 'POWERDATA_BOOKINGS_URL' ) ? (string) POWERDATA_BOOKINGS_URL : '';
	$external = '' !== $url;
	if ( ! $external ) {
		$url = $a['fallback'];
	}

	$label = '' !== trim( $content ) ? $content : 'Book a 20-minute call <span class="arr">→</span>';

	return sprintf(
		'<a class="%1$s" href="%2$s"%3$s>%4$s</a>',
		esc_attr( $a['class'] ),
		esc_url( $url ),
		$external ? ' target="_blank" rel="noopener"' : '',
		wp_kses_post( $label )
	);
} );
