<?php
/**
 * What the checker knows about kinds, sources and the date its rules were read.
 *
 * @package Performant\SchemaMarkup
 */

namespace Performant\SchemaMarkup\Check;

/**
 * Lookup tables for the checker (SPEC F1, F2). The property rules join this class with the Validator.
 */
final class Rules {

	/**
	 * The day Google's documentation was read (SPEC §16).
	 */
	public const DATE = '2026-12-19';

	/**
	 * Kinds in the order of SPEC F1's table: slug => shown name and the types that count as the kind.
	 */
	public const KINDS = array(
		'article'        => array(
			'name'  => 'Article',
			'types' => array( 'Article', 'NewsArticle', 'BlogPosting' ),
		),
		'product'        => array(
			'name'  => 'Product',
			'types' => array( 'Product' ),
		),
		'organization'   => array(
			'name'  => 'Organization',
			'types' => array( 'Organization', 'OnlineStore' ),
		),
		'local_business' => array(
			'name'  => 'Local business',
			'types' => array( 'LocalBusiness', 'Store', 'Restaurant' ),
		),
		'breadcrumb'     => array(
			'name'  => 'Breadcrumb',
			'types' => array( 'BreadcrumbList' ),
		),
	);

	/**
	 * Where an item can come from: slug => shown name.
	 */
	public const SOURCES = array(
		'ours'        => 'This plugin',
		'yoast'       => 'Yoast SEO',
		'rankmath'    => 'Rank Math',
		'woocommerce' => 'WooCommerce',
		'other'       => 'Your theme or another plugin',
	);

	/**
	 * The kind of an item with these types: the first kind in table order that any type matches.
	 *
	 * @param string[] $types The item's @type values.
	 * @return string Kind slug, or '' for an item of no known kind.
	 */
	public static function kind_of( array $types ): string {
		$map = array();
		foreach ( self::KINDS as $slug => $kind ) {
			foreach ( $kind['types'] as $type ) {
				$map[ $type ] = $slug;
			}
		}
		/**
		 * Maps more type names to kind slugs.
		 *
		 * @param array<string, string> $map Type name => kind slug.
		 */
		$map = apply_filters( 'perfschema_type_map', $map );
		foreach ( array_keys( self::KINDS ) as $slug ) {
			foreach ( $types as $type ) {
				if ( ( $map[ $type ] ?? null ) === $slug ) {
					return $slug;
				}
			}
		}
		return '';
	}
}
