<?php
/**
 * Multisite: each site's own table, options and check (SPEC §11).
 *
 * @package Performant\SchemaMarkup
 */

use Performant\SchemaMarkup\Cli;
use Performant\SchemaMarkup\Lifecycle;
use Performant\SchemaMarkup\Pages;
use Performant\SchemaMarkup\Plan;
use Performant\SchemaMarkup\Settings;

/**
 * Tests that sites of one network stay apart.
 *
 * @covers \Performant\SchemaMarkup\Pages
 * @covers \Performant\SchemaMarkup\Cli
 * @covers \Performant\SchemaMarkup\Lifecycle
 */
class MultisiteTest extends WP_UnitTestCase {

	/**
	 * Site IDs: shop, blog.
	 *
	 * @var int[]
	 */
	private array $sites = array();

	/**
	 * Active network plugins before the test.
	 *
	 * @var array<string,mixed>
	 */
	private $active = array();

	public function set_up(): void {
		parent::set_up();
		if ( ! is_multisite() ) {
			$this->markTestSkipped( 'Multisite only.' );
		}
		remove_filter( 'query', array( $this, '_create_temporary_tables' ) );
		remove_filter( 'query', array( $this, '_drop_temporary_tables' ) );
		$this->active = get_site_option( 'active_sitewide_plugins', array() );
		update_site_option( 'active_sitewide_plugins', $this->active + array( plugin_basename( PERFSCHEMA_FILE ) => time() ) );
		delete_site_option( 'perfschema_network_changed' );

		foreach ( array( '/shop/', '/blog/' ) as $path ) {
			// A site left by an earlier run or test (table changes commit, so the suite's rollback misses them).
			foreach ( get_sites( array( 'path' => $path ) ) as $old ) {
				wp_delete_site( (int) $old->blog_id );
			}
			$id            = self::factory()->blog->create( array( 'path' => $path ) );
			$this->sites[] = $id;
			switch_to_blog( $id );
			$this->set_permalink_structure( '/%postname%/' );
			self::factory()->post->create(
				array(
					'post_name'   => 'hello',
					'post_status' => 'publish',
				)
			);
			Lifecycle::ensure();
			restore_current_blog();
		}
		Lifecycle::ensure();
	}

	public function tear_down(): void {
		if ( is_multisite() ) {
			update_site_option( 'active_sitewide_plugins', $this->active );
			delete_site_option( 'perfschema_network_changed' );
			delete_option( 'perfschema_state' );
			foreach ( $this->sites as $id ) {
				wp_delete_site( $id );
			}
		}
		parent::tear_down();
	}

	/**
	 * Run a callback on a site.
	 *
	 * @param int      $id       Site ID.
	 * @param callable $callback What to run.
	 * @return mixed
	 */
	private function on_site( int $id, callable $callback ) {
		switch_to_blog( $id );
		try {
			return $callback();
		} finally {
			restore_current_blog();
		}
	}

	/**
	 * Store a finished run with a plan, at a time.
	 *
	 * @param int $id   Site ID.
	 * @param int $time Finish time.
	 */
	private function finished( int $id, int $time ): void {
		$this->on_site(
			$id,
			static function () use ( $time ): void {
				$plan = array();
				foreach ( Settings::KINDS as $kind ) {
					$plan[ $kind ] = array(
						'plan'   => 'print',
						'reason' => 'none',
					);
					Settings::set_ready( $kind, true );
				}
				update_option(
					'perfschema_state',
					array(
						'plan'     => $plan,
						'last_run' => $time,
					),
					false
				);
			}
		);
	}

	public function test_saving_on_one_site_leaves_the_others_alone(): void {
		list( $shop, $blog ) = $this->sites;
		$before              = array();
		foreach ( array( 1, $blog ) as $id ) {
			$before[ $id ] = $this->on_site( $id, static fn() => array( get_option( 'perfschema_settings' ), get_option( 'perfschema_organization' ) ) );
		}
		$this->on_site(
			$shop,
			function (): void {
				$this->assertTrue( Settings::save_organization( array( 'name' => 'Shop Ltd' ) ) );
				Settings::set_article_type( 'post', 'Article' );
				Pages::save(
					array(
						'url'    => home_url( '/hello/' ),
						'status' => 'ok',
					)
				);
				$this->assertSame( 1, array_sum( Pages::counts() ) );
			}
		);
		foreach ( array( 1, $blog ) as $id ) {
			$after = $this->on_site( $id, static fn() => array( get_option( 'perfschema_settings' ), get_option( 'perfschema_organization' ) ) );
			$this->assertSame( $before[ $id ], $after );
			$this->assertSame( 0, $this->on_site( $id, static fn() => array_sum( Pages::counts() ) ) );
		}
	}

	public function test_a_site_checks_only_its_own_addresses(): void {
		list( $shop, $blog ) = $this->sites;
		$origin              = $this->on_site( $shop, static fn() => rtrim( home_url( '/' ), '/' ) );
		$origin              = preg_replace( '#/shop$#', '', $origin );
		$this->on_site(
			$shop,
			function () use ( $origin ): void {
				$this->assertSame( $origin . '/shop/', home_url( '/' ) );
				$inventory = Pages::inventory();
				$this->assertNotEmpty( $inventory['pages'] );
				foreach ( $inventory['pages'] as $entry ) {
					$this->assertStringStartsWith( $origin . '/shop/', (string) $entry['url'] );
				}
				$this->assertNull( Pages::resolve( $origin . '/blog/hello/' ) );
				$this->assertNull( Pages::resolve( $origin . '/hello/' ) );
				$found = Pages::resolve( $origin . '/shop/hello/' );
				$this->assertNotNull( $found );
				$this->assertSame( $origin . '/shop/hello/', $found['url'] );
			}
		);
		unset( $blog );
	}

	public function test_wp_cli_creates_the_lazy_table(): void {
		global $wpdb;
		delete_site_option( 'active_sitewide_plugins' );
		update_site_option( 'active_sitewide_plugins', $this->active );
		$id = self::factory()->blog->create( array( 'path' => '/late/' ) );
		update_site_option( 'active_sitewide_plugins', $this->active + array( plugin_basename( PERFSCHEMA_FILE ) => time() ) );
		$this->sites[] = $id;
		switch_to_blog( $id );
		$this->assertFalse( get_option( 'perfschema_db_version' ) );
		$this->assertNull( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( Lifecycle::table() ) ) ) ); // phpcs:ignore WordPress.DB
		$rows = Cli::list_rows( array() );
		$this->assertIsArray( $rows );
		$this->assertSame( '2', get_option( 'perfschema_db_version' ) );
		$this->assertTrue( Lifecycle::table_exists() );
		restore_current_blog();
	}

	public function test_a_network_wide_plugin_change_makes_every_site_stale(): void {
		list( $shop, $blog ) = $this->sites;
		$now                 = time();
		foreach ( array( 1, $shop, $blog ) as $id ) {
			$this->finished( $id, $now - 100 );
		}
		do_action( 'activated_plugin', 'other/other.php', true );

		foreach ( array( 1, $shop, $blog ) as $id ) {
			$stale = $this->on_site( $id, static fn() => Pages::site_stale() );
			$this->assertSame( 'plugins', $stale['reason'] ?? null );
		}
		$done = $this->on_site( $shop, static fn() => Plan::switch_on() );
		$this->assertWPError( $done );
		$this->assertSame( 'perfschema_stale', $done->get_error_code() );

		$this->finished( $shop, time() + 5 );
		$this->assertNull( $this->on_site( $shop, static fn() => Pages::site_stale() ) );
		$this->assertNotNull( $this->on_site( $blog, static fn() => Pages::site_stale() ) );
	}

	public function test_switching_on_is_per_site(): void {
		list( $shop, $blog ) = $this->sites;
		foreach ( array( 1, $shop, $blog ) as $id ) {
			$this->finished( $id, time() );
		}
		$this->assertTrue( $this->on_site( $shop, static fn() => Plan::switch_on() ) );
		foreach ( array( 1, $blog ) as $id ) {
			$this->assertEmpty( $this->on_site( $id, static fn() => Settings::get()['enabled'] ) );
		}
		$this->assertEquals( 1, $this->on_site( $shop, static fn() => Settings::get()['enabled'] ) );
	}

	public function test_network_uninstall_removes_the_network_option(): void {
		update_site_option( 'perfschema_network_changed', time() );
		Lifecycle::uninstall();
		$this->assertFalse( get_site_option( 'perfschema_network_changed' ) );
	}

	public function test_uninstall_skips_action_scheduler_on_a_site_without_its_tables(): void {
		global $wpdb;
		if ( ! function_exists( 'as_enqueue_async_action' ) || ! class_exists( 'ActionScheduler' ) ) {
			$this->fail( 'Action Scheduler must be loaded: WooCommerce bundles it (SPEC §12; .dev.env WOOCOMMERCE=on).' );
		}
		$second        = self::factory()->blog->create( array( 'path' => '/quiet/' ) );
		$this->sites[] = $second;
		switch_to_blog( $second );
		$actions = $wpdb->prefix . 'actionscheduler_actions';
		// Precondition: this site never ran Action Scheduler, so its tables are absent.
		$this->assertNull( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $actions ) ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		update_option( 'perfschema_job_quiet', array( 'running' => false ), false );
		restore_current_blog();

		// Any query naming Action Scheduler's tables, run while this site is current, would hit a missing table.
		$queries = array();
		$spy     = static function ( $sql ) use ( &$queries, $second ) {
			if ( get_current_blog_id() === $second && false !== stripos( (string) $sql, 'actionscheduler_' ) ) {
				$queries[] = $sql;
			}
			return $sql;
		};
		add_filter( 'query', $spy );
		Lifecycle::uninstall();
		remove_filter( 'query', $spy );

		$this->assertSame( array(), $queries, 'no Action Scheduler query runs on a site without its tables' );
		switch_to_blog( $second );
		$this->assertFalse( get_option( 'perfschema_job_quiet' ) );
		restore_current_blog();
	}

	/**
	 * Turn the current site's pages table back into a v0.1 table at version '1'.
	 */
	private function downgrade_to_v01(): void {
		global $wpdb;
		$wpdb->query( 'ALTER TABLE `' . Lifecycle::table() . "` MODIFY post_type varchar(20) NOT NULL DEFAULT ''" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared -- Test fixture; table name is ours.
		update_option( 'perfschema_db_version', '1', true );
	}

	/**
	 * The current site's post_type column type.
	 */
	private function post_type_type(): string {
		global $wpdb;
		$row = $wpdb->get_row( 'SHOW COLUMNS FROM `' . Lifecycle::table() . "` LIKE 'post_type'", ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared -- Verifying our own table.
		return (string) $row['Type'];
	}

	public function test_an_upgrade_touches_only_the_site_it_runs_on(): void {
		$first  = $this->sites[0];
		$second = $this->sites[1];
		foreach ( array( $first, $second ) as $id ) {
			$this->on_site(
				$id,
				function (): void {
					$this->downgrade_to_v01();
				}
			);
		}

		$this->on_site(
			$second,
			static function (): void {
				Lifecycle::maybe_upgrade();
			}
		);

		$this->assertSame( 'varchar(32)', $this->on_site( $second, fn() => $this->post_type_type() ) );
		$this->assertSame( '2', $this->on_site( $second, static fn() => get_option( 'perfschema_db_version' ) ) );
		$this->assertSame( 'varchar(20)', $this->on_site( $first, fn() => $this->post_type_type() ) );
		$this->assertSame( '1', $this->on_site( $first, static fn() => get_option( 'perfschema_db_version' ) ) );
	}
}
