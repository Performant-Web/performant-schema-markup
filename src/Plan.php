<?php
/**
 * The plan: what the plugin will do for each kind, computed when a check run finishes (SPEC F4).
 *
 * @package Performant\SchemaMarkup
 */

namespace Performant\SchemaMarkup;

use Performant\SchemaMarkup\Check\Rules;
use Performant\SchemaMarkup\Output\Builder;

/**
 * Reads stored rows only: no request, no output. The plan lives in `perfschema_state['plan']`.
 */
final class Plan {

	private const STATE = 'perfschema_state';
	private const KNOWN = array( 'yoast', 'rankmath', 'woocommerce' );

	/**
	 * Compute and store the plan, set the marks and switch off a kind whose plan is now `leave`.
	 *
	 * @param array<int, array<string, mixed>> $pages The finished run's inventory entries.
	 */
	public static function on_run_finished( array $pages ): void {
		$plan = array();
		foreach ( Settings::KINDS as $kind ) {
			$plan[ $kind ] = self::compute( $kind, self::samples( $kind, $pages ) );
		}

		$switched = array();
		$settings = Settings::get();
		foreach ( $plan as $kind => $entry ) {
			if ( in_array( $entry['plan'], array( 'complete', 'print' ), true ) ) {
				Settings::set_ready( $kind, true );
			} elseif ( in_array( $entry['plan'], array( 'leave', 'na' ), true ) ) {
				Settings::set_ready( $kind, false );
			}
			if ( 'leave' === $entry['plan'] && ! empty( $settings['kinds'][ $kind ] ) ) {
				Settings::set_kind( $kind, false );
				$switched[] = $kind;
			}
		}
		self::clear_pending_types( $pages );

		$saved = get_option( self::STATE, array() );
		$saved = is_array( $saved ) ? $saved : array();
		update_option(
			self::STATE,
			array_merge(
				$saved,
				array(
					'plan'         => $plan,
					'switched_off' => $switched,
				)
			),
			false
		);
	}

	/**
	 * The stored plan line for a kind, in the owner's language.
	 *
	 * @param string $kind Kind slug.
	 */
	public static function line( string $kind ): string {
		$state = get_option( self::STATE, array() );
		$plan  = is_array( $state ) && isset( $state['plan'][ $kind ] ) ? $state['plan'][ $kind ] : null;
		if ( ! is_array( $plan ) ) {
			return __( 'Check again to see the plan.', 'performant-schema-markup' );
		}
		$page = self::page_label( (array) ( $plan['page'] ?? array() ) );
		switch ( $plan['reason'] ?? '' ) {
			case 'no_woocommerce':
				return __( 'Needs WooCommerce.', 'performant-schema-markup' );
			case 'no_product':
				return __( 'No published product yet.', 'performant-schema-markup' );
			case 'no_article_type':
				return __( 'No post type is set to an article type.', 'performant-schema-markup' );
			case 'no_post':
				/* translators: %s: post type names */
				return sprintf( __( 'No published %s yet.', 'performant-schema-markup' ), self::post_type_labels( (array) ( $plan['post_types'] ?? array() ) ) );
			case 'no_name':
				return __( 'Set your organisation\'s name below.', 'performant-schema-markup' );
			case 'failed':
				/* translators: %s: page */
				return sprintf( __( 'Could not check %s. Check again to see the plan.', 'performant-schema-markup' ), $page );
			case 'unparsable':
				/* translators: %s: page */
				return sprintf( __( 'A structured data block on %s isn\'t valid JSON, so we can\'t tell what it holds. Fix it, then check again.', 'performant-schema-markup' ), $page );
			case 'no_product_item':
				return __( 'WooCommerce prints Product for products that have a price. We add the brand when a product has one.', 'performant-schema-markup' );
			case 'ours':
				return __( 'Added by this plugin.', 'performant-schema-markup' );
			case 'none':
				return __( 'Not on your site yet. We\'ll add it.', 'performant-schema-markup' );
			case 'other':
				return __( 'Already printed by your theme or another plugin. We\'ll leave it alone.', 'performant-schema-markup' );
		}
		return self::printed_by_line( $plan );
	}

	/**
	 * The "Printed by {source}" line of a `complete` plan.
	 *
	 * @param array<string, mixed> $plan A stored plan.
	 */
	private static function printed_by_line( array $plan ): string {
		$names = array();
		foreach ( (array) ( $plan['sources'] ?? array() ) as $source ) {
			$names[] = Rules::SOURCES[ $source ] ?? $source;
		}
		$adds = (array) ( $plan['adds'] ?? array() );
		/* translators: %s: plugin names */
		$first = sprintf( __( 'Printed by %s.', 'performant-schema-markup' ), wp_sprintf_l( '%l', $names ) );
		if ( array() === $adds ) {
			return $first . ' ' . __( 'Nothing to add.', 'performant-schema-markup' );
		}
		/* translators: %s: property names */
		return $first . ' ' . sprintf( __( 'We add only what it lacks: %s.', 'performant-schema-markup' ), implode( ', ', $adds ) );
	}

	/**
	 * Plural labels of post types, joined as a list.
	 *
	 * @param string[] $types Post type names.
	 */
	private static function post_type_labels( array $types ): string {
		$labels = array();
		foreach ( $types as $type ) {
			$object   = get_post_type_object( (string) $type );
			$labels[] = $object ? (string) $object->labels->name : (string) $type;
		}
		return wp_sprintf_l( '%l', $labels );
	}

	/**
	 * "the home page", the post's title, or its address.
	 *
	 * @param array<string, mixed> $page The stored page: url and object_id.
	 */
	private static function page_label( array $page ): string {
		$url = (string) ( $page['url'] ?? '' );
		if ( home_url( '/' ) === $url ) {
			return __( 'the home page', 'performant-schema-markup' );
		}
		$title = ! empty( $page['object_id'] ) ? get_the_title( (int) $page['object_id'] ) : '';
		return '' !== $title ? $title : $url;
	}

	/**
	 * The run's sample pages of a kind, each with its stored row (null when there is none).
	 *
	 * @param string                           $kind  Kind slug.
	 * @param array<int, array<string, mixed>> $pages Inventory entries.
	 * @return array<int, array{entry: array<string, mixed>, row: array<string, mixed>|null}>
	 */
	private static function samples( string $kind, array $pages ): array {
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
	private static function compute( string $kind, array $samples ): array {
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

		$found   = array();
		$failed  = null;
		$sources = array();
		$ours    = false;
		foreach ( $samples as $sample ) {
			$page  = array(
				'url'       => (string) ( $sample['entry']['url'] ?? '' ),
				'object_id' => (int) ( $sample['entry']['object_id'] ?? 0 ),
			);
			$items = self::items_of( $kind, $sample['row'] );
			$bad   = self::unreadable( $sample['row'] );
			if ( null !== $bad && null === $failed ) {
				$failed = array(
					'plan'   => 'failed',
					'reason' => $bad,
					'page'   => $page,
				);
			}
			foreach ( $items as $item ) {
				$source = (string) ( $item['source'] ?? '' );
				if ( 'other' === $source ) {
					return array_merge(
						$plan,
						array(
							'plan'   => 'leave',
							'reason' => 'other',
							'page'   => $page,
						)
					);
				}
				$ours = $ours || 'ours' === $source;
				if ( in_array( $source, self::KNOWN, true ) ) {
					$sources[ $source ] = true;
					$found[]            = array( $sample, $item );
				}
			}
		}
		if ( null !== $failed ) {
			return array_merge( $plan, $failed );
		}
		if ( array() !== $found ) {
			$ordered = array_values( array_intersect( array_keys( Rules::SOURCES ), array_keys( $sources ) ) );
			return array_merge(
				$plan,
				array(
					'plan'    => 'complete',
					'reason'  => 'known',
					'sources' => $ordered,
					'adds'    => self::adds( $kind, $found ),
				)
			);
		}
		if ( 'product' === $kind && ! $ours ) {
			return array_merge(
				$plan,
				array(
					'plan'   => 'complete',
					'reason' => 'no_product_item',
				)
			);
		}
		return $ours ? array_merge( $plan, array( 'reason' => 'ours' ) ) : $plan;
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
			if ( ! class_exists( 'WooCommerce' ) ) {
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
	 * What our item would add to the found ones: its top-level property names they lack.
	 *
	 * @param string                        $kind  Kind slug.
	 * @param array<int, array<int, mixed>> $found Pairs of sample and found item.
	 * @return string[]
	 */
	private static function adds( string $kind, array $found ): array {
		$adds = array();
		foreach ( $found as list( $sample, $item ) ) {
			$ours = self::ours_for( $kind, (int) ( $sample['entry']['object_id'] ?? 0 ) );
			foreach ( array_keys( $ours ) as $key ) {
				$key = (string) $key;
				if ( '@' !== substr( $key, 0, 1 ) && ! in_array( $key, (array) ( $item['properties'] ?? array() ), true ) && ! in_array( $key, $adds, true ) ) {
					$adds[] = $key;
				}
			}
		}
		return $adds;
	}

	/**
	 * Our item for a sample page, ignoring the left-out list.
	 *
	 * @param string $kind Kind slug.
	 * @param int    $id   Post ID.
	 * @return array<string, mixed>
	 */
	private static function ours_for( string $kind, int $id ): array {
		if ( 'organization' === $kind ) {
			return Builder::organization( false );
		}
		$post = get_post( $id );
		if ( ! $post ) {
			return array();
		}
		if ( 'article' === $kind ) {
			return Builder::article( $post, false );
		}
		$product = function_exists( 'wc_get_product' ) ? wc_get_product( $id ) : null;
		return $product ? Builder::product_brand( $product, false ) : array();
	}

	/**
	 * Clear the pending mark of each article post type a finished run checked, unless it failed.
	 *
	 * @param array<int, array<string, mixed>> $pages Inventory entries.
	 */
	private static function clear_pending_types( array $pages ): void {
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
