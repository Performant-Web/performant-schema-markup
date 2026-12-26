<?php
/**
 * Tests for the staleness hooks and the stale-site flag (SPEC §8 F3, §9).
 *
 * @package Performant\SchemaMarkup
 */

namespace Performant\SchemaMarkup\Tests;

use Performant\SchemaMarkup\Check\Rules;
use Performant\SchemaMarkup\Lifecycle;
use Performant\SchemaMarkup\Pages;
use WP_UnitTestCase;

/**
 * Covers the staleness part of Pages.
 */
class PagesStaleTest extends WP_UnitTestCase {

	/**
	 * Queries that touched our table while a callback ran.
	 *
	 * @var int
	 */
	private int $our_queries = 0;

	/**
	 * HTTP requests made while a callback ran.
	 *
	 * @var int
	 */
	private int $requests = 0;

	public function set_up(): void {
		global $wpdb;
		parent::set_up();
		// The suite turns CREATE TABLE into temporary tables, which table_exists() can't see: use the real one, emptied.
		remove_filter( 'query', array( $this, '_create_temporary_tables' ) );
		remove_filter( 'query', array( $this, '_drop_temporary_tables' ) );
		$wpdb->query( 'DROP TABLE IF EXISTS `' . Lifecycle::table() . '`' ); // phpcs:ignore WordPress.DB
		delete_option( 'perfschema_db_version' );
		delete_option( 'perfschema_state' );
		Lifecycle::ensure();
	}

	public function tear_down(): void {
		remove_all_filters( 'query' );
		remove_all_filters( 'pre_http_request' );
		parent::tear_down();
	}

	/**
	 * Create a post with a row in the table.
	 *
	 * @param string $status Post status.
	 * @return array{id:int,url:string}
	 */
	private function tracked_post( string $status = 'publish' ): array {
		$id  = self::factory()->post->create( array( 'post_status' => $status ) );
		$url = (string) get_permalink( $id );
		Pages::save(
			array(
				'url'         => $url,
				'object_type' => 'post',
				'object_id'   => $id,
				'status'      => 'ok',
				'checked'     => gmdate( 'Y-m-d H:i:s' ),
			)
		);
		return array(
			'id'  => $id,
			'url' => $url,
		);
	}

	/**
	 * Save a post with a new title, the way an editor's save does.
	 *
	 * @param int $id Post ID.
	 */
	private function touch_post( int $id ): void {
		wp_update_post(
			array(
				'ID'         => $id,
				'post_title' => 'Changed',
			)
		);
	}

	/**
	 * Count the queries on our table made by a callback.
	 *
	 * @param callable $callback What to run.
	 */
	private function count_our_queries( callable $callback ): int {
		$this->our_queries = 0;
		$table             = Lifecycle::table();
		add_filter(
			'query',
			function ( $sql ) use ( $table ) {
				if ( false !== strpos( (string) $sql, $table ) ) {
					++$this->our_queries;
				}
				return $sql;
			}
		);
		$callback();
		remove_all_filters( 'query' );
		return $this->our_queries;
	}

	/**
	 * Read a row's stale flag, or null when it has no row.
	 *
	 * @param string $url The row's URL.
	 */
	private function stale_of( string $url ): ?int {
		$row = Pages::get( $url );
		return null === $row ? null : (int) $row['stale'];
	}

	public function test_saving_a_published_post_marks_its_row_stale(): void {
		$post = $this->tracked_post();
		$this->assertSame( 0, $this->stale_of( $post['url'] ) );

		$this->touch_post( $post['id'] );

		$this->assertSame( 1, $this->stale_of( $post['url'] ) );
	}

	public function test_saving_a_published_post_makes_one_query_of_ours(): void {
		$post  = $this->tracked_post();
		$count = $this->count_our_queries(
			function () use ( $post ) {
				$this->touch_post( $post['id'] );
			}
		);
		$this->assertSame( 1, $count );
	}

	public function test_saving_a_published_post_makes_no_http_request(): void {
		$post = $this->tracked_post();
		add_filter(
			'pre_http_request',
			function ( $pre ) {
				++$this->requests;
				return $pre;
			}
		);

		$this->touch_post( $post['id'] );

		$this->assertSame( 0, $this->requests );
	}

	public function test_saving_a_draft_changes_nothing(): void {
		$post = $this->tracked_post( 'draft' );
		$this->assertSame( 0, $this->stale_of( $post['url'] ) );

		$count = $this->count_our_queries(
			function () use ( $post ) {
				$this->touch_post( $post['id'] );
			}
		);

		$this->assertSame( 0, $count );
	}

	public function test_trashing_a_post_deletes_its_row(): void {
		$post = $this->tracked_post();

		wp_trash_post( $post['id'] );

		$this->assertNull( Pages::get( $post['url'] ) );
	}

	public function test_deleting_another_post_deletes_its_row(): void {
		$post  = $this->tracked_post();
		$other = $this->tracked_post();

		wp_delete_post( $other['id'], true );

		$this->assertNull( Pages::get( $other['url'] ) );
		$this->assertNotNull( Pages::get( $post['url'] ) );
	}

	public function test_activating_a_plugin_sets_the_plugins_reason(): void {
		// A plugin activation fires this action; no real plugin file is needed to test our reaction to it.
		do_action( 'activated_plugin', 'some-plugin/some-plugin.php', false ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WordPress's own hook.

		$this->assertSame( 'plugins', Pages::site_stale()['reason'] );
	}

	public function test_deactivating_a_plugin_sets_the_plugins_reason(): void {
		do_action( 'deactivated_plugin', 'some-plugin/some-plugin.php', false ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WordPress's own hook.

		$this->assertSame( 'plugins', Pages::site_stale()['reason'] );
	}

	public function test_switching_the_theme_sets_the_theme_reason(): void {
		switch_theme( get_stylesheet() );

		$this->assertSame( 'theme', Pages::site_stale()['reason'] );
	}

	public function test_a_later_reason_replaces_an_earlier_one(): void {
		Pages::mark_site_stale( 'settings' );
		Pages::mark_site_stale( 'plugins' );

		$this->assertSame( 'plugins', Pages::site_stale()['reason'] );
	}

	public function test_settings_never_replace_a_reason_from_outside(): void {
		Pages::mark_site_stale( 'plugins' );
		Pages::mark_site_stale( 'settings' );

		$this->assertSame( 'plugins', Pages::site_stale()['reason'] );
	}

	public function test_marking_keeps_the_other_state_keys(): void {
		update_option( 'perfschema_state', array( 'table_error' => 'kept' ), false );

		Pages::mark_site_stale( 'theme' );

		$this->assertSame( 'kept', get_option( 'perfschema_state' )['table_error'] );
	}

	public function test_clear_site_stale_removes_the_flag(): void {
		Pages::mark_site_stale( 'theme' );

		Pages::clear_site_stale();

		$this->assertNull( Pages::site_stale() );
	}

	public function test_a_stored_older_rules_date_sets_the_rules_reason(): void {
		update_option( 'perfschema_state', array( 'rules_date' => '2000-01-01' ), false );

		Pages::check_rules_date();

		$this->assertSame( 'rules', Pages::site_stale()['reason'] );
	}

	public function test_the_current_rules_date_changes_nothing(): void {
		update_option( 'perfschema_state', array( 'rules_date' => Rules::DATE ), false );

		Pages::check_rules_date();

		$this->assertNull( Pages::site_stale() );
	}

	/**
	 * A category with one published post and a tracked term row.
	 *
	 * @return array{term:\WP_Term,url:string,post:int}
	 */
	private function tracked_term(): array {
		\Performant\SchemaMarkup\Settings::set_check_archives( true );
		$term = self::factory()->category->create_and_get();
		$post = self::factory()->post->create( array( 'post_category' => array( $term->term_id ) ) );
		$url  = (string) get_term_link( $term );
		Pages::save(
			array(
				'url'         => $url,
				'object_type' => 'term',
				'object_id'   => $term->term_id,
				'post_type'   => 'category',
				'status'      => 'ok',
				'checked'     => gmdate( 'Y-m-d H:i:s' ),
			)
		);
		return array(
			'term' => $term,
			'url'  => $url,
			'post' => $post,
		);
	}

	public function test_deleting_a_term_deletes_its_row(): void {
		$t = $this->tracked_term();
		wp_delete_term( $t['term']->term_id, 'category' );
		$this->assertNull( $this->stale_of( $t['url'] ) );
	}

	public function test_editing_a_term_marks_its_row_stale(): void {
		$t = $this->tracked_term();
		wp_update_term( $t['term']->term_id, 'category', array( 'description' => 'New' ) );
		$this->assertSame( 1, $this->stale_of( $t['url'] ) );
	}

	public function test_changing_a_posts_categories_marks_old_and_new_terms_stale_in_one_query(): void {
		$old = $this->tracked_term();
		$new = $this->tracked_term();
		$this->assertSame( 0, $this->stale_of( $new['url'] ) );
		$count = $this->count_our_queries(
			function () use ( $old, $new ) {
				wp_update_post(
					array(
						'ID'            => $old['post'],
						'post_category' => array( $new['term']->term_id ),
					)
				);
				\Performant\SchemaMarkup\Archives::flush();
			}
		);
		$this->assertLessThanOrEqual( 1, $count );
		$this->assertSame( 1, $this->stale_of( $old['url'] ) );
		$this->assertSame( 1, $this->stale_of( $new['url'] ) );
	}

	public function test_with_archives_off_term_changes_make_no_queries_of_ours(): void {
		$t = $this->tracked_term();
		\Performant\SchemaMarkup\Settings::set_check_archives( false );
		$count = $this->count_our_queries(
			function () use ( $t ) {
				wp_update_term( $t['term']->term_id, 'category', array( 'description' => 'New' ) );
				wp_delete_term( $t['term']->term_id, 'category' );
			}
		);
		$this->assertSame( 0, $count );
	}
}
