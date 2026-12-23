<?php
/**
 * The check run: the inventory taken in batches (SPEC F3).
 *
 * @package Performant\SchemaMarkup
 */

namespace Performant\SchemaMarkup\Jobs;

use Performant\SchemaMarkup\Check\Fetcher;
use Performant\SchemaMarkup\Check\Rules;
use Performant\SchemaMarkup\Check\Runner;
use Performant\SchemaMarkup\EventLog;
use Performant\SchemaMarkup\Jobs;
use Performant\SchemaMarkup\Pages;
use Performant\SchemaMarkup\Plan;
use WP_Error;

/**
 * Starts, batches, cancels and finishes one run on the job runner. The inventory lives in the job's state.
 */
final class CheckJob {

	private const JOB         = 'check';
	private const BATCH_PAGES = 20;
	private const OVERDUE     = 60;
	private const STUCK       = 300;
	private const STATE       = 'perfschema_state';

	/**
	 * Start a run, or say one is already going.
	 *
	 * @return true|WP_Error
	 */
	public static function start() {
		if ( Jobs::status( self::JOB )['running'] ) {
			return new WP_Error( 'perfschema_busy', __( 'A check is already running.', 'performant-schema-markup' ), array( 'status' => 409 ) );
		}
		$inventory = Pages::inventory();
		Fetcher::new_token();
		$started = Jobs::start(
			self::JOB,
			array(
				'pages'        => $inventory['pages'],
				'next'         => 0,
				'total'        => (int) $inventory['total'],
				'marker'       => false,
				'last_request' => 0.0,
			)
		);
		if ( ! $started ) {
			return new WP_Error( 'perfschema_busy', __( 'A check is already running.', 'performant-schema-markup' ), array( 'status' => 409 ) );
		}
		return true;
	}

	/**
	 * End the run; rows written stay. Fine when none runs.
	 */
	public static function cancel(): void {
		Jobs::cancel( self::JOB );
	}

	/**
	 * One batch: up to 20 pages or until the deadline.
	 *
	 * @param array<string, mixed> $state    The job state.
	 * @param float                $deadline Unix time with microseconds.
	 * @return array<string, mixed> state, progress and done.
	 */
	public static function batch( array $state, float $deadline ): array {
		Fetcher::extend_token();
		Fetcher::set_last( (float) ( $state['last_request'] ?? 0.0 ) );
		$token = (string) get_transient( 'perfschema_check_token' );
		$pages = (array) ( $state['pages'] ?? array() );
		$next  = (int) ( $state['next'] ?? 0 );
		$did   = 0;
		$size  = count( $pages );

		while ( $next < $size && $did < self::BATCH_PAGES && microtime( true ) < $deadline ) {
			$row = Runner::check( (array) $pages[ $next ], $token );
			if ( ! empty( $row['detail']['marker']['fired'] ) ) {
				$state['marker'] = true;
			}
			$state['last_request'] = microtime( true );
			++$next;
			++$did;
		}
		$state['next'] = $next;
		$done          = $next >= $size;
		if ( $done ) {
			self::finish( $state );
		}
		return array(
			'state'    => $state,
			'progress' => array(
				'done'  => $next,
				'total' => count( $pages ),
			),
			'done'     => $done,
		);
	}

	/**
	 * Pages done of pages in the inventory.
	 *
	 * @return array{running: bool, done: int, of: int, stuck: bool}
	 */
	public static function progress(): array {
		$status = Jobs::status( self::JOB );
		$state  = Jobs::state( self::JOB );
		$since  = self::since( $status );
		return array(
			'running' => (bool) $status['running'],
			'done'    => (int) ( $state['next'] ?? 0 ),
			'of'      => count( (array) ( $state['pages'] ?? array() ) ),
			'stuck'   => $status['running'] && $since > 0 && self::STUCK <= time() - $since,
		);
	}

	/**
	 * Run one overdue batch in this request, when the run has made no progress for a minute.
	 */
	public static function nudge(): void {
		$status = Jobs::status( self::JOB );
		if ( ! $status['running'] ) {
			return;
		}
		$since = self::since( $status );
		if ( self::OVERDUE <= time() - $since ) {
			Jobs::run( self::JOB );
		}
	}

	/**
	 * When the run last moved: its last batch, or its start before the first.
	 *
	 * @param array<string, mixed> $status Jobs::status().
	 */
	private static function since( array $status ): int {
		return (int) ( $status['last_progress'] > 0 ? $status['last_progress'] : $status['started'] );
	}

	/**
	 * Run batches until the run ends (WP-CLI).
	 *
	 * @return array<string, int> Counts per status.
	 */
	public static function run_to_end(): array {
		if ( ! Jobs::status( self::JOB )['running'] ) {
			self::start();
		}
		while ( Jobs::status( self::JOB )['running'] ) {
			$before = (int) ( Jobs::state( self::JOB )['next'] ?? 0 );
			Jobs::run( self::JOB );
			if ( (int) ( Jobs::state( self::JOB )['next'] ?? 0 ) === $before ) {
				break; // Another batch holds the lock: do not spin.
			}
		}
		return Pages::counts();
	}

	/**
	 * The last batch: drop rows outside this inventory, clear the stale flag, record the run.
	 *
	 * @param array<string, mixed> $state The job state.
	 */
	private static function finish( array $state ): void {
		$pages = (array) $state['pages'];
		Pages::delete_not_in( array_map( static fn( $p ) => md5( (string) ( $p['url'] ?? '' ) ), $pages ) );
		Pages::clear_site_stale();
		$counts = Pages::counts();

		$saved = get_option( self::STATE, array() );
		$saved = is_array( $saved ) ? $saved : array();
		update_option(
			self::STATE,
			array_merge(
				$saved,
				array(
					'last_run'    => time(),
					'total'       => (int) $state['total'],
					'checked'     => count( $pages ),
					'counts'      => $counts,
					'codes'       => Pages::finding_codes(),
					'rules_date'  => Rules::DATE,
					'marker_seen' => ! empty( $state['marker'] ),
				)
			),
			false
		);
		Plan::on_run_finished( $pages );
		EventLog::add( 'check_run', $counts );

		/**
		 * Fires when a check run has finished (not when cancelled).
		 *
		 * @param array<string, int> $counts Pages per status.
		 */
		do_action( 'perfschema_check_finished', $counts );
	}
}
