<?php
/**
 * Tests for the plan (SPEC F4).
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
 * Covers Plan.
 */
class PlanTest extends WP_UnitTestCase {

	/**
	 * Inventory entries of the run under test.
	 *
	 * @var array<int, array<string, mixed>>
	 */
	private array $pages = array();

	public function set_up(): void {
		global $wpdb;
		parent::set_up();
		remove_filter( 'query', array( $this, '_create_temporary_tables' ) );
		remove_filter( 'query', array( $this, '_drop_temporary_tables' ) );
		$wpdb->query( 'DROP TABLE IF EXISTS `' . Lifecycle::table() . '`' ); // phpcs:ignore WordPress.DB
		delete_option( 'perfschema_db_version' );
		delete_option( 'perfschema_state' );
		delete_option( Settings::OPTION );
		delete_option( Settings::ORG_OPTION );
		Lifecycle::ensure();
		$this->pages = array();
		update_option( Settings::ORG_OPTION, array( 'name' => 'Acme' ) );
	}

	/**
	 * Add a sample page with its row.
	 *
	 * @param string $kind   'home' or the kind it samples.
	 * @param array  $items  Items as stored: types, source, properties.
	 * @param string $status Row status.
	 * @param array  $codes  Finding codes.
	 * @return int Post ID, 0 for home.
	 */
	private function page( string $kind, array $items, string $status = 'ok', array $codes = array() ): int {
		$home = 'home' === $kind;
		$id   = $home ? 0 : self::factory()->post->create( array( 'post_title' => 'Hello ' . $kind ) );
		$url  = $home ? home_url( '/' ) : (string) get_permalink( $id );
		$post = $home ? '' : 'post';

		$this->pages[] = array(
			'url'         => $url,
			'object_type' => $home ? 'home' : 'post',
			'object_id'   => $id,
			'post_type'   => $post,
			'sample'      => $home ? array() : array( $kind ),
		);
		Pages::save(
			array(
				'url'         => $url,
				'object_type' => $home ? 'home' : 'post',
				'object_id'   => $id,
				'post_type'   => $post,
				'status'      => $status,
				'detail'      => array(
					'items'    => $items,
					'findings' => array_map( static fn( $c ) => array( 'code' => $c ), $codes ),
				),
			)
		);
		return $id;
	}

	/**
	 * A stored item.
	 *
	 * @param string $type   Type.
	 * @param string $source Source.
	 */
	private function item( string $type, string $source ): array {
		return array(
			'types'      => array( $type ),
			'source'     => $source,
			'properties' => array( 'name' ),
		);
	}

	private function run_plan(): array {
		Plan::on_run_finished( $this->pages );
		return get_option( 'perfschema_state' );
	}

	public function test_nothing_printed_prints_ours(): void {
		$this->page( 'home', array() );
		$this->page( 'article', array() );
		$state = $this->run_plan();
		$this->assertSame( 'print', $state['plan']['organization']['plan'] );
		$this->assertSame( 'none', $state['plan']['organization']['reason'] );
		$this->assertSame( 'print', $state['plan']['article']['plan'] );
		$this->assertSame( 'na', $state['plan']['product']['plan'] );
		$this->assertSame( 1, Settings::get()['ready']['article'] );
		$this->assertSame( 'Not on your site yet. We\'ll add it.', Plan::line( 'article' ) );
	}

	public function test_known_source_completes_and_names_it(): void {
		$this->page( 'home', array( $this->item( 'Organization', 'yoast' ) ) );
		$this->page( 'article', array( $this->item( 'Article', 'yoast' ) ) );
		$state = $this->run_plan();
		$this->assertSame( 'complete', $state['plan']['organization']['plan'] );
		$this->assertSame( array( 'yoast' ), $state['plan']['article']['sources'] );
		$this->assertStringStartsWith( 'Printed by Yoast SEO.', Plan::line( 'article' ) );
	}

	public function test_other_source_leaves_and_switches_off(): void {
		Settings::set_kind( 'article', true );
		Settings::set_ready( 'article', true );
		$this->page( 'article', array( $this->item( 'Article', 'other' ) ) );
		$state = $this->run_plan();
		$this->assertSame( 'leave', $state['plan']['article']['plan'] );
		$this->assertSame( 0, Settings::get()['ready']['article'] );
		$this->assertSame( 0, Settings::get()['kinds']['article'] );
		$this->assertSame( array( 'article' ), $state['switched_off'] );
	}

	public function test_leave_beats_complete(): void {
		$this->page( 'article', array( $this->item( 'Article', 'yoast' ), $this->item( 'Article', 'other' ) ) );
		$this->assertSame( 'leave', $this->run_plan()['plan']['article']['plan'] );
	}

	public function test_ours_stays_on(): void {
		Settings::set_kind( 'organization', true );
		$this->page( 'home', array( $this->item( 'Organization', 'ours' ) ) );
		$this->page( 'article', array( $this->item( 'Article', 'ours' ) ) );
		$state = $this->run_plan();
		$this->assertSame( 'ours', $state['plan']['article']['reason'] );
		$this->assertSame( 'Added by this plugin.', Plan::line( 'article' ) );
		$this->assertSame( 1, Settings::get()['kinds']['organization'] );
		$this->assertSame( array(), $state['switched_off'] );
	}

	public function test_failed_keeps_marks_and_pending(): void {
		Settings::set_kind( 'article', true );
		Settings::set_ready( 'article', true );
		Settings::set_article_type( 'post', 'BlogPosting' );
		$this->page( 'article', array(), 'failed' );
		$state = $this->run_plan();
		$this->assertSame( 'failed', $state['plan']['article']['plan'] );
		$this->assertStringStartsWith( 'Could not check Hello article.', Plan::line( 'article' ) );
		$this->assertSame( 1, Settings::get()['kinds']['article'] );
		$this->assertSame( 1, Settings::get()['ready']['article'] );
		$this->assertTrue( Settings::is_pending( 'post' ) );
	}

	public function test_a_checked_sample_clears_pending(): void {
		Settings::set_article_type( 'post', 'BlogPosting' );
		$this->page( 'article', array(), 'warning' );
		$this->run_plan();
		$this->assertFalse( Settings::is_pending( 'post' ) );
	}

	public function test_unparsable_fails(): void {
		$this->page( 'article', array(), 'ok', array( 'unparsable' ) );
		$state = $this->run_plan();
		$this->assertSame( 'unparsable', $state['plan']['article']['reason'] );
		$this->assertStringContainsString( 'isn\'t valid JSON', Plan::line( 'article' ) );
	}

	public function test_local_business_counts_as_organization(): void {
		$this->page( 'home', array( $this->item( 'LocalBusiness', 'yoast' ) ) );
		$this->assertSame( 'complete', $this->run_plan()['plan']['organization']['plan'] );
		$this->pages = array();
		$this->page( 'home', array( $this->item( 'LocalBusiness', 'other' ) ) );
		$this->assertSame( 'leave', $this->run_plan()['plan']['organization']['plan'] );
	}

	public function test_empty_name_is_na_and_a_held_name_is_not(): void {
		update_option( Settings::ORG_OPTION, array( 'name' => '' ) );
		$this->page( 'home', array() );
		$state = $this->run_plan();
		$this->assertSame( 'na', $state['plan']['organization']['plan'] );
		$this->assertSame( 'Set your organisation\'s name below.', Plan::line( 'organization' ) );
		update_option( Settings::ORG_OPTION, array( 'name' => 'Acme' ) );
		Settings::set_left_out( 'organization', 'name', 'held' );
		$this->assertNotSame( 'na', $this->run_plan()['plan']['organization']['plan'] );
	}

	public function test_no_sample_for_a_kind_is_na_and_no_plan_says_check_again(): void {
		$this->assertSame( 'Check again to see the plan.', Plan::line( 'article' ) );
		$state = $this->run_plan();
		$this->assertSame( 'no_post', $state['plan']['article']['reason'] );
		$this->assertSame( 'No published Posts yet.', Plan::line( 'article' ) );
		$this->assertSame( array(), $state['switched_off'] );
	}
}
