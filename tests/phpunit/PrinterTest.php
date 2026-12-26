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

	/**
	 * The marker's data, read by pattern so a change of framing fails loudly.
	 *
	 * @return array<string, mixed>
	 */
	private function marker_json(): array {
		$this->assertSame( 1, preg_match( '/^<!-- perfschema-check (.*) -->$/', Printer::marker(), $m ) );
		return json_decode( $m[1], true );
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
		// Entities, not tags: wp_strip_all_tags() removes literal tags before Builder decodes entities, so only entities reach the JSON.
		$post = self::factory()->post->create( array( 'post_title' => 'Hi &lt;/script&gt;&lt;b&gt;there' ) );
		$this->go_to( get_permalink( $post ) );
		Printer::start( null );
		ob_start();
		do_action( 'wp_head' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Core hook.
		$out = (string) ob_get_clean();
		$this->assertSame( 1, substr_count( $out, 'data-perfschema>' ) );
		// Other plugins (WooCommerce) print their own scripts in wp_head: look at ours only.
		preg_match( '/<script[^>]*data-perfschema>(.*?)<\/script>/s', $out, $m );
		// JSON_HEX_TAG encodes every '<' in the data, so nothing in it can close our script early.
		$this->assertStringNotContainsString( '<', $m[1], 'Nothing in the data closes our script early.' );
		$data = json_decode( $m[1], true );
		$this->assertSame( JSON_ERROR_NONE, json_last_error(), 'our block is whole JSON, not cut at a closing tag' );
		$this->assertIsArray( $data );
		$this->assertSame( 'Hi </script><b>there', $data['@graph'][0]['headline'], 'the title arrives intact, escaped only in the markup' );
		$this->assertSame( array( 'article' ), $this->marker_json()['printed'] );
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
		$data = $this->marker_json();
		$this->assertSame( array( 'organization' => array( 'telephone', 'logo' ) ), $data['added'] );
		$this->assertSame( array( 'article' ), $data['printed'] );
	}

	public function test_wanted_cases_that_give_nothing_or_more(): void {
		$this->on();
		$page = self::factory()->post->create( array( 'post_type' => 'page' ) );
		$this->go_to( get_permalink( $page ) );
		$this->assertSame( array(), Printer::wanted(), 'A page has no article type.' );

		register_post_type( 'perfschema_pend', array( 'public' => true ) );
		Settings::set_article_type( 'perfschema_pend', 'Article' );
		$pending = self::factory()->post->create( array( 'post_type' => 'perfschema_pend' ) );
		$this->go_to( get_permalink( $pending ) );
		$this->assertSame( array(), Printer::wanted(), 'A pending post type waits for a check.' );
		unregister_post_type( 'perfschema_pend' );

		$split = self::factory()->post->create( array( 'post_content' => 'One<!--nextpage-->Two' ) );
		$this->go_to( add_query_arg( 'page', 2, get_permalink( $split ) ) );
		$this->assertSame( 2, (int) get_query_var( 'page' ) );
		$this->assertSame( array(), Printer::wanted(), 'Page 2 of a split post.' );

		Settings::set_kind( 'article', false );
		Printer::reset();
		$this->go_to( get_permalink( self::factory()->post->create() ) );
		$this->assertSame( array(), Printer::wanted(), 'Article kind off.' );
	}

	public function test_wanted_static_front_page_with_article_type_gives_both(): void {
		$this->on();
		Settings::set_article_type( 'page', 'Article' );
		Settings::clear_pending( 'page' );
		$front = self::factory()->post->create( array( 'post_type' => 'page' ) );
		update_option( 'show_on_front', 'page' );
		update_option( 'page_on_front', $front );
		$this->go_to( home_url( '/' ) );
		$wanted = Printer::wanted();
		sort( $wanted ); // The issue compares kinds, not order.
		$this->assertSame( array( 'article', 'organization' ), $wanted );
	}

	public function test_wanted_single_product_gives_product(): void {
		$this->assertTrue( class_exists( 'WooCommerce' ), 'WooCommerce must be active (SPEC §12).' );
		$this->on( array( 'product' ) );
		$product = self::factory()->post->create( array( 'post_type' => 'product' ) );
		$this->go_to( get_permalink( $product ) );
		$this->assertSame( array( 'product' ), Printer::wanted() );
	}

	public function test_marker_with_every_field_at_its_cap_stays_in_2kb(): void {
		foreach ( array_keys( Rules::KINDS ) as $kind ) {
			Printer::printed( $kind );
		}
		// What the adapters add: ten of our properties on each of the three kinds they merge into.
		$props = array( 'headline', 'datePublished', 'dateModified', 'author', 'image', 'telephone', 'logo', 'sameAs', 'address', 'brand' );
		foreach ( array( 'article', 'organization', 'product' ) as $kind ) {
			Printer::added( $kind, $props );
		}
		$items = array();
		for ( $i = 0; $i < 60; $i++ ) {
			$items[] = array(
				'@type' => 'Article',
				'@id'   => 'https://example.test/#id' . $i,
			);
		}
		foreach ( array( 'yoast', 'rankmath', 'woocommerce' ) as $source ) {
			Printer::fired( $source );
			Printer::found( $source, $items );
		}
		$this->assertLessThanOrEqual( 2048, strlen( Printer::marker() ) );
		$this->assertSame( array_keys( Rules::KINDS ), $this->marker_json()['printed'] );
	}

	public function test_off_hooks_nothing_without_token(): void {
		unset( $_GET['perfschema_check'] );
		Printer::register();
		$this->assertFalse( has_action( 'wp_head', array( Printer::class, 'print_block' ) ) );
	}

	public function test_off_with_a_valid_token_prints_only_the_marker(): void {
		$this->on();
		Settings::set_enabled( false );
		Printer::start( Fetcher::new_token() );
		$this->go_to( get_permalink( self::factory()->post->create() ) );
		$this->assertFalse( has_action( 'wp_head', array( Printer::class, 'print_block' ) ) );
		$this->assertNotFalse( has_action( 'wp_footer', array( Printer::class, 'print_marker' ) ) );
		$this->assertSame( array(), $this->marker_json()['printed'] );
	}

	/**
	 * Switch on with `breadcrumb` on and ready for the given post types (F9).
	 *
	 * @param string[] $types Post types in `trail_types`.
	 */
	private function trail_on( array $types = array( 'post', 'page' ) ): void {
		$this->on( array( 'breadcrumb' ) );
		Settings::set_trail( $types, 'home' );
		Printer::reset();
	}

	private function our_block(): ?array {
		ob_start();
		Printer::print_block();
		$out = (string) ob_get_clean();
		return preg_match( '/<script[^>]*data-perfschema>(.*?)<\/script>/s', $out, $m ) ? json_decode( $m[1], true ) : null;
	}

	public function test_breadcrumb_not_wanted_when_off_switch_off_or_type_not_in_trail_types(): void {
		$post  = self::factory()->post->create();
		$cases = array(
			'plugin off'        => static function () {
				Settings::set_enabled( false );
			},
			'breadcrumb off'    => static function () {
				Settings::set_kind( 'breadcrumb', false );
			},
			'not ready'         => static function () {
				Settings::set_ready( 'breadcrumb', false );
			},
			'not in trail list' => static function () {
				Settings::set_trail( array( 'page' ), 'home' );
			},
		);
		foreach ( $cases as $case => $change ) {
			$this->trail_on();
			$change();
			Printer::reset();
			$this->go_to( get_permalink( $post ) );
			$this->assertNotContains( 'breadcrumb', Printer::wanted(), $case );
			$this->assertNull( $this->our_block(), $case );
		}
	}

	public function test_breadcrumb_not_wanted_on_home_paged_or_password(): void {
		$this->trail_on();
		$this->go_to( home_url( '/' ) );
		$this->assertNotContains( 'breadcrumb', Printer::wanted() );
		$split = self::factory()->post->create( array( 'post_content' => 'One<!--nextpage-->Two' ) );
		$this->go_to( add_query_arg( 'page', 2, get_permalink( $split ) ) );
		$this->assertNotContains( 'breadcrumb', Printer::wanted() );
		$locked = self::factory()->post->create( array( 'post_password' => 'x' ) );
		$this->go_to( get_permalink( $locked ) );
		$this->assertNotContains( 'breadcrumb', Printer::wanted() );
		$page = self::factory()->post->create( array( 'post_type' => 'page' ) );
		$this->go_to( get_permalink( $page ) );
		$this->assertContains( 'breadcrumb', Printer::wanted() );
	}

	public function test_ready_post_without_graph_filter_gets_breadcrumb_in_our_block(): void {
		$this->trail_on();
		$cat  = self::factory()->category->create( array( 'name' => 'Notes' ) );
		$post = self::factory()->post->create(
			array(
				'post_title'    => 'Lab notes',
				'post_category' => array( $cat ),
			)
		);
		$this->go_to( get_permalink( $post ) );
		$data  = $this->our_block();
		$lists = array_values( array_filter( $data['@graph'] ?? array(), static fn( $item ) => 'BreadcrumbList' === $item['@type'] ) );
		$this->assertCount( 1, $lists );
		$this->assertSame( array( 'Home', 'Notes', 'Lab notes' ), array_column( $lists[0]['itemListElement'], 'name' ) );
		$this->assertSame( array( 'breadcrumb' ), $this->marker_json()['printed'] );
	}

	public function test_breadcrumb_costs_at_most_one_query_and_one_kilobyte(): void {
		global $wpdb;
		$cat  = self::factory()->category->create( array( 'name' => 'Notes' ) );
		$post = self::factory()->post->create( array( 'post_category' => array( $cat ) ) );
		$runs = array();
		foreach ( array( array( 'article' ), array( 'article', 'breadcrumb' ) ) as $kinds ) {
			$this->on( $kinds );
			Settings::set_trail( array( 'post' ), 'home' );
			Printer::reset();
			$this->go_to( get_permalink( $post ) );
			wp_cache_delete( $post, 'category_relationships' );
			$before = $wpdb->num_queries;
			$data   = $this->our_block();
			$runs[] = $wpdb->num_queries - $before;
		}
		$this->assertLessThanOrEqual( $runs[0] + 1, $runs[1] );
		$lists = array_values( array_filter( $data['@graph'], static fn( $item ) => 'BreadcrumbList' === $item['@type'] ) );
		$this->assertLessThanOrEqual( 1024, strlen( (string) wp_json_encode( $lists[0], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ) ) );
	}
}
