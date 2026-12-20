<?php
/**
 * Records what other sources print and prints the check marker (SPEC F1, F5).
 *
 * @package Performant\SchemaMarkup
 */

namespace Performant\SchemaMarkup\Output;

use Performant\SchemaMarkup\Check\Fetcher;
use Performant\SchemaMarkup\Check\Rules;

/**
 * Request-scoped record of the known sources, and the marker comment. Our own block comes with milestone 2.
 */
final class Printer {

	private const MAX_IDS   = 50;
	private const MAX_BYTES = 2048;

	/**
	 * Sources whose filter ran, in first-fired order.
	 *
	 * @var string[]
	 */
	private static array $fired = array();

	/**
	 * Per source: kinds seen and hashed ids.
	 *
	 * @var array<string, array{kinds: string[], ids: string[]}>
	 */
	private static array $found = array();

	/**
	 * Hook the token check, when the request asks for it. Costs nothing otherwise.
	 */
	public static function register(): void {
		if ( ! isset( $_GET['perfschema_check'] ) || is_admin() || wp_doing_ajax() || wp_doing_cron() || ( defined( 'REST_REQUEST' ) && REST_REQUEST ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- The token is the check.
			return;
		}
		$token = sanitize_text_field( wp_unslash( $_GET['perfschema_check'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Sanitised here.
		add_action(
			'wp',
			static function () use ( $token ): void {
				self::listen( $token );
			},
			0
		);
	}

	/**
	 * On a right token, start the adapters and the marker.
	 *
	 * @param string $token The value of the query argument.
	 */
	public static function listen( string $token ): void {
		if ( ! Fetcher::token_matches( $token ) ) {
			return;
		}
		GraphAdapter::listen();
		WooAdapter::listen();
		add_action( 'wp_footer', array( self::class, 'print_marker' ), PHP_INT_MAX );
	}

	/**
	 * Note that a source's filter ran.
	 *
	 * @param string $source Source slug.
	 */
	public static function fired( string $source ): void {
		if ( ! in_array( $source, self::$fired, true ) ) {
			self::$fired[] = $source;
		}
	}

	/**
	 * Note the items a source held.
	 *
	 * @param string                   $source Source slug.
	 * @param array<int|string, mixed> $items  Its items.
	 */
	public static function found( string $source, array $items ): void {
		$entry = self::$found[ $source ] ?? array(
			'kinds' => array(),
			'ids'   => array(),
		);
		foreach ( $items as $item ) {
			if ( ! is_array( $item ) ) {
				continue;
			}
			$types = array();
			foreach ( (array) ( $item['@type'] ?? array() ) as $type ) {
				if ( is_string( $type ) ) {
					$types[] = $type;
				}
			}
			$kind = Rules::kind_of( $types );
			if ( '' !== $kind && ! in_array( $kind, $entry['kinds'], true ) ) {
				$entry['kinds'][] = $kind;
			}
			$id = $item['@id'] ?? '';
			if ( is_string( $id ) && '' !== $id ) {
				$hash = hash( 'crc32b', $id );
				if ( ! in_array( $hash, $entry['ids'], true ) ) {
					$entry['ids'][] = $hash;
				}
			}
		}
		self::$found[ $source ] = $entry;
	}

	/**
	 * Forget everything recorded (tests, and a fresh request).
	 */
	public static function reset(): void {
		self::$fired = array();
		self::$found = array();
	}

	/**
	 * Print the marker comment.
	 */
	public static function print_marker(): void {
		echo "\n" . self::marker() . "\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Slugs and hex only, encoded as JSON.
	}

	/**
	 * The marker comment, 2,048 bytes at most.
	 */
	public static function marker(): string {
		$order = array_keys( Rules::KINDS );
		$found = array();
		$left  = self::MAX_IDS;
		foreach ( self::$found as $source => $entry ) {
			$ids              = array_slice( $entry['ids'], 0, $left );
			$found[ $source ] = array(
				'kinds' => array_values( array_intersect( $order, $entry['kinds'] ) ),
				'ids'   => $ids,
			);
			$left             = $left - count( $ids );
		}
		$data = array(
			'fired'   => self::$fired,
			'found'   => (object) $found,
			'added'   => (object) array(),
			'printed' => array(),
		);
		do {
			$out = '<!-- perfschema-check ' . wp_json_encode( $data ) . ' -->';
			if ( strlen( $out ) <= self::MAX_BYTES ) {
				break;
			}
			$cut = false;
			foreach ( array_reverse( array_keys( $found ) ) as $source ) {
				if ( $found[ $source ]['ids'] ) {
					array_pop( $found[ $source ]['ids'] );
					$cut = true;
					break;
				}
			}
			$data['found'] = (object) $found;
		} while ( $cut );
		return $out;
	}
}
