<?php
/**
 * The rows of the plan: what each kind's sample pages say, first matching row wins (SPEC F4).
 *
 * @package Performant\SchemaMarkup
 */

namespace Performant\SchemaMarkup;

use Performant\SchemaMarkup\Check\Rules;

/**
 * Reads stored rows only: no request, no output.
 */
final class PlanRows {

	private const KNOWN = array( 'yoast', 'rankmath', 'woocommerce' );

	/**
	 * The run's sample pages of a kind, each with its stored row (null when there is none).
	 *
	 * @param string                           $kind  Kind slug.
	 * @param array<int, array<string, mixed>> $pages Inventory entries.
	 * @return array<int, array{entry: array<string, mixed>, row: array<string, mixed>|null}>
	 */
	public static function samples( string $kind, array $pages ): array {
		$out = array();
		foreach ( $pages as $entry ) {
			$entry  = (array) $entry;
			$sample = 'organization' === $kind ? 'home' === ( $entry['object_type'] ?? '' ) : in_array( $kind, (array) ( $entry['sample'] ?? array() ), true );
			if ( $sample ) {
				$out[] = array(
					'entry' => $entry,
					'row'   => Pages::get( (string) ( $entry['url'] ?? '' ) ),
				);
			}
		}
		return $out;
	}

	/**
	 * The plan for one kind (SPEC F4 table: first matching row).
	 *
	 * @param string                           $kind    Kind slug.
	 * @param array<int, array<string, mixed>> $samples From samples().
	 * @return array<string, mixed>
	 */
	public static function compute( string $kind, array $samples ): array {
		$plan = array(
			'plan'       => 'print',
			'reason'     => 'none',
			'sources'    => array(),
			'page'       => array(),
			'post_types' => array(),
			'adds'       => array(),
		);
		$na   = self::not_applicable( $kind, $samples );
		if ( null !== $na ) {
			return array_merge( $plan, $na, array( 'plan' => 'na' ) );
		}
		$scan = self::scan( $kind, $samples );
		if ( null !== $scan['other'] ) {
			return array_merge(
				$plan,
				array(
					'plan'   => 'leave',
					'reason' => 'other',
					'page'   => $scan['other'],
				)
			);
		}
		if ( null !== $scan['failed'] ) {
			return array_merge( $plan, $scan['failed'] );
		}
		return array_merge( $plan, self::printed_or_ours( $kind, $scan ) );
	}

	/**
	 * The plan fields when nothing failed and no other source prints the kind: complete, or print.
	 *
	 * @param string               $kind Kind slug.
	 * @param array<string, mixed> $scan From scan().
	 * @return array<string, mixed>
	 */
	private static function printed_or_ours( string $kind, array $scan ): array {
		if ( array() !== $scan['found'] ) {
			$ordered = array_values( array_intersect( array_keys( Rules::SOURCES ), array_keys( $scan['sources'] ) ) );
			return array(
				'plan'    => 'complete',
				'reason'  => 'known',
				'sources' => $ordered,
				'adds'    => PlanLines::adds( $kind, $scan['found'] ),
			);
		}
		if ( 'product' === $kind && ! $scan['ours'] ) {
			return array(
				'plan'   => 'complete',
				'reason' => 'no_product_item',
			);
		}
		return $scan['ours'] ? array( 'reason' => 'ours' ) : array();
	}

	/**
	 * Read the sample rows: the first page with another source's item, the first unreadable page,
	 * the known items found and whether ours is there.
	 *
	 * @param string                           $kind    Kind slug.
	 * @param array<int, array<string, mixed>> $samples From samples().
	 * @return array{other: array<string, mixed>|null, failed: array<string, mixed>|null, found: array<int, array<int, mixed>>, sources: array<string, bool>, ours: bool}
	 */
	private static function scan( string $kind, array $samples ): array {
		$scan = array(
			'other'   => null,
			'failed'  => null,
			'found'   => array(),
			'sources' => array(),
			'ours'    => false,
		);
		foreach ( $samples as $sample ) {
			$page = array(
				'url'       => (string) ( $sample['entry']['url'] ?? '' ),
				'object_id' => (int) ( $sample['entry']['object_id'] ?? 0 ),
			);
			$bad  = self::unreadable( $sample['row'] );
			if ( null !== $bad && null === $scan['failed'] ) {
				$scan['failed'] = array(
					'plan'   => 'failed',
					'reason' => $bad,
					'page'   => $page,
				);
			}
			foreach ( self::items_of( $kind, $sample['row'] ) as $item ) {
				$source = (string) ( $item['source'] ?? '' );
				if ( 'other' === $source ) {
					$scan['other'] = $page;
					return $scan;
				}
				$scan['ours'] = $scan['ours'] || 'ours' === $source;
				if ( in_array( $source, self::KNOWN, true ) ) {
					$scan['sources'][ $source ] = true;
					$scan['found'][]            = array( $sample, $item );
				}
			}
		}
		return $scan;
	}

	/**
	 * Why a kind has nothing to plan, or null.
	 *
	 * @param string                           $kind    Kind slug.
	 * @param array<int, array<string, mixed>> $samples Sample pages.
	 * @return array<string, mixed>|null
	 */
	private static function not_applicable( string $kind, array $samples ): ?array {
		if ( 'product' === $kind ) {
			if ( ! self::woocommerce_active() ) {
				return array( 'reason' => 'no_woocommerce' );
			}
			return array() === $samples ? array( 'reason' => 'no_product' ) : null;
		}
		if ( 'organization' === $kind ) {
			return '' === trim( (string) ( Settings::organization()['name'] ?? '' ) ) ? array( 'reason' => 'no_name' ) : null;
		}
		$types = array();
		foreach ( array_keys( (array) Settings::get()['article_types'] ) as $type ) {
			if ( null !== Settings::article_type( (string) $type ) ) {
				$types[] = (string) $type;
			}
		}
		if ( array() === $types ) {
			return array( 'reason' => 'no_article_type' );
		}
		return array() === $samples ? array(
			'reason'     => 'no_post',
			'post_types' => $types,
		) : null;
	}

	/**
	 * Whether WooCommerce is active. Null means ask WordPress.
	 *
	 * @internal For tests. Not a hook: SPEC §9's hook list is the whole public API.
	 * @var bool|null
	 */
	public static ?bool $woocommerce_active = null;

	/**
	 * Whether WooCommerce is active. One place, so tests can drive both answers.
	 */
	private static function woocommerce_active(): bool {
		return self::$woocommerce_active ?? class_exists( 'WooCommerce' );
	}

	/**
	 * A row's items of a kind, ours and others, not counting ours of source `ours` as found.
	 *
	 * @param string                   $kind Kind slug.
	 * @param array<string,mixed>|null $row  The stored row.
	 * @return array<int, array<string, mixed>>
	 */
	private static function items_of( string $kind, ?array $row ): array {
		$out = array();
		foreach ( (array) ( $row['detail']['items'] ?? array() ) as $item ) {
			$item_kind = Rules::kind_of( (array) ( $item['types'] ?? array() ) );
			if ( $item_kind === $kind || ( 'organization' === $kind && 'local_business' === $item_kind ) ) {
				$out[] = $item;
			}
		}
		return $out;
	}

	/**
	 * `failed` or `unparsable` when the row can't be read, else null.
	 *
	 * @param array<string,mixed>|null $row The stored row.
	 */
	private static function unreadable( ?array $row ): ?string {
		if ( null === $row || 'failed' === ( $row['status'] ?? '' ) ) {
			return 'failed';
		}
		foreach ( (array) ( $row['detail']['findings'] ?? array() ) as $finding ) {
			if ( 'unparsable' === ( $finding['code'] ?? '' ) ) {
				return 'unparsable';
			}
		}
		return null;
	}

	/**
	 * Clear the pending mark of each article post type a finished run checked, unless it failed.
	 *
	 * @param array<int, array<string, mixed>> $pages Inventory entries.
	 */
	public static function clear_pending_types( array $pages ): void {
		foreach ( $pages as $entry ) {
			$entry = (array) $entry;
			$type  = (string) ( $entry['post_type'] ?? '' );
			if ( '' === $type || ! in_array( 'article', (array) ( $entry['sample'] ?? array() ), true ) || ! Settings::is_pending( $type ) ) {
				continue;
			}
			$row = Pages::get( (string) ( $entry['url'] ?? '' ) );
			if ( null !== $row && 'failed' !== $row['status'] ) {
				Settings::clear_pending( $type );
			}
		}
	}
}
