<?php
/**
 * Tests for Merger (SPEC F5): add only what the other item lacks.
 *
 * @package Performant\SchemaMarkup
 */

namespace Performant\SchemaMarkup\Tests;

use Performant\SchemaMarkup\Output\Merger;
use WP_UnitTestCase;

/**
 * Covers Merger::merge().
 */
class MergerTest extends WP_UnitTestCase {

	public function test_organization_gets_only_the_missing_properties(): void {
		$theirs = array(
			'@id'   => '#org',
			'@type' => 'Organization',
			'name'  => 'Avery Lab',
			'url'   => 'https://example.org/',
		);
		$ours   = array(
			'@id'       => '#ours',
			'name'      => 'Other name',
			'url'       => 'https://other.example/',
			'telephone' => '555',
			'logo'      => 'https://example.org/l.png',
		);
		$result = Merger::merge( $theirs, $ours );
		$this->assertSame( array( 'telephone', 'logo' ), $result['added'] );
		$this->assertSame( array_merge( $theirs, array_slice( $ours, 3 ) ), $result['item'] );
	}

	public function test_their_author_is_byte_for_byte_the_same(): void {
		$theirs = array(
			'@type'  => 'Article',
			'author' => array( '@id' => '#p1' ),
		);
		$result = Merger::merge( $theirs, array( 'author' => array( 'name' => 'Ann' ) ) );
		$this->assertSame( wp_json_encode( $theirs['author'] ), wp_json_encode( $result['item']['author'] ) );
		$this->assertSame( array(), $result['added'] );
	}

	/**
	 * Values that count as missing.
	 *
	 * @return array<string, array{mixed}>
	 */
	public static function missing_values(): array {
		return array(
			'null'  => array( null ),
			'empty' => array( '' ),
			'list'  => array( array() ),
		);
	}

	/**
	 * A missing value of theirs is filled.
	 *
	 * @dataProvider missing_values
	 * @param mixed $value Their missing value.
	 */
	public function test_missing_value_is_filled( $value ): void {
		$result = Merger::merge( array( 'name' => $value ), array( 'name' => 'Ours' ) );
		$this->assertSame( 'Ours', $result['item']['name'] );
		$this->assertSame( array( 'name' ), $result['added'] );
	}

	public function test_absent_value_is_added(): void {
		$result = Merger::merge( array(), array( 'name' => 'Ours' ) );
		$this->assertSame( array( 'name' => 'Ours' ), $result['item'] );
		$this->assertSame( array( 'name' ), $result['added'] );
	}

	/**
	 * Values that count as present.
	 *
	 * @return array<string, array{mixed}>
	 */
	public static function present_values(): array {
		return array(
			'zero'      => array( 0 ),
			'false'     => array( false ),
			'zero text' => array( '0' ),
			'space'     => array( ' ' ),
			'non-empty' => array( array( 'a' ) ),
		);
	}

	/**
	 * A present value of theirs stays.
	 *
	 * @dataProvider present_values
	 * @param mixed $value Their value.
	 */
	public function test_present_value_stays( $value ): void {
		$result = Merger::merge( array( 'name' => $value ), array( 'name' => 'Ours' ) );
		$this->assertSame( $value, $result['item']['name'] );
		$this->assertSame( array(), $result['added'] );
	}

	public function test_at_keywords_are_never_copied_or_changed(): void {
		$result = Merger::merge(
			array( '@id' => '' ),
			array(
				'@id'      => '#ours',
				'@type'    => 'Article',
				'@context' => 'https://schema.org',
			)
		);
		$this->assertSame( array( '@id' => '' ), $result['item'] );
		$this->assertSame( array(), $result['added'] );
	}

	public function test_no_key_of_theirs_is_removed_or_changed(): void {
		$items = array(
			array(
				'@type'    => 'Article',
				'headline' => 'Hi',
				'author'   => array( '@id' => '#p1' ),
				'image'    => '',
			),
			array(
				'@type'   => 'Organization',
				'name'    => 'X',
				'address' => array( 'streetAddress' => '1 Main' ),
			),
		);
		$ours  = array(
			'headline' => 'Ours',
			'address'  => array(
				'streetAddress' => '2 Main',
				'postalCode'    => '1',
			),
			'image'    => 'a.png',
		);
		foreach ( $items as $theirs ) {
			$item = Merger::merge( $theirs, $ours )['item'];
			foreach ( $theirs as $key => $value ) {
				$this->assertArrayHasKey( $key, $item );
				if ( '' !== $value ) {
					$this->assertSame( $value, $item[ $key ] );
				}
			}
		}
	}

	public function test_merge_makes_no_queries(): void {
		global $wpdb;
		$before = $wpdb->num_queries;
		Merger::merge( array( 'a' => 1 ), array( 'b' => 2 ) );
		$this->assertSame( $before, $wpdb->num_queries );
	}

	public function test_a_price_range_already_set_is_kept(): void {
		$theirs = array(
			'@type'      => 'LocalBusiness',
			'name'       => 'Avery Lab',
			'priceRange' => '$',
		);
		$result = Merger::merge( $theirs, array( 'priceRange' => '$$$' ) );
		$this->assertSame( $theirs, $result['item'] );
		$this->assertSame( array(), $result['added'] );
	}
}
