<?php
/**
 * What the checker knows about kinds, sources and the date its rules were read.
 *
 * @package Performant\SchemaMarkup
 */

namespace Performant\SchemaMarkup\Check;

/**
 * Lookup tables and sentences for the checker (SPEC F1, F2). The property rules join this class with the Validator.
 */
final class Rules {

	/**
	 * The day Google's documentation was read (SPEC §16).
	 */
	public const DATE = '2026-12-25';

	/**
	 * Kinds in the order of SPEC F1's table: slug => shown name and the types that count as the kind.
	 */
	public const KINDS = array(
		'article'        => array(
			'name'  => 'Article',
			'types' => array( 'Article', 'NewsArticle', 'BlogPosting', 'TechArticle', 'ScholarlyArticle', 'Report' ),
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
	 * Google's general structured data guidelines, the "Learn more" of findings that are not about one kind.
	 */
	public const GUIDELINES = 'https://developers.google.com/search/docs/appearance/structured-data/sd-policies';

	/**
	 * Kind slug => the feature whose guide a kind's page finding links to.
	 */
	public const KIND_FEATURE = array(
		'article'        => 'Article',
		'product'        => 'product snippets',
		'organization'   => 'Organization',
		'local_business' => 'Local business',
		'breadcrumb'     => 'Breadcrumb',
	);

	/**
	 * The properties of each kind that must be shown on the page (SPEC F1, "Words used below").
	 */
	public const SHOWN = array(
		'article'        => array( 'headline', 'author', 'image' ),
		'product'        => array( 'name', 'brand' ),
		'organization'   => array( 'name', 'telephone', 'email', 'address' ),
		'local_business' => array( 'name', 'telephone', 'address', 'priceRange', 'openingHoursSpecification' ),
		'breadcrumb'     => array(),
		'social'         => array( 'og:title', 'og:description', 'og:image', 'twitter:title', 'twitter:description', 'twitter:image' ),
	);

	/**
	 * The codes of SPEC F2's "Findings that are not property rules".
	 */
	public const PAGE_CODES = array( 'unparsable', 'duplicate', 'not_shown_ours', 'not_shown', 'missing_item', 'breadcrumb_twice' );

	/**
	 * A page status => its severity (SPEC §9), so rows sort worst first.
	 */
	public const SEVERITY = array(
		'failed'  => 5,
		'error'   => 4,
		'warning' => 3,
		'unknown' => 2,
		'none'    => 1,
		'ok'      => 0,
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
	 * The message of a page finding (SPEC F2, findings that are not property rules).
	 *
	 * @param string $code     One of PAGE_CODES.
	 * @param string $property The property, for not_shown and not_shown_ours.
	 */
	public static function page_message( string $code, string $property = '' ): string {
		switch ( $code ) {
			case 'unparsable':
				return __( 'A structured data block on this page isn\'t valid JSON, so search engines can\'t read it.', 'performant-schema-markup' );
			case 'not_shown_ours':
				/* translators: %s: property name. */
				return sprintf( __( 'This plugin prints `%s` here, but it isn\'t shown on the page.', 'performant-schema-markup' ), $property );
			case 'not_shown':
				/* translators: %s: property name. */
				return sprintf( __( '`%s` is in the structured data but isn\'t shown on the page. Google\'s guidelines say to mark up only what readers can see.', 'performant-schema-markup' ), $property );
			case 'missing_item':
				return __( 'This product page has no Product structured data. WooCommerce prints it only for a product that has a price or a rating.', 'performant-schema-markup' );
			case 'breadcrumb_twice':
				return __( 'This page has two breadcrumb trails.', 'performant-schema-markup' );
		}
		return '';
	}

	/**
	 * The fix of a page finding. The duplicate's message is built by Validator, which knows the items.
	 *
	 * @param string $code   One of PAGE_CODES.
	 * @param string $source Source slug, for not_shown; for duplicate, 'ours' when one of the items is ours.
	 */
	public static function page_fix( string $code, string $source = '' ): string {
		switch ( $code ) {
			case 'unparsable':
				return __( 'Find the plugin or theme setting that prints it, and correct it or switch it off.', 'performant-schema-markup' );
			case 'duplicate':
				return 'ours' === $source
					? __( 'Stop adding ours.', 'performant-schema-markup' )
					: __( 'Switch one of them off in its own settings.', 'performant-schema-markup' );
			case 'not_shown_ours':
				return __( 'Show it on the page, or leave it out.', 'performant-schema-markup' );
			case 'not_shown':
				/* translators: %s: where the structured data comes from, such as "Yoast SEO". */
				return sprintf( __( 'Show it on the page, or remove it in %s.', 'performant-schema-markup' ), self::SOURCES[ $source ] ?? self::SOURCES['other'] );
			case 'missing_item':
				return __( 'Give the product a price.', 'performant-schema-markup' );
			case 'breadcrumb_twice':
				return __( 'Stop adding ours.', 'performant-schema-markup' );
		}
		return '';
	}

	/**
	 * The note shown under a page status, or '' for a status that has none (SPEC F2, the status table).
	 *
	 * @param string $status Status slug.
	 */
	public static function status_note( string $status ): string {
		if ( 'ok' === $status ) {
			return __( 'Google decides whether to show a rich result. Meeting its requirements makes a page eligible; it is not a guarantee.', 'performant-schema-markup' );
		}
		if ( 'unknown' === $status ) {
			return __( 'This version has no rules for these types.', 'performant-schema-markup' );
		}
		return '';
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
