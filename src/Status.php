<?php
/**
 * The status header and the progress line (SPEC §8 F7, F3; CORE C3).
 *
 * @package Performant\SchemaMarkup
 */

namespace Performant\SchemaMarkup;

use Performant\SchemaMarkup\Check\Rules;

/**
 * Picks the first matching line of F7's table from stored state. At most three queries of ours
 * (the state option, the counts, the duplicate rows) and no HTTP request.
 */
final class Status {

	private const STATE    = 'perfschema_state';
	private const SETTINGS = 'perfschema_settings';
	private const SCREEN   = 'tools.php?page=performant-schema-markup';

	/**
	 * The header: the first line that applies, in the table's order.
	 *
	 * @return array{line: string, colour: string, text: string, link: ?string, action: ?string}
	 */
	public static function header(): array {
		$state = get_option( self::STATE, array() );
		$state = is_array( $state ) ? $state : array();
		if ( ! empty( $state['table_error'] ) ) {
			/* translators: %s: the database's error message. */
			return self::line( 'table_error', 'red', sprintf( __( "The plugin's table could not be created: %s", 'performant-schema-markup' ), (string) $state['table_error'] ) );
		}
		$counts = Pages::counts();
		$m      = array_sum( $counts );
		return self::problem_line( $counts, $m )
			?? self::notice_line( $state )
			?? self::count_line( $counts, $m )
			?? self::run_line( $state, $m );
	}

	/**
	 * The Copy diagnostics text (F7, CORE C8).
	 */
	public static function diagnostics(): string {
		return Diagnostics::text();
	}

	/**
	 * Add our section to Site Health → Info.
	 *
	 * @param array<string, mixed> $info The debug information.
	 * @return array<string, mixed>
	 */
	public static function site_health( array $info ): array {
		return Diagnostics::site_health( $info );
	}

	/**
	 * The line under the header while a run is stuck, or null.
	 *
	 * @param array<string, mixed> $progress CheckJob::progress().
	 */
	public static function progress_line( array $progress ): ?string {
		if ( empty( $progress['stuck'] ) ) {
			return null;
		}
		return __( "The check isn't moving. Your site's background tasks may be blocked: see Site Health → Status.", 'performant-schema-markup' );
	}

	/**
	 * The red lines after the table's: a duplicate of ours, then errors.
	 *
	 * @param array<string, int> $counts Rows per status.
	 * @param int                $m      Checked pages.
	 * @return array{line: string, colour: string, text: string, link: ?string, action: ?string}|null
	 */
	private static function problem_line( array $counts, int $m ): ?array {
		$n = $counts['error'] ?? 0;
		if ( $n < 1 ) {
			return null;
		}
		$duplicate = self::duplicate_ours();
		if ( null !== $duplicate ) {
			$text = sprintf(
				/* translators: 1: kind, such as "Article", 2: number of pages. */
				_n( 'This plugin and another source both print %1$s on %2$d page.', 'This plugin and another source both print %1$s on %2$d pages.', $duplicate['n'], 'performant-schema-markup' ),
				Rules::KINDS[ $duplicate['kind'] ]['name'],
				$duplicate['n']
			);
			return self::line( 'duplicate_ours', 'red', $text, null, 'stop_adding_ours' );
		}
		/* translators: 1: pages with errors, 2: checked pages. */
		$text = sprintf( _n( '%1$d of %2$d checked pages has errors.', '%1$d of %2$d checked pages have errors.', $n, 'performant-schema-markup' ), $n, $m );
		return self::line( 'errors', 'red', $text, self::link( 'error' ) );
	}

	/**
	 * The first kind, in kinds order, that a row with status error holds a duplicate of ours for, and its rows.
	 *
	 * @return array{kind: string, n: int}|null
	 */
	public static function duplicate_ours(): ?array {
		global $wpdb;
		$table   = Lifecycle::table();
		$details = $wpdb->get_col( "SELECT detail FROM {$table} WHERE status = 'error' AND detail LIKE '%stop_adding_ours%'" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Our table, at most 500 rows (the cap).
		$rows    = array_fill_keys( array_keys( Rules::KINDS ), 0 );
		foreach ( (array) $details as $detail ) {
			$decoded = json_decode( (string) $detail, true );
			$kinds   = array();
			foreach ( (array) ( $decoded['findings'] ?? array() ) as $finding ) {
				if ( is_array( $finding ) && 'duplicate' === ( $finding['code'] ?? '' ) && 'stop_adding_ours' === ( $finding['action'] ?? '' ) ) {
					$kinds[ (string) ( $finding['kind'] ?? '' ) ] = true;
				}
			}
			foreach ( array_keys( array_intersect_key( $kinds, $rows ) ) as $kind ) {
				++$rows[ $kind ];
			}
		}
		foreach ( $rows as $kind => $n ) {
			if ( $n > 0 ) {
				return array(
					'kind' => (string) $kind,
					'n'    => $n,
				);
			}
		}
		return null;
	}

	/**
	 * The amber lines about switching: not switched on, a kind switched off, the site stale.
	 *
	 * @param array<string, mixed> $state The run state.
	 * @return array{line: string, colour: string, text: string, link: ?string, action: ?string}|null
	 */
	private static function notice_line( array $state ): ?array {
		$ran = ! empty( $state['last_run'] );
		if ( $ran && ! empty( $state['plan'] ) && empty( $state['keep_off'] ) && ! self::enabled() ) {
			return self::line( 'not_switched_on', 'amber', __( 'Nothing is being added to your pages yet. Review the plan below, then switch on.', 'performant-schema-markup' ), null, 'keep_off' );
		}
		$off = array_values( array_intersect( (array) ( $state['switched_off'] ?? array() ), array_keys( Rules::KINDS ) ) );
		if ( array() !== $off ) {
			/* translators: %s: kind, such as "Article". */
			$text = sprintf( __( '%s is now printed by your theme or another plugin, so this plugin stopped adding it.', 'performant-schema-markup' ), Rules::KINDS[ $off[0] ]['name'] );
			return self::line( 'switched_off', 'amber', $text, null, 'ok' );
		}
		if ( $ran && ! empty( $state['stale_reason'] ) ) {
			/* translators: %s: the date of the last check. */
			$text = sprintf( __( 'Your plugins, theme or settings changed since the last check on %s. Check again. If you use a page cache, clear it so visitors get the new markup.', 'performant-schema-markup' ), self::date( (int) $state['last_run'] ) );
			return self::line( 'stale', 'amber', $text );
		}
		return null;
	}

	/**
	 * The amber lines about rows: failed, then warnings.
	 *
	 * @param array<string, int> $counts Rows per status.
	 * @param int                $m      Checked pages.
	 * @return array{line: string, colour: string, text: string, link: ?string, action: ?string}|null
	 */
	private static function count_line( array $counts, int $m ): ?array {
		$failed = $counts['failed'] ?? 0;
		if ( $failed > 0 ) {
			/* translators: %d: number of pages. */
			$text = sprintf( _n( '%d page could not be checked.', '%d pages could not be checked.', $failed, 'performant-schema-markup' ), $failed );
			return self::line( 'failed', 'amber', $text, self::link( 'failed' ) );
		}
		$warnings = $counts['warning'] ?? 0;
		if ( $warnings > 0 ) {
			/* translators: 1: pages with warnings, 2: checked pages. */
			$text = sprintf( _n( '%1$d of %2$d checked pages has warnings.', '%1$d of %2$d checked pages have warnings.', $warnings, 'performant-schema-markup' ), $warnings, $m );
			return self::line( 'warnings', 'amber', $text, self::link( 'warning' ) );
		}
		return null;
	}

	/**
	 * The cap, then the all-clear, then the empty state.
	 *
	 * @param array<string, mixed> $state The run state.
	 * @param int                  $m     Checked pages.
	 * @return array{line: string, colour: string, text: string, link: ?string, action: ?string}
	 */
	private static function run_line( array $state, int $m ): array {
		$total   = (int) ( $state['total'] ?? 0 );
		$checked = (int) ( $state['checked'] ?? 0 );
		if ( $total > $checked ) {
			/* translators: 1: pages checked, 2: eligible pages. */
			$text = sprintf( __( '%1$d of %2$d pages were checked. To check more, raise the limit with the perfschema_max_urls filter.', 'performant-schema-markup' ), $checked, $total );
			return self::line( 'cap', 'amber', $text );
		}
		if ( ! empty( $state['last_run'] ) ) {
			/* translators: 1: checked pages, 2: the date of the last check. */
			$text  = sprintf( _n( 'No problems found on %1$d checked page. Last check %2$s.', 'No problems found on %1$d checked pages. Last check %2$s.', $m, 'performant-schema-markup' ), $m, self::date( (int) $state['last_run'] ) );
			$text .= ' ' . __( 'Google decides whether to show a rich result. Meeting its requirements makes a page eligible; it is not a guarantee.', 'performant-schema-markup' );
			return self::line( 'ok', 'green', $text );
		}
		return self::line( 'empty', 'grey', __( 'See what structured data your site already has. Nothing is added to your pages until you say so.', 'performant-schema-markup' ) );
	}

	/**
	 * Whether the owner has switched the plugin on (an autoloaded option).
	 */
	private static function enabled(): bool {
		$settings = get_option( self::SETTINGS, array() );
		return is_array( $settings ) && ! empty( $settings['enabled'] );
	}

	/**
	 * A date in the site's format.
	 *
	 * @param int $time Unix time.
	 */
	private static function date( int $time ): string {
		return (string) wp_date( (string) get_option( 'date_format' ), $time );
	}

	/**
	 * The Pages tab filtered to a status.
	 *
	 * @param string $status A Pages status.
	 */
	private static function link( string $status ): string {
		return admin_url( self::SCREEN . '&status=' . $status );
	}

	/**
	 * One header line.
	 *
	 * @param string      $line   Slug.
	 * @param string      $colour red, amber, green or grey.
	 * @param string      $text   Plain text.
	 * @param string|null $link   A screen address.
	 * @param string|null $action The button's action.
	 * @return array{line: string, colour: string, text: string, link: ?string, action: ?string}
	 */
	private static function line( string $line, string $colour, string $text, ?string $link = null, ?string $action = null ): array {
		return array(
			'line'   => $line,
			'colour' => $colour,
			'text'   => $text,
			'link'   => $link,
			'action' => $action,
		);
	}
}
