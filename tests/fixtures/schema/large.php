<?php
/**
 * The large fixture (SPEC §10, §12; nightly only): 2,100 published posts and a trimmed table of 500 rows.
 * Copied into mu-plugins by tests/e2e/large.spec.ts, which also calls the functions through `wp eval`.
 * Loaded as a mu-plugin it only raises the cap to 2,000 (the `perfschema_max_urls` filter). tests/ never ships.
 *
 * @package Performant\SchemaMarkup
 */

add_filter(
	'perfschema_max_urls', // phpcs:ignore WordPress.NamingConventions.ValidHookName -- Our own prefix.
	static fn() => 2000,
	PHP_INT_MAX
);

/**
 * Make 2,100 published posts without images, each marked with the `_perfschema_large` meta.
 *
 * @return int Posts made.
 */
function perfschema_large_seed(): int {
	perfschema_large_clear();
	wp_defer_term_counting( true );
	$made = 0;
	for ( $i = 1; $i <= 2100; $i++ ) {
		$id = wp_insert_post(
			array(
				'post_title'   => "Large fixture post {$i}",
				'post_content' => 'Large fixture text.',
				'post_status'  => 'publish',
				'post_type'    => 'post',
			)
		);
		if ( $id && ! is_wp_error( $id ) ) {
			add_post_meta( $id, '_perfschema_large', '1', true );
			++$made;
		}
	}
	wp_defer_term_counting( false );
	return $made;
}

/**
 * Remove the seeded posts.
 */
function perfschema_large_clear(): void {
	$ids = get_posts(
		array(
			'post_type'      => 'post',
			'post_status'    => 'any',
			'meta_key'       => '_perfschema_large', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- A test fixture.
			'posts_per_page' => -1,
			'fields'         => 'ids',
		)
	);
	foreach ( $ids as $id ) {
		wp_delete_post( (int) $id, true );
	}
}

/**
 * Keep 500 stored rows, the rest of the table dropped.
 *
 * @return int Rows left.
 */
function perfschema_large_trim(): int {
	global $wpdb;
	$table  = Performant\SchemaMarkup\Lifecycle::table();
	$hashes = $wpdb->get_col( "SELECT url_hash FROM {$table} ORDER BY id ASC LIMIT 500" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Our table.
	Performant\SchemaMarkup\Pages::delete_not_in( $hashes );
	return (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$table}" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Our table.
}
