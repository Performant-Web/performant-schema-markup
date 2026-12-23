<?php
/**
 * Tests for Switch on, Switch everything off and the settings routes (SPEC F4, F6).
 *
 * @package Performant\SchemaMarkup
 */

namespace Performant\SchemaMarkup\Tests;

use Performant\SchemaMarkup\Jobs;
use Performant\SchemaMarkup\Lifecycle;
use Performant\SchemaMarkup\Pages;
use Performant\SchemaMarkup\Rest;
use Performant\SchemaMarkup\Settings;
use WP_REST_Request;
use WP_UnitTestCase;

/**
 * Covers Plan::switch_on() and the four routes.
 */
class SwitchOnTest extends WP_UnitTestCase {

	public function set_up(): void {
		global $wpdb, $wp_rest_server;
		parent::set_up();
		remove_filter( 'query', array( $this, '_create_temporary_tables' ) );
		remove_filter( 'query', array( $this, '_drop_temporary_tables' ) );
		$wpdb->query( 'DROP TABLE IF EXISTS `' . Lifecycle::table() . '`' ); // phpcs:ignore WordPress.DB
		delete_option( 'perfschema_db_version' );
		delete_option( 'perfschema_state' );
		delete_option( Settings::OPTION );
		delete_option( Settings::ORG_OPTION );
		Lifecycle::ensure();
		Jobs::cancel( 'check' );
		$wp_rest_server = new \WP_REST_Server(); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals -- WordPress global.
		do_action( 'rest_api_init' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals -- Core hook.
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
	}

	public function tear_down(): void {
		global $wp_rest_server;
		$wp_rest_server = null; // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals -- WordPress global.
		parent::tear_down();
	}

	/**
	 * Dispatch a POST.
	 *
	 * @param string               $route  Route.
	 * @param array<string, mixed> $params Parameters.
	 */
	private function post( string $route, array $params = array() ): \WP_REST_Response {
		$request = new WP_REST_Request( 'POST', '/' . Rest::NAMESPACE . $route );
		$request->set_body_params( $params );
		return rest_do_request( $request );
	}

	/**
	 * Store a finished run's plan and ready marks.
	 *
	 * @param array<string, string> $plans Kind => plan.
	 * @param string[]              $ready Ready kinds.
	 */
	private function finished( array $plans, array $ready ): void {
		$plan = array();
		foreach ( $plans as $kind => $value ) {
			$plan[ $kind ] = array(
				'plan'   => $value,
				'reason' => 'none',
			);
		}
		update_option( 'perfschema_state', array( 'plan' => $plan ), false );
		foreach ( $ready as $kind ) {
			Settings::set_ready( $kind, true );
		}
	}

	public function test_switch_on_before_any_run_is_no_check(): void {
		$response = $this->post( '/enable' );
		$this->assertSame( 409, $response->get_status() );
		$this->assertSame( 'perfschema_no_check', $response->get_data()['code'] );
		$this->assertSame( 0, Settings::get()['enabled'] );
	}

	public function test_the_first_switch_on_follows_the_plan(): void {
		$this->finished(
			array(
				'article'      => 'leave',
				'organization' => 'print',
				'product'      => 'na',
			),
			array( 'organization' )
		);
		Settings::set_kind( 'article', true );
		$this->assertSame( 200, $this->post( '/enable' )->get_status() );
		$settings = Settings::get();
		$this->assertSame( 1, $settings['enabled'] );
		$this->assertSame( 1, $settings['kinds']['organization'] );
		$this->assertSame( 0, $settings['kinds']['article'] );
	}

	public function test_a_failed_plan_cannot_be_turned_on(): void {
		$this->finished( array( 'article' => 'failed' ), array( 'article' ) );
		Settings::set_kind( 'article', true );
		$this->assertSame( 200, $this->post( '/settings', array( 'kinds' => array( 'article' => false ) ) )->get_status() );
		$response = $this->post( '/settings', array( 'kinds' => array( 'article' => true ) ) );
		$this->assertSame( 409, $response->get_status() );
		$this->assertSame( 'perfschema_plan_leave', $response->get_data()['code'] );
		$this->assertSame( 0, Settings::get()['kinds']['article'] );
	}

	public function test_an_outside_stale_reason_refuses_and_settings_do_not_lift_it(): void {
		$this->finished( array( 'article' => 'print' ), array( 'article' ) );
		\Performant\SchemaMarkup\Pages::on_plugin_change( 'other/other.php' );
		$response = $this->post( '/enable' );
		$this->assertSame( 'perfschema_stale', $response->get_data()['code'] );
		$this->assertSame( 0, Settings::get()['enabled'] );

		$this->assertSame( 200, $this->post( '/settings', array( 'article_types' => array( 'page' => 'Article' ) ) )->get_status() );
		$this->assertSame( 'plugins', Pages::site_stale()['reason'] );
		$this->assertSame( 'perfschema_stale', $this->post( '/enable' )->get_data()['code'] );
	}

	public function test_a_later_switch_on_leaves_the_kind_switches_alone(): void {
		$this->finished( array( 'article' => 'print' ), array( 'article' ) );
		$this->post( '/enable' );
		$this->post( '/settings', array( 'kinds' => array( 'article' => false ) ) );
		$this->post( '/disable' );
		$this->post( '/settings', array( 'article_types' => array( 'page' => 'Article' ) ) );

		$this->assertSame( 200, $this->post( '/enable' )->get_status() );
		$settings = Settings::get();
		$this->assertSame( 1, $settings['enabled'] );
		$this->assertSame( 0, $settings['kinds']['article'] );
		$this->assertTrue( Settings::is_pending( 'page' ) );
	}

	public function test_stop_adding_ours_keep_off_and_ok(): void {
		$this->finished( array( 'article' => 'print' ), array( 'article' ) );
		Settings::set_kind( 'article', true );
		$this->post( '/settings', array( 'stop_adding_ours' => 'article' ) );
		$this->assertSame( 0, Settings::get()['kinds']['article'] );

		Pages::clear_site_stale();
		$flags = array(
			'keep_off' => true,
			'ok'       => true,
		);
		$this->assertSame( 200, $this->post( '/settings', $flags )->get_status() );
		$state = get_option( 'perfschema_state' );
		$this->assertSame( 1, $state['keep_off'] );
		$this->assertSame( array(), $state['switched_off'] );
		$this->assertNull( Pages::site_stale() );
	}

	public function test_an_invalid_organization_email_stores_nothing(): void {
		$input    = array(
			'name'  => 'Acme',
			'email' => 'nope',
		);
		$response = $this->post( '/organization', $input );
		$this->assertSame( 400, $response->get_status() );
		$this->assertSame( 'email', $response->get_data()['data']['field'] );
		$this->assertFalse( get_option( Settings::ORG_OPTION ) );
	}

	public function test_saving_while_a_check_runs_is_not_rechecked(): void {
		Jobs::register(
			'check',
			array(
				'callback'   => '__return_true',
				'time_limit' => 20,
			)
		);
		Jobs::start( 'check' );
		$input    = array(
			'name'      => 'Acme',
			'telephone' => '+1 555 0100',
		);
		$response = $this->post( '/organization', $input );
		$this->assertSame( 200, $response->get_status() );
		$this->assertFalse( $response->get_data()['rechecked'] );
		$this->assertSame( 'Acme', Settings::organization()['name'] );
		$this->assertSame( 'held', Settings::left_out( 'organization' )['telephone'] );
		Jobs::cancel( 'check' );
	}
}
