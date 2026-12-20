<?php
/**
 * Listens on the Yoast SEO and Rank Math graph filters (SPEC F5).
 *
 * @package Performant\SchemaMarkup
 */

namespace Performant\SchemaMarkup\Output;

/**
 * For now it only records what the two sources print; adding comes with milestone 2.
 */
final class GraphAdapter {

	/**
	 * Hook the two filters.
	 */
	public static function listen(): void {
		add_filter( 'wpseo_schema_graph', array( self::class, 'yoast' ), 99, 2 );
		add_filter( 'rank_math/json_ld', array( self::class, 'rank_math' ), 99, 2 );
	}

	/**
	 * Yoast SEO's graph.
	 *
	 * @param mixed $graph   The graph.
	 * @param mixed $context Yoast's context (unused).
	 * @return mixed The graph, unchanged.
	 */
	public static function yoast( $graph, $context = null ) {
		unset( $context );
		Printer::fired( 'yoast' );
		if ( is_array( $graph ) ) {
			Printer::found( 'yoast', $graph );
		}
		return $graph;
	}

	/**
	 * Rank Math's data.
	 *
	 * @param mixed $data   The data.
	 * @param mixed $json_ld Rank Math's object (unused).
	 * @return mixed The data, unchanged.
	 */
	public static function rank_math( $data, $json_ld = null ) {
		unset( $json_ld );
		Printer::fired( 'rankmath' );
		if ( ! is_array( $data ) ) {
			return $data;
		}
		$items = array();
		foreach ( $data as $entity ) {
			if ( is_array( $entity ) && isset( $entity['@graph'] ) && is_array( $entity['@graph'] ) ) {
				$items = array_merge( $items, array_values( $entity['@graph'] ) );
			} else {
				$items[] = $entity;
			}
		}
		Printer::found( 'rankmath', $items );
		return $data;
	}
}
