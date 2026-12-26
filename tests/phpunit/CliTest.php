<?php
/**
 * Tests for the WP-CLI commands' logic (SPEC F7).
 *
 * @package Performant\SchemaMarkup
 */

namespace Performant\SchemaMarkup\Tests;

use Performant\SchemaMarkup\Cli;
use Performant\SchemaMarkup\Jobs;
use Performant\SchemaMarkup\Jobs\CheckJob;
use Performant\SchemaMarkup\Lifecycle;
use Performant\SchemaMarkup\Pages;
use Performant\SchemaMarkup\Settings;
use WP_UnitTestCase;

require_once dirname( __DIR__ ) . '/fixtures/schema/fixture.php';

/**
 * Covers Cli's pure methods.
 */
class CliTest extends WP_UnitTestCase {

	/**
	 * Requested URLs.
	 *
	 * @var string[]
	 */
	private array $requests = array();

	/**
	 * Status code the stubbed site answers.
	 *
	 * @var int
	 */
	private int $code = 200;

	/**
	 * The fixture's IDs.
	 *
	 * @var array<string,mixed>
	 */
	private array $seed = array();

	public function set_up(): void {
		global $wpdb;
		parent::set_up();
		remove_filter( 'query', array( $this, '_create_temporary_tables' ) );
		remove_filter( 'query', array( $this, '_drop_temporary_tables' ) );
		$wpdb->query( 'DROP TABLE IF EXISTS `' . Lifecycle::table() . '`' ); // phpcs:ignore WordPress.DB
		delete_option( 'perfschema_db_version' );
		delete_option( 'perfschema_state' );
		Lifecycle::ensure();
		Jobs::register(
			'check',
			array(
				'callback'   => array( CheckJob::class, 'batch' ),
				'time_limit' => 20,
			)
		);
		Jobs::cancel( 'check' );
		$this->seed     = schemalab_seed();
		$this->requests = array();
		$this->code     = 200;
		$body           = (string) file_get_contents( __DIR__ . '/../fixtures/html/product-no-image.html' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Local fixture.
		add_filter(
			'pre_http_request',
			function ( $pre, $args, $url ) use ( $body ) {
				$this->requests[] = $url;
				return array(
					'headers'  => array(),
					'body'     => $body,
					'response' => array(
						'code'    => $this->code,
						'message' => '',
					),
					'cookies'  => array(),
					'filename' => null,
				);
			},
			10,
			3
		);
	}

	public function tear_down(): void {
		remove_all_filters( 'pre_http_request' );
		Jobs::cancel( 'check' );
		parent::tear_down();
	}

	/**
	 * Store a row for the newest post and two others with other statuses.
	 */
	private function rows(): string {
		$url = get_permalink( end( $this->seed['posts'] ) );
		$now = '2026-01-01 00:00:00';

		$item    = array(
			'types'      => array( 'Product' ),
			'source'     => 'ours',
			'properties' => array( 'name' ),
		);
		$finding = array(
			'level'   => 'error',
			'code'    => 'missing',
			'message' => 'm',
			'fix'     => 'f',
		);
		foreach ( array( array( $url, 'error', 3, 'a' ), array( home_url( '/' ), 'ok', 0, 'b' ), array( get_permalink( $this->seed['posts'][0] ), 'error', 3, 'c' ) ) as $i => $r ) {
			Pages::save(
				array(
					'url'       => $r[0],
					'post_type' => 'post',
					'status'    => $r[1],
					'severity'  => $r[2],
					'errors'    => 'error' === $r[1] ? 1 : 0,
					'modified'  => gmdate( 'Y-m-d H:i:s', strtotime( $now ) + $i * 60 ),
					'checked'   => $now,
					'detail'    => array(
						'items'    => array( $item ),
						'findings' => array( $finding ),
						'notes'    => array( 'a_note' ),
					),
				)
			);
		}
		return (string) $url;
	}

	public function test_list_rows_filters_and_orders_with_six_columns(): void {
		$this->rows();
		$rows = Cli::list_rows(
			array(
				'status' => 'error',
				'format' => 'csv',
			)
		);
		$this->assertCount( 2, $rows );
		$this->assertSame( array( 'url', 'status', 'errors', 'warnings', 'kinds', 'checked' ), array_keys( $rows[0] ) );
		$this->assertSame( get_permalink( $this->seed['posts'][0] ), $rows[0]['url'], 'Same severity: most recently modified first.' );
		$this->assertSame( array(), Cli::list_rows( array( 'status' => 'warning' ) ) );
		$this->assertCount( 0, $this->requests );
	}

	public function test_bad_options_exit_two(): void {
		foreach ( array( array( 'status' => 'bogus' ), array( 'format' => 'xml' ), array( 'post_type' => 'nope' ) ) as $assoc ) {
			$error = Cli::list_rows( $assoc );
			$this->assertWPError( $error );
			$this->assertSame( 2, Cli::exit_code( $error ) );
		}
	}

	public function test_show_rows(): void {
		$url = $this->rows();
		$row = Cli::show_rows( $url );
		$this->assertSame( 'error', $row['status'] );
		$this->assertSame( array( 'a_note' ), $row['notes'] );
		$this->assertCount( 1, $row['findings'] );
		$this->assertCount( 1, $row['items'] );

		$unchecked = Cli::show_rows( (string) get_permalink( $this->seed['pages'][0] ) );
		$this->assertSame( 2, Cli::exit_code( $unchecked ) );
		$this->assertSame( 2, Cli::exit_code( Cli::show_rows( 'https://elsewhere.example/x/' ) ) );
		$this->assertCount( 0, $this->requests );
	}

	public function test_finding_row_joins_an_array_property(): void {
		$finding = array(
			'level'    => 'error',
			'code'     => 'missing',
			'item'     => 'Article',
			'property' => array( 'author.url', 'author.sameAs' ),
			'message'  => 'm',
			'fix'      => 'f',
		);
		$row     = Cli::finding_row( $finding );
		$this->assertSame( 'author.url, author.sameAs', $row['property'] );
		$this->assertSame( 'Article', $row['item'] );
		$this->assertSame( 'name', Cli::finding_row( array( 'property' => 'name' ) )['property'] );
		$this->assertSame( '', Cli::finding_row( array() )['fix'] );
	}

	public function test_check_refuses_when_busy_or_without_table(): void {
		CheckJob::start();
		$this->assertSame( 1, Cli::exit_code( Cli::check_rows( null ) ) );
		Jobs::cancel( 'check' );

		global $wpdb;
		$wpdb->query( 'DROP TABLE IF EXISTS `' . Lifecycle::table() . '`' ); // phpcs:ignore WordPress.DB
		$this->assertSame( 1, Cli::exit_code( Cli::check_rows( null ) ) );
	}

	public function test_single_check_of_a_missing_page_is_failed(): void {
		$this->code = 404;
		$result     = Cli::check_rows( (string) get_permalink( end( $this->seed['posts'] ) ) );
		$this->assertSame( 'failed', $result['status'] );
		$this->assertNotEmpty( $this->requests );
		$host = wp_parse_url( home_url(), PHP_URL_HOST );
		foreach ( $this->requests as $request ) {
			$this->assertSame( $host, wp_parse_url( $request, PHP_URL_HOST ) );
		}
		$this->assertSame( 2, Cli::exit_code( Cli::check_rows( 'https://elsewhere.example/x/' ) ) );
	}

	public function test_full_check_returns_counts(): void {
		add_filter( 'perfschema_max_urls', static fn() => 2 );
		$result = Cli::check_rows( null );
		$this->assertSame( array_sum( $result['counts'] ), $result['checked'] );
		$this->assertGreaterThan( 0, $result['checked'] );
	}

	/**
	 * Store a finished run's plan.
	 *
	 * @param array<string,string> $plans Kind => plan slug.
	 */
	private function store_plan( array $plans ): void {
		$plan = array();
		foreach ( $plans as $kind => $slug ) {
			$plan[ $kind ] = array(
				'plan'   => $slug,
				'reason' => 'none',
			);
		}
		update_option( 'perfschema_state', array( 'plan' => $plan ), false );
		foreach ( $plans as $kind => $slug ) {
			Settings::set_ready( $kind, 'leave' !== $slug );
		}
	}

	public function test_enable_refused_without_a_check(): void {
		$result = Cli::enable_result();
		$this->assertWPError( $result );
		$this->assertSame( 'perfschema_no_check', $result->get_error_code() );
		$this->assertSame( 1, Cli::exit_code( $result ) );
		$this->assertSame( 0, Settings::get()['enabled'] );
	}

	public function test_enable_then_disable(): void {
		$this->store_plan(
			array(
				'organization' => 'print',
				'article'      => 'leave',
				'social'       => 'complete',
			)
		);
		Settings::set_kind( 'social', true );
		$this->assertStringContainsString( 'Adding: organization, social', Cli::enable_result() );
		$settings = Settings::get();
		$this->assertSame( 1, $settings['enabled'] );
		$this->assertSame( 1, $settings['kinds']['organization'] );
		$this->assertSame( 0, $settings['kinds']['article'] );
		Cli::disable_result();
		$settings = Settings::get();
		$this->assertSame( 0, $settings['enabled'] );
		$this->assertSame( 1, $settings['kinds']['organization'] );
		$this->assertSame( 0, $settings['kinds']['article'] );
	}

	public function test_enable_refused_when_stale(): void {
		$this->store_plan( array( 'organization' => 'print' ) );
		Pages::mark_site_stale( 'plugins' );
		$result = Cli::enable_result();
		$this->assertWPError( $result );
		$this->assertSame( 'perfschema_stale', $result->get_error_code() );
		$this->assertSame( 1, Cli::exit_code( $result ) );
	}

	public function test_plan_rows(): void {
		$none = Cli::plan_rows();
		$this->assertSame( array(), $none['rows'] );
		$this->assertSame( array( 'Check again to see the plan.' ), $none['lines'] );

		$this->store_plan(
			array(
				'organization' => 'print',
				'article'      => 'leave',
				'product'      => 'leave',
				'social'       => 'complete',
				'breadcrumb'   => 'na',
			)
		);
		Settings::set_left_out( 'organization', 'email', 'hand' );
		Settings::set_left_out( 'social', 'og:description', 'hand' );
		$plan = Cli::plan_rows();
		$this->assertSame( array( 'organization', 'article', 'product', 'social', 'breadcrumb' ), array_column( $plan['rows'], 'kind' ) );
		$this->assertSame( array( 'kind', 'on', 'ready', 'plan', 'line' ), array_keys( $plan['rows'][3] ) );
		$this->assertSame( array( 'print', 'leave', 'leave', 'complete', 'na' ), array_column( $plan['rows'], 'plan' ) );
		$this->assertSame( \Performant\SchemaMarkup\Plan::line( 'organization' ), $plan['rows'][0]['line'] );
		$this->assertContains( 'Left out (organization):', $plan['lines'] );
		$this->assertContains( 'Left out (social):', $plan['lines'] );
		$this->assertStringContainsString( 'email', implode( "\n", $plan['lines'] ) );
	}

	public function test_missing_table_refuses_all_three(): void {
		global $wpdb;
		$wpdb->query( 'DROP TABLE IF EXISTS `' . Lifecycle::table() . '`' ); // phpcs:ignore WordPress.DB
		foreach ( array( Cli::plan_rows(), Cli::enable_result(), Cli::disable_result() ) as $result ) {
			$this->assertWPError( $result );
			$this->assertSame( 1, Cli::exit_code( $result ) );
		}
	}
}
