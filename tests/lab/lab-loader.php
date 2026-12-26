<?php
/**
 * Schema lab loader (test-only, SPEC §12). tests/ never ships (.distignore).
 *
 * The helper `tests/e2e/utils/lab.ts` copies this file into the tests site's wp-content/mu-plugins and removes it
 * afterwards. It reads the one option `schemalab_settings`, loads the stubs that are switched on,
 * registers the lab theme folder and answers the 404 and 301 lab pages. Nothing here carries our
 * plugin prefix, so the org leftover scan finds nothing once the lab is removed.
 *
 * @package Performant\SchemaMarkup
 */

$schemalab_dir = WP_PLUGIN_DIR . '/performant-schema-markup/tests/lab/';

register_theme_directory( $schemalab_dir . 'themes' );

/**
 * The lab's settings, with defaults.
 *
 * @return array<string, mixed>
 */
$schemalab_settings = static function (): array {
	$saved = get_option( 'schemalab_settings', array() );
	return array_merge(
		array(
			'stubs'                 => array(),
			'theme_stub_post_types' => array( 'post' ),
			'yoast_local_business'  => false,
			'rankmath_product'      => false,
			'hide_author'           => false,
			'hide_image'            => false,
			'footer_phone'          => '',
			'footer_text'           => '',
			'status'                => array(),
			'extra_article_post'    => 0,
			'trail'                 => '',
			'theme_breadcrumb'      => false,
		),
		is_array( $saved ) ? $saved : array()
	);
};

/**
 * One lab setting, read on demand (the stubs and the theme call this).
 *
 * @param string $key     Setting name.
 * @param mixed  $fallback Fallback.
 * @return mixed
 */
function schemalab_setting( string $key, $fallback = null ) {
	$saved = get_option( 'schemalab_settings', array() );
	return is_array( $saved ) && array_key_exists( $key, $saved ) ? $saved[ $key ] : $fallback;
}

/**
 * Print one JSON-LD block.
 *
 * @param array<string, mixed> $data  The block.
 * @param string               $css_class Optional class attribute.
 */
function schemalab_print_block( array $data, string $css_class = '' ): void {
	$attr = '' === $css_class ? '' : ' class="' . esc_attr( $css_class ) . '"';
	// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- JSON in a script element, hex-escaped by wp_json_encode flags.
	echo '<script type="application/ld+json"' . $attr . '>' . wp_json_encode( $data, JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP ) . "</script>\n";
}

/**
 * The trail the lab theme shows on a single post or page (F9): the first name, then a post's first
 * category by lowest term ID or a page's ancestors, then the title (no link). Empty when `trail` is off.
 *
 * @return array<int, array{name: string, url: string}>
 */
function schemalab_trail(): array {
	$first = array(
		'home'  => 'Home',
		'start' => 'Start',
	)[ (string) schemalab_setting( 'trail', '' ) ] ?? '';
	$post  = is_singular() ? get_queried_object() : null;
	if ( '' === $first || ! $post instanceof WP_Post ) {
		return array();
	}
	$trail = array(
		array(
			'name' => $first,
			'url'  => home_url( '/' ),
		),
	);
	if ( is_post_type_hierarchical( $post->post_type ) ) {
		foreach ( array_reverse( get_post_ancestors( $post ) ) as $id ) {
			$trail[] = array(
				'name' => get_the_title( (int) $id ),
				'url'  => (string) get_permalink( (int) $id ),
			);
		}
	} else {
		$terms = get_the_terms( $post, 'category' );
		if ( is_array( $terms ) && array() !== $terms ) {
			usort( $terms, static fn( WP_Term $a, WP_Term $b ): int => $a->term_id <=> $b->term_id );
			$link    = get_term_link( $terms[0] );
			$trail[] = array(
				'name' => $terms[0]->name,
				'url'  => is_string( $link ) ? $link : '',
			);
		}
	}
	$trail[] = array(
		'name' => get_the_title( $post ),
		'url'  => '',
	);
	return $trail;
}

$schemalab_current = $schemalab_settings();

foreach ( array( 'yoast', 'rankmath', 'theme', 'broken' ) as $schemalab_stub ) {
	if ( in_array( $schemalab_stub, (array) $schemalab_current['stubs'], true ) ) {
		require $schemalab_dir . 'stubs/' . $schemalab_stub . '.php';
	}
}

// An extra Article on one post, so a check finds a second one beside ours (no-duplicates.spec).
add_action(
	'wp_footer',
	static function (): void {
		$id = (int) schemalab_setting( 'extra_article_post', 0 );
		if ( $id && is_singular() && get_queried_object_id() === $id ) {
			schemalab_print_block(
				array(
					'@context' => 'https://schema.org',
					'@type'    => 'Article',
					'headline' => 'Extra article from the lab',
				)
			);
		}
	}
);

add_action(
	'template_redirect',
	static function (): void {
		$status = schemalab_setting( 'status', array() );
		$id     = is_singular() ? get_queried_object_id() : 0;
		if ( ! $id || ! is_array( $status ) || ! isset( $status[ $id ] ) ) {
			return;
		}
		if ( 301 === (int) $status[ $id ] ) {
			wp_redirect( home_url( '/' ), 301 ); // phpcs:ignore WordPress.Security.SafeRedirect -- the site's own home URL.
			exit;
		}
		if ( 404 === (int) $status[ $id ] ) {
			global $wp_query;
			$wp_query->set_404();
			status_header( 404 );
			nocache_headers();
		}
	},
	1 // Before core's canonical redirect, which would turn ?p=<id> into the permalink first.
);
