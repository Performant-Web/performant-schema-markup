<?php
/**
 * The plan for the `social` kind: which card tags other sources print on the sample pages (SPEC F8).
 *
 * @package Performant\SchemaMarkup
 */

namespace Performant\SchemaMarkup;

use Performant\SchemaMarkup\Output\SocialCards;

/**
 * Reads stored rows only: no request, no output.
 */
final class PlanCards {

	/**
	 * The social sample pages of a run: the home page and each article or product sample page.
	 *
	 * @param array<int, array<string, mixed>> $pages Inventory entries.
	 * @return array<int, array{entry: array<string, mixed>, row: array<string, mixed>|null, group: string}>
	 */
	public static function samples( array $pages ): array {
		$out = array();
		foreach ( $pages as $entry ) {
			$entry = (array) $entry;
			$marks = (array) ( $entry['sample'] ?? array() );
			$group = self::group_of( (string) ( $entry['object_type'] ?? '' ), (string) ( $entry['post_type'] ?? '' ) );
			if ( 'home' === ( $entry['object_type'] ?? '' ) || in_array( 'article', $marks, true ) || in_array( 'product', $marks, true ) ) {
				$out[] = array(
					'entry' => $entry,
					'row'   => Pages::get( (string) ( $entry['url'] ?? '' ) ),
					'group' => $group,
				);
			}
		}
		return $out;
	}

	/**
	 * The group of a page: `front`, `product` or its post type.
	 *
	 * @param string $object_type The row's object type.
	 * @param string $post_type   The row's post type.
	 */
	public static function group_of( string $object_type, string $post_type ): string {
		return 'home' === $object_type || '' === $post_type ? 'front' : $post_type;
	}

	/**
	 * The plan for `social` (F4's entry shape; first matching line).
	 *
	 * @param array<int, array<string, mixed>> $samples From samples().
	 * @return array<string, mixed>
	 */
	public static function compute( array $samples ): array {
		$plan = array(
			'plan'       => 'print',
			'reason'     => 'none',
			'sources'    => array(),
			'page'       => array(),
			'post_types' => array(),
			'adds'       => array(),
		);
		$all  = true;
		$any  = false;
		$adds = array();
		foreach ( $samples as $sample ) {
			$bad = PlanRows::unreadable( $sample['row'] );
			if ( null !== $bad ) {
				return array_merge(
					$plan,
					array(
						'plan'   => 'failed',
						'reason' => $bad,
						'page'   => array(
							'url'       => (string) ( $sample['entry']['url'] ?? '' ),
							'object_id' => (int) ( $sample['entry']['object_id'] ?? 0 ),
						),
					)
				);
			}
			$theirs = self::theirs( $sample['row'] );
			$could  = array_keys( self::could( $sample ) );
			$lack   = array_diff( $could, $theirs );
			$all    = $all && array() === $lack;
			$any    = $any || array() !== $theirs;
			$adds   = array_merge( $adds, $lack );
		}
		if ( $all ) {
			return array_merge(
				$plan,
				array(
					'plan'   => 'leave',
					'reason' => 'other',
				)
			);
		}
		if ( $any ) {
			return array_merge(
				$plan,
				array(
					'plan'   => 'complete',
					'reason' => 'known',
					'adds'   => array_values( array_intersect( SocialCards::TAGS, $adds ) ),
				)
			);
		}
		return $plan;
	}

	/**
	 * Store each readable sample page's number; a page that failed keeps what it had.
	 *
	 * @param array<int, array<string, mixed>> $samples From samples().
	 */
	public static function write_numbers( array $samples ): void {
		$old = (array) Settings::get()['cards'];
		$new = array();
		foreach ( $samples as $sample ) {
			$group = (string) $sample['group'];
			if ( null === PlanRows::unreadable( $sample['row'] ) ) {
				$new[ $group ] = self::number( $sample['row'] );
			} elseif ( isset( $old[ $group ] ) ) {
				$new[ $group ] = $old[ $group ];
			}
		}
		Settings::set_cards( $new );
	}

	/**
	 * A single check of a sample page updates its group's number.
	 *
	 * @param array<string, mixed> $row The page's stored row.
	 */
	public static function update_group( array $row ): void {
		if ( null !== PlanRows::unreadable( $row ) ) {
			return;
		}
		$cards = (array) Settings::get()['cards'];
		$cards[ self::group_of( (string) $row['object_type'], (string) $row['post_type'] ) ] = self::number( $row );
		Settings::set_cards( $cards );
	}

	/**
	 * The number of a row: a bit for each card tag no other source prints.
	 *
	 * @param array<string, mixed>|null $row The stored row.
	 */
	private static function number( ?array $row ): int {
		$theirs = self::theirs( $row );
		$number = 0;
		foreach ( SocialCards::TAGS as $bit => $name ) {
			if ( ! in_array( $name, $theirs, true ) ) {
				$number |= 1 << $bit;
			}
		}
		return $number;
	}

	/**
	 * Card tag names a row shows that another source prints.
	 *
	 * @param array<string, mixed>|null $row The stored row.
	 * @return string[]
	 */
	private static function theirs( ?array $row ): array {
		$names = array();
		foreach ( (array) ( $row['detail']['tags'] ?? array() ) as $tag ) {
			if ( empty( $tag['ours'] ) && in_array( $tag['name'] ?? '', SocialCards::TAGS, true ) ) {
				$names[] = (string) $tag['name'];
			}
		}
		return array_values( array_unique( $names ) );
	}

	/**
	 * The tags we could print for a sample page.
	 *
	 * @param array<string, mixed> $sample A sample from samples().
	 * @return array<string,string>
	 */
	private static function could( array $sample ): array {
		$id   = (int) ( $sample['entry']['object_id'] ?? 0 );
		$post = 'front' === $sample['group'] || $id < 1 ? null : get_post( $id );
		return SocialCards::values( (string) $sample['group'], $post instanceof \WP_Post ? $post : null );
	}
}
