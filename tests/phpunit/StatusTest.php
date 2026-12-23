<?php
/**
 * Tests for the status header (SPEC §8 F7, §12 StatusTest).
 *
 * @package Performant\SchemaMarkup
 */

namespace Performant\SchemaMarkup\Tests;

use Performant\SchemaMarkup\Lifecycle;
use Performant\SchemaMarkup\Pages;
use Performant\SchemaMarkup\Status;
use WP_UnitTestCase;

/**
 * Covers Status.
 */
class StatusTest extends WP_UnitTestCase {

	private const LAST_RUN = 1765000000;

	public function set_up(): void {
		global $wpdb;
		parent::set_up();
		remove_filter( 'query', array( $this, '_create_temporary_tables' ) );
		remove_filter( 'query', array( $this, '_drop_temporary_tables' ) );
		$wpdb->query( 'DROP TABLE IF EXISTS `' . Lifecycle::table() . '`' ); // phpcs:ignore WordPress.DB
		delete_option( 'perfschema_db_version' );
		delete_option( 'perfschema_state' );
		delete_option( 'perfschema_settings' );
		Lifecycle::ensure();
	}

	/**
	 * The text of the date the header shows for LAST_RUN.
	 */
	private static function date(): string {
		return wp_date( get_option( 'date_format' ), self::LAST_RUN );
	}

	/**
	 * Seed one line's condition: state keys, settings and rows.
	 *
	 * @param string $line The line slug.
	 */
	private function seed( string $line ): void {
		$state = (array) get_option( 'perfschema_state', array() );
		switch ( $line ) {
			case 'table_error':
				$state['table_error'] = 'Table is full';
				break;
			case 'duplicate_ours':
				$this->rows( 'error', 2, 'product', true );
				$this->rows( 'error', 1, 'article', true );
				break;
			case 'errors':
				$this->rows( 'error', 2 );
				break;
			case 'not_switched_on':
				$state['last_run'] = self::LAST_RUN;
				$state['plan']     = array( 'article' => 'print' );
				update_option( 'perfschema_settings', array( 'enabled' => 0 ) );
				break;
			case 'switched_off':
				$state['switched_off'] = array( 'article' );
				break;
			case 'stale':
				$state['last_run']     = self::LAST_RUN;
				$state['stale_reason'] = 'theme';
				$state['stale_since']  = self::LAST_RUN + 10;
				break;
			case 'failed':
				$this->rows( 'failed', 3 );
				break;
			case 'warnings':
				$this->rows( 'warning', 2 );
				break;
			case 'cap':
				$state['total']   = 12;
				$state['checked'] = 5;
				break;
			case 'ok':
				$state['last_run'] = self::LAST_RUN;
				break;
		}
		update_option( 'perfschema_state', $state, false );
	}

	/**
	 * Insert rows with a status; with $ours, each holds a duplicate of ours for $kind.
	 *
	 * @param string $status Row status.
	 * @param int    $n      How many.
	 * @param string $kind   Kind of the duplicate.
	 * @param bool   $ours   Whether one of the items is ours.
	 */
	private function rows( string $status, int $n, string $kind = 'article', bool $ours = false ): void {
		static $i = 0;
		for ( $k = 0; $k < $n; $k++ ) {
			$finding = array(
				'code'  => 'duplicate',
				'level' => 'error',
				'kind'  => $kind,
			);
			if ( $ours ) {
				$finding['action'] = 'stop_adding_ours';
			}
			Pages::save(
				array(
					'url'    => home_url( '/status-' . ( ++$i ) . '/' ),
					'status' => $status,
					'detail' => array( 'findings' => 'error' === $status ? array( $finding ) : array() ),
				)
			);
		}
	}

	/**
	 * One case per line, in the table's order: slug, colour, exact text.
	 *
	 * @return array<string, array{string, string, string}>
	 */
	public function lines(): array {
		return array(
			'table_error'     => array( 'table_error', 'red', "The plugin's table could not be created: Table is full" ),
			'duplicate_ours'  => array( 'duplicate_ours', 'red', 'This plugin and another source both print Article on 1 page.' ),
			'errors'          => array( 'errors', 'red', '2 of 2 checked pages have errors.' ),
			'not_switched_on' => array( 'not_switched_on', 'amber', 'Nothing is being added to your pages yet. Review the plan below, then switch on.' ),
			'switched_off'    => array( 'switched_off', 'amber', 'Article is now printed by your theme or another plugin, so this plugin stopped adding it.' ),
			'stale'           => array( 'stale', 'amber', 'Your plugins, theme or settings changed since the last check on {date}. Check again. If you use a page cache, clear it so visitors get the new markup.' ),
			'failed'          => array( 'failed', 'amber', '3 pages could not be checked.' ),
			'warnings'        => array( 'warnings', 'amber', '2 of 2 checked pages have warnings.' ),
			'cap'             => array( 'cap', 'amber', '5 of 12 pages were checked. To check more, raise the limit with the perfschema_max_urls filter.' ),
			'ok'              => array( 'ok', 'green', 'No problems found on 0 checked pages. Last check {date}. Google decides whether to show a rich result. Meeting its requirements makes a page eligible; it is not a guarantee.' ),
			'empty'           => array( 'empty', 'grey', 'See what structured data your site already has. Nothing is added to your pages until you say so.' ),
		);
	}

	/**
	 * Each line alone gives its slug, colour and text.
	 *
	 * @dataProvider lines
	 *
	 * @param string $line   Slug.
	 * @param string $colour Colour.
	 * @param string $text   Text, with {date} for the last run's date.
	 */
	public function test_each_line_alone( string $line, string $colour, string $text ): void {
		$this->seed( $line );
		$header = Status::header();
		$this->assertSame( $line, $header['line'] );
		$this->assertSame( $colour, $header['colour'] );
		$this->assertSame( str_replace( '{date}', self::date(), $text ), $header['text'] );
	}

	public function test_duplicate_ours_names_the_first_kind_in_kinds_order_and_its_rows(): void {
		$this->rows( 'error', 1, 'article', true );
		$this->rows( 'error', 2, 'product', true );
		$this->rows( 'error', 1, 'product', false );
		$header = Status::header();
		$this->assertSame( 'This plugin and another source both print Article on 1 page.', $header['text'] );
		$this->assertSame( 'stop_adding_ours', $header['action'] );
	}

	public function test_links_and_actions(): void {
		$this->rows( 'error', 1 );
		$this->assertSame( admin_url( 'tools.php?page=performant-schema-markup&status=error' ), Status::header()['link'] );
		$this->assertNull( Status::header()['action'] );
	}

	public function test_the_higher_of_each_adjacent_pair_wins(): void {
		$slugs = array_keys( $this->lines() );
		$last  = count( $slugs ) - 1;
		for ( $k = 0; $k < $last; $k++ ) {
			$this->set_up_clean();
			$this->seed( $slugs[ $k + 1 ] );
			$this->seed( $slugs[ $k ] );
			$this->assertSame( $slugs[ $k ], Status::header()['line'], $slugs[ $k ] . ' over ' . $slugs[ $k + 1 ] );
		}
	}

	/**
	 * Empty the table and the options between pairs.
	 */
	private function set_up_clean(): void {
		global $wpdb;
		$wpdb->query( 'DELETE FROM `' . Lifecycle::table() . '`' ); // phpcs:ignore WordPress.DB
		delete_option( 'perfschema_state' );
		delete_option( 'perfschema_settings' );
	}

	public function test_keep_off_hides_not_switched_on(): void {
		$this->seed( 'not_switched_on' );
		$state             = get_option( 'perfschema_state' );
		$state['keep_off'] = true;
		update_option( 'perfschema_state', $state, false );
		$this->assertSame( 'ok', Status::header()['line'] );
	}

	public function test_activation_stale_flag_without_a_run_gives_empty(): void {
		Lifecycle::activate( false );
		$this->assertNotEmpty( get_option( 'perfschema_state' )['stale_reason'] ?? '' );
		$header = Status::header();
		$this->assertSame( 'empty', $header['line'] );
		$this->assertSame( 'grey', $header['colour'] );
	}

	public function test_cap_with_only_ok_rows(): void {
		Pages::save(
			array(
				'url'    => home_url( '/' ),
				'status' => 'ok',
			)
		);
		update_option(
			'perfschema_state',
			array(
				'last_run' => self::LAST_RUN,
				'total'    => 12,
				'checked'  => 5,
			),
			false
		);
		$header = Status::header();
		$this->assertSame( 'cap', $header['line'] );
		$this->assertStringStartsWith( '5 of 12 pages were checked.', $header['text'] );
	}

	public function test_header_makes_at_most_three_queries_and_no_request(): void {
		global $wpdb;
		$this->seed( 'duplicate_ours' );
		$this->seed( 'not_switched_on' );
		wp_cache_delete( 'perfschema_state', 'options' );
		$requests = 0;
		add_filter(
			'pre_http_request',
			static function ( $pre ) use ( &$requests ) {
				++$requests;
				return $pre;
			}
		);
		$before = $wpdb->num_queries;
		$this->assertSame( 'duplicate_ours', Status::header()['line'] );
		$this->assertLessThanOrEqual( 3, $wpdb->num_queries - $before );
		$this->assertSame( 0, $requests );
	}

	public function test_progress_line_only_when_stuck(): void {
		$this->assertNull( Status::progress_line( array( 'stuck' => false ) ) );
		$this->assertSame(
			"The check isn't moving. Your site's background tasks may be blocked: see Site Health → Status.",
			Status::progress_line( array( 'stuck' => true ) )
		);
	}

	public function test_no_header_string_promises_ranking(): void {
		foreach ( array_keys( $this->lines() ) as $line ) {
			$this->set_up_clean();
			$this->seed( $line );
			$text = Status::header()['text'];
			$this->assertDoesNotMatchRegularExpression( '/\b(rank higher|boost|instant)\b/i', $text, $line );
		}
		$this->assertDoesNotMatchRegularExpression( '/\b(rank higher|boost|instant)\b/i', (string) Status::progress_line( array( 'stuck' => true ) ) );
	}

	/**
	 * A finished run with the organisation details filled.
	 */
	private function finished_site(): void {
		update_option(
			'perfschema_organization',
			array(
				'name'           => 'Secret Org Name',
				'telephone'      => '+1 555 0100 999',
				'email'          => 'owner-secret@example.org',
				'street_address' => '12 Hidden Street',
				'same_as'        => array( 'https://social.example/secret-profile' ),
				'logo'           => array( 'url' => 'https://cdn.example/secret-logo.png' ),
			),
			false
		);
		$this->rows( 'error', 1 );
		update_option(
			'perfschema_state',
			array(
				'last_run'    => self::LAST_RUN,
				'total'       => 7,
				'checked'     => 7,
				'counts'      => Pages::counts(),
				'codes'       => array( 'duplicate' => 1 ),
				'marker_seen' => true,
				'plan'        => array(
					'article' => array(
						'plan'    => 'complete',
						'reason'  => 'known',
						'sources' => array( 'yoast' ),
					),
				),
			),
			false
		);
	}

	public function test_diagnostics_hold_the_fields_and_no_private_values(): void {
		$this->finished_site();
		$text   = Status::diagnostics();
		$labels = array( 'Plugin version:', 'WordPress:', 'PHP:', 'Database:', 'Web server:', 'Multisite:', 'Home URL:', 'Theme:', 'Active plugins:', 'Job runner:', 'DISABLE_WP_CRON:', 'Switched on:', 'Kind article:', 'Article types:', 'Left out: article:', 'Plan: article: complete, known, sources: yoast', 'Organisation fields filled: name, logo, same_as, telephone, email, street_address', 'Pages per status:', 'Finding codes (last finished check run): duplicate=1', 'Rules date: ' . \Performant\SchemaMarkup\Check\Rules::DATE, 'Last check (UTC): 2025-12-06', 'Cap (perfschema_max_urls): 500', 'Total eligible pages: 7', 'Last check saw the marker: yes', 'Status header:', 'Event log' );
		$last   = -1;
		foreach ( $labels as $label ) {
			$at = strpos( $text, $label );
			$this->assertNotFalse( $at, $label );
			$this->assertGreaterThan( $last, $at, $label );
			$last = $at;
		}
		foreach ( array( 'Secret', '555', 'owner-secret', 'Hidden Street', 'social.example', 'cdn.example', '/status-' ) as $private ) {
			$this->assertStringNotContainsString( $private, $text );
		}
		preg_match_all( '#https?://\S*#', $text, $m );
		$home = wp_parse_url( home_url() );
		$this->assertSame( array( $home['scheme'] . '://' . $home['host'] ), $m[0] );
	}

	public function test_diagnostics_before_any_check(): void {
		$text = Status::diagnostics();
		$this->assertStringContainsString( 'Last check (UTC): not checked yet', $text );
		$this->assertStringContainsString( 'Pages per status: not checked yet', $text );
		$this->assertStringContainsString( 'Plan: article: not computed', $text );
	}

	public function test_site_health_has_the_same_values_and_makes_no_request(): void {
		$this->finished_site();
		$calls = 0;
		add_filter(
			'pre_http_request',
			static function ( $pre ) use ( &$calls ) {
				++$calls;
				return $pre;
			}
		);
		$info = apply_filters( 'debug_information', array() ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals -- WordPress's own hook.
		$text = Status::diagnostics();
		$this->assertSame( 0, $calls );
		$section = $info['performant-schema-markup'];
		$this->assertSame( 'Performant Schema Markup', $section['label'] );
		foreach ( $section['fields'] as $field ) {
			$this->assertFalse( $field['private'] );
			$value = str_replace( "\n", "\n  ", $field['value'] );
			$this->assertTrue( str_contains( $text, $field['label'] ) && str_contains( $text, $value ), $field['label'] );
		}
	}
}
