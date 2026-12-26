<?php
/**
 * The pages inventory, address resolving and the pages table's rows (SPEC §8 F3, §9).
 *
 * @package Performant\SchemaMarkup
 */

namespace Performant\SchemaMarkup;

use Performant\SchemaMarkup\Check\Rules;
use Performant\SchemaMarkup\Check\Validator;

/**
 * Decides which pages a check holds, stores their rows and keeps them stale when the site changes. No method here makes an HTTP request or throws.
 */
final class Pages {

	public const STATUSES         = array( 'failed', 'error', 'warning', 'unknown', 'none', 'ok' );
	public const PER_PAGE         = 20;
	private const DEFAULT_CAP     = 500;
	private const STATE           = 'perfschema_state';
	private const NETWORK_CHANGED = 'perfschema_network_changed';

	/**
	 * The inventory: the home page, the sample pages, then the most recently modified eligible posts, up to the cap.
	 *
	 * @return array{pages: array<int,array<string,mixed>>, total: int}
	 */
	public static function inventory(): array {
		global $wpdb;
		$cap   = max( 1, (int) apply_filters( 'perfschema_max_urls', self::DEFAULT_CAP ) ); // phpcs:ignore WordPress.NamingConventions.ValidHookName -- Our own prefix.
		$home  = self::home_entry();
		$pages = array( $home );
		$front = (int) $home['object_id'];

		$listed = array();
		foreach ( self::sample_posts( $front ) as $id => $kinds ) {
			$pages[]  = self::post_entry( (int) $id, $kinds );
			$listed[] = (int) $id;
		}

		$left = $cap - count( $pages );
		if ( $left > 0 ) {
			$where = self::where( array_merge( array( $front ), $listed ) );
			$table = $wpdb->posts;
			$rows  = $wpdb->get_results( $wpdb->prepare( "SELECT ID FROM {$table} WHERE {$where} ORDER BY post_modified_gmt DESC, ID DESC LIMIT %d", $left ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders -- Table and conditions are built here from prepared parts.
			foreach ( (array) $rows as $row ) {
				$pages[] = self::post_entry( (int) $row->ID, array() );
			}
		}

		$pages = self::mark_newest_page( $pages, $front );

		$archives = Archives::entries();
		$room     = $cap - count( $pages );
		$pages    = array_merge( $pages, $room > 0 ? array_slice( $archives, 0, $room ) : array() );

		$where = self::where( array( $front ) );
		$count = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->posts} WHERE {$where}" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Conditions are prepared in where().

		return array(
			'pages' => $pages,
			'total' => 1 + $count + count( $archives ),
		);
	}

	/**
	 * The inventory entry an address stands for, or null when the inventory could not hold it.
	 *
	 * @param string $address What was typed.
	 * @return array<string,mixed>|null
	 */
	public static function resolve( string $address ): ?array {
		// Only this site's own addresses (scheme ignored): another site's page is never fetched by this site's check.
		$no_scheme = static fn( string $u ): string => strtolower( (string) preg_replace( '#^https?://#i', '', trim( $u ) ) );
		$home      = rtrim( $no_scheme( home_url( '/' ) ), '/' );
		$given     = $no_scheme( $address );
		if ( $given !== $home && 0 !== strpos( $given, $home . '/' ) && 0 !== strpos( $given, $home . '?' ) && 0 !== strpos( $given, $home . '#' ) ) {
			return null;
		}
		// The post first: with plain permalinks a post's address is the home address plus `?p=`.
		$id = (int) url_to_postid( trim( (string) preg_replace( '/#.*$/s', '', $address ) ) );
		if ( $id <= 0 ) {
			$archive = Archives::resolve( $address );
			if ( null !== $archive ) {
				return false === $archive ? null : $archive;
			}
			$bare = (string) preg_replace( '/[?#].*$/s', '', trim( $address ) );
			$norm = static fn( string $u ): string => rtrim( (string) preg_replace( '#^https?://#i', '', $u ), '/' );
			return '' !== $bare && strtolower( $norm( $bare ) ) === strtolower( $norm( home_url( '/' ) ) ) ? self::home_entry() : null;
		}
		if ( ! self::eligible( $id ) ) {
			return null;
		}
		if ( self::front_page_id() === $id ) {
			return self::home_entry();
		}
		$front = self::front_page_id();
		$entry = self::post_entry( $id, self::sample_posts( $front )[ $id ] ?? array() );
		return 'page' === $entry['post_type'] ? self::mark_newest_page( array( $entry ), $front )[0] : $entry;
	}

	/**
	 * Add the `breadcrumb` sample mark to the newest published page when the entries hold it (SPEC F9).
	 * It is never forced in ahead of the cap.
	 *
	 * @param array<int,array<string,mixed>> $pages Inventory entries.
	 * @param int                            $front Static front page ID, left out.
	 * @return array<int,array<string,mixed>>
	 */
	private static function mark_newest_page( array $pages, int $front ): array {
		$id = self::newest( 'page', $front );
		foreach ( $pages as $i => $entry ) {
			if ( $id > 0 && 'post' === $entry['object_type'] && $id === (int) $entry['object_id'] && ! in_array( 'breadcrumb', $entry['sample'], true ) ) {
				$pages[ $i ]['sample'][] = 'breadcrumb';
			}
		}
		return $pages;
	}

	/**
	 * Remove the `not_shown_ours` findings a changed left-out list now covers, and rescore the rows (no request).
	 *
	 * @param array<string, array<string,string>> $lists Each kind's left-out list.
	 */
	public static function drop_not_shown_ours( array $lists ): void {
		global $wpdb;
		$table = Lifecycle::table();
		$rows  = $wpdb->get_results( "SELECT id, status, kinds, detail FROM {$table} WHERE status <> 'failed' AND detail LIKE '%not_shown_ours%' LIMIT 500", ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Our table, constant limit.
		foreach ( (array) $rows as $row ) {
			$detail   = json_decode( (string) $row['detail'], true );
			$findings = is_array( $detail['findings'] ?? null ) ? $detail['findings'] : array();
			$kept     = array_values(
				array_filter(
					$findings,
					static fn( $f ) => 'not_shown_ours' !== ( $f['code'] ?? '' ) || ! isset( $lists[ $f['kind'] ?? '' ][ $f['property'] ?? '' ] )
				)
			);
			if ( count( $kept ) === count( $findings ) ) {
				continue;
			}
			$detail['findings'] = $kept;
			$score              = Validator::rescore( $kept, (string) $row['kinds'], (string) $row['status'] );
			$wpdb->update( $table, array_merge( $score, array( 'detail' => (string) wp_json_encode( $detail ) ) ), array( 'id' => (int) $row['id'] ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		}
	}

	/**
	 * Insert or update a row by the hash of its URL.
	 *
	 * @param array<string,mixed> $row Columns of the table; `url` is required, `detail` is an array or a string.
	 * @return bool Whether the row was written.
	 */
	public static function save( array $row ): bool {
		global $wpdb;
		$url = (string) ( $row['url'] ?? '' );
		if ( '' === $url ) {
			return false;
		}
		$data     = array(
			'url_hash'    => md5( $url ),
			'url'         => $url,
			'object_type' => (string) ( $row['object_type'] ?? 'post' ),
			'object_id'   => (int) ( $row['object_id'] ?? 0 ),
			'post_type'   => (string) ( $row['post_type'] ?? '' ),
			'status'      => (string) ( $row['status'] ?? 'unknown' ),
			'severity'    => (int) ( $row['severity'] ?? 0 ),
			'errors'      => (int) ( $row['errors'] ?? 0 ),
			'warnings'    => (int) ( $row['warnings'] ?? 0 ),
			'kinds'       => (string) ( $row['kinds'] ?? '' ),
			'detail'      => is_string( $row['detail'] ?? null ) ? $row['detail'] : (string) wp_json_encode( $row['detail'] ?? array() ),
			'modified'    => $row['modified'] ?? null,
			'checked'     => $row['checked'] ?? null,
			'stale'       => empty( $row['stale'] ) ? 0 : 1,
		);
		$table    = Lifecycle::table();
		$suppress = $wpdb->suppress_errors( true );
		$exists   = $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$table} WHERE url_hash = %s", $data['url_hash'] ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Our table.
		if ( $exists ) {
			$done = $wpdb->update( $table, $data, array( 'id' => (int) $exists ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		} else {
			$done = $wpdb->insert( $table, $data ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		}
		$wpdb->suppress_errors( $suppress );
		return false !== $done;
	}

	/**
	 * One row by its URL, or null.
	 *
	 * @param string $url The page's URL.
	 * @return array<string,mixed>|null
	 */
	public static function get( string $url ): ?array {
		global $wpdb;
		$table = Lifecycle::table();
		$row   = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE url_hash = %s", md5( $url ) ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Our table.
		return is_array( $row ) ? self::shape( $row ) : null;
	}

	/**
	 * Delete every row whose hash is not given, the IDs to delete taken in chunks of 500.
	 *
	 * @param string[] $url_hashes Hashes to keep.
	 * @return int Rows deleted.
	 */
	public static function delete_not_in( array $url_hashes ): int {
		global $wpdb;
		$table = Lifecycle::table();
		$keep  = array_flip( array_map( 'strval', $url_hashes ) );
		$gone  = array();
		$last  = 0;
		$size  = 0;
		do {
			$rows = $wpdb->get_results( $wpdb->prepare( "SELECT id, url_hash FROM {$table} WHERE id > %d ORDER BY id ASC LIMIT 500", $last ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Our table.
			$size = count( (array) $rows );
			foreach ( (array) $rows as $row ) {
				$last = (int) $row->id;
				if ( ! isset( $keep[ $row->url_hash ] ) ) {
					$gone[] = $last;
				}
			}
		} while ( 500 === $size );

		$deleted = 0;
		foreach ( array_chunk( $gone, 500 ) as $chunk ) {
			$ids      = implode( ',', array_map( 'absint', $chunk ) );
			$deleted += (int) $wpdb->query( "DELETE FROM {$table} WHERE id IN ({$ids})" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Our table, integer IDs.
		}
		return $deleted;
	}

	/**
	 * One page of rows, worst first, with the count that matches the filters.
	 *
	 * @param array{status?:string,post_type?:string,object_type?:string,page?:int} $args Filters; unknown values are the caller's to refuse.
	 * @return array{rows: array<int,array<string,mixed>>, count: int}
	 */
	public static function list( array $args = array() ): array {
		global $wpdb;
		$table = Lifecycle::table();
		$where = array( '1=1' );
		if ( ! empty( $args['status'] ) ) {
			$where[] = $wpdb->prepare( 'status = %s', (string) $args['status'] );
		}
		if ( ! empty( $args['post_type'] ) ) {
			$where[] = $wpdb->prepare( 'post_type = %s', (string) $args['post_type'] );
		}
		if ( ! empty( $args['object_type'] ) ) {
			$where[] = $wpdb->prepare( 'object_type = %s', (string) $args['object_type'] );
		}
		$where  = implode( ' AND ', $where );
		$offset = ( max( 1, (int) ( $args['page'] ?? 1 ) ) - 1 ) * self::PER_PAGE;

		$count = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$table} WHERE {$where}" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Our table, prepared conditions.
		$rows  = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$table} WHERE {$where} ORDER BY severity DESC, modified DESC, id DESC LIMIT %d OFFSET %d", self::PER_PAGE, $offset ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders -- Our table, prepared conditions.

		return array(
			'rows'  => array_map( array( self::class, 'shape' ), (array) $rows ),
			'count' => $count,
		);
	}

	/**
	 * Whether any archive row is stored.
	 */
	public static function has_term_rows(): bool {
		global $wpdb;
		$table = Lifecycle::table();
		return (bool) $wpdb->get_var( "SELECT id FROM {$table} WHERE object_type = 'term' LIMIT 1" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Our table.
	}

	/**
	 * Rows per status, every status present.
	 *
	 * @param string $object_type Only rows of this kind (`home`, `post` or `term`), or '' for all.
	 * @return array<string,int>
	 */
	public static function counts( string $object_type = '' ): array {
		global $wpdb;
		$table  = Lifecycle::table();
		$counts = array_fill_keys( self::STATUSES, 0 );
		$where  = '' === $object_type ? '1=1' : $wpdb->prepare( 'object_type = %s', $object_type );
		$rows   = $wpdb->get_results( "SELECT status, COUNT(*) AS n FROM {$table} WHERE {$where} GROUP BY status" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Our table.
		foreach ( (array) $rows as $row ) {
			if ( isset( $counts[ $row->status ] ) ) {
				$counts[ $row->status ] = (int) $row->n;
			}
		}
		return $counts;
	}

	/**
	 * Rows' findings per code, read in pages of 100 rows by id.
	 *
	 * @return array<string,int> code => number of findings.
	 */
	public static function finding_codes(): array {
		global $wpdb;
		$table = Lifecycle::table();
		$codes = array();
		$after = 0;
		$more  = true;
		while ( $more ) {
			$rows = (array) $wpdb->get_results( $wpdb->prepare( "SELECT id, detail FROM {$table} WHERE id > %d ORDER BY id ASC LIMIT 100", $after ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Our table, 100 rows a page.
			foreach ( $rows as $row ) {
				$after   = (int) $row['id'];
				$decoded = json_decode( (string) $row['detail'], true );
				foreach ( (array) ( $decoded['findings'] ?? array() ) as $finding ) {
					$code = is_array( $finding ) ? (string) ( $finding['code'] ?? '' ) : '';
					if ( '' !== $code ) {
						$codes[ $code ] = ( $codes[ $code ] ?? 0 ) + 1;
					}
				}
			}
			$more = 100 === count( $rows );
		}
		ksort( $codes );
		return $codes;
	}

	/**
	 * Hook the staleness events (F3). Registering costs no query; each callback makes at most one, and no HTTP request.
	 */
	public static function register(): void {
		add_action( 'save_post', array( self::class, 'on_save_post' ), 10, 2 );
		add_action( 'transition_post_status', array( self::class, 'on_transition' ), 10, 3 );
		add_action( 'deleted_post', array( self::class, 'delete_row' ) );
		add_action( 'activated_plugin', array( self::class, 'on_plugin_change' ), 10, 2 );
		add_action( 'deactivated_plugin', array( self::class, 'on_plugin_change' ), 10, 2 );
		add_action( 'switch_theme', array( self::class, 'on_theme_switch' ) );
		add_action( 'edited_term', array( Archives::class, 'on_edited_term' ) );
		add_action( 'delete_term', array( Archives::class, 'on_delete_term' ) );
		add_action( 'set_object_terms', array( Archives::class, 'on_set_object_terms' ), 10, 6 );
	}

	/**
	 * A published post was saved: its row, and the static front page's row, are stale. Revisions and autosaves have status inherit, so they stop here.
	 *
	 * @param int      $post_id The saved post.
	 * @param \WP_Post $post    The saved post object.
	 */
	public static function on_save_post( int $post_id, \WP_Post $post ): void {
		if ( 'publish' !== $post->post_status ) {
			return;
		}
		global $wpdb;
		$table    = Lifecycle::table();
		$suppress = $wpdb->suppress_errors( true );
		$terms    = Archives::take_pending_condition(); // The terms the post left and joined, in this same query.
		$wpdb->query( $wpdb->prepare( "UPDATE {$table} SET stale = 1 WHERE (object_type IN ('post', 'home') AND object_id = %d){$terms}", $post_id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Our table; the table name and term IDs (integers) are ours.
		$wpdb->suppress_errors( $suppress );
	}

	/**
	 * A post left publish (drafted, trashed, made private): it is no longer tracked, so its row goes.
	 *
	 * @param string   $to   The new status.
	 * @param string   $from The old status.
	 * @param \WP_Post $post The post.
	 */
	public static function on_transition( string $to, string $from, \WP_Post $post ): void {
		if ( 'publish' === $from && 'publish' !== $to ) {
			self::delete_row( $post->ID );
		}
	}

	/**
	 * Delete a post's row. Also run when a post is deleted, whatever its status.
	 *
	 * @param int $post_id The post.
	 */
	public static function delete_row( int $post_id ): void {
		global $wpdb;
		$table    = Lifecycle::table();
		$suppress = $wpdb->suppress_errors( true );
		$wpdb->query( $wpdb->prepare( "DELETE FROM {$table} WHERE object_type = 'post' AND object_id = %d", $post_id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Our table; the table name is ours.
		$wpdb->suppress_errors( $suppress );
	}

	/**
	 * Another plugin was (de)activated. Our own is left to Lifecycle, which sets the reason 'activated'.
	 *
	 * @param string $plugin       The plugin file.
	 * @param bool   $network_wide Whether it was for the whole network: WordPress fires the hook once, on one site, so the time goes in a network option and each site reads it in site_stale().
	 */
	public static function on_plugin_change( string $plugin, $network_wide = false ): void {
		if ( plugin_basename( PERFSCHEMA_FILE ) === $plugin ) {
			return;
		}
		if ( $network_wide && is_multisite() ) {
			update_site_option( self::NETWORK_CHANGED, time() );
			return;
		}
		self::mark_site_stale( 'plugins' );
	}

	/**
	 * The theme changed.
	 */
	public static function on_theme_switch(): void {
		self::mark_site_stale( 'theme' );
	}

	/**
	 * Set the stale-site flag with its reason; a later reason replaces an earlier one, except that `settings` never replaces a reason from outside.
	 *
	 * @param string $reason One of activated, plugins, theme, rules, settings.
	 */
	public static function mark_site_stale( string $reason ): void {
		$current = self::site_stale();
		if ( 'settings' === $reason && null !== $current && 'settings' !== $current['reason'] ) {
			return; // Saving our own settings never lifts a reason from outside; only a check does.
		}
		self::update_state(
			static fn( array $state ): array => array_merge(
				$state,
				array(
					'stale_reason' => $reason,
					'stale_since'  => time(),
				)
			)
		);
	}

	/**
	 * Clear the stale-site flag. The check job calls this when a run finishes.
	 */
	public static function clear_site_stale(): void {
		self::update_state(
			static function ( array $state ): array {
				unset( $state['stale_reason'], $state['stale_since'] );
				return $state;
			}
		);
	}

	/**
	 * The stale-site flag, or null when the site is not stale.
	 *
	 * @return array{reason: string, since: int}|null
	 */
	public static function site_stale(): ?array {
		$state = get_option( self::STATE, array() );
		$state = is_array( $state ) ? $state : array();
		if ( is_multisite() ) {
			$network = (int) get_site_option( self::NETWORK_CHANGED, 0 );
			$own     = max( (int) ( $state['stale_since'] ?? 0 ), (int) ( $state['last_run'] ?? 0 ) );
			if ( $network > 0 && $network > $own ) {
				return array(
					'reason' => 'plugins',
					'since'  => $network,
				);
			}
		}
		if ( empty( $state['stale_reason'] ) ) {
			return null;
		}
		return array(
			'reason' => (string) $state['stale_reason'],
			'since'  => (int) ( $state['stale_since'] ?? 0 ),
		);
	}

	/**
	 * Flag the site when the rules the last run used are older than this release's. Called where the owner looks, not on every request.
	 */
	public static function check_rules_date(): void {
		$state = get_option( self::STATE, array() );
		if ( is_array( $state ) && isset( $state['rules_date'] ) && Rules::DATE !== (string) $state['rules_date'] ) {
			self::mark_site_stale( 'rules' );
		}
	}

	/**
	 * Read-modify-write the run-state option (autoload off), leaving other keys alone.
	 *
	 * @param callable $change Receives and returns the state array.
	 */
	private static function update_state( callable $change ): void {
		$state = get_option( self::STATE, array() );
		update_option( self::STATE, $change( is_array( $state ) ? $state : array() ), false );
	}

	/**
	 * A stored row with its numbers as integers and its detail decoded.
	 *
	 * @param array<string,mixed> $row Database row.
	 * @return array<string,mixed>
	 */
	private static function shape( array $row ): array {
		foreach ( array( 'id', 'object_id', 'severity', 'errors', 'warnings', 'stale' ) as $key ) {
			$row[ $key ] = (int) $row[ $key ];
		}
		$detail        = json_decode( (string) $row['detail'], true );
		$row['detail'] = is_array( $detail ) ? $detail : array();
		return $row;
	}

	/**
	 * The static front page's ID, or 0 when the home page shows the latest posts.
	 */
	private static function front_page_id(): int {
		if ( 'page' !== get_option( 'show_on_front' ) ) {
			return 0;
		}
		$id = (int) get_option( 'page_on_front' );
		return $id > 0 && 'publish' === get_post_status( $id ) ? $id : 0;
	}

	/**
	 * The home page's entry.
	 *
	 * @return array<string,mixed>
	 */
	private static function home_entry(): array {
		$id = self::front_page_id();
		return array(
			'url'         => home_url( '/' ),
			'object_type' => 'home',
			'object_id'   => $id,
			'post_type'   => '',
			'modified'    => $id ? get_post_field( 'post_modified_gmt', $id ) : null,
			'sample'      => array(),
		);
	}

	/**
	 * A post's entry.
	 *
	 * @param int      $id    Post ID.
	 * @param string[] $kinds Kinds it is a sample page of.
	 * @return array<string,mixed>
	 */
	private static function post_entry( int $id, array $kinds ): array {
		return array(
			'url'         => (string) get_permalink( $id ),
			'object_type' => 'post',
			'object_id'   => $id,
			'post_type'   => (string) get_post_type( $id ),
			'modified'    => get_post_field( 'post_modified_gmt', $id ),
			'sample'      => $kinds,
		);
	}

	/**
	 * The sample posts, in order, by ID: one a post type with an article type, then the newest product.
	 *
	 * @param int $front Static front page ID, left out.
	 * @return array<int,string[]> Kinds by post ID.
	 */
	private static function sample_posts( int $front ): array {
		$settings = get_option( 'perfschema_settings', array() );
		$types    = is_array( $settings ) && isset( $settings['article_types'] ) && is_array( $settings['article_types'] )
			? array_keys( $settings['article_types'] )
			: array( 'post' );
		$wanted   = array();
		foreach ( $types as $type ) {
			$wanted[] = array( (string) $type, 'article' );
		}
		if ( class_exists( 'WooCommerce' ) ) {
			$wanted[] = array( 'product', 'product' );
		}

		$samples = array();
		foreach ( $wanted as list( $type, $kind ) ) {
			$id = self::newest( $type, $front );
			if ( $id ) {
				$samples[ $id ][] = $kind;
				if ( 'article' === $kind ) {
					$samples[ $id ][] = 'breadcrumb'; // The article sample page is also the post type's breadcrumb sample (SPEC F9).
				}
			}
		}
		return $samples;
	}

	/**
	 * The newest eligible post of a type, or 0.
	 *
	 * @param string $type  Post type.
	 * @param int    $front Static front page ID, left out.
	 */
	private static function newest( string $type, int $front ): int {
		global $wpdb;
		if ( ! in_array( $type, self::types(), true ) ) {
			return 0;
		}
		$where = self::where( array( $front ), array( $type ) );
		return (int) $wpdb->get_var( "SELECT ID FROM {$wpdb->posts} WHERE {$where} ORDER BY post_modified_gmt DESC, ID DESC LIMIT 1" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Conditions are prepared in where().
	}

	/**
	 * Viewable post types except attachments.
	 *
	 * @return string[]
	 */
	public static function types(): array {
		$types = array_filter( array_keys( get_post_types( array( 'public' => true ) ) ), 'is_post_type_viewable' );
		return array_values( array_diff( $types, array( 'attachment' ) ) );
	}

	/**
	 * WooCommerce's shop, cart, checkout and account page IDs; empty without WooCommerce.
	 *
	 * @return int[]
	 */
	private static function woo_pages(): array {
		if ( ! function_exists( 'wc_get_page_id' ) ) {
			return array();
		}
		$ids = array();
		foreach ( array( 'shop', 'cart', 'checkout', 'myaccount' ) as $page ) {
			$ids[] = (int) wc_get_page_id( $page );
		}
		return array_values( array_filter( $ids, static fn( int $id ): bool => $id > 0 ) );
	}

	/**
	 * Whether the inventory could hold this post.
	 *
	 * @param int $id Post ID.
	 */
	private static function eligible( int $id ): bool {
		$post = get_post( $id );
		return $post instanceof \WP_Post
			&& 'publish' === $post->post_status
			&& '' === $post->post_password
			&& in_array( $post->post_type, self::types(), true )
			&& ! in_array( $id, self::woo_pages(), true );
	}

	/**
	 * The WHERE conditions for eligible posts, prepared.
	 *
	 * @param int[]         $exclude Post IDs to leave out besides WooCommerce's pages.
	 * @param string[]|null $types   Post types, or null for every eligible one.
	 */
	private static function where( array $exclude, ?array $types = null ): string {
		global $wpdb;
		$types   = $types ?? self::types();
		$types   = array() === $types ? array( '' ) : $types;
		$marks   = implode( ',', array_fill( 0, count( $types ), '%s' ) );
		$sql     = $wpdb->prepare( "post_status = 'publish' AND post_password = '' AND post_type IN ({$marks})", $types ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders -- Only %s marks are interpolated.
		$exclude = array_values( array_filter( array_map( 'absint', array_merge( $exclude, self::woo_pages() ) ) ) );
		if ( $exclude ) {
			$sql .= ' AND ID NOT IN (' . implode( ',', $exclude ) . ')';
		}
		return $sql;
	}
}
