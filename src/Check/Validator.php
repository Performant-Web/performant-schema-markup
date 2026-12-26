<?php
/**
 * Turns items into findings (SPEC F2).
 *
 * @package Performant\SchemaMarkup
 */

namespace Performant\SchemaMarkup\Check;

/**
 * Applies the property rules of rules.php to each item, and adds the page's own findings and
 * status (unparsable, duplicate, not shown, missing item). Pure: no query, no request.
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
	 * The values two items of one kind are compared on, for a duplicate's "They disagree on".
	 */
	private const COMPARED = array( 'name', 'headline', 'offers.price', 'url' );

	/**
	 * Kinds that count as a duplicate only on a post's own row (object_id above 0).
	 */
	private const SINGULAR_KINDS = array( 'article', 'product' );

	/**
	 * One page's findings and status (SPEC F2).
	 *
	 * @param array<string, mixed> $page    Extractor::extract()'s result.
	 * @param array<string, mixed> $context `object_id` (int), `is_product` (bool), `today` (YYYY-MM-DD, site time).
	 * @return array{findings: array<int, array<string, mixed>>, status: string, note: string, severity: int, errors: int, warnings: int, kinds: string, not_checked: string[]}
	 */
	public static function page( array $page, array $context ): array {
		$items    = array_values( is_array( $page['items'] ?? null ) ? $page['items'] : array() );
		$findings = self::unparsable( is_array( $page['unparsable'] ?? null ) ? $page['unparsable'] : array() );
		$added    = self::added_to( $items, is_array( $page['marker']['added'] ?? null ) ? $page['marker']['added'] : array() );
		foreach ( $items as $index => $item ) {
			array_push( $findings, ...self::item_findings( $item, $index, (string) ( $context['today'] ?? '' ) ) );
			array_push( $findings, ...self::shown_findings( $item, $index, $added[ $index ] ?? array(), $page ) );
		}
		array_push( $findings, ...self::duplicates( $items, (int) ( $context['object_id'] ?? 0 ) ) );
		if ( ! empty( $context['is_product'] ) && ! in_array( 'product', array_column( $items, 'kind' ), true ) ) {
			$findings[] = self::page_finding( 'missing_item', 'warning', 'product' );
		}
		if ( empty( $context['is_sample'] ) ) {
			array_push( $findings, ...self::breadcrumb_twice( $items ) );
		}
		return self::summary( $findings, $items );
	}

	/**
	 * One warning when a page that is not a sample page has a breadcrumb trail of ours and one of another source (SPEC F9).
	 *
	 * @param array<int, array<string, mixed>> $items The page's items.
	 * @return array<int, array<string, mixed>>
	 */
	private static function breadcrumb_twice( array $items ): array {
		$trails = array_values( wp_list_filter( $items, array( 'kind' => 'breadcrumb' ) ) );
		$other  = array_values( array_filter( $trails, static fn( array $item ): bool => 'ours' !== ( $item['source'] ?? '' ) ) );
		if ( array() === $other || count( $other ) === count( $trails ) ) {
			return array();
		}
		$source = (string) ( $other[0]['source'] ?? 'other' );
		return array(
			self::page_finding(
				'breadcrumb_twice',
				'warning',
				'breadcrumb',
				array(
					/* translators: %s: where the other trail comes from, such as "Yoast SEO". */
					'message' => sprintf( __( 'This page has two breadcrumb trails: ours and %s\'s.', 'performant-schema-markup' ), Rules::SOURCES[ $source ] ?? Rules::SOURCES['other'] ),
					'fix'     => Rules::page_fix( 'breadcrumb_twice' ),
					'ours'    => true,
				)
			),
		);
	}

	/**
	 * Status, severity and counts of a stored row from its findings, with no new request (SPEC F4).
	 *
	 * @param array<int, array<string, mixed>> $findings The row's findings.
	 * @param string                           $kinds    The row's kinds, comma-separated.
	 * @param string                           $status   The stored status: `unknown` or `none` stands when no known kind was found.
	 * @return array{status: string, severity: int, errors: int, warnings: int}
	 */
	public static function rescore( array $findings, string $kinds, string $status ): array {
		$levels = array_count_values( array_column( $findings, 'level' ) );
		$status = self::status( $levels['error'] ?? 0, count( $findings ), '' !== $kinds, 'unknown' === $status );
		return array(
			'status'   => $status,
			'severity' => Rules::SEVERITY[ $status ],
			'errors'   => $levels['error'] ?? 0,
			'warnings' => $levels['warning'] ?? 0,
		);
	}

	/**
	 * One unparsable finding per block, quoting the block's start.
	 *
	 * @param array<int, mixed> $blocks The extractor's unparsable blocks (first 200 characters each).
	 * @return array<int, array<string, mixed>>
	 */
	private static function unparsable( array $blocks ): array {
		$out = array();
		foreach ( $blocks as $block ) {
			$out[] = self::page_finding( 'unparsable', 'error', '', array( 'value' => mb_substr( (string) $block, 0, 200 ) ) );
		}
		return $out;
	}

	/**
	 * Which item received the properties the marker says we added: the first item of that kind
	 * from another source (for `organization`, a `local_business` item counts, as in F5).
	 *
	 * @param array<int, array<string, mixed>> $items The page's items.
	 * @param array<mixed>                     $added The marker's `added`: kind => property names.
	 * @return array<int, string[]> Item index => property names we added to it.
	 */
	private static function added_to( array $items, array $added ): array {
		$out = array();
		foreach ( $added as $kind => $properties ) {
			if ( ! is_array( $properties ) ) {
				continue;
			}
			foreach ( $items as $index => $item ) {
				$item_kind = $item['kind'] ?? '';
				if ( 'ours' !== ( $item['source'] ?? '' ) && ( $item_kind === $kind || ( 'organization' === $kind && 'local_business' === $item_kind ) ) ) {
					$out[ $index ] = array_merge( $out[ $index ] ?? array(), array_filter( $properties, 'is_string' ) );
					break;
				}
			}
		}
		return $out;
	}

	/**
	 * The item's shown properties that have a value the page doesn't show: `not_shown_ours` for
	 * what this plugin printed (an item of ours, or a property it added), `not_shown` otherwise.
	 *
	 * @param array<string, mixed> $item  The item.
	 * @param int                  $index Its index.
	 * @param string[]             $added Properties this plugin added to it.
	 * @param array<string, mixed> $page  The page, for its text and images.
	 * @return array<int, array<string, mixed>>
	 */
	private static function shown_findings( array $item, int $index, array $added, array $page ): array {
		$kind   = (string) ( $item['kind'] ?? '' );
		$source = (string) ( $item['source'] ?? 'other' );
		$data   = is_array( $item['data'] ?? null ) ? $item['data'] : array();
		$text   = (string) ( $page['text'] ?? '' );
		$images = is_array( $page['images'] ?? null ) ? $page['images'] : array();
		$out    = array();
		foreach ( Rules::SHOWN[ $kind ] ?? array() as $property ) {
			$value = $data[ $property ] ?? null;
			if ( self::empty_value( is_string( $value ) ? trim( $value ) : $value ) || Visible::is_shown( $property, $value, $text, $images ) ) {
				continue;
			}
			$ours  = 'ours' === $source || in_array( $property, $added, true );
			$code  = $ours ? 'not_shown_ours' : 'not_shown';
			$extra = array(
				'item'       => $index,
				'property'   => $property,
				'message'    => Rules::page_message( $code, $property ),
				'fix'        => Rules::page_fix( $code, $source ),
				'learn_more' => Rules::GUIDELINES,
			);
			if ( $ours ) {
				$extra['action'] = 'leave_it_out';
			}
			$out[] = self::page_finding( $code, $ours ? 'error' : 'warning', $kind, $extra );
		}
		return $out;
	}

	/**
	 * One duplicate finding per kind that has more than one item where that counts, in kinds order.
	 *
	 * @param array<int, array<string, mixed>> $items     The page's items (same @id already merged).
	 * @param int                              $object_id The row's object ID; 0 for the home page as latest posts.
	 * @return array<int, array<string, mixed>>
	 */
	private static function duplicates( array $items, int $object_id ): array {
		$out = array();
		foreach ( array_keys( Rules::KINDS ) as $kind ) {
			if ( 'breadcrumb' === $kind || ( $object_id < 1 && in_array( $kind, self::SINGULAR_KINDS, true ) ) ) {
				continue;
			}
			$same = array_values( wp_list_filter( $items, array( 'kind' => $kind ) ) );
			if ( count( $same ) > 1 ) {
				$out[] = self::duplicate( $kind, $same );
			}
		}
		return $out;
	}

	/**
	 * The duplicate finding for the items of one kind.
	 *
	 * @param string                           $kind Kind slug.
	 * @param array<int, array<string, mixed>> $same Its items, in page order.
	 * @return array<string, mixed>
	 */
	private static function duplicate( string $kind, array $same ): array {
		$sources = array_values( array_unique( array_map( static fn( array $item ): string => (string) ( $item['source'] ?? 'other' ), $same ) ) );
		$names   = array_map( static fn( string $source ): string => Rules::SOURCES[ $source ] ?? Rules::SOURCES['other'], $sources );
		/* translators: 1: number of items, 2: kind, such as "Article", 3: where they come from, such as "Yoast SEO and Rank Math". */
		$message = sprintf( __( 'This page has %1$d %2$s items, from %3$s.', 'performant-schema-markup' ), count( $same ), Rules::KINDS[ $kind ]['name'], self::join( $names ) );
		$differ  = self::disagreements( $same );
		if ( array() !== $differ ) {
			$quoted = array_map( static fn( string $path ): string => '`' . $path . '`', $differ );
			/* translators: %s: property names, such as "`headline` and `url`". */
			$message .= ' ' . sprintf( __( 'They disagree on %s.', 'performant-schema-markup' ), self::join( $quoted ) );
		}
		$ours  = in_array( 'ours', $sources, true );
		$extra = array(
			'message' => $message,
			'fix'     => Rules::page_fix( 'duplicate', $ours ? 'ours' : '' ),
		);
		if ( $ours ) {
			$extra['action'] = 'stop_adding_ours';
		}
		return self::page_finding( 'duplicate', 'error', $kind, $extra );
	}

	/**
	 * The compared properties on which the items hold different values; a value missing on one
	 * item is not a disagreement.
	 *
	 * @param array<int, array<string, mixed>> $same Items of one kind.
	 * @return string[]
	 */
	private static function disagreements( array $same ): array {
		$out = array();
		foreach ( self::COMPARED as $path ) {
			$seen = array();
			foreach ( $same as $item ) {
				$data = is_array( $item['data'] ?? null ) ? $item['data'] : array();
				foreach ( self::values( $data, $path ) as $value ) {
					if ( ! self::empty_value( $value ) ) {
						$seen[ Extractor::clean( is_scalar( $value ) ? (string) $value : (string) wp_json_encode( $value ) ) ] = true;
						break;
					}
				}
			}
			if ( count( $seen ) > 1 ) {
				$out[] = $path;
			}
		}
		return $out;
	}

	/**
	 * Words joined with ", " and a final " and ".
	 *
	 * @param string[] $words The words.
	 */
	private static function join( array $words ): string {
		$last = (string) array_pop( $words );
		if ( array() === $words ) {
			return $last;
		}
		/* translators: 1: a list of names separated by commas, 2: the last name. */
		return sprintf( __( '%1$s and %2$s', 'performant-schema-markup' ), implode( ', ', $words ), $last );
	}

	/**
	 * A finding that is not a property rule, in the same shape as a rule's finding.
	 *
	 * @param string               $code  One of Rules::PAGE_CODES.
	 * @param string               $level `error` or `warning`.
	 * @param string               $kind  Kind slug, or '' for a block.
	 * @param array<string, mixed> $extra Keys that differ from the defaults.
	 * @return array<string, mixed>
	 */
	private static function page_finding( string $code, string $level, string $kind, array $extra = array() ): array {
		$feature = Rules::KIND_FEATURE[ $kind ] ?? '';
		$finding = array(
			'code'       => $code,
			'level'      => $level,
			'kind'       => $kind,
			'item'       => null,
			'rule'       => '',
			'property'   => '',
			'message'    => Rules::page_message( $code ),
			'fix'        => Rules::page_fix( $code ),
			'learn_more' => Rules::FEATURES[ $feature ] ?? Rules::GUIDELINES,
		);
		return array_merge( $finding, $extra );
	}

	/**
	 * The page's status, counts, kinds and unknown types from its findings and items.
	 *
	 * @param array<int, array<string, mixed>> $findings The findings, in order.
	 * @param array<int, array<string, mixed>> $items    The page's items.
	 * @return array{findings: array<int, array<string, mixed>>, status: string, note: string, severity: int, errors: int, warnings: int, kinds: string, not_checked: string[]}
	 */
	private static function summary( array $findings, array $items ): array {
		$levels      = array_count_values( array_column( $findings, 'level' ) );
		$found       = array_column( $items, 'kind' );
		$kinds       = array_values( array_intersect( array_keys( Rules::KINDS ), $found ) );
		$not_checked = array();
		foreach ( $items as $item ) {
			if ( '' === ( $item['kind'] ?? '' ) ) {
				array_push( $not_checked, ...(array) ( $item['types'] ?? array() ) );
			}
		}
		$status = self::status( $levels['error'] ?? 0, count( $findings ), array() !== $kinds, array() !== $items );
		return array(
			'findings'    => $findings,
			'status'      => $status,
			'note'        => Rules::status_note( $status ),
			'severity'    => Rules::SEVERITY[ $status ],
			'errors'      => $levels['error'] ?? 0,
			'warnings'    => $levels['warning'] ?? 0,
			'kinds'       => implode( ',', $kinds ),
			'not_checked' => array_values( array_unique( $not_checked ) ),
		);
	}

	/**
	 * The first matching line of SPEC F2's status table, lines 2 to 6 (`failed` is the runner's).
	 *
	 * @param int  $errors    Findings of level error.
	 * @param int  $findings  All findings.
	 * @param bool $has_known Whether an item of a known kind is on the page.
	 * @param bool $has_items Whether any item is on the page.
	 */
	private static function status( int $errors, int $findings, bool $has_known, bool $has_items ): string {
		if ( $errors > 0 ) {
			return 'error';
		}
		if ( $findings > 0 ) {
			return 'warning';
		}
		if ( $has_known ) {
			return 'ok';
		}
		return $has_items ? 'unknown' : 'none';
	}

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
