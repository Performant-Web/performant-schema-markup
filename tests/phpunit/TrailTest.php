<?php
/**
 * Tests for the visible breadcrumb trail (SPEC F9).
 *
 * @package Performant\SchemaMarkup
 */

namespace Performant\SchemaMarkup\Tests;

use Performant\SchemaMarkup\Check\Trail;
use WP_UnitTestCase;

/**
 * Covers Trail::read and Trail::shown.
 */
class TrailTest extends WP_UnitTestCase {

	private function fixture( string $name ): string {
		return (string) file_get_contents( __DIR__ . '/../fixtures/html/' . $name . '.html' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Local fixture.
	}

	public function test_aria_label_trail(): void {
		$this->assertSame( array( 'home', 'notes', 'post title' ), Trail::read( $this->fixture( 'trail-home' ) ) );
	}

	public function test_class_trail(): void {
		$html = '<html><body><div class="x site-breadcrumbs"><a href="/">Home</a> › <a href="/notes/">Notes</a> › Post title</div></body></html>';
		$this->assertSame( array( 'home', 'notes', 'post title' ), Trail::read( $html ) );
	}

	public function test_one_name_is_no_trail(): void {
		$this->assertSame( array(), Trail::read( '<html><body><nav aria-label="breadcrumbs"><a href="/">Home</a></nav></body></html>' ) );
	}

	public function test_other_label_is_no_trail(): void {
		$this->assertSame( array(), Trail::read( $this->fixture( 'trail-none' ) ) );
	}

	public function test_class_word_must_start_with_breadcrumb(): void {
		$html = '<html><body><div class="no-crumbs-here_breadcrumb"><a href="/">Home</a> <a href="/n/">Notes</a></div></body></html>';
		$this->assertSame( array(), Trail::read( $html ) );
		$html = '<html><body><div class="breadcrumb_last"><a href="/">Home</a> <a href="/n/">Notes</a></div></body></html>';
		$this->assertSame( array( 'home', 'notes' ), Trail::read( $html ) );
	}

	public function test_trail_outside_the_body_or_in_a_template_is_not_read(): void {
		$this->assertSame( array(), Trail::read( '<html><head></head><body><template><nav aria-label="Breadcrumb"><a href="/">Home</a> <a href="/n/">Notes</a></nav></template></body></html>' ) );
	}

	public function test_shown(): void {
		$this->assertSame( 'none', Trail::shown( array(), 'My Site' ) );
		$this->assertSame( 'home', Trail::shown( Trail::read( $this->fixture( 'trail-home' ) ), 'My Site' ) );
		$this->assertSame( 'other', Trail::shown( Trail::read( $this->fixture( 'trail-start' ) ), 'My Site' ) );
		$this->assertSame( 'site', Trail::shown( array( 'my site', 'notes' ), 'My Site' ) );
	}
}
