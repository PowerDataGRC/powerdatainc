<?php
/**
 * Comments on articles: approved comments plus the comment form.
 * Loaded by comments_template() from inc/article-render.php.
 *
 * Spam protection (issue #33): the form carries a Cloudflare Turnstile
 * widget, and every comment submission is verified server-side in
 * inc/comments.php — including bots that post straight to
 * wp-comments-post.php without ever loading this form.
 *
 * @package PowerData
 */

if ( post_password_required() ) {
	return;
}

$pd_count = (int) get_comments_number();
?>
<section id="comments" class="pd-comments" aria-labelledby="pd-comments-heading">

	<?php if ( $pd_count > 0 ) : ?>
		<h2 id="pd-comments-heading" class="pd-comments-title">
			<?php
			printf(
				/* translators: %s: number of comments */
				esc_html( _n( '%s comment', '%s comments', $pd_count, 'powerdata-theme' ) ),
				esc_html( number_format_i18n( $pd_count ) )
			);
			?>
		</h2>

		<ol class="pd-comment-list">
			<?php
			wp_list_comments( [
				'style'       => 'ol',
				'avatar_size' => 40,
				'short_ping'  => true,
				'type'        => 'comment', // pingbacks/trackbacks aren't shown
			] );
			?>
		</ol>

		<?php the_comments_navigation(); ?>
	<?php else : ?>
		<h2 id="pd-comments-heading" class="screen-reader-text"><?php esc_html_e( 'Comments', 'powerdata-theme' ); ?></h2>
	<?php endif; ?>

	<?php if ( comments_open() ) : ?>
		<?php
		comment_form( [
			'title_reply'          => __( 'Join the discussion', 'powerdata-theme' ),
			/* translators: %s: name of the person being replied to */
			'title_reply_to'       => __( 'Reply to %s', 'powerdata-theme' ),
			'title_reply_before'   => '<h2 id="reply-title" class="pd-comments-reply-title">',
			'title_reply_after'    => '</h2>',
			'comment_notes_before' => '<p class="pd-comments-note">' . esc_html__( 'Your email address won’t be published. Comments are reviewed before they appear.', 'powerdata-theme' ) . '</p>',
			'label_submit'         => __( 'Post comment', 'powerdata-theme' ),
			'class_form'           => 'pd-comment-form pd-form',
			'class_submit'         => 'btn btn-primary',
			'submit_button'        => '<button name="%1$s" type="submit" id="%2$s" class="%3$s">%4$s</button>',
		] );
		?>
	<?php elseif ( $pd_count > 0 ) : ?>
		<p class="pd-comments-note"><?php esc_html_e( 'Comments are closed for this article.', 'powerdata-theme' ); ?></p>
	<?php endif; ?>

</section>
