<?php
/**
 * Records what other sources print and prints the check marker (SPEC F1, F5).
 *
 * @package Performant\SchemaMarkup
 */

namespace Performant\SchemaMarkup\Output;

use Performant\SchemaMarkup\Check\Fetcher;
use Performant\SchemaMarkup\Check\Rules;
use Performant\SchemaMarkup\Settings;

/**
 * Request-scoped record of the known sources, and the marker comment. Prints our own block.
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
	 * Kinds this request wants, once computed.
	 *
	 * @var string[]|null
	 */
	private static ?array $wanted = null;

	/**
	 * Per kind: properties we added to another source's item.
	 *
	 * @var array<string, string[]>
	 */
	private static array $added = array();

	/**
	 * Kinds we printed as whole items.
	 *
	 * @var string[]
	 */
	private static array $printed = array();

	/**
	 * Per source: kinds seen and hashed ids.
	 *
	 * @var array<string, array{kinds: string[], ids: string[]}>
	 */
	private static array $found = array();

	/**
	 * Hook what the request needs: nothing, unless the site is switched on or the request carries a check token.
	 */
	public static function register(): void {
		if ( is_admin() || wp_doing_ajax() || wp_doing_cron() || ( defined( 'REST_REQUEST' ) && REST_REQUEST ) ) {
			return;
		}
		$token = isset( $_GET['perfschema_check'] ) ? sanitize_text_field( wp_unslash( $_GET['perfschema_check'] ) ) : null; // phpcs:ignore WordPress.Security.NonceVerification.Recommended, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- The token is the check; sanitised here.
		if ( null === $token && ! (int) Settings::get()['enabled'] ) {
			return;
		}
		add_action(
			'wp',
			static function () use ( $token ): void {
				self::start( $token );
			},
			0
		);
	}

	/**
	 * Once the main query is known: start the adapters and our block where something is wanted, and the marker on a right token.
	 *
	 * @param string|null $token The check argument, if any.
	 */
	public static function start( ?string $token ): void {
		$checking = null !== $token && Fetcher::token_matches( $token );
		if ( $checking ) {
			add_action( 'wp_footer', array( self::class, 'print_marker' ), PHP_INT_MAX );
		}
		self::$wanted = self::wanted();
		$wanted       = self::$wanted;
		if ( array() === $wanted && ! $checking ) {
			return;
		}
		GraphAdapter::listen();
		if ( $checking || in_array( 'product', $wanted, true ) ) {
			WooAdapter::listen();
		}
		if ( array() !== array_diff( $wanted, array( 'social' ) ) ) {
			add_action( 'wp_head', array( self::class, 'print_block' ), 99 );
		}
		if ( in_array( 'social', $wanted, true ) ) {
			add_action( 'wp_head', array( SocialCards::class, 'print_tags' ), 99 );
		}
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
	 * Whether this request wants a kind (computed once per request).
	 *
	 * @param string $kind Kind slug.
	 */
	public static function wants( string $kind ): bool {
		self::$wanted = self::$wanted ?? self::wanted();
		return in_array( $kind, self::$wanted, true );
	}

	/**
	 * The kinds this request wants, from the main query and the autoloaded settings only (SPEC F5).
	 *
	 * @return string[]
	 */
	public static function wanted(): array {
		$settings = Settings::get();
		$wanted   = array();
		if ( ! (int) $settings['enabled'] ) {
			return $wanted;
		}
		$on   = static fn( string $kind ): bool => 1 === (int) $settings['kinds'][ $kind ] && 1 === (int) $settings['ready'][ $kind ];
		$page = ! is_paged() && (int) get_query_var( 'page' ) <= 1;
		$post = is_singular() ? get_queried_object() : null;
		$post = $post instanceof \WP_Post ? $post : null;
		if ( $page && is_front_page() && $on( 'organization' ) && 1 === (int) $settings['org_name'] ) {
			$wanted[] = 'organization';
		}
		if ( $page && $post && $on( 'article' ) && null !== Settings::article_type( $post->post_type )
			&& ! Settings::is_pending( $post->post_type ) && ! post_password_required( $post ) ) {
			$wanted[] = 'article';
		}
		if ( $post && 'product' === $post->post_type && class_exists( 'WooCommerce' ) && $on( 'product' ) && ! post_password_required( $post ) ) {
			$wanted[] = 'product';
		}
		if ( $on( 'social' ) && null !== self::social_group( $page, $post ) ) {
			$wanted[] = 'social';
		}
		return $wanted;
	}

	/**
	 * The social group of this request, or null when it wants no card tags (SPEC F8).
	 *
	 * @param bool          $page Whether this is the first page.
	 * @param \WP_Post|null $post The queried singular post, if any.
	 */
	public static function social_group( bool $page, ?\WP_Post $post ): ?string {
		if ( null === $post ) {
			return $page && is_front_page() ? 'front' : null;
		}
		if ( ! $page || post_password_required( $post ) ) {
			return null;
		}
		if ( 'product' === $post->post_type ) {
			return class_exists( 'WooCommerce' ) ? 'product' : null;
		}
		if ( null !== Settings::article_type( $post->post_type ) && ! Settings::is_pending( $post->post_type ) ) {
			return $post->post_type;
		}
		return null;
	}

	/**
	 * Print our own block, unless Yoast SEO or Rank Math filtered the graph (they get our items through the adapter).
	 */
	public static function print_block(): void {
		if ( in_array( 'yoast', self::$fired, true ) || in_array( 'rankmath', self::$fired, true ) ) {
			return;
		}
		$items = array();
		if ( self::wants( 'organization' ) ) {
			$items['organization'] = Builder::organization();
		}
		$post = get_queried_object();
		if ( self::wants( 'article' ) && $post instanceof \WP_Post ) {
			$items['article'] = Builder::article( $post );
		}
		$items = array_filter( $items );
		if ( array() === $items ) {
			return;
		}
		foreach ( array_keys( $items ) as $kind ) {
			self::printed( $kind );
		}
		$json = wp_json_encode(
			array(
				'@context' => 'https://schema.org',
				'@graph'   => array_values( $items ),
			),
			JSON_HEX_TAG | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE
		);
		echo "\n<script type=\"application/ld+json\" data-perfschema>" . $json . "</script>\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- JSON with < and > hex-encoded.
	}

	/**
	 * Note properties we added to another source's item.
	 *
	 * @param string   $kind       Kind slug.
	 * @param string[] $properties Property names.
	 */
	public static function added( string $kind, array $properties ): void {
		self::$added[ $kind ] = array_values( array_unique( array_merge( self::$added[ $kind ] ?? array(), $properties ) ) );
	}

	/**
	 * Note a kind we put in as a whole item.
	 *
	 * @param string $kind Kind slug.
	 */
	public static function printed( string $kind ): void {
		if ( ! in_array( $kind, self::$printed, true ) ) {
			self::$printed[] = $kind;
		}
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
		self::$fired   = array();
		self::$found   = array();
		self::$wanted  = null;
		self::$added   = array();
		self::$printed = array();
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
			'added'   => (object) array_filter( array_replace( array_fill_keys( $order, null ), self::$added ) ),
			'printed' => array_values( array_intersect( array_merge( $order, array( 'social' ) ), self::$printed ) ),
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
