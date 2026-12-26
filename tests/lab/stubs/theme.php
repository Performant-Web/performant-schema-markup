<?php
/**
 * Lab stub: a theme printing its own Article, without an @id, in the footer (SPEC §12), and with
 * `theme_breadcrumb` its own BreadcrumbList for the trail the lab theme shows (F9).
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

add_action(
	'wp_footer',
	static function (): void {
		$trail = schemalab_setting( 'theme_breadcrumb', false ) ? schemalab_trail() : array();
		if ( array() === $trail ) {
			return;
		}
		$list = array();
		foreach ( $trail as $index => $crumb ) {
			$list[] = array_filter(
				array(
					'@type'    => 'ListItem',
					'position' => $index + 1,
					'name'     => $crumb['name'],
					'item'     => $crumb['url'],
				)
			);
		}
		schemalab_print_block(
			array(
				'@context'        => 'https://schema.org',
				'@type'           => 'BreadcrumbList',
				'itemListElement' => $list,
			)
		);
	}
);
