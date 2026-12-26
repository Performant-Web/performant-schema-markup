<?php
/**
 * Tests for Visible (SPEC F2): is a marked-up value shown on the page.
 *
 * @package Performant\SchemaMarkup
 */

namespace Performant\SchemaMarkup\Tests;

use Performant\SchemaMarkup\Check\Extractor;
use Performant\SchemaMarkup\Check\Visible;
use WP_UnitTestCase;

/**
 * Covers Visible. The page text and image addresses come from Extractor::extract(), as the caller passes them.
 */
class VisibleTest extends WP_UnitTestCase {

	/**
	 * Read a page body the way the check does.
	 *
	 * @param string $body Markup inside the body tag.
	 * @return array{text: string, images: string[]}
	 */
	private function page( string $body ): array {
		$page = Extractor::extract( '<html><head><title>Avery Lab</title></head><body>' . $body . '</body></html>' );
		return array(
			'text'   => $page['text'],
			'images' => $page['images'],
		);
	}

	public function test_headline_with_quotes_ampersand_and_emoji_is_shown(): void {
		$page  = $this->page( '<h1>Tom &amp; Jerry&#039;s &quot;best&quot; day 🎉</h1>' );
		$value = 'Tom & Jerry\'s "best" day 🎉';
		$this->assertTrue( Visible::is_shown( 'headline', $value, $page['text'], $page['images'] ) );
	}

	public function test_headline_missing_from_the_text_is_not_shown(): void {
		$page = $this->page( '<h1>Something else entirely</h1>' );
		$this->assertFalse( Visible::is_shown( 'headline', 'Tom & Jerry\'s "best" day 🎉', $page['text'], $page['images'] ) );
	}

	public function test_site_title_only_in_title_tag_is_shown_as_name(): void {
		$page = $this->page( '<p>Nothing about the name here.</p>' );
		$this->assertTrue( Visible::is_shown( 'name', 'Avery Lab', $page['text'], $page['images'] ) );
	}

	public function test_telephone_is_shown_when_the_page_writes_it_differently(): void {
		$page = $this->page( '<p>Call +1 (416) 555-0100 today.</p>' );
		$this->assertTrue( Visible::is_shown( 'telephone', '416-555-0100', $page['text'], $page['images'] ) );
	}

	public function test_telephone_with_other_digits_is_not_shown(): void {
		$page = $this->page( '<p>Call +1 (416) 555-0100 today.</p>' );
		$this->assertFalse( Visible::is_shown( 'telephone', '416-555-0199', $page['text'], $page['images'] ) );
	}

	public function test_telephone_with_no_digits_is_not_shown(): void {
		$page = $this->page( '<p>Call us.</p>' );
		$this->assertFalse( Visible::is_shown( 'telephone', 'call us', $page['text'], $page['images'] ) );
	}

	public function test_image_is_shown_by_its_sized_copy(): void {
		$page = $this->page( '<img src="https://example.test/wp-content/uploads/2026/12/photo-300x200.jpg" alt="">' );
		$this->assertTrue( Visible::is_shown( 'image', 'https://example.test/wp-content/uploads/2026/12/photo.jpg', $page['text'], $page['images'] ) );
	}

	public function test_scaled_image_is_shown_by_its_theme_size(): void {
		$page = $this->page( '<img src="https://example.test/wp-content/uploads/2026/12/photo-1024x768.jpg" alt="">' );
		$this->assertTrue( Visible::is_shown( 'image', 'https://example.test/wp-content/uploads/2026/12/photo-scaled.jpg', $page['text'], $page['images'] ) );
	}

	public function test_image_object_with_only_content_url_is_read_by_it(): void {
		$page  = $this->page( '<img src="https://example.test/wp-content/uploads/2026/12/photo-300x200.jpg" alt="">' );
		$value = array(
			'@type'      => 'ImageObject',
			'contentUrl' => 'https://example.test/wp-content/uploads/2026/12/photo.jpg',
		);
		$this->assertTrue( Visible::is_shown( 'image', $value, $page['text'], $page['images'] ) );
	}

	public function test_image_not_among_the_page_images_is_not_shown(): void {
		$page = $this->page( '<img src="https://example.test/wp-content/uploads/2026/12/other.jpg" alt="">' );
		$this->assertFalse( Visible::is_shown( 'image', 'https://example.test/wp-content/uploads/2026/12/photo.jpg', $page['text'], $page['images'] ) );
	}

	public function test_author_as_string_and_as_object_are_shown(): void {
		$page = $this->page( '<p>By Avery Lab</p>' );
		$this->assertTrue( Visible::is_shown( 'author', 'Avery Lab', $page['text'], $page['images'] ) );
		$this->assertTrue( Visible::is_shown( 'author', array( 'name' => 'Avery Lab' ), $page['text'], $page['images'] ) );
	}

	public function test_list_of_authors_is_shown_when_one_member_is(): void {
		$page  = $this->page( '<p>By Sam Lee</p>' );
		$value = array(
			array( 'name' => 'Avery Lab' ),
			array( 'name' => 'Sam Lee' ),
		);
		$this->assertTrue( Visible::is_shown( 'author', $value, $page['text'], $page['images'] ) );
	}

	public function test_address_without_street_is_read_by_postal_code(): void {
		$page  = $this->page( '<p>Toronto, ON M5V 2T6</p>' );
		$value = array(
			'@type'      => 'PostalAddress',
			'postalCode' => 'M5V 2T6',
		);
		$this->assertTrue( Visible::is_shown( 'address', $value, $page['text'], $page['images'] ) );
	}

	public function test_address_is_read_by_street_address_when_present(): void {
		$page  = $this->page( '<p>100 King St W</p>' );
		$value = array(
			'streetAddress' => '100 King St W',
			'postalCode'    => 'M5X 1A9',
		);
		$this->assertTrue( Visible::is_shown( 'address', $value, $page['text'], $page['images'] ) );
	}

	public function test_empty_string_is_missing_and_not_shown(): void {
		$page = $this->page( '<p>Anything</p>' );
		$this->assertFalse( Visible::is_shown( 'headline', '', $page['text'], $page['images'] ) );
	}

	public function test_empty_list_is_missing_and_not_shown(): void {
		$page = $this->page( '<p>Anything</p>' );
		$this->assertFalse( Visible::is_shown( 'author', array(), $page['text'], $page['images'] ) );
	}

	public function test_unknown_property_is_not_shown(): void {
		$page = $this->page( '<p>Anything</p>' );
		$this->assertFalse( Visible::is_shown( 'price', '19.00', $page['text'], $page['images'] ) );
	}

	private function hours( string ...$opens ): array {
		return array_map(
			static fn( string $time ): array => array(
				'@type'  => 'OpeningHoursSpecification',
				'opens'  => $time,
				'closes' => '17:00',
			),
			$opens
		);
	}

	public function test_hours_are_shown_as_h_mm_or_hh_mm(): void {
		$short = $this->page( '<p>Open 9:00 to 17:00</p>' );
		$long  = $this->page( '<p>Open 09:00</p>' );
		$this->assertTrue( Visible::is_shown( 'openingHoursSpecification', $this->hours( '09:00' ), $short['text'], array() ) );
		$this->assertTrue( Visible::is_shown( 'openingHoursSpecification', $this->hours( '09:00' ), $long['text'], array() ) );
	}

	public function test_hours_not_shown_when_a_digit_borders_the_time(): void {
		$page = $this->page( '<p>Open 19:00</p>' );
		$this->assertFalse( Visible::is_shown( 'openingHoursSpecification', $this->hours( '09:00' ), $page['text'], array() ) );
	}

	public function test_hours_need_every_row(): void {
		$page = $this->page( '<p>Open 9:00</p>' );
		$this->assertFalse( Visible::is_shown( 'openingHoursSpecification', $this->hours( '09:00', '10:00' ), $page['text'], array() ) );
	}

	public function test_hours_without_a_readable_opens_give_no_finding(): void {
		$page = $this->page( '<p>Nothing</p>' );
		$this->assertTrue( Visible::is_shown( 'openingHoursSpecification', 'Mo-Fr 09:00-17:00', $page['text'], array() ) );
	}

	public function test_price_range_is_text(): void {
		$page = $this->page( '<p>Prices $$</p>' );
		$this->assertTrue( Visible::is_shown( 'priceRange', '$$', $page['text'], array() ) );
		$this->assertFalse( Visible::is_shown( 'priceRange', '$$$', $page['text'], array() ) );
	}
}
