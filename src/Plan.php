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

		$urls = array();
		foreach ( Settings::KINDS as $kind ) {
			$urls[ $kind ] = array_column( array_column( self::samples( $kind, $pages ), 'entry' ), 'url' );
		}
		$saved = get_option( self::STATE, array() );
		$saved = is_array( $saved ) ? $saved : array();
		update_option(
			self::STATE,
			array_merge(
				$saved,
				array(
					'plan'         => $plan,
					'switched_off' => $switched,
					'samples'      => $urls,
				)
			),
			false
		);
		self::recompute_left_out();
	}

	/**
	 * Recompute the left-out list of a kind (all kinds when null) from the stored sample rows, then
	 * drop the `not_shown_ours` findings the lists now cover. No request.
	 *
	 * @param string|null $kind Kind slug, or null for every kind.
	 */
	public static function recompute_left_out( ?string $kind = null ): void {
		$state   = self::state();
		$held_at = (string) ( $state['held_at'] ?? '' );
		$before  = self::lists();
		foreach ( null === $kind ? Settings::KINDS : array( $kind ) as $each ) {
			if ( ! in_array( $state['plan'][ $each ]['plan'] ?? '', array( 'complete', 'print' ), true ) ) {
				continue;
			}
			$answers = self::answers( $each, (array) ( $state['samples'][ $each ] ?? array() ) );
			if ( array() === $answers ) {
				continue;
			}
			$new = 'organization' === $each ? self::organization_list( Settings::left_out( $each ), $answers[0], $held_at ) : self::sample_list( Settings::left_out( $each ), $answers );
			self::write_list( $each, $new );
		}
		Settings::refresh_org_name();
		self::apply_change( $before );
	}

	/**
	 * Put a page a single check just read into a kind's stored samples (SPEC F4): it replaces the
	 * sample of its post type, or is added when that post type has none. The home page replaces the
	 * organisation sample. No request.
	 *
	 * @param string $kind      Kind slug.
	 * @param string $url       The checked page's address.
	 * @param string $post_type Its post type ('' for the home page).
	 */
	public static function add_sample( string $kind, string $url, string $post_type ): void {
		$state = self::state();
		$urls  = 'organization' === $kind ? array() : (array) ( $state['samples'][ $kind ] ?? array() );
		$found = false;
		foreach ( $urls as $index => $old ) {
			$row = Pages::get( (string) $old );
			if ( null !== $row && $row['post_type'] === $post_type ) {
				$urls[ $index ] = $url;
				$found          = true;
				break;
			}
		}
		if ( ! $found ) {
			$urls[] = $url;
		}
		$state['samples'][ $kind ] = array_values( $urls );
		update_option( self::STATE, $state, false );
	}

	/**
	 * Leave a property out by hand.
	 *
	 * @param string $kind     Kind slug.
	 * @param string $property Property name.
	 * @return true|\WP_Error
	 */
	public static function leave_out( string $kind, string $property ) {
		$error = self::invalid( $kind, $property );
		if ( null !== $error ) {
			return $error;
		}
		$before = self::lists();
		Settings::set_left_out( $kind, $property, 'hand' );
		self::apply_change( $before );
		return true;
	}

	/**
	 * Take a property the owner left out back; the next recompute decides it from the pages.
	 *
	 * @param string $kind     Kind slug.
	 * @param string $property Property name.
	 * @return true|\WP_Error
	 */
	public static function add_again( string $kind, string $property ) {
		$error = self::invalid( $kind, $property );
		if ( null !== $error ) {
			return $error;
		}
		if ( 'hand' === ( Settings::left_out( $kind )[ $property ] ?? '' ) ) {
			Settings::set_left_out( $kind, $property, null );
		}
		return true;
	}

	/**
	 * Whether a kind may be switched on now (F4): plan, then ready, then stale.
	 *
	 * @param string $kind Kind slug.
	 * @return true|\WP_Error
	 */
	public static function can_turn_on( string $kind ) {
		if ( ! in_array( self::state()['plan'][ $kind ]['plan'] ?? '', array( 'complete', 'print' ), true ) ) {
			return new \WP_Error( 'perfschema_plan_leave', self::line( $kind ), array( 'status' => 409 ) );
		}
		if ( empty( Settings::get()['ready'][ $kind ] ) ) {
			return self::no_check();
		}
		return self::stale_error() ?? true;
	}

	/**
	 * Switch on (F4): the first press sets each kind as its plan says, a later one only `enabled`.
	 *
	 * @return true|\WP_Error
	 */
	public static function switch_on() {
		$settings = Settings::get();
		if ( empty( self::state()['plan'] ) ) {
			return self::no_check();
		}
		$error = self::stale_error();
		if ( null !== $error ) {
			return $error;
		}
		if ( empty( $settings['on_once'] ) ) {
			foreach ( Settings::KINDS as $kind ) {
				$allowed = self::can_turn_on( $kind );
				Settings::set_kind( $kind, ! is_wp_error( $allowed ) );
			}
			Settings::set_on_once();
		} else {
			foreach ( Settings::KINDS as $kind ) {
				if ( ! empty( $settings['kinds'][ $kind ] ) && empty( $settings['ready'][ $kind ] ) ) {
					return self::no_check();
				}
			}
		}
		Settings::set_enabled( true );
		return true;
	}

	/**
	 * Switch everything off: never refused, the kind switches stay.
	 */
	public static function switch_off(): void {
		Settings::set_enabled( false );
	}

	/**
	 * The stored plan of every kind, each with its line.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	public static function stored(): array {
		$out = array();
		foreach ( (array) ( self::state()['plan'] ?? array() ) as $kind => $entry ) {
			$out[ $kind ] = array_merge( (array) $entry, array( 'line' => self::line( (string) $kind ) ) );
		}
		return $out;
	}

	/**
	 * 409 `perfschema_no_check`.
	 */
	private static function no_check(): \WP_Error {
		return new \WP_Error( 'perfschema_no_check', __( 'Run a check first.', 'performant-schema-markup' ), array( 'status' => 409 ) );
	}

	/**
	 * 409 `perfschema_stale` while the site changed for a reason outside our settings.
	 */
	private static function stale_error(): ?\WP_Error {
		$stale = Pages::site_stale();
		if ( null === $stale || 'settings' === $stale['reason'] ) {
			return null;
		}
		return new \WP_Error( 'perfschema_stale', __( 'Your plugins or theme changed since the last check. Check again, then switch on.', 'performant-schema-markup' ), array( 'status' => 409 ) );
	}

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
		$answers = self::answers( $kind, (array) ( self::state()['samples'][ $kind ] ?? array() ) );
		$parts   = array();
		foreach ( Rules::SHOWN[ $kind ] ?? array() as $property ) {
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
	 * Stored answers of a kind's sample pages that have one for the kind.
	 *
	 * @param string   $kind Kind slug.
	 * @param string[] $urls The sample pages' addresses.
	 * @return array<int, array<string, mixed>> Each: post_type, checked, shown (property => answer).
	 */
	private static function answers( string $kind, array $urls ): array {
		$out = array();
		foreach ( $urls as $url ) {
			$row = Pages::get( (string) $url );
			if ( null === $row || 'failed' === $row['status'] || ! is_array( $row['detail']['shown'][ $kind ] ?? null ) ) {
				continue;
			}
			$out[] = array(
				'post_type' => $row['post_type'],
				'checked'   => (string) $row['checked'],
				'shown'     => $row['detail']['shown'][ $kind ],
			);
		}
		return $out;
	}

	/**
	 * An article or product list: kept hand entries, plus every property any sample doesn't show or lacks.
	 *
	 * @param array<string,string>             $old     The stored list.
	 * @param array<int, array<string, mixed>> $answers From answers().
	 * @return array<string,string>
	 */
	private static function sample_list( array $old, array $answers ): array {
		$new = array_diff( $old, array( 'found' ) );
		foreach ( $answers as $answer ) {
			foreach ( $answer['shown'] as $property => $result ) {
				if ( in_array( $result, array( 'not_shown', 'no_value' ), true ) && ! isset( $new[ $property ] ) ) {
					$new[ $property ] = 'found';
				}
			}
		}
		return $new;
	}

	/**
	 * The organisation list: hand entries kept, held ones decided by a home check made after the hold.
	 *
	 * @param array<string,string> $old     The stored list.
	 * @param array<string, mixed> $home    The home row's answer.
	 * @param string               $held_at When the newest value was held.
	 * @return array<string,string>
	 */
	private static function organization_list( array $old, array $home, string $held_at ): array {
		$new = array_diff( $old, array( 'found' ) );
		foreach ( $new as $property => $mark ) {
			if ( 'held' === $mark && $home['checked'] >= $held_at ) {
				$result = $home['shown'][ $property ] ?? '';
				if ( 'shown' === $result ) {
					unset( $new[ $property ] );
				} elseif ( 'not_shown' === $result ) {
					$new[ $property ] = 'found';
				}
			}
		}
		foreach ( $home['shown'] as $property => $result ) {
			if ( 'not_shown' === $result && ! isset( $new[ $property ] ) ) {
				$new[ $property ] = 'found';
			}
		}
		return $new;
	}

	/**
	 * Store a kind's list, changing only the entries that differ.
	 *
	 * @param string               $kind  Kind slug.
	 * @param array<string,string> $items The list.
	 */
	private static function write_list( string $kind, array $items ): void {
		$old = Settings::left_out( $kind );
		foreach ( array_diff_key( $old, $items ) as $property => $mark ) {
			Settings::set_left_out( $kind, (string) $property, null );
		}
		foreach ( $items as $property => $mark ) {
			if ( ( $old[ $property ] ?? null ) !== $mark ) {
				Settings::set_left_out( $kind, (string) $property, $mark );
			}
		}
	}

	/**
	 * When the lists changed, drop the `not_shown_ours` findings they now cover from the stored rows.
	 *
	 * @param array<string, array<string,string>> $before The lists before the change.
	 */
	private static function apply_change( array $before ): void {
		$now = self::lists();
		if ( $now !== $before ) {
			Pages::drop_not_shown_ours( $now );
		}
	}

	/**
	 * Every kind's stored left-out list.
	 *
	 * @return array<string, array<string,string>>
	 */
	private static function lists(): array {
		$lists = array();
		foreach ( Settings::KINDS as $kind ) {
			$lists[ $kind ] = Settings::left_out( $kind );
		}
		return $lists;
	}

	/**
	 * `perfschema_invalid_field` when a kind or property can't be left out.
	 *
	 * @param string $kind     Kind slug.
	 * @param string $property Property name.
	 */
	public static function invalid( string $kind, string $property ): ?\WP_Error {
		$allowed = 'product' === $kind ? array( 'brand' ) : ( in_array( $kind, Settings::KINDS, true ) ? Rules::SHOWN[ $kind ] : array() );
		if ( in_array( $property, $allowed, true ) ) {
			return null;
		}
		return new \WP_Error(
			'perfschema_invalid_field',
			__( "That can't be left out.", 'performant-schema-markup' ),
			array(
				'status' => 400,
				'field'  => 'property',
			)
		);
	}

	/**
	 * The stored run state.
	 *
	 * @return array<string, mixed>
	 */
	private static function state(): array {
		$state = get_option( self::STATE, array() );
		return is_array( $state ) ? $state : array();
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
	public static function ours_for( string $kind, int $id ): array {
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
