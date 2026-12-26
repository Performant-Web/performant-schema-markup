<?php
/**
 * Tests for checking one page and the single check (SPEC F3).
 *
 * @package Performant\SchemaMarkup
 */

namespace Performant\SchemaMarkup\Tests;

use Performant\SchemaMarkup\Check\Fetcher;
use Performant\SchemaMarkup\Check\Runner;
use Performant\SchemaMarkup\EventLog;
use Performant\SchemaMarkup\Jobs;
use Performant\SchemaMarkup\Lifecycle;
use Performant\SchemaMarkup\Pages;
use Performant\SchemaMarkup\Plan;
use Performant\SchemaMarkup\Settings;
use WP_Error;
use WP_UnitTestCase;

/**
 * Covers Check\Runner.
 */
class RunnerTest extends WP_UnitTestCase {

	/**
	 * Addresses requested, in order.
	 *
	 * @var string[]
	 */
	private array $requests = array();

	/**
	 * What the next request answers: an array response or a WP_Error.
	 *
	 * @var array<string, mixed>|WP_Error
	 */
	private $answer = array();

	public function set_up(): void {
		global $wpdb;
		parent::set_up();
		// The suite turns CREATE TABLE into temporary tables: use the real one, emptied.
		remove_filter( 'query', array( $this, '_create_temporary_tables' ) );
		remove_filter( 'query', array( $this, '_drop_temporary_tables' ) );
		$wpdb->query( 'DROP TABLE IF EXISTS `' . Lifecycle::table() . '`' ); // phpcs:ignore WordPress.DB
		delete_option( 'perfschema_db_version' );
		Lifecycle::ensure();
		EventLog::reset();
		Fetcher::set_last( 0.0 );
		$this->requests = array();
		$this->answer   = $this->html( 'product-no-image' );
		add_filter(
			'pre_http_request',
			function ( $pre, $args, $url ) {
				$this->requests[] = $url;
				return $this->answer;
			},
			10,
			3
		);
	}

	public function tear_down(): void {
		remove_all_filters( 'pre_http_request' );
		Jobs::cancel( 'check' );
		parent::tear_down();
	}

	/**
	 * A 200 answer with a fixture's HTML.
	 *
	 * @param string $name Fixture under tests/fixtures/html, without .html.
	 * @return array<string, mixed>
	 */
	private function html( string $name ): array {
		$body = (string) file_get_contents( __DIR__ . '/../fixtures/html/' . $name . '.html' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Local fixture.
		return $this->response( 200, $body );
	}

	/**
	 * A canned response.
	 *
	 * @param int                  $code    HTTP code.
	 * @param string               $body    Body.
	 * @param array<string,string> $headers Headers.
	 * @return array<string, mixed>
	 */
	private function response( int $code, string $body = '', array $headers = array() ): array {
		return array(
			'headers'  => $headers,
			'body'     => $body,
			'response' => array(
				'code'    => $code,
				'message' => '',
			),
			'cookies'  => array(),
			'filename' => null,
		);
	}

	/**
	 * A published post's inventory entry.
	 *
	 * @return array<string, mixed>
	 */
	private function entry(): array {
		$id = self::factory()->post->create();
		return array(
			'url'         => (string) get_permalink( $id ),
			'object_type' => 'post',
			'object_id'   => $id,
			'post_type'   => 'post',
			'modified'    => get_post_field( 'post_modified_gmt', $id ),
			'sample'      => array(),
		);
	}

	public function test_a_product_missing_its_image_is_stored_as_a_warning(): void {
		global $wpdb;
		$entry  = $this->entry();
		$before = $wpdb->num_queries;
		Runner::check( $entry, 'tok' );
		$queries = $wpdb->num_queries - $before;

		$row = Pages::get( $entry['url'] );
		$this->assertNotNull( $row );
		$this->assertSame( 'warning', $row['status'] );
		$this->assertSame( 0, $row['errors'] );
		$this->assertSame( 2, $row['warnings'] ); // The missing image and, F8, the missing card tags.
		$this->assertSame( 'product', $row['kinds'] );
		$this->assertSame( 0, $row['stale'] );
		$this->assertSame( $entry['object_id'], $row['object_id'] );
		$this->assertSame( 'missing_recommended', $row['detail']['findings'][0]['code'] );
		$this->assertContains( 'offers', $row['detail']['items'][0]['properties'] );

		$this->assertCount( 1, $this->requests );
		$this->assertSame( wp_parse_url( home_url(), PHP_URL_HOST ), wp_parse_url( $this->requests[0], PHP_URL_HOST ) );
		$this->assertStringContainsString( 'perfschema_check=tok', $this->requests[0] );
		$this->assertLessThanOrEqual( 6, $queries );
	}

	public function test_a_page_with_no_structured_data_and_no_card_tags_is_a_warning_and_stores_tag_names_only(): void {
		$this->answer = $this->response( 200, '<html><head><meta property="og:title" content="Hi"></head><body>Hi</body></html>' );
		$entry        = $this->entry();
		Runner::check( $entry, 'tok' );
		$row = Pages::get( $entry['url'] );
		$this->assertSame( 'warning', $row['status'] );
		$this->assertSame( 'card_missing', $row['detail']['findings'][0]['code'] );
		$this->assertSame(
			array(
				array(
					'name' => 'og:title',
					'ours' => false,
				),
			),
			$row['detail']['tags']
		);
	}

	public function test_a_repeated_card_tag_makes_the_row_an_error(): void {
		$this->answer = $this->html( 'cards-duplicate' );
		$entry        = $this->entry();
		Runner::check( $entry, 'tok' );
		$this->assertSame( 'error', Pages::get( $entry['url'] )['status'] );
	}

	public function test_a_404_is_failed_with_its_code(): void {
		$this->answer = $this->response( 404 );
		$entry        = $this->entry();
		Runner::check( $entry, 'tok' );

		$row = Pages::get( $entry['url'] );
		$this->assertSame( 'failed', $row['status'] );
		$this->assertSame( 5, $row['severity'] );
		$this->assertSame( 404, $row['detail']['failed']['code'] );
		$this->assertSame( '', $row['kinds'] );
	}

	public function test_a_redirect_is_failed_with_its_location_and_not_followed(): void {
		$this->answer = $this->response( 301, '', array( 'location' => 'https://example.org/elsewhere/' ) );
		$entry        = $this->entry();
		Runner::check( $entry, 'tok' );

		$row = Pages::get( $entry['url'] );
		$this->assertSame( 'failed', $row['status'] );
		$this->assertSame( 301, $row['detail']['failed']['code'] );
		$this->assertSame( 'https://example.org/elsewhere/', $row['detail']['failed']['location'] );
		$this->assertCount( 1, $this->requests );
	}

	public function test_a_timeout_is_failed_and_logged_without_an_address(): void {
		$this->answer = new WP_Error( 'http_request_failed', 'cURL error 28: Operation timed out' );
		$entry        = $this->entry();
		Runner::check( $entry, 'tok' );
		EventLog::flush();

		$row = Pages::get( $entry['url'] );
		$this->assertSame( 'failed', $row['status'] );
		$this->assertSame( 0, $row['detail']['failed']['code'] );
		$this->assertSame( 'timeout', $row['detail']['failed']['error'] );

		$events = wp_list_filter( EventLog::recent( 10 ), array( 'type' => 'check_failed' ) );
		$this->assertCount( 1, $events );
		$event = array_values( $events )[0];
		$this->assertSame( $entry['object_id'], $event['data']['post_id'] );
		$this->assertSame( 'timeout', $event['data']['error'] );
		$this->assertStringNotContainsString( (string) wp_parse_url( $entry['url'], PHP_URL_HOST ), (string) wp_json_encode( $event ) );
	}

	public function test_single_stores_one_row_under_the_permalink_and_updates_it(): void {
		global $wpdb;
		$entry = $this->entry();

		$first = Runner::single( add_query_arg( 'utm_source', 'x', $entry['url'] ) );
		$this->assertIsArray( $first );
		$this->assertSame( $entry['url'], $first['url'] );

		Fetcher::set_last( 0.0 );
		$this->answer = $this->response( 404 );
		Runner::single( $entry['url'] );

		$table = Lifecycle::table();
		$this->assertSame( 1, (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$table}" ) ); // phpcs:ignore WordPress.DB
		$this->assertSame( 'failed', Pages::get( $entry['url'] )['status'] );
		$this->assertCount( 2, $this->requests );
		$this->assertStringNotContainsString( 'utm_source', $this->requests[0] );
	}

	public function test_single_refuses_a_draft_preview_without_a_request(): void {
		$id     = self::factory()->post->create( array( 'post_status' => 'draft' ) );
		$result = Runner::single( get_preview_post_link( $id ) );

		$this->assertWPError( $result );
		$this->assertSame( 'perfschema_not_a_page', $result->get_error_code() );
		$this->assertSame( 400, $result->get_error_data()['status'] );
		$this->assertSame( array(), $this->requests );
	}

	public function test_single_is_refused_while_a_run_is_going(): void {
		$entry = $this->entry();
		Jobs::start( 'check' );
		$result = Runner::single( $entry['url'] );

		$this->assertWPError( $result );
		$this->assertSame( 'perfschema_busy', $result->get_error_code() );
		$this->assertSame( 409, $result->get_error_data()['status'] );
		$this->assertSame( array(), $this->requests );
	}

	public function test_a_detail_of_50_items_with_long_property_lists_fits_32_kb(): void {
		$items = array();
		for ( $i = 0; $i < 50; $i++ ) {
			$items[] = array(
				'types'      => array( 'Thing' ),
				'id'         => 'https://example.org/#thing-' . $i,
				'source'     => 'other',
				'kind'       => '',
				'properties' => array_map( static fn( int $n ): string => 'aVeryLongPropertyName' . $n, range( 1, 60 ) ),
			);
		}
		$finding  = array(
			'code'  => 'invalid_value',
			'value' => str_repeat( 'v', 200 ),
		);
		$findings = array_fill( 0, 200, $finding );
		$detail   = Runner::fit(
			array(
				'items'       => $items,
				'findings'    => $findings,
				'notes'       => array(),
				'marker'      => array(),
				'not_checked' => array( 'Thing' ),
			)
		);

		$this->assertLessThanOrEqual( 32768, strlen( (string) wp_json_encode( $detail ) ) );
		$this->assertCount( 50, $detail['items'] );
		$this->assertContains( 'detail_cut', $detail['notes'] );
		$this->assertNotEmpty( $detail['findings'] );
	}

	/**
	 * A post by a known author whose page shows the title and, optionally, the author's name.
	 *
	 * @param bool $show_author Whether the page text holds the author's name.
	 * @return array<string, mixed> Its inventory entry, a sample page of article.
	 */
	private function sample_entry( bool $show_author ): array {
		$user         = self::factory()->user->create( array( 'display_name' => 'Ann Author' ) );
		$id           = self::factory()->post->create(
			array(
				'post_title'  => 'Findable Title',
				'post_author' => $user,
			)
		);
		$body         = '<html><body><h1>Findable Title</h1>' . ( $show_author ? '<p>By Ann Author</p>' : '' ) . '</body></html>';
		$this->answer = $this->response( 200, $body );
		return array(
			'url'         => (string) get_permalink( $id ),
			'object_type' => 'post',
			'object_id'   => $id,
			'post_type'   => 'post',
			'modified'    => get_post_field( 'post_modified_gmt', $id ),
			'sample'      => array( 'article' ),
		);
	}

	public function test_a_sample_page_stores_what_is_shown(): void {
		$entry = $this->sample_entry( true );
		Runner::check( $entry, 'tok' );
		$shown = Pages::get( $entry['url'] )['detail']['shown']['article'];

		$this->assertSame( 'shown', $shown['headline'] );
		$this->assertSame( 'shown', $shown['author'] );
		$this->assertSame( 'no_value', $shown['image'] );
	}

	public function test_a_hidden_author_is_not_shown(): void {
		$entry = $this->sample_entry( false );
		Runner::check( $entry, 'tok' );

		$this->assertSame( 'not_shown', Pages::get( $entry['url'] )['detail']['shown']['article']['author'] );
	}

	public function test_a_page_that_is_not_a_sample_has_no_shown(): void {
		$entry           = $this->sample_entry( true );
		$entry['sample'] = array();
		Runner::check( $entry, 'tok' );

		$this->assertArrayNotHasKey( 'shown', Pages::get( $entry['url'] )['detail'] );
	}

	public function test_a_single_check_of_the_newest_post_stores_shown(): void {
		$entry = $this->sample_entry( true );
		Runner::single( $entry['url'] );

		$this->assertSame( 'shown', Pages::get( $entry['url'] )['detail']['shown']['article']['headline'] );
	}

	/**
	 * A finished run whose article sample is an older post that shows its author, so the list is empty.
	 *
	 * @return string The old sample's URL.
	 */
	private function finished_run_with_an_older_sample(): string {
		$old = $this->entry();
		Pages::save(
			array(
				'url'         => $old['url'],
				'object_type' => 'post',
				'object_id'   => $old['object_id'],
				'post_type'   => 'post',
				'status'      => 'ok',
				'errors'      => 0,
				'kinds'       => 'article',
				'checked'     => gmdate( 'Y-m-d H:i:s', time() - 3600 ),
				'detail'      => array(
					'items'    => array(),
					'findings' => array(),
					'shown'    => array(
						'article' => array(
							'headline' => 'shown',
							'author'   => 'shown',
							'image'    => 'shown',
						),
					),
				),
			)
		);
		update_option(
			'perfschema_state',
			array(
				'plan'    => array( 'article' => array( 'plan' => 'print' ) ),
				'samples' => array( 'article' => array( $old['url'] ) ),
			)
		);
		return $old['url'];
	}

	public function test_a_single_check_of_a_new_sample_page_changes_the_left_out_list(): void {
		$old = $this->finished_run_with_an_older_sample();
		$new = $this->sample_entry( false );
		Plan::recompute_left_out( 'article' );
		$this->assertSame( array(), Settings::left_out( 'article' ) );

		Runner::single( $new['url'] );

		// The new post has no featured image either, so `image` is left out as well (no_value counts).
		$this->assertSame( 'found', Settings::left_out( 'article' )['author'] ?? null );
		$this->assertSame( array( $new['url'] ), get_option( 'perfschema_state' )['samples']['article'] );
		$this->assertNotSame( $old, $new['url'] );
	}

	public function test_a_term_row_with_two_articles_has_no_duplicate_or_missing_item(): void {
		$term = self::factory()->category->create_and_get();
		$body = '<html><head><title>t</title><script type="application/ld+json">{"@context":"https://schema.org","@type":"Article","headline":"A"}</script></head>'
			. '<body><div itemscope itemtype="https://schema.org/Article"><span itemprop="headline">B</span></div></body></html>';

		$this->answer = $this->response( 200, $body );

		$row = Runner::check(
			array(
				'url'         => (string) get_term_link( $term ),
				'object_type' => 'term',
				'object_id'   => $term->term_id,
				'post_type'   => 'category',
				'modified'    => null,
				'sample'      => array(),
			),
			Fetcher::new_token()
		);
		$this->assertSame( 'term', $row['object_type'] );
		$this->assertSame( $term->term_id, $row['object_id'] );
		$codes = array_column( $row['detail']['findings'], 'code' );
		$this->assertNotContains( 'duplicate', $codes );
		$this->assertNotContains( 'missing_item', $codes );
		$this->assertStringStartsWith( home_url(), $this->requests[0] );
	}

	public function test_a_breadcrumb_sample_page_stores_trail_shown_and_no_names(): void {
		$entry           = $this->entry();
		$entry['sample'] = array( 'breadcrumb' );
		$this->answer    = $this->html( 'trail-home' );
		Runner::check( $entry, 'tok' );
		$row = Pages::get( $entry['url'] );

		$this->assertSame( 'home', $row['detail']['trail_shown'] );
		$this->assertArrayNotHasKey( 'shown', $row['detail'] );
		$this->assertStringNotContainsString( 'post title', (string) wp_json_encode( $row ) );
	}

	public function test_a_page_that_is_not_a_breadcrumb_sample_has_no_trail_shown(): void {
		$entry        = $this->entry();
		$this->answer = $this->html( 'trail-home' );
		Runner::check( $entry, 'tok' );

		$this->assertArrayNotHasKey( 'trail_shown', Pages::get( $entry['url'] )['detail'] );
	}

	/**
	 * A breadcrumb sample page of a post titled "Post title" in the category "Notes", answering with a trail.
	 *
	 * @param string $trail The trail's HTML.
	 * @return array<string, mixed> The stored row.
	 */
	private function trail_row( string $trail ): array {
		$notes = self::factory()->category->create( array( 'name' => 'Notes' ) );
		$id    = self::factory()->post->create(
			array(
				'post_title'    => 'Post title',
				'post_category' => array( $notes ),
			)
		);
		$entry = array(
			'url'         => (string) get_permalink( $id ),
			'object_type' => 'post',
			'object_id'   => $id,
			'post_type'   => 'post',
			'modified'    => get_post_field( 'post_modified_gmt', $id ),
			'sample'      => array( 'breadcrumb' ),
		);

		$this->answer = $this->response( 200, '<html><body>' . $trail . '</body></html>' );
		Runner::check( $entry, 'tok' );
		return Pages::get( $entry['url'] );
	}

	public function test_a_trail_matching_ours_stores_trail_match_true_and_no_names(): void {
		$row = $this->trail_row( '<nav aria-label="Breadcrumb"><a href="/">Home</a> › <a href="/n/">Notes</a> › Post title</nav>' );
		$this->assertTrue( $row['detail']['trail_match'] );
		$this->assertStringNotContainsString( '"Notes"', (string) wp_json_encode( $row['detail'] ) );
	}

	public function test_a_trail_that_differs_stores_trail_match_false(): void {
		$row = $this->trail_row( '<nav aria-label="Breadcrumb"><a href="/">Home</a> › <a href="/n/">Other</a> › Post title</nav>' );
		$this->assertFalse( $row['detail']['trail_match'] );
	}

	public function test_no_trail_stores_no_trail_match(): void {
		$row = $this->trail_row( '<p>Nothing</p>' );
		$this->assertSame( 'none', $row['detail']['trail_shown'] );
		$this->assertArrayNotHasKey( 'trail_match', $row['detail'] );
	}
}
