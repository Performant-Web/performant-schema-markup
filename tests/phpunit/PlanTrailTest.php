<?php
/**
 * Tests for the plan of the `breadcrumb` kind (SPEC F9).
 *
 * @package Performant\SchemaMarkup
 */

namespace Performant\SchemaMarkup\Tests;

use Performant\SchemaMarkup\Lifecycle;
use Performant\SchemaMarkup\Pages;
use Performant\SchemaMarkup\Plan;
use Performant\SchemaMarkup\Settings;
use WP_UnitTestCase;

/**
 * Covers PlanTrail, its lines, the left-out list and the switch.
 */
class PlanTrailTest extends WP_UnitTestCase {

	public function set_up(): void {
		global $wpdb;
		parent::set_up();
		remove_filter( 'query', array( $this, '_create_temporary_tables' ) );
		remove_filter( 'query', array( $this, '_drop_temporary_tables' ) );
		$wpdb->query( 'DROP TABLE IF EXISTS `' . Lifecycle::table() . '`' ); // phpcs:ignore WordPress.DB
		delete_option( 'perfschema_db_version' );
		delete_option( 'perfschema_state' );
		delete_option( Settings::OPTION );
		Lifecycle::ensure();
	}

	/**
	 * Store a post sample row and return the run's pages.
	 *
	 * @param array<string, mixed> $detail Extra detail.
	 * @param string               $status Row status.
	 * @return array<int, array<string, mixed>>
	 */
	private function pages( array $detail, string $status = 'ok' ): array {
		$id  = self::factory()->post->create();
		$url = (string) get_permalink( $id );
		Pages::save(
			array(
				'url'         => $url,
				'object_type' => 'post',
				'object_id'   => $id,
				'post_type'   => 'post',
				'status'      => $status,
				'checked'     => gmdate( 'Y-m-d H:i:s' ),
				'detail'      => array_merge(
					array(
						'items'    => array(),
						'findings' => array(),
					),
					$detail
				),
			)
		);
		return array(
			array(
				'url'         => $url,
				'object_type' => 'post',
				'object_id'   => $id,
				'post_type'   => 'post',
				'sample'      => array( 'article', 'breadcrumb' ),
			),
		);
	}

	public function test_no_trail_is_na_and_the_switch_is_refused(): void {
		Plan::on_run_finished( $this->pages( array( 'trail_shown' => 'none' ) ) );
		$plan = Plan::stored()['breadcrumb'];
		$this->assertSame( 'na', $plan['plan'] );
		$this->assertSame( 'No breadcrumb is shown on your post. Show one first.', $plan['line'] );
		$error = Plan::can_turn_on( 'breadcrumb' );
		$this->assertSame( 409, $error->get_error_data()['status'] );
		$this->assertSame( 'perfschema_plan_leave', $error->get_error_code() );
	}

	public function test_a_trail_starting_elsewhere_is_na_with_its_line(): void {
		Plan::on_run_finished( $this->pages( array( 'trail_shown' => 'other' ) ) );
		$this->assertSame( 'The breadcrumb on your post doesn\'t start with "Home" or your site\'s name.', Plan::stored()['breadcrumb']['line'] );
	}

	public function test_a_trail_of_another_source_is_leave(): void {
		$item = array(
			'types'      => array( 'BreadcrumbList' ),
			'source'     => 'other',
			'kind'       => 'breadcrumb',
			'properties' => array(),
		);
		Settings::set_kind( 'breadcrumb', true );
		$detail = array(
			'trail_shown' => 'home',
			'trail_match' => true,
			'items'       => array( $item ),
		);
		Plan::on_run_finished( $this->pages( $detail ) );
		$this->assertSame( 'leave', Plan::stored()['breadcrumb']['plan'] );
		$this->assertSame( 0, Settings::get()['kinds']['breadcrumb'] );
	}

	public function test_a_match_is_print_with_ready_types_and_home_label(): void {
		$detail = array(
			'trail_shown' => 'site',
			'trail_match' => true,
		);
		Plan::on_run_finished( $this->pages( $detail ) );
		$plan = Plan::stored()['breadcrumb'];
		$this->assertSame( 'print', $plan['plan'] );
		$this->assertSame( 'print', $plan['post_types']['post']['plan'] );
		$this->assertSame( array( 'post' ), Settings::get()['trail_types'] );
		$this->assertSame( 'site', Settings::get()['home_label'] );
		$this->assertSame( 1, Settings::get()['ready']['breadcrumb'] );
		$this->assertSame( array(), Plan::left_out_parts( 'breadcrumb' ) );
	}

	public function test_a_home_match_is_print_with_home_label_home(): void {
		$detail = array(
			'trail_shown' => 'home',
			'trail_match' => true,
		);
		Plan::on_run_finished( $this->pages( $detail ) );
		$plan = Plan::stored()['breadcrumb'];
		$this->assertSame( 'print', $plan['plan'] );
		$this->assertSame( 'print', $plan['post_types']['post']['plan'] );
		$this->assertSame( array( 'post' ), Settings::get()['trail_types'] );
		$this->assertSame( 'home', Settings::get()['home_label'] );
		$this->assertSame( 1, Settings::get()['ready']['breadcrumb'] );
		$this->assertSame( array(), Plan::left_out_parts( 'breadcrumb' ) );
	}

	public function test_a_sample_whose_post_is_gone_is_not_ready_and_leaves_nothing_out(): void {
		$pages = $this->pages( array( 'trail_shown' => 'home' ) );
		wp_delete_post( (int) $pages[0]['object_id'], true );
		Plan::on_run_finished( $pages );
		$this->assertSame( array(), Settings::get()['trail_types'] );
		$this->assertSame( 0, Settings::get()['ready']['breadcrumb'] );
		$this->assertSame( array(), Settings::left_out( 'breadcrumb' ) );
		$this->assertSame( array(), Plan::left_out_parts( 'breadcrumb' ) );
	}

	public function test_a_mismatch_leaves_trail_out_and_the_type_is_not_ready(): void {
		$detail = array(
			'trail_shown' => 'home',
			'trail_match' => false,
		);
		Plan::on_run_finished( $this->pages( $detail ) );
		$this->assertSame( array(), Settings::get()['trail_types'] );
		$this->assertSame( 0, Settings::get()['ready']['breadcrumb'] );
		$this->assertSame( array( 'trail' => 'found' ), Settings::left_out( 'breadcrumb' ) );
		$this->assertStringContainsString( 'trail (', (string) Plan::left_out_line( 'breadcrumb' ) );
	}

	public function test_trail_can_not_be_left_out_or_added_again_by_hand(): void {
		$this->assertSame( 400, Plan::invalid( 'breadcrumb', 'trail' )->get_error_data()['status'] );
	}
}
