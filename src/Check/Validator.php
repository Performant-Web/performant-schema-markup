<?php
/**
 * Turns items into findings (SPEC F2).
 *
 * @package Performant\SchemaMarkup
 */

namespace Performant\SchemaMarkup\Check;

/**
 * Applies the property rules of rules.php to one item. Pure: no query, no request.
 */
final class Validator {

	/**
	 * Objects whose plain-string value is read as their name (SPEC F2, Shapes of values).
	 */
	private const TEXT_OBJECTS = array( 'author', 'brand', 'address' );

	/**
	 * Objects read by their `url`, then their `contentUrl`.
	 */
	private const IMAGE_OBJECTS = array( 'image', 'logo' );

	/**
	 * The findings for one item of Extractor::extract()['items'].
	 *
	 * @param array<string, mixed> $item  The item.
	 * @param int                  $index Its index in the page's items.
	 * @param string               $today Today in site time, as YYYY-MM-DD.
	 * @return array<int, array<string, mixed>>
	 */
	public static function item_findings( array $item, int $index, string $today ): array {
		$kind = (string) ( $item['kind'] ?? '' );
		if ( '' === $kind ) {
			return array();
		}
		$data     = is_array( $item['data'] ?? null ) ? $item['data'] : array();
		$source   = (string) ( $item['source'] ?? 'other' );
		$findings = array();
		foreach ( Rules::for_kind( $kind ) as $rule ) {
			if ( isset( $rule['when'] ) && self::is_missing( self::values( $data, $rule['when'] ) ) ) {
				continue;
			}
			foreach ( self::targets( $data, $rule ) as $prefix => $node ) {
				$failure = self::apply( $rule, $node, $today );
				if ( null !== $failure ) {
					$findings[] = self::finding( $rule, $failure, (string) $prefix, $kind, $index, $source );
				}
			}
		}
		return $findings;
	}

	/**
	 * The objects a rule reads: the item itself, or each matching member of its `each` list.
	 *
	 * @param array<string, mixed> $data The item's data.
	 * @param array<string, mixed> $rule The rule.
	 * @return array<string, mixed> Path prefix (such as `offers[1].`) => object.
	 */
	private static function targets( array $data, array $rule ): array {
		if ( empty( $rule['each'] ) ) {
			return array( '' => $data );
		}
		$list = $data[ $rule['each'] ] ?? null;
		if ( ! is_array( $list ) || array() === $list ) {
			return array();
		}
		$is_list = self::is_list( $list );
		$members = $is_list ? $list : array( $list );
		$last    = count( $members ) - 1;
		$out     = array();
		foreach ( $members as $i => $member ) {
			if ( ! is_array( $member ) || ! self::type_matches( $member, (string) ( $rule['each_type'] ?? '' ) ) ) {
				continue;
			}
			if ( ! empty( $rule['except_last'] ) && $i === $last ) {
				continue;
			}
			$out[ $rule['each'] . ( $is_list ? '[' . $i . ']' : '' ) . '.' ] = $member;
		}
		return $out;
	}

	/**
	 * Whether a list member is of the rule's type. A member with no @type is read as the list's
	 * usual type (an offer as `Offer`, Google's default), never as `AggregateOffer`.
	 *
	 * @param array<string|int, mixed> $member The member.
	 * @param string                   $type   The type the rule wants, or '' for any.
	 */
	private static function type_matches( array $member, string $type ): bool {
		if ( '' === $type ) {
			return true;
		}
		$types = (array) ( $member['@type'] ?? array() );
		if ( array() === $types ) {
			return 'AggregateOffer' !== $type;
		}
		return in_array( $type, $types, true );
	}

	/**
	 * Runs the rule's test on one object.
	 *
	 * @param array<string, mixed> $rule  The rule.
	 * @param mixed                $node  The object read.
	 * @param string               $today YYYY-MM-DD.
	 * @return array{missing: bool, value: mixed}|null Null when the object passes.
	 */
	private static function apply( array $rule, $node, string $today ): ?array {
		$test = $rule['test'];
		if ( 'all_missing' === $test ) {
			foreach ( (array) $rule['property'] as $path ) {
				if ( ! self::is_missing( self::values( $node, $path ) ) ) {
					return null;
				}
			}
			return self::failed( true, null );
		}
		$values = self::values( $node, (string) $rule['property'] );
		foreach ( (array) ( $rule['alt'] ?? array() ) as $alt ) {
			if ( ! self::is_missing( $values ) ) {
				break;
			}
			$values = self::values( $node, $alt );
		}
		if ( 'missing' === $test ) {
			return self::is_missing( $values ) ? self::failed( true, null ) : null;
		}
		if ( 'min_list_items' === $test ) {
			return self::check_list( $node, $rule );
		}
		foreach ( $values as $value ) {
			if ( ! self::empty_value( $value ) && ! Rules::passes( $test, $value, $rule, $today ) ) {
				return self::failed( false, $value );
			}
		}
		return null;
	}

	/**
	 * The `min_list_items` test: the list is there and holds enough `ListItem` objects.
	 *
	 * @param mixed                $node The object read.
	 * @param array<string, mixed> $rule The rule.
	 * @return array{missing: bool, value: mixed}|null
	 */
	private static function check_list( $node, array $rule ): ?array {
		$list = is_array( $node ) ? ( $node[ $rule['property'] ] ?? null ) : null;
		if ( self::empty_value( $list ) ) {
			return self::failed( true, null );
		}
		$members = is_array( $list ) && self::is_list( $list ) ? $list : array( $list );
		$count   = count( array_filter( $members, static fn( $m ): bool => is_array( $m ) && self::type_matches( $m, 'ListItem' ) ) );
		return $count < (int) $rule['limit'] ? self::failed( false, $list ) : null;
	}

	/**
	 * The values at a path, one per branch through lists; a branch that ends early gives null.
	 *
	 * @param mixed  $node The object read.
	 * @param string $path Dotted path.
	 * @return array<int, mixed>
	 */
	private static function values( $node, string $path ): array {
		return self::walk( $node, explode( '.', $path ), '' );
	}

	/**
	 * One step of values().
	 *
	 * @param mixed    $node     Current value.
	 * @param string[] $segments Path left.
	 * @param string   $key      The key $node was read from.
	 * @return array<int, mixed>
	 */
	private static function walk( $node, array $segments, string $key ): array {
		if ( is_array( $node ) && array() !== $node && self::is_list( $node ) ) {
			$out = array();
			foreach ( $node as $member ) {
				$out = array_merge( $out, self::walk( $member, $segments, $key ) );
			}
			return $out;
		}
		if ( array() === $segments ) {
			return array( self::leaf( $node, $key ) );
		}
		$segment = array_shift( $segments );
		if ( is_array( $node ) ) {
			return self::walk( $node[ $segment ] ?? null, $segments, $segment );
		}
		if ( is_string( $node ) && 'name' === $segment && array() === $segments && in_array( $key, self::TEXT_OBJECTS, true ) ) {
			return array( $node );
		}
		return array( null );
	}

	/**
	 * An image or logo object is read by its `url`, then its `contentUrl`.
	 *
	 * @param mixed  $value The value.
	 * @param string $key   Its key.
	 * @return mixed
	 */
	private static function leaf( $value, string $key ) {
		if ( is_array( $value ) && in_array( $key, self::IMAGE_OBJECTS, true ) ) {
			return self::empty_value( $value['url'] ?? null ) ? ( $value['contentUrl'] ?? null ) : $value['url'];
		}
		return $value;
	}

	/**
	 * Missing: any branch is missing (SPEC F2: a path through a list is read on each member).
	 *
	 * @param array<int, mixed> $values From values().
	 */
	private static function is_missing( array $values ): bool {
		foreach ( $values as $value ) {
			if ( self::empty_value( $value ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * What failed: missing, or the value that is wrong.
	 *
	 * @param bool  $missing Whether the property is missing.
	 * @param mixed $value   The wrong value.
	 * @return array{missing: bool, value: mixed}
	 */
	private static function failed( bool $missing, $value ): array {
		return array(
			'missing' => $missing,
			'value'   => $value,
		);
	}

	/**
	 * Whether an array is a JSON list (PHP 8.0 has no array_is_list).
	 *
	 * @param array<int|string, mixed> $value The array.
	 */
	private static function is_list( array $value ): bool {
		return array_keys( $value ) === range( 0, count( $value ) - 1 );
	}

	/**
	 * Absent, null, an empty string or an empty list.
	 *
	 * @param mixed $value The value.
	 */
	private static function empty_value( $value ): bool {
		return null === $value || '' === $value || array() === $value;
	}

	/**
	 * Builds one finding in the shape SPEC §9 stores in a row's detail.
	 *
	 * @param array<string, mixed>               $rule    The rule.
	 * @param array{missing: bool, value: mixed} $failure What failed.
	 * @param string                             $prefix  Path prefix for "in each" rules.
	 * @param string                             $kind    Kind slug.
	 * @param int                                $index   Item index.
	 * @param string                             $source  Item source.
	 * @return array<string, mixed>
	 */
	private static function finding( array $rule, array $failure, string $prefix, string $kind, int $index, string $source ): array {
		$error    = 'error' === $rule['level'];
		$code     = $failure['missing'] ? ( $error ? 'missing_required' : 'missing_recommended' ) : ( $error ? 'invalid_value' : 'weak_value' );
		$property = is_array( $rule['property'] ) ? $rule['property'] : $prefix . $rule['property'];
		$finding  = array(
			'code'       => $code,
			'level'      => $rule['level'],
			'kind'       => $kind,
			'item'       => $index,
			'rule'       => $rule['id'],
			'property'   => $property,
			'message'    => '',
			'fix'        => Rules::fix( $rule, $source ),
			'learn_more' => Rules::FEATURES[ $rule['feature'] ] ?? '',
		);
		if ( ! $failure['missing'] ) {
			$value            = $failure['value'];
			$finding['value'] = mb_substr( is_scalar( $value ) ? (string) $value : (string) wp_json_encode( $value ), 0, 200 );
		}
		$finding['message'] = Rules::message( $rule, $code, $property, $finding['value'] ?? '' );
		return $finding;
	}
}
