<?php
/**
 * Tests for the property rules applied to one item (SPEC F2).
 *
 * @package Performant\SchemaMarkup
 */

namespace Performant\SchemaMarkup\Tests;

use Performant\SchemaMarkup\Check\Extractor;
use Performant\SchemaMarkup\Check\Rules;
use Performant\SchemaMarkup\Check\Validator;
use WP_UnitTestCase;

/**
 * Covers Validator.
 */
class ValidatorTest extends WP_UnitTestCase {

	private const TODAY = '2026-12-20';

	/**
	 * Findings for the first item of a page built from one JSON-LD object.
	 *
	 * @param array<string, mixed> $data   The object.
	 * @param string               $source Source the item is given.
	 * @return array<int, array<string, mixed>>
	 */
	private function findings( array $data, string $source = 'woocommerce' ): array {
		$html           = '<html><head><script type="application/ld+json">' . wp_json_encode( $data ) . '</script></head><body></body></html>';
		$item           = Extractor::extract( $html )['items'][0];
		$item['source'] = $source;
		return Validator::item_findings( $item, 0, self::TODAY );
	}

	/**
	 * Findings for the first item of a rules fixture page.
	 *
	 * @param string $rule_id Rule id = fixture name.
	 * @return array<int, array<string, mixed>>
	 */
	private function fixture_findings( string $rule_id ): array {
		$html = (string) file_get_contents( __DIR__ . '/../fixtures/html/rules/' . $rule_id . '.html' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Local fixture.
		return Validator::item_findings( Extractor::extract( $html )['items'][0], 0, self::TODAY );
	}

	private function offer( array $changes = array() ): array {
		return array_merge(
			array(
				'@type'         => 'Offer',
				'price'         => '19.00',
				'priceCurrency' => 'CAD',
				'availability'  => 'https://schema.org/InStock',
			),
			$changes
		);
	}

	private function product( array $changes = array() ): array {
		return array_filter(
			array_merge(
				array(
					'@type'       => 'Product',
					'name'        => 'Mug',
					'description' => 'A mug',
					'image'       => 'https://example.org/mug.jpg',
					'offers'      => $this->offer(),
				),
				$changes
			),
			static fn( $v ): bool => null !== $v
		);
	}

	/**
	 * Every rule row, from its fixture page: rule id => expected code and property.
	 *
	 * @return array<string, array{0: string, 1: string, 2: string|string[]}>
	 */
	public static function rule_cases(): array {
		$cases = array(
			'article_headline'                         => array( 'missing_recommended', 'headline' ),
			'article_image'                            => array( 'missing_recommended', 'image' ),
			'article_date_published'                   => array( 'missing_recommended', 'datePublished' ),
			'article_date_modified'                    => array( 'missing_recommended', 'dateModified' ),
			'article_author_name'                      => array( 'missing_recommended', 'author.name' ),
			'article_author_url'                       => array( 'missing_recommended', array( 'author.url', 'author.sameAs' ) ),
			'article_date_published_format'            => array( 'invalid_value', 'datePublished' ),
			'article_date_modified_format'             => array( 'invalid_value', 'dateModified' ),
			'article_date_published_zone'              => array( 'weak_value', 'datePublished' ),
			'article_date_modified_zone'               => array( 'weak_value', 'dateModified' ),
			'product_name'                             => array( 'missing_required', 'name' ),
			'product_offers_review_rating'             => array( 'missing_required', array( 'offers', 'review', 'aggregateRating' ) ),
			'product_offer_price'                      => array( 'missing_required', 'offers.price' ),
			'product_offer_price_number'               => array( 'invalid_value', 'offers.price' ),
			'product_offer_currency'                   => array( 'missing_recommended', 'offers.priceCurrency' ),
			'product_offer_currency_code'              => array( 'invalid_value', 'offers.priceCurrency' ),
			'product_offer_availability'               => array( 'missing_recommended', 'offers.availability' ),
			'product_offer_valid_until'                => array( 'weak_value', 'offers.priceValidUntil' ),
			'product_aggregate_offer_low_price'        => array( 'missing_required', 'offers.lowPrice' ),
			'product_aggregate_offer_low_price_number' => array( 'invalid_value', 'offers.lowPrice' ),
			'product_aggregate_offer_currency'         => array( 'missing_required', 'offers.priceCurrency' ),
			'product_image'                            => array( 'missing_recommended', 'image' ),
			'product_description'                      => array( 'missing_recommended', 'description' ),
			'product_rating_value'                     => array( 'missing_required', 'aggregateRating.ratingValue' ),
			'product_rating_value_number'              => array( 'invalid_value', 'aggregateRating.ratingValue' ),
			'product_rating_count'                     => array( 'missing_required', array( 'aggregateRating.ratingCount', 'aggregateRating.reviewCount' ) ),
			'product_review_author'                    => array( 'missing_required', 'review[1].author.name' ),
			'product_review_rating'                    => array( 'missing_required', 'review[0].reviewRating.ratingValue' ),
			'product_review_rating_number'             => array( 'invalid_value', 'review[0].reviewRating.ratingValue' ),
			'organization_name'                        => array( 'missing_recommended', 'name' ),
			'organization_url'                         => array( 'missing_recommended', 'url' ),
			'organization_logo'                        => array( 'missing_recommended', 'logo' ),
			'organization_url_absolute'                => array( 'invalid_value', 'url' ),
			'organization_logo_absolute'               => array( 'invalid_value', 'logo' ),
			'local_business_name'                      => array( 'missing_required', 'name' ),
			'local_business_address'                   => array( 'missing_required', 'address' ),
			'local_business_telephone'                 => array( 'missing_recommended', 'telephone' ),
			'local_business_url'                       => array( 'missing_recommended', 'url' ),
			'local_business_price_range'               => array( 'weak_value', 'priceRange' ),
			'local_business_latitude'                  => array( 'weak_value', 'geo.latitude' ),
			'local_business_longitude'                 => array( 'weak_value', 'geo.longitude' ),
			'breadcrumb_items'                         => array( 'invalid_value', 'itemListElement' ),
			'breadcrumb_item_position'                 => array( 'missing_required', 'itemListElement[0].position' ),
			'breadcrumb_item_name'                     => array( 'missing_required', 'itemListElement[0].name' ),
			'breadcrumb_item_item'                     => array( 'missing_required', 'itemListElement[0].item' ),
		);
		$out   = array();
		foreach ( $cases as $id => $case ) {
			$out[ $id ] = array( $id, $case[0], $case[1] );
		}
		return $out;
	}

	/**
	 * Each rule gives its finding on its fixture page.
	 *
	 * @dataProvider rule_cases
	 *
	 * @param string          $rule_id  Rule id.
	 * @param string          $code     Expected code.
	 * @param string|string[] $property Expected property.
	 */
	public function test_rule_from_its_fixture( string $rule_id, string $code, $property ): void {
		$findings = $this->fixture_findings( $rule_id );
		$this->assertCount( 1, $findings, $rule_id . ': ' . wp_json_encode( $findings ) );
		$finding = $findings[0];
		$this->assertSame( $rule_id, $finding['rule'] );
		$this->assertSame( $code, $finding['code'] );
		$this->assertSame( in_array( $code, array( 'missing_required', 'invalid_value' ), true ) ? 'error' : 'warning', $finding['level'] );
		$this->assertSame( $property, $finding['property'] );
		$this->assertNotSame( '', $finding['message'] );
		$this->assertNotSame( '', $finding['fix'] );
		$this->assertStringStartsWith( 'https://developers.google.com/', $finding['learn_more'] );
		$this->assertSame( in_array( $code, array( 'invalid_value', 'weak_value' ), true ), isset( $finding['value'] ) );
	}

	public function test_every_rule_has_a_case(): void {
		$this->assertSame( array_column( Rules::all(), 'id' ), array_keys( self::rule_cases() ) );
	}

	public function test_product_without_image_gives_one_recommended(): void {
		$findings = $this->findings( $this->product( array( 'image' => null ) ) );
		$this->assertCount( 1, $findings );
		$this->assertSame( 'missing_recommended', $findings[0]['code'] );
		$this->assertSame( 'image', $findings[0]['property'] );
		$this->assertSame( 'Add a product image in WooCommerce.', $findings[0]['fix'] );
		$this->assertSame( '`image` is missing. Google recommends it for merchant listings.', $findings[0]['message'] );
	}

	public function test_product_with_only_name(): void {
		$findings = $this->findings(
			array(
				'@type' => 'Product',
				'name'  => 'Mug',
			)
		);
		$required = array_values( wp_list_filter( $findings, array( 'code' => 'missing_required' ) ) );
		$this->assertCount( 1, $required );
		$this->assertSame( array( 'offers', 'review', 'aggregateRating' ), $required[0]['property'] );
	}

	public function test_breadcrumb_with_one_item(): void {
		$findings = $this->findings(
			array(
				'@type'           => 'BreadcrumbList',
				'itemListElement' => array(
					array(
						'@type'    => 'ListItem',
						'position' => 1,
						'name'     => 'Home',
					),
				),
			)
		);
		$this->assertSame( array( 'invalid_value' ), array_column( $findings, 'code' ) );
		$this->assertSame( 'itemListElement', $findings[0]['property'] );
	}

	public function test_article_date_without_zone(): void {
		$findings = $this->findings(
			array(
				'@type'         => 'Article',
				'headline'      => 'H',
				'image'         => 'https://example.org/a.jpg',
				'datePublished' => '2026-12-01',
				'dateModified'  => '2026-12-02T10:00:00',
				'author'        => array(
					'@type'  => 'Person',
					'name'   => 'Avery',
					'sameAs' => array( 'https://example.org/avery' ),
				),
			)
		);
		$this->assertCount( 1, $findings );
		$this->assertSame( 'weak_value', $findings[0]['code'] );
		$this->assertSame( 'dateModified', $findings[0]['property'] );
		$this->assertSame( '2026-12-02T10:00:00', $findings[0]['value'] );
	}

	public function test_latitude_decimals_as_string_and_number(): void {
		$business        = array(
			'@type'     => 'LocalBusiness',
			'name'      => 'Shop',
			'address'   => '1 Main St',
			'telephone' => '555-0100',
			'url'       => 'https://example.org/',
		);
		$business['geo'] = array(
			'latitude'  => '43.65000',
			'longitude' => '-79.34702',
		);
		$this->assertSame( array(), $this->findings( $business ) );
		$business['geo']['latitude'] = 43.65000;
		$findings                    = $this->findings( $business );
		$this->assertSame( array( 'weak_value' ), array_column( $findings, 'code' ) );
		$this->assertSame( 'geo.latitude', $findings[0]['property'] );
	}

	public function test_price_with_comma_and_week_date(): void {
		$findings = $this->findings( $this->product( array( 'offers' => $this->offer( array( 'price' => '19,00' ) ) ) ) );
		$this->assertSame( array( 'invalid_value' ), array_column( $findings, 'code' ) );
		$this->assertSame( '19,00', $findings[0]['value'] );
		$findings = $this->fixture_findings( 'article_date_published_format' );
		$this->assertSame( '2026-W50', $findings[0]['value'] );
	}

	public function test_second_offer_without_price(): void {
		$second = $this->offer();
		unset( $second['price'], $second['@type'] );
		$findings = $this->findings( $this->product( array( 'offers' => array( $this->offer(), $second ) ) ) );
		$this->assertCount( 1, $findings );
		$this->assertSame( 'offers[1].price', $findings[0]['property'] );
	}

	public function test_string_author_and_image_object(): void {
		$findings = $this->findings(
			array(
				'@type'         => 'BlogPosting',
				'headline'      => 'H',
				'image'         => array(
					'@type'      => 'ImageObject',
					'contentUrl' => 'https://example.org/a.jpg',
				),
				'datePublished' => '2026-12-01T10:00:00Z',
				'dateModified'  => '2026-12-01T10:00:00.5-05:00',
				'author'        => 'Avery',
			)
		);
		$this->assertSame( array( 'article_author_url' ), array_column( $findings, 'rule' ) );
	}

	public function test_two_authors_one_without_name_gives_one_finding(): void {
		$findings = $this->findings(
			array(
				'@type'  => 'Article',
				'author' => array(
					array(
						'name' => 'A',
						'url'  => 'https://example.org/a',
					),
					array( 'url' => 'https://example.org/b' ),
				),
			)
		);
		$this->assertCount( 1, wp_list_filter( $findings, array( 'rule' => 'article_author_name' ) ) );
	}

	public function test_other_source_gets_fill_in_fix_and_value_is_cut(): void {
		$findings = $this->findings( $this->product( array( 'offers' => $this->offer( array( 'price' => str_repeat( 'x', 300 ) ) ) ) ), 'yoast' );
		$this->assertSame( 'Fill this in in Yoast SEO.', $findings[0]['fix'] );
		$this->assertSame( 200, strlen( $findings[0]['value'] ) );
	}

	/**
	 * Page status and findings for an HTML page, as a post's own row (SPEC F11).
	 *
	 * @param string $html The page.
	 * @return array<string, mixed>
	 */
	private function page_result( string $html ): array {
		return Validator::page(
			Extractor::extract( $html ),
			array(
				'object_id' => 5,
				'today'     => self::TODAY,
			)
		);
	}

	public function test_tech_article_gets_the_article_warnings(): void {
		$html   = (string) file_get_contents( __DIR__ . '/../fixtures/html/tech-article.html' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Local fixture.
		$result = $this->page_result( $html );
		$this->assertSame( 'warning', $result['status'] );
		$this->assertNotEmpty( $result['findings'] );
		$this->assertSame( array_fill( 0, count( $result['findings'] ), 'warning' ), array_column( $result['findings'], 'level' ) );
		$this->assertSame( array_fill( 0, count( $result['findings'] ), 'missing_recommended' ), array_column( $result['findings'], 'code' ) );
	}

	public function test_scholarly_article_and_article_on_a_post_is_one_duplicate(): void {
		$html   = (string) file_get_contents( __DIR__ . '/../fixtures/html/scholarly-duplicate.html' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Local fixture.
		$result = $this->page_result( $html );
		$dups   = array_values( array_filter( $result['findings'], static fn( array $f ): bool => 'duplicate' === $f['code'] ) );
		$this->assertCount( 1, $dups );
		$this->assertSame( 'error', $dups[0]['level'] );
	}

	public function test_types_still_not_checked_are_listed_and_give_unknown_alone(): void {
		$types = array( 'Blog', 'CollectionPage', 'ItemList', 'AboutPage', 'ContactPage', 'Person', 'WPHeader', 'WPFooter', 'VideoObject', 'AudioObject' );
		$html  = (string) file_get_contents( __DIR__ . '/../fixtures/html/not-checked-types.html' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Local fixture.
		$all   = $this->page_result( $html );
		$this->assertSame( 'unknown', $all['status'] );
		$this->assertSame( array(), array_diff( $types, $all['not_checked'] ) );
		foreach ( $types as $type ) {
			$alone = $this->page_result( '<html><head><script type="application/ld+json">{"@context":"https://schema.org","@type":"' . $type . '","name":"x"}</script></head><body></body></html>' );
			$this->assertSame( 'unknown', $alone['status'], $type );
			$this->assertContains( $type, $alone['not_checked'], $type );
		}
	}

	public function test_item_of_no_kind(): void {
		$item = array(
			'kind' => '',
			'data' => array( '@type' => 'Thing' ),
		);
		$this->assertSame( array(), Validator::item_findings( $item, 0, self::TODAY ) );
	}

	public function test_no_query_and_no_request(): void {
		global $wpdb;
		$requests = 0;
		$block    = static function ( $pre ) use ( &$requests ) {
			++$requests;
			return $pre;
		};
		add_filter( 'pre_http_request', $block );
		Rules::all();
		$queries = $wpdb->num_queries;
		foreach ( array_keys( self::rule_cases() ) as $id ) {
			$this->fixture_findings( $id );
		}
		remove_filter( 'pre_http_request', $block );
		$this->assertSame( $queries, $wpdb->num_queries );
		$this->assertSame( 0, $requests );
	}
}
