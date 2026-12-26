<?php
/**
 * The plan for the `breadcrumb` kind: per post type, from its sample page (SPEC F9).
 *
 * @package Performant\SchemaMarkup
 */

namespace Performant\SchemaMarkup;

use Performant\SchemaMarkup\Check\Extractor;
use Performant\SchemaMarkup\Check\Rules;
use Performant\SchemaMarkup\Output\Builder;

/**
 * Reads stored rows only: no request, no output.
 */
final class PlanTrail {

	/**
	 * Whether our trail for a post matches the names the page shows. The first crumb is tried as
	 * "Home" and as the site title, so the match doesn't depend on a `home_label` not yet known.
	 *
	 * @param \WP_Post $post  The sample page's post.
	 * @param string[] $names Trail::read()'s result.
	 */
	public static function matches( \WP_Post $post, array $names ): bool {
		foreach ( array( 'home', 'site' ) as $home ) {
			$list = (array) ( Builder::breadcrumb( $post, $home )['itemListElement'] ?? array() );
			$ours = array_map( static fn( $crumb ): string => Extractor::clean( wp_strip_all_tags( (string) ( $crumb['name'] ?? '' ) ) ), $list );
			if ( array() !== $ours && array() === array_diff( $ours, $names ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * The plan for `breadcrumb` (F4's entry shape).
	 *
	 * @param array<int, array{entry: array<string, mixed>, row: array<string, mixed>|null}> $samples From PlanRows::samples().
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
		if ( array() === $samples ) {
			$types = array_keys( (array) Settings::get()['article_types'] );
			return array_merge(
				$plan,
				array(
					'plan'       => 'na',
					'reason'     => 'no_post',
					'post_types' => array() === $types ? array( 'post' ) : array_map( 'strval', $types ),
				)
			);
		}
		$per = array();
		foreach ( $samples as $sample ) {
			$type                 = (string) ( $sample['entry']['post_type'] ?? '' );
			$page                 = array(
				'url'       => (string) ( $sample['entry']['url'] ?? '' ),
				'object_id' => (int) ( $sample['entry']['object_id'] ?? 0 ),
			);
			list( $one, $reason ) = self::one( $sample['row'] );
			$per[ $type ]         = array(
				'plan'   => $one,
				'reason' => $reason,
				'page'   => $page,
			);
		}
		foreach ( array( 'failed', 'print', 'leave', 'na' ) as $kind_plan ) {
			foreach ( $per as $type => $entry ) {
				if ( $kind_plan === $entry['plan'] ) {
					return array_merge(
						$plan,
						array(
							'plan'       => $kind_plan,
							'reason'     => $entry['reason'],
							'page'       => $entry['page'],
							'post_type'  => (string) $type,
							'post_types' => self::with_lines( $per ),
						)
					);
				}
			}
		}
		return $plan;
	}

	/**
	 * One post type's plan and reason from its sample row, first matching.
	 *
	 * @param array<string, mixed>|null $row The stored row.
	 * @return array{0: string, 1: string}
	 */
	private static function one( ?array $row ): array {
		$bad = PlanRows::unreadable( $row );
		if ( null !== $bad ) {
			return array( 'failed', $bad );
		}
		$shown = (string) ( $row['detail']['trail_shown'] ?? 'none' );
		if ( 'none' === $shown ) {
			return array( 'na', 'trail_none' );
		}
		if ( 'other' === $shown ) {
			return array( 'na', 'trail_other' );
		}
		foreach ( (array) ( $row['detail']['items'] ?? array() ) as $item ) {
			if ( 'breadcrumb' === Rules::kind_of( (array) ( $item['types'] ?? array() ) ) && 'ours' !== ( $item['source'] ?? '' ) ) {
				return array( 'leave', 'other' );
			}
		}
		return array( 'print', 'none' );
	}

	/**
	 * Each post type's plan and line.
	 *
	 * @param array<string, array<string, mixed>> $per Plan, reason and page per post type.
	 * @return array<string, array<string, string>>
	 */
	private static function with_lines( array $per ): array {
		$out = array();
		foreach ( $per as $type => $entry ) {
			$out[ (string) $type ] = array(
				'plan' => $entry['plan'],
				'line' => PlanLines::trail_line( $entry['reason'], (string) $type, $entry['page'] ),
			);
		}
		return $out;
	}

	/**
	 * Store the ready post types and `home_label`, and set the kind's ready mark (F9).
	 *
	 * @param array<int, array{entry: array<string, mixed>, row: array<string, mixed>|null}> $samples From PlanRows::samples().
	 * @param array<string, mixed>                                                           $plan    The kind's plan.
	 */
	public static function write_ready( array $samples, array $plan ): void {
		$types = array();
		$label = '';
		foreach ( $samples as $sample ) {
			$type   = (string) ( $sample['entry']['post_type'] ?? '' );
			$detail = (array) ( $sample['row']['detail'] ?? array() );
			if ( 'print' === ( $plan['post_types'][ $type ]['plan'] ?? '' ) && true === ( $detail['trail_match'] ?? null ) ) {
				$types[] = $type;
				$label   = '' === $label ? (string) ( $detail['trail_shown'] ?? '' ) : $label;
			}
		}
		Settings::set_trail( $types, $label );
		if ( 'print' === $plan['plan'] && array() === $types ) {
			Settings::set_ready( 'breadcrumb', false );
		}
	}

	/**
	 * The left-out list of `breadcrumb`: `trail` while a printing post type's trail doesn't match.
	 *
	 * @param array<string, mixed> $plan The kind's plan.
	 * @param string[]             $urls The sample pages' addresses.
	 * @return array<string,string>
	 */
	public static function left_out( array $plan, array $urls ): array {
		foreach ( $urls as $url ) {
			$row = Pages::get( (string) $url );
			if ( null === $row ) {
				continue;
			}
			$type = (string) $row['post_type'];
			if ( 'print' === ( $plan['post_types'][ $type ]['plan'] ?? '' ) && false === ( $row['detail']['trail_match'] ?? null ) ) {
				return array( 'trail' => 'found' );
			}
		}
		return array();
	}
}
