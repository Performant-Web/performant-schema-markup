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
	public const DB_VERSION = '1';

	private const VERSION_OPTION = 'perfschema_db_version';
	private const STATE_OPTION   = 'perfschema_state';

	/**
	 * Migrations by schema version, in order. Each must be idempotent.
	 *
	 * @var array<int|string,string>
	 */
	private const MIGRATIONS = array(
		'1' => 'migrate_1',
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
	 * Plugin activation: table, version and the stale-site flag. Network-wide activation covers the current site only.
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
	}

	/**
	 * Create the table when the version is missing or the last creation failed.
	 *
	 * @return bool Whether the table exists.
	 */
	public static function ensure(): bool {
		if ( self::DB_VERSION === (string) get_option( self::VERSION_OPTION ) && self::table_exists() ) {
			return true;
		}
		self::run_migrations( (string) get_option( self::VERSION_OPTION, '0' ) );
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
			if ( ! self::$method() ) {
				return;
			}
			update_option( self::VERSION_OPTION, (string) $version, true );
		}
	}

	/**
	 * Schema 1: the pages table. Records or clears table_error.
	 */
	private static function migrate_1(): bool {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		$suppress = $wpdb->suppress_errors( true );
		dbDelta( self::schema() );
		$error  = (string) $wpdb->last_error;
		$exists = self::table_exists();
		$wpdb->suppress_errors( $suppress );

		self::update_state(
			static function ( array $state ) use ( $exists, $error ): array {
				if ( $exists ) {
					unset( $state['table_error'] );
				} else {
					$state['table_error'] = substr( '' !== $error ? $error : 'The pages table could not be created.', 0, 200 );
				}
				return $state;
			}
		);
		return $exists;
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
  post_type varchar(20) NOT NULL DEFAULT '',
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
	private static function table_exists(): bool {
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
