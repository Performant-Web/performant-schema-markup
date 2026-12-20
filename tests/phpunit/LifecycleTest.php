<?php
/**
 * Lifecycle: activation, the pages table, migrations, multisite tables.
 *
 * @package Performant\SchemaMarkup
 */

use Performant\SchemaMarkup\Lifecycle;

/**
 * Tests the Lifecycle component.
 *
 * @covers \Performant\SchemaMarkup\Lifecycle
 */
class LifecycleTest extends WP_UnitTestCase {

	public function set_up(): void {
		parent::set_up();
		// The suite turns CREATE TABLE into temporary tables; we need to see the real one.
		remove_filter( 'query', array( $this, '_create_temporary_tables' ) );
		remove_filter( 'query', array( $this, '_drop_temporary_tables' ) );
		$this->reset();
	}

	public function tear_down(): void {
		remove_all_filters( 'dbdelta_create_queries' );
		remove_all_filters( 'pre_http_request' );
		$this->reset();
		parent::tear_down();
	}

	private function reset(): void {
		global $wpdb;
		$wpdb->query( 'DROP TABLE IF EXISTS `' . Lifecycle::table() . '`' ); // phpcs:ignore WordPress.DB
		delete_option( 'perfschema_db_version' );
		delete_option( 'perfschema_state' );
	}

	public function test_activate_creates_table_columns_and_indexes(): void {
		global $wpdb;
		Lifecycle::activate();

		$columns = $wpdb->get_col( 'DESCRIBE `' . Lifecycle::table() . '`' ); // phpcs:ignore WordPress.DB
		$this->assertSame(
			array( 'id', 'url_hash', 'url', 'object_type', 'object_id', 'post_type', 'status', 'severity', 'errors', 'warnings', 'kinds', 'detail', 'modified', 'checked', 'stale' ),
			$columns
		);
		$indexes = array_unique( $wpdb->get_col( 'SHOW INDEX FROM `' . Lifecycle::table() . '`', 2 ) ); // phpcs:ignore WordPress.DB
		sort( $indexes );
		$expected = array( 'PRIMARY', 'object', 'post_type_severity_modified', 'severity_modified', 'status_severity_modified', 'url_hash' );
		sort( $expected );
		$this->assertSame( $expected, $indexes );

		$this->assertSame( '1', get_option( 'perfschema_db_version' ) );
		$this->assertArrayHasKey( 'perfschema_db_version', wp_load_alloptions( true ) );
		$state = get_option( 'perfschema_state' );
		$this->assertSame( 'activated', $state['stale_reason'] );
		$this->assertArrayNotHasKey( 'perfschema_state', wp_load_alloptions( true ) );
	}

	public function test_second_activation_is_harmless(): void {
		Lifecycle::activate();
		Lifecycle::activate();
		$this->assertTrue( Lifecycle::ensure() );
		$this->assertSame( '1', get_option( 'perfschema_db_version' ) );
	}

	public function test_failed_creation_is_recorded_and_retried(): void {
		$break = static function ( array $queries ): array {
			return array_map( static fn() => 'CREATE TABLE broken (', $queries );
		};
		add_filter( 'dbdelta_create_queries', $break );

		Lifecycle::activate();
		$state = get_option( 'perfschema_state' );
		$this->assertNotEmpty( $state['table_error'] );
		$this->assertLessThanOrEqual( 200, strlen( $state['table_error'] ) );
		$this->assertFalse( get_option( 'perfschema_db_version' ) );

		remove_filter( 'dbdelta_create_queries', $break );
		$this->assertTrue( Lifecycle::ensure() );
		$this->assertArrayNotHasKey( 'table_error', get_option( 'perfschema_state' ) );
		$this->assertSame( '1', get_option( 'perfschema_db_version' ) );
	}

	public function test_maybe_upgrade_is_free_when_current_and_creates_when_missing(): void {
		global $wpdb;
		Lifecycle::activate();
		wp_load_alloptions( true );
		$before = $wpdb->num_queries;
		Lifecycle::maybe_upgrade();
		$this->assertSame( $before, $wpdb->num_queries );

		$wpdb->query( 'DROP TABLE `' . Lifecycle::table() . '`' ); // phpcs:ignore WordPress.DB
		delete_option( 'perfschema_db_version' );
		Lifecycle::maybe_upgrade();
		$this->assertSame( '1', get_option( 'perfschema_db_version' ) );
		$this->assertTrue( Lifecycle::ensure() );
	}

	public function test_ensure_recreates_a_dropped_table_when_the_version_is_current(): void {
		global $wpdb;
		Lifecycle::activate();
		$wpdb->query( 'DROP TABLE `' . Lifecycle::table() . '`' ); // phpcs:ignore WordPress.DB
		$this->assertSame( '1', get_option( 'perfschema_db_version' ) );

		$this->assertTrue( Lifecycle::ensure() );
		$indexes = array_unique( $wpdb->get_col( 'SHOW INDEX FROM `' . Lifecycle::table() . '`', 2 ) ); // phpcs:ignore WordPress.DB
		$this->assertCount( 6, $indexes ); // PRIMARY plus the five named indexes.
		$this->assertSame( '1', get_option( 'perfschema_db_version' ) );
	}

	public function test_activation_makes_no_http_request(): void {
		add_filter(
			'pre_http_request',
			function () {
				$this->fail( 'Activation made an HTTP request.' );
				return false;
			}
		);
		Lifecycle::activate();
		$this->assertSame( '1', get_option( 'perfschema_db_version' ) );
	}

	public function test_new_and_deleted_sites_get_and_lose_their_table(): void {
		global $wpdb;
		if ( ! is_multisite() ) {
			$this->markTestSkipped( 'Multisite only.' );
		}
		$plugin = plugin_basename( PERFSCHEMA_FILE );
		$active = get_site_option( 'active_sitewide_plugins', array() );
		update_site_option( 'active_sitewide_plugins', $active + array( $plugin => time() ) );

		$id = wp_insert_site(
			array(
				'domain'     => 'lifecycle.example.org',
				'path'       => '/',
				'network_id' => 1,
			)
		);
		$this->assertIsInt( $id );
		$table = $wpdb->get_blog_prefix( $id ) . 'perfschema_pages';
		$this->assertSame( $table, $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) ) ); // phpcs:ignore WordPress.DB

		wp_delete_site( $id );
		$this->assertNull( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) ) ); // phpcs:ignore WordPress.DB
		update_site_option( 'active_sitewide_plugins', $active );
	}
}
