<?php
/**
 * Lab stub: a theme printing its own Article, without an @id, in the footer (SPEC §12).
 *
 * @package Performant\SchemaMarkup
 */

add_action(
	'wp_footer',
	static function (): void {
		$types = (array) schemalab_setting( 'theme_stub_post_types', array( 'post' ) );
		if ( ! is_singular( $types ) ) {
			return;
		}
		$post = get_queried_object();
		schemalab_print_block(
			array(
				'@context' => 'https://schema.org',
				'@type'    => 'Article',
				'headline' => get_the_title( $post ),
				'author'   => get_the_author_meta( 'display_name', (int) $post->post_author ),
			)
		);
	}
);
