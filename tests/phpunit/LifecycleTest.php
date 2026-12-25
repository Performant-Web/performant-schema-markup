<?php
/**
 * Lifecycle: activation, the pages table, migrations, multisite tables.
 *
 * @package Performant\SchemaMarkup
 */

use Performant\SchemaMarkup\Lifecycle;
use Performant\SchemaMarkup\Pages;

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

		$this->assertSame( '2', get_option( 'perfschema_db_version' ) );
		$this->assertArrayHasKey( 'perfschema_db_version', wp_load_alloptions( true ) );
		$state = get_option( 'perfschema_state' );
		$this->assertSame( 'activated', $state['stale_reason'] );
		$this->assertArrayNotHasKey( 'perfschema_state', wp_load_alloptions( true ) );
	}

	public function test_second_activation_is_harmless(): void {
		Lifecycle::activate();
		Lifecycle::activate();
		$this->assertTrue( Lifecycle::ensure() );
		$this->assertSame( '2', get_option( 'perfschema_db_version' ) );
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
		$this->assertSame( '2', get_option( 'perfschema_db_version' ) );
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
		$this->assertSame( '2', get_option( 'perfschema_db_version' ) );
		$this->assertTrue( Lifecycle::ensure() );
	}

	public function test_ensure_recreates_a_dropped_table_when_the_version_is_current(): void {
		global $wpdb;
		Lifecycle::activate();
		$wpdb->query( 'DROP TABLE `' . Lifecycle::table() . '`' ); // phpcs:ignore WordPress.DB
		$this->assertSame( '2', get_option( 'perfschema_db_version' ) );

		$this->assertTrue( Lifecycle::ensure() );
		$indexes = array_unique( $wpdb->get_col( 'SHOW INDEX FROM `' . Lifecycle::table() . '`', 2 ) ); // phpcs:ignore WordPress.DB
		$this->assertCount( 6, $indexes ); // PRIMARY plus the five named indexes.
		$this->assertSame( '2', get_option( 'perfschema_db_version' ) );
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
		$this->assertSame( '2', get_option( 'perfschema_db_version' ) );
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

	/**
	 * Build a v0.1 site: the table with post_type varchar(20), the version '1', the owner's settings and two rows.
	 */
	private function make_v01_site(): void {
		global $wpdb;
		Lifecycle::activate();
		$wpdb->query( 'ALTER TABLE `' . Lifecycle::table() . "` MODIFY post_type varchar(20) NOT NULL DEFAULT ''" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared -- Test fixture; table name is ours.
		update_option( 'perfschema_db_version', '1', true );
		update_option( 'perfschema_settings', array( 'enabled' => 1 ), false );
		foreach ( array( 'post', 'page' ) as $type ) {
			$this->insert_row( md5( $type ), $type );
		}
		delete_option( 'perfschema_state' );
	}

	/**
	 * Insert a row with a prepared query. $wpdb->insert() checks field lengths against a cache filled before a width change, so it would reject the 32-character row.
	 *
	 * @param string $hash      The url_hash.
	 * @param string $post_type The post_type to store.
	 * @return bool Whether the insert worked.
	 */
	private function insert_row( string $hash, string $post_type ): bool {
		global $wpdb;
		$table = Lifecycle::table();
		return false !== $wpdb->query( $wpdb->prepare( "INSERT INTO {$table} (url_hash, url, object_type, object_id, post_type, status, detail) VALUES (%s, %s, 'post', 1, %s, 'ok', '')", $hash, 'https://example.org/' . $hash . '/', $post_type ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery -- Our table; the name is ours.
	}

	private function post_type_column(): string {
		global $wpdb;
		$row = $wpdb->get_row( 'SHOW COLUMNS FROM `' . Lifecycle::table() . "` LIKE 'post_type'", ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared -- Verifying our own table.
		return (string) $row['Type'];
	}

	public function test_upgrade_from_v01_widens_post_type_and_keeps_rows_and_settings(): void {
		global $wpdb;
		$this->make_v01_site();
		$rows_before     = $wpdb->get_results( 'SELECT * FROM `' . Lifecycle::table() . '` ORDER BY id', ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared -- Our table.
		$settings_before = get_option( 'perfschema_settings' );
		$this->assertSame( 'varchar(20)', $this->post_type_column() );

		Lifecycle::maybe_upgrade();

		$this->assertSame( '2', get_option( 'perfschema_db_version' ) );
		$this->assertSame( 'varchar(32)', $this->post_type_column() );
		$this->assertSame( $rows_before, $wpdb->get_results( 'SELECT * FROM `' . Lifecycle::table() . '` ORDER BY id', ARRAY_A ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared -- Our table.
		$this->assertSame( $settings_before, get_option( 'perfschema_settings' ) );
		$this->assertSame( 'rules', Pages::site_stale()['reason'] );
	}

	public function test_a_32_character_post_type_is_stored_whole_after_the_upgrade(): void {
		global $wpdb;
		$this->make_v01_site();
		Lifecycle::maybe_upgrade();
		$this->assertSame( 'varchar(32)', $this->post_type_column(), 'precondition' );

		$long = str_repeat( 'a', 32 );
		$this->assertTrue( $this->insert_row( md5( 'long' ), $long ), $wpdb->last_error );
		$this->assertSame( $long, $wpdb->get_var( $wpdb->prepare( 'SELECT post_type FROM ' . Lifecycle::table() . ' WHERE url_hash = %s', md5( 'long' ) ) ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Our table; the name is ours.
	}

	public function test_fresh_activation_creates_the_wide_column_and_flags_activated_not_rules(): void {
		Lifecycle::activate();
		$this->assertSame( 'varchar(32)', $this->post_type_column() );
		$this->assertSame( '2', get_option( 'perfschema_db_version' ) );
		$this->assertSame( 'activated', Pages::site_stale()['reason'] );
	}

	public function test_ensure_on_a_v01_site_flags_rules_and_a_fresh_install_does_not(): void {
		$this->make_v01_site();
		$this->assertTrue( Lifecycle::ensure() );
		$this->assertSame( 'rules', Pages::site_stale()['reason'] );

		$this->reset();
		$this->assertTrue( Lifecycle::ensure() );
		$this->assertSame( 'varchar(32)', $this->post_type_column() );
		$this->assertNull( Pages::site_stale() );
	}
}
