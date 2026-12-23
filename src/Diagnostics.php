<?php
/**
 * The diagnostics text: Copy diagnostics and Site Health → Info (SPEC §8 F7, CORE C8).
 *
 * @package Performant\SchemaMarkup
 */

namespace Performant\SchemaMarkup;

use Performant\SchemaMarkup\Check\Rules;
use Performant\SchemaMarkup\Jobs\CheckJob;

/**
 * Reads stored state only: no HTTP request, no query on the table. English and untranslated, as support reads it.
 * Never holds organisation values, page addresses or titles.
 */
final class Diagnostics {

	private const NOT_CHECKED = 'not checked yet';
	private const LOG_LINES   = 20;

	/**
	 * The text, one `Label: value` per line; a list value follows its label, one indented line each.
	 */
	public static function text(): string {
		$out = array();
		foreach ( self::fields() as $label => $value ) {
			if ( is_array( $value ) ) {
				$out[] = $label . ':';
				foreach ( $value as $line ) {
					$out[] = '  ' . $line;
				}
			} else {
				$out[] = $label . ': ' . $value;
			}
		}
		return implode( "\n", $out );
	}

	/**
	 * The same fields as Site Health → Info entries.
	 *
	 * @param array<string, mixed> $info The debug information.
	 * @return array<string, mixed>
	 */
	public static function site_health( array $info ): array {
		$fields = array();
		foreach ( self::fields() as $label => $value ) {
			$fields[ sanitize_key( $label ) ] = array(
				'label'   => $label,
				'value'   => is_array( $value ) ? implode( "\n", $value ) : $value,
				'private' => false,
			);
		}
		$info['performant-schema-markup'] = array(
			'label'  => 'Performant Schema Markup',
			'fields' => $fields,
		);
		return $info;
	}

	/**
	 * Label => string, or label => list of strings, in the order of F7.
	 *
	 * @return array<string, string|string[]>
	 */
	private static function fields(): array {
		$state    = get_option( 'perfschema_state', array() );
		$state    = is_array( $state ) ? $state : array();
		$settings = Settings::get();
		$ran      = ! empty( $state['last_run'] );
		return array_merge(
			self::site_fields(),
			self::switch_fields( $settings ),
			self::plan_fields( $state ),
			self::result_fields( $state, $ran ),
			array( 'Event log (newest first)' => EventLog::lines( self::LOG_LINES ) )
		);
	}

	/**
	 * Versions, theme, plugins and the job runner.
	 *
	 * @return array<string, string|string[]>
	 */
	private static function site_fields(): array {
		global $wpdb;
		$home    = wp_parse_url( home_url() );
		$server  = isset( $_SERVER['SERVER_SOFTWARE'] ) ? sanitize_text_field( wp_unslash( $_SERVER['SERVER_SOFTWARE'] ) ) : 'unknown';
		$theme   = wp_get_theme();
		$plugins = array();
		foreach ( (array) get_option( 'active_plugins', array() ) as $file ) {
			$data      = function_exists( 'get_plugin_data' ) && file_exists( WP_PLUGIN_DIR . '/' . $file ) ? get_plugin_data( WP_PLUGIN_DIR . '/' . $file, false, false ) : array();
			$plugins[] = trim( (string) ( $data['Name'] ?? $file ) . ' ' . (string) ( $data['Version'] ?? '' ) );
		}
		$job = Jobs::status( 'check' );
		return array(
			'Plugin version'    => defined( 'PERFSCHEMA_VERSION' ) ? PERFSCHEMA_VERSION : 'unknown',
			'WordPress'         => get_bloginfo( 'version' ),
			'PHP'               => PHP_VERSION,
			'Database'          => $wpdb->db_server_info(),
			'Web server'        => $server,
			'Multisite'         => self::yn( is_multisite() ),
			'Home URL'          => ( $home['scheme'] ?? '' ) . '://' . ( $home['host'] ?? '' ),
			'Theme'             => $theme->get( 'Name' ) . ' ' . $theme->get( 'Version' ),
			'Active plugins'    => $plugins,
			'Job runner'        => function_exists( 'as_enqueue_async_action' ) ? 'Action Scheduler' : 'WP-Cron',
			'DISABLE_WP_CRON'   => self::yn( defined( 'DISABLE_WP_CRON' ) && DISABLE_WP_CRON ),
			'Check running'     => self::yn( (bool) $job['running'] ),
			'Last job progress' => $job['last_progress'] > 0 ? gmdate( 'Y-m-d H:i:s', (int) $job['last_progress'] ) . ' UTC' : 'none',
		);
	}

	/**
	 * Switches, marks, article types and the left-out lists.
	 *
	 * @param array<string, mixed> $settings Settings::get().
	 * @return array<string, string|string[]>
	 */
	private static function switch_fields( array $settings ): array {
		$types = array();
		foreach ( (array) $settings['article_types'] as $post_type => $code ) {
			$type    = Settings::article_type( (string) $post_type );
			$types[] = $post_type . ' = ' . ( $type ?? 'none' ) . ( Settings::is_pending( (string) $post_type ) ? ' (pending)' : '' );
		}
		$fields = array( 'Switched on' => self::yn( ! empty( $settings['enabled'] ) ) );
		foreach ( Settings::KINDS as $kind ) {
			$fields[ "Kind $kind" ] = self::yn( ! empty( $settings['kinds'][ $kind ] ) ) . ', ready ' . self::yn( ! empty( $settings['ready'][ $kind ] ) );
		}
		$fields['Article types'] = $types;
		foreach ( Settings::KINDS as $kind ) {
			$list = array();
			foreach ( Settings::left_out( $kind ) as $property => $mark ) {
				$list[] = $property . ' (' . $mark . ')';
			}
			$fields[ "Left out: $kind" ] = array() === $list ? 'none' : implode( ', ', $list );
		}
		return $fields;
	}

	/**
	 * The plan per kind and the organisation fields that are filled.
	 *
	 * @param array<string, mixed> $state perfschema_state.
	 * @return array<string, string|string[]>
	 */
	private static function plan_fields( array $state ): array {
		$fields = array();
		foreach ( Settings::KINDS as $kind ) {
			$plan = $state['plan'][ $kind ] ?? null;
			if ( ! is_array( $plan ) ) {
				$fields[ "Plan: $kind" ] = 'not computed';
				continue;
			}
			$sources                 = array_map( 'strval', (array) ( $plan['sources'] ?? array() ) );
			$fields[ "Plan: $kind" ] = (string) ( $plan['plan'] ?? '' ) . ', ' . (string) ( $plan['reason'] ?? '' ) . ', sources: ' . ( array() === $sources ? 'none' : implode( ', ', $sources ) );
		}
		$filled = array();
		foreach ( Settings::organization() as $key => $value ) {
			if ( ! empty( $value ) ) {
				$filled[] = (string) $key;
			}
		}
		$fields['Organisation fields filled'] = array() === $filled ? 'none' : implode( ', ', $filled );
		return $fields;
	}

	/**
	 * Counts, the rules' date, the last check, the cap, the marker, the stale flag and the header line.
	 *
	 * @param array<string, mixed> $state perfschema_state.
	 * @param bool                 $ran   Whether a check has finished.
	 * @return array<string, string|string[]>
	 */
	private static function result_fields( array $state, bool $ran ): array {
		$header = Status::header();
		$counts = 'table_error' === $header['line'] ? 'table missing' : self::pairs( $ran ? (array) ( $state['counts'] ?? array() ) : null );
		$codes  = self::pairs( $ran ? (array) ( $state['codes'] ?? array() ) : null );
		return array(
			'Pages per status'                        => $counts,
			'Finding codes (last finished check run)' => $codes,
			'Rules date'                              => Rules::DATE,
			'Last check (UTC)'                        => $ran ? gmdate( 'Y-m-d H:i:s', (int) $state['last_run'] ) : self::NOT_CHECKED,
			'Cap (perfschema_max_urls)'               => (string) max( 1, (int) apply_filters( 'perfschema_max_urls', 500 ) ), // phpcs:ignore WordPress.NamingConventions.ValidHookName -- Our own prefix.
			'Total eligible pages'                    => $ran ? (string) (int) ( $state['total'] ?? 0 ) : self::NOT_CHECKED,
			'Last check saw the marker'               => $ran ? self::yn( ! empty( $state['marker_seen'] ) ) : self::NOT_CHECKED,
			'Site marked stale'                       => empty( $state['stale_reason'] ) ? 'no' : 'yes, ' . $state['stale_reason'],
			'Status header'                           => $header['colour'] . ': ' . $header['text'],
		);
	}

	/**
	 * `a=1, b=2`, or "not checked yet" for null.
	 *
	 * @param array<int|string, mixed>|null $counts Counts.
	 */
	private static function pairs( ?array $counts ): string {
		if ( null === $counts ) {
			return self::NOT_CHECKED;
		}
		$out = array();
		foreach ( $counts as $key => $n ) {
			$out[] = $key . '=' . (int) $n;
		}
		return array() === $out ? 'none' : implode( ', ', $out );
	}

	/**
	 * Yes or no.
	 *
	 * @param bool $value A flag.
	 */
	private static function yn( bool $value ): string {
		return $value ? 'yes' : 'no';
	}
}
