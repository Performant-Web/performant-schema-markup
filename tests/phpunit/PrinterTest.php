<?php
/**
 * Tests for the check marker (SPEC F1).
 *
 * @package Performant\SchemaMarkup
 */

namespace Performant\SchemaMarkup\Tests;

use Performant\SchemaMarkup\Check\Extractor;
use Performant\SchemaMarkup\Check\Fetcher;
use Performant\SchemaMarkup\Check\Rules;
use Performant\SchemaMarkup\Output\Printer;
use WP_UnitTestCase;

/**
 * Covers Printer.
 */
class PrinterTest extends WP_UnitTestCase {

	public function set_up(): void {
		parent::set_up();
		Printer::reset();
		remove_all_actions( 'wp_footer' ); // The theme's footer hooks are not under test.
	}

	public function tear_down(): void {
		Printer::reset();
		remove_all_filters( 'wpseo_schema_graph' );
		remove_all_actions( 'wp_footer' );
		parent::tear_down();
	}

	private function footer(): string {
		ob_start();
		do_action( 'wp_footer' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Core hook.
		return (string) ob_get_clean();
	}

	public function test_right_token_prints_one_marker(): void {
		$token = Fetcher::new_token();
		Printer::listen( $token );
		$this->assertNotFalse( has_filter( 'wpseo_schema_graph' ) );
		$out = $this->footer();
		$this->assertSame( 1, substr_count( $out, '<!-- perfschema-check ' ) );
		preg_match( '/<!-- perfschema-check (\{.*\}) -->/', $out, $m );
		$this->assertSame( array( 'fired', 'found', 'added', 'printed' ), array_keys( json_decode( $m[1], true ) ) );
		$this->assertStringContainsString( '"added":{}', $m[1] );
	}

	public function test_wrong_token_prints_nothing_and_hooks_nothing(): void {
		Fetcher::new_token();
		Printer::listen( 'wrong' );
		$this->assertFalse( has_filter( 'wpseo_schema_graph' ) );
		$this->assertStringNotContainsString( 'perfschema-check', $this->footer() );
	}

	public function test_query_counts(): void {
		global $wpdb;
		$token = Fetcher::new_token();
		wp_cache_flush();
		$before = $wpdb->num_queries;
		Printer::listen( $token );
		$this->assertLessThanOrEqual( 2, $wpdb->num_queries - $before );
		remove_all_filters( 'wpseo_schema_graph' );
		wp_cache_flush();
		$before = $wpdb->num_queries;
		Printer::listen( 'wrong' );
		$this->assertLessThanOrEqual( 2, $wpdb->num_queries - $before );
	}

	public function test_without_argument_nothing_is_hooked(): void {
		unset( $_GET['perfschema_check'] );
		global $wpdb;
		$before = $wpdb->num_queries;
		$hooked = has_action( 'wp' );
		Printer::register();
		$this->assertSame( 0, $wpdb->num_queries - $before );
		$this->assertSame( $hooked, has_action( 'wp' ), 'Nothing of ours is hooked on wp.' );
		$this->assertFalse( has_filter( 'wpseo_schema_graph' ) );
		$this->assertFalse( has_filter( 'rank_math/json_ld' ) );
		$this->assertFalse( has_filter( 'woocommerce_structured_data_product' ) );
	}

	public function test_marker_is_capped_at_2kb_and_reads_back(): void {
		$items = array();
		foreach ( array_keys( Rules::KINDS ) as $i => $kind ) {
			$type    = Rules::KINDS[ $kind ]['types'][0];
			$items[] = array(
				'@type' => $type,
				'@id'   => 'https://example.test/#k' . $i,
			);
		}
		for ( $i = 0; $i < 60; $i++ ) {
			$items[] = array(
				'@type' => 'Thing',
				'@id'   => 'https://example.test/#id' . $i,
			);
		}
		foreach ( array( 'yoast', 'rankmath', 'woocommerce' ) as $source ) {
			Printer::fired( $source );
			Printer::found( $source, $items );
		}
		$marker = Printer::marker();
		$this->assertLessThanOrEqual( 2048, strlen( $marker ) );
		$read = Extractor::extract( '<html><body>' . $marker . '</body></html>' );
		$data = json_decode( (string) preg_replace( '/^<!-- perfschema-check (.*) -->$/', '$1', $marker ), true );
		$this->assertSame( 50, count( $data['found']['yoast']['ids'] ) );
		$this->assertSame( array( 'yoast', 'rankmath', 'woocommerce' ), $data['fired'] );
		$this->assertSame( array_keys( Rules::KINDS ), $data['found']['yoast']['kinds'] );
		$this->assertSame( $data['fired'], $read['marker']['fired'] );
		$this->assertSame( $data['found']['yoast'], $read['marker']['found']['yoast'] );
	}
}
