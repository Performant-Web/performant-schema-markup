<?php
/**
 * Tests for the graph adapter (SPEC F1, F5).
 *
 * @package Performant\SchemaMarkup
 */

namespace Performant\SchemaMarkup\Tests;

use Performant\SchemaMarkup\Output\Builder;
use Performant\SchemaMarkup\Output\GraphAdapter;
use Performant\SchemaMarkup\Output\Printer;
use Performant\SchemaMarkup\Settings;
use WP_UnitTestCase;

/**
 * Covers GraphAdapter. The graphs below have the lab stubs' shapes (tests/lab/stubs).
 */
class GraphAdapterTest extends WP_UnitTestCase {

	public function set_up(): void {
		parent::set_up();
		delete_option( Settings::OPTION );
		update_option(
			Settings::ORG_OPTION,
			array(
				'name'      => 'Avery Lab',
				'logo'      => array(
					'id'     => 5,
					'url'    => 'https://example.org/logo.png',
					'width'  => 512,
					'height' => 512,
				),
				'telephone' => '+1 416 555 0100',
			),
			false
		);
		Builder::reset();
		Printer::reset();
		GraphAdapter::listen();
	}

	public function tear_down(): void {
		remove_all_filters( 'wpseo_schema_graph' );
		remove_all_filters( 'rank_math/json_ld' );
		Builder::reset();
		Printer::reset();
		parent::tear_down();
	}

	private function marker(): array {
		return json_decode( (string) preg_replace( '/^<!-- perfschema-check (.*) -->$/', '$1', Printer::marker() ), true );
	}

	/**
	 * Switch on with the given kinds on and ready, and the organisation name flag set.
	 *
	 * @param string[] $kinds Kind slugs.
	 */
	private function on( array $kinds = array( 'article', 'organization' ) ): void {
		Settings::set_enabled( true );
		foreach ( $kinds as $kind ) {
			Settings::set_kind( $kind, true );
			Settings::set_ready( $kind, true );
		}
		update_option( Settings::OPTION, array_replace( Settings::get(), array( 'org_name' => 1 ) ) );
		Printer::reset();
	}

	private function yoast( array $graph ) {
		// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Yoast's hook.
		return apply_filters( 'wpseo_schema_graph', $graph, new \stdClass() );
	}

	private function rank_math( array $data ) {
		// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound,WordPress.NamingConventions.ValidHookName.UseUnderscores -- Rank Math's hook.
		return apply_filters( 'rank_math/json_ld', $data, new \stdClass() );
	}

	/**
	 * The Yoast stub's graph for the current page.
	 *
	 * @param bool $local The stub's `yoast_local_business` setting.
	 */
	private function yoast_graph( bool $local = false ): array {
		$home  = home_url( '/' );
		$graph = array(
			array(
				'@type' => 'WebSite',
				'@id'   => $home . '#website',
				'url'   => $home,
			),
			$local
				? array(
					'@type'   => 'LocalBusiness',
					'@id'     => $home . '#organization',
					'name'    => 'Avery Lab',
					'address' => '1 Lab Street, Testville',
				)
				: array(
					'@type' => 'Organization',
					'@id'   => $home . '#organization',
					'name'  => 'Avery Lab',
					'url'   => $home,
				),
		);
		if ( is_singular( 'post' ) ) {
			$url     = (string) get_permalink();
			$graph[] = array(
				'@type'         => 'Article',
				'@id'           => $url . '#article',
				'headline'      => get_the_title(),
				'datePublished' => '2026-12-10T09:00:00+00:00',
				'author'        => array( '@id' => $home . '#/schema/person/1' ),
			);
		}
		return $graph;
	}

	/**
	 * The Rank Math stub's data on a post, without its `richSnippet` Article.
	 */
	private function rank_math_data(): array {
		$home = home_url( '/' );
		return array(
			'publisher' => array(
				'@type' => 'Organization',
				'@id'   => $home . '#organization',
				'name'  => 'Avery Lab',
				'url'   => $home,
			),
			'WebPage'   => array(
				'@type' => 'WebPage',
				'@id'   => (string) get_permalink() . '#webpage',
			),
		);
	}

	private function head(): string {
		ob_start();
		Printer::print_block();
		return (string) ob_get_clean();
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
		$out   = $this->yoast( $graph );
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
		$this->assertSame( $data, $this->rank_math( $data ) );
		$m = $this->marker();
		$this->assertSame( array( 'rankmath' ), $m['fired'] );
		$this->assertSame( array( 'article', 'organization' ), $m['found']['rankmath']['kinds'] );
		$this->assertCount( 2, $m['found']['rankmath']['ids'] );
	}

	public function test_yoast_organization_is_completed_with_telephone_and_logo(): void {
		$this->on();
		$this->go_to( home_url( '/' ) );
		$graph = $this->yoast_graph();
		$out   = $this->yoast( $graph );
		$orgs  = array_values( array_filter( $out, static fn( $item ) => 'Organization' === $item['@type'] ) );
		$this->assertCount( 1, $orgs );
		$this->assertSame( $graph[1]['@id'], $orgs[0]['@id'] );
		$this->assertSame( 'Avery Lab', $orgs[0]['name'] );
		$this->assertSame( home_url( '/' ), $orgs[0]['url'] );
		$this->assertSame( '+1 416 555 0100', $orgs[0]['telephone'] );
		$this->assertSame( 'https://example.org/logo.png', $orgs[0]['logo'] );
		$this->assertCount( 2, $out );
		$this->assertSame( '', $this->head() );
		$m = $this->marker();
		$this->assertEqualsCanonicalizing( array( 'telephone', 'logo' ), $m['added']['organization'] );
		$this->assertSame( array(), $m['printed'] );
		$this->assertSame( array( 'organization' ), $m['found']['yoast']['kinds'] );
	}

	public function test_rank_math_without_article_gets_ours_appended(): void {
		$this->on();
		$post = self::factory()->post->create( array( 'post_title' => 'Lab notes' ) );
		$this->go_to( get_permalink( $post ) );
		$data = $this->rank_math_data();
		$out  = $this->rank_math( $data );
		$this->assertArrayHasKey( 'perfschema_article', $out );
		$this->assertSame( get_permalink( $post ) . '#/perfschema/article', $out['perfschema_article']['@id'] );
		$this->assertSame( 'Lab notes', $out['perfschema_article']['headline'] );
		$articles = array_filter( $out, static fn( $item ) => 'Article' === ( $item['@type'] ?? '' ) );
		$this->assertCount( 1, $articles );
		$this->assertSame( $data['publisher'], $out['publisher'] );
		$this->assertSame( '', $this->head() );
		$m = $this->marker();
		$this->assertSame( array( 'article' ), $m['printed'] );
		$this->assertSame( array( 'organization' ), $m['found']['rankmath']['kinds'] );
	}

	public function test_yoast_article_author_is_left_byte_for_byte(): void {
		$this->on();
		$post = self::factory()->post->create();
		$this->go_to( get_permalink( $post ) );
		$graph   = $this->yoast_graph();
		$theirs  = wp_json_encode( $graph[2]['author'] );
		$out     = $this->yoast( $graph );
		$article = $out[2];
		$this->assertSame( $theirs, wp_json_encode( $article['author'] ) );
		$this->assertSame( $graph[2]['headline'], $article['headline'] );
		$this->assertSame( $graph[2]['datePublished'], $article['datePublished'] );
		$this->assertArrayHasKey( 'dateModified', $article );
		$this->assertCount( 3, $out );
		$added = $this->marker()['added']['article'];
		$this->assertNotContains( 'author', $added );
		$this->assertNotContains( 'headline', $added );
	}

	public function test_yoast_local_business_is_completed_and_no_organization_appended(): void {
		$this->on();
		$this->go_to( home_url( '/' ) );
		$graph = $this->yoast_graph( true );
		$out   = $this->yoast( $graph );
		$this->assertCount( 2, $out );
		$this->assertSame( 'LocalBusiness', $out[1]['@type'] );
		$this->assertSame( '+1 416 555 0100', $out[1]['telephone'] );
		$this->assertSame( '1 Lab Street, Testville', $out[1]['address'] );
		foreach ( $out as $item ) {
			$this->assertNotSame( 'Organization', $item['@type'] );
		}
		$m = $this->marker();
		$this->assertContains( 'telephone', $m['added']['organization'] );
		$this->assertSame( array(), $m['printed'] );
	}

	public function test_yoast_without_organization_gets_ours_appended(): void {
		$this->on();
		$this->go_to( home_url( '/' ) );
		$graph = array( $this->yoast_graph()[0] );
		$out   = $this->yoast( $graph );
		$this->assertCount( 2, $out );
		$this->assertSame( home_url( '/' ) . '#/perfschema/organization', $out[1]['@id'] );
		$this->assertSame( array( 'organization' ), $this->marker()['printed'] );
		// A second run of the filter doesn't append a second copy.
		$this->assertSame( $out, $this->yoast( $out ) );
	}

	public function test_rank_math_graph_member_is_completed(): void {
		$this->on();
		$this->go_to( home_url( '/' ) );
		$data = array(
			'richSnippet' => array(
				'@graph' => array(
					array(
						'@type' => 'WebPage',
						'@id'   => 'https://e.test/#webpage',
					),
					array(
						'@type' => 'Organization',
						'@id'   => 'https://e.test/#org',
						'name'  => 'Theirs',
					),
				),
			),
		);
		$out  = $this->rank_math( $data );
		$this->assertSame( 'Theirs', $out['richSnippet']['@graph'][1]['name'] );
		$this->assertSame( '+1 416 555 0100', $out['richSnippet']['@graph'][1]['telephone'] );
		$this->assertArrayNotHasKey( 'perfschema_organization', $out );
	}

	public function test_rank_math_product_gains_brand_and_none_is_appended(): void {
		if ( ! class_exists( 'WooCommerce' ) ) {
			$this->fail( 'WooCommerce must be active (SPEC §12; .dev.env WOOCOMMERCE=on).' );
		}
		$this->on( array( 'product' ) );
		$product = new \WC_Product_Simple();
		$product->set_name( 'Lab coat' );
		$product->set_status( 'publish' );
		$product->save();
		wp_set_object_terms( $product->get_id(), 'Northwind', 'product_brand' );
		$this->go_to( get_permalink( $product->get_id() ) );
		$url  = (string) get_permalink( $product->get_id() );
		$data = array(
			'richSnippet' => array(
				'@type' => 'Product',
				'@id'   => $url . '#product',
				'name'  => 'Lab coat',
			),
		);
		$out  = $this->rank_math( $data );
		$this->assertSame( 'Northwind', $out['richSnippet']['brand']['name'] );
		$this->assertSame( array( 'brand' ), $this->marker()['added']['product'] );
		Printer::reset();
		$none = array( 'WebPage' => $this->rank_math_data()['WebPage'] );
		$this->assertSame( $none, $this->rank_math( $none ) );
		$this->assertSame( $none, $this->yoast( $none ) );
		$this->assertSame( array(), $this->marker()['printed'] );
	}

	public function test_nothing_wanted_returns_input_identical_and_still_records(): void {
		$post  = self::factory()->post->create();
		$cases = array(
			'off'       => static function () {
				Settings::set_enabled( false );
			},
			'kind off'  => static function () {
				Settings::set_kind( 'article', false );
			},
			'not ready' => static function () {
				Settings::set_ready( 'article', false );
			},
		);
		foreach ( $cases as $case => $change ) {
			$this->on();
			$change();
			Printer::reset();
			$this->go_to( get_permalink( $post ) );
			$graph = array( $this->yoast_graph()[0] );
			$data  = $this->rank_math_data();
			$this->assertSame( $graph, $this->yoast( $graph ), $case );
			$this->assertSame( $data, $this->rank_math( $data ), $case );
			$m = $this->marker();
			$this->assertSame( array( 'yoast', 'rankmath' ), $m['fired'], $case );
			$this->assertSame( array( 'organization' ), $m['found']['rankmath']['kinds'], $case );
			$this->assertSame( array(), $m['printed'], $case );
		}
	}

	public function test_queries_of_ours_stay_within_budget(): void {
		global $wpdb;
		$this->on();
		$post  = self::factory()->post->create( array( 'post_author' => self::factory()->user->create() ) );
		$pages = array(
			home_url( '/' )        => 1,
			get_permalink( $post ) => 2,
		);
		foreach ( $pages as $url => $budget ) {
			foreach ( array( 'yoast', 'rank_math' ) as $source ) {
				$this->go_to( $url );
				Builder::reset();
				Printer::reset();
				$input  = 'yoast' === $source ? $this->yoast_graph() : $this->rank_math_data();
				$before = $wpdb->num_queries;
				$this->$source( $input );
				$this->assertLessThanOrEqual( $budget, $wpdb->num_queries - $before, "$source on $url" );
			}
		}
	}

	private function local_org(): void {
		update_option(
			Settings::ORG_OPTION,
			array_merge(
				(array) get_option( Settings::ORG_OPTION, array() ),
				array(
					'business_type' => 'Store',
					'price_range'   => '$$',
					'opening_hours' => array(
						array(
							'days'   => array( 'Monday' ),
							'opens'  => '09:00',
							'closes' => '17:00',
						),
					),
				)
			),
			false
		);
		Builder::reset();
	}

	public function test_a_local_business_gains_hours_and_price_range_and_keeps_its_type(): void {
		$this->local_org();
		$this->on();
		$this->go_to( home_url( '/' ) );
		$out = $this->yoast( $this->yoast_graph( true ) );
		$this->assertSame( 'LocalBusiness', $out[1]['@type'] );
		$this->assertSame( 'Avery Lab', $out[1]['name'] );
		$this->assertSame( '$$', $out[1]['priceRange'] );
		$this->assertSame( '09:00', $out[1]['openingHoursSpecification'][0]['opens'] );
	}

	public function test_an_organization_gets_neither_hours_nor_price_range(): void {
		$this->local_org();
		$this->on();
		$this->go_to( home_url( '/' ) );
		$out = $this->yoast( $this->yoast_graph() );
		$this->assertSame( 'Organization', $out[1]['@type'] );
		$this->assertArrayNotHasKey( 'priceRange', $out[1] );
		$this->assertArrayNotHasKey( 'openingHoursSpecification', $out[1] );
	}

	/**
	 * Breadcrumb on and ready for posts, on a post in "Notes" (F9).
	 */
	private function trail_post(): int {
		$this->on( array( 'breadcrumb' ) );
		Settings::set_trail( array( 'post' ), 'home' );
		Printer::reset();
		$cat  = self::factory()->category->create( array( 'name' => 'Notes' ) );
		$post = self::factory()->post->create(
			array(
				'post_title'    => 'Lab notes',
				'post_category' => array( $cat ),
			)
		);
		$this->go_to( get_permalink( $post ) );
		return $post;
	}

	private function their_trail(): array {
		return array(
			'@type'           => 'BreadcrumbList',
			'@id'             => (string) get_permalink() . '#breadcrumb',
			'itemListElement' => array(
				array(
					'@type'    => 'ListItem',
					'position' => 1,
					'name'     => 'Start',
					'item'     => home_url( '/' ),
				),
				array(
					'@type'    => 'ListItem',
					'position' => 2,
					'name'     => 'Lab notes',
				),
			),
		);
	}

	public function test_yoast_without_breadcrumb_gets_ours_and_no_block(): void {
		$post  = $this->trail_post();
		$graph = $this->yoast_graph();
		$out   = $this->yoast( $graph );
		$this->assertCount( count( $graph ) + 1, $out );
		$ours = end( $out );
		$this->assertSame( 'BreadcrumbList', $ours['@type'] );
		$this->assertSame( get_permalink( $post ) . '#/perfschema/breadcrumb', $ours['@id'] );
		$this->assertSame( array( 'Home', 'Notes', 'Lab notes' ), array_column( $ours['itemListElement'], 'name' ) );
		$this->assertSame( '', $this->head() );
		$this->assertSame( array( 'breadcrumb' ), $this->marker()['printed'] );
	}

	public function test_yoast_with_a_breadcrumb_is_left_byte_for_byte(): void {
		$this->trail_post();
		$graph   = $this->yoast_graph();
		$graph[] = $this->their_trail();
		$before  = wp_json_encode( $graph );
		$out     = $this->yoast( $graph );
		$this->assertSame( $before, wp_json_encode( $out ) );
		$this->assertSame( '', $this->head() );
		$this->assertSame( array(), $this->marker()['printed'] );
	}

	public function test_rank_math_without_breadcrumb_gets_ours_under_our_key(): void {
		$this->trail_post();
		$out = $this->rank_math( $this->rank_math_data() );
		$this->assertArrayHasKey( 'perfschema_breadcrumb', $out );
		$this->assertSame( 'BreadcrumbList', $out['perfschema_breadcrumb']['@type'] );
		$this->assertSame( '', $this->head() );
		$this->assertSame( array( 'breadcrumb' ), $this->marker()['printed'] );
	}

	public function test_rank_math_with_a_breadcrumb_is_left_byte_for_byte(): void {
		$this->trail_post();
		$data                   = $this->rank_math_data();
		$data['BreadcrumbList'] = $this->their_trail();
		$before                 = wp_json_encode( $data );
		$this->assertSame( $before, wp_json_encode( $this->rank_math( $data ) ) );
		$this->assertSame( array(), $this->marker()['printed'] );
	}
}
