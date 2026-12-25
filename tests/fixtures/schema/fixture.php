<?php
/**
 * The product fixture site's content (SPEC §12): 6 posts, 2 pages and, with WooCommerce, 3 products.
 * Repeatable: every run removes what the last one made and creates it again.
 *
 * @package Performant\SchemaMarkup
 */

/**
 * Seed the fixture content.
 *
 * @return array<string, mixed> The IDs made, by role; 'woocommerce' says whether products were made.
 */
function schemalab_seed(): array {
	schemalab_clear();

	$author_id = schemalab_author();
	$posts     = array();
	for ( $i = 0; $i < 6; $i++ ) {
		// Oldest first, one day apart; the newest is created last. The oldest has no image.
		$id = schemalab_insert( 'post', "Fixture post {$i}", 5 - $i, $author_id );
		if ( $i > 0 ) {
			$large = 5 === $i;
			set_post_thumbnail( $id, schemalab_image( $id, $large ? 3000 : 1200, $large ? 2000 : 800 ) );
		}
		$posts[] = $id;
	}

	$pages = array(
		schemalab_insert( 'page', 'Fixture page one', 1, $author_id ),
		schemalab_insert( 'page', 'Fixture page two', 0, $author_id ),
	);

	$products = class_exists( 'WooCommerce' ) ? schemalab_products( $author_id ) : array();

	update_option( 'show_on_front', 'posts' );
	update_option( 'page_on_front', 0 );

	$settings                 = get_option( 'schemalab_settings', array() );
	$settings                 = is_array( $settings ) ? $settings : array();
	$settings['footer_phone'] = '+1 (416) 555-0100';
	update_option( 'schemalab_settings', $settings );

	return array(
		'author'      => $author_id,
		'posts'       => $posts,
		'pages'       => $pages,
		'products'    => $products,
		'woocommerce' => array() !== $products,
	);
}

/**
 * Delete the posts, pages, products and images of an earlier run, keeping WooCommerce's pages and the privacy draft.
 */
function schemalab_clear(): void {
	$keep = array( (int) get_option( 'wp_page_for_privacy_policy' ) );
	if ( function_exists( 'wc_get_page_id' ) ) {
		foreach ( array( 'shop', 'cart', 'checkout', 'myaccount' ) as $page ) {
			$keep[] = (int) wc_get_page_id( $page );
		}
	}

	$ids = get_posts(
		array(
			'post_type'        => array( 'post', 'page', 'product' ),
			'post_status'      => array( 'publish', 'future', 'draft', 'pending', 'private', 'trash', 'auto-draft' ),
			'numberposts'      => -1,
			'fields'           => 'ids',
			'post__not_in'     => $keep, // phpcs:ignore WordPressVIPMinimum.Performance.WPQueryParams.PostNotIn_post__not_in
			'suppress_filters' => true,
		)
	);
	$ids = array_merge(
		$ids,
		get_posts(
			array(
				'post_type'   => 'attachment',
				'post_status' => 'any',
				'numberposts' => -1,
				'fields'      => 'ids',
				'meta_key'    => '_schemalab_fixture', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
			)
		)
	);
	foreach ( $ids as $id ) {
		wp_delete_post( (int) $id, true );
	}
}

/**
 * The fixture author, "Avery Lab".
 *
 * @return int User ID.
 */
function schemalab_author(): int {
	$user = get_user_by( 'login', 'averylab' );
	if ( $user ) {
		return $user->ID;
	}
	$id = wp_insert_user(
		array(
			'user_login'   => 'averylab',
			'user_pass'    => wp_generate_password( 24 ),
			'user_email'   => 'averylab@example.com',
			'display_name' => 'Avery Lab',
			'role'         => 'author',
		)
	);
	return is_wp_error( $id ) ? 0 : $id;
}

/**
 * Insert a published post of any type, dated some days ago (its modified date follows).
 *
 * @param string $type     Post type.
 * @param string $title    Title.
 * @param int    $days_ago Days before now.
 * @param int    $author   Author ID.
 * @return int Post ID.
 */
function schemalab_insert( string $type, string $title, int $days_ago, int $author ): int {
	$time = time() - $days_ago * DAY_IN_SECONDS;
	$id   = wp_insert_post(
		array(
			'post_type'     => $type,
			'post_status'   => 'publish',
			'post_title'    => $title,
			'post_content'  => "A short description for {$title}, written for the fixture site.",
			'post_author'   => $author,
			'post_date'     => wp_date( 'Y-m-d H:i:s', $time ),
			'post_date_gmt' => gmdate( 'Y-m-d H:i:s', $time ),
		)
	);
	return is_wp_error( $id ) ? 0 : $id;
}

/**
 * The three products: no price or rating, a price without an image, and price, image and brand.
 *
 * @param int $author Author ID.
 * @return int[] Product IDs, oldest first.
 */
function schemalab_products( int $author ): array {
	$none  = schemalab_insert( 'product', 'Fixture product without a price', 2, $author );
	$plain = schemalab_insert( 'product', 'Fixture product without an image', 1, $author );
	$full  = schemalab_insert( 'product', 'Fixture product with everything by Northwind', 0, $author );

	update_post_meta( $plain, '_regular_price', '19.00' );
	update_post_meta( $plain, '_price', '19.00' );
	update_post_meta( $full, '_regular_price', '24.00' );
	update_post_meta( $full, '_price', '24.00' );
	set_post_thumbnail( $full, schemalab_image( $full, 1200, 800 ) );
	if ( taxonomy_exists( 'product_brand' ) ) {
		wp_set_object_terms( $full, 'Northwind', 'product_brand' );
		// The brand must be visible to readers (SPEC §6.3). The title is the one text every theme prints, so it names the brand too.
		wp_update_post(
			array(
				'ID'           => $full,
				'post_content' => 'A short description for Fixture product with everything by Northwind, made by Northwind.',
				'post_excerpt' => 'Made by Northwind.',
			)
		);
	}
	return array( $none, $plain, $full );
}

/**
 * Draw a JPEG with GD and attach it to a post.
 *
 * @param int $post_id Parent post.
 * @param int $width   Pixels.
 * @param int $height  Pixels.
 * @return int Attachment ID.
 */
function schemalab_image( int $post_id, int $width, int $height ): int {
	require_once ABSPATH . 'wp-admin/includes/image.php';

	$canvas = imagecreatetruecolor( $width, $height );
	imagefilledrectangle( $canvas, 0, 0, $width, $height, imagecolorallocate( $canvas, 40 + $post_id % 150, 90, 160 ) );
	imagefilledellipse( $canvas, (int) ( $width / 2 ), (int) ( $height / 2 ), (int) ( $height / 2 ), (int) ( $height / 2 ), imagecolorallocate( $canvas, 240, 240, 240 ) );
	ob_start();
	imagejpeg( $canvas, null, 80 );
	$bytes = (string) ob_get_clean();
	imagedestroy( $canvas );

	$upload = wp_upload_bits( "schemalab-{$post_id}-{$width}x{$height}.jpg", null, $bytes );
	$id     = wp_insert_attachment(
		array(
			'post_mime_type' => 'image/jpeg',
			'post_title'     => "Fixture image {$post_id}",
			'post_status'    => 'inherit',
		),
		$upload['file'],
		$post_id
	);
	update_post_meta( $id, '_schemalab_fixture', '1' );
	wp_update_attachment_metadata( $id, wp_generate_attachment_metadata( $id, $upload['file'] ) );
	return $id;
}
