<?php
/**
 * The plan's and the left-out list's lines, in the owner's words (SPEC F4). Stored data only.
 *
 * @package Performant\SchemaMarkup
 */

namespace Performant\SchemaMarkup;

use Performant\SchemaMarkup\Check\Rules;

/**
 * The plan's and the left-out list's lines, in the owner's words (SPEC F4). Stored data only.
 */
final class PlanLines {

	/**
	 * The "Left out: …" line of a kind, or null when its list is empty.
	 *
	 * @param string $kind Kind slug.
	 */
	public static function left_out_line( string $kind ): ?string {
		$parts = self::left_out_parts( $kind );
		if ( array() === $parts ) {
			return null;
		}
		/* translators: %s: properties, each with the reason it is left out */
		return sprintf( __( 'Left out: %s.', 'performant-schema-markup' ), implode( '; ', $parts ) );
	}

	/**
	 * A kind's left-out properties, each as "property (reason)".
	 *
	 * @param string $kind Kind slug.
	 * @return string[]
	 */
	public static function left_out_parts( string $kind ): array {
		$list = Settings::left_out( $kind );
		if ( array() === $list ) {
			return array();
		}
		$answers = LeftOut::answers( $kind, Plan::stored_samples( $kind ) );
		$parts   = array();
		foreach ( 'breadcrumb' === $kind ? array( 'trail' ) : ( Rules::SHOWN[ $kind ] ?? array() ) as $property ) {
			if ( isset( $list[ $property ] ) ) {
				$parts[] = $property . ' (' . self::reason( $kind, $property, $list[ $property ], $answers ) . ')';
			}
		}
		return $parts;
	}

	/**
	 * Why a property is left out, in the owner's words.
	 *
	 * @param string                           $kind    Kind slug.
	 * @param string                           $property Property name.
	 * @param string                           $mark    Its mark.
	 * @param array<int, array<string, mixed>> $answers From answers().
	 */
	private static function reason( string $kind, string $property, string $mark, array $answers ): string {
		if ( 'hand' === $mark ) {
			return __( 'you chose to leave it out', 'performant-schema-markup' );
		}
		if ( 'held' === $mark ) {
			return __( 'not checked yet', 'performant-schema-markup' );
		}
		if ( 'trail' === $property ) {
			return __( "your pages' breadcrumb doesn't match ours", 'performant-schema-markup' );
		}
		$label     = self::label( $property );
		$types     = array_values( array_unique( array_column( $answers, 'post_type' ) ) );
		$not_shown = false;
		$missing   = '';
		foreach ( $answers as $answer ) {
			$result    = $answer['shown'][ $property ] ?? '';
			$not_shown = $not_shown || 'not_shown' === $result;
			$missing   = '' === $missing && 'no_value' === $result ? (string) $answer['post_type'] : $missing;
		}
		if ( $not_shown || '' === $missing ) {
			$where = 'organization' === $kind ? __( 'home page', 'performant-schema-markup' ) : mb_strtolower( self::post_type_labels( $types ) );
			/* translators: 1: property label, 2: where it should show */
			return sprintf( __( "the %1\$s isn't shown on your %2\$s", 'performant-schema-markup' ), $label, $where );
		}
		$object   = get_post_type_object( $missing );
		$singular = $object ? mb_strtolower( (string) $object->labels->singular_name ) : $missing;
		/* translators: 1: post type, singular, 2: property label */
		return sprintf( __( 'your newest %1$s has no %2$s to check', 'performant-schema-markup' ), $singular, $label );
	}

	/**
	 * A shown property's name in the owner's words.
	 *
	 * @param string $property Property name.
	 */
	private static function label( string $property ): string {
		$labels = array(
			'headline'  => __( 'title', 'performant-schema-markup' ),
			'author'    => __( "author's name", 'performant-schema-markup' ),
			'image'     => __( 'featured image', 'performant-schema-markup' ),
			'brand'     => __( 'brand', 'performant-schema-markup' ),
			'name'      => __( 'name', 'performant-schema-markup' ),
			'telephone' => __( 'phone number', 'performant-schema-markup' ),
			'email'     => __( 'email address', 'performant-schema-markup' ),
			'address'   => __( 'address', 'performant-schema-markup' ),
		);
		return $labels[ $property ] ?? $property;
	}

	/**
	 * The stored plan line for a kind, in the owner's language.
	 *
	 * @param string $kind Kind slug.
	 */
	public static function line( string $kind ): string {
		$state = get_option( Plan::STATE, array() );
		$plan  = is_array( $state ) && isset( $state['plan'][ $kind ] ) ? $state['plan'][ $kind ] : null;
		if ( ! is_array( $plan ) ) {
			return __( 'Check again to see the plan.', 'performant-schema-markup' );
		}
		$page = self::page_label( (array) ( $plan['page'] ?? array() ) );
		if ( 'breadcrumb' === $kind && in_array( $plan['reason'] ?? '', array( 'trail_none', 'trail_other' ), true ) ) {
			return self::trail_line( (string) $plan['reason'], (string) ( $plan['post_type'] ?? '' ), (array) ( $plan['page'] ?? array() ) );
		}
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
		if ( 'social' === $kind ) {
			/* translators: %s: card tag names */
			return sprintf( __( 'Printed by your theme or another plugin. We add only what it lacks: %s.', 'performant-schema-markup' ), implode( ', ', (array) ( $plan['adds'] ?? array() ) ) );
		}
		return self::printed_by_line( $plan );
	}

	/**
	 * The line of a breadcrumb post type's reason (F9).
	 *
	 * @param string               $reason    `trail_none`, `trail_other` or another reason.
	 * @param string               $post_type Post type name.
	 * @param array<string, mixed> $page      The sample page: url and object_id.
	 */
	public static function trail_line( string $reason, string $post_type, array $page ): string {
		$object = get_post_type_object( $post_type );
		$name   = mb_strtolower( $object ? (string) $object->labels->singular_name : $post_type );
		if ( 'trail_none' === $reason ) {
			/* translators: %s: post type, singular, lower case */
			return sprintf( __( 'No breadcrumb is shown on your %s. Show one first.', 'performant-schema-markup' ), $name );
		}
		if ( 'trail_other' === $reason ) {
			/* translators: %s: post type, singular, lower case */
			return sprintf( __( 'The breadcrumb on your %s doesn\'t start with "Home" or your site\'s name.', 'performant-schema-markup' ), $name );
		}
		if ( 'other' === $reason ) {
			return __( 'Already printed by your theme or another plugin. We\'ll leave it alone.', 'performant-schema-markup' );
		}
		if ( 'failed' === $reason || 'unparsable' === $reason ) {
			$label = self::page_label( $page );
			/* translators: %s: page */
			return 'failed' === $reason ? sprintf( __( 'Could not check %s. Check again to see the plan.', 'performant-schema-markup' ), $label ) : sprintf( __( 'A structured data block on %s isn\'t valid JSON, so we can\'t tell what it holds. Fix it, then check again.', 'performant-schema-markup' ), $label );
		}
		return __( 'Not on your site yet. We\'ll add it.', 'performant-schema-markup' );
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
	 * What our item would add to the found ones: its top-level property names they lack.
	 *
	 * @param string                        $kind  Kind slug.
	 * @param array<int, array<int, mixed>> $found Pairs of sample and found item.
	 * @return string[]
	 */
	public static function adds( string $kind, array $found ): array {
		$adds = array();
		foreach ( $found as list( $sample, $item ) ) {
			$ours = Plan::ours_for( $kind, (int) ( $sample['entry']['object_id'] ?? 0 ) );
			foreach ( array_keys( $ours ) as $key ) {
				$key = (string) $key;
				if ( '@' !== substr( $key, 0, 1 ) && ! in_array( $key, (array) ( $item['properties'] ?? array() ), true ) && ! in_array( $key, $adds, true ) ) {
					$adds[] = $key;
				}
			}
		}
		return $adds;
	}
}
