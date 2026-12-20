<?php
/**
 * Lab stub: Rank Math's documented way of printing JSON-LD (SPEC §12, §16): keyed entities through
 * `rank_math/json_ld`, printed as one @graph.
 *
 * @package Performant\SchemaMarkup
 */

add_action(
	'wp_head',
	static function (): void {
		$home = trailingslashit( home_url() );
		$url  = is_singular() ? (string) get_permalink() : $home;
		$data = array(
			'publisher' => array(
				'@type' => 'Organization',
				'@id'   => $home . '#organization',
				'name'  => get_bloginfo( 'name' ),
				'url'   => $home,
			),
			'WebSite'   => array(
				'@type' => 'WebSite',
				'@id'   => $home . '#website',
				'url'   => $home,
				'name'  => get_bloginfo( 'name' ),
			),
			'WebPage'   => array(
				'@type' => 'WebPage',
				'@id'   => $url . '#webpage',
				'url'   => $url,
			),
		);

		if ( is_singular( 'post' ) ) {
			$post      = get_queried_object();
			$author_id = (int) $post->post_author;
			$person_id = $home . '#/schema/person/' . $author_id;

			$data['ProfilePage'] = array(
				'@type' => 'Person',
				'@id'   => $person_id,
				'name'  => get_the_author_meta( 'display_name', $author_id ),
			);
			$data['richSnippet'] = array(
				'@type'         => 'Article',
				'@id'           => $url . '#richSnippet',
				'headline'      => get_the_title( $post ),
				'datePublished' => get_post_time( 'c', true, $post ),
				'author'        => array( '@id' => $person_id ),
			);
		} elseif ( is_singular( 'product' ) && schemalab_setting( 'rankmath_product', false ) ) {
			$data['richSnippet'] = array(
				'@type' => 'Product',
				'@id'   => $url . '#product',
				'name'  => get_the_title( get_queried_object() ),
			);
		}

		$jsonld = new stdClass();
		$data   = apply_filters( 'rank_math/json_ld', $data, $jsonld ); // phpcs:ignore WordPress.NamingConventions -- Rank Math's own hook, which we mirror.

		schemalab_print_block(
			array(
				'@context' => 'https://schema.org',
				'@graph'   => array_values( (array) $data ),
			),
			'rank-math-schema'
		);
	},
	1
);
