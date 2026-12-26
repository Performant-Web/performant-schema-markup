<?php
/**
 * Tests for the pages inventory, address resolving and rows (SPEC §8 F3, §9).
 *
 * @package Performant\SchemaMarkup
 */

namespace Performant\SchemaMarkup\Tests;

use Performant\SchemaMarkup\Lifecycle;
use Performant\SchemaMarkup\Pages;
use Performant\SchemaMarkup\Settings;
use WP_UnitTestCase;

require_once dirname( __DIR__ ) . '/fixtures/schema/fixture.php';

/**
 * Covers Pages.
 */
class PagesTest extends WP_UnitTestCase {

	/**
	 * The fixture's IDs.
	 *
	 * @var array<string,mixed>
	 */
	private array $seed = array();

	public function set_up(): void {
		global $wpdb;
		parent::set_up();
		// The suite turns CREATE TABLE into temporary tables, which table_exists() can't see: use the real one, emptied.
		remove_filter( 'query', array( $this, '_create_temporary_tables' ) );
		remove_filter( 'query', array( $this, '_drop_temporary_tables' ) );
		$wpdb->query( 'DROP TABLE IF EXISTS `' . Lifecycle::table() . '`' ); // phpcs:ignore WordPress.DB
		delete_option( 'perfschema_db_version' );
		delete_option( 'perfschema_state' );
		Lifecycle::ensure();
		$this->seed = schemalab_seed();
		// Distinct modified dates so the order is known: later in the list is newer.
		$n = 0;
		foreach ( array_merge( $this->seed['posts'], $this->seed['pages'], $this->seed['products'] ) as $id ) {
			$this->set_modified( (int) $id, gmdate( 'Y-m-d H:i:s', time() - 100000 + 100 * $n++ ) );
		}
	}

	public function tear_down(): void {
		remove_all_filters( 'perfschema_max_urls' );
		remove_all_filters( 'perfschema_max_archives' );
		remove_all_filters( 'pre_http_request' );
		parent::tear_down();
	}

	/**
	 * Set a post's modified date.
	 *
	 * @param int    $id  Post ID.
	 * @param string $gmt UTC date.
	 */
	private function set_modified( int $id, string $gmt ): void {
		global $wpdb;
		$wpdb->update( // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Test setup.
			$wpdb->posts,
			array(
				'post_modified_gmt' => $gmt,
				'post_modified'     => get_date_from_gmt( $gmt ),
			),
			array( 'ID' => $id )
		);
		clean_post_cache( $id );
	}

	/**
	 * Insert a post.
	 *
	 * @param string $status   Status.
	 * @param string $type     Post type.
	 * @param string $password Password.
	 * @return int Post ID.
	 */
	private function post( string $status, string $type = 'post', string $password = '' ): int {
		return (int) self::factory()->post->create(
			array(
				'post_status'   => $status,
				'post_type'     => $type,
				'post_password' => $password,
			)
		);
	}

	private function need_woo(): void {
		if ( ! $this->seed['woocommerce'] ) {
			$this->fail( 'WooCommerce must be active (SPEC §12; .dev.env WOOCOMMERCE=on).' );
		}
	}

	/**
	 * Object IDs of an inventory's pages.
	 *
	 * @param array<string,mixed> $inv Inventory.
	 * @return int[]
	 */
	private function ids( array $inv ): array {
		return array_map( static fn( $p ) => (int) $p['object_id'], $inv['pages'] );
	}

	public function test_inventory_lists_everything_eligible(): void {
		$this->need_woo();
		$this->post( 'draft' );
		$this->post( 'private', 'page' );
		$this->post( 'publish', 'post', 'x' );
		$inv = Pages::inventory();
		$this->assertCount( 12, $inv['pages'] );
		$this->assertSame( 12, $inv['total'] );
		$this->assertSame( 'home', $inv['pages'][0]['object_type'] );
		$this->assertSame( end( $this->seed['posts'] ), $inv['pages'][1]['object_id'] );
		$this->assertSame( array( 'article', 'breadcrumb' ), $inv['pages'][1]['sample'] );
		$by_id = array_column( $inv['pages'], null, 'object_id' );
		$this->assertSame( array( 'breadcrumb' ), $by_id[ end( $this->seed['pages'] ) ]['sample'] );
		$this->assertSame( end( $this->seed['products'] ), $inv['pages'][2]['object_id'] );
		$this->assertSame( array( 'product' ), $inv['pages'][2]['sample'] );
		foreach ( array( 'shop', 'cart', 'checkout', 'myaccount' ) as $page ) {
			$this->assertNotContains( (int) wc_get_page_id( $page ), $this->ids( $inv ) );
		}
	}

	public function test_inventory_without_woocommerce(): void {
		if ( $this->seed['woocommerce'] ) {
			$this->markTestSkipped( 'WooCommerce is active.' );
		}
		$inv = Pages::inventory();
		$this->assertSame( 9, $inv['total'] );
		$this->assertCount( 9, $inv['pages'] );
		$this->assertSame( end( $this->seed['posts'] ), $inv['pages'][1]['object_id'] );
		add_filter( 'perfschema_max_urls', static fn() => 4 );
		$this->assertSame( array( 0, end( $this->seed['posts'] ), $this->seed['pages'][1], $this->seed['pages'][0] ), $this->ids( Pages::inventory() ) );
	}

	public function test_cap(): void {
		$this->need_woo();
		add_filter( 'perfschema_max_urls', static fn() => 5 );
		$inv = Pages::inventory();
		$this->assertSame( 12, $inv['total'] );
		$this->assertCount( 5, $inv['pages'] );
		$rest = array_slice( $this->ids( $inv ), 3 );
		// Newest of the rest: the products are the newest posts, and the newest of them is a sample: product two, then product one.
		$this->assertSame( array( $this->seed['products'][1], $this->seed['products'][0] ), $rest );

		remove_all_filters( 'perfschema_max_urls' );
		add_filter( 'perfschema_max_urls', static fn() => 1 );
		$inv = Pages::inventory();
		$this->assertCount( 3, $inv['pages'] );
		$this->assertSame( 12, $inv['total'] );
		$this->assertSame( array( array(), array( 'article', 'breadcrumb' ), array( 'product' ) ), array_column( $inv['pages'], 'sample' ) );
	}

	public function test_static_front_page(): void {
		$front = $this->seed['pages'][0];
		update_option( 'show_on_front', 'page' );
		update_option( 'page_on_front', $front );
		$inv = Pages::inventory();
		$this->assertSame( $front, $inv['pages'][0]['object_id'] );
		$this->assertSame( 'home', $inv['pages'][0]['object_type'] );
		$this->assertSame( 1, count( array_keys( $this->ids( $inv ), $front, true ) ) );
		// The home row carries the front page's own modified date, not the newest post's.
		$this->assertSame( get_post_field( 'post_modified_gmt', $front ), $inv['pages'][0]['modified'] );
	}

	public function test_resolve(): void {
		$this->need_woo();
		add_filter(
			'pre_http_request',
			function () {
				$this->fail( 'A request was made.' );
				return false;
			}
		);
		$newest = (int) end( $this->seed['posts'] );
		$link   = get_permalink( $newest );
		$this->assertSame( $link, Pages::resolve( $link . '?utm=x#top' )['url'] );
		// Both schemes are built explicitly and must differ, or the check below proves nothing about the scheme.
		$http  = set_url_scheme( $link, 'http' );
		$https = set_url_scheme( $link, 'https' );
		$this->assertNotSame( $http, $https );
		$this->assertSame( $link, Pages::resolve( $http )['url'] );
		$this->assertSame( $link, Pages::resolve( $https )['url'] );
		$this->assertSame( 'home', Pages::resolve( home_url( '/' ) . '?a=b' )['object_type'] );
		$this->assertNull( Pages::resolve( get_permalink( wc_get_page_id( 'cart' ) ) ) );
		$draft = $this->post( 'draft' );
		$this->assertNull( Pages::resolve( home_url( '/?p=' . $draft . '&preview=true' ) ) );
		$this->assertNull( Pages::resolve( 'https://elsewhere.test/' ) );
	}

	/**
	 * Only this site's own addresses resolve: a `www` form of the home host, or another host whose name starts with ours, is refused without a request.
	 */
	public function test_resolve_refuses_other_hosts(): void {
		add_filter(
			'pre_http_request',
			function () {
				$this->fail( 'A request was made.' );
				return false;
			}
		);
		$host = (string) wp_parse_url( home_url( '/' ), PHP_URL_HOST );
		$id   = (int) end( $this->seed['posts'] );
		$link = get_permalink( $id );
		$this->assertNull( Pages::resolve( str_replace( '://' . $host, '://www.' . $host, $link ) ) );
		$this->assertNull( Pages::resolve( 'http://' . $host . '.evil.test/?p=' . $id ) );
		$this->assertNull( Pages::resolve( 'https://' . $host . '.evil.test/' ) );
	}

	/**
	 * A row to save.
	 *
	 * @param string $slug     Last part of the URL.
	 * @param string $status   Status.
	 * @param int    $severity Severity.
	 * @param string $modified Modified date.
	 * @return array<string,mixed>
	 */
	private function row( string $slug, string $status, int $severity, string $modified = '2026-01-01 00:00:00' ): array {
		return array(
			'url'      => "https://e.test/{$slug}/",
			'status'   => $status,
			'severity' => $severity,
			'modified' => $modified,
			'detail'   => array( 'k' => 1 ),
		);
	}

	public function test_rows(): void {
		$this->assertTrue( Pages::save( $this->row( 'a', 'ok', 0 ) ) );
		$this->assertTrue( Pages::save( $this->row( 'a', 'error', 4 ) ) );
		$this->assertSame( 1, array_sum( Pages::counts() ) );
		$this->assertSame( 'error', Pages::get( 'https://e.test/a/' )['status'] );
		$this->assertSame( array( 'k' => 1 ), Pages::get( 'https://e.test/a/' )['detail'] );

		Pages::save( $this->row( 'b', 'warning', 3, '2026-02-01 00:00:00' ) );
		Pages::save( $this->row( 'c', 'warning', 3, '2026-03-01 00:00:00' ) );
		$list = Pages::list();
		$this->assertSame( 3, $list['count'] );
		$this->assertSame( array( 'a', 'c', 'b' ), array_map( static fn( $r ) => basename( $r['url'] ), $list['rows'] ) );
		$this->assertSame( 2, Pages::list( array( 'status' => 'warning' ) )['count'] );

		for ( $i = 0; $i < 22; $i++ ) {
			Pages::save( $this->row( "p{$i}", 'ok', 0 ) );
		}
		$this->assertCount( 20, Pages::list()['rows'] );
		$this->assertCount( 5, Pages::list( array( 'page' => 2 ) )['rows'] );

		$this->assertSame( 24, Pages::delete_not_in( array( md5( 'https://e.test/a/' ) ) ) );
		$this->assertSame( 1, Pages::list()['count'] );
		$counts = Pages::counts();
		$this->assertSame( Pages::STATUSES, array_keys( $counts ) );
		$this->assertSame( 1, $counts['error'] );
	}

	/**
	 * A category with published posts, and the setting on.
	 *
	 * @param int    $posts How many published posts it holds.
	 * @param string $name  The category's name.
	 * @return \WP_Term
	 */
	private function category( int $posts, string $name = 'Notes' ): \WP_Term {
		$term = self::factory()->category->create_and_get( array( 'name' => $name ) );
		for ( $i = 0; $i < $posts; $i++ ) {
			self::factory()->post->create( array( 'post_category' => array( $term->term_id ) ) );
		}
		return $term;
	}

	private function terms( array $inv ): array {
		return array_values( array_filter( $inv['pages'], static fn( $p ) => 'term' === $p['object_type'] ) );
	}

	public function test_archives_off_adds_nothing(): void {
		$this->category( 2 );
		$inv = Pages::inventory();
		$this->assertSame( array(), $this->terms( $inv ) );
		Settings::set_check_archives( true );
		$on    = Pages::inventory();
		$terms = $this->terms( $on );
		$this->assertNotEmpty( $terms );
		$this->assertCount( count( $inv['pages'] ) + count( $terms ), $on['pages'] );
		$this->assertSame( $inv['total'] + count( $terms ), $on['total'] );
	}

	public function test_archives_on_lists_a_term_after_every_post(): void {
		Settings::set_check_archives( true );
		$term = $this->category( 2 );
		$inv  = Pages::inventory();
		$list = $this->terms( $inv );
		$this->assertNotEmpty( $list );
		$mine = array_values( array_filter( $list, static fn( $p ) => $p['object_id'] === $term->term_id ) );
		$this->assertCount( 1, $mine );
		$this->assertSame( 'category', $mine[0]['post_type'] );
		$this->assertSame( get_term_link( $term ), $mine[0]['url'] );
		$this->assertSame( 'term', end( $inv['pages'] )['object_type'] );
		$first_term = array_search( 'term', array_column( $inv['pages'], 'object_type' ), true );
		$this->assertNotContains( 'post', array_slice( array_column( $inv['pages'], 'object_type' ), $first_term ) );
	}

	public function test_archives_need_a_published_post_without_a_password(): void {
		Settings::set_check_archives( true );
		$draft = self::factory()->category->create();
		self::factory()->post->create(
			array(
				'post_status'   => 'draft',
				'post_category' => array( $draft ),
			)
		);
		$tag_private = self::factory()->tag->create();
		$tag_pass    = self::factory()->tag->create();
		self::factory()->post->create(
			array(
				'post_status' => 'private',
				'tags_input'  => array( $tag_private ),
			)
		);
		self::factory()->post->create(
			array(
				'post_password' => 'x',
				'tags_input'    => array( $tag_pass ),
			)
		);
		$ids = array_column( $this->terms( Pages::inventory() ), 'object_id' );
		$this->assertNotContains( $draft, $ids );
		$this->assertNotContains( $tag_private, $ids );
		$this->assertNotContains( $tag_pass, $ids );
	}

	public function test_archive_cap_and_order(): void {
		Settings::set_check_archives( true );
		$big   = $this->category( 5, 'Big' );
		$small = array();
		for ( $i = 0; $i < 59; $i++ ) {
			$t = self::factory()->category->create();
			self::factory()->post->create( array( 'post_category' => array( $t ) ) );
			$small[] = $t;
		}
		$ids = array_column( $this->terms( Pages::inventory() ), 'object_id' );
		$this->assertCount( 50, $ids );
		$mine = array_values( array_intersect( $ids, $small ) );
		$this->assertLessThan( array_search( $mine[0], $ids, true ), array_search( $big->term_id, $ids, true ) );
		$sorted = $mine;
		sort( $sorted );
		$this->assertSame( $sorted, $mine );

		add_filter( 'perfschema_max_archives', '__return_zero' );
		$this->assertSame( array(), $this->terms( Pages::inventory() ) );
		remove_all_filters( 'perfschema_max_archives' );
	}

	public function test_archives_come_after_the_url_cap_has_room(): void {
		Settings::set_check_archives( true );
		$this->category( 2 );
		add_filter( 'perfschema_max_urls', static fn() => 5 );
		$inv = Pages::inventory();
		$this->assertCount( 5, $inv['pages'] );
		$this->assertSame( array(), $this->terms( $inv ) );
	}

	public function test_resolve_a_term_archive(): void {
		$this->set_permalink_structure( '/%postname%/' );
		$term = $this->category( 2 );
		$link = (string) get_term_link( $term );
		// Off: v0.1's answer, which is never a term (with plain permalinks a `?cat=` address is the home page's).
		$this->assertNotSame( 'term', Pages::resolve( $link )['object_type'] ?? null );

		Settings::set_check_archives( true );
		$entry = Pages::resolve( add_query_arg( 'utm', 'x', $link ) );
		$this->assertIsArray( $entry );
		$this->assertSame( $link, $entry['url'] );
		$this->assertSame( 'term', $entry['object_type'] );

		$tag = self::factory()->tag->create_and_get( array( 'name' => 'Pages' ) );
		self::factory()->post->create( array( 'tags_input' => array( $tag->term_id ) ) );
		$tag_link = (string) get_term_link( $tag );
		$this->assertIsArray( Pages::resolve( $tag_link ) );
		$this->assertNull( Pages::resolve( add_query_arg( 'paged', 2, $tag_link ) ) );
		if ( false === strpos( $tag_link, '?' ) ) {
			$this->assertNull( Pages::resolve( trailingslashit( $tag_link ) . 'page/2/' ) );
		}
	}
}
