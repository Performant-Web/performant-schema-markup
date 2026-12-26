<?php
/**
 * Listens on the Yoast SEO and Rank Math graph filters (SPEC F5).
 *
 * @package Performant\SchemaMarkup
 */

namespace Performant\SchemaMarkup\Output;

use Performant\SchemaMarkup\Check\Rules;

/**
 * Records what the two sources hold, then, for each wanted kind, completes their first item of that kind
 * or appends ours (Organization and Article only). Our breadcrumb trail goes in only where they hold none.
 * Their properties are never changed or removed.
 */
final class GraphAdapter {

	/**
	 * The kinds we can add to their data, in the order we add them.
	 */
	private const KINDS = array( 'organization', 'article', 'product' );

	/**
	 * Every `@id` of ours holds this.
	 */
	private const OURS = '#/perfschema/';

	/**
	 * Hook the two filters.
	 */
	public static function listen(): void {
		add_filter( 'wpseo_schema_graph', array( self::class, 'yoast' ), 99, 2 );
		add_filter( 'rank_math/json_ld', array( self::class, 'rank_math' ), 99, 2 );
	}

	/**
	 * Yoast SEO's graph: a flat list of nodes.
	 *
	 * @param mixed $graph   The graph.
	 * @param mixed $context Yoast's context (unused).
	 * @return mixed The graph, completed where a kind is wanted.
	 */
	public static function yoast( $graph, $context = null ) {
		unset( $context );
		Printer::fired( 'yoast' );
		if ( ! is_array( $graph ) ) {
			return $graph;
		}
		Printer::found( 'yoast', $graph );
		$paths = array();
		foreach ( array_keys( $graph ) as $key ) {
			$paths[] = array( $key, null );
		}
		return self::add(
			$graph,
			$paths,
			static function ( array $data, string $kind, array $ours ): array {
				unset( $kind );
				$data[] = $ours;
				return $data;
			}
		);
	}

	/**
	 * Rank Math's data: entities by key, some holding a `@graph` list.
	 *
	 * @param mixed $data    The data.
	 * @param mixed $json_ld Rank Math's object (unused).
	 * @return mixed The data, completed where a kind is wanted.
	 */
	public static function rank_math( $data, $json_ld = null ) {
		unset( $json_ld );
		Printer::fired( 'rankmath' );
		if ( ! is_array( $data ) ) {
			return $data;
		}
		$items = array();
		$paths = array();
		foreach ( $data as $key => $entity ) {
			if ( is_array( $entity ) && isset( $entity['@graph'] ) && is_array( $entity['@graph'] ) ) {
				foreach ( $entity['@graph'] as $index => $member ) {
					$items[] = $member;
					$paths[] = array( $key, $index );
				}
			} else {
				$items[] = $entity;
				$paths[] = array( $key, null );
			}
		}
		// Recorded as it came, before we touch it (F1).
		Printer::found( 'rankmath', $items );
		return self::add(
			$data,
			$paths,
			static function ( array $data, string $kind, array $ours ): array {
				$data[ 'perfschema_' . $kind ] = $ours;
				return $data;
			}
		);
	}

	/**
	 * For each wanted kind, complete their first item of it, or append ours when they hold none.
	 *
	 * @param array<int|string, mixed>                             $data   Their data.
	 * @param array<int, array{0: int|string, 1: int|string|null}> $paths  Where each of their items is.
	 * @param callable                                             $append Adds our whole item to the data.
	 * @return array<int|string, mixed>
	 */
	private static function add( array $data, array $paths, callable $append ): array {
		foreach ( self::KINDS as $kind ) {
			if ( ! Printer::wants( $kind ) ) {
				continue;
			}
			$path = self::find( $data, $paths, $kind );
			if ( false === $path ) {
				continue;
			}
			$ours = self::ours( $kind );
			if ( array() === $ours ) {
				continue;
			}
			if ( null === $path ) {
				if ( 'product' !== $kind ) {
					$data = $append( $data, $kind, $ours );
					Printer::printed( $kind );
				}
				continue;
			}
			$theirs = self::get( $data, $path );
			if ( 'organization' === $kind && 'local_business' !== self::kind_of( $theirs ) ) {
				// Local-business-only properties never go into another source's Organization (F10).
				unset( $ours['priceRange'], $ours['openingHoursSpecification'] );
			}
			$merged = Merger::merge( $theirs, $ours );
			if ( array() !== $merged['added'] ) {
				$data = self::set( $data, $path, $merged['item'] );
				Printer::added( $kind, $merged['added'] );
			}
		}
		return self::add_trail( $data, $paths, $append );
	}

	/**
	 * Append our trail when they hold no trail at all; theirs is never touched, and trails are never merged (F9).
	 *
	 * @param array<int|string, mixed>                             $data   Their data.
	 * @param array<int, array{0: int|string, 1: int|string|null}> $paths  Where each of their items is.
	 * @param callable                                             $append Adds our whole item to the data.
	 * @return array<int|string, mixed>
	 */
	private static function add_trail( array $data, array $paths, callable $append ): array {
		$post = get_queried_object();
		if ( ! Printer::wants( 'breadcrumb' ) || ! $post instanceof \WP_Post || null !== self::find( $data, $paths, 'breadcrumb' ) ) {
			return $data;
		}
		$ours = Builder::breadcrumb( $post );
		if ( array() === $ours ) {
			return $data;
		}
		Printer::printed( 'breadcrumb' );
		return $append( $data, 'breadcrumb', $ours );
	}

	/**
	 * Where their first item of a kind is: a path, null when there is none, false when ours is already there.
	 *
	 * @param array<int|string, mixed>                             $data  Their data.
	 * @param array<int, array{0: int|string, 1: int|string|null}> $paths Where each item is.
	 * @param string                                               $kind  Kind slug.
	 * @return array{0: int|string, 1: int|string|null}|null|false
	 */
	private static function find( array $data, array $paths, string $kind ) {
		// For Organization, a LocalBusiness is the item to complete.
		$kinds = 'organization' === $kind ? array( 'organization', 'local_business' ) : array( $kind );
		foreach ( $paths as $path ) {
			$item = self::get( $data, $path );
			if ( ! in_array( self::kind_of( $item ), $kinds, true ) ) {
				continue;
			}
			$id = $item['@id'] ?? '';
			if ( is_string( $id ) && str_contains( $id, self::OURS ) ) {
				// Already added on an earlier run of the filter.
				return false;
			}
			return $path;
		}
		return null;
	}

	/**
	 * Our item (or the properties) for a kind on this request.
	 *
	 * @param string $kind Kind slug.
	 * @return array<string, mixed>
	 */
	private static function ours( string $kind ): array {
		if ( 'organization' === $kind ) {
			return Builder::organization();
		}
		$post = get_queried_object();
		if ( 'article' === $kind ) {
			return $post instanceof \WP_Post ? Builder::article( $post ) : array();
		}
		$product = function_exists( 'wc_get_product' ) ? wc_get_product( get_queried_object_id() ) : null;
		return $product instanceof \WC_Product ? Builder::product_brand( $product ) : array();
	}

	/**
	 * An item's kind, from its `@type` (a string or a list).
	 *
	 * @param mixed $item An item.
	 */
	private static function kind_of( $item ): string {
		if ( ! is_array( $item ) ) {
			return '';
		}
		$types = array_filter( (array) ( $item['@type'] ?? array() ), 'is_string' );
		return Rules::kind_of( array_values( $types ) );
	}

	/**
	 * The item at a path.
	 *
	 * @param array<int|string, mixed>                 $data Their data.
	 * @param array{0: int|string, 1: int|string|null} $path Key, and index in its `@graph`.
	 * @return array<string, mixed>
	 */
	private static function get( array $data, array $path ): array {
		$item = null === $path[1] ? $data[ $path[0] ] : $data[ $path[0] ]['@graph'][ $path[1] ];
		return is_array( $item ) ? $item : array();
	}

	/**
	 * Replace the item at a path.
	 *
	 * @param array<int|string, mixed>                 $data Their data.
	 * @param array{0: int|string, 1: int|string|null} $path Key, and index in its `@graph`.
	 * @param array<string, mixed>                     $item The completed item.
	 * @return array<int|string, mixed>
	 */
	private static function set( array $data, array $path, array $item ): array {
		if ( null === $path[1] ) {
			$data[ $path[0] ] = $item;
		} else {
			$data[ $path[0] ]['@graph'][ $path[1] ] = $item;
		}
		return $data;
	}
}
