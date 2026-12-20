<?php
/**
 * Tests for the kinds lookup.
 *
 * @package Performant\SchemaMarkup
 */

namespace Performant\SchemaMarkup\Tests;

use Performant\SchemaMarkup\Check\Rules;
use WP_UnitTestCase;

/**
 * Covers Rules::kind_of.
 */
class RulesTest extends WP_UnitTestCase {

	public function test_kinds_by_type(): void {
		$this->assertSame( 'local_business', Rules::kind_of( array( 'Restaurant' ) ) );
		$this->assertSame( '', Rules::kind_of( array( 'Recipe' ) ) );
		$this->assertSame( 'organization', Rules::kind_of( array( 'WebPage', 'Organization' ) ) );
	}

	public function test_type_map_filter(): void {
		$add = static function ( array $map ): array {
			$map['Corporation'] = 'organization';
			return $map;
		};
		$this->assertSame( '', Rules::kind_of( array( 'Corporation' ) ) );
		add_filter( 'perfschema_type_map', $add );
		$this->assertSame( 'organization', Rules::kind_of( array( 'Corporation' ) ) );
		remove_filter( 'perfschema_type_map', $add );
	}

	public function test_every_rule_is_complete(): void {
		$ids = array();
		foreach ( Rules::all() as $rule ) {
			$this->assertNotEmpty( $rule['id'] );
			$ids[] = $rule['id'];
			$this->assertNotSame( '', trim( (string) ( $rule['fix'] ?? '' ) ), $rule['id'] );
			$this->assertArrayHasKey( $rule['feature'] ?? '', Rules::FEATURES, $rule['id'] );
			$this->assertContains( $rule['test'], Rules::TESTS, $rule['id'] );
			$this->assertContains( $rule['level'], array( 'error', 'warning' ), $rule['id'] );
			$this->assertArrayHasKey( $rule['kind'], Rules::KINDS, $rule['id'] );
			$this->assertNotEmpty( $rule['property'], $rule['id'] );
			$this->assertFileExists( __DIR__ . '/../fixtures/html/rules/' . $rule['id'] . '.html' );
		}
		$this->assertSame( array_unique( $ids ), $ids );
	}

	public function test_every_kind_has_a_rule(): void {
		foreach ( array_keys( Rules::KINDS ) as $kind ) {
			$this->assertNotEmpty( Rules::for_kind( $kind ), $kind );
		}
	}

	public function test_rules_promise_nothing(): void {
		$text = (string) file_get_contents( dirname( __DIR__, 2 ) . '/src/data/rules.php' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Local file.
		$this->assertDoesNotMatchRegularExpression( '/guarantee|rank higher|boost|instant/i', $text );
	}
}
