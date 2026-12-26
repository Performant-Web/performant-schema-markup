<?php
/**
 * Tests for one page's findings and status (SPEC F2).
 *
 * @package Performant\SchemaMarkup
 */

namespace Performant\SchemaMarkup\Tests;

use Performant\SchemaMarkup\Check\Extractor;
use Performant\SchemaMarkup\Check\Rules;
use Performant\SchemaMarkup\Check\Validator;
use WP_UnitTestCase;

/**
 * Covers Validator::page().
 */
class ValidatorPageTest extends WP_UnitTestCase {

	private const POST = array(
		'object_id'  => 12,
		'is_product' => false,
		'today'      => '2026-12-20',
	);

	/**
	 * The result for a fixture page.
	 *
	 * @param string               $name    Fixture file name without .html.
	 * @param array<string, mixed> $context Changes to the post context.
	 * @return array<string, mixed>
	 */
	private function fixture( string $name, array $context = array() ): array {
		$html = (string) file_get_contents( __DIR__ . '/../fixtures/html/' . $name . '.html' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Local fixture.
		return Validator::page( Extractor::extract( $html ), array_merge( self::POST, $context ) );
	}

	/**
	 * The result for a page holding these JSON-LD objects, one block each.
	 *
	 * @param array<int, array<string, mixed>> $objects The objects.
	 * @param string                           $body    The page's body.
	 * @param array<string, mixed>             $context Changes to the post context.
	 * @param string[]                         $sources Source to give each item, by index.
	 * @return array<string, mixed>
	 */
	private function page( array $objects, string $body = '', array $context = array(), array $sources = array() ): array {
		$html = '<html><head>';
		foreach ( $objects as $object ) {
			$html .= '<script type="application/ld+json">' . wp_json_encode( $object ) . '</script>';
		}
		$page = Extractor::extract( $html . '</head><body>' . $body . '</body></html>' );
		foreach ( $sources as $index => $source ) {
			$page['items'][ $index ]['source'] = $source;
		}
		return Validator::page( $page, array_merge( self::POST, $context ) );
	}

	/**
	 * The findings of one code.
	 *
	 * @param array<string, mixed> $result Validator::page()'s result.
	 * @param string               $code   Finding code.
	 * @return array<int, array<string, mixed>>
	 */
	private function of( array $result, string $code ): array {
		return array_values( wp_list_filter( $result['findings'], array( 'code' => $code ) ) );
	}

	private function article( string $headline = 'Hello world' ): array {
		return array(
			'@type'         => 'Article',
			'headline'      => $headline,
			'image'         => 'https://example.org/hello.jpg',
			'datePublished' => '2026-12-01',
			'dateModified'  => '2026-12-01',
			'author'        => array(
				'name' => 'Avery',
				'url'  => 'https://example.org/avery',
			),
		);
	}

	private function product( string $name = 'Mug' ): array {
		return array(
			'@type'  => 'Product',
			'name'   => $name,
			'image'  => 'https://example.org/mug.jpg',
			'offers' => array(
				'@type'         => 'Offer',
				'price'         => '19.00',
				'priceCurrency' => 'CAD',
				'availability'  => 'https://schema.org/InStock',
			),
		);
	}

	public function test_duplicate_article_names_both_sources_and_the_disagreement(): void {
		$result     = $this->fixture( 'duplicate-article' );
		$duplicates = $this->of( $result, 'duplicate' );
		$this->assertCount( 1, $duplicates );
		$this->assertSame( 'error', $duplicates[0]['level'] );
		$this->assertSame( 'article', $duplicates[0]['kind'] );
		$this->assertSame( 'This page has 2 Article items, from Yoast SEO and Your theme or another plugin. They disagree on `headline`.', $duplicates[0]['message'] );
		$this->assertSame( 'Switch one of them off in its own settings.', $duplicates[0]['fix'] );
		$this->assertArrayNotHasKey( 'action', $duplicates[0] );
		$this->assertSame( 'error', $result['status'] );
		$this->assertSame( 'article', $result['kinds'] );
	}

	public function test_two_valid_trails_give_no_finding(): void {
		$trail  = array(
			'@type'           => 'BreadcrumbList',
			'itemListElement' => array(
				array(
					'@type'    => 'ListItem',
					'position' => 1,
					'name'     => 'Home',
					'item'     => 'https://example.org/',
				),
				array(
					'@type'    => 'ListItem',
					'position' => 2,
					'name'     => 'Hello',
				),
			),
		);
		$result = $this->page( array( $trail, $trail ) );
		$this->assertSame( array(), $result['findings'] );
		$this->assertSame( 'ok', $result['status'] );
		$this->assertSame( 0, $result['severity'] );
		$this->assertSame( 'breadcrumb', $result['kinds'] );
	}

	public function test_recipe_alone_is_unknown_and_with_an_organization_ok(): void {
		$result = $this->fixture( 'unknown-recipe' );
		$this->assertSame( 'unknown', $result['status'] );
		$this->assertSame( 2, $result['severity'] );
		$this->assertSame( array( 'Recipe' ), $result['not_checked'] );
		$this->assertSame( 'This version has no rules for these types.', $result['note'] );
		$this->assertSame( '', $result['kinds'] );

		$recipe       = array(
			'@type' => 'Recipe',
			'name'  => 'Pancakes',
		);
		$organization = array(
			'@type' => 'Organization',
			'name'  => 'Lab Inc',
			'url'   => 'https://example.org/',
			'logo'  => 'https://example.org/logo.png',
		);
		$result       = $this->page( array( $recipe, $organization ), '<p>Lab Inc</p>' );
		$this->assertSame( array(), $result['findings'] );
		$this->assertSame( 'ok', $result['status'] );
		$this->assertSame( array( 'Recipe' ), $result['not_checked'] );
		$this->assertStringContainsString( 'it is not a guarantee', $result['note'] );
	}

	public function test_author_not_shown_gives_not_shown(): void {
		$result = $this->fixture( 'not-shown' );
		$found  = $this->of( $result, 'not_shown' );
		$this->assertCount( 1, $found );
		$this->assertSame( 'author', $found[0]['property'] );
		$this->assertSame( 'warning', $found[0]['level'] );
		$this->assertSame( 0, $found[0]['item'] );
		$this->assertSame( '`author` is in the structured data but isn\'t shown on the page. Google\'s guidelines say to mark up only what readers can see.', $found[0]['message'] );
		$this->assertSame( 'Show it on the page, or remove it in Your theme or another plugin.', $found[0]['fix'] );
		$this->assertSame( Rules::GUIDELINES, $found[0]['learn_more'] );
		$this->assertSame( 'warning', $result['status'] );
	}

	public function test_product_page_without_product_gives_missing_item(): void {
		$result = $this->fixture( 'product-no-item', array( 'is_product' => true ) );
		$found  = $this->of( $result, 'missing_item' );
		$this->assertCount( 1, $found );
		$this->assertSame( 'warning', $found[0]['level'] );
		$this->assertSame( 'Give the product a price.', $found[0]['fix'] );
		$this->assertSame( 'warning', $result['status'] );
		$this->assertSame( 3, $result['severity'] );
		$this->assertSame( 1, $result['warnings'] );
		$this->assertSame( array( 'WebPage' ), $result['not_checked'] );
		$this->assertSame( array(), $this->of( $this->fixture( 'product-no-item' ), 'missing_item' ) );
	}

	public function test_trailing_comma_gives_unparsable_first(): void {
		$result = $this->fixture( 'trailing-comma' );
		$this->assertSame( 'unparsable', $result['findings'][0]['code'] );
		$this->assertSame( 'error', $result['findings'][0]['level'] );
		$this->assertSame( '{"@type":"Article","headline":"H",}', $result['findings'][0]['value'] );
		$this->assertCount( 1, $this->of( $result, 'unparsable' ) );
		$this->assertSame( 'error', $result['status'] );
		$this->assertSame( 4, $result['severity'] );
	}

	public function test_article_and_news_article_in_one_item_is_no_duplicate(): void {
		$article          = $this->article();
		$article['@type'] = array( 'Article', 'NewsArticle' );
		$this->assertSame( array(), $this->of( $this->page( array( $article ) ), 'duplicate' ) );
	}

	public function test_two_items_with_one_id_are_no_duplicate(): void {
		$first        = $this->article();
		$first['@id'] = 'https://example.org/hello/#article';
		$second       = array(
			'@type'    => 'Article',
			'@id'      => 'https://example.org/hello/#article',
			'headline' => 'Other',
		);
		$this->assertSame( array(), $this->of( $this->page( array( $first, $second ) ), 'duplicate' ) );
	}

	public function test_woocommerce_and_rank_math_products(): void {
		$result = $this->page( array( $this->product(), $this->product() ), '', array( 'is_product' => true ), array( 'woocommerce', 'rankmath' ) );
		$found  = $this->of( $result, 'duplicate' );
		$this->assertCount( 1, $found );
		$this->assertSame( 'This page has 2 Product items, from WooCommerce and Rank Math.', $found[0]['message'] );
		$this->assertSame( 'Switch one of them off in its own settings.', $found[0]['fix'] );
		$this->assertArrayNotHasKey( 'action', $found[0] );
		$this->assertSame( array(), $this->of( $result, 'missing_item' ) );
	}

	public function test_ours_and_another_article_gives_stop_adding_ours(): void {
		$result = $this->page( array( $this->article(), $this->article( 'Other' ) ), '<h1>Hello world</h1>', array(), array( 'ours', 'yoast' ) );
		$found  = $this->of( $result, 'duplicate' );
		$this->assertCount( 1, $found );
		$this->assertSame( 'stop_adding_ours', $found[0]['action'] );
		$this->assertSame( 'article', $found[0]['kind'] );
		$this->assertStringContainsString( 'from This plugin and Yoast SEO.', $found[0]['message'] );
	}

	public function test_two_articles_on_the_home_row_are_no_duplicate(): void {
		$result = $this->page( array( $this->article(), $this->article( 'Other' ) ), '', array( 'object_id' => 0 ) );
		$this->assertSame( array(), $this->of( $result, 'duplicate' ) );
	}

	public function test_two_organizations_on_the_home_row_are_a_duplicate(): void {
		$one   = array(
			'@type' => 'Organization',
			'name'  => 'Lab Inc',
			'url'   => 'https://example.org/',
		);
		$two   = array(
			'@type' => 'OnlineStore',
			'name'  => 'Lab Inc',
			'url'   => 'https://example.org/shop/',
		);
		$found = $this->of( $this->page( array( $one, $two ), '<p>Lab Inc</p>', array( 'object_id' => 0 ) ), 'duplicate' );
		$this->assertCount( 1, $found );
		$this->assertSame( 'This page has 2 Organization items, from Your theme or another plugin. They disagree on `url`.', $found[0]['message'] );
	}

	public function test_three_sources_join_with_commas_and_a_final_and(): void {
		$products = array( $this->product( 'Mug' ), $this->product( 'Cup' ), $this->product( 'Mug' ) );
		$found    = $this->of( $this->page( $products, '', array(), array( 'woocommerce', 'yoast', 'other' ) ), 'duplicate' );
		$this->assertSame( 'This page has 3 Product items, from WooCommerce, Yoast SEO and Your theme or another plugin. They disagree on `name`.', $found[0]['message'] );
	}

	public function test_a_value_missing_on_one_item_is_no_disagreement(): void {
		$bare  = array(
			'@type' => 'Product',
			'name'  => 'mug ',
		);
		$found = $this->of( $this->page( array( $this->product(), $bare ) ), 'duplicate' );
		$this->assertSame( 'This page has 2 Product items, from Your theme or another plugin.', $found[0]['message'] );
	}

	public function test_page_with_nothing_is_none(): void {
		$result = $this->page( array(), '<p>Hi</p>' );
		$this->assertSame( 'none', $result['status'] );
		$this->assertSame( 1, $result['severity'] );
		$this->assertSame( array(), $result['findings'] );
		$this->assertSame( '', $result['note'] );
	}

	public function test_ours_not_shown_from_an_item_of_ours_and_from_added(): void {
		$result = $this->page( array( $this->article() ), '<h1>Hello world</h1><img src="https://example.org/hello.jpg">', array(), array( 'ours' ) );
		$found  = $this->of( $result, 'not_shown_ours' );
		$this->assertSame( array( 'author' ), array_column( $found, 'property' ) );
		$this->assertSame( 'error', $found[0]['level'] );
		$this->assertSame( 'leave_it_out', $found[0]['action'] );
		$this->assertSame( 'This plugin prints `author` here, but it isn\'t shown on the page.', $found[0]['message'] );
		$this->assertSame( 'Show it on the page, or leave it out.', $found[0]['fix'] );

		$html   = '<html><head><script type="application/ld+json">{"@type":"Organization","name":"Lab Inc","telephone":"+1 416 555 0100","email":"hi@example.org"}</script></head>'
			. '<body><p>Lab Inc, hi@example.org</p><!-- perfschema-check {"fired":["yoast"],"found":{},"added":{"organization":["telephone","logo"]},"printed":[]} --></body></html>';
		$result = Validator::page( Extractor::extract( $html ), self::POST );
		$found  = $this->of( $result, 'not_shown_ours' );
		$this->assertSame( array( 'telephone' ), array_column( $found, 'property' ) );
		$this->assertSame( array(), $this->of( $result, 'not_shown' ) );
	}

	public function test_findings_follow_page_order(): void {
		$block  = '[{"@type":"Article","headline":"Unseen"},{"@type":"Article","headline":"Hidden"}]';
		$html   = '<html><head><script type="application/ld+json">{"@type":"Article",}</script>'
			. '<script type="application/ld+json">' . $block . '</script></head><body></body></html>';
		$result = Validator::page( Extractor::extract( $html ), array_merge( self::POST, array( 'is_product' => true ) ) );
		$codes  = array_column( $result['findings'], 'code' );
		$this->assertSame( 'unparsable', $codes[0] );
		$this->assertSame( 'duplicate', $codes[ count( $codes ) - 2 ] );
		$this->assertSame( 'missing_item', end( $codes ) );
		$items  = array_values( array_filter( array_column( $result['findings'], 'item' ), 'is_int' ) );
		$sorted = $items;
		sort( $sorted );
		$this->assertSame( $sorted, $items );
		$first_item = array_values( array_filter( $result['findings'], static fn( array $f ): bool => 0 === $f['item'] ) );
		$this->assertSame( 'not_shown', end( $first_item )['code'] );
		$this->assertSame( $result['errors'] + $result['warnings'], count( $result['findings'] ) );
	}

	public function test_every_page_code_has_a_message_and_a_fix(): void {
		foreach ( Rules::PAGE_CODES as $code ) {
			$this->assertNotSame( '', Rules::page_fix( $code ), $code );
			$this->assertNotSame( '', Rules::page_fix( $code, 'ours' ), $code );
			if ( 'duplicate' !== $code ) {
				$this->assertNotSame( '', Rules::page_message( $code, 'name' ), $code );
			}
		}
	}

	public function test_no_query_and_no_request(): void {
		global $wpdb;
		$requests = 0;
		$count    = static function ( $pre ) use ( &$requests ) {
			++$requests;
			return $pre;
		};
		add_filter( 'pre_http_request', $count );
		Rules::all();
		$queries = $wpdb->num_queries;
		foreach ( array( 'duplicate-article', 'not-shown', 'unknown-recipe', 'product-no-item', 'trailing-comma' ) as $name ) {
			$this->fixture( $name, array( 'is_product' => true ) );
		}
		remove_filter( 'pre_http_request', $count );
		$this->assertSame( $queries, $wpdb->num_queries );
		$this->assertSame( 0, $requests );
	}

	public function test_rescore_matches_page(): void {
		foreach ( array( 'duplicate-article', 'not-shown', 'product-no-item' ) as $name ) {
			$result = $this->fixture( $name, array( 'is_product' => true ) );
			$score  = Validator::rescore( $result['findings'], $result['kinds'], 'unknown' );
			$this->assertSame(
				array( $result['status'], $result['severity'], $result['errors'], $result['warnings'] ),
				array( $score['status'], $score['severity'], $score['errors'], $score['warnings'] ),
				$name
			);
		}
	}

	public function test_breadcrumb_twice_on_a_page_that_is_not_a_sample(): void {
		$found = $this->of( $this->fixture( 'breadcrumb-twice' ), 'breadcrumb_twice' );
		$this->assertCount( 1, $found );
		$this->assertSame( 'warning', $found[0]['level'] );
		$this->assertSame( 'breadcrumb', $found[0]['kind'] );
		$this->assertTrue( $found[0]['ours'] );
		$this->assertStringStartsWith( "This page has two breadcrumb trails: ours and Your theme or another plugin's", $found[0]['message'] );
		$this->assertSame( 'Stop adding ours.', $found[0]['fix'] );
	}

	public function test_breadcrumb_twice_is_not_raised_on_a_sample_page(): void {
		$this->assertSame( array(), $this->of( $this->fixture( 'breadcrumb-twice', array( 'is_sample' => true ) ), 'breadcrumb_twice' ) );
	}

	public function test_two_trails_from_other_sources_are_not_breadcrumb_twice(): void {
		$trail  = array(
			'@type'           => 'BreadcrumbList',
			'itemListElement' => array(
				array(
					'@type'    => 'ListItem',
					'position' => 1,
					'name'     => 'Home',
				),
				array(
					'@type'    => 'ListItem',
					'position' => 2,
					'name'     => 'Hello',
				),
			),
		);
		$result = $this->page( array( $trail, $trail ), '', array(), array( 'yoast', 'rank_math' ) );
		$this->assertSame( array(), $this->of( $result, 'breadcrumb_twice' ) );
	}
}
