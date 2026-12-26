<?php
/**
 * Tests for the social card findings (SPEC F8).
 *
 * @package Performant\SchemaMarkup
 */

namespace Performant\SchemaMarkup\Tests;

use Performant\SchemaMarkup\Check\Cards;
use Performant\SchemaMarkup\Check\Extractor;
use WP_UnitTestCase;

/**
 * Covers Check\Cards.
 */
class CardsTest extends WP_UnitTestCase {

	/**
	 * The card findings of a fixture page.
	 *
	 * @param string $name Fixture name without .html.
	 * @return array<int, array<string, mixed>>
	 */
	private function findings( string $name ): array {
		$html = (string) file_get_contents( __DIR__ . '/../fixtures/html/' . $name . '.html' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Local fixture.
		$page = Extractor::extract( $html );
		return Cards::findings( $page['tags'], $page );
	}

	public function test_a_complete_page_has_no_finding(): void {
		$this->assertSame( array(), $this->findings( 'cards-complete' ) );
	}

	public function test_a_repeated_tag_is_a_duplicate_error_with_the_other_plugins_fix(): void {
		$found = $this->findings( 'cards-duplicate' );
		$this->assertCount( 1, $found );
		$this->assertSame( 'card_duplicate', $found[0]['code'] );
		$this->assertSame( 'error', $found[0]['level'] );
		$this->assertSame( 'og:title is printed 2 times on this page.', $found[0]['message'] );
		$this->assertSame( 'Switch one of them off in its own settings.', $found[0]['fix'] );
	}

	public function test_a_duplicate_with_one_of_ours_says_stop_adding_ours(): void {
		$found = $this->findings( 'cards-duplicate-ours' );
		$this->assertStringStartsWith( 'Stop adding ours', $found[0]['fix'] );
		$this->assertTrue( $found[0]['ours'] );
	}

	public function test_a_relative_image_is_invalid(): void {
		$found = $this->findings( 'cards-invalid' );
		$this->assertCount( 1, $found );
		$this->assertSame( 'card_invalid', $found[0]['code'] );
		$this->assertSame( 'og:image', $found[0]['property'] );
	}

	public function test_no_tags_is_one_missing_finding_naming_the_four(): void {
		$page  = Extractor::extract( '<html><body>Nothing</body></html>' );
		$found = Cards::findings( $page['tags'], $page );
		$this->assertCount( 1, $found );
		$this->assertSame( 'card_missing', $found[0]['code'] );
		$this->assertSame( 'warning', $found[0]['level'] );
		$this->assertSame( 'og:title,og:description,og:image,og:url', $found[0]['property'] );
		$this->assertSame( 'Shared links to this page may show no og:title, og:description, og:image and og:url.', $found[0]['message'] );
	}

	public function test_an_empty_content_counts_as_missing(): void {
		$tags  = array(
			array(
				'name'    => 'og:title',
				'content' => '  ',
				'ours'    => false,
			),
		);
		$found = Cards::findings( $tags, array() );
		$this->assertStringContainsString( 'og:title', $found[0]['property'] );
	}

	public function test_our_description_not_on_the_page_is_not_shown_ours_but_our_image_is_fine(): void {
		$found = $this->findings( 'cards-ours-not-shown' );
		$this->assertCount( 1, $found );
		$this->assertSame( 'not_shown_ours', $found[0]['code'] );
		$this->assertSame( 'og:description', $found[0]['property'] );
		$this->assertSame( 'social', $found[0]['kind'] );
	}
}
