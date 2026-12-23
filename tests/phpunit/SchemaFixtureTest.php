<?php
/**
 * Tests for the product fixture seed (SPEC §12).
 *
 * @package Performant\SchemaMarkup
 */

namespace Performant\SchemaMarkup\Tests;

use WP_UnitTestCase;

require_once dirname( __DIR__ ) . '/fixtures/schema/fixture.php';

/**
 * Covers schemalab_seed().
 */
class SchemaFixtureTest extends WP_UnitTestCase {

	/**
	 * Published items of a type, newest modified first.
	 *
	 * @param string $type Post type.
	 * @return \WP_Post[]
	 */
	private function published( string $type ): array {
		return get_posts(
			array(
				'post_type'   => $type,
				'post_status' => 'publish',
				'numberposts' => -1,
				'orderby'     => 'modified',
				'order'       => 'DESC',
			)
		);
	}

	public function test_posts(): void {
		schemalab_seed();
		$posts = $this->published( 'post' );

		$this->assertCount( 6, $posts );
		foreach ( $posts as $post ) {
			$this->assertSame( 'Avery Lab', get_the_author_meta( 'display_name', (int) $post->post_author ) );
		}
		$this->assertStringEndsWith( '-scaled.jpg', (string) wp_get_attachment_url( (int) get_post_thumbnail_id( $posts[0] ) ) );
		$this->assertFalse( has_post_thumbnail( $posts[5] ) );
		$this->assertCount( 5, array_filter( $posts, 'has_post_thumbnail' ) );
		$this->assertSame( 'posts', get_option( 'show_on_front' ) );
		$this->assertSame( '+1 (416) 555-0100', get_option( 'schemalab_settings' )['footer_phone'] );
	}

	public function test_pages(): void {
		schemalab_seed();
		$this->assertCount( 2, $this->published( 'page' ) );
	}

	public function test_products(): void {
		if ( ! class_exists( 'WooCommerce' ) ) {
			$this->fail( 'WooCommerce must be active (SPEC §12; .dev.env WOOCOMMERCE=on).' );
		}
		$result   = schemalab_seed();
		$products = $this->published( 'product' );

		$this->assertTrue( $result['woocommerce'] );
		$this->assertCount( 3, $products );
		$this->assertSame( '24.00', get_post_meta( $products[0]->ID, '_regular_price', true ) );
		$this->assertTrue( has_post_thumbnail( $products[0] ) );
		if ( taxonomy_exists( 'product_brand' ) ) {
			$this->assertSame( array( 'Northwind' ), wp_get_object_terms( $products[0]->ID, 'product_brand', array( 'fields' => 'names' ) ) );
		}
		$this->assertSame( '19.00', get_post_meta( $products[1]->ID, '_regular_price', true ) );
		$this->assertFalse( has_post_thumbnail( $products[1] ) );
		$this->assertSame( '', get_post_meta( $products[2]->ID, '_regular_price', true ) );
	}

	public function test_seed_twice_gives_the_same_counts(): void {
		schemalab_seed();
		schemalab_seed();
		$this->assertCount( 6, $this->published( 'post' ) );
		$this->assertCount( 2, $this->published( 'page' ) );
		if ( class_exists( 'WooCommerce' ) ) {
			$this->assertCount( 3, $this->published( 'product' ) );
		}
	}
}
