<?php
/**
 * Tests for the WooCommerce adapter (SPEC F1).
 *
 * @package Performant\SchemaMarkup
 */

namespace Performant\SchemaMarkup\Tests;

use Performant\SchemaMarkup\Output\Printer;
use Performant\SchemaMarkup\Output\WooAdapter;
use WP_UnitTestCase;

/**
 * Covers WooAdapter.
 */
class WooAdapterTest extends WP_UnitTestCase {

	public function tear_down(): void {
		remove_all_filters( 'woocommerce_structured_data_product' );
		Printer::reset();
		parent::tear_down();
	}

	public function test_product_markup_is_recorded_unchanged(): void {
		if ( ! class_exists( 'WooCommerce' ) ) {
			$this->fail( 'WooCommerce must be active (SPEC §12; .dev.env WOOCOMMERCE=on).' );
		}
		Printer::reset();
		WooAdapter::listen();
		$markup = array(
			'@type' => 'Product',
			'@id'   => 'https://e.test/p/#product',
		);
		// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WooCommerce's hook.
		$out = apply_filters( 'woocommerce_structured_data_product', $markup, null );
		$this->assertSame( $markup, $out );
		$m = json_decode( (string) preg_replace( '/^<!-- perfschema-check (.*) -->$/', '$1', Printer::marker() ), true );
		$this->assertSame( array( 'woocommerce' ), $m['fired'] );
		$this->assertSame( array( 'product' ), $m['found']['woocommerce']['kinds'] );
		$this->assertSame( array( hash( 'crc32b', 'https://e.test/p/#product' ) ), $m['found']['woocommerce']['ids'] );
	}
}
