<?php
/**
 * The one request a check makes to the site's own page (SPEC F1).
 *
 * @package Performant\SchemaMarkup
 */

namespace Performant\SchemaMarkup\Check;

use InvalidArgumentException;

/**
 * Fetches a page as a logged-out visitor and holds the short-lived check token.
 */
final class Fetcher {

	private const LIMIT     = 2097152;
	private const TOKEN_KEY = 'perfschema_check_token';
	private const TOKEN_TTL = 600;
	private const CURL      = array(
		28 => 'timeout',
		6  => 'dns',
		35 => 'tls',
		51 => 'tls',
		58 => 'tls',
		60 => 'tls',
		7  => 'refused',
	);

	/**
	 * Time of the last request, for the one-a-second pace.
	 *
	 * @var float
	 */
	private static float $last = 0.0;

	/**
	 * Pass on the previous batch's last request time.
	 *
	 * @param float $time Unix time with microseconds.
	 */
	public static function set_last( float $time ): void {
		self::$last = $time;
	}

	/**
	 * Request one of the site's own pages.
	 *
	 * @param string $url   An address on this site's host.
	 * @param string $token The check token.
	 * @return array{code: int, body: string, truncated: bool, location: string, error: string, ms: int}
	 * @throws InvalidArgumentException When the host is not this site's.
	 */
	public static function fetch( string $url, string $token ): array {
		$own  = strtolower( (string) wp_parse_url( home_url(), PHP_URL_HOST ) );
		$host = strtolower( (string) wp_parse_url( $url, PHP_URL_HOST ) );
		if ( '' === $host || $host !== $own ) {
			throw new InvalidArgumentException( 'The check only requests this site\'s own pages.' );
		}

		self::pace();

		$args = array(
			'timeout'             => 10,
			'redirection'         => 0,
			'limit_response_size' => self::LIMIT,
			'cookies'             => array(),
			'user-agent'          => 'PerformantSchemaMarkup/' . PERFSCHEMA_VERSION,
			// As core's loopback check: a local or self-signed certificate would otherwise always fail.
			'sslverify'           => apply_filters( 'https_local_ssl_verify', false ), // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Core hook.
		);
		$args = apply_filters( 'perfschema_check_request_args', $args, $url );

		$start      = microtime( true );
		$response   = wp_safe_remote_get( add_query_arg( 'perfschema_check', $token, $url ), $args );
		self::$last = microtime( true );
		$ms         = (int) round( ( self::$last - $start ) * 1000 );
		$result     = array(
			'code'      => 0,
			'body'      => '',
			'truncated' => false,
			'location'  => '',
			'error'     => '',
			'ms'        => $ms,
		);

		if ( is_wp_error( $response ) ) {
			$result['error'] = self::classify( $response->get_error_message() );
			return $result;
		}

		$code                = (int) wp_remote_retrieve_response_code( $response );
		$body                = wp_remote_retrieve_body( $response );
		$result['code']      = $code;
		$result['body']      = $body;
		$result['truncated'] = strlen( $body ) >= self::LIMIT;
		if ( in_array( $code, array( 301, 302, 307, 308 ), true ) ) {
			$location           = wp_remote_retrieve_header( $response, 'location' );
			$result['location'] = is_string( $location ) ? $location : '';
		}
		return $result;
	}

	/**
	 * Start a new token for a run or a single check.
	 */
	public static function new_token(): string {
		$token = wp_generate_password( 32, false );
		set_transient( self::TOKEN_KEY, $token, self::TOKEN_TTL );
		return $token;
	}

	/**
	 * Keep the current token for another ten minutes.
	 */
	public static function extend_token(): void {
		$token = get_transient( self::TOKEN_KEY );
		if ( is_string( $token ) && '' !== $token ) {
			set_transient( self::TOKEN_KEY, $token, self::TOKEN_TTL );
		}
	}

	/**
	 * Whether the given value is the current token.
	 *
	 * @param string $given Value from the request.
	 */
	public static function token_matches( string $given ): bool {
		$token = get_transient( self::TOKEN_KEY );
		return '' !== $given && is_string( $token ) && '' !== $token && hash_equals( $token, $given );
	}

	/**
	 * Wait until a second has passed since the last request.
	 */
	private static function pace(): void {
		$wait = self::$last + 1.0 - microtime( true );
		if ( $wait > 0 ) {
			usleep( (int) ceil( $wait * 1000000 ) );
		}
	}

	/**
	 * Map a transport error to one of our classes.
	 *
	 * @param string $message The WP_Error message.
	 */
	private static function classify( string $message ): string {
		if ( preg_match( '/cURL error (\d+)/', $message, $m ) && isset( self::CURL[ (int) $m[1] ] ) ) {
			return self::CURL[ (int) $m[1] ];
		}
		return 'other';
	}
}
