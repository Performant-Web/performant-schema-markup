<?php
/**
 * Tests for the plan, the Settings tab and the organisation form (SPEC §8 F4, F6, F7).
 *
 * @package Performant\SchemaMarkup
 */

namespace Performant\SchemaMarkup\Tests;

use Performant\SchemaMarkup\Admin\Screen;
use Performant\SchemaMarkup\Check\Rules;
use Performant\SchemaMarkup\Lifecycle;
use Performant\SchemaMarkup\Pages;
use Performant\SchemaMarkup\Settings;
use WP_UnitTestCase;

/**
 * Covers Admin\Screen's tabs and views.
 */
class SettingsScreenTest extends WP_UnitTestCase {

	public function set_up(): void {
		global $wpdb;
		parent::set_up();
		remove_filter( 'query', array( $this, '_create_temporary_tables' ) );
		remove_filter( 'query', array( $this, '_drop_temporary_tables' ) );
		$wpdb->query( 'DROP TABLE IF EXISTS `' . Lifecycle::table() . '`' ); // phpcs:ignore WordPress.DB
		delete_option( 'perfschema_db_version' );
		delete_option( Settings::OPTION );
		Lifecycle::ensure();
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$_GET = array();
	}

	public function tear_down(): void {
		$_GET = array();
		parent::tear_down();
	}

	/**
	 * Store a finished run with a plan.
	 *
	 * @param array<string,array<string,mixed>> $plan Plan entries by kind.
	 */
	private function seed_plan( array $plan = array() ): void {
		$plan = array_replace(
			array(
				'organization' => array(
					'plan'   => 'print',
					'reason' => 'none',
				),
				'article'      => array(
					'plan'   => 'print',
					'reason' => 'none',
				),
				'product'      => array(
					'plan'   => 'na',
					'reason' => 'no_woocommerce',
				),
				'social'       => array(
					'plan'   => 'complete',
					'reason' => 'none',
				),
				'breadcrumb'   => array(
					'plan'      => 'na',
					'reason'    => 'trail_none',
					'post_type' => 'post',
				),
			),
			$plan
		);
		update_option(
			'perfschema_state',
			array(
				'last_run' => time(),
				'plan'     => $plan,
			),
			false
		);
	}

	/**
	 * Merge values into the stored settings.
	 *
	 * @param array<string,mixed> $values Settings values.
	 */
	private function settings( array $values ): void {
		update_option( Settings::OPTION, array_replace( Settings::get(), $values ) );
	}

	/**
	 * The screen's HTML for a tab.
	 *
	 * @param string $tab The tab.
	 */
	private function render( string $tab = 'pages' ): string {
		$_GET['tab'] = $tab;
		ob_start();
		Screen::render();
		return (string) ob_get_clean();
	}

	public function test_pages_tab_shows_the_plan_and_switch_on_before_switch_on(): void {
		$this->seed_plan();
		$html = $this->render();
		$this->assertStringContainsString( 'data-perfschema-plan>', $html );
		$this->assertSame( 5, substr_count( $html, 'data-perfschema-plan-kind=' ) );
		$this->assertStringContainsString( esc_html( "Not on your site yet. We'll add it." ), $html );
		$this->assertStringContainsString( 'Needs WooCommerce.', $html );
		$this->assertStringContainsString( '>Switch on<', $html );
	}

	public function test_pages_tab_has_no_plan_once_switched_on(): void {
		$this->seed_plan();
		$this->settings( array( 'enabled' => 1 ) );
		$html = $this->render();
		$this->assertStringNotContainsString( 'data-perfschema-plan', $html );
		$this->assertStringNotContainsString( '>Switch on<', $html );
	}

	public function test_without_a_plan_the_pages_tab_says_check_again_and_has_no_button(): void {
		update_option( 'perfschema_state', array(), false );
		$html = $this->render();
		$this->assertStringContainsString( 'Check again to see the plan.', $html );
		$this->assertStringNotContainsString( 'data-perfschema-route="/enable"', $html );
	}

	public function test_unknown_tab_shows_pages(): void {
		$this->seed_plan();
		$html = $this->render( 'nonsense' );
		$this->assertStringContainsString( 'data-perfschema-plan>', $html );
		$this->assertStringNotContainsString( 'data-perfschema-organization', $html );
	}

	public function test_the_settings_tab_lists_four_kinds_in_order_and_social_follows_its_plan(): void {
		$this->seed_plan();
		$html = $this->render( 'settings' );
		preg_match_all( '/data-perfschema-settings-kind="(\w+)"/', $html, $found );
		$this->assertSame( array( 'organization', 'article', 'product', 'social', 'breadcrumb' ), $found[1] );
		$this->assertStringContainsString( 'Social cards', $html );
		$this->assertDoesNotMatchRegularExpression( '/data-perfschema-kind="social"[^>]*disabled/', $html );

		$this->seed_plan(
			array(
				'social' => array(
					'plan'   => 'leave',
					'reason' => 'other',
				),
			)
		);
		$this->assertMatchesRegularExpression( '/data-perfschema-kind="social"[^>]*disabled/', $this->render( 'settings' ) );
	}

	public function test_the_plan_view_lists_social_cards_after_product(): void {
		$this->seed_plan();
		$html = $this->render();
		$this->assertLessThan( strpos( $html, 'Social cards:' ), strpos( $html, 'Product:' ) );
	}

	public function test_a_kind_left_to_another_source_has_a_disabled_switch(): void {
		$this->seed_plan(
			array(
				'article' => array(
					'plan'   => 'leave',
					'reason' => 'other',
				),
			)
		);
		$html = $this->render( 'settings' );
		$this->assertMatchesRegularExpression( '/data-perfschema-kind="article"[^>]*disabled/', $html );
		$this->assertDoesNotMatchRegularExpression( '/data-perfschema-kind="organization"[^>]*disabled/', $html );
		$this->assertMatchesRegularExpression( '/data-perfschema-kind="product"[^>]*disabled/', $html );
		$this->assertStringContainsString( 'Switch that off and check again to use ours.', $html );
	}

	public function test_a_pending_post_type_says_check_again_and_product_and_attachment_have_no_select(): void {
		register_post_type(
			'product',
			array(
				'public' => true,
				'label'  => 'Products',
			)
		);
		$this->seed_plan();
		Settings::set_article_type( 'page', 'Article' );
		$html = $this->render( 'settings' );
		unregister_post_type( 'product' );
		$this->assertStringContainsString( 'Check again to add Article to Pages.', $html );
		$this->assertStringContainsString( 'data-perfschema-article-type="post"', $html );
		$this->assertStringNotContainsString( 'data-perfschema-article-type="product"', $html );
		$this->assertStringNotContainsString( 'data-perfschema-article-type="attachment"', $html );
	}

	public function test_a_hand_entry_renders_add_it_again(): void {
		$this->seed_plan();
		Settings::set_left_out( 'organization', 'telephone', 'hand' );
		$html = $this->render( 'settings' );
		$this->assertStringContainsString( '>Add it again<', $html );
		$body = array(
			'add_it_again' => array(
				'kind'     => 'organization',
				'property' => 'telephone',
			),
		);
		$this->assertStringContainsString( esc_attr( (string) wp_json_encode( $body ) ), $html );
	}

	public function test_a_not_shown_ours_finding_renders_leave_it_out(): void {
		$this->seed_plan();
		Pages::save(
			array(
				'url'      => home_url( '/' ),
				'status'   => 'error',
				'severity' => Rules::SEVERITY['error'],
				'modified' => gmdate( 'Y-m-d H:i:s' ),
				'checked'  => gmdate( 'Y-m-d H:i:s' ),
				'detail'   => array(
					'findings' => array(
						array(
							'code'     => 'not_shown_ours',
							'level'    => 'error',
							'kind'     => 'organization',
							'property' => 'email',
							'message'  => 'Not shown.',
							'action'   => 'leave_it_out',
						),
					),
				),
			)
		);
		$html = $this->render();
		$this->assertStringContainsString( '>Leave it out<', $html );
	}

	public function test_the_country_list_holds_249_countries_and_an_empty_option(): void {
		$this->seed_plan();
		$html = $this->render( 'settings' );
		$this->assertSame( 1, preg_match( '#<select id="perfschema-org-country".*?</select>#s', $html, $select ) );
		$this->assertSame( 250, substr_count( $select[0], '<option' ) );
		$this->assertStringContainsString( '<option value=""></option>', $select[0] );
		$this->assertStringContainsString( 'value="CA"', $select[0] );
		$this->assertCount( 249, Screen::countries() );
	}

	public function test_switch_everything_off_shows_while_switched_on(): void {
		$this->seed_plan();
		$this->settings( array( 'enabled' => 1 ) );
		$html = $this->render( 'settings' );
		$this->assertStringContainsString( 'data-perfschema-route="/disable"', $html );
		$this->assertStringNotContainsString( 'data-perfschema-route="/enable"', $html );
	}

	public function test_both_tabs_have_the_keep_data_box_off_by_default(): void {
		$this->seed_plan();
		delete_option( 'perfschema_keep_data' );
		foreach ( array( 'pages', 'settings' ) as $tab ) {
			$this->assertMatchesRegularExpression( '/<input type="checkbox" data-perfschema-keep-data>/', $this->render( $tab ) );
		}
	}

	public function test_rendering_makes_no_request_and_at_most_10_queries(): void {
		global $wpdb;
		$this->seed_plan();
		$requests = array();
		$record   = static function ( $pre, $args, $url ) use ( &$requests ) {
			$requests[] = $url;
			return $pre;
		};
		add_filter( 'pre_http_request', $record, 10, 3 );
		foreach ( array( 'pages', 'settings' ) as $tab ) {
			$this->render( $tab );
			$before = $wpdb->num_queries;
			$this->render( $tab );
			$this->assertLessThanOrEqual( 10, $wpdb->num_queries - $before, $tab );
		}
		remove_filter( 'pre_http_request', $record, 10 );
		$this->assertSame( array(), $requests );
	}

	public function test_media_is_enqueued_on_this_screen_only(): void {
		Screen::enqueue( 'index.php' );
		$this->assertFalse( did_action( 'wp_enqueue_media' ) > 0 );
		Screen::enqueue( Screen::HOOK );
		$this->assertTrue( did_action( 'wp_enqueue_media' ) > 0 );
	}

	public function test_the_settings_tab_shows_the_archives_checkbox_checked_when_on(): void {
		$label = 'Also check category, tag and other archive pages';
		$this->assertMatchesRegularExpression( '/data-perfschema-check-archives>\s*' . $label . '/', $this->render( 'settings' ) );
		Settings::set_check_archives( true );
		$this->assertMatchesRegularExpression( '/data-perfschema-check-archives checked=.checked.>\s*' . $label . '/', $this->render( 'settings' ) );
	}

	public function test_settings_tab_shows_business_fields_and_one_empty_hours_row(): void {
		Settings::save_organization(
			array(
				'business_type'  => 'Store',
				'street_address' => '1 High St',
				'opening_hours'  => array(
					array(
						'days'   => array( 'Monday' ),
						'opens'  => '09:00',
						'closes' => '17:00',
					),
				),
			)
		);
		$html = $this->render( 'settings' );
		$this->assertStringContainsString( 'Business type', $html );
		$this->assertStringContainsString( 'Price range', $html );
		$this->assertMatchesRegularExpression( '/<option value="Store" selected/', $html );
		$this->assertSame( 2, substr_count( $html, 'data-perfschema-hours-row' ) );
		$this->assertStringContainsString( 'value="09:00"', $html );
	}
}
