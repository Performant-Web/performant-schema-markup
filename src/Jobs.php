<?php
/**
 * CORE C5: the batched, resumable job runner.
 *
 * @package Performant\SchemaMarkup
 */

namespace Performant\SchemaMarkup;

use Throwable;

/**
 * Runs a registered callback in short batches, one job per option, on Action Scheduler when it is
 * there and on WP-Cron otherwise. It knows nothing about pages or schema.
 */
final class Jobs {

	private const PREFIX       = 'perfschema_job_';
	private const GROUP        = 'perfschema';
	private const MAX_FAILURES = 3;
	private const LOCK_GRACE   = 60;

	/**
	 * Registered jobs, by name: callback and time_limit.
	 *
	 * @var array<string, array{callback: callable, time_limit: int}>
	 */
	private static array $jobs = array();

	/**
	 * Whether Action Scheduler's actions table exists, by blog ID, for this request.
	 *
	 * @var array<int, bool>
	 */
	private static array $as_tables = array();

	/**
	 * Register a job. Only adds a hook; no option is read.
	 *
	 * @param string               $name Job name.
	 * @param array<string, mixed> $args callback (callable) and time_limit (seconds, default 20).
	 */
	public static function register( string $name, array $args ): void {
		self::$jobs[ $name ] = array(
			'callback'   => $args['callback'],
			'time_limit' => max( 1, (int) ( $args['time_limit'] ?? 20 ) ),
		);
		add_action( self::hook( $name ), array( self::class, 'run_hook' ), 10, 0 );
	}

	/**
	 * Start a job. False when it is already running.
	 *
	 * @param string               $name  Job name.
	 * @param array<string, mixed> $state Initial state.
	 */
	public static function start( string $name, array $state = array() ): bool {
		if ( self::status( $name )['running'] ) {
			return false;
		}
		$record = self::defaults();
		$record = array_merge(
			$record,
			array(
				'running' => true,
				'state'   => $state,
				'started' => time(),
			)
		);
		// The caller's name for the option; add_option keeps autoload off on the first write.
		if ( false === get_option( self::hook( $name ), false ) ) {
			add_option( self::hook( $name ), $record, '', false );
		} else {
			update_option( self::hook( $name ), $record, false );
		}
		self::schedule_next( $name );
		return true;
	}

	/**
	 * What the screen shows about a job.
	 *
	 * @param string $name Job name.
	 * @return array<string, mixed>
	 */
	public static function status( string $name ): array {
		$r = self::read( $name );
		return array(
			'running'       => $r['running'],
			'progress'      => $r['progress'],
			'started'       => $r['started'],
			'finished'      => $r['finished'],
			'last_progress' => $r['last_progress'],
			'last_error'    => $r['last_error'],
			'cancelled'     => $r['cancelled'],
		);
	}

	/**
	 * The state the next batch will continue from.
	 *
	 * @param string $name Job name.
	 * @return array<string, mixed>
	 */
	public static function state( string $name ): array {
		return self::read( $name )['state'];
	}

	/**
	 * End a job, registered in this request or not, and drop what is scheduled for it.
	 *
	 * @param string $name Job name.
	 */
	public static function cancel( string $name ): void {
		$r = get_option( self::hook( $name ), false );
		if ( is_array( $r ) ) {
			$r              = array_merge( self::defaults(), $r );
			$r['running']   = false;
			$r['cancelled'] = true;
			$r['lock']      = 0;
			update_option( self::hook( $name ), $r, false );
		}
		self::unschedule( $name );
	}

	/**
	 * Hook callback: runs the batch of the job whose hook is firing.
	 */
	public static function run_hook(): void {
		$hook = (string) current_filter();
		if ( 0 === strpos( $hook, self::PREFIX ) ) {
			self::run( substr( $hook, strlen( self::PREFIX ) ) );
		}
	}

	/**
	 * Run one batch now, in this request, unless another batch holds the lock.
	 *
	 * @param string $name Job name.
	 */
	public static function run( string $name ): void {
		$r = self::read( $name );
		if ( ! $r['running'] || ! isset( self::$jobs[ $name ] ) ) {
			return;
		}
		$limit = self::$jobs[ $name ]['time_limit'];
		if ( $r['lock'] && ( time() - $r['lock'] ) < $limit + self::LOCK_GRACE ) {
			return;
		}
		$r['lock'] = time();
		self::save( $name, $r );
		// Watchdog: due when the lock goes stale, so a batch that dies still has a next one.
		self::unschedule_cron( $name );
		wp_schedule_single_event( time() + $limit + self::LOCK_GRACE + 1, self::hook( $name ) );

		try {
			$result = call_user_func( self::$jobs[ $name ]['callback'], $r['state'], microtime( true ) + $limit );
			self::finish_batch( $name, $r, $result );
		} catch ( Throwable $e ) {
			self::fail_batch( $name, $r, $e );
		}
	}

	/**
	 * Remove every scheduled batch of every job.
	 */
	public static function unschedule_all(): void {
		foreach ( self::names() as $name ) {
			self::unschedule( $name );
		}
		foreach ( _get_cron_array() as $events ) {
			foreach ( array_keys( (array) $events ) as $hook ) {
				if ( 0 === strpos( (string) $hook, self::PREFIX ) ) {
					wp_clear_scheduled_hook( $hook );
				}
			}
		}
	}

	/**
	 * Remove every job option and scheduled action (uninstall).
	 */
	public static function delete_all(): void {
		self::unschedule_all();
		foreach ( self::names() as $name ) {
			delete_option( self::hook( $name ) );
		}
		self::delete_action_scheduler_rows();
	}

	/**
	 * Delete our Action Scheduler actions and then our group's row. Unscheduling only cancels an
	 * action, and Action Scheduler never removes a group, so without this the group name stays in its
	 * tables after uninstall (QUALITY §3.1). Only our own group is touched; it holds a few rows, and
	 * the loop ends at the first empty page.
	 */
	private static function delete_action_scheduler_rows(): void {
		global $wpdb;
		// A site that never ran Action Scheduler has none of our rows; querying its missing tables logs errors.
		if ( ! function_exists( 'as_get_scheduled_actions' ) || ! class_exists( 'ActionScheduler' ) || ! self::action_scheduler_tables_exist() ) {
			return;
		}
		for ( $page = 0; $page < 100; $page++ ) {
			$ids = as_get_scheduled_actions(
				array(
					'group'    => self::GROUP,
					'per_page' => 100,
				),
				'ids'
			);
			if ( ! $ids ) {
				break;
			}
			foreach ( $ids as $id ) {
				\ActionScheduler::store()->delete_action( (string) $id );
			}
		}
		$groups = $wpdb->prefix . 'actionscheduler_groups';
		if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $groups ) ) ) === $groups ) { // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Looking for Action Scheduler's table.
			$wpdb->delete( $groups, array( 'slug' => self::GROUP ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Action Scheduler has no call that removes a group.
		}
	}

	/**
	 * Save a finished batch and schedule the next.
	 *
	 * @param string              $name   Job name.
	 * @param array<string,mixed> $before The record when the batch began.
	 * @param mixed               $result What the callback returned.
	 */
	private static function finish_batch( string $name, array $before, $result ): void {
		$r = self::read( $name );
		if ( ! $r['running'] ) {
			return; // Cancelled mid-batch: save nothing.
		}
		$result             = is_array( $result ) ? $result : array();
		$r['state']         = (array) ( $result['state'] ?? $before['state'] );
		$r['progress']      = array_merge( $r['progress'], array_map( 'intval', (array) ( $result['progress'] ?? array() ) ) );
		$r['last_progress'] = time();
		$r['failures']      = 0;
		$r['last_error']    = '';
		$r['lock']          = 0;
		$done               = ! empty( $result['done'] );
		if ( $done ) {
			$r['running']  = false;
			$r['finished'] = time();
		}
		self::save( $name, $r );
		self::unschedule_cron( $name );
		if ( ! $done ) {
			self::schedule_next( $name );
		}
	}

	/**
	 * Record a failed batch; the third in a row stops the job.
	 *
	 * @param string              $name   Job name.
	 * @param array<string,mixed> $before The record when the batch began.
	 * @param Throwable           $e      What the callback threw.
	 */
	private static function fail_batch( string $name, array $before, Throwable $e ): void {
		$r = self::read( $name );
		if ( ! $r['running'] ) {
			return;
		}
		++$r['failures'];
		$r['last_error'] = mb_substr( $e->getMessage(), 0, 200 );
		$r['lock']       = 0;
		$stop            = $r['failures'] >= self::MAX_FAILURES;
		if ( $stop ) {
			$r['running']  = false;
			$r['finished'] = time();
		}
		self::save( $name, $r );
		self::unschedule_cron( $name );
		if ( ! $stop ) {
			self::schedule_next( $name );
		}
	}

	/**
	 * Queue the next batch: Action Scheduler when present, WP-Cron otherwise.
	 *
	 * @param string $name Job name.
	 */
	private static function schedule_next( string $name ): void {
		if ( function_exists( 'as_enqueue_async_action' ) ) {
			as_enqueue_async_action( self::hook( $name ), array(), self::GROUP, true );
			return;
		}
		wp_schedule_single_event( time(), self::hook( $name ) );
	}

	/**
	 * Drop every queued batch of a job.
	 *
	 * @param string $name Job name.
	 */
	private static function unschedule( string $name ): void {
		self::unschedule_cron( $name );
		if ( function_exists( 'as_unschedule_all_actions' ) && self::action_scheduler_tables_exist() ) {
			as_unschedule_all_actions( self::hook( $name ), array(), self::GROUP );
		}
	}

	/**
	 * Whether Action Scheduler's actions table exists on the current site. Cached per blog for the
	 * request: the check is one query and a cancel can ask more than once. Callers check that
	 * Action Scheduler is loaded first.
	 */
	private static function action_scheduler_tables_exist(): bool {
		global $wpdb;
		$blog = (int) get_current_blog_id();
		if ( ! isset( self::$as_tables[ $blog ] ) ) {
			$table                    = $wpdb->prefix . 'actionscheduler_actions';
			self::$as_tables[ $blog ] = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) ) === $table; // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Looking for Action Scheduler's table.
		}
		return self::$as_tables[ $blog ];
	}

	/**
	 * Drop the WP-Cron events of a job, watchdog included.
	 *
	 * @param string $name Job name.
	 */
	private static function unschedule_cron( string $name ): void {
		wp_clear_scheduled_hook( self::hook( $name ) );
	}

	/**
	 * The hook and option name of a job.
	 *
	 * @param string $name Job name.
	 */
	private static function hook( string $name ): string {
		return self::PREFIX . $name;
	}

	/**
	 * A job record with nothing in it.
	 *
	 * @return array<string,mixed>
	 */
	private static function defaults(): array {
		return array(
			'running'       => false,
			'state'         => array(),
			'progress'      => array(
				'done'  => 0,
				'total' => 0,
			),
			'started'       => 0,
			'finished'      => 0,
			'last_progress' => 0,
			'last_error'    => '',
			'cancelled'     => false,
			'failures'      => 0,
			'lock'          => 0,
		);
	}

	/**
	 * The stored record of a job, with defaults filled in.
	 *
	 * @param string $name Job name.
	 * @return array<string,mixed>
	 */
	private static function read( string $name ): array {
		$r = get_option( self::hook( $name ), false );
		return is_array( $r ) ? array_merge( self::defaults(), $r ) : self::defaults();
	}

	/**
	 * Store a job record, never autoloaded.
	 *
	 * @param string              $name Job name.
	 * @param array<string,mixed> $r    The record.
	 */
	private static function save( string $name, array $r ): void {
		update_option( self::hook( $name ), $r, false );
	}

	/**
	 * Names of every stored job.
	 *
	 * @return string[]
	 */
	private static function names(): array {
		global $wpdb;
		$like = $wpdb->esc_like( self::PREFIX ) . '%';
		$rows = $wpdb->get_col( $wpdb->prepare( "SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s", $like ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		return array_map( static fn( $o ) => substr( $o, strlen( self::PREFIX ) ), (array) $rows );
	}
}
