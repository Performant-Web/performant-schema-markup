<?php
/**
 * One page from request to stored row, and the single check (SPEC F3).
 *
 * @package Performant\SchemaMarkup
 */

namespace Performant\SchemaMarkup\Check;

use InvalidArgumentException;
use Performant\SchemaMarkup\EventLog;
use Performant\SchemaMarkup\Jobs;
use Performant\SchemaMarkup\Pages;
use Performant\SchemaMarkup\Plan;
use Performant\SchemaMarkup\PlanCards;
use Performant\SchemaMarkup\PlanTrail;
use Performant\SchemaMarkup\Output\SocialCards;
use Performant\SchemaMarkup\Settings;
use WP_Error;

/**
 * Reads a page, produces its findings, sets its status and stores its row.
 */
final class Runner {

	private const DETAIL_MAX   = 32768;
	private const LOCATION_MAX = 200;
	private const REDIRECTS    = array( 301, 302, 307, 308 );

	/**
	 * Check one inventory entry and store its row.
	 *
	 * @param array<string, mixed> $page  An entry of Pages::inventory() or Pages::resolve().
	 * @param string               $token The check token.
	 * @return array<string, mixed> The stored row.
	 */
	public static function check( array $page, string $token ): array {
		$url = (string) ( $page['url'] ?? '' );
		try {
			$answer = Fetcher::fetch( $url, $token );
		} catch ( InvalidArgumentException $e ) {
			$answer = array(
				'code'      => 0,
				'body'      => '',
				'truncated' => false,
				'location'  => '',
				'error'     => 'other',
			);
		}

		$row = array(
			'url'         => $url,
			'url_hash'    => md5( $url ),
			'object_type' => (string) ( $page['object_type'] ?? 'post' ),
			'object_id'   => (int) ( $page['object_id'] ?? 0 ),
			'post_type'   => (string) ( $page['post_type'] ?? '' ),
			'modified'    => $page['modified'] ?? null,
			'checked'     => gmdate( 'Y-m-d H:i:s' ),
			'stale'       => 0,
		);
		$row = array_merge( $row, 200 === $answer['code'] ? self::read( $answer, $row, self::sample_kinds( $page ) ) : self::failed( $answer, $row['object_id'] ) );

		Pages::save( $row );
		return $row;
	}

	/**
	 * Check the page an address stands for, with a new token.
	 *
	 * @param string $address What was typed or pressed.
	 * @return array<string, mixed>|WP_Error The stored row, or why it was refused.
	 */
	public static function single( string $address ) {
		if ( ! empty( Jobs::status( 'check' )['running'] ) ) {
			return new WP_Error( 'perfschema_busy', __( 'A check is already running. Try again when it has finished.', 'performant-schema-markup' ), array( 'status' => 409 ) );
		}
		$page = Pages::resolve( $address );
		if ( null === $page ) {
			return new WP_Error( 'perfschema_not_a_page', __( "That address isn't a published page of this site.", 'performant-schema-markup' ), array( 'status' => 400 ) );
		}
		$row = self::check( $page, Fetcher::new_token() );
		foreach ( array_intersect( self::sample_kinds( $page ), Settings::KINDS ) as $kind ) {
			// The page just read is now the sample of its type, so its answer counts (SPEC F4).
			Plan::add_sample( $kind, $row['url'], $row['post_type'] );
			if ( 'social' === $kind ) {
				PlanCards::update_group( $row );
			}
			Plan::recompute_left_out( $kind );
		}
		return $row;
	}

	/**
	 * The kinds a page is a sample page of: the home page for `organization`, else its `sample` list.
	 *
	 * @param array<string, mixed> $page An inventory entry.
	 * @return string[]
	 */
	private static function sample_kinds( array $page ): array {
		if ( 'home' === ( $page['object_type'] ?? '' ) ) {
			return array( 'organization', 'social' );
		}
		$kinds = array_values( array_map( 'strval', (array) ( $page['sample'] ?? array() ) ) );
		// The article and product sample pages are also the social sample pages (SPEC F8).
		return array_intersect( $kinds, array( 'article', 'product' ) ) ? array_merge( $kinds, array( 'social' ) ) : $kinds;
	}

	/**
	 * Whether each shown property of what we would print for a sample page is on the page (SPEC F4).
	 *
	 * @param string[]             $kinds Kinds the page is a sample page of.
	 * @param array<string, mixed> $row   The row so far: its post ID, post type and object type.
	 * @param array<string, mixed> $page  Extractor::extract()'s result.
	 * @return array<string, array<string, string>>
	 */
	private static function shown( array $kinds, array $row, array $page ): array {
		$out = array();
		$id  = (int) $row['object_id'];
		foreach ( $kinds as $kind ) {
			if ( 'social' === $kind ) {
				$out[ $kind ] = self::shown_cards( $row, $page );
				continue;
			}
			$item       = Plan::ours_for( $kind, $id );
			$properties = 'product' === $kind ? array( 'brand' ) : Rules::SHOWN[ $kind ];
			if ( 'organization' === $kind ) {
				// Our home item is a Local business when a type is set (F10).
				$properties = array_merge( $properties, array_intersect( array( 'priceRange', 'openingHoursSpecification' ), array_keys( $item ) ) );
			}
			foreach ( $properties as $property ) {
				$value = $item[ $property ] ?? null;
				if ( null === $value || '' === $value || array() === $value ) {
					$out[ $kind ][ $property ] = 'no_value';
				} else {
					$out[ $kind ][ $property ] = Visible::is_shown( $property, $value, (string) $page['text'], (array) $page['images'] ) ? 'shown' : 'not_shown';
				}
			}
		}
		return $out;
	}

	/**
	 * Whether each card tag we could print for a sample page that shows text or an image is on the page (SPEC F8).
	 *
	 * @param array<string, mixed> $row  The row so far.
	 * @param array<string, mixed> $page Extractor::extract()'s result.
	 * @return array<string, string>
	 */
	private static function shown_cards( array $row, array $page ): array {
		$group = PlanCards::group_of( (string) $row['object_type'], (string) $row['post_type'] );
		$post  = 'front' === $group ? null : get_post( (int) $row['object_id'] );
		$tags  = SocialCards::values( $group, $post instanceof \WP_Post ? $post : null );
		$out   = array();
		foreach ( Rules::SHOWN['social'] as $name ) {
			$property = false !== strpos( $name, 'image' ) ? 'image' : 'headline';
			if ( ! isset( $tags[ $name ] ) ) {
				$out[ $name ] = 'no_value';
			} else {
				$out[ $name ] = Visible::is_shown( $property, $tags[ $name ], (string) $page['text'], (array) $page['images'] ) ? 'shown' : 'not_shown';
			}
		}
		return $out;
	}

	/**
	 * Status, counts and detail of a page that answered 200.
	 *
	 * @param array<string, mixed> $answer Fetcher::fetch()'s result.
	 * @param array<string, mixed> $row    The row so far.
	 * @param string[]             $kinds  Kinds the page is a sample page of.
	 * @return array<string, mixed>
	 */
	private static function read( array $answer, array $row, array $kinds ): array {
		$page    = Extractor::extract( (string) $answer['body'], ! empty( $answer['truncated'] ) );
		$is_term = 'term' === $row['object_type']; // An archive has no post: no `missing_item`, and `duplicate` as for a page without one (F12).
		$result  = Validator::page(
			$page,
			array(
				'object_id'  => $is_term ? 0 : $row['object_id'],
				'is_product' => ! $is_term && 'product' === $row['post_type'] && class_exists( 'WooCommerce' ),
				'today'      => current_time( 'Y-m-d' ),
				'is_sample'  => 'home' === $row['object_type'] || array() !== $kinds,
			)
		);
		$result  = self::with_cards( $result, $page );
		$detail  = array(
			'items'       => array_map( array( self::class, 'item_detail' ), $page['items'] ),
			'tags'        => array_map(
				static fn( array $tag ): array => array(
					'name' => $tag['name'],
					'ours' => $tag['ours'],
				),
				array_slice( $page['tags'], 0, 40 )
			),
			'findings'    => $result['findings'],
			'notes'       => $page['notes'],
			'marker'      => $page['marker'],
			'not_checked' => $result['not_checked'],
		);

		$known = array_values( array_diff( array_intersect( $kinds, Settings::KINDS ), array( 'breadcrumb' ) ) ); // A trail's answer is `trail_match`, not a shown property (F9).
		if ( array() !== $known ) {
			$detail['shown'] = self::shown( $known, $row, $page );
		}
		if ( in_array( 'breadcrumb', $kinds, true ) ) {
			// Names are used for the match only and are not stored (SPEC F9).
			$names                 = Trail::read( (string) $answer['body'] );
			$detail['trail_shown'] = Trail::shown( $names, (string) get_bloginfo( 'name' ) );
			$post                  = get_post( (int) $row['object_id'] );
			// A deleted post has no trail_match: its type is not ready and nothing is left out until a live sample decides (F9).
			if ( 'none' !== $detail['trail_shown'] && $post instanceof \WP_Post ) {
				$detail['trail_match'] = PlanTrail::matches( $post, $names );
			}
		}
		return array(
			'status'   => $result['status'],
			'severity' => $result['severity'],
			'errors'   => $result['errors'],
			'warnings' => $result['warnings'],
			'kinds'    => $result['kinds'],
			'detail'   => self::fit( $detail ),
		);
	}

	/**
	 * Add the card findings after the validator's and score all of them together (SPEC F8).
	 *
	 * @param array<string, mixed> $result Validator::page()'s result.
	 * @param array<string, mixed> $page   Extractor::extract()'s result.
	 * @return array<string, mixed> The result with the card findings and the new status, severity and counts.
	 */
	private static function with_cards( array $result, array $page ): array {
		$cards = Cards::findings( $page['tags'], $page );
		if ( array() === $cards ) {
			return $result;
		}
		$result['findings'] = array_merge( $result['findings'], $cards );
		return array_merge( $result, Validator::rescore( $result['findings'], (string) $result['kinds'], 'none' ) );
	}

	/**
	 * What the row keeps of an item: names, not values.
	 *
	 * @param array<string, mixed> $item An extracted item.
	 * @return array<string, mixed>
	 */
	private static function item_detail( array $item ): array {
		$data = is_array( $item['data'] ?? null ) ? $item['data'] : array();
		return array(
			'types'      => $item['types'] ?? array(),
			'id'         => $item['id'] ?? '',
			'source'     => $item['source'] ?? '',
			'kind'       => $item['kind'] ?? '',
			'properties' => array_map( 'strval', array_keys( $data ) ),
		);
	}

	/**
	 * The columns of a page that could not be checked, and its event-log entry.
	 *
	 * @param array<string, mixed> $answer    Fetcher::fetch()'s result.
	 * @param int                  $object_id The post ID, 0 for the home page.
	 * @return array<string, mixed>
	 */
	private static function failed( array $answer, int $object_id ): array {
		$code   = (int) $answer['code'];
		$error  = 0 === $code ? ( '' === $answer['error'] ? 'other' : (string) $answer['error'] ) : '';
		$reason = array(
			'code'  => $code,
			'error' => $error,
		);
		if ( in_array( $code, self::REDIRECTS, true ) ) {
			$reason['location'] = mb_substr( (string) $answer['location'], 0, self::LOCATION_MAX );
		}

		$log = array( 'post_id' => $object_id );
		if ( '' === $error ) {
			$log['code'] = $code;
		} else {
			$log['error'] = $error;
		}
		EventLog::add( 'check_failed', $log );

		return array(
			'status'   => 'failed',
			'severity' => Rules::SEVERITY['failed'],
			'errors'   => 0,
			'warnings' => 0,
			'kinds'    => '',
			'detail'   => array(
				'items'       => array(),
				'findings'    => array(),
				'notes'       => array(),
				'marker'      => array(),
				'not_checked' => array(),
				'failed'      => $reason,
			),
		);
	}

	/**
	 * Keep the encoded detail within 32 KB: property lists go first, last item backward, then trailing findings.
	 *
	 * @param array<string, mixed> $detail The full detail.
	 * @return array<string, mixed>
	 */
	public static function fit( array $detail ): array {
		if ( self::fits( $detail ) ) {
			return $detail;
		}
		for ( $i = count( $detail['items'] ) - 1; $i >= 0; $i-- ) {
			unset( $detail['items'][ $i ]['properties'] );
			if ( self::fits( $detail ) ) {
				return $detail;
			}
		}
		unset( $detail['tags'] );
		if ( self::fits( $detail ) ) {
			return $detail;
		}
		$detail['notes'][] = 'detail_cut';
		while ( array() !== $detail['findings'] && ! self::fits( $detail ) ) {
			array_pop( $detail['findings'] );
		}
		return $detail;
	}

	/**
	 * Whether the detail's JSON is within the limit.
	 *
	 * @param array<string, mixed> $detail The detail.
	 */
	private static function fits( array $detail ): bool {
		return strlen( (string) wp_json_encode( $detail ) ) <= self::DETAIL_MAX;
	}
}
