<?php
/**
 * Tests for the event log (CORE C6).
 *
 * @package Performant\SchemaMarkup
 */

namespace Performant\SchemaMarkup\Tests;

use Performant\SchemaMarkup\EventLog;
use WP_UnitTestCase;

/**
 * Covers EventLog.
 */
class EventLogTest extends WP_UnitTestCase {

	public function set_up() {
		parent::set_up();
		EventLog::reset();
	}

	public function tear_down() {
		EventLog::reset();
		parent::tear_down();
	}

	/**
	 * The stored option, as the log holds it.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private function stored(): array {
		$rows = get_option( 'perfschema_log', array() );
		return is_array( $rows ) ? $rows : array();
	}

	public function test_add_then_flush_stores_one_entry() {
		EventLog::add(
			'page_failed',
			array(
				'object_id' => 12,
				'code'      => 'timeout',
			)
		);
		EventLog::flush();

		$rows = $this->stored();
		$this->assertCount( 1, $rows );
		$this->assertSame( 'page_failed', $rows[0]['type'] );
		$this->assertIsInt( $rows[0]['time'] );
		$this->assertEqualsWithDelta( time(), $rows[0]['time'], 5 );
		$this->assertSame(
			array(
				'object_id' => 12,
				'code'      => 'timeout',
			),
			$rows[0]['data']
		);
	}

	public function test_flush_with_nothing_buffered_makes_no_query() {
		global $wpdb;
		$before = $wpdb->num_queries;
		EventLog::flush();
		$this->assertSame( $before, $wpdb->num_queries );
	}

	public function test_only_the_newest_1000_rows_are_kept() {
		for ( $i = 1; $i <= 1001; $i++ ) {
			EventLog::add( 'check_run', array( 'n' => $i ) );
		}
		EventLog::flush();

		$rows = $this->stored();
		$this->assertCount( 1000, $rows );
		$this->assertSame( 2, $rows[0]['data']['n'] );
		$this->assertSame( 1001, $rows[999]['data']['n'] );
	}

	public function test_entries_older_than_30_days_are_dropped_on_flush() {
		$day = DAY_IN_SECONDS;
		update_option(
			'perfschema_log',
			array(
				array(
					'time' => time() - 31 * $day,
					'type' => 'too_old',
					'data' => array(),
				),
				array(
					'time' => time() - 29 * $day,
					'type' => 'kept',
					'data' => array(),
				),
			),
			false
		);

		EventLog::add( 'new', array() );
		EventLog::flush();

		$types = array_column( $this->stored(), 'type' );
		$this->assertNotContains( 'too_old', $types );
		$this->assertContains( 'kept', $types );
		$this->assertContains( 'new', $types );
	}

	public function test_data_keeps_integers_and_slugs_and_drops_text_and_addresses() {
		EventLog::add(
			'page_failed',
			array(
				'object_id' => 12,
				'code'      => 'timeout',
				'address'   => 'https://example.com/a',
				'text'      => 'Some page text',
			)
		);
		EventLog::flush();

		$data = $this->stored()[0]['data'];
		$this->assertSame( 12, $data['object_id'] );
		$this->assertSame( 'timeout', $data['code'] );
		$this->assertArrayNotHasKey( 'address', $data );
		$this->assertArrayNotHasKey( 'text', $data );
	}

	public function test_counts_keeps_slug_keys_with_integer_values() {
		EventLog::add(
			'check_run',
			array(
				'counts' => array(
					'ok'     => 3,
					'failed' => 1,
					'bad'    => 'https://example.com',
				),
			)
		);
		EventLog::flush();

		$this->assertSame(
			array(
				'ok'     => 3,
				'failed' => 1,
			),
			$this->stored()[0]['data']['counts']
		);
	}

	public function test_recent_returns_the_newest_first() {
		update_option(
			'perfschema_log',
			array(
				array(
					'time' => 1000,
					'type' => 'a',
					'data' => array(),
				),
				array(
					'time' => 3000,
					'type' => 'c',
					'data' => array(),
				),
				array(
					'time' => 2000,
					'type' => 'b',
					'data' => array(),
				),
			),
			false
		);

		$types = array_column( EventLog::recent( 2 ), 'type' );
		$this->assertSame( array( 'c', 'b' ), $types );
	}

	public function test_lines_are_plain_text_without_addresses() {
		EventLog::add(
			'page_failed',
			array(
				'object_id' => 12,
				'code'      => 'timeout',
			)
		);
		EventLog::flush();

		$lines = EventLog::lines( 1 );
		$this->assertCount( 1, $lines );
		$this->assertMatchesRegularExpression( '/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2} UTC page_failed /', $lines[0] );
		$this->assertStringContainsString( 'object_id=12', $lines[0] );
		$this->assertStringContainsString( 'code=timeout', $lines[0] );
		$this->assertStringNotContainsString( 'http', $lines[0] );
	}

	public function test_the_option_is_not_autoloaded() {
		EventLog::add( 'check_run', array() );
		EventLog::flush();

		// wp_load_alloptions() returns only the autoloaded options.
		$this->assertArrayNotHasKey( 'perfschema_log', wp_load_alloptions() );
	}

	public function test_reset_deletes_the_option() {
		EventLog::add( 'check_run', array() );
		EventLog::flush();
		EventLog::reset();

		$this->assertFalse( get_option( 'perfschema_log', false ) );
		$this->assertSame( array(), EventLog::recent( 10 ) );
	}

	public function test_recent_and_lines_are_empty_when_the_option_is_missing() {
		$this->assertSame( array(), EventLog::recent( 5 ) );
		$this->assertSame( array(), EventLog::lines( 5 ) );
	}
}
