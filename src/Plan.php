<?php
/**
 * The plan: what the plugin will do for each kind, computed when a check run finishes (SPEC F4).
 *
 * @package Performant\SchemaMarkup
 */

namespace Performant\SchemaMarkup;

use Performant\SchemaMarkup\Output\Builder;

/**
 * Reads stored rows only: no request, no output. The plan lives in `perfschema_state['plan']`.
 */
final class Plan {

	public const STATE = 'perfschema_state';

	/**
	 * Compute and store the plan, set the marks and switch off a kind whose plan is now `leave`.
	 *
	 * @param array<int, array<string, mixed>> $pages The finished run's inventory entries.
	 */
	public static function on_run_finished( array $pages ): void {
		$plan = array();
		$urls = array();
		foreach ( Settings::KINDS as $kind ) {
			if ( 'social' === $kind ) {
				$samples       = PlanCards::samples( $pages );
				$plan[ $kind ] = PlanCards::compute( $samples );
				PlanCards::write_numbers( $samples );
			} elseif ( 'breadcrumb' === $kind ) {
				$samples       = PlanRows::samples( $kind, $pages );
				$plan[ $kind ] = PlanTrail::compute( $samples );
				PlanTrail::write_ready( $samples, $plan[ $kind ] );
			} else {
				$samples       = PlanRows::samples( $kind, $pages );
				$plan[ $kind ] = PlanRows::compute( $kind, $samples );
			}
			$urls[ $kind ] = array_column( array_column( $samples, 'entry' ), 'url' );
		}
		$switched = array();
		$settings = Settings::get(); // After write_ready(): it holds the new trail_types.
		foreach ( $plan as $kind => $entry ) {
			if ( in_array( $entry['plan'], array( 'complete', 'print' ), true ) ) {
				// A trail is ready only for post types whose trail matched (F9); write_ready() decided.
				Settings::set_ready( $kind, 'breadcrumb' !== $kind || array() !== $settings['trail_types'] );
			} elseif ( in_array( $entry['plan'], array( 'leave', 'na' ), true ) ) {
				Settings::set_ready( $kind, false );
			}
			if ( 'leave' === $entry['plan'] && ! empty( $settings['kinds'][ $kind ] ) ) {
				Settings::set_kind( $kind, false );
				$switched[] = $kind;
			}
		}
		PlanRows::clear_pending_types( $pages );
		update_option(
			self::STATE,
			array_merge(
				self::state(),
				array(
					'plan'         => $plan,
					'switched_off' => $switched,
					'samples'      => $urls,
				)
			),
			false
		);
		LeftOut::recompute();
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
	 * Recompute the left-out list of a kind (all kinds when null); see LeftOut.
	 *
	 * @param string|null $kind Kind slug, or null for every kind.
	 */
	public static function recompute_left_out( ?string $kind = null ): void {
		LeftOut::recompute( $kind );
	}

	/**
	 * The "Left out: …" line of a kind, or null when its list is empty.
	 *
	 * @param string $kind Kind slug.
	 */
	public static function left_out_line( string $kind ): ?string {
		return PlanLines::left_out_line( $kind );
	}

	/**
	 * A kind's left-out properties, each as "property (reason)".
	 *
	 * @param string $kind Kind slug.
	 * @return string[]
	 */
	public static function left_out_parts( string $kind ): array {
		return PlanLines::left_out_parts( $kind );
	}

	/**
	 * `perfschema_invalid_field` when a kind or property can't be left out.
	 *
	 * @param string $kind     Kind slug.
	 * @param string $property Property name.
	 */
	public static function invalid( string $kind, string $property ): ?\WP_Error {
		return LeftOut::invalid( $kind, $property );
	}

	/**
	 * The stored plan line for a kind, in the owner's language.
	 *
	 * @param string $kind Kind slug.
	 */
	public static function line( string $kind ): string {
		return PlanLines::line( $kind );
	}

	/**
	 * The sample page addresses of the last run, per kind.
	 *
	 * @param string $kind Kind slug.
	 * @return array<int, mixed>
	 */
	public static function stored_samples( string $kind ): array {
		return (array) ( self::state()['samples'][ $kind ] ?? array() );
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
	 * Leave a property out by hand.
	 *
	 * @param string $kind     Kind slug.
	 * @param string $property Property name.
	 * @return true|\WP_Error
	 */
	public static function leave_out( string $kind, string $property ) {
		$error = LeftOut::invalid( $kind, $property );
		if ( null !== $error ) {
			return $error;
		}
		$before = LeftOut::lists();
		Settings::set_left_out( $kind, $property, 'hand' );
		LeftOut::apply_change( $before );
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
		$error = LeftOut::invalid( $kind, $property );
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
			return new \WP_Error( 'perfschema_plan_leave', PlanLines::line( $kind ), array( 'status' => 409 ) );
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
			$out[ $kind ] = array_merge( (array) $entry, array( 'line' => PlanLines::line( (string) $kind ) ) );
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
}
