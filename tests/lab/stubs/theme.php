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

// The tags the theme prints for its own, so a run finds another source's card tags (SPEC F8).
add_action(
	'wp_head',
	static function (): void {
		$types = (array) schemalab_setting( 'theme_stub_post_types', array( 'post' ) );
		$cards = (array) schemalab_setting( 'theme_cards', array() );
		if ( array() === $cards || ! is_singular( $types ) ) {
			return;
		}
		$post   = get_queried_object();
		$image  = wp_get_attachment_image_url( (int) get_post_thumbnail_id( $post ), 'full' );
		$values = array(
			'og:title'      => get_the_title( $post ),
			'twitter:title' => get_the_title( $post ),
			'og:url'        => get_permalink( $post ),
			'og:image'      => $image ? $image : '',
			'twitter:image' => $image ? $image : '',
		);
		foreach ( $cards as $name ) {
			$name    = (string) $name;
			$content = $values[ $name ] ?? 'Lab ' . $name;
			if ( '' === $content ) {
				continue;
			}
			$key = 0 === strpos( $name, 'og:' ) ? 'property' : 'name';
			echo '<meta ' . $key . '="' . esc_attr( $name ) . '" content="' . esc_attr( $content ) . '">' . "\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped above.
		}
	},
	1
);
