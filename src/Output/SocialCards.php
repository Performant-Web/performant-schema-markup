<?php
/**
 * The card tags we would print for a page (SPEC F8). Values, and the `<meta>` elements.
 *
 * @package Performant\SchemaMarkup
 */

namespace Performant\SchemaMarkup\Output;

use Performant\SchemaMarkup\Settings;

/**
 * Pure of output: a group and a post in, tag name => value out. Reads the post's own fields.
 */
final class SocialCards {

	/**
	 * The card tags in F8's order; a number's bit n is the n-th of these.
	 */
	public const TAGS = array(
		'og:title',
		'og:type',
		'og:url',
		'og:site_name',
		'og:description',
		'og:image',
		'twitter:card',
		'twitter:title',
		'twitter:description',
		'twitter:image',
	);

	private const DESCRIPTION_MAX = 200;

	/**
	 * The tags we would print for a page, empty values left out.
	 *
	 * @param string        $group `front`, a post type with an article type, or `product`.
	 * @param \WP_Post|null $post  The post; null on `front`.
	 * @return array<string,string>
	 */
	public static function values( string $group, ?\WP_Post $post ): array {
		$front = 'front' === $group || null === $post;
		$title = $front ? (string) get_bloginfo( 'name' ) : wp_strip_all_tags( get_the_title( $post ) );
		$text  = $front ? (string) get_bloginfo( 'description' ) : (string) $post->post_excerpt;
		$image = $front ? false : wp_get_attachment_image_url( (int) get_post_thumbnail_id( $post ), 'full' );
		$image = is_string( $image ) ? $image : '';
		$text  = mb_substr( trim( wp_strip_all_tags( $text ) ), 0, self::DESCRIPTION_MAX );
		$type  = 'product' === $group ? 'product' : ( $front ? 'website' : 'article' );

		$by_name = array(
			'og:title'            => trim( $title ),
			'og:type'             => $type,
			'og:url'              => $front ? home_url( '/' ) : (string) get_permalink( $post ),
			'og:site_name'        => (string) get_bloginfo( 'name' ),
			'og:description'      => $text,
			'og:image'            => $image,
			'twitter:card'        => '' !== $image ? 'summary_large_image' : 'summary',
			'twitter:title'       => trim( $title ),
			'twitter:description' => $text,
			'twitter:image'       => $image,
		);
		$tags    = array();
		foreach ( self::TAGS as $name ) {
			if ( '' !== $by_name[ $name ] ) {
				$tags[ $name ] = $by_name[ $name ];
			}
		}
		/**
		 * Filter the card tags we would print.
		 *
		 * @param array<string,string> $tags  Tag name => value.
		 * @param string               $group The group.
		 */
		$tags = apply_filters( 'perfschema_social_tags', $tags, $group ); // phpcs:ignore WordPress.NamingConventions.ValidHookName -- Our own prefix.
		return $tags;
	}

	/**
	 * Print the card tags no other source prints: the group's number, minus the left-out list (at wp_head 99).
	 */
	public static function print_tags(): void {
		$post  = get_queried_object();
		$post  = $post instanceof \WP_Post ? $post : null;
		$group = Printer::social_group( ! is_paged() && (int) get_query_var( 'page' ) <= 1, $post );
		$cards = (array) Settings::get()['cards'];
		if ( null === $group || ! isset( $cards[ $group ] ) ) {
			return;
		}
		$number = (int) $cards[ $group ];
		$left   = Settings::left_out( 'social' );
		$values = self::values( $group, $post );
		$out    = '';
		foreach ( self::TAGS as $bit => $name ) {
			if ( ! isset( $values[ $name ] ) || ! ( $number & ( 1 << $bit ) ) || isset( $left[ $name ] ) ) {
				continue;
			}
			$key  = 0 === strpos( $name, 'og:' ) ? 'property' : 'name';
			$out .= '<meta ' . $key . '="' . esc_attr( $name ) . '" content="' . esc_attr( $values[ $name ] ) . '" data-perfschema>' . "\n";
		}
		if ( '' === $out ) {
			return;
		}
		Printer::printed( 'social' );
		echo $out; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Each attribute went through esc_attr().
	}
}
