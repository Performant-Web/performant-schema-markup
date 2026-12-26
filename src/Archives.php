<?php
/**
 * Term archives in the pages inventory (SPEC §8 F12): the terms, their entry, the single check of an address and the staleness hooks.
 *
 * @package Performant\SchemaMarkup
 */

namespace Performant\SchemaMarkup;

/**
 * Part of `Pages`' job, in its own file to keep that one short. Everything here returns before any query while `check_archives` is off.
 */
final class Archives {

	private const DEFAULT_CAP = 50;

	/**
	 * Term-taxonomy IDs whose rows await their stale mark (the old and new terms of a saved post).
	 *
	 * @var int[]
	 */
	private static array $pending = array();

	/**
	 * Whether archive pages are in the check. The settings option is autoloaded: no query.
	 */
	public static function enabled(): bool {
		return 1 === (int) Settings::get()['check_archives'];
	}

	/**
	 * The most archives the check holds.
	 */
	public static function cap(): int {
		return max( 0, (int) apply_filters( 'perfschema_max_archives', self::DEFAULT_CAP ) ); // phpcs:ignore WordPress.NamingConventions.ValidHookName -- Our own prefix.
	}

	/**
	 * The eligible terms' entries, most eligible posts first, then the lower term ID; at most the archive cap.
	 *
	 * @return array<int,array<string,mixed>>
	 */
	public static function entries(): array {
		$cap = self::cap();
		if ( ! self::enabled() || $cap <= 0 ) {
			return array();
		}
		$rows = self::query( '', $cap );
		if ( array() === $rows ) {
			return array();
		}
		_prime_term_caches( array_map( static fn( $row ): int => (int) $row->term_id, $rows ), false );
		$entries = array();
		foreach ( $rows as $row ) {
			$entry = self::entry( (int) $row->term_id, (string) $row->taxonomy, (string) $row->modified );
			if ( null !== $entry ) {
				$entries[] = $entry;
			}
		}
		return $entries;
	}

	/**
	 * The entry an address stands for: an array, null when it is no term archive, false when it is one the check refuses (a later page of it).
	 *
	 * @param string $address What was typed.
	 * @return array<string,mixed>|false|null
	 */
	public static function resolve( string $address ) {
		$taxonomies = self::taxonomies();
		if ( ! self::enabled() || array() === $taxonomies || array() === Pages::types() ) {
			return null;
		}
		$parts = wp_parse_url( trim( (string) preg_replace( '/#.*$/s', '', $address ) ) );
		$query = array();
		wp_parse_str( (string) ( $parts['query'] ?? '' ), $query );
		$path = (string) ( $parts['path'] ?? '' );
		$slug = urldecode( basename( rtrim( $path, '/' ) ) );

		foreach ( self::candidates( $taxonomies, $slug, $query ) as $term ) {
			$link = get_term_link( $term );
			if ( ! is_string( $link ) || ! self::same( $address, $link ) ) {
				continue;
			}
			$rows = self::query( ' AND tt.term_id = ' . (int) $term->term_id . ' AND tt.taxonomy = ' . self::quote( $term->taxonomy ), 1 );
			if ( array() === $rows ) {
				return null;
			}
			if ( isset( $query['paged'] ) || preg_match( '#/page/\d+#', $path ) ) {
				return false;
			}
			return self::entry( (int) $term->term_id, $term->taxonomy, (string) $rows[0]->modified );
		}
		// A later page of an archive: the same address without its page marker is an archive.
		$unpaged = (string) preg_replace( '#/page/\d+/?#', '/', (string) preg_replace( '/([?&])paged=\d*&?/', '$1', $address ) );
		return $unpaged !== $address && is_array( self::resolve( $unpaged ) ) ? false : null;
	}

	/**
	 * A term was edited: its row is stale.
	 *
	 * @param int $term_id The term.
	 */
	public static function on_edited_term( $term_id ): void {
		if ( self::enabled() ) {
			self::write( 'UPDATE {table} SET stale = 1', (int) $term_id );
		}
	}

	/**
	 * A term was deleted: its row goes.
	 *
	 * @param int $term_id The term.
	 */
	public static function on_delete_term( $term_id ): void {
		if ( self::enabled() ) {
			self::write( 'DELETE FROM {table}', (int) $term_id );
		}
	}

	/**
	 * A post's terms changed: remember the old and new term-taxonomy IDs, written with the post's save or on shutdown.
	 *
	 * @param int    $object_id  Post ID.
	 * @param mixed  $terms      Unused.
	 * @param int[]  $tt_ids     New term-taxonomy IDs.
	 * @param string $taxonomy   Unused.
	 * @param bool   $append     Unused.
	 * @param int[]  $old_tt_ids Old term-taxonomy IDs.
	 */
	public static function on_set_object_terms( $object_id, $terms = null, $tt_ids = array(), $taxonomy = '', $append = false, $old_tt_ids = array() ): void {
		if ( ! self::enabled() || 'publish' !== get_post_status( (int) $object_id ) ) {
			return;
		}
		$ids = array_merge( (array) $tt_ids, (array) $old_tt_ids );
		$new = array_values( array_diff( array_unique( array_filter( array_map( 'absint', $ids ) ) ), self::$pending ) );
		if ( array() === $new ) {
			return;
		}
		if ( array() === self::$pending ) {
			add_action( 'shutdown', array( self::class, 'flush' ) );
		}
		self::$pending = array_merge( self::$pending, $new );
	}

	/**
	 * The condition that marks the term rows of the remembered terms stale, to fold into another UPDATE; clears the list.
	 */
	public static function take_pending_condition(): string {
		if ( array() === self::$pending ) {
			return '';
		}
		$ids           = implode( ',', self::$pending );
		self::$pending = array();
		global $wpdb;
		return " OR (object_type = 'term' AND object_id IN (SELECT term_id FROM {$wpdb->term_taxonomy} WHERE term_taxonomy_id IN ({$ids})))";
	}

	/**
	 * Write the remembered terms' stale mark in one query (when no post save took them).
	 */
	public static function flush(): void {
		$condition = self::take_pending_condition();
		if ( '' === $condition ) {
			return;
		}
		global $wpdb;
		$table    = Lifecycle::table();
		$suppress = $wpdb->suppress_errors( true );
		$wpdb->query( "UPDATE {$table} SET stale = 1 WHERE 0 = 1{$condition}" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Our table; the IDs are integers.
		$wpdb->suppress_errors( $suppress );
	}

	/**
	 * Public, publicly queryable taxonomy names.
	 *
	 * @return string[]
	 */
	private static function taxonomies(): array {
		return array_values(
			get_taxonomies(
				array(
					'public'             => true,
					'publicly_queryable' => true,
				)
			)
		);
	}

	/**
	 * The terms an address could be: by its last path segment as a slug, or by `cat`, `tag` or a taxonomy's query variable.
	 *
	 * @param string[]                $taxonomies Eligible taxonomies.
	 * @param string                  $slug       Last path segment.
	 * @param array<int|string,mixed> $query      The address's query arguments.
	 * @return \WP_Term[]
	 */
	private static function candidates( array $taxonomies, string $slug, array $query ): array {
		$found = array();
		$look  = static function ( string $taxonomy, $value ) use ( &$found, $taxonomies ): void {
			if ( ! is_scalar( $value ) || '' === (string) $value || ! in_array( $taxonomy, $taxonomies, true ) ) {
				return;
			}
			$term = ctype_digit( (string) $value ) ? get_term( (int) $value, $taxonomy ) : get_term_by( 'slug', (string) $value, $taxonomy );
			if ( $term instanceof \WP_Term ) {
				$found[ $term->term_id ] = $term;
			}
		};
		if ( '' !== $slug ) {
			$terms = get_terms(
				array(
					'taxonomy'   => $taxonomies,
					'slug'       => $slug,
					'hide_empty' => false,
				)
			);
			foreach ( is_array( $terms ) ? $terms : array() as $term ) {
				$found[ $term->term_id ] = $term;
			}
		}
		$look( 'category', $query['cat'] ?? null );
		$look( 'post_tag', $query['tag'] ?? null );
		foreach ( $taxonomies as $taxonomy ) {
			$var = get_taxonomy( $taxonomy )->query_var ?? false;
			if ( is_string( $var ) && '' !== $var ) {
				$look( $taxonomy, $query[ $var ] ?? null );
			}
		}
		return array_values( $found );
	}

	/**
	 * Whether a typed address is a term's link: scheme, a trailing slash, a fragment, a page number and extra query arguments ignored.
	 *
	 * @param string $address What was typed.
	 * @param string $link    The term's link.
	 */
	private static function same( string $address, string $link ): bool {
		$parse = static function ( string $url ): array {
			$parts = (array) wp_parse_url( trim( (string) preg_replace( '/#.*$/s', '', $url ) ) );
			$args  = array();
			wp_parse_str( (string) ( $parts['query'] ?? '' ), $args );
			$path = strtolower( rtrim( (string) preg_replace( '#/page/\d+/?$#', '', (string) ( $parts['path'] ?? '' ) ), '/' ) );
			return array( strtolower( (string) ( $parts['host'] ?? '' ) ) . $path, $args );
		};

		$strings = static function ( array $args ): array {
			$out = array();
			foreach ( $args as $key => $value ) {
				if ( is_scalar( $value ) ) {
					$out[ $key ] = (string) $value;
				}
			}
			return $out;
		};

		list( $want, $needed ) = $parse( $link );
		list( $have, $given )  = $parse( $address );
		$needed                = $strings( $needed );
		return $want === $have && array_intersect_assoc( $needed, $strings( $given ) ) === $needed;
	}

	/**
	 * A term's entry, or null when it has no link.
	 *
	 * @param int    $term_id  Term ID.
	 * @param string $taxonomy Taxonomy name.
	 * @param string $modified Newest eligible post's modified time (GMT).
	 * @return array<string,mixed>|null
	 */
	private static function entry( int $term_id, string $taxonomy, string $modified ): ?array {
		$link = get_term_link( $term_id, $taxonomy );
		if ( ! is_string( $link ) || '' === $link ) {
			return null;
		}
		return array(
			'url'         => $link,
			'object_type' => 'term',
			'object_id'   => $term_id,
			'post_type'   => $taxonomy,
			'modified'    => $modified,
			'sample'      => array(),
		);
	}

	/**
	 * The eligible terms in one query, most eligible posts first.
	 *
	 * @param string $extra Extra, already prepared conditions.
	 * @param int    $limit Most rows.
	 * @return array<int,\stdClass&object{term_id:string,taxonomy:string,modified:string}>
	 */
	private static function query( string $extra, int $limit ): array {
		global $wpdb;
		$taxonomies = self::taxonomies();
		$types      = Pages::types();
		if ( array() === $taxonomies || array() === $types ) {
			return array();
		}
		$tax_in  = implode( ',', array_map( array( self::class, 'quote' ), $taxonomies ) );
		$type_in = implode( ',', array_map( array( self::class, 'quote' ), $types ) );
		$sql     = "SELECT tt.term_id, tt.taxonomy, COUNT(DISTINCT p.ID) AS posts, MAX(p.post_modified_gmt) AS modified
			FROM {$wpdb->term_taxonomy} tt
			JOIN {$wpdb->term_relationships} tr ON tr.term_taxonomy_id = tt.term_taxonomy_id
			JOIN {$wpdb->posts} p ON p.ID = tr.object_id
			WHERE tt.taxonomy IN ({$tax_in}) AND p.post_status = 'publish' AND p.post_password = '' AND p.post_type IN ({$type_in}){$extra}
			GROUP BY tt.term_taxonomy_id
			ORDER BY posts DESC, tt.term_id ASC
			LIMIT " . (int) $limit;
		return (array) $wpdb->get_results( $sql ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared -- Names are quoted by quote(); the rest are integers.
	}

	/**
	 * A quoted, escaped string for a query built here.
	 *
	 * @param string $value The string.
	 */
	public static function quote( string $value ): string {
		return "'" . esc_sql( $value ) . "'";
	}

	/**
	 * Run one of our own writes on a term's row, silently.
	 *
	 * @param string $sql  An `UPDATE {table} SET …` or `DELETE FROM {table}` statement; the term's condition is added.
	 * @param int    $term Term ID.
	 */
	private static function write( string $sql, int $term ): void {
		global $wpdb;
		$sql      = str_replace( '{table}', Lifecycle::table(), $sql ) . " WHERE object_type = 'term' AND object_id = " . $term;
		$suppress = $wpdb->suppress_errors( true );
		$wpdb->query( $sql ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared -- Our table; the ID is an integer.
		$wpdb->suppress_errors( $suppress );
	}
}
