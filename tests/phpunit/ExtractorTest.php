<?php
/**
 * Tests for the page reader (SPEC F1).
 *
 * @package Performant\SchemaMarkup
 */

namespace Performant\SchemaMarkup\Tests;

use Performant\SchemaMarkup\Check\Extractor;
use WP_UnitTestCase;

/**
 * Covers Extractor.
 */
class ExtractorTest extends WP_UnitTestCase {

	private function fixture( string $name ): string {
		return (string) file_get_contents( __DIR__ . '/../fixtures/html/' . $name ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Local fixture.
	}

	private function page( string $json_blocks ): string {
		return '<html><head>' . $json_blocks . '</head><body></body></html>';
	}

	private function block( string $json ): string {
		return '<script type="application/ld+json">' . $json . '</script>';
	}

	public function test_three_blocks(): void {
		$page = Extractor::extract( $this->fixture( 'three-blocks.html' ) );
		$this->assertSame( array( 'article', '', 'organization', 'breadcrumb', 'breadcrumb' ), array_column( $page['items'], 'kind' ) );
		$this->assertSame( array( 0, 1, 1, 2, 2 ), array_column( $page['items'], 'block' ) );
	}

	public function test_author_reference(): void {
		$page = Extractor::extract( $this->fixture( 'author-ref.html' ) );
		$this->assertSame( 'Avery Lab', $page['items'][0]['data']['author']['name'] );
	}

	public function test_reference_to_unknown_id_and_cycle(): void {
		$html = $this->page( $this->block( '[{"@type":"Article","@id":"#a","author":{"@id":"#nope"},"about":{"@id":"#b"}},{"@type":"Thing","@id":"#b","about":{"@id":"#b"}}]' ) );
		$page = Extractor::extract( $html );
		$this->assertSame( array( '@id' => '#nope' ), $page['items'][0]['data']['author'] );
		$this->assertSame( 'Thing', $page['items'][0]['data']['about']['@type'] );
	}

	public function test_list_of_references(): void {
		$html = $this->page( $this->block( '[{"@type":"Article","author":[{"@id":"#p1"},{"@id":"#p2"}]},{"@type":"Person","@id":"#p1","name":"A"},{"@type":"Person","@id":"#p2","name":"B"}]' ) );
		$page = Extractor::extract( $html );
		$this->assertSame( array( 'A', 'B' ), array_column( $page['items'][0]['data']['author'], 'name' ) );
	}

	public function test_trailing_comma_is_unparsable_and_others_still_read(): void {
		$page = Extractor::extract( $this->fixture( 'trailing-comma.html' ) );
		$this->assertCount( 1, $page['unparsable'] );
		$this->assertCount( 1, $page['items'] );
		$this->assertSame( 'organization', $page['items'][0]['kind'] );
	}

	public function test_sources(): void {
		$marker = '<!-- perfschema-check ' . wp_json_encode(
			array(
				'fired'   => array( 'yoast' ),
				'found'   => array(
					'yoast'       => array(
						'kinds' => array( 'article' ),
						'ids'   => array( hash( 'crc32b', 'https://example.org/p/#article' ) ),
					),
					'woocommerce' => array(
						'kinds' => array( 'product' ),
						'ids'   => array( hash( 'crc32b', 'https://example.org/shop/#product' ) ),
					),
				),
				'added'   => array(),
				'printed' => array(),
			)
		) . ' -->';
		$page   = Extractor::extract( $this->fixture( 'sources.html' ) . $marker );
		$this->assertSame( array( 'yoast', 'other', 'woocommerce', 'ours' ), array_column( $page['items'], 'source' ) );
	}

	public function test_idless_item_takes_source_of_its_block(): void {
		$marker = '<!-- perfschema-check {"fired":[],"found":{"yoast":{"kinds":[],"ids":["' . hash( 'crc32b', '#x' ) . '"]}},"added":[],"printed":[]} -->';
		$html   = $this->page( $this->block( '[{"@type":"Article","@id":"#x"},{"@type":"Person"}]' ) ) . $marker;
		$page   = Extractor::extract( $html );
		$this->assertSame( array( 'yoast', 'yoast' ), array_column( $page['items'], 'source' ) );
	}

	public function test_our_id_suffix_is_ours(): void {
		$page = Extractor::extract( $this->page( $this->block( '{"@type":"Organization","@id":"https://e.org/#/perfschema/organization"}' ) ) );
		$this->assertSame( 'ours', $page['items'][0]['source'] );
	}

	public function test_invalid_marker_is_empty(): void {
		$page = Extractor::extract( '<!-- perfschema-check {"fired":[]} -->' );
		$this->assertSame( array( 'fired', 'found', 'added', 'printed' ), array_keys( $page['marker'] ) );
		$this->assertSame( array(), $page['marker']['found'] );
	}

	public function test_scalar_blocks_are_ignored(): void {
		$page = Extractor::extract( $this->page( $this->block( '"text"' ) . $this->block( '42' ) ) );
		$this->assertSame( array(), $page['items'] );
		$this->assertSame( array(), $page['unparsable'] );
	}

	public function test_type_list_is_one_item(): void {
		$page = Extractor::extract( $this->page( $this->block( '{"@type":["Article","NewsArticle"]}' ) ) );
		$this->assertCount( 1, $page['items'] );
		$this->assertSame( 'article', $page['items'][0]['kind'] );
		$this->assertSame( array( 'Article', 'NewsArticle' ), $page['items'][0]['types'] );
	}

	public function test_same_id_merges_first_value_wins(): void {
		$page = Extractor::extract( $this->page( $this->block( '[{"@type":"Article","@id":"#a","headline":"First"},{"@type":"Article","@id":"#a","headline":"Second","image":"i.jpg"}]' ) ) );
		$this->assertCount( 1, $page['items'] );
		$this->assertSame( 'First', $page['items'][0]['data']['headline'] );
		$this->assertSame( 'i.jpg', $page['items'][0]['data']['image'] );
	}

	public function test_graph_wins_over_other_properties(): void {
		$page = Extractor::extract( $this->page( $this->block( '{"@type":"Article","@graph":[{"@type":"Organization"}]}' ) ) );
		$this->assertSame( array( 'organization' ), array_column( $page['items'], 'kind' ) );
	}

	public function test_cap_of_fifty_adds_partial(): void {
		$list = array();
		for ( $i = 0; $i < 51; $i++ ) {
			$list[] = array( '@type' => 'Thing' );
		}
		$page = Extractor::extract( $this->page( $this->block( wp_json_encode( $list ) ) ) );
		$this->assertCount( 50, $page['items'] );
		$this->assertContains( 'partial', $page['notes'] );
	}

	public function test_truncated_adds_partial(): void {
		$this->assertContains( 'partial', Extractor::extract( '<p>x</p>', true )['notes'] );
		$this->assertNotContains( 'partial', Extractor::extract( '<p>x</p>' )['notes'] );
	}

	public function test_text_and_images(): void {
		$page = Extractor::extract( $this->fixture( 'text-and-images.html' ) );
		foreach ( array( 'noscript', 'template', 'hidden', 'nested', 'still hidden', 'jsonld' ) as $gone ) {
			$this->assertStringNotContainsString( $gone, $page['text'] );
		}
		$this->assertStringContainsString( 'page title', $page['text'] );
		$this->assertStringContainsString( 'alt words', $page['text'] );
		$this->assertStringContainsString( 'shown text & more', $page['text'] );
		$this->assertStringContainsString( 'after', $page['text'] );
		$this->assertSame( array( '/a.jpg', '/b-300.jpg', '/b-600.jpg', '/lazy.jpg', '/c.webp', '/c2.webp' ), $page['images'] );
		$this->assertSame( array( 'other_format' ), $page['notes'] );
	}

	public function test_clean(): void {
		$this->assertSame( 'a & b é', Extractor::clean( "  A &amp;\n  B   &eacute; " ) );
	}

	public function test_no_query_and_no_request(): void {
		global $wpdb;
		$requests = 0;
		$count    = static function ( $pre ) use ( &$requests ) {
			++$requests;
			return $pre;
		};
		add_filter( 'pre_http_request', $count );
		$queries = $wpdb->num_queries;
		Extractor::extract( $this->fixture( 'sources.html' ) );
		remove_filter( 'pre_http_request', $count );
		$this->assertSame( $queries, $wpdb->num_queries );
		$this->assertSame( 0, $requests );
	}

	public function test_card_tags_are_read_with_lower_cased_names_and_ours(): void {
		$page = Extractor::extract( '<html><head><meta property="OG:Title" content="Hi"><meta name="twitter:card" content="summary" data-perfschema><meta name="description" content="x"></head></html>' );
		$this->assertSame(
			array(
				array(
					'name'    => 'og:title',
					'content' => 'Hi',
					'ours'    => false,
				),
				array(
					'name'    => 'twitter:card',
					'content' => 'summary',
					'ours'    => true,
				),
			),
			$page['tags']
		);
	}

	public function test_forty_one_card_tags_return_forty_and_partial(): void {
		$page = Extractor::extract( str_repeat( '<meta property="og:title" content="a">', 41 ) );
		$this->assertCount( 40, $page['tags'] );
		$this->assertContains( 'partial', $page['notes'] );
	}
}
