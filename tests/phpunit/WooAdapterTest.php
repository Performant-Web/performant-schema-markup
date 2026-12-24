<?php
/**
 * Tests for the WooCommerce adapter (SPEC F1, F5).
 *
 * @package Performant\SchemaMarkup
 */

namespace Performant\SchemaMarkup\Tests;

use Performant\SchemaMarkup\Check\Fetcher;
use Performant\SchemaMarkup\Output\Printer;
use Performant\SchemaMarkup\Output\WooAdapter;
use Performant\SchemaMarkup\Settings;
use WP_UnitTestCase;

/**
 * Covers WooAdapter.
 */
class WooAdapterTest extends WP_UnitTestCase {

	public function set_up(): void {
		parent::set_up();
		if ( ! class_exists( 'WooCommerce' ) ) {
			$this->fail( 'WooCommerce must be active (SPEC §12; .dev.env WOOCOMMERCE=on).' );
		}
		delete_option( Settings::OPTION );
		Printer::reset();
	}

	public function tear_down(): void {
		remove_all_filters( 'perfschema_product_brand' );
		Printer::reset();
		parent::tear_down();
	}

	/**
	 * Only our listener on WooCommerce's filter, so WooCommerce's own brand (priority 20) doesn't mask ours.
	 *
	 * @param mixed $markup  The markup.
	 * @param mixed $product The product.
	 * @return mixed
	 */
	private function filter( $markup, $product ) {
		remove_all_filters( 'woocommerce_structured_data_product' );
		WooAdapter::listen();
		// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WooCommerce's hook.
		return apply_filters( 'woocommerce_structured_data_product', $markup, $product );
	}

	private function product( string $brand = '' ): \WC_Product {
		$product = new \WC_Product_Simple();
		$product->set_name( 'Lab coat' );
		$product->set_regular_price( '25' );
		$product->set_status( 'publish' );
		$product->save();
		if ( '' !== $brand ) {
			wp_set_object_terms( $product->get_id(), $brand, 'product_brand' );
		}
		return $product;
	}

	private function on( \WC_Product $product ): void {
		Settings::set_enabled( true );
		Settings::set_kind( 'product', true );
		Settings::set_ready( 'product', true );
		$this->go_to( home_url( '/?post_type=product&p=' . $product->get_id() ) );
		Printer::reset();
	}

	private function markup( \WC_Product $product ): array {
		$url = (string) get_permalink( $product->get_id() );
		return array(
			'@context'    => 'https://schema.org/',
			'@type'       => 'Product',
			'@id'         => $url . '#product',
			'name'        => 'Lab coat',
			'url'         => $url,
			'description' => 'A coat.',
		);
	}

	private function marker(): array {
		return json_decode( (string) preg_replace( '/^<!-- perfschema-check (.*) -->$/', '$1', Printer::marker() ), true );
	}

	public function test_product_markup_is_recorded_unchanged(): void {
		$markup = array(
			'@type' => 'Product',
			'@id'   => 'https://e.test/p/#product',
		);
		$this->assertSame( $markup, $this->filter( $markup, null ) );
		$m = $this->marker();
		$this->assertSame( array( 'woocommerce' ), $m['fired'] );
		$this->assertSame( array( 'product' ), $m['found']['woocommerce']['kinds'] );
		$this->assertSame( array( hash( 'crc32b', 'https://e.test/p/#product' ) ), $m['found']['woocommerce']['ids'] );
	}

	public function test_brand_is_appended_on_the_single_product(): void {
		$product = $this->product( 'Northwind' );
		$this->on( $product );
		$markup = $this->markup( $product );
		$out    = $this->filter( $markup, $product );
		$this->assertSame(
			array_merge(
				$markup,
				array(
					'brand' => array(
						'@type' => 'Brand',
						'name'  => 'Northwind',
					),
				)
			),
			$out
		);
		$this->assertSame( 'brand', array_key_last( $out ) );
		$m = $this->marker();
		$this->assertSame( array( 'brand' ), $m['added']['product'] );
		$this->assertSame( array(), $m['printed'] );
		$this->assertSame( array( 'product' ), $m['found']['woocommerce']['kinds'] );
		$this->assertCount( 1, $m['found']['woocommerce']['ids'] );
	}

	public function test_no_brand_term_leaves_markup_identical(): void {
		$product = $this->product();
		$this->on( $product );
		$markup = $this->markup( $product );
		$this->assertSame( $markup, $this->filter( $markup, $product ) );
		$this->assertArrayNotHasKey( 'product', $this->marker()['added'] );
	}

	public function test_existing_brand_is_not_changed(): void {
		$product         = $this->product( 'Northwind' );
		$markup          = $this->markup( $product );
		$markup['brand'] = array(
			'@type' => 'Brand',
			'name'  => 'Theirs',
		);
		$this->on( $product );
		$this->assertSame( $markup, $this->filter( $markup, $product ) );
		$this->assertArrayNotHasKey( 'product', $this->marker()['added'] );
	}

	public function test_unchanged_when_not_wanted_or_not_the_queried_product(): void {
		$product = $this->product( 'Northwind' );
		$markup  = $this->markup( $product );
		$cases   = array(
			'off'       => static function () {
				Settings::set_enabled( false );
			},
			'kind off'  => static function () {
				Settings::set_kind( 'product', false );
			},
			'not ready' => static function () {
				Settings::set_ready( 'product', false );
			},
		);
		foreach ( $cases as $case => $change ) {
			$this->on( $product );
			$change();
			Printer::reset();
			$this->assertSame( $markup, $this->filter( $markup, $product ), $case );
		}
		$other = $this->product( 'Northwind' );
		$this->on( $product );
		$this->assertSame( $this->markup( $other ), $this->filter( $this->markup( $other ), $other ) );
		$this->assertArrayNotHasKey( 'product', $this->marker()['added'] );
	}

	public function test_check_still_records_when_switched_off(): void {
		$product = $this->product( 'Northwind' );
		$this->on( $product );
		Settings::set_enabled( false );
		Printer::reset();
		remove_all_filters( 'woocommerce_structured_data_product' );
		Printer::listen( Fetcher::new_token() );
		$markup = $this->markup( $product );
		// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WooCommerce's hook.
		$out = apply_filters( 'woocommerce_structured_data_product', $markup, $product );
		$this->assertSame( $markup, $out );
		$m = $this->marker();
		$this->assertSame( array( 'woocommerce' ), $m['fired'] );
		$this->assertSame( array( 'product' ), $m['found']['woocommerce']['kinds'] );
	}
}
