<?php
/**
 * Tests for Tools → Schema Markup (SPEC §8 F7, §12 ScreenTest).
 *
 * @package Performant\SchemaMarkup
 */

namespace Performant\SchemaMarkup\Tests;

use Performant\SchemaMarkup\Admin\Screen;
use Performant\SchemaMarkup\Check\Rules;
use Performant\SchemaMarkup\Lifecycle;
use Performant\SchemaMarkup\Pages;
use Performant\SchemaMarkup\Status;
use WP_UnitTestCase;

/**
 * Covers Admin\Screen.
 */
class ScreenTest extends WP_UnitTestCase {

	public function set_up(): void {
		global $wpdb;
		parent::set_up();
		remove_filter( 'query', array( $this, '_create_temporary_tables' ) );
		remove_filter( 'query', array( $this, '_drop_temporary_tables' ) );
		$wpdb->query( 'DROP TABLE IF EXISTS `' . Lifecycle::table() . '`' ); // phpcs:ignore WordPress.DB
		delete_option( 'perfschema_db_version' );
		delete_option( 'perfschema_state' );
		Lifecycle::ensure();
		update_option( 'perfschema_state', array( 'last_run' => time() ), false );
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$_GET = array();
	}

	public function tear_down(): void {
		$_GET = array();
		parent::tear_down();
	}

	/**
	 * Save one row.
	 *
	 * @param string              $status Status slug.
	 * @param int                 $i      Row number, for the URL and modified date.
	 * @param array<string,mixed> $detail The detail.
	 */
	private function row( string $status, int $i, array $detail = array() ): void {
		Pages::save(
			array(
				'url'      => home_url( '/row-' . $i . '/' ),
				'status'   => $status,
				'severity' => Rules::SEVERITY[ $status ],
				'modified' => gmdate( 'Y-m-d H:i:s', 1700000000 + $i ),
				'checked'  => gmdate( 'Y-m-d H:i:s', 1700000000 ),
				'detail'   => $detail,
			)
		);
	}

	/**
	 * The screen's HTML.
	 */
	private function render(): string {
		ob_start();
		Screen::render();
		return (string) ob_get_clean();
	}

	public function test_500_rows_render_20_worst_first_within_10_queries(): void {
		global $wpdb;
		for ( $i = 1; $i <= 500; $i++ ) {
			$this->row( 0 === $i % 50 ? 'error' : 'ok', $i );
		}
		$this->render();
		$before = $wpdb->num_queries;
		$html   = $this->render();
		$this->assertLessThanOrEqual( 10, $wpdb->num_queries - $before );
		$this->assertSame( 20, substr_count( $html, '<tr data-perfschema-row' ) );
		$this->assertSame( 10, substr_count( $html, 'data-status="error"' ) );
		$this->assertLessThan( strpos( $html, 'data-status="ok"' ), strpos( $html, 'data-status="error"' ) );
	}

	public function test_the_table_scrolls_inside_its_own_box_on_a_narrow_screen(): void {
		$this->row( 'ok', 1 );
		$html = $this->render();
		$this->assertMatchesRegularExpression( '/<div[^>]*overflow-x:\s*auto[^>]*>\s*<table class="widefat striped" data-perfschema-pages>/', $html );
	}

	public function test_status_filter_and_empty_filter(): void {
		$this->row( 'error', 1 );
		$this->row( 'ok', 2 );
		$_GET['status'] = 'error';
		$html           = $this->render();
		$this->assertSame( 1, substr_count( $html, '<tr data-perfschema-row' ) );
		$this->assertStringNotContainsString( 'data-status="ok"', $html );

		$_GET['status'] = 'warning';
		$this->assertStringContainsString( 'No pages with this status.', $this->render() );

		$_GET['status'] = 'nonsense';
		$this->assertSame( 2, substr_count( $this->render(), '<tr data-perfschema-row' ) );
	}

	public function test_redirect_rich_results_link_and_escaping(): void {
		$this->row(
			'failed',
			1,
			array(
				'failed' => array(
					'code'     => 301,
					'error'    => '',
					'location' => 'https://example.org/new/',
				),
			)
		);
		$this->row(
			'error',
			2,
			array(
				'items'    => array(
					array(
						'types'      => array( '<script>alert(1)</script>' ),
						'source'     => 'yoast',
						'kind'       => 'article',
						'properties' => array( 'headline' ),
					),
				),
				'findings' => array(
					array(
						'message'    => 'Bad value "<script>alert(2)</script>".',
						'fix'        => 'Fix it.',
						'value'      => '<script>alert(2)</script>',
						'learn_more' => 'https://developers.google.com/search/docs/appearance/structured-data/article',
					),
				),
			)
		);
		$html = $this->render();
		$this->assertStringContainsString( 'Redirects to https://example.org/new/', $html );
		$this->assertStringNotContainsString( '<script>alert', $html );
		$this->assertStringContainsString( '&lt;script&gt;alert(2)', $html );
		$this->assertStringContainsString( 'Article (Yoast SEO)', $html );
		preg_match_all( '/<a href="([^"]*)"[^>]*data-perfschema-rich/', $html, $links );
		$this->assertCount( 2, $links[1] );
		foreach ( $links[1] as $link ) {
			$this->assertSame( 'https://search.google.com/test/rich-results', $link );
		}
	}

	public function test_render_makes_no_http_request(): void {
		$this->row( 'ok', 1 );
		$requests = array();
		add_filter(
			'pre_http_request',
			static function ( $pre, $args, $url ) use ( &$requests ) {
				$requests[] = $url;
				return $pre;
			},
			10,
			3
		);
		$this->render();
		$this->assertSame( array(), $requests );
	}

	public function test_subscriber_has_no_menu(): void {
		global $submenu;
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'subscriber' ) ) );
		$this->assertFalse( current_user_can( Screen::capability() ) );
		$submenu = array(); // phpcs:ignore WordPress.WP.GlobalVariablesOverride
		Screen::menu();
		$this->assertEmpty( $submenu['tools.php'] ?? array() );

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		Screen::menu();
		$this->assertSame( Screen::SLUG, $submenu['tools.php'][0][2] ?? '' );
	}

	public function test_script_only_on_our_screen(): void {
		foreach ( array( 'index.php', 'edit.php', 'tools.php' ) as $hook ) {
			Screen::enqueue( $hook );
			$this->assertFalse( wp_script_is( 'perfschema-screen', 'enqueued' ), $hook );
			$this->assertFalse( wp_script_is( 'perfschema-organization', 'enqueued' ), $hook );
		}
		Screen::enqueue( Screen::HOOK );
		$this->assertTrue( wp_script_is( 'perfschema-screen', 'enqueued' ) );
		$this->assertTrue( wp_script_is( 'perfschema-organization', 'enqueued' ) );
	}

	/**
	 * The foot box is outside the tab switch, so both tabs must hold the diagnostics within the budget (F7).
	 *
	 * @return array<string, array{string}>
	 */
	public static function tabs(): array {
		return array(
			'Pages tab'    => array( 'pages' ),
			'Settings tab' => array( 'settings' ),
		);
	}

	/**
	 * The foot box holds the diagnostics within 10 queries on each tab.
	 *
	 * @dataProvider tabs
	 * @param string $tab The tab slug from the address.
	 */
	public function test_the_foot_box_holds_the_diagnostics_within_10_queries( string $tab ): void {
		global $wpdb;
		for ( $i = 1; $i <= 500; $i++ ) {
			$this->row( 'ok', $i );
		}
		$_GET['tab'] = $tab;
		try {
			$this->assertSame( $tab, Screen::tab() );
			$this->render();
			$before = $wpdb->num_queries;
			$html   = $this->render();
			$this->assertLessThanOrEqual( 10, $wpdb->num_queries - $before );
		} finally {
			unset( $_GET['tab'] );
		}
		$this->assertStringContainsString( '<textarea readonly rows="12"', $html );
		$this->assertStringContainsString( 'aria-label="Diagnostics"', $html );
		$this->assertStringContainsString( esc_textarea( Status::diagnostics() ), $html );
		$this->assertStringContainsString( 'data-perfschema-copy-diagnostics hidden', $html );
	}

	public function test_archives_filter_option_empty_text_and_term_title(): void {
		$this->row( 'ok', 1 );
		$this->assertStringNotContainsString( 'value="term"', $this->render() );

		\Performant\SchemaMarkup\Settings::set_check_archives( true );
		$this->assertStringContainsString( 'value="term"', $this->render() );

		$_GET['post_type'] = 'term';
		$html              = $this->render();
		$this->assertStringContainsString( 'No archive pages to check.', $html );
		$this->assertSame( 0, substr_count( $html, '<tr data-perfschema-row' ) );

		$term = self::factory()->category->create_and_get( array( 'name' => 'Notes' ) );
		Pages::save(
			array(
				'url'         => get_term_link( $term ),
				'object_type' => 'term',
				'object_id'   => $term->term_id,
				'status'      => 'ok',
			)
		);
		$html = $this->render();
		$this->assertSame( 1, substr_count( $html, '<tr data-perfschema-row' ) );
		$this->assertSame( 'Notes', Screen::title( (array) Pages::get( get_term_link( $term ) ) ) );
	}
}
