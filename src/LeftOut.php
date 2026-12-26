<?php
/**
 * The left-out list: which properties a kind leaves out, from stored sample rows (SPEC F4).
 *
 * @package Performant\SchemaMarkup
 */

namespace Performant\SchemaMarkup;

use Performant\SchemaMarkup\Check\Rules;

/**
 * The left-out list: which properties a kind leaves out, from stored sample rows (SPEC F4).
 */
final class LeftOut {

	/**
	 * Recompute the left-out list of a kind (all kinds when null) from the stored sample rows, then
	 * drop the `not_shown_ours` findings the lists now cover. No request.
	 *
	 * @param string|null $kind Kind slug, or null for every kind.
	 */
	public static function recompute( ?string $kind = null ): void {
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
			$new = 'organization' === $each ? self::organization_list( Settings::left_out( $each ), $answers[0], $held_at ) : self::sample_list( Settings::left_out( $each ), $answers, 'social' === $each );
			self::write_list( $each, $new );
		}
		Settings::refresh_org_name();
		self::apply_change( $before );
	}

	/**
	 * Stored answers of a kind's sample pages that have one for the kind.
	 *
	 * @param string   $kind Kind slug.
	 * @param string[] $urls The sample pages' addresses.
	 * @return array<int, array<string, mixed>> Each: post_type, checked, shown (property => answer).
	 */
	public static function answers( string $kind, array $urls ): array {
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
	 * @param bool                             $cards   Card tags: one with no value is just not printed on that page (F8), so only `not_shown` counts.
	 * @return array<string,string>
	 */
	private static function sample_list( array $old, array $answers, bool $cards = false ): array {
		$new   = array_diff( $old, array( 'found' ) );
		$count = $cards ? array( 'not_shown' ) : array( 'not_shown', 'no_value' );
		foreach ( $answers as $answer ) {
			foreach ( $answer['shown'] as $property => $result ) {
				if ( in_array( $result, $count, true ) && ! isset( $new[ $property ] ) ) {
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
	public static function apply_change( array $before ): void {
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
	public static function lists(): array {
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
		if ( 'organization' === $kind ) {
			$allowed = array_merge( $allowed, array( 'priceRange', 'openingHoursSpecification' ) );
		}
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
		$state = get_option( Plan::STATE, array() );
		return is_array( $state ) ? $state : array();
	}
}
