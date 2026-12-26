<?php
/**
 * Builder: our Organization and Article items (F5).
 *
 * @package Performant\SchemaMarkup
 */

use Performant\SchemaMarkup\Output\Builder;
use Performant\SchemaMarkup\Settings;

/**
 * Tests Output\Builder.
 *
 * @covers \Performant\SchemaMarkup\Output\Builder
 */
class BuilderTest extends WP_UnitTestCase {

	private const ORG = array(
		'name'           => 'Avery Lab',
		'logo'           => array(
			'id'     => 5,
			'url'    => 'https://example.org/logo.png',
			'width'  => 512,
			'height' => 512,
		),
		'same_as'        => array( 'https://example.org/a', 'https://example.org/b', 'https://example.org/c' ),
		'telephone'      => '+1 416 555 0100',
		'email'          => 'hi@example.org',
		'street_address' => '1 Main St',
		'locality'       => 'Toronto',
		'region'         => 'ON',
		'postal_code'    => 'M5V 1A1',
		'country'        => 'CA',
	);

	public function set_up(): void {
		parent::set_up();
		delete_option( Settings::OPTION );
		update_option( Settings::ORG_OPTION, self::ORG, false );
		update_option( 'timezone_string', 'America/Toronto' );
		Builder::reset();
	}

	public function tear_down(): void {
		remove_all_filters( 'perfschema_article' );
		remove_all_filters( 'perfschema_organization' );
		remove_all_filters( 'perfschema_product_brand' );
		Builder::reset();
		parent::tear_down();
	}

	private function post( array $args = array() ): WP_Post {
		$author = self::factory()->user->create( array( 'display_name' => 'Avery Lab' ) );
		return get_post(
			self::factory()->post->create(
				array_merge(
					array(
						'post_author'   => $author,
						'post_date'     => '2026-12-10 09:00:00',
						'post_modified' => '2026-12-12 09:00:00',
					),
					$args
				)
			)
		);
	}

	public function test_organization_has_every_property(): void {
		$queries = get_num_queries();
		$item    = Builder::organization();
		$this->assertLessThanOrEqual( 1, get_num_queries() - $queries );
		$this->assertSame( home_url( '/' ) . '#/perfschema/organization', $item['@id'] );
		$this->assertSame( 'Organization', $item['@type'] );
		$this->assertSame( 'https://example.org/logo.png', $item['logo'] );
		$this->assertCount( 3, $item['sameAs'] );
		$this->assertSame( 'PostalAddress', $item['address']['@type'] );
		$this->assertSame( 'Toronto', $item['address']['addressLocality'] );
		$this->assertSame( 'CA', $item['address']['addressCountry'] );
		$this->assertLessThanOrEqual( 2048, strlen( wp_json_encode( $item ) ) );
	}

	public function test_name_only_has_no_address(): void {
		update_option( Settings::ORG_OPTION, array( 'name' => 'Solo' ), false );
		$item = Builder::organization();
		$this->assertSame( 'Solo', $item['name'] );
		$this->assertArrayNotHasKey( 'address', $item );
		$this->assertArrayNotHasKey( 'logo', $item );
	}

	public function test_article_whole_item(): void {
		$post = $this->post();
		$att  = self::factory()->attachment->create_upload_object( DIR_TESTDATA . '/images/canola.jpg', $post->ID );
		set_post_thumbnail( $post, $att );
		// A theme's loop has already loaded the post's meta and its author.
		get_post_meta( $post->ID );
		get_userdata( (int) $post->post_author );
		$queries = get_num_queries();
		$item    = Builder::article( $post );
		$this->assertLessThanOrEqual( 2, get_num_queries() - $queries );
		$this->assertSame( 'Article', $item['@type'] );
		$this->assertStringEndsWith( '-05:00', $item['datePublished'] );
		$this->assertStringEndsWith( '-05:00', $item['dateModified'] );
		$this->assertSame( 'Avery Lab', $item['author']['name'] );
		$this->assertCount( 1, $item['image'] );
		$this->assertSame( get_permalink( $post ), $item['mainEntityOfPage'] );
		$this->assertLessThanOrEqual( 1536, strlen( wp_json_encode( $item ) ) );
	}

	public function test_no_image_type_or_password(): void {
		$this->assertArrayNotHasKey( 'image', Builder::article( $this->post() ) );
		$this->assertSame( array(), Builder::article( $this->post( array( 'post_type' => 'page' ) ) ) );
		$this->assertSame( array(), Builder::article( $this->post( array( 'post_password' => 'x' ) ) ) );
	}

	public function test_headline_round_trips(): void {
		$title = 'Quotes "x" & emoji 🎉 </script><b>';
		$item  = Builder::article( $this->post( array( 'post_title' => $title ) ) );
		$this->assertStringNotContainsString( '<', $item['headline'] );
		$this->assertSame( $item, json_decode( wp_json_encode( $item ), true ) );
	}

	public function test_left_out_list(): void {
		$post = $this->post();
		Settings::set_left_out( 'article', 'author', 'hand' );
		$this->assertArrayNotHasKey( 'author', Builder::article( $post ) );
		$this->assertArrayHasKey( 'author', Builder::article( $post, false ) );
		Settings::set_left_out( 'article', 'headline', 'found' );
		$this->assertSame( array(), Builder::article( $post ) );
		Settings::set_left_out( 'organization', 'name', 'held' );
		$this->assertSame( array(), Builder::organization() );
		$this->assertSame( 'Avery Lab', Builder::organization( false )['name'] );
	}

	public function test_filters(): void {
		$post = $this->post();
		add_filter(
			'perfschema_article',
			static function ( $item ) {
				$item['wordCount'] = 5;
				return $item;
			}
		);
		$this->assertSame( 5, Builder::article( $post )['wordCount'] );
		Settings::set_left_out( 'article', 'wordCount', 'hand' );
		$this->assertArrayNotHasKey( 'wordCount', Builder::article( $post ) );
		add_filter( 'perfschema_article', '__return_empty_array', 20 );
		$this->assertSame( array(), Builder::article( $post ) );
	}

	private function branded( array $brands ): \WC_Product {
		if ( ! class_exists( 'WooCommerce' ) ) {
			$this->fail( 'WooCommerce must be active (SPEC §12; .dev.env WOOCOMMERCE=on).' );
		}
		$product = new \WC_Product_Simple();
		$product->set_name( 'Lab coat' );
		$product->save();
		wp_set_object_terms( $product->get_id(), $brands, 'product_brand' );
		return $product;
	}

	public function test_product_brand_is_the_first_name_in_one_query_of_ours(): void {
		$product = $this->branded( array( 'Zeta', 'alpha', 'Ben & Co' ) );
		$brand   = array(
			'brand' => array(
				'@type' => 'Brand',
				'name'  => 'alpha',
			),
		);
		Settings::get();
		clean_object_term_cache( $product->get_id(), 'product' );
		$lookups = 0;
		$count   = static function ( $sql ) use ( &$lookups ) {
			$lookups += false !== strpos( (string) $sql, 'term_relationships' ) ? 1 : 0;
			return $sql;
		};
		add_filter( 'query', $count );
		// Not loaded yet: one lookup of the product's brands (the rest is the term cache filling, WordPress's and WooCommerce's).
		$this->assertSame( $brand, Builder::product_brand( $product ) );
		remove_filter( 'query', $count );
		$this->assertSame( 1, $lookups );
		// Already loaded, as on the product page: no query at all.
		$queries = get_num_queries();
		$this->assertSame( $brand, Builder::product_brand( $product ) );
		$this->assertSame( 0, get_num_queries() - $queries );
	}

	public function test_product_brand_none_filter_and_left_out(): void {
		$this->assertSame( array(), Builder::product_brand( $this->branded( array() ) ) );
		$product = $this->branded( array( 'Ben & Co' ) );
		$this->assertSame( 'Ben & Co', Builder::product_brand( $product )['brand']['name'] );
		Settings::set_left_out( 'product', 'brand', 'found' );
		$this->assertSame( array(), Builder::product_brand( $product ) );
		$this->assertSame( 'Ben & Co', Builder::product_brand( $product, false )['brand']['name'] );
		add_filter( 'perfschema_product_brand', '__return_empty_string' );
		$this->assertSame( array(), Builder::product_brand( $product, false ) );
		add_filter( 'perfschema_product_brand', '__return_false', 20 );
		$this->assertSame( array(), Builder::product_brand( $product, false ) );
	}

	private const LOCAL = array(
		'business_type' => 'Store',
		'price_range'   => '$$',
		'opening_hours' => array(
			array(
				'days'   => array( 'Monday', 'Tuesday' ),
				'opens'  => '09:00',
				'closes' => '17:00',
			),
		),
	);

	public function test_stored_hours_and_price_are_not_added_without_a_type(): void {
		$plain = Builder::organization();
		update_option( Settings::ORG_OPTION, array_merge( self::ORG, array_diff_key( self::LOCAL, array( 'business_type' => 1 ) ) ), false );
		Builder::reset();
		$this->assertSame( $plain, Builder::organization() );
		$this->assertSame( 'Organization', $plain['@type'] );
		$this->assertSame( array( 'name', 'url', 'logo', 'sameAs', 'telephone', 'email', 'address' ), array_slice( array_keys( $plain ), 2 ) );
	}

	public function test_type_price_range_and_hours_make_a_local_business(): void {
		update_option( Settings::ORG_OPTION, array_merge( self::ORG, self::LOCAL ), false );
		Builder::reset();
		$item = Builder::organization();
		$this->assertSame( 'Store', $item['@type'] );
		$this->assertSame( home_url( '/' ) . '#/perfschema/organization', $item['@id'] );
		$this->assertSame( '$$', $item['priceRange'] );
		$this->assertSame(
			array(
				array(
					'@type'     => 'OpeningHoursSpecification',
					'dayOfWeek' => array( 'Monday', 'Tuesday' ),
					'opens'     => '09:00',
					'closes'    => '17:00',
				),
			),
			$item['openingHoursSpecification']
		);
		$this->assertLessThanOrEqual( 2048, strlen( wp_json_encode( $item ) ) );
	}

	public function test_left_out_hours_are_not_printed(): void {
		update_option( Settings::ORG_OPTION, array_merge( self::ORG, self::LOCAL ), false );
		Settings::set_left_out( 'organization', 'openingHoursSpecification', 'found' );
		Builder::reset();
		$this->assertArrayNotHasKey( 'openingHoursSpecification', Builder::organization() );
		$this->assertArrayHasKey( 'openingHoursSpecification', Builder::organization( false ) );
	}

	public function test_a_post_trail_is_home_first_category_by_lowest_id_then_the_title(): void {
		$notes = self::factory()->category->create( array( 'name' => 'Notes' ) );
		$other = self::factory()->category->create( array( 'name' => 'Zebra' ) );
		$post  = self::factory()->post->create_and_get(
			array(
				'post_title'    => 'Post <b>title</b>',
				'post_category' => array( $other, $notes ),
			)
		);
		$item  = Builder::breadcrumb( $post );

		$this->assertSame( get_permalink( $post ) . '#/perfschema/breadcrumb', $item['@id'] );
		$this->assertSame( 'BreadcrumbList', $item['@type'] );
		$list = $item['itemListElement'];
		$this->assertSame( array( 'Home', 'Notes', 'Post title' ), array_column( $list, 'name' ) );
		$this->assertSame( array( 1, 2, 3 ), array_column( $list, 'position' ) );
		$this->assertSame( home_url( '/' ), $list[0]['item'] );
		$this->assertArrayNotHasKey( 'item', $list[2] );
	}

	public function test_a_child_page_trail_lists_its_ancestors_root_first(): void {
		$parent = self::factory()->post->create(
			array(
				'post_type'  => 'page',
				'post_title' => 'Parent',
			)
		);
		$child  = self::factory()->post->create_and_get(
			array(
				'post_type'   => 'page',
				'post_title'  => 'Child',
				'post_parent' => $parent,
			)
		);
		$list   = Builder::breadcrumb( $child )['itemListElement'];

		$this->assertSame( array( 'Home', 'Parent', 'Child' ), array_column( $list, 'name' ) );
		$this->assertSame( get_permalink( $parent ), $list[1]['item'] );
	}

	public function test_a_post_type_without_category_gets_home_then_the_title(): void {
		register_post_type( 'note', array( 'public' => true ) );
		$post = self::factory()->post->create_and_get(
			array(
				'post_type'  => 'note',
				'post_title' => 'A note',
			)
		);
		$this->assertSame( array( 'Home', 'A note' ), array_column( Builder::breadcrumb( $post )['itemListElement'], 'name' ) );
		unregister_post_type( 'note' );
	}

	public function test_home_label_site_names_the_site_title_and_the_filter_can_drop_it(): void {
		update_option( 'blogname', 'Avery Lab' );
		$settings               = Settings::get();
		$settings['home_label'] = 'site';
		update_option( Settings::OPTION, $settings );
		$post = self::factory()->post->create_and_get( array( 'post_title' => 'T' ) );
		$this->assertSame( 'Avery Lab', Builder::breadcrumb( $post )['itemListElement'][0]['name'] );

		add_filter( 'perfschema_breadcrumb', '__return_empty_array' );
		$this->assertSame( array(), Builder::breadcrumb( $post ) );
		remove_filter( 'perfschema_breadcrumb', '__return_empty_array' );
	}
}
