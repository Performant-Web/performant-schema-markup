<?php
/**
 * Tests for the graph adapter (SPEC F1).
 *
 * @package Performant\SchemaMarkup
 */

namespace Performant\SchemaMarkup\Tests;

use Performant\SchemaMarkup\Output\GraphAdapter;
use Performant\SchemaMarkup\Output\Printer;
use WP_UnitTestCase;

/**
 * Covers GraphAdapter.
 */
class GraphAdapterTest extends WP_UnitTestCase {

	public function set_up(): void {
		parent::set_up();
		Printer::reset();
		GraphAdapter::listen();
	}

	public function tear_down(): void {
		remove_all_filters( 'wpseo_schema_graph' );
		remove_all_filters( 'rank_math/json_ld' );
		Printer::reset();
		parent::tear_down();
	}

	private function marker(): array {
		return json_decode( (string) preg_replace( '/^<!-- perfschema-check (.*) -->$/', '$1', Printer::marker() ), true );
	}

	public function test_yoast_graph_is_recorded_unchanged(): void {
		$graph = array(
			array(
				'@type' => 'Article',
				'@id'   => 'https://e.test/#article',
			),
			array(
				'@type' => 'Organization',
				'@id'   => 'https://e.test/#org',
			),
		);
		// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Yoast's hook.
		$out = apply_filters( 'wpseo_schema_graph', $graph, null );
		$this->assertSame( $graph, $out );
		$m = $this->marker();
		$this->assertSame( array( 'yoast' ), $m['fired'] );
		$this->assertSame( array( 'article', 'organization' ), $m['found']['yoast']['kinds'] );
		$this->assertSame( array( hash( 'crc32b', 'https://e.test/#article' ), hash( 'crc32b', 'https://e.test/#org' ) ), $m['found']['yoast']['ids'] );
	}

	public function test_rank_math_data_is_recorded_unchanged(): void {
		$data = array(
			'publisher'   => array(
				'@type' => 'Organization',
				'@id'   => 'https://e.test/#org',
			),
			'richSnippet' => array(
				'@graph' => array(
					array(
						'@type' => 'BlogPosting',
						'@id'   => 'https://e.test/#post',
					),
				),
			),
		);
		// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound,WordPress.NamingConventions.ValidHookName.UseUnderscores -- Rank Math's hook.
		$out = apply_filters( 'rank_math/json_ld', $data, null );
		$this->assertSame( $data, $out );
		$m = $this->marker();
		$this->assertSame( array( 'rankmath' ), $m['fired'] );
		$this->assertSame( array( 'article', 'organization' ), $m['found']['rankmath']['kinds'] );
		$this->assertCount( 2, $m['found']['rankmath']['ids'] );
	}
}
