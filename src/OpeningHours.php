<?php
/**
 * The opening hours rows' parsing and validation (SPEC §8 F10).
 *
 * @package Performant\SchemaMarkup
 */

namespace Performant\SchemaMarkup;

/**
 * Turns submitted hours rows into stored rows, or refuses the first bad one naming it.
 * Its own file so `OrganizationForm` stays short; `Builder` and `Visible` read the stored rows too.
 */
final class OpeningHours {

	public const DAYS = array( 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday', 'Sunday' );

	public const MAX_ROWS = 14;

	/**
	 * Validate the submitted rows.
	 *
	 * @param mixed $rows List of rows with `days`, `opens` and `closes`.
	 * @return array<int,array{days:string[],opens:string,closes:string}>|\WP_Error Rows to store, or the first refusal.
	 */
	public static function validate( $rows ) {
		$rows   = is_array( $rows ) ? array_values( $rows ) : array();
		$stored = array();
		foreach ( $rows as $index => $row ) {
			$row    = is_array( $row ) ? $row : array();
			$days   = self::days( $row['days'] ?? array() );
			$opens  = self::time_text( $row['opens'] ?? '' );
			$closes = self::time_text( $row['closes'] ?? '' );
			if ( array() === $days && '' === $opens && '' === $closes ) {
				continue;
			}
			$n = $index + 1;
			if ( count( $stored ) >= self::MAX_ROWS ) {
				return self::refuse( __( 'Up to 14 rows of opening hours.', 'performant-schema-markup' ) );
			}
			if ( array() === $days ) {
				/* translators: %d: row number. */
				return self::refuse( sprintf( __( 'Row %d: choose at least one day.', 'performant-schema-markup' ), $n ) );
			}
			if ( '' === $opens || '' === $closes ) {
				/* translators: %d: row number. */
				return self::refuse( sprintf( __( 'Row %d: give an opening and a closing time.', 'performant-schema-markup' ), $n ) );
			}
			if ( ! self::is_time( $opens ) || ! self::is_time( $closes ) ) {
				/* translators: %d: row number. */
				return self::refuse( sprintf( __( 'Row %d: write times as HH:MM, for example 09:00.', 'performant-schema-markup' ), $n ) );
			}
			if ( $opens === $closes ) {
				/* translators: %d: row number. */
				return self::refuse( sprintf( __( 'Row %d: Closing is the same as opening.', 'performant-schema-markup' ), $n ) );
			}
			$stored[] = array(
				'days'   => $days,
				'opens'  => $opens,
				'closes' => $closes,
			);
		}
		return $stored;
	}

	/**
	 * Stored rows as schema.org OpeningHoursSpecification members, in stored order.
	 *
	 * @param array<int,array<string,mixed>> $rows Stored rows.
	 * @return array<int,array<string,mixed>>
	 */
	public static function specification( array $rows ): array {
		$out = array();
		foreach ( $rows as $row ) {
			$out[] = array(
				'@type'     => 'OpeningHoursSpecification',
				'dayOfWeek' => array_values( (array) ( $row['days'] ?? array() ) ),
				'opens'     => (string) ( $row['opens'] ?? '' ),
				'closes'    => (string) ( $row['closes'] ?? '' ),
			);
		}
		return $out;
	}

	/**
	 * The chosen days, as day names in week order. Unknown names are dropped.
	 *
	 * @param mixed $raw Submitted days.
	 * @return string[]
	 */
	private static function days( $raw ): array {
		$raw = is_array( $raw ) ? $raw : array();
		return array_values( array_intersect( self::DAYS, array_map( 'strval', array_filter( $raw, 'is_scalar' ) ) ) );
	}

	/**
	 * A time as submitted, trimmed.
	 *
	 * @param mixed $value Raw value.
	 */
	private static function time_text( $value ): string {
		return trim( is_scalar( $value ) ? (string) $value : '' );
	}

	/**
	 * Is it HH:MM, 00:00 to 23:59?
	 *
	 * @param string $time Time text.
	 */
	private static function is_time( string $time ): bool {
		return 1 === preg_match( '/^([01]\d|2[0-3]):[0-5]\d$/', $time );
	}

	/**
	 * The refusal, naming the field.
	 *
	 * @param string $message Message.
	 */
	private static function refuse( string $message ): \WP_Error {
		return new \WP_Error(
			'perfschema_invalid_field',
			$message,
			array(
				'status' => 400,
				'field'  => 'opening_hours',
			)
		);
	}
}
