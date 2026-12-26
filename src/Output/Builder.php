<?php
/**
 * Builds our own Organization and Article items and the Product brand (SPEC §8 F5, §9).
 *
 * @package Performant\SchemaMarkup
 */

namespace Performant\SchemaMarkup\Output;

use Performant\SchemaMarkup\OpeningHours;
use Performant\SchemaMarkup\Settings;

/**
 * Makes the two whole items and the brand, runs the developer filters, then drops the left-out properties.
 * It prints and merges nothing; no HTTP request.
 */
final class Builder {

	/**
	 * Request-scoped copy of the organisation details (one query at most).
	 *
	 * @var array<string,mixed>|null
	 */
	private static ?array $details = null;

	/**
	 * Forget the kept organisation details (tests, and after the form is saved).
	 */
	public static function reset(): void {
		self::$details = null;
	}

	/**
	 * Our Organization item, or an empty array when there is none to print.
	 *
	 * @param bool $apply_left_out False for the "shown" answers, which ignore the left-out list (F4).
	 * @return array<string,mixed>
	 */
	public static function organization( bool $apply_left_out = true ): array {
		self::$details = self::$details ?? Settings::organization();
		$item          = self::organization_item( self::$details );
		if ( array() !== $item ) {
			$item = self::filtered( apply_filters( 'perfschema_organization', $item ) ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Our prefix.
		}
		return $apply_left_out ? self::without_left_out( 'organization', $item, 'name' ) : $item;
	}

	/**
	 * Our Article item for a post, or an empty array when there is none to print.
	 *
	 * @param \WP_Post $post           The post.
	 * @param bool     $apply_left_out False for the "shown" answers, which ignore the left-out list (F4).
	 * @return array<string,mixed>
	 */
	public static function article( \WP_Post $post, bool $apply_left_out = true ): array {
		$type = Settings::article_type( $post->post_type );
		if ( null === $type || post_password_required( $post ) ) {
			return array();
		}
		$item = self::filtered( apply_filters( 'perfschema_article', self::article_item( $post, $type ), $post ) ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Our prefix.
		if ( ! isset( $item['headline'] ) || '' === $item['headline'] ) {
			return array();
		}
		return $apply_left_out ? self::without_left_out( 'article', $item, 'headline' ) : $item;
	}

	/**
	 * Our BreadcrumbList for a single post or page, or an empty array when there is none to print (SPEC F9).
	 *
	 * @param \WP_Post    $post The post.
	 * @param string|null $home 'home' or 'site' to name the first crumb; null reads the stored `home_label`.
	 * @return array<string,mixed>
	 */
	public static function breadcrumb( \WP_Post $post, ?string $home = null ): array {
		$title = trim( html_entity_decode( wp_strip_all_tags( get_the_title( $post ) ), ENT_QUOTES | ENT_HTML5, 'UTF-8' ) );
		if ( '' === $title || post_password_required( $post ) ) {
			return array();
		}
		$home   = $home ?? ( 'site' === Settings::get()['home_label'] ? 'site' : 'home' );
		$name   = 'site' === $home ? html_entity_decode( (string) get_bloginfo( 'name' ), ENT_QUOTES | ENT_HTML5, 'UTF-8' ) : __( 'Home', 'performant-schema-markup' );
		$crumbs = array(
			array(
				'name' => $name,
				'item' => home_url( '/' ),
			),
		);
		foreach ( self::trail_parents( $post ) as $parent ) {
			$crumbs[] = $parent;
		}
		$crumbs[] = array( 'name' => $title );
		$list     = array();
		foreach ( $crumbs as $index => $crumb ) {
			$list[] = array_merge(
				array(
					'@type'    => 'ListItem',
					'position' => $index + 1,
				),
				$crumb
			);
		}
		$item = array(
			'@id'             => (string) get_permalink( $post ) . '#/perfschema/breadcrumb',
			'@type'           => 'BreadcrumbList',
			'itemListElement' => $list,
		);
		return self::filtered( apply_filters( 'perfschema_breadcrumb', $item, $post ) ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Our prefix.
	}

	/**
	 * The crumbs between home and the title: a page's ancestors, or a post's first category (lowest term ID).
	 *
	 * @param \WP_Post $post The post.
	 * @return array<int, array<string,string>>
	 */
	private static function trail_parents( \WP_Post $post ): array {
		$out = array();
		if ( is_post_type_hierarchical( $post->post_type ) ) {
			foreach ( array_reverse( get_post_ancestors( $post ) ) as $id ) {
				$out[] = array(
					'name' => html_entity_decode( wp_strip_all_tags( get_the_title( (int) $id ) ), ENT_QUOTES | ENT_HTML5, 'UTF-8' ),
					'item' => (string) get_permalink( (int) $id ),
				);
			}
			return $out;
		}
		if ( ! is_object_in_taxonomy( $post->post_type, 'category' ) ) {
			return $out;
		}
		$terms = get_the_terms( $post, 'category' );
		if ( ! is_array( $terms ) || array() === $terms ) {
			return $out;
		}
		usort( $terms, static fn( \WP_Term $a, \WP_Term $b ): int => $a->term_id <=> $b->term_id );
		$link = get_term_link( $terms[0] );
		return array(
			array(
				'name' => html_entity_decode( $terms[0]->name, ENT_QUOTES | ENT_HTML5, 'UTF-8' ),
				'item' => is_string( $link ) ? $link : '',
			),
		);
	}

	/**
	 * The brand to complete WooCommerce's Product with, or an empty array.
	 *
	 * @param \WC_Product $product        The product.
	 * @param bool        $apply_left_out False for the "shown" answers, which ignore the left-out list (F4).
	 * @return array<string,mixed>
	 */
	public static function product_brand( \WC_Product $product, bool $apply_left_out = true ): array {
		if ( $apply_left_out && isset( Settings::left_out( 'product' )['brand'] ) ) {
			return array();
		}
		$name = apply_filters( 'perfschema_product_brand', self::brand_name( $product->get_id() ), $product ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Our prefix.
		if ( ! is_string( $name ) || '' === $name ) {
			return array();
		}
		return array(
			'brand' => array(
				'@type' => 'Brand',
				'name'  => $name,
			),
		);
	}

	/**
	 * The name of the product's first brand term by name (natural, case-insensitive), or ''.
	 *
	 * @param int $product_id The product ID.
	 */
	private static function brand_name( int $product_id ): string {
		if ( ! taxonomy_exists( 'product_brand' ) ) {
			return '';
		}
		// The object term cache: no query when the page already loaded the product's brands.
		$terms = get_the_terms( $product_id, 'product_brand' );
		if ( ! is_array( $terms ) || array() === $terms ) {
			return '';
		}
		$names = array_map( static fn( \WP_Term $term ): string => $term->name, $terms );
		usort( $names, 'strnatcasecmp' );
		return html_entity_decode( $names[0], ENT_QUOTES | ENT_HTML5, 'UTF-8' );
	}

	/**
	 * The Organization before filters.
	 *
	 * @param array<string,mixed> $details Organisation details.
	 * @return array<string,mixed>
	 */
	private static function organization_item( array $details ): array {
		if ( '' === (string) $details['name'] ) {
			return array();
		}
		$home = home_url( '/' );
		$item = array(
			'@id'   => $home . '#/perfschema/organization',
			'@type' => 'Organization',
			'name'  => (string) $details['name'],
			'url'   => $home,
		);
		$logo = is_array( $details['logo'] ) ? (string) ( $details['logo']['url'] ?? '' ) : '';
		if ( '' !== $logo ) {
			$item['logo'] = $logo;
		}
		$links = array_values( array_filter( array_map( 'strval', (array) $details['same_as'] ), static fn( string $link ): bool => '' !== $link ) );
		if ( array() !== $links ) {
			$item['sameAs'] = $links;
		}
		foreach ( array( 'telephone', 'email' ) as $field ) {
			if ( '' !== (string) $details[ $field ] ) {
				$item[ $field ] = (string) $details[ $field ];
			}
		}
		$address = self::address( $details );
		if ( array() !== $address ) {
			$item['address'] = $address;
		}
		return self::as_local_business( $item, $details );
	}

	/**
	 * With a business type, the item is that type and gains the price range and opening hours (F10).
	 * With none it stays v0.1's Organization, even when those are stored.
	 *
	 * @param array<string,mixed> $item    The Organization.
	 * @param array<string,mixed> $details Organisation details.
	 * @return array<string,mixed>
	 */
	private static function as_local_business( array $item, array $details ): array {
		$type = (string) ( $details['business_type'] ?? '' );
		if ( '' === $type ) {
			return $item;
		}
		$item['@type'] = $type;
		if ( '' !== (string) ( $details['price_range'] ?? '' ) ) {
			$item['priceRange'] = (string) $details['price_range'];
		}
		$hours = OpeningHours::specification( (array) ( $details['opening_hours'] ?? array() ) );
		if ( array() !== $hours ) {
			$item['openingHoursSpecification'] = $hours;
		}
		return $item;
	}

	/**
	 * The PostalAddress holding only the filled parts, or an empty array.
	 *
	 * @param array<string,mixed> $details Organisation details.
	 * @return array<string,string>
	 */
	private static function address( array $details ): array {
		$map     = array(
			'street_address' => 'streetAddress',
			'locality'       => 'addressLocality',
			'region'         => 'addressRegion',
			'postal_code'    => 'postalCode',
			'country'        => 'addressCountry',
		);
		$address = array();
		foreach ( $map as $field => $property ) {
			if ( '' !== (string) $details[ $field ] ) {
				$address[ $property ] = (string) $details[ $field ];
			}
		}
		return array() === $address ? array() : array_merge( array( '@type' => 'PostalAddress' ), $address );
	}

	/**
	 * The Article before filters.
	 *
	 * @param \WP_Post $post The post.
	 * @param string   $type The article type.
	 * @return array<string,mixed>
	 */
	private static function article_item( \WP_Post $post, string $type ): array {
		$permalink = (string) get_permalink( $post );
		$title     = html_entity_decode( wp_strip_all_tags( get_the_title( $post ) ), ENT_QUOTES | ENT_HTML5, 'UTF-8' );
		$published = get_post_datetime( $post, 'date' );
		$modified  = get_post_datetime( $post, 'modified' );
		$author_id = (int) $post->post_author;
		$item      = array(
			'@id'              => $permalink . '#/perfschema/article',
			'@type'            => $type,
			'headline'         => $title,
			'datePublished'    => $published ? $published->format( DATE_ATOM ) : '',
			'dateModified'     => $modified ? $modified->format( DATE_ATOM ) : '',
			'author'           => array(
				'@type' => 'Person',
				'name'  => (string) get_the_author_meta( 'display_name', $author_id ),
				'url'   => get_author_posts_url( $author_id ),
			),
			'mainEntityOfPage' => $permalink,
		);
		$image     = has_post_thumbnail( $post ) ? wp_get_attachment_image_url( (int) get_post_thumbnail_id( $post ), 'full' ) : false;
		if ( $image ) {
			$item['image'] = array( $image );
		}
		return array_filter(
			$item,
			static fn( $value ): bool => '' !== $value
		);
	}

	/**
	 * A filter's result as an item: non-arrays become empty.
	 *
	 * @param mixed $item Filter result.
	 * @return array<string,mixed>
	 */
	private static function filtered( $item ): array {
		return is_array( $item ) ? $item : array();
	}

	/**
	 * Remove the left-out properties; the whole item goes when its required property is on the list.
	 *
	 * @param string              $kind     Kind slug.
	 * @param array<string,mixed> $item     The item.
	 * @param string              $required The property without which nothing is printed.
	 * @return array<string,mixed>
	 */
	private static function without_left_out( string $kind, array $item, string $required ): array {
		$left_out = Settings::left_out( $kind );
		if ( array() === $item || isset( $left_out[ $required ] ) ) {
			return array();
		}
		return array_diff_key( $item, $left_out );
	}
}
