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
}
