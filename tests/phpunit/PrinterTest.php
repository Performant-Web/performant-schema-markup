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
use Performant\SchemaMarkup\Settings;
use WP_UnitTestCase;

/**
 * Covers Printer.
 */
class PrinterTest extends WP_UnitTestCase {

	public function set_up(): void {
		parent::set_up();
		Printer::reset();
		remove_all_actions( 'wp_footer' ); // The theme's footer hooks are not under test.
		// WooCommerce hooks this one itself: this test is about what we add.
		remove_all_filters( 'woocommerce_structured_data_product' );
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
		Settings::get();
		$before = $wpdb->num_queries;
		$wp_cbs = isset( $GLOBALS['wp_filter']['wp'] ) ? count( $GLOBALS['wp_filter']['wp']->callbacks, COUNT_RECURSIVE ) : 0;
		Printer::register();
		$this->assertSame( 0, $wpdb->num_queries - $before );
		$after = isset( $GLOBALS['wp_filter']['wp'] ) ? count( $GLOBALS['wp_filter']['wp']->callbacks, COUNT_RECURSIVE ) : 0;
		$this->assertSame( $wp_cbs, $after, 'Nothing of ours is hooked on wp.' );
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

	private function on( array $kinds = array( 'article', 'organization' ) ): void {
		Settings::set_enabled( true );
		foreach ( $kinds as $kind ) {
			Settings::set_kind( $kind, true );
			Settings::set_ready( $kind, true );
		}
		update_option(
			Settings::OPTION,
			array_replace( Settings::get(), array( 'org_name' => 1 ) )
		);
		Printer::reset();
	}

	public function test_wanted_for_front_page_post_page_and_password(): void {
		$this->on();
		$post = self::factory()->post->create();
		$this->go_to( home_url( '/' ) );
		$this->assertSame( array( 'organization' ), Printer::wanted() );
		$this->go_to( home_url( '/?paged=2' ) );
		$this->assertSame( array(), Printer::wanted() );
		update_option( 'show_on_front', 'page' );
		update_option( 'page_on_front', self::factory()->post->create( array( 'post_type' => 'page' ) ) );
		$this->go_to( home_url( '/' ) );
		$this->assertSame( array( 'organization' ), Printer::wanted() );
		$this->go_to( get_permalink( $post ) );
		$this->assertSame( array( 'article' ), Printer::wanted() );
		$locked = self::factory()->post->create( array( 'post_password' => 'x' ) );
		$this->go_to( get_permalink( $locked ) );
		$this->assertSame( array(), Printer::wanted() );
		$this->go_to( get_permalink( (int) get_option( 'page_on_front' ) ) );
		$this->assertSame( array( 'organization' ), Printer::wanted() );
	}

	public function test_wanted_is_empty_when_off_or_not_ready_and_makes_no_query(): void {
		global $wpdb;
		$post = self::factory()->post->create();
		$this->on();
		$this->go_to( get_permalink( $post ) );
		$before = $wpdb->num_queries;
		Printer::wanted();
		$this->assertSame( 0, $wpdb->num_queries - $before );
		Settings::set_ready( 'article', false );
		$this->assertSame( array(), Printer::wanted() );
		Settings::set_ready( 'article', true );
		Settings::set_enabled( false );
		$this->assertSame( array(), Printer::wanted() );
	}

	public function test_block_prints_one_article_and_escapes_script(): void {
		$this->on();
		$post = self::factory()->post->create( array( 'post_title' => 'Hi </script><b>there' ) );
		$this->go_to( get_permalink( $post ) );
		Printer::start( null );
		ob_start();
		do_action( 'wp_head' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Core hook.
		$out = (string) ob_get_clean();
		$this->assertSame( 1, substr_count( $out, 'data-perfschema>' ) );
		// Other plugins (WooCommerce) print their own scripts in wp_head: look at ours only.
		preg_match( '/<script[^>]*data-perfschema>(.*?)<\/script>/s', $out, $m );
		$this->assertStringNotContainsString( '</script', $m[1], 'Nothing in the data closes our script early.' );
		$data = json_decode( $m[1], true );
		$this->assertStringNotContainsString( '<', $data['@graph'][0]['headline'] );
		$this->assertSame( array( 'article' ), json_decode( substr( Printer::marker(), 21, -4 ), true )['printed'] );
	}

	public function test_yoast_fired_prints_nothing_and_added_reads_back(): void {
		$this->on();
		$post = self::factory()->post->create();
		$this->go_to( get_permalink( $post ) );
		Printer::fired( 'yoast' );
		ob_start();
		Printer::print_block();
		$this->assertSame( '', ob_get_clean() );
		Printer::added( 'organization', array( 'telephone', 'logo' ) );
		Printer::printed( 'article' );
		$data = json_decode( substr( Printer::marker(), 21, -4 ), true );
		$this->assertSame( array( 'organization' => array( 'telephone', 'logo' ) ), $data['added'] );
		$this->assertSame( array( 'article' ), $data['printed'] );
	}

	public function test_off_hooks_nothing_without_token(): void {
		unset( $_GET['perfschema_check'] );
		Printer::register();
		$this->assertFalse( has_action( 'wp_head', array( Printer::class, 'print_block' ) ) );
	}
}
