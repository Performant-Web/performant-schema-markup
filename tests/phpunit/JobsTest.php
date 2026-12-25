<?php
/**
 * Tests for the job runner (CORE C5).
 *
 * @package Performant\SchemaMarkup
 */

namespace Performant\SchemaMarkup\Tests;

use Performant\SchemaMarkup\Jobs;
use WP_UnitTestCase;

/**
 * Covers Jobs.
 */
class JobsTest extends WP_UnitTestCase {

	/**
	 * Callback runs so far.
	 *
	 * @var int
	 */
	private int $calls = 0;

	/**
	 * Deadline the callback last received.
	 *
	 * @var float
	 */
	private float $deadline = 0;

	/**
	 * From this call on the callback throws; 0 for never.
	 *
	 * @var int
	 */
	private int $throw_from = 0;

	/**
	 * Runs inside the callback, while the batch is in progress; null for nothing.
	 *
	 * @var callable|null
	 */
	private $inside = null;

	public function set_up() {
		parent::set_up();
		$this->calls      = 0;
		$this->throw_from = 0;
		$this->inside     = null;
		Jobs::register(
			't',
			array(
				'time_limit' => 5,
				'callback'   => function ( array $state, float $deadline ) {
					++$this->calls;
					$this->deadline = $deadline;
					if ( $this->inside ) {
						( $this->inside )();
					}
					if ( $this->throw_from && $this->calls >= $this->throw_from ) {
						throw new \RuntimeException( str_repeat( 'x', 300 ) ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Test.
					}
					$n = ( $state['n'] ?? 0 ) + 1;
					return array(
						'state'    => array( 'n' => $n ),
						'done'     => 3 === $n,
						'progress' => array(
							'done'  => $n,
							'total' => 3,
						),
					);
				},
			)
		);
	}

	public function tear_down() {
		Jobs::delete_all();
		parent::tear_down();
	}

	private function lock_option( int $lock ): void {
		$o         = get_option( 'perfschema_job_t' );
		$o['lock'] = $lock;
		update_option( 'perfschema_job_t', $o, false );
	}

	public function test_three_batches_run_to_done() {
		$this->assertTrue( Jobs::start( 't' ) );
		for ( $i = 1; $i <= 3; $i++ ) {
			$before = microtime( true );
			do_action( 'perfschema_job_t' );
			$this->assertSame( $i, Jobs::status( 't' )['progress']['done'] );
			$this->assertLessThanOrEqual( $before + 5.5, $this->deadline );
		}
		$this->assertFalse( Jobs::status( 't' )['running'] );
		$this->assertGreaterThan( 0, Jobs::status( 't' )['finished'] );
		do_action( 'perfschema_job_t' );
		$this->assertSame( 3, $this->calls );
	}

	public function test_second_start_is_refused() {
		$this->assertTrue( Jobs::start( 't' ) );
		$this->assertFalse( Jobs::start( 't' ) );
	}

	public function test_cancel_stops_and_unschedules() {
		Jobs::start( 't' );
		Jobs::cancel( 't' );
		do_action( 'perfschema_job_t' );
		$this->assertSame( 0, $this->calls );
		$this->assertTrue( Jobs::status( 't' )['cancelled'] );
		$this->assertFalse( Jobs::status( 't' )['running'] );
		$this->assertFalse( wp_next_scheduled( 'perfschema_job_t' ) );
	}

	public function test_cancel_unregistered_job() {
		update_option( 'perfschema_job_ghost', array( 'running' => true ), false );
		Jobs::cancel( 'ghost' );
		$this->assertFalse( Jobs::status( 'ghost' )['running'] );
		$this->assertTrue( Jobs::status( 'ghost' )['cancelled'] );
	}

	public function test_throw_keeps_state_and_resumes() {
		Jobs::start( 't' );
		do_action( 'perfschema_job_t' );
		$this->throw_from = 2;
		do_action( 'perfschema_job_t' );
		$status = Jobs::status( 't' );
		$this->assertSame( 200, strlen( $status['last_error'] ) );
		$this->assertTrue( $status['running'] );
		$this->assertSame( array( 'n' => 1 ), Jobs::state( 't' ) );
		$this->throw_from = 0;
		do_action( 'perfschema_job_t' );
		$this->assertSame( array( 'n' => 2 ), Jobs::state( 't' ) );
		$this->assertSame( '', Jobs::status( 't' )['last_error'] );
	}

	public function test_three_throws_stop_the_job() {
		$this->throw_from = 1;
		Jobs::start( 't' );
		for ( $i = 0; $i < 3; $i++ ) {
			do_action( 'perfschema_job_t' );
		}
		$status = Jobs::status( 't' );
		$this->assertFalse( $status['running'] );
		$this->assertNotSame( '', $status['last_error'] );
	}

	public function test_fresh_lock_respected_stale_taken_over() {
		Jobs::start( 't' );
		$this->lock_option( time() );
		Jobs::run( 't' );
		$this->assertSame( 0, $this->calls );
		$this->lock_option( time() - 100 );
		Jobs::run( 't' );
		$this->assertSame( 1, $this->calls );
	}

	/**
	 * The watchdog is due time_limit + 60 + 1 seconds after the batch starts, and is gone once the job ends.
	 */
	public function test_watchdog_is_due_during_batch_and_cleared_when_done() {
		$seen         = array();
		$this->inside = function () use ( &$seen ) {
			$seen[] = array( time(), wp_next_scheduled( 'perfschema_job_t' ) );
		};
		Jobs::start( 't' );
		for ( $i = 1; $i <= 3; $i++ ) {
			do_action( 'perfschema_job_t' );
		}
		$this->assertCount( 3, $seen );
		foreach ( $seen as [ $now, $due ] ) {
			$this->assertGreaterThanOrEqual( $now + 5 + 60, $due, 'watchdog not earlier than the grace period' );
			$this->assertLessThanOrEqual( $now + 5 + 62, $due, 'watchdog not later than the grace period' );
		}
		$this->assertFalse( Jobs::status( 't' )['running'] );
		$this->assertFalse( wp_next_scheduled( 'perfschema_job_t' ), 'no watchdog after the job is done' );
	}

	/**
	 * After a batch that is not done, the next batch is due now; the watchdog must not be left behind.
	 */
	public function test_batch_not_done_queues_only_the_next_batch() {
		Jobs::start( 't' );
		do_action( 'perfschema_job_t' );
		$this->assertTrue( Jobs::status( 't' )['running'] );
		$next = wp_next_scheduled( 'perfschema_job_t' );
		if ( function_exists( 'as_has_scheduled_action' ) ) {
			$this->assertTrue( as_has_scheduled_action( 'perfschema_job_t', array(), 'perfschema' ) );
		}
		$this->assertTrue( false === $next || $next <= time() + 1, 'a WP-Cron event, if any, is the next batch and due now' );
	}

	public function test_cancel_during_run_clears_watchdog() {
		// Cancel from inside the batch, where the watchdog is set; finish_batch then saves nothing and queues nothing.
		$this->inside = function () {
			// The watchdog is always a WP-Cron event (Jobs::run), whether or not Action Scheduler is loaded.
			$this->assertNotFalse( wp_next_scheduled( 'perfschema_job_t' ), 'watchdog set during the batch' );
			Jobs::cancel( 't' );
		};
		Jobs::start( 't' );
		// The next batch is an Action Scheduler action when AS is loaded (WooCommerce bundles it); start queues it.
		$as = function_exists( 'as_has_scheduled_action' );
		if ( $as ) {
			$this->assertTrue( as_has_scheduled_action( 'perfschema_job_t', array(), 'perfschema' ), 'a batch is queued before the run' );
		}
		do_action( 'perfschema_job_t' );
		$this->assertFalse( wp_next_scheduled( 'perfschema_job_t' ), 'cancel clears the WP-Cron watchdog' );
		if ( $as ) {
			$this->assertFalse( as_has_scheduled_action( 'perfschema_job_t', array(), 'perfschema' ), 'cancel clears the next AS batch' );
		}
	}

	public function test_cancel_leaves_no_pending_action_in_group() {
		if ( ! function_exists( 'as_get_scheduled_actions' ) ) {
			$this->markTestSkipped( 'Action Scheduler is not loaded.' );
		}
		Jobs::start( 't' );
		$this->assertNotEmpty( $this->pending_group_actions() );
		Jobs::cancel( 't' );
		$this->assertSame( array(), $this->pending_group_actions() );
	}

	/**
	 * Pending Action Scheduler action IDs in our group.
	 *
	 * @return array<int, mixed>
	 */
	private function pending_group_actions(): array {
		return as_get_scheduled_actions(
			array(
				'group'  => 'perfschema',
				'status' => 'pending',
			),
			'ids'
		);
	}

	public function test_unschedule_all_and_delete_all() {
		Jobs::start( 't' );
		Jobs::unschedule_all();
		$this->assertFalse( wp_next_scheduled( 'perfschema_job_t' ) );
		Jobs::delete_all();
		$this->assertFalse( get_option( 'perfschema_job_t' ) );
	}

	public function test_option_is_not_autoloaded() {
		global $wpdb;
		Jobs::start( 't' );
		do_action( 'perfschema_job_t' );
		$auto = $wpdb->get_var( "SELECT autoload FROM {$wpdb->options} WHERE option_name = 'perfschema_job_t'" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$this->assertContains( $auto, array( 'off', 'no', 'auto-off' ) );
	}

	public function test_action_scheduler_branch() {
		if ( ! function_exists( 'as_enqueue_async_action' ) ) {
			$this->markTestSkipped( 'Action Scheduler is not loaded.' );
		}
		Jobs::start( 't' );
		$this->assertTrue( as_has_scheduled_action( 'perfschema_job_t', array(), 'perfschema' ) );
		Jobs::cancel( 't' );
		$this->assertFalse( as_has_scheduled_action( 'perfschema_job_t', array(), 'perfschema' ) );
	}

	public function test_delete_all_leaves_no_action_scheduler_group() {
		if ( ! function_exists( 'as_schedule_single_action' ) || ! class_exists( 'ActionScheduler' ) ) {
			$this->fail( 'Action Scheduler must be loaded: WooCommerce bundles it (SPEC §12; .dev.env WOOCOMMERCE=on).' );
		}
		$store    = \ActionScheduler::store();
		$pending  = as_schedule_single_action( time() + HOUR_IN_SECONDS, 'perfschema_job_t', array( 1 ), 'perfschema' );
		$complete = as_schedule_single_action( time() + HOUR_IN_SECONDS, 'perfschema_job_t', array( 2 ), 'perfschema' );
		$canceled = as_schedule_single_action( time() + HOUR_IN_SECONDS, 'perfschema_job_t', array( 3 ), 'perfschema' );
		$other    = as_schedule_single_action( time() + HOUR_IN_SECONDS, 'other_plugin_job', array(), 'perfschema-test-other' );
		$store->mark_complete( $complete );
		$store->cancel_action( $canceled );
		$this->assertSame( 'complete', $store->get_status( $complete ) );
		$this->assertSame( 'canceled', $store->get_status( $canceled ) );

		// The call delete_all() relies on: with no status it returns every status.
		$query = array(
			'group'    => 'perfschema',
			'per_page' => 100,
		);
		$ids   = array_map( 'intval', as_get_scheduled_actions( $query, 'ids' ) );
		foreach ( array( $pending, $complete, $canceled ) as $id ) {
			$this->assertContains( $id, $ids, 'no status means every status' );
		}

		$ours = $this->group_id( 'perfschema' );
		Jobs::delete_all();

		$this->assertSame( 0, $this->action_rows( $ours ), 'no action of any status is left in our group' );
		$this->assertSame( 0, $this->group_rows( 'perfschema' ), 'the perfschema group is gone' );
		$this->assertSame( 1, $this->action_rows( $this->group_id( 'perfschema-test-other' ) ), 'another group\'s action stays' );
		$this->assertSame( 1, $this->group_rows( 'perfschema-test-other' ), 'another group\'s row stays' );
		$this->assertSame( 'pending', $store->get_status( $other ) );
	}

	/**
	 * Rows in Action Scheduler's actions table with a group ID, whatever the group table holds.
	 *
	 * @param int $group_id Group ID.
	 */
	private function action_rows( int $group_id ): int {
		global $wpdb;
		$actions = $wpdb->prefix . 'actionscheduler_actions';
		return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$actions} WHERE group_id = %d", $group_id ) ); // phpcs:ignore WordPress.DB
	}

	/**
	 * A group's ID in Action Scheduler's groups table.
	 *
	 * @param string $group Group slug.
	 */
	private function group_id( string $group ): int {
		global $wpdb;
		$groups = $wpdb->prefix . 'actionscheduler_groups';
		$id     = (int) $wpdb->get_var( $wpdb->prepare( "SELECT group_id FROM {$groups} WHERE slug = %s", $group ) ); // phpcs:ignore WordPress.DB
		$this->assertGreaterThan( 0, $id, "group {$group} exists" );
		return $id;
	}

	/**
	 * Rows in Action Scheduler's groups table for a slug.
	 *
	 * @param string $group Group slug.
	 */
	private function group_rows( string $group ): int {
		global $wpdb;
		$groups = $wpdb->prefix . 'actionscheduler_groups';
		return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$groups} WHERE slug = %s", $group ) ); // phpcs:ignore WordPress.DB
	}
}
