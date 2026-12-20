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
	 * The test names Validator implements; every rule in rules.php uses one of them.
	 */
	public const TESTS = array( 'missing', 'all_missing', 'iso_date', 'date_zone', 'number', 'currency_code', 'before_today', 'absolute_url', 'max_length', 'min_decimals', 'min_list_items' );

	/**
	 * Feature named in a message => the Google guide its "Learn more" links to (SPEC §16).
	 */
	public const FEATURES = array(
		'Article'           => 'https://developers.google.com/search/docs/appearance/structured-data/article',
		'product snippets'  => 'https://developers.google.com/search/docs/appearance/structured-data/product-snippet',
		'merchant listings' => 'https://developers.google.com/search/docs/appearance/structured-data/merchant-listing',
		'review snippets'   => 'https://developers.google.com/search/docs/appearance/structured-data/review-snippet',
		'Organization'      => 'https://developers.google.com/search/docs/appearance/structured-data/organization',
		'Local business'    => 'https://developers.google.com/search/docs/appearance/structured-data/local-business',
		'Breadcrumb'        => 'https://developers.google.com/search/docs/appearance/structured-data/breadcrumb',
	);

	/**
	 * An ISO 8601 date or date-time as SPEC F2 defines it.
	 */
	private const ISO_DATE = '/^\d{4}-\d{2}-\d{2}(T\d{2}:\d{2}(:\d{2}(\.\d+)?)?(Z|[+-]\d{2}:\d{2})?)?$/';

	/**
	 * The rules, loaded once per request.
	 *
	 * @var array<int, array<string, mixed>>|null
	 */
	private static $rules = null;

	/**
	 * Every property rule, in the order of rules.php.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	public static function all(): array {
		if ( null === self::$rules ) {
			self::$rules = require dirname( __DIR__ ) . '/data/rules.php';
		}
		return self::$rules;
	}

	/**
	 * The rules of one kind.
	 *
	 * @param string $kind Kind slug.
	 * @return array<int, array<string, mixed>>
	 */
	public static function for_kind( string $kind ): array {
		return array_values(
			array_filter(
				self::all(),
				static function ( array $rule ) use ( $kind ): bool {
					return $rule['kind'] === $kind;
				}
			)
		);
	}

	/**
	 * A finding's fix: the rule's own sentence in WordPress terms for our items and WooCommerce's,
	 * otherwise where to fill it in.
	 *
	 * @param array<string, mixed> $rule   The rule.
	 * @param string               $source The item's source slug.
	 */
	public static function fix( array $rule, string $source ): string {
		if ( in_array( $source, array( 'ours', 'woocommerce' ), true ) ) {
			return (string) $rule['fix'];
		}
		/* translators: %s: where the structured data comes from, such as "Yoast SEO". */
		return sprintf( __( 'Fill this in in %s.', 'performant-schema-markup' ), self::SOURCES[ $source ] ?? self::SOURCES['other'] );
	}

	/**
	 * A finding's message, from the rule's own sentence or the template for its code.
	 *
	 * @param array<string, mixed> $rule     The rule.
	 * @param string               $code     Finding code.
	 * @param string|string[]      $property Property path, or the paths of a rule that names several.
	 * @param string               $value    The value quoted, for invalid_value and weak_value.
	 */
	public static function message( array $rule, string $code, $property, string $value ): string {
		if ( isset( $rule['message'] ) ) {
			return (string) $rule['message'];
		}
		$name    = '`' . implode( '`, `', (array) $property ) . '`';
		$feature = (string) $rule['feature'];
		if ( 'missing_required' === $code ) {
			/* translators: 1: property name, 2: Google feature, such as "product snippets". */
			return sprintf( __( '%1$s is missing. Google requires it for %2$s.', 'performant-schema-markup' ), $name, $feature );
		}
		if ( 'missing_recommended' === $code ) {
			/* translators: 1: property name, 2: Google feature, such as "product snippets". */
			return sprintf( __( '%1$s is missing. Google recommends it for %2$s.', 'performant-schema-markup' ), $name, $feature );
		}
		/* translators: 1: property name, 2: Google feature, such as "product snippets", 3: the value found. */
		return sprintf( __( '%1$s has a value Google can\'t use for %2$s: %3$s.', 'performant-schema-markup' ), $name, $feature, $value );
	}

	/**
	 * Whether a present value passes a value test.
	 *
	 * @param string               $test  Test name.
	 * @param mixed                $value The value.
	 * @param array<string, mixed> $rule  The rule.
	 * @param string               $today YYYY-MM-DD.
	 */
	public static function passes( string $test, $value, array $rule, string $today ): bool {
		$text = is_scalar( $value ) ? (string) $value : '';
		switch ( $test ) {
			case 'iso_date':
				return 1 === preg_match( self::ISO_DATE, $text );
			case 'date_zone':
				return 1 !== preg_match( self::ISO_DATE, $text ) || false === strpos( $text, 'T' ) || 1 === preg_match( '/(Z|[+-]\d{2}:\d{2})$/', $text );
			case 'number':
				return is_int( $value ) || is_float( $value ) || ( is_string( $value ) && 1 === preg_match( '/^\d+(\.\d+)?$/', $value ) );
			case 'currency_code':
				return is_string( $value ) && 1 === preg_match( '/^[A-Z]{3}$/', $value );
			case 'before_today':
				return 1 !== preg_match( self::ISO_DATE, $text ) || substr( $text, 0, 10 ) >= $today;
			case 'absolute_url':
				return is_string( $value ) && 1 === preg_match( '#^https?://[^/\s]+#i', $value );
			case 'max_length':
				return mb_strlen( $text ) < (int) $rule['limit'];
			case 'min_decimals':
				return self::decimals( $value ) >= (int) $rule['limit'];
		}
		return true;
	}

	/**
	 * Decimal places: on a string as written, on a number as wp_json_encode writes it.
	 *
	 * @param mixed $value The value.
	 */
	private static function decimals( $value ): int {
		$text = is_string( $value ) ? $value : (string) wp_json_encode( $value );
		$dot  = strpos( $text, '.' );
		return false === $dot ? 0 : strlen( $text ) - $dot - 1;
	}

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
