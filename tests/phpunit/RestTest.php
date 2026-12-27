<?php
/**
 * Tests for the REST routes (SPEC §9).
 *
 * @package Performant\SchemaMarkup
 */

namespace Performant\SchemaMarkup\Tests;

use Performant\SchemaMarkup\Check\Fetcher;
use Performant\SchemaMarkup\EventLog;
use Performant\SchemaMarkup\Jobs;
use Performant\SchemaMarkup\Jobs\CheckJob;
use Performant\SchemaMarkup\Lifecycle;
use Performant\SchemaMarkup\Rest;
use Performant\SchemaMarkup\Settings;
use WP_REST_Request;
use WP_UnitTestCase;

/**
 * Covers Rest.
 */
class RestTest extends WP_UnitTestCase {

	/**
	 * Check requests made.
	 *
	 * @var string[]
	 */
	private array $requests = array();

	public function set_up(): void {
		global $wpdb, $wp_rest_server;
		parent::set_up();
		remove_filter( 'query', array( $this, '_create_temporary_tables' ) );
		remove_filter( 'query', array( $this, '_drop_temporary_tables' ) );
		$wpdb->query( 'DROP TABLE IF EXISTS `' . Lifecycle::table() . '`' ); // phpcs:ignore WordPress.DB
		delete_option( 'perfschema_db_version' );
		delete_option( 'perfschema_state' );
		Lifecycle::ensure();
		EventLog::reset();
		Jobs::register(
			'check',
			array(
				'callback'   => array( CheckJob::class, 'batch' ),
				'time_limit' => 20,
			)
		);
		Jobs::cancel( 'check' );
		Fetcher::set_last( 0.0 );
		$this->requests = array();
		$body           = (string) file_get_contents( __DIR__ . '/../fixtures/html/product-no-image.html' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Local fixture.
		add_filter(
			'pre_http_request',
			function ( $pre, $args, $url ) use ( $body ) {
				$this->requests[] = $url;
				return array(
					'headers'  => array(),
					'body'     => $body,
					'response' => array(
						'code'    => 200,
						'message' => '',
					),
					'cookies'  => array(),
					'filename' => null,
				);
			},
			10,
			3
		);
		schemalab_seed();
		$wp_rest_server = new \WP_REST_Server(); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals -- WordPress global.
		do_action( 'rest_api_init' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals -- Core hook.
	}

	public function tear_down(): void {
		global $wp_rest_server;
		remove_all_filters( 'pre_http_request' );
		Jobs::cancel( 'check' );
		$wp_rest_server = null; // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals -- WordPress global.
		parent::tear_down();
	}

	/**
	 * Dispatch a request.
	 *
	 * @param string               $method Method.
	 * @param string               $route  Route under the namespace.
	 * @param array<string, mixed> $params Parameters.
	 */
	private function call( string $method, string $route, array $params = array() ): \WP_REST_Response {
		$request = new WP_REST_Request( $method, '/' . Rest::NAMESPACE . $route );
		$request->set_query_params( $params );
		return rest_do_request( $request );
	}

	/**
	 * Every route, as method and path.
	 *
	 * @return array<int, array{string, string}>
	 */
	private function routes(): array {
		return array(
			array( 'POST', '/check' ),
			array( 'POST', '/check/page' ),
			array( 'POST', '/check/cancel' ),
			array( 'GET', '/status' ),
			array( 'GET', '/pages' ),
			array( 'POST', '/enable' ),
			array( 'POST', '/disable' ),
			array( 'POST', '/settings' ),
			array( 'POST', '/organization' ),
		);
	}

	public function test_every_route_refuses_logged_out_and_subscribers(): void {
		foreach ( $this->routes() as $r ) {
			wp_set_current_user( 0 );
			$this->assertSame( 401, $this->call( $r[0], $r[1], array( 'url' => home_url( '/' ) ) )->get_status(), $r[1] );
			wp_set_current_user( self::factory()->user->create( array( 'role' => 'subscriber' ) ) );
			$this->assertSame( 403, $this->call( $r[0], $r[1], array( 'url' => home_url( '/' ) ) )->get_status(), $r[1] );
		}
	}

	public function test_an_unknown_kind_in_settings_is_a_400_naming_kinds(): void {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$response = $this->call( 'POST', '/settings', array( 'kinds' => array( 'bogus' => true ) ) );
		$this->assertSame( 400, $response->get_status() );
		$this->assertSame( 'kinds', $response->get_data()['data']['field'] );
	}

	public function test_the_capability_filter_lets_an_editor_in(): void {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'editor' ) ) );
		$this->assertSame( 403, $this->call( 'GET', '/status' )->get_status() );
		add_filter( 'perfschema_capability', static fn() => 'edit_posts' );
		$this->assertSame( 200, $this->call( 'GET', '/status' )->get_status() );
	}

	public function test_start_is_202_then_busy_and_cancel_is_always_200(): void {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$this->assertSame( 200, $this->call( 'POST', '/check/cancel' )->get_status() );
		$first = $this->call( 'POST', '/check' );
		$this->assertSame( 202, $first->get_status() );
		$this->assertTrue( $first->get_data()['running'] );
		$second = $this->call( 'POST', '/check' );
		$this->assertSame( 409, $second->get_status() );
		$this->assertSame( 'perfschema_busy', $second->get_data()['code'] );
		$this->assertSame( 200, $this->call( 'POST', '/check/cancel' )->get_status() );
		$this->assertFalse( $this->call( 'POST', '/check/cancel' )->get_data()['running'] );
	}

	public function test_status_runs_one_overdue_batch(): void {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		add_filter( 'perfschema_max_urls', static fn() => 3 );
		$this->call( 'POST', '/check' );
		$this->assertSame( 200, $this->call( 'GET', '/status' )->get_status() );
		$this->assertCount( 0, $this->requests, 'A fresh run is not overdue.' );

		$job                  = get_option( 'perfschema_job_check' );
		$job['last_progress'] = time() - 61;
		update_option( 'perfschema_job_check', $job, false );
		$data = $this->call( 'GET', '/status' )->get_data();
		$this->assertGreaterThanOrEqual( 1, count( $this->requests ) );
		$this->assertArrayHasKey( 'progress', $data );
		$this->assertArrayHasKey( 'counts', $data );
	}

	public function test_status_returns_the_header_and_the_progress_line(): void {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$data = $this->call( 'GET', '/status' )->get_data();
		$this->assertArrayHasKey( 'header', $data );
		$this->assertSame( 'empty', $data['header']['line'] );
		$this->assertSame( 'grey', $data['header']['colour'] );
		$this->assertIsString( $data['header']['text'] );
		$this->assertArrayHasKey( 'progress_line', $data );
		$this->assertNull( $data['progress_line'] );
	}

	public function test_check_page_refuses_what_is_not_a_page_and_checks_a_post(): void {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$draft = self::factory()->post->create( array( 'post_status' => 'draft' ) );
		$bad   = $this->call( 'POST', '/check/page', array( 'url' => add_query_arg( 'preview', 'true', get_permalink( $draft ) ) ) );
		$this->assertSame( 400, $bad->get_status() );
		$this->assertSame( 'perfschema_not_a_page', $bad->get_data()['code'] );
		$this->assertSame( "That address isn't a published page of this site.", $bad->get_data()['message'] );
		$this->assertCount( 0, $this->requests );

		$post = self::factory()->post->create( array( 'post_status' => 'publish' ) );
		$ok   = $this->call( 'POST', '/check/page', array( 'url' => get_permalink( $post ) ) );
		$this->assertSame( 200, $ok->get_status() );
		$this->assertIsArray( $ok->get_data()['detail'] );
	}

	public function test_pages_refuses_unknown_filters_and_lists_by_status(): void {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$this->assertSame( 'perfschema_bad_status', $this->call( 'GET', '/pages', array( 'status' => 'bogus' ) )->get_data()['code'] );
		$this->assertSame( 'perfschema_bad_post_type', $this->call( 'GET', '/pages', array( 'post_type' => 'nope' ) )->get_data()['code'] );
		CheckJob::run_to_end();
		$query = array(
			'status' => 'error',
			'page'   => 1,
		);
		$data  = $this->call( 'GET', '/pages', $query )->get_data();
		$this->assertLessThanOrEqual( 20, count( $data['rows'] ) );
		foreach ( $data['rows'] as $row ) {
			$this->assertSame( 'error', $row['status'] );
		}
		$this->assertSame( 400, $this->call( 'GET', '/pages', array( 'page' => 0 ) )->get_status() );
	}

	public function test_settings_check_archives_stores_and_marks_the_site_stale(): void {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$response = $this->call( 'POST', '/settings', array( 'check_archives' => true ) );
		$this->assertSame( 200, $response->get_status() );
		$this->assertSame( 1, \Performant\SchemaMarkup\Settings::get()['check_archives'] );
		$this->assertSame( 'settings', \Performant\SchemaMarkup\Pages::site_stale()['reason'] );
	}

	public function test_settings_check_archives_refuses_a_non_boolean(): void {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$response = $this->call( 'POST', '/settings', array( 'check_archives' => 'maybe' ) );
		$this->assertSame( 400, $response->get_status() );
		$this->assertSame( 'check_archives', $response->get_data()['data']['field'] );
		$this->assertSame( 0, \Performant\SchemaMarkup\Settings::get()['check_archives'] );
	}

	public function test_settings_check_archives_is_refused_to_a_subscriber_and_a_logged_out_visitor(): void {
		wp_set_current_user( 0 );
		$this->assertSame( 401, $this->call( 'POST', '/settings', array( 'check_archives' => true ) )->get_status() );
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'subscriber' ) ) );
		$this->assertSame( 403, $this->call( 'POST', '/settings', array( 'check_archives' => true ) )->get_status() );
		$this->assertSame( 0, \Performant\SchemaMarkup\Settings::get()['check_archives'] );
	}

	public function test_pages_filters_by_object_type(): void {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		\Performant\SchemaMarkup\Pages::save(
			array(
				'url'         => home_url( '/cat/' ),
				'object_type' => 'term',
				'object_id'   => 1,
				'status'      => 'ok',
			)
		);
		\Performant\SchemaMarkup\Pages::save(
			array(
				'url'         => home_url( '/a-post/' ),
				'object_type' => 'post',
				'object_id'   => 2,
				'status'      => 'ok',
			)
		);
		$rows = $this->call( 'GET', '/pages', array( 'object_type' => 'term' ) )->get_data()['rows'];
		$this->assertCount( 1, $rows );
		$this->assertSame( 'term', $rows[0]['object_type'] );
		$this->assertSame( 'perfschema_bad_object_type', $this->call( 'GET', '/pages', array( 'object_type' => 'bogus' ) )->get_data()['code'] );
	}

	public function test_organization_route_stores_business_fields_and_refuses_with_the_field(): void {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$request = new WP_REST_Request( 'POST', '/' . Rest::NAMESPACE . '/organization' );
		$request->set_body_params(
			array(
				'name'           => 'Acme',
				'business_type'  => 'Restaurant',
				'street_address' => '1 High St',
				'price_range'    => '$$',
			)
		);
		$this->assertSame( 200, rest_do_request( $request )->get_status() );
		$this->assertSame( 'Restaurant', Settings::organization()['business_type'] );

		$bad = new WP_REST_Request( 'POST', '/' . Rest::NAMESPACE . '/organization' );
		$bad->set_body_params( array( 'business_type' => 'Store' ) );
		$response = rest_do_request( $bad );
		$this->assertSame( 400, $response->get_status() );
		$this->assertSame( 'business_type', $response->get_data()['data']['field'] );
		$this->assertSame( 'Restaurant', Settings::organization()['business_type'] );
	}

	public function test_breadcrumb_switch_is_refused_when_na_and_accepted_when_print(): void {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$state = array(
			'plan' => array(
				'breadcrumb' => array(
					'plan'      => 'na',
					'reason'    => 'trail_none',
					'post_type' => 'post',
				),
			),
		);
		update_option( 'perfschema_state', $state, false );
		$this->assertSame( 409, $this->call( 'POST', '/settings', array( 'kinds' => array( 'breadcrumb' => 1 ) ) )->get_status() );

		$state['plan']['breadcrumb']['plan'] = 'print';
		update_option( 'perfschema_state', $state, false );
		Settings::set_ready( 'breadcrumb', true );
		$this->assertSame( 200, $this->call( 'POST', '/settings', array( 'kinds' => array( 'breadcrumb' => 1 ) ) )->get_status() );
	}

	public function test_leave_it_out_of_the_trail_is_a_400(): void {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$params   = array(
			'leave_it_out' => array(
				'kind'     => 'breadcrumb',
				'property' => 'trail',
			),
		);
		$response = $this->call( 'POST', '/settings', $params );
		$this->assertSame( 400, $response->get_status() );
		$this->assertSame( 'perfschema_invalid_field', $response->get_data()['code'] );
	}

	public function test_social_switch_is_refused_when_leave_and_accepted_when_print(): void {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$state = array( 'plan' => array( 'social' => array( 'plan' => 'leave' ) ) );
		update_option( 'perfschema_state', $state, false );
		$this->assertSame( 409, $this->call( 'POST', '/settings', array( 'kinds' => array( 'social' => 1 ) ) )->get_status() );

		$state['plan']['social']['plan'] = 'print';
		update_option( 'perfschema_state', $state, false );
		Settings::set_ready( 'social', true );
		$this->assertSame( 200, $this->call( 'POST', '/settings', array( 'kinds' => array( 'social' => 1 ) ) )->get_status() );
	}

	public function test_leave_it_out_of_social_takes_a_card_tag_and_refuses_others(): void {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$ok = $this->call(
			'POST',
			'/settings',
			array(
				'leave_it_out' => array(
					'kind'     => 'social',
					'property' => 'og:title',
				),
			)
		);
		$this->assertSame( 200, $ok->get_status() );

		$bad = $this->call(
			'POST',
			'/settings',
			array(
				'leave_it_out' => array(
					'kind'     => 'social',
					'property' => 'headline',
				),
			)
		);
		$this->assertSame( 400, $bad->get_status() );
		$this->assertSame( 'perfschema_invalid_field', $bad->get_data()['code'] );
	}
}
