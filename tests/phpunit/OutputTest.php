<?php
/**
 * The request path of our own block: output, budgets, pages that get nothing (SPEC F5, §10).
 *
 * @package Performant\SchemaMarkup
 */

namespace Performant\SchemaMarkup\Tests;

use Performant\SchemaMarkup\Check\Extractor;
use Performant\SchemaMarkup\Check\Validator;
use Performant\SchemaMarkup\Output\Printer;
use Performant\SchemaMarkup\Settings;
use WP_UnitTestCase;

/**
 * Covers Printer's block as a request sees it.
 */
class OutputTest extends WP_UnitTestCase {

	public function set_up(): void {
		parent::set_up();
		unset( $_GET['perfschema_check'] );
		Settings::set_enabled( true );
		foreach ( array( 'article', 'organization' ) as $kind ) {
			Settings::set_kind( $kind, true );
			Settings::set_ready( $kind, true );
		}
		update_option( Settings::OPTION, array_replace( Settings::get(), array( 'org_name' => 1 ) ) );
		update_option(
			Settings::ORG_OPTION,
			array(
				'name'           => 'Avery Lab',
				'same_as'        => array( 'https://example.org/a', 'https://example.org/b' ),
				'telephone'      => '+1 416 555 0100',
				'email'          => 'hi@example.org',
				'street_address' => '1 Main St',
				'locality'       => 'Toronto',
				'region'         => 'ON',
				'postal_code'    => 'M5V 1A1',
				'country'        => 'CA',
			),
			false
		);
		Printer::reset();
		remove_all_actions( 'wp_head' );
	}

	public function tear_down(): void {
		remove_all_actions( 'wp_head' );
		Printer::reset();
		parent::tear_down();
	}

	/**
	 * What wp and wp_head print for the current request, and the queries between.
	 *
	 * @return array{html: string, queries: int}
	 */
	private function request(): array {
		global $wpdb;
		wp_cache_flush();
		Settings::get();
		$before = $wpdb->num_queries;
		Printer::register();
		do_action( 'wp' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Core hook.
		ob_start();
		do_action( 'wp_head' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Core hook.
		return array(
			'html'    => (string) ob_get_clean(),
			'queries' => $wpdb->num_queries - $before,
		);
	}

	/**
	 * Our block's JSON text, or '' when there is none.
	 *
	 * @param string $html Head output.
	 */
	private function ours( string $html ): string {
		return 1 === preg_match( '/<script[^>]*data-perfschema>(.*?)<\/script>/s', $html, $m ) ? $m[1] : '';
	}

	public function test_post_prints_one_article_the_check_accepts(): void {
		$author = self::factory()->user->create( array( 'display_name' => 'Avery Lab' ) );
		$post   = self::factory()->post->create(
			array(
				'post_title'  => 'Hello world',
				'post_author' => $author,
			)
		);
		$att    = self::factory()->attachment->create_upload_object( DIR_TESTDATA . '/images/canola.jpg', $post );
		set_post_thumbnail( $post, $att );
		$this->go_to( get_permalink( $post ) );
		$out = $this->request();
		$this->assertSame( 1, substr_count( $out['html'], 'data-perfschema>' ) );
		$graph = json_decode( $this->ours( $out['html'] ), true )['@graph'];
		$this->assertCount( 1, $graph );
		foreach ( array( 'headline', 'datePublished', 'dateModified', 'author', 'image' ) as $key ) {
			$this->assertArrayHasKey( $key, $graph[0] );
		}
		$body = '<h1>Hello world</h1><p>By Avery Lab</p><img src="' . esc_url( wp_get_attachment_url( $att ) ) . '">';
		$page = Extractor::extract( '<html><head>' . $out['html'] . '</head><body>' . $body . '</body></html>' );
		$res  = Validator::page(
			$page,
			array(
				'object_id'  => $post,
				'is_product' => false,
				'today'      => wp_date( 'Y-m-d' ),
			)
		);
		$this->assertSame( 'ok', $res['status'], wp_json_encode( $res['findings'] ) );
	}

	public function test_archive_search_and_page_print_nothing_and_cost_no_queries(): void {
		self::factory()->post->create( array( 'post_title' => 'findme' ) );
		$cat  = self::factory()->category->create();
		$page = self::factory()->post->create( array( 'post_type' => 'page' ) );
		foreach ( array( get_category_link( $cat ), home_url( '/?s=findme' ), get_permalink( $page ) ) as $url ) {
			remove_all_actions( 'wp_head' );
			Printer::reset();
			$this->go_to( $url );
			$out = $this->request();
			$this->assertSame( '', $this->ours( $out['html'] ), $url );
			$this->assertSame( 0, $out['queries'], $url );
		}
	}

	public function test_home_block_and_post_block_fit_their_budgets(): void {
		$this->go_to( home_url( '/' ) );
		$out = $this->request();
		$this->assertLessThanOrEqual( 2048, strlen( $this->ours( $out['html'] ) ) );
		$this->assertStringContainsString( 'Organization', $this->ours( $out['html'] ) );
		$this->assertLessThanOrEqual( 1, $out['queries'] );

		remove_all_actions( 'wp_head' );
		Printer::reset();
		$post = self::factory()->post->create();
		$this->go_to( get_permalink( $post ) );
		// The theme's loop has loaded the post's meta and author by now.
		get_post_meta( $post );
		get_userdata( (int) get_post( $post )->post_author );
		$out = $this->request();
		$this->assertLessThanOrEqual( 1536, strlen( $this->ours( $out['html'] ) ) );
		$this->assertNotSame( '', $this->ours( $out['html'] ) );
		$this->assertLessThanOrEqual( 2, $out['queries'] );
	}
}
