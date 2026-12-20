<?php
/**
 * CORE C6: the capped, 30-day event log.
 *
 * @package Performant\SchemaMarkup
 */

namespace Performant\SchemaMarkup;

/**
 * Keeps short event lines (counts, post IDs, error codes) in one option. Nothing here reads a page
 * or an address: `data` is whitelisted on the way in, so a stray URL or text cannot be stored.
 */
final class EventLog {

	private const OPTION   = 'perfschema_log';
	private const MAX_ROWS = 1000;
	private const SLUG     = '/^[a-z0-9_-]{1,40}$/';

	/**
	 * Entries added in this request and not yet written.
	 *
	 * @var array<int, array{time: int, type: string, data: array<string, mixed>}>
	 */
	private static array $buffer = array();

	/**
	 * Whether the shutdown flush is already hooked.
	 *
	 * @var bool
	 */
	private static bool $hooked = false;

	/**
	 * Buffer one entry. Written on shutdown, or by flush().
	 *
	 * @param string               $type Slug naming the event, e.g. check_run.
	 * @param array<string, mixed> $data Integers, slugs, or counts (slug => integer). Anything else is dropped.
	 */
	public static function add( string $type, array $data = array() ): void {
		if ( ! self::$hooked ) {
			self::$hooked = true;
			add_action( 'shutdown', array( self::class, 'flush' ) );
		}
		self::$buffer[] = array(
			'time' => time(),
			'type' => self::slug( $type ) ?? 'unknown',
			'data' => self::clean( $data ),
		);
	}

	/**
	 * Write the buffer with one option update, then prune. Does nothing, and makes no query, when empty.
	 */
	public static function flush(): void {
		if ( array() === self::$buffer ) {
			return;
		}
		$rows         = array_merge( self::stored(), self::$buffer );
		self::$buffer = array();
		update_option( self::OPTION, self::prune( $rows ), false );
	}

	/**
	 * The newest stored entries, newest first (by time, then by position).
	 *
	 * @param int $n How many.
	 * @return array<int, array{time: int, type: string, data: array<string, mixed>}>
	 */
	public static function recent( int $n ): array {
		$rows  = self::stored();
		$order = array_keys( $rows );
		// Compare [time, position]: ties on time go to the later position, so the order is stable.
		usort(
			$order,
			static fn( int $a, int $b ): int => array( $rows[ $b ]['time'], $b ) <=> array( $rows[ $a ]['time'], $a )
		);
		return array_map(
			static fn( int $i ): array => $rows[ $i ],
			array_slice( $order, 0, max( 0, $n ) )
		);
	}

	/**
	 * Plain-text lines for diagnostics, newest first: `Y-m-d H:i:s UTC type key=value ...`.
	 *
	 * @param int $n How many.
	 * @return string[]
	 */
	public static function lines( int $n ): array {
		$lines = array();
		foreach ( self::recent( $n ) as $row ) {
			$pairs = array();
			foreach ( $row['data'] as $key => $value ) {
				$pairs[] = is_array( $value ) ? $key . '=' . self::join_counts( $value ) : $key . '=' . $value;
			}
			$lines[] = trim(
				gmdate( 'Y-m-d H:i:s', $row['time'] ) . ' UTC ' . $row['type'] . ' ' . implode( ' ', $pairs )
			);
		}
		return $lines;
	}

	/**
	 * Delete the stored log and anything buffered. For tests and uninstall.
	 */
	public static function reset(): void {
		self::$buffer = array();
		delete_option( self::OPTION );
	}

	/**
	 * The stored rows, oldest first, with anything malformed skipped.
	 *
	 * @return array<int, array{time: int, type: string, data: array<string, mixed>}>
	 */
	private static function stored(): array {
		$rows = get_option( self::OPTION, array() );
		if ( ! is_array( $rows ) ) {
			return array();
		}
		$out = array();
		foreach ( $rows as $row ) {
			if ( is_array( $row ) && isset( $row['time'], $row['type'], $row['data'] ) ) {
				$out[] = array(
					'time' => (int) $row['time'],
					'type' => (string) $row['type'],
					'data' => (array) $row['data'],
				);
			}
		}
		return $out;
	}

	/**
	 * Drop entries older than 30 days, then keep the newest MAX_ROWS by position.
	 *
	 * @param array<int, array{time: int, type: string, data: array<string, mixed>}> $rows Rows, oldest appended first.
	 * @return array<int, array{time: int, type: string, data: array<string, mixed>}>
	 */
	private static function prune( array $rows ): array {
		$cutoff = time() - 30 * DAY_IN_SECONDS;
		$kept   = array_values(
			array_filter( $rows, static fn( array $row ): bool => (int) $row['time'] >= $cutoff )
		);
		return array_slice( $kept, -self::MAX_ROWS );
	}

	/**
	 * Keep integers, slugs, and counts (slug => integer). Anything else is dropped.
	 *
	 * @param array<mixed, mixed> $data Raw data.
	 * @return array<string, mixed>
	 */
	private static function clean( array $data ): array {
		$out = array();
		foreach ( $data as $key => $value ) {
			$key = self::slug( (string) $key );
			if ( null === $key ) {
				continue;
			}
			if ( is_int( $value ) ) {
				$out[ $key ] = $value;
			} elseif ( is_string( $value ) && null !== self::slug( $value ) ) {
				$out[ $key ] = $value;
			} elseif ( 'counts' === $key && is_array( $value ) ) {
				$counts = self::counts( $value );
				if ( array() !== $counts ) {
					$out[ $key ] = $counts;
				}
			}
		}
		return $out;
	}

	/**
	 * Keep only slug => integer pairs of a counts array.
	 *
	 * @param array<mixed, mixed> $value Raw counts.
	 * @return array<string, int>
	 */
	private static function counts( array $value ): array {
		$out = array();
		foreach ( $value as $key => $count ) {
			$key = is_string( $key ) ? self::slug( $key ) : null;
			if ( null !== $key && is_int( $count ) ) {
				$out[ $key ] = $count;
			}
		}
		return $out;
	}

	/**
	 * Render a counts array as `ok:3,failed:1` for a diagnostics line.
	 *
	 * @param array<string, mixed> $counts Counts as stored.
	 */
	private static function join_counts( array $counts ): string {
		$parts = array();
		foreach ( $counts as $key => $count ) {
			$parts[] = $key . ':' . $count;
		}
		return implode( ',', $parts );
	}

	/**
	 * The value when it is a slug, otherwise null.
	 *
	 * @param string $value Candidate.
	 */
	private static function slug( string $value ): ?string {
		return 1 === preg_match( self::SLUG, $value ) ? $value : null;
	}
}
