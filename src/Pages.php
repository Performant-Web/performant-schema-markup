<?php
/**
 * The pages inventory, address resolving and the pages table's rows (SPEC §8 F3, §9).
 *
 * @package Performant\SchemaMarkup
 */

namespace Performant\SchemaMarkup;

/**
 * Decides which pages a check holds and stores their rows. No method here makes an HTTP request or throws.
 */
final class Pages {

	public const STATUSES     = array( 'failed', 'error', 'warning', 'unknown', 'none', 'ok' );
	public const PER_PAGE     = 20;
	private const DEFAULT_CAP = 500;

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

		$where = self::where( array( $front ) );
		$count = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->posts} WHERE {$where}" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Conditions are prepared in where().

		return array(
			'pages' => $pages,
			'total' => 1 + $count,
		);
	}

	/**
	 * The inventory entry an address stands for, or null when the inventory could not hold it.
	 *
	 * @param string $address What was typed.
	 * @return array<string,mixed>|null
	 */
	public static function resolve( string $address ): ?array {
		$bare = (string) preg_replace( '/[?#].*$/s', '', trim( $address ) );
		$norm = static fn( string $u ): string => rtrim( (string) preg_replace( '#^https?://#i', '', $u ), '/' );
		if ( '' !== $bare && strtolower( $norm( $bare ) ) === strtolower( $norm( home_url( '/' ) ) ) ) {
			return self::home_entry();
		}

		$id = (int) url_to_postid( trim( (string) preg_replace( '/#.*$/s', '', $address ) ) );
		if ( $id <= 0 || ! self::eligible( $id ) ) {
			return null;
		}
		if ( self::front_page_id() === $id ) {
			return self::home_entry();
		}
		return self::post_entry( $id, array() );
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
	 * @param array{status?:string,post_type?:string,page?:int} $args Filters; unknown values are the caller's to refuse.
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
	 * Rows per status, every status present.
	 *
	 * @return array<string,int>
	 */
	public static function counts(): array {
		global $wpdb;
		$table  = Lifecycle::table();
		$counts = array_fill_keys( self::STATUSES, 0 );
		$rows   = $wpdb->get_results( "SELECT status, COUNT(*) AS n FROM {$table} GROUP BY status" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Our table.
		foreach ( (array) $rows as $row ) {
			if ( isset( $counts[ $row->status ] ) ) {
				$counts[ $row->status ] = (int) $row->n;
			}
		}
		return $counts;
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
	private static function types(): array {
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
