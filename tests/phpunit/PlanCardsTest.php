<?php
/**
 * Tests for the plan of the `social` kind (SPEC F8).
 *
 * @package Performant\SchemaMarkup
 */

namespace Performant\SchemaMarkup\Tests;

use Performant\SchemaMarkup\Lifecycle;
use Performant\SchemaMarkup\Pages;
use Performant\SchemaMarkup\Plan;
use Performant\SchemaMarkup\PlanCards;
use Performant\SchemaMarkup\Settings;
use WP_UnitTestCase;

/**
 * Covers PlanCards and the social kind's settings.
 */
class PlanCardsTest extends WP_UnitTestCase {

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
	 * Store a post sample row printing the given tags and return the run's pages.
	 *
	 * @param string[] $theirs Tags another source prints.
	 * @param string   $status Row status.
	 * @param bool     $image  Whether the post has a featured image.
	 * @return array<int, array<string, mixed>>
	 */
	private function pages( array $theirs, string $status = 'ok', bool $image = false ): array {
		$id = self::factory()->post->create( array( 'post_excerpt' => 'Text' ) );
		if ( $image ) {
			set_post_thumbnail( $id, self::factory()->attachment->create_upload_object( DIR_TESTDATA . '/images/canola.jpg' ) );
		}
		$url = (string) get_permalink( $id );
		Pages::save(
			array(
				'url'         => $url,
				'object_type' => 'post',
				'object_id'   => $id,
				'post_type'   => 'post',
				'status'      => $status,
				'checked'     => gmdate( 'Y-m-d H:i:s' ),
				'detail'      => array(
					'items'    => array(),
					'findings' => array(),
					'tags'     => array_map(
						static fn( string $name ): array => array(
							'name' => $name,
							'ours' => false,
						),
						$theirs
					),
				),
			)
		);
		$home = home_url( '/' );
		$tags = array_map(
			static fn( string $name ): array => array(
				'name' => $name,
				'ours' => false,
			),
			$theirs
		);
		Pages::save(
			array(
				'url'         => $home,
				'object_type' => 'home',
				'object_id'   => 0,
				'post_type'   => '',
				'status'      => 'ok',
				'checked'     => gmdate( 'Y-m-d H:i:s' ),
				'detail'      => array(
					'items'    => array(),
					'findings' => array(),
					'tags'     => $tags,
				),
			)
		);
		return array(
			array(
				'url'         => $home,
				'object_type' => 'home',
				'object_id'   => 0,
				'post_type'   => '',
				'sample'      => array(),
			),
			array(
				'url'         => $url,
				'object_type' => 'post',
				'object_id'   => $id,
				'post_type'   => 'post',
				'sample'      => array( 'article' ),
			),
		);
	}

	public function test_defaults_of_a_v01_option(): void {
		update_option( Settings::OPTION, array( 'enabled' => 1 ) );
		$settings = Settings::get();
		$this->assertSame( 0, $settings['kinds']['social'] );
		$this->assertSame( 0, $settings['ready']['social'] );
		$this->assertSame( array(), $settings['cards'] );
	}

	public function test_complete_when_another_source_prints_some(): void {
		$pages = $this->pages( array( 'og:title', 'og:image' ) );
		Plan::on_run_finished( $pages );
		$plan = Plan::stored()['social'];
		$this->assertSame( 'complete', $plan['plan'] );
		$this->assertContains( 'og:description', $plan['adds'] );
		$this->assertNotContains( 'og:title', $plan['adds'] );
		$this->assertNotContains( 'og:image', $plan['adds'] );
		$this->assertStringContainsString( 'We add only what it lacks', $plan['line'] );
		$this->assertSame( 1023 & ~( 1 | 32 ), Settings::get()['cards']['post'] );
		$this->assertSame( 1023 & ~( 1 | 32 ), Settings::get()['cards']['front'] );
		$this->assertSame( 1, Settings::get()['ready']['social'] );
	}

	public function test_complete_lists_exactly_the_tags_ours_adds(): void {
		Plan::on_run_finished( $this->pages( array( 'og:title', 'og:image' ), 'ok', true ) );
		$this->assertSame(
			array( 'og:type', 'og:url', 'og:site_name', 'og:description', 'twitter:card', 'twitter:title', 'twitter:description', 'twitter:image' ),
			Plan::stored()['social']['adds']
		);
	}

	public function test_leave_when_everything_is_printed_by_others(): void {
		$all   = array( 'og:title', 'og:type', 'og:url', 'og:site_name', 'og:description', 'og:image', 'twitter:card', 'twitter:title', 'twitter:description', 'twitter:image' );
		$pages = $this->pages( $all );
		Settings::set_kind( 'social', true );
		Plan::on_run_finished( $pages );
		$this->assertSame( 'leave', Plan::stored()['social']['plan'] );
		$this->assertSame( 0, Settings::get()['kinds']['social'] );
		$this->assertTrue( is_wp_error( Plan::can_turn_on( 'social' ) ) );
	}

	public function test_print_when_nothing_is_printed(): void {
		Plan::on_run_finished( $this->pages( array() ) );
		$this->assertSame( 'print', Plan::stored()['social']['plan'] );
		$this->assertSame( array(), Plan::stored()['social']['adds'] ); // `print` adds everything, so it lists nothing.
		$this->assertTrue( true === Plan::can_turn_on( 'social' ) );
	}

	public function test_failed_sample_keeps_the_kind(): void {
		Settings::set_kind( 'social', true );
		Settings::set_ready( 'social', true );
		Plan::on_run_finished( $this->pages( array(), 'failed' ) );
		$this->assertSame( 'failed', Plan::stored()['social']['plan'] );
		$this->assertSame( 1, Settings::get()['kinds']['social'] );
		$this->assertSame( 1, Settings::get()['ready']['social'] );
		$this->assertArrayNotHasKey( 'post', Settings::get()['cards'] );
	}

	public function test_only_the_six_shown_tags_can_be_left_out(): void {
		$this->assertNull( Plan::invalid( 'social', 'og:title' ) );
		$this->assertInstanceOf( \WP_Error::class, Plan::invalid( 'social', 'headline' ) );
	}

	public function test_group_of(): void {
		$this->assertSame( 'front', PlanCards::group_of( 'home', '' ) );
		$this->assertSame( 'product', PlanCards::group_of( 'post', 'product' ) );
	}
}
