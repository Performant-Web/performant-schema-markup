<?php
/**
 * Lab stub: Yoast SEO's documented way of printing JSON-LD (SPEC §12).
 *
 * @package Performant\SchemaMarkup
 */

add_action(
	'wp_head',
	static function (): void {
		$home    = trailingslashit( home_url() );
		$url     = is_singular() ? (string) get_permalink() : $home;
		$graph   = array(
			array(
				'@type' => 'WebSite',
				'@id'   => $home . '#website',
				'url'   => $home,
				'name'  => get_bloginfo( 'name' ),
			),
			array(
				'@type' => 'WebPage',
				'@id'   => $url . '#webpage',
				'url'   => $url,
			),
		);
		$local   = (bool) schemalab_setting( 'yoast_local_business', false );
		$graph[] = $local && is_front_page()
			? array(
				'@type'   => 'LocalBusiness',
				'@id'     => $home . '#organization',
				'name'    => get_bloginfo( 'name' ),
				'address' => '1 Lab Street, Testville',
			)
			: array(
				'@type' => 'Organization',
				'@id'   => $home . '#organization',
				'name'  => get_bloginfo( 'name' ),
				'url'   => $home,
			);

		if ( is_singular( 'post' ) ) {
			$post      = get_queried_object();
			$author_id = (int) $post->post_author;
			$graph[]   = array(
				'@type'         => 'Article',
				'@id'           => $url . '#article',
				'headline'      => get_the_title( $post ),
				'datePublished' => get_post_time( 'c', true, $post ),
				'author'        => array( '@id' => $home . '#/schema/person/' . $author_id ),
			);
			$graph[]   = array(
				'@type' => 'Person',
				'@id'   => $home . '#/schema/person/' . $author_id,
				'name'  => get_the_author_meta( 'display_name', $author_id ),
			);
		}

		$context            = new stdClass();
		$context->canonical = $url;
		$context->id        = is_singular() ? get_queried_object_id() : 0;
		$graph              = apply_filters( 'wpseo_schema_graph', $graph, $context ); // phpcs:ignore WordPress.NamingConventions -- Yoast SEO's own hook, which we mirror.

		schemalab_print_block(
			array(
				'@context' => 'https://schema.org',
				'@graph'   => array_values( (array) $graph ),
			),
			'yoast-schema-graph'
		);
	},
	1
);
