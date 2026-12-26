<?php
/**
 * Tests for the check run (SPEC F3).
 *
 * @package Performant\SchemaMarkup
 */

namespace Performant\SchemaMarkup\Tests;

use Performant\SchemaMarkup\Check\Fetcher;
use Performant\SchemaMarkup\EventLog;
use Performant\SchemaMarkup\Jobs;
use Performant\SchemaMarkup\Jobs\CheckJob;
use Performant\SchemaMarkup\Lifecycle;
use Performant\SchemaMarkup\Pages;
use WP_UnitTestCase;

/**
 * Covers Jobs\CheckJob.
 */
class CheckJobTest extends WP_UnitTestCase {

	/**
	 * Request times, by address.
	 *
	 * @var array<int, array{string, float}>
	 */
	private array $requests = array();

	public function set_up(): void {
		global $wpdb;
		parent::set_up();
		remove_filter( 'query', array( $this, '_create_temporary_tables' ) );
		remove_filter( 'query', array( $this, '_drop_temporary_tables' ) );
		$wpdb->query( 'DROP TABLE IF EXISTS `' . Lifecycle::table() . '`' ); // phpcs:ignore WordPress.DB
		delete_option( 'perfschema_db_version' );
		delete_option( 'perfschema_state' );
		Lifecycle::ensure();
		EventLog::reset();
		Jobs::cancel( 'check' );
		Fetcher::set_last( 0.0 );
		$this->requests = array();
		$body           = (string) file_get_contents( __DIR__ . '/../fixtures/html/product-no-image.html' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Local fixture.
		add_filter(
			'pre_http_request',
			function ( $pre, $args, $url ) use ( $body ) {
				$this->requests[] = array( $url, microtime( true ) );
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
	}

	public function tear_down(): void {
		remove_all_filters( 'pre_http_request' );
		remove_all_filters( 'perfschema_max_urls' );
		remove_all_actions( 'perfschema_check_finished' );
		Jobs::cancel( 'check' );
		parent::tear_down();
	}

	/**
	 * Register the job and seed the site, keeping the inventory at three pages.
	 *
	 * @param int $cap Pages in the inventory.
	 */
	private function seed( int $cap = 3 ): void {
		Jobs::register(
			'check',
			array(
				'callback'   => array( CheckJob::class, 'batch' ),
				'time_limit' => 20,
			)
		);
		schemalab_seed();
		add_filter( 'perfschema_max_urls', static fn() => $cap );
	}

	/**
	 * Make the running job look like it last moved some seconds ago.
	 *
	 * @param int $seconds Seconds back.
	 */
	private function age( int $seconds ): void {
		$r                  = get_option( 'perfschema_job_check' );
		$r['last_progress'] = time() - $seconds;
		update_option( 'perfschema_job_check', $r, false );
	}

	public function test_a_run_checks_each_page_paced_and_finishes(): void {
		$this->seed();
		$fired = array();
		add_action(
			'perfschema_check_finished',
			static function ( $counts ) use ( &$fired ) {
				$fired[] = $counts;
			}
		);
		Pages::mark_site_stale( 'plugin' );

		$total  = Pages::inventory()['total'];
		$counts = CheckJob::run_to_end();

		$this->assertCount( 3, $this->requests );
		$host = wp_parse_url( home_url(), PHP_URL_HOST );
		foreach ( $this->requests as $i => $request ) {
			$this->assertSame( $host, wp_parse_url( $request[0], PHP_URL_HOST ) );
			if ( $i > 0 ) {
				$this->assertGreaterThanOrEqual( 1.0, $request[1] - $this->requests[ $i - 1 ][1] );
			}
		}
		$this->assertSame( 3, array_sum( Pages::counts() ) );
		$state = get_option( 'perfschema_state' );
		$this->assertSame( $total, $state['total'] );
		$this->assertSame( $counts, $state['counts'] );
		$this->assertGreaterThan( 0, $state['last_run'] );
		EventLog::flush();
		$this->assertCount( 1, array_filter( EventLog::recent( 10 ), static fn( $e ) => 'check_run' === $e['type'] ) );
		$this->assertSame( array( $counts ), $fired );
		$this->assertNull( Pages::site_stale() );
	}

	public function test_a_finished_run_stores_the_plan_and_a_cancelled_run_does_not(): void {
		$this->seed();
		CheckJob::run_to_end();
		$plan = get_option( 'perfschema_state' )['plan'];
		$this->assertSame( array( 'article', 'organization', 'product', 'social', 'breadcrumb' ), array_keys( $plan ) );

		update_option( 'perfschema_state', array( 'plan' => array( 'kept' => true ) ), false );
		$this->assertTrue( CheckJob::start() );
		CheckJob::cancel();
		$this->assertSame( array( 'kept' => true ), get_option( 'perfschema_state' )['plan'] );
	}

	public function test_a_second_start_is_busy_and_cancel_ends_the_run_without_finishing(): void {
		$this->seed();
		Pages::mark_site_stale( 'plugin' );
		$this->assertTrue( CheckJob::start() );
		$busy = CheckJob::start();
		$this->assertWPError( $busy );
		$this->assertSame( 'perfschema_busy', $busy->get_error_code() );
		$this->assertSame( 409, $busy->get_error_data()['status'] );

		CheckJob::cancel();
		$this->assertFalse( Jobs::status( 'check' )['running'] );
		$this->assertTrue( CheckJob::start() );
		CheckJob::cancel();
		EventLog::flush();
		$this->assertCount( 0, array_filter( EventLog::recent( 10 ), static fn( $e ) => 'check_run' === $e['type'] ) );
		$this->assertNotNull( Pages::site_stale() );
	}

	public function test_rows_outside_the_inventory_go_on_a_finished_run_only(): void {
		$this->seed();
		$gone = array(
			'url'         => home_url( '/gone-page/' ),
			'url_hash'    => md5( home_url( '/gone-page/' ) ),
			'object_type' => 'post',
			'object_id'   => 999999,
			'post_type'   => 'post',
			'checked'     => gmdate( 'Y-m-d H:i:s' ),
			'status'      => 'ok',
		);
		Pages::save( $gone );
		$this->assertNotNull( Pages::get( $gone['url'] ) );

		CheckJob::start();
		CheckJob::cancel();
		$this->assertNotNull( Pages::get( $gone['url'] ) );

		CheckJob::run_to_end();
		$this->assertNull( Pages::get( $gone['url'] ) );
	}

	public function test_the_overdue_batch_and_the_stuck_flag(): void {
		$this->seed();
		CheckJob::start();

		$this->age( 30 );
		CheckJob::nudge();
		$this->assertCount( 0, $this->requests );

		$this->age( 61 );
		CheckJob::nudge();
		$this->assertCount( 3, $this->requests );
		$this->assertFalse( CheckJob::progress()['running'] );

		CheckJob::start();
		$this->age( 301 );
		$this->assertTrue( CheckJob::progress()['stuck'] );
		$this->age( 100 );
		$this->assertFalse( CheckJob::progress()['stuck'] );
	}

	public function test_a_batch_stops_after_twenty_pages(): void {
		$this->seed();
		$pages = array();
		for ( $i = 0; $i < 25; $i++ ) {
			$pages[] = array(
				'url'         => home_url( "/p{$i}/" ),
				'object_type' => 'post',
				'object_id'   => 0,
				'post_type'   => 'post',
			);
		}
		Fetcher::new_token();
		$result = CheckJob::batch(
			array(
				'pages'        => $pages,
				'next'         => 0,
				'total'        => 25,
				'marker'       => false,
				'last_request' => 0.0,
			),
			microtime( true ) + 60
		);
		$this->assertFalse( $result['done'] );
		$this->assertSame( 20, $result['state']['next'] );
		$this->assertCount( 20, $this->requests );
	}

	public function test_a_finished_run_stores_finding_codes_matching_the_rows(): void {
		$this->seed();
		CheckJob::run_to_end();
		global $wpdb;
		$expected = array();
		foreach ( (array) $wpdb->get_col( 'SELECT detail FROM ' . Lifecycle::table() ) as $detail ) { // phpcs:ignore WordPress.DB
			foreach ( (array) ( json_decode( (string) $detail, true )['findings'] ?? array() ) as $finding ) {
				$expected[ $finding['code'] ] = ( $expected[ $finding['code'] ] ?? 0 ) + 1;
			}
		}
		ksort( $expected );
		$this->assertSame( $expected, get_option( 'perfschema_state' )['codes'] );
	}
}
