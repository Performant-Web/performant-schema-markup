<?php
/**
 * Activation, the pages table and its migrations (SPEC §9, §11, §14; CORE C12).
 *
 * @package Performant\SchemaMarkup
 */

namespace Performant\SchemaMarkup;

/**
 * Creates and verifies the pages table, and runs versioned, idempotent migrations.
 * Nothing here throws, makes an HTTP request or prints anything.
 */
final class Lifecycle {

	/**
	 * Schema number (not the plugin version): migrations key on it.
	 */
	public const DB_VERSION = '2';

	private const VERSION_OPTION = 'perfschema_db_version';
	private const STATE_OPTION   = 'perfschema_state';
	private const KEEP_OPTION    = 'perfschema_keep_data';
	private const TOKEN          = 'perfschema_check_token';

	/**
	 * Options "Keep data" leaves in place on uninstall (SPEC §14); the table stays too.
	 */
	private const KEPT_OPTIONS = array( 'perfschema_settings', 'perfschema_organization', 'perfschema_db_version', 'perfschema_log' );

	/**
	 * Options removed on every uninstall, "Keep data" included. Job options go through Jobs::delete_all().
	 */
	private const REMOVED_OPTIONS = array( 'perfschema_state', 'perfschema_keep_data' );

	private const SITES_PER_PAGE = 100;

	/**
	 * Migrations by schema version, in order. Each must be idempotent.
	 *
	 * @var array<int|string,string>
	 */
	private const MIGRATIONS = array(
		'1' => 'migrate_1',
		'2' => 'migrate_2',
	);

	/**
	 * Hook the upgrade check and the multisite site hooks.
	 */
	public static function register(): void {
		add_action( 'wp_initialize_site', array( self::class, 'on_new_site' ), 20 );
		add_action( 'wp_uninitialize_site', array( self::class, 'on_deleted_site' ), 20 );
		self::maybe_upgrade();
	}

	/**
	 * The pages table name for the current site.
	 */
	public static function table(): string {
		global $wpdb;
		return $wpdb->prefix . 'perfschema_pages';
	}

	/**
	 * Plugin activation: table, version, the stale-site flag and the settings' activation marks (F4). Network-wide activation covers the current site only.
	 *
	 * @param bool $network_wide Whether activated for the whole network (the table is still created for this site only).
	 */
	public static function activate( bool $network_wide = false ): void { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.Found -- Part of the hook's signature.
		self::ensure();
		self::update_state(
			static function ( array $state ): array {
				$state['stale_reason'] = 'activated';
				$state['stale_since']  = time();
				return $state;
			}
		);
		Settings::on_activate();
	}

	/**
	 * Plugin deactivation: stop a running check and delete the token. Settings, options and results stay.
	 *
	 * @param bool $network_wide Whether deactivated for the whole network.
	 */
	public static function deactivate( bool $network_wide = false ): void {
		if ( $network_wide && is_multisite() ) {
			self::for_each_site( array( self::class, 'deactivate_site' ) );
			return;
		}
		self::deactivate_site();
	}

	/**
	 * Uninstall: remove everything for this site, or for every site on a network, 100 sites at a time.
	 */
	public static function uninstall(): void {
		if ( is_multisite() ) {
			self::for_each_site( array( self::class, 'uninstall_site' ) );
			delete_site_option( 'perfschema_network_changed' ); // Run state: removed whatever "Keep data" says (SPEC §14).
			return;
		}
		self::uninstall_site();
	}

	/**
	 * Stop the check job, its scheduled batches and the token for the current site.
	 */
	private static function deactivate_site(): void {
		Jobs::cancel( 'check' );
		Jobs::unschedule_all();
		delete_transient( self::TOKEN );
	}

	/**
	 * Remove the current site's data, honouring its own "Keep data".
	 */
	private static function uninstall_site(): void {
		global $wpdb;
		$keep = (bool) get_option( self::KEEP_OPTION );

		Jobs::delete_all();
		delete_transient( self::TOKEN );
		foreach ( self::REMOVED_OPTIONS as $option ) {
			delete_option( $option );
		}
		if ( $keep ) {
			return;
		}
		foreach ( self::KEPT_OPTIONS as $option ) {
			delete_option( $option );
		}
		$wpdb->query( 'DROP TABLE IF EXISTS `' . esc_sql( self::table() ) . '`' ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery.SchemaChange -- Table name is ours.
	}

	/**
	 * Run a callback on every site, in pages of 100 by site ID, each inside switch_to_blog().
	 *
	 * @param callable $callback Called with no arguments, with the site switched.
	 */
	private static function for_each_site( callable $callback ): void {
		$offset = 0;
		$more   = false;
		do {
			$ids = get_sites(
				array(
					'fields'  => 'ids',
					'number'  => self::SITES_PER_PAGE,
					'offset'  => $offset,
					'orderby' => 'id',
					'order'   => 'ASC',
				)
			);
			foreach ( $ids as $id ) {
				switch_to_blog( (int) $id );
				$callback();
				restore_current_blog();
			}
			$offset += self::SITES_PER_PAGE;
			$more    = count( $ids ) === self::SITES_PER_PAGE;
		} while ( $more );
	}

	/**
	 * Create the table when the version is missing, the last creation failed or the table was dropped.
	 *
	 * @return bool Whether the table exists.
	 */
	public static function ensure(): bool {
		if ( self::DB_VERSION === (string) get_option( self::VERSION_OPTION ) && self::table_exists() ) {
			return true;
		}
		// A missing table gets every migration again, from 0: a current version with no table (dropped, restored without tables) would skip them all. They are idempotent.
		$from = self::table_exists() ? (string) get_option( self::VERSION_OPTION, '0' ) : '0';
		self::run_migrations( $from );
		return self::table_exists();
	}

	/**
	 * Run newer migrations. With the version current this is one autoloaded option read: no query.
	 */
	public static function maybe_upgrade(): void {
		$stored = (string) get_option( self::VERSION_OPTION, '0' );
		if ( self::DB_VERSION === $stored ) {
			return;
		}
		self::run_migrations( $stored );
	}

	/**
	 * A site was created: give it a table when the plugin is network-active.
	 *
	 * @param \WP_Site $site The new site.
	 */
	public static function on_new_site( $site ): void {
		if ( ! function_exists( 'is_plugin_active_for_network' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}
		if ( ! is_plugin_active_for_network( plugin_basename( PERFSCHEMA_FILE ) ) ) {
			return;
		}
		switch_to_blog( (int) $site->blog_id );
		self::ensure();
		restore_current_blog();
	}

	/**
	 * A site was deleted: drop its table.
	 *
	 * @param \WP_Site $site The site being removed.
	 */
	public static function on_deleted_site( $site ): void {
		global $wpdb;
		switch_to_blog( (int) $site->blog_id );
		$wpdb->query( 'DROP TABLE IF EXISTS `' . esc_sql( self::table() ) . '`' ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared -- Table name is ours.
		restore_current_blog();
	}

	/**
	 * Run every migration newer than $from, storing the version after each.
	 *
	 * @param string $from Version already applied.
	 */
	private static function run_migrations( string $from ): void {
		foreach ( self::MIGRATIONS as $version => $method ) {
			if ( version_compare( (string) $version, $from, '<=' ) ) {
				continue;
			}
			if ( ! self::$method( $from ) ) {
				return;
			}
			update_option( self::VERSION_OPTION, (string) $version, true );
		}
	}

	/**
	 * Schema 1: the pages table. Records or clears table_error.
	 *
	 * @param string $from Version the run started from (unused).
	 * @return bool Whether the table exists.
	 */
	private static function migrate_1( string $from ): bool { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.Found -- Part of the migration signature; schema 1 starts from nothing.
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		$suppress = $wpdb->suppress_errors( true );
		dbDelta( self::schema() );
		$error  = (string) $wpdb->last_error;
		$exists = self::table_exists();
		$wpdb->suppress_errors( $suppress );

		self::record_table_result( $exists, $error, 'The pages table could not be created.' );
		return $exists;
	}

	/**
	 * Schema 2: post_type widened to 32 characters (SPEC §9). An upgrade from 1 flags the site stale, so nothing new prints until the owner checks again (SPEC §14).
	 *
	 * @param string $from Version the run started from: '1' means an existing v0.1 site.
	 * @return bool Whether the column is widened.
	 */
	private static function migrate_2( string $from ): bool {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		$suppress = $wpdb->suppress_errors( true );
		dbDelta( self::schema() );
		$error = (string) $wpdb->last_error;
		$wide  = self::post_type_is_wide();
		$wpdb->suppress_errors( $suppress );

		self::record_table_result( $wide, $error, 'The pages table could not be upgraded.' );
		if ( $wide && '1' === $from ) { // From the version the run started on: a fresh install passes through 1 on its way.
			Pages::mark_site_stale( 'rules' );
		}
		return $wide;
	}

	/**
	 * Whether the post_type column is varchar(32), read from the table itself.
	 */
	private static function post_type_is_wide(): bool {
		global $wpdb;
		$row = $wpdb->get_row( 'SHOW COLUMNS FROM `' . esc_sql( self::table() ) . "` LIKE 'post_type'", ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared -- Table name is ours.
		return is_array( $row ) && 'varchar(32)' === $row['Type'];
	}

	/**
	 * Record a failed table step in table_error (shown by F7's status line), or clear it.
	 *
	 * @param bool   $ok      Whether the step left the table as it should be.
	 * @param string $error   The database's last error, if any.
	 * @param string $message What to record when the database gave none.
	 */
	private static function record_table_result( bool $ok, string $error, string $message ): void {
		self::update_state(
			static function ( array $state ) use ( $ok, $error, $message ): array {
				if ( $ok ) {
					unset( $state['table_error'] );
				} else {
					$state['table_error'] = substr( '' !== $error ? $error : $message, 0, 200 );
				}
				return $state;
			}
		);
	}

	/**
	 * The CREATE TABLE statement, in dbDelta's format.
	 */
	private static function schema(): string {
		global $wpdb;
		$table   = self::table();
		$charset = $wpdb->get_charset_collate();

		return "CREATE TABLE {$table} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  url_hash char(32) NOT NULL,
  url text NOT NULL,
  object_type varchar(10) NOT NULL,
  object_id bigint(20) unsigned NOT NULL DEFAULT 0,
  post_type varchar(32) NOT NULL DEFAULT '',
  status varchar(10) NOT NULL,
  severity tinyint(4) NOT NULL DEFAULT 0,
  errors smallint(5) unsigned NOT NULL DEFAULT 0,
  warnings smallint(5) unsigned NOT NULL DEFAULT 0,
  kinds varchar(100) NOT NULL DEFAULT '',
  detail mediumtext NOT NULL,
  modified datetime NULL,
  checked datetime NULL,
  stale tinyint(1) NOT NULL DEFAULT 0,
  PRIMARY KEY  (id),
  UNIQUE KEY url_hash (url_hash),
  KEY object (object_type,object_id),
  KEY severity_modified (severity,modified),
  KEY status_severity_modified (status,severity,modified),
  KEY post_type_severity_modified (post_type,severity,modified)
) {$charset};";
	}

	/**
	 * Whether the table exists (a real lookup, not the dbDelta result).
	 */
	public static function table_exists(): bool {
		global $wpdb;
		$table = self::table();
		return $table === $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Verifying our own table.
	}

	/**
	 * Read-modify-write the run-state option (autoload off), leaving other keys alone.
	 *
	 * @param callable $change Receives and returns the state array.
	 */
	private static function update_state( callable $change ): void {
		$state = get_option( self::STATE_OPTION, array() );
		$state = $change( is_array( $state ) ? $state : array() );
		update_option( self::STATE_OPTION, $state, false );
	}
}
