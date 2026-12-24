<?php
/**
 * Deactivation and uninstall (SPEC §14).
 *
 * @package Performant\SchemaMarkup
 */

use Performant\SchemaMarkup\Jobs;
use Performant\SchemaMarkup\Lifecycle;

/**
 * Tests Lifecycle::deactivate() and uninstall.php.
 *
 * @covers \Performant\SchemaMarkup\Lifecycle
 */
class UninstallTest extends WP_UnitTestCase {

	private const KEPT = array( 'perfschema_settings', 'perfschema_organization', 'perfschema_db_version', 'perfschema_log' );

	public function set_up(): void {
		parent::set_up();
		// The suite turns CREATE TABLE into temporary tables; we need the real one.
		remove_filter( 'query', array( $this, '_create_temporary_tables' ) );
		remove_filter( 'query', array( $this, '_drop_temporary_tables' ) );
		Jobs::register( 'check', array( 'callback' => static fn() => array() ) );
	}

	public function tear_down(): void {
		Lifecycle::uninstall();
		parent::tear_down();
	}

	/**
	 * Fill the current site with everything the registry names.
	 */
	private function populate(): void {
		global $wpdb;
		delete_option( 'perfschema_db_version' ); // A dropped table with a stale version would skip creation.
		Lifecycle::activate();
		foreach ( self::KEPT as $option ) {
			update_option( $option, 'kept' === $option ? 1 : array( 'x' => 1 ), false );
		}
		update_option( 'perfschema_keep_data', 0, false );
		set_transient( 'perfschema_check_token', 'abc', 600 );
		Jobs::start( 'check' );
		$wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			Lifecycle::table(),
			array(
				'url_hash' => md5( 'u' ),
				'url'      => 'https://example.org/',
				'status'   => 'ok',
				'detail'   => '',
			)
		);
	}

	private function run_uninstall(): void {
		if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
			define( 'WP_UNINSTALL_PLUGIN', 'performant-schema-markup/performant-schema-markup.php' );
		}
		require PERFSCHEMA_DIR . '/uninstall.php';
	}

	/**
	 * Names with our prefix left on the current site.
	 *
	 * @return string[]
	 */
	private function leftovers(): array {
		global $wpdb;
		$like  = '%' . $wpdb->esc_like( 'perfschema' ) . '%';
		$found = (array) $wpdb->get_col( $wpdb->prepare( "SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s", $like ) ); // phpcs:ignore WordPress.DB
		wp_cache_delete( 'cron', 'options' );
		foreach ( (array) _get_cron_array() as $hooks ) {
			foreach ( array_keys( (array) $hooks ) as $hook ) {
				if ( false !== strpos( (string) $hook, 'perfschema' ) ) {
					$found[] = 'cron:' . $hook;
				}
			}
		}
		$found = array_merge( $found, (array) $wpdb->get_col( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $wpdb->prefix . 'perfschema' ) . '%' ) ) ); // phpcs:ignore WordPress.DB
		return $found;
	}

	/**
	 * Rows for our group in the current site's Action Scheduler groups table; -1 when it has none.
	 */
	private function as_group_rows(): int {
		global $wpdb;
		$groups = $wpdb->prefix . 'actionscheduler_groups';
		if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $groups ) ) ) !== $groups ) { // phpcs:ignore WordPress.DB
			return -1;
		}
		return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$groups} WHERE slug = %s", 'perfschema' ) ); // phpcs:ignore WordPress.DB
	}

	private function table_rows(): int {
		global $wpdb;
		return (int) $wpdb->get_var( 'SELECT COUNT(*) FROM `' . Lifecycle::table() . '`' ); // phpcs:ignore WordPress.DB
	}

	public function test_uninstall_leaves_nothing(): void {
		$this->populate();
		$this->run_uninstall();
		$this->assertSame( array(), $this->leftovers() );
		$this->assertFalse( get_transient( 'perfschema_check_token' ) );
	}

	public function test_keep_data_keeps_settings_and_table_only(): void {
		$this->populate();
		update_option( 'perfschema_keep_data', 1, false );
		$this->run_uninstall();

		foreach ( self::KEPT as $option ) {
			$this->assertNotFalse( get_option( $option ), $option );
		}
		$this->assertSame( 1, $this->table_rows() );
		foreach ( array( 'perfschema_state', 'perfschema_job_check', 'perfschema_keep_data' ) as $option ) {
			$this->assertFalse( get_option( $option ), $option );
		}
		$this->assertFalse( get_transient( 'perfschema_check_token' ) );
		$this->assertFalse( wp_next_scheduled( 'perfschema_job_check' ) );
	}

	public function test_deactivate_stops_the_check_and_keeps_data(): void {
		$this->populate();
		$this->assertTrue( Jobs::status( 'check' )['running'] );
		Lifecycle::deactivate();

		$this->assertFalse( Jobs::status( 'check' )['running'] );
		$this->assertFalse( wp_next_scheduled( 'perfschema_job_check' ) );
		$this->assertFalse( get_transient( 'perfschema_check_token' ) );
		foreach ( self::KEPT as $option ) {
			$this->assertNotFalse( get_option( $option ), $option );
		}
		$this->assertNotFalse( get_option( 'perfschema_state' ) );
		$this->assertSame( 1, $this->table_rows() );
	}

	public function test_multisite_deletes_only_the_current_sites_action_scheduler_group(): void {
		if ( ! is_multisite() ) {
			$this->markTestSkipped( 'Multisite only.' );
		}
		if ( ! class_exists( 'ActionScheduler_StoreSchema' ) || ! class_exists( 'ActionScheduler_LoggerSchema' ) || ! function_exists( 'as_enqueue_async_action' ) ) {
			$this->fail( 'Action Scheduler must be loaded: WooCommerce bundles it (SPEC §12; .dev.env WOOCOMMERCE=on).' );
		}
		$this->populate();
		$main = $this->as_group_rows();
		$this->assertSame( 1, $main, 'the main site has our group' );
		$second = self::factory()->blog->create();

		switch_to_blog( $second );
		// A new site gets Action Scheduler's tables on its first request; a test has none, so make them.
		( new ActionScheduler_StoreSchema() )->register_tables( true );
		( new ActionScheduler_LoggerSchema() )->register_tables( true );
		$this->populate();
		$this->assertSame( 1, $this->as_group_rows(), 'the second site has our group' );
		Jobs::delete_all(); // What the uninstall walk runs on each site, here on the second only.
		$this->assertSame( 0, $this->as_group_rows(), 'the second site\'s group is gone' );
		restore_current_blog();

		$this->assertSame( 1, $this->as_group_rows(), 'the main site\'s group stays' );
		wp_delete_site( $second );
	}

	public function test_multisite_uninstall_honours_each_sites_keep_data(): void {
		if ( ! is_multisite() ) {
			$this->markTestSkipped( 'Multisite only.' );
		}
		$ids = self::factory()->blog->create_many( 3 );
		foreach ( $ids as $id ) {
			switch_to_blog( $id );
			$this->populate();
			restore_current_blog();
		}
		switch_to_blog( $ids[1] );
		update_option( 'perfschema_keep_data', 1, false );
		restore_current_blog();

		$this->run_uninstall();

		foreach ( $ids as $id ) {
			switch_to_blog( $id );
			if ( $ids[1] === $id ) {
				$this->assertSame( 1, $this->table_rows() );
				$this->assertNotFalse( get_option( 'perfschema_settings' ) );
			} else {
				$this->assertSame( array(), $this->leftovers() );
			}
			restore_current_blog();
		}
		foreach ( $ids as $id ) {
			wp_delete_site( $id );
		}
	}
}
