<?php
/**
 * Tests for the left-out list (SPEC F4).
 *
 * @package Performant\SchemaMarkup
 */

namespace Performant\SchemaMarkup\Tests;

use Performant\SchemaMarkup\Check\Fetcher;
use Performant\SchemaMarkup\Check\Runner;
use Performant\SchemaMarkup\Lifecycle;
use Performant\SchemaMarkup\LeftOut;
use Performant\SchemaMarkup\Pages;
use Performant\SchemaMarkup\Plan;
use Performant\SchemaMarkup\Settings;
use WP_UnitTestCase;

/**
 * Covers Plan's left-out list.
 */
class LeftOutTest extends WP_UnitTestCase {

	/**
	 * Requests made.
	 *
	 * @var int
	 */
	private int $requests = 0;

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
		update_option( Settings::ORG_OPTION, array( 'name' => 'Acme' ) );
		$this->requests = 0;
		add_filter(
			'pre_http_request',
			function ( $pre ) {
				++$this->requests;
				return $pre;
			}
		);
	}

	/**
	 * Store a sample row and the run state naming it.
	 *
	 * @param string               $kind    Kind slug.
	 * @param array<string,string> $shown   Answers.
	 * @param array<string, mixed> $row     Row overrides.
	 * @param array<int, array>    $findings Findings.
	 * @return string The row's URL.
	 */
	private function sample( string $kind, array $shown, array $row = array(), array $findings = array() ): string {
		$home = 'organization' === $kind;
		$id   = $home ? 0 : self::factory()->post->create();
		$url  = $home ? home_url( '/' ) : (string) get_permalink( $id );
		Pages::save(
			array_merge(
				array(
					'url'         => $url,
					'object_type' => $home ? 'home' : 'post',
					'object_id'   => $id,
					'post_type'   => $home ? '' : 'post',
					'status'      => $findings ? 'error' : 'ok',
					'errors'      => count( $findings ),
					'kinds'       => $kind,
					'checked'     => gmdate( 'Y-m-d H:i:s' ),
					'detail'      => array(
						'items'    => array(),
						'findings' => $findings,
						'shown'    => array( $kind => $shown ),
					),
				),
				$row
			)
		);
		$state                       = get_option( 'perfschema_state', array() );
		$state['plan'][ $kind ]      = array( 'plan' => 'print' );
		$state['samples'][ $kind ][] = $url;
		update_option( 'perfschema_state', $state );
		return $url;
	}

	/**
	 * Answers in the order of Rules::SHOWN: article (3 answers) or organization (4).
	 *
	 * @param string ...$answers Answers.
	 * @return array<string,string>
	 */
	private function shown( string ...$answers ): array {
		$names = 3 === count( $answers ) ? array( 'headline', 'author', 'image' ) : array( 'name', 'telephone', 'email', 'address' );
		return array_combine( $names, $answers );
	}

	/**
	 * A not_shown_ours finding.
	 *
	 * @param string $kind     Kind.
	 * @param string $property Property.
	 * @return array<string, mixed>
	 */
	private function finding( string $kind, string $property ): array {
		return array(
			'code'     => 'not_shown_ours',
			'level'    => 'error',
			'kind'     => $kind,
			'property' => $property,
		);
	}

	public function test_a_hidden_author_is_left_out_and_comes_back(): void {
		$url = $this->sample( 'article', $this->shown( 'shown', 'not_shown', 'shown' ) );
		Plan::recompute_left_out();

		$this->assertSame( array( 'author' => 'found' ), Settings::left_out( 'article' ) );
		$this->assertSame( "Left out: author (the author's name isn't shown on your posts).", Plan::left_out_line( 'article' ) );

		Pages::delete_not_in( array() );
		delete_option( 'perfschema_state' );
		$this->sample( 'article', $this->shown( 'shown', 'shown', 'shown' ) );
		$this->assertNotSame( '', $url );
		Plan::recompute_left_out();
		$this->assertSame( array(), Settings::left_out( 'article' ) );
		$this->assertNull( Plan::left_out_line( 'article' ) );
	}

	public function test_no_featured_image_is_left_out_with_its_reason(): void {
		$this->sample( 'article', $this->shown( 'shown', 'shown', 'no_value' ) );
		Plan::recompute_left_out();

		$this->assertSame( 'Left out: image (your newest post has no featured image to check).', Plan::left_out_line( 'article' ) );
	}

	public function test_a_home_row_drops_the_finding_without_a_request(): void {
		$url = $this->sample(
			'organization',
			$this->shown( 'shown', 'shown', 'not_shown', 'no_value' ),
			array(),
			array( $this->finding( 'organization', 'email' ) )
		);
		Plan::recompute_left_out();

		$this->assertSame( array( 'email' => 'found' ), Settings::left_out( 'organization' ) );
		$row = Pages::get( $url );
		$this->assertSame( array(), $row['detail']['findings'] );
		$this->assertSame( 'ok', $row['status'] );
		$this->assertSame( 0, $row['errors'] );
		$this->assertSame( 0, $this->requests );
	}

	public function test_held_values_wait_for_a_home_check_after_the_hold(): void {
		Settings::set_left_out( 'organization', 'telephone', 'held' );
		update_option( 'perfschema_state', array( 'held_at' => gmdate( 'Y-m-d H:i:s', time() + 60 ) ) );
		$this->sample( 'organization', array( 'telephone' => 'shown' ) );
		Plan::recompute_left_out( 'organization' );
		$this->assertSame( array( 'telephone' => 'held' ), Settings::left_out( 'organization' ) );

		$state            = get_option( 'perfschema_state' );
		$state['held_at'] = gmdate( 'Y-m-d H:i:s', time() - 60 );
		update_option( 'perfschema_state', $state );
		Plan::recompute_left_out( 'organization' );
		$this->assertSame( array(), Settings::left_out( 'organization' ) );
	}

	public function test_a_held_value_not_shown_is_found_and_a_failed_home_keeps_it(): void {
		Settings::set_left_out( 'organization', 'telephone', 'held' );
		$url = $this->sample( 'organization', array( 'telephone' => 'not_shown' ), array( 'status' => 'failed' ) );
		Plan::recompute_left_out( 'organization' );
		$this->assertSame( array( 'telephone' => 'held' ), Settings::left_out( 'organization' ) );

		Pages::save(
			array(
				'url'     => $url,
				'status'  => 'ok',
				'detail'  => array( 'shown' => array( 'organization' => array( 'telephone' => 'not_shown' ) ) ),
				'checked' => gmdate( 'Y-m-d H:i:s' ),
			)
		);
		Plan::recompute_left_out( 'organization' );
		$this->assertSame( array( 'telephone' => 'found' ), Settings::left_out( 'organization' ) );
	}

	public function test_a_released_held_name_sets_the_name_flag(): void {
		Settings::set_left_out( 'organization', 'name', 'held' );
		Settings::refresh_org_name();
		$this->assertSame( 0, Settings::get()['org_name'] );

		$this->sample( 'organization', array( 'name' => 'shown' ) );
		Plan::recompute_left_out( 'organization' );
		$this->assertSame( 1, Settings::get()['org_name'] );
	}

	public function test_hand_edits(): void {
		$this->sample( 'article', $this->shown( 'shown', 'shown', 'shown' ), array(), array( $this->finding( 'article', 'author' ) ) );

		$this->assertTrue( Plan::leave_out( 'article', 'author' ) );
		$this->assertSame( array( 'author' => 'hand' ), Settings::left_out( 'article' ) );
		$this->assertSame( 'ok', Pages::get( (string) get_option( 'perfschema_state' )['samples']['article'][0] )['status'] );

		Plan::recompute_left_out();
		$this->assertSame( array( 'author' => 'hand' ), Settings::left_out( 'article' ) );

		$this->assertTrue( Plan::add_again( 'article', 'author' ) );
		$this->assertSame( array(), Settings::left_out( 'article' ) );

		$error = Plan::leave_out( 'breadcrumb', 'name' );
		$this->assertWPError( $error );
		$this->assertSame( 'perfschema_invalid_field', $error->get_error_code() );
	}

	public function test_a_failed_plan_keeps_the_earlier_list(): void {
		Settings::set_left_out( 'article', 'image', 'found' );
		$this->sample( 'article', array( 'image' => 'shown' ) );
		$state                            = get_option( 'perfschema_state' );
		$state['plan']['article']['plan'] = 'failed';
		update_option( 'perfschema_state', $state );
		Plan::recompute_left_out();

		$this->assertSame( array( 'image' => 'found' ), Settings::left_out( 'article' ) );
	}

	public function test_held_hours_not_shown_are_found_and_shown_ones_released(): void {
		Settings::set_left_out( 'organization', 'openingHoursSpecification', 'held' );
		update_option( 'perfschema_state', array( 'held_at' => gmdate( 'Y-m-d H:i:s', time() - 60 ) ) );
		$this->sample( 'organization', array( 'openingHoursSpecification' => 'not_shown' ) );
		Plan::recompute_left_out( 'organization' );
		$this->assertSame( array( 'openingHoursSpecification' => 'found' ), Settings::left_out( 'organization' ) );
		$this->assertNull( LeftOut::invalid( 'organization', 'priceRange' ) );
		$this->assertNull( LeftOut::invalid( 'organization', 'openingHoursSpecification' ) );
	}

	public function test_social_left_out_is_the_two_descriptions_when_the_theme_shows_no_excerpt(): void {
		$image = self::factory()->attachment->create_upload_object( DIR_TESTDATA . '/images/canola.jpg' );
		$id    = self::factory()->post->create(
			array(
				'post_title'   => 'Anvil news',
				'post_excerpt' => 'An excerpt the theme never prints.',
			)
		);
		set_post_thumbnail( $id, $image );
		$body = '<html><head><title>Anvil news</title></head><body><h1>Anvil news</h1><img src="' . esc_url( (string) wp_get_attachment_image_url( $image, 'full' ) ) . '"></body></html>';
		remove_all_filters( 'pre_http_request' );
		add_filter(
			'pre_http_request',
			static fn() => array(
				'headers'  => array(),
				'body'     => $body,
				'response' => array(
					'code'    => 200,
					'message' => '',
				),
				'cookies'  => array(),
				'filename' => null,
			)
		);
		Fetcher::set_last( 0.0 );
		$page = array(
			'url'         => (string) get_permalink( $id ),
			'object_type' => 'post',
			'object_id'   => $id,
			'post_type'   => 'post',
			'modified'    => get_post_field( 'post_modified_gmt', $id ),
			'sample'      => array( 'article' ),
		);
		$row  = Runner::check( $page, 'tok' );
		$this->assertSame(
			array(
				'og:title'            => 'shown',
				'og:description'      => 'not_shown',
				'og:image'            => 'shown',
				'twitter:title'       => 'shown',
				'twitter:description' => 'not_shown',
				'twitter:image'       => 'shown',
			),
			$row['detail']['shown']['social']
		);

		Plan::on_run_finished( array( $page ) );
		$list = array_keys( Settings::left_out( 'social' ) );
		sort( $list );
		$this->assertSame( array( 'og:description', 'twitter:description' ), $list );
	}
}
