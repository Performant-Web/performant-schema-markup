<?php
/**
 * WP-CLI: check, list, show, plan, enable and disable (SPEC F7).
 *
 * @package Performant\SchemaMarkup
 */

namespace Performant\SchemaMarkup;

use Performant\SchemaMarkup\Check\Runner;
use Performant\SchemaMarkup\Jobs\CheckJob;
use WP_Error;

/**
 * Thin commands over pure static methods; PHPUnit calls the methods, as WP-CLI is not loaded there.
 * A person at the shell counts as the owner (F7): no capability check.
 */
final class Cli {

	private const COLUMNS  = array( 'url', 'status', 'errors', 'warnings', 'kinds', 'checked' );
	private const FINDINGS = array( 'level', 'code', 'item', 'property', 'message', 'fix' );

	/**
	 * Add the commands. Called only under WP-CLI.
	 */
	public static function register(): void {
		if ( ! defined( 'WP_CLI' ) || ! WP_CLI ) {
			return;
		}
		\WP_CLI::add_command( 'performant-schema check', array( self::class, 'command_check' ) );
		\WP_CLI::add_command( 'performant-schema list', array( self::class, 'command_list' ) );
		\WP_CLI::add_command( 'performant-schema show', array( self::class, 'command_show' ) );
		\WP_CLI::add_command( 'performant-schema plan', array( self::class, 'command_plan' ) );
		\WP_CLI::add_command( 'performant-schema enable', array( self::class, 'command_enable' ) );
		\WP_CLI::add_command( 'performant-schema disable', array( self::class, 'command_disable' ) );
	}

	/**
	 * Check every page, or one page with --url=<address>.
	 *
	 * ## EXAMPLES
	 *
	 *     wp performant-schema check
	 *     wp performant-schema check --url=https://example.test/shop/about/
	 *
	 * @param string[]             $args  Positional arguments (none).
	 * @param array<string,string> $assoc Options (none of ours; --url is WP-CLI's).
	 */
	public static function command_check( array $args, array $assoc ): void { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.Found -- WP-CLI's signature.
		unset( $args, $assoc );
		$result = self::check_rows( self::single_address() );
		if ( is_wp_error( $result ) ) {
			self::fail( $result );
		}
		if ( isset( $result['counts'] ) ) {
			$table = array();
			foreach ( $result['counts'] as $status => $pages ) {
				$table[] = array(
					'status' => $status,
					'pages'  => $pages,
				);
			}
			\WP_CLI\Utils\format_items( 'table', $table, array( 'status', 'pages' ) );
			/* translators: %d: number of pages */
			\WP_CLI::success( sprintf( _n( 'Checked %d page.', 'Checked %d pages.', $result['checked'], 'performant-schema-markup' ), $result['checked'] ) );
			return;
		}
		\WP_CLI::log( 'Status: ' . $result['status'] );
		self::print_findings( $result['findings'], 'table' );
	}

	/**
	 * List the checked pages.
	 *
	 * ## OPTIONS
	 *
	 * [--status=<slug>]
	 * : failed, error, warning, unknown, none or ok.
	 *
	 * [--post_type=<type>]
	 * : A registered post type.
	 *
	 * [--format=<format>]
	 * : table, json or csv. Default table.
	 *
	 * @param string[]             $args  Positional arguments (none).
	 * @param array<string,string> $assoc Options.
	 */
	public static function command_list( array $args, array $assoc ): void { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.Found -- WP-CLI's signature.
		unset( $args );
		$rows = self::list_rows( $assoc );
		if ( is_wp_error( $rows ) ) {
			self::fail( $rows );
		}
		\WP_CLI\Utils\format_items( $assoc['format'] ?? 'table', $rows, self::COLUMNS );
	}

	/**
	 * Show one page's items, findings and notes.
	 *
	 * ## OPTIONS
	 *
	 * <address>
	 * : The page's address.
	 *
	 * [--format=<format>]
	 * : table or json. Default table.
	 *
	 * @param string[]             $args  The address.
	 * @param array<string,string> $assoc Options.
	 */
	public static function command_show( array $args, array $assoc ): void {
		$format = (string) ( $assoc['format'] ?? 'table' );
		$page   = self::show_rows( (string) ( $args[0] ?? '' ) );
		if ( ! in_array( $format, array( 'table', 'json' ), true ) ) {
			$page = self::unknown( 'format', $format, array( 'table', 'json' ) );
		}
		if ( is_wp_error( $page ) ) {
			self::fail( $page );
		}
		if ( 'json' === $format ) {
			\WP_CLI::print_value( $page, array( 'format' => 'json' ) );
			return;
		}
		\WP_CLI::log( $page['url'] . ' (' . $page['status'] . ')' );
		$items = array();
		foreach ( $page['items'] as $item ) {
			$items[] = array(
				'type'       => implode( ', ', (array) ( $item['types'] ?? array() ) ),
				'source'     => (string) ( $item['source'] ?? '' ),
				'properties' => implode( ', ', (array) ( $item['properties'] ?? array() ) ),
			);
		}
		\WP_CLI\Utils\format_items( 'table', $items, array( 'type', 'source', 'properties' ) );
		self::print_findings( $page['findings'], 'table' );
		\WP_CLI\Utils\format_items( 'table', array_map( static fn( $n ) => array( 'note' => (string) $n ), $page['notes'] ), array( 'note' ) );
	}

	/**
	 * Print the plan: what each kind will do and what is left out.
	 *
	 * @param string[]             $args  Positional arguments (none).
	 * @param array<string,string> $assoc Options (none).
	 */
	public static function command_plan( array $args, array $assoc ): void { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.Found -- WP-CLI's signature.
		unset( $args, $assoc );
		$plan = self::plan_rows();
		if ( is_wp_error( $plan ) ) {
			self::fail( $plan );
		}
		\WP_CLI::log( $plan['switched'] );
		if ( array() !== $plan['rows'] ) {
			\WP_CLI\Utils\format_items( 'table', $plan['rows'], array( 'kind', 'on', 'ready', 'plan', 'line' ) );
		}
		foreach ( $plan['lines'] as $line ) {
			\WP_CLI::log( $line );
		}
	}

	/**
	 * Switch on, as the plan says.
	 *
	 * @param string[]             $args  Positional arguments (none).
	 * @param array<string,string> $assoc Options (none).
	 */
	public static function command_enable( array $args, array $assoc ): void { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.Found -- WP-CLI's signature.
		unset( $args, $assoc );
		$result = self::enable_result();
		if ( is_wp_error( $result ) ) {
			self::fail( $result );
		}
		\WP_CLI::success( $result );
	}

	/**
	 * Switch everything off.
	 *
	 * @param string[]             $args  Positional arguments (none).
	 * @param array<string,string> $assoc Options (none).
	 */
	public static function command_disable( array $args, array $assoc ): void { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.Found -- WP-CLI's signature.
		unset( $args, $assoc );
		$result = self::disable_result();
		if ( is_wp_error( $result ) ) {
			self::fail( $result );
		}
		\WP_CLI::success( $result );
	}

	/**
	 * A full run to its end, or one page's check.
	 *
	 * @param string|null $url A page's address, or null for the whole site.
	 * @return array<string,mixed>|WP_Error Counts and pages checked, or the page's status and findings.
	 */
	public static function check_rows( ?string $url ) {
		if ( null === $url ) {
			if ( ! self::has_table() ) {
				return self::error( 'perfschema_no_table', __( 'The plugin’s table is missing. Deactivate and activate the plugin.', 'performant-schema-markup' ), 1 );
			}
			$started = CheckJob::start();
			if ( is_wp_error( $started ) ) {
				return self::error( $started->get_error_code(), $started->get_error_message(), 1 );
			}
			$counts = CheckJob::run_to_end();
			return array(
				'counts'  => $counts,
				'checked' => array_sum( $counts ),
			);
		}
		if ( ! self::has_table() ) {
			return self::error( 'perfschema_no_table', __( 'The plugin’s table is missing. Deactivate and activate the plugin.', 'performant-schema-markup' ), 1 );
		}
		$row = Runner::single( $url );
		if ( is_wp_error( $row ) ) {
			return self::error( $row->get_error_code(), $row->get_error_message(), 'perfschema_busy' === $row->get_error_code() ? 1 : 2 );
		}
		$detail = is_array( $row['detail'] ?? null ) ? $row['detail'] : array();
		return array(
			'status'   => (string) $row['status'],
			'findings' => (array) ( $detail['findings'] ?? array() ),
		);
	}

	/**
	 * Every row that matches, worst first, as the six columns.
	 *
	 * @param array<string,string> $assoc status, post_type, format.
	 * @return array<int,array<string,mixed>>|WP_Error
	 */
	public static function list_rows( array $assoc ) {
		$status = (string) ( $assoc['status'] ?? '' );
		$type   = (string) ( $assoc['post_type'] ?? '' );
		$format = (string) ( $assoc['format'] ?? 'table' );
		if ( '' !== $status && ! in_array( $status, Pages::STATUSES, true ) ) {
			return self::unknown( 'status', $status, Pages::STATUSES );
		}
		if ( '' !== $type && ! post_type_exists( $type ) ) {
			return self::unknown( 'post_type', $type, array_values( get_post_types() ) );
		}
		if ( ! in_array( $format, array( 'table', 'json', 'csv' ), true ) ) {
			return self::unknown( 'format', $format, array( 'table', 'json', 'csv' ) );
		}
		self::has_table();
		$out   = array();
		$page  = 1;
		$count = 0;
		do {
			$result = Pages::list(
				array(
					'status'    => $status,
					'post_type' => $type,
					'page'      => $page,
				)
			);
			foreach ( $result['rows'] as $row ) {
				$out[] = array(
					'url'      => $row['url'],
					'status'   => $row['status'],
					'errors'   => $row['errors'],
					'warnings' => $row['warnings'],
					'kinds'    => $row['kinds'],
					'checked'  => (string) $row['checked'],
				);
			}
			++$page;
			$count = count( $out );
		} while ( array() !== $result['rows'] && $count < $result['count'] );
		return $out;
	}

	/**
	 * One page's stored items, findings and notes.
	 *
	 * @param string $address The page's address.
	 * @return array<string,mixed>|WP_Error
	 */
	public static function show_rows( string $address ) {
		self::has_table();
		$entry = Pages::resolve( $address );
		if ( null === $entry ) {
			return self::error( 'perfschema_not_a_page', __( "That address isn't a published page of this site.", 'performant-schema-markup' ), 2 );
		}
		$row = Pages::get( (string) $entry['url'] );
		if ( null === $row ) {
			/* translators: %s: the address */
			return self::error( 'perfschema_not_checked', sprintf( __( 'This page has not been checked yet. Run wp performant-schema check --url=%s.', 'performant-schema-markup' ), $address ), 2 );
		}
		$detail = $row['detail'];
		return array(
			'url'      => $row['url'],
			'status'   => $row['status'],
			'items'    => (array) ( $detail['items'] ?? array() ),
			'findings' => (array) ( $detail['findings'] ?? array() ),
			'notes'    => (array) ( $detail['notes'] ?? array() ),
		);
	}

	/**
	 * The plan: the Switched on line, a row per kind, then the left-out and pending lines.
	 *
	 * @return array{switched:string,rows:array<int,array<string,string>>,lines:string[]}|WP_Error
	 */
	public static function plan_rows() {
		if ( ! self::has_table() ) {
			return self::no_table();
		}
		$settings = Settings::get();
		$switched = ! empty( $settings['enabled'] ) ? __( 'Switched on: yes', 'performant-schema-markup' ) : __( 'Switched on: no', 'performant-schema-markup' );
		$stored   = Plan::stored();
		if ( array() === $stored ) {
			return array(
				'switched' => $switched,
				'rows'     => array(),
				'lines'    => array( __( 'Check again to see the plan.', 'performant-schema-markup' ) ),
			);
		}
		$yes_no = static fn( $flag ): string => empty( $flag ) ? 'no' : 'yes';
		$rows   = array();
		$lines  = array();
		foreach ( array( 'organization', 'article', 'product' ) as $kind ) {
			$rows[] = array(
				'kind'  => $kind,
				'on'    => $yes_no( $settings['kinds'][ $kind ] ?? 0 ),
				'ready' => $yes_no( $settings['ready'][ $kind ] ?? 0 ),
				'plan'  => (string) ( $stored[ $kind ]['plan'] ?? '' ),
				'line'  => Plan::line( $kind ),
			);
		}
		foreach ( array( 'organization', 'article', 'product' ) as $kind ) {
			$parts = Plan::left_out_parts( $kind );
			if ( array() !== $parts ) {
				$lines[] = 'Left out (' . $kind . '):';
				foreach ( $parts as $part ) {
					$lines[] = '  ' . $part;
				}
			}
		}
		foreach ( array_keys( (array) $settings['article_types'] ) as $post_type ) {
			if ( Settings::is_pending( (string) $post_type ) ) {
				/* translators: 1: article type, 2: post type */
				$lines[] = sprintf( __( 'Check again to add %1$s to %2$s.', 'performant-schema-markup' ), (string) Settings::article_type( (string) $post_type ), $post_type );
			}
		}
		return array(
			'switched' => $switched,
			'rows'     => $rows,
			'lines'    => $lines,
		);
	}

	/**
	 * Switch on; the success message, or the refusal with exit code 1.
	 *
	 * @return string|WP_Error
	 */
	public static function enable_result() {
		if ( ! self::has_table() ) {
			return self::no_table();
		}
		$done = Plan::switch_on();
		if ( is_wp_error( $done ) ) {
			return self::error( $done->get_error_code(), $done->get_error_message(), 1 );
		}
		$settings = Settings::get();
		$added    = array();
		foreach ( array( 'organization', 'article', 'product' ) as $kind ) {
			if ( ! empty( $settings['kinds'][ $kind ] ) && ! empty( $settings['ready'][ $kind ] ) ) {
				$added[] = $kind;
			}
		}
		/* translators: %s: the kinds, comma-separated, or "nothing yet" */
		return sprintf( __( 'Switched on. Adding: %s.', 'performant-schema-markup' ), array() === $added ? __( 'nothing yet', 'performant-schema-markup' ) : implode( ', ', $added ) );
	}

	/**
	 * Switch everything off; the kind switches stay.
	 *
	 * @return string|WP_Error
	 */
	public static function disable_result() {
		if ( ! self::has_table() ) {
			return self::no_table();
		}
		Plan::switch_off();
		return __( 'Switched everything off. Nothing is added to your pages.', 'performant-schema-markup' );
	}

	/**
	 * Whether the table exists, creating it first when this site has never had it (a site that existed before network activation, SPEC §11).
	 */
	private static function has_table(): bool {
		if ( false === get_option( 'perfschema_db_version' ) ) {
			Lifecycle::ensure();
		}
		return Lifecycle::table_exists();
	}

	/**
	 * The missing-table refusal, as `check` gives it.
	 */
	private static function no_table(): WP_Error {
		return self::error( 'perfschema_no_table', __( 'The plugin’s table is missing. Deactivate and activate the plugin.', 'performant-schema-markup' ), 1 );
	}

	/**
	 * The exit code an error asks for: 2 for a wrong argument, 1 otherwise.
	 *
	 * @param WP_Error $error The error.
	 */
	public static function exit_code( WP_Error $error ): int {
		$data = $error->get_error_data();
		return is_array( $data ) && isset( $data['exit_code'] ) ? (int) $data['exit_code'] : 1;
	}

	/**
	 * WP-CLI's --url, when it names a page rather than the site's home.
	 */
	private static function single_address(): ?string {
		$url = (string) \WP_CLI::get_config( 'url' );
		if ( '' === $url ) {
			return null;
		}
		$norm = static fn( string $u ): string => trailingslashit( (string) preg_replace( '#^https?://#i', '', $u ) );
		return strtolower( $norm( $url ) ) === strtolower( $norm( home_url() ) ) ? null : $url;
	}

	/**
	 * Print findings as a table, or "No findings.".
	 *
	 * @param array<int,array<string,mixed>> $findings The findings.
	 * @param string                         $format   A WP-CLI format.
	 */
	private static function print_findings( array $findings, string $format ): void {
		if ( array() === $findings ) {
			\WP_CLI::log( 'No findings.' );
			return;
		}
		$rows = array_map( array( self::class, 'finding_row' ), $findings );
		\WP_CLI\Utils\format_items( $format, $rows, self::FINDINGS );
	}

	/**
	 * One table row for a finding. A rule that names several properties stores them as a list; the
	 * cell joins them, since a bare (string) cast of an array warns and prints "Array".
	 *
	 * @param array<string,mixed> $finding The finding.
	 * @return array<string,string> The cells, keyed by column.
	 */
	public static function finding_row( array $finding ): array {
		$row = array();
		foreach ( self::FINDINGS as $column ) {
			$value          = $finding[ $column ] ?? '';
			$row[ $column ] = is_array( $value ) ? implode( ', ', $value ) : (string) $value;
		}
		return $row;
	}

	/**
	 * Print the error to STDERR and stop with its code.
	 *
	 * @param WP_Error $error The error.
	 * @return never
	 */
	private static function fail( WP_Error $error ) {
		\WP_CLI::error( $error->get_error_message(), false );
		\WP_CLI::halt( self::exit_code( $error ) );
	}

	/**
	 * An error with its exit code.
	 *
	 * @param string|int $code    Error code.
	 * @param string     $message Message.
	 * @param int        $code_out Exit code.
	 */
	private static function error( $code, string $message, int $code_out ): WP_Error {
		return new WP_Error( $code, $message, array( 'exit_code' => $code_out ) );
	}

	/**
	 * The error for a value an option does not accept.
	 *
	 * @param string   $option  The option's name.
	 * @param string   $value   What was given.
	 * @param string[] $allowed What is accepted.
	 */
	private static function unknown( string $option, string $value, array $allowed ): WP_Error {
		/* translators: 1: option name, 2: the value, 3: the accepted values */
		return self::error( 'perfschema_bad_' . $option, sprintf( __( 'Unknown %1$s "%2$s". Use one of: %3$s', 'performant-schema-markup' ), $option, $value, implode( ', ', $allowed ) ), 2 );
	}
}
