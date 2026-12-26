<?php
/**
 * Opening hours rows (SPEC §8 F10).
 *
 * @package Performant\SchemaMarkup
 */

namespace Performant\SchemaMarkup\Tests;

use Performant\SchemaMarkup\OpeningHours;
use WP_UnitTestCase;

/**
 * Opening hours rows: refusals naming the row, and what is stored.
 *
 * @covers \Performant\SchemaMarkup\OpeningHours
 */
class OpeningHoursTest extends WP_UnitTestCase {

	private function row( string $opens, string $closes, array $days = array( 'Monday' ) ): array {
		return array(
			'days'   => $days,
			'opens'  => $opens,
			'closes' => $closes,
		);
	}

	public function test_equal_times_refused_naming_the_row(): void {
		$result = OpeningHours::validate( array( $this->row( '09:00', '17:00' ), $this->row( '09:00', '09:00' ) ) );
		$this->assertWPError( $result );
		$this->assertSame( 'Row 2: Closing is the same as opening.', $result->get_error_message() );
		$this->assertSame( 'opening_hours', $result->get_error_data()['field'] );
	}

	public function test_closing_after_midnight_is_accepted_as_given(): void {
		$this->assertSame( array( $this->row( '22:00', '02:00' ) ), OpeningHours::validate( array( $this->row( '22:00', '02:00' ) ) ) );
	}

	public function test_bad_time_format_refused(): void {
		$result = OpeningHours::validate( array( $this->row( '9:00', '17:00' ) ) );
		$this->assertWPError( $result );
		$this->assertSame( 'Row 1: write times as HH:MM, for example 09:00.', $result->get_error_message() );
		$this->assertWPError( OpeningHours::validate( array( $this->row( '09:00', '24:00' ) ) ) );
	}

	public function test_fifteen_filled_rows_refused(): void {
		$rows   = array_fill( 0, 15, $this->row( '09:00', '17:00' ) );
		$result = OpeningHours::validate( $rows );
		$this->assertWPError( $result );
		$this->assertSame( 'Up to 14 rows of opening hours.', $result->get_error_message() );
		$this->assertCount( 14, OpeningHours::validate( array_slice( $rows, 0, 14 ) ) );
	}

	public function test_empty_row_ignored_and_missing_parts_refused(): void {
		$this->assertSame( array(), OpeningHours::validate( array( $this->row( '', '', array() ) ) ) );
		$this->assertSame( 'Row 1: choose at least one day.', OpeningHours::validate( array( $this->row( '09:00', '17:00', array() ) ) )->get_error_message() );
		$this->assertSame( 'Row 1: give an opening and a closing time.', OpeningHours::validate( array( $this->row( '09:00', '' ) ) )->get_error_message() );
	}
}
