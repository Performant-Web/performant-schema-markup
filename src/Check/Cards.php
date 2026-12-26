<?php
/**
 * The social card findings of a page (SPEC F8): what its card tags lack, repeat or get wrong.
 *
 * @package Performant\SchemaMarkup
 */

namespace Performant\SchemaMarkup\Check;

/**
 * Pure: the page's card tags in, findings in F2's shape out. Prints nothing.
 */
final class Cards {

	private const CHECKED = array( 'og:title', 'og:description', 'og:image', 'og:url' );
	private const ADDRESS = array( 'og:url', 'og:image' );
	private const TEXTS   = array( 'og:title', 'og:description', 'twitter:title', 'twitter:description' );
	private const IMAGES  = array( 'og:image', 'twitter:image' );

	/**
	 * The card findings, in order: missing, duplicate, invalid, not shown.
	 *
	 * @param array<int, array{name: string, content: string, ours: bool}> $tags Extractor::extract()['tags'].
	 * @param array<string, mixed>                                         $page Extractor::extract()'s result, for its text and images.
	 * @return array<int, array<string, mixed>>
	 */
	public static function findings( array $tags, array $page ): array {
		$out = array();
		array_push( $out, ...self::missing( $tags ) );
		array_push( $out, ...self::duplicates( $tags ) );
		array_push( $out, ...self::invalid( $tags ) );
		array_push( $out, ...self::not_shown( $tags, (string) ( $page['text'] ?? '' ), (array) ( $page['images'] ?? array() ) ) );
		return $out;
	}

	/**
	 * One finding naming the checked tags that have no non-empty content.
	 *
	 * @param array<int, array{name: string, content: string, ours: bool}> $tags The tags.
	 * @return array<int, array<string, mixed>>
	 */
	private static function missing( array $tags ): array {
		$present = array();
		foreach ( $tags as $tag ) {
			if ( '' !== trim( $tag['content'] ) ) {
				$present[ $tag['name'] ] = true;
			}
		}
		$lacking = array_values( array_filter( self::CHECKED, static fn( string $name ): bool => ! isset( $present[ $name ] ) ) );
		if ( array() === $lacking ) {
			return array();
		}
		/* translators: %s: a list of card tag names, such as "og:title and og:image". */
		$message = sprintf( __( 'Shared links to this page may show no %s.', 'performant-schema-markup' ), self::join( $lacking ) );
		return array( self::finding( 'card_missing', 'warning', implode( ',', $lacking ), $message, __( 'Add it in your SEO plugin or theme.', 'performant-schema-markup' ) ) );
	}

	/**
	 * One finding per tag name that appears more than once.
	 *
	 * @param array<int, array{name: string, content: string, ours: bool}> $tags The tags.
	 * @return array<int, array<string, mixed>>
	 */
	private static function duplicates( array $tags ): array {
		$count = array();
		$ours  = array();
		foreach ( $tags as $tag ) {
			$count[ $tag['name'] ] = ( $count[ $tag['name'] ] ?? 0 ) + 1;
			$ours[ $tag['name'] ]  = ! empty( $ours[ $tag['name'] ] ) || $tag['ours'];
		}
		$out = array();
		foreach ( $count as $name => $n ) {
			if ( $n < 2 ) {
				continue;
			}
			$name = (string) $name;
			/* translators: 1: a card tag name, 2: how many times it is printed. */
			$message = sprintf( __( '%1$s is printed %2$d times on this page.', 'performant-schema-markup' ), $name, $n );
			$finding = self::finding( 'card_duplicate', 'error', $name, $message, Rules::page_fix( 'duplicate', $ours[ $name ] ? 'ours' : '' ) );
			if ( $ours[ $name ] ) {
				$finding['ours'] = true;
			}
			$out[] = $finding;
		}
		return $out;
	}

	/**
	 * One finding per og:url or og:image tag whose content is not a full web address.
	 *
	 * @param array<int, array{name: string, content: string, ours: bool}> $tags The tags.
	 * @return array<int, array<string, mixed>>
	 */
	private static function invalid( array $tags ): array {
		$out = array();
		foreach ( $tags as $tag ) {
			if ( in_array( $tag['name'], self::ADDRESS, true ) && ! Rules::passes( 'absolute_url', trim( $tag['content'] ), array(), '' ) ) {
				/* translators: %s: a card tag name. */
				$message = sprintf( __( '%s must be a full web address.', 'performant-schema-markup' ), $tag['name'] );
				$out[]   = self::finding( 'card_invalid', 'error', $tag['name'], $message, __( 'Fix it where it is printed.', 'performant-schema-markup' ) );
			}
		}
		return $out;
	}

	/**
	 * Our tags whose text or image the page does not show.
	 *
	 * @param array<int, array{name: string, content: string, ours: bool}> $tags   The tags.
	 * @param string                                                       $text   The page's cleaned text.
	 * @param string[]                                                     $images The page's image addresses.
	 * @return array<int, array<string, mixed>>
	 */
	private static function not_shown( array $tags, string $text, array $images ): array {
		$out = array();
		foreach ( $tags as $tag ) {
			$is_text = in_array( $tag['name'], self::TEXTS, true );
			if ( ! $tag['ours'] || ! ( $is_text || in_array( $tag['name'], self::IMAGES, true ) ) || '' === trim( $tag['content'] ) ) {
				continue;
			}
			if ( Visible::is_shown( $is_text ? 'headline' : 'image', $tag['content'], $text, $images ) ) {
				continue;
			}
			$finding = self::finding( 'not_shown_ours', 'error', $tag['name'], Rules::page_message( 'not_shown_ours', $tag['name'] ), Rules::page_fix( 'not_shown_ours' ) );
			$out[]   = $finding;
		}
		return $out;
	}

	/**
	 * A finding in F2's shape.
	 *
	 * @param string $code     Finding code.
	 * @param string $level    `error` or `warning`.
	 * @param string $property The tag name, or the tag names comma-separated.
	 * @param string $message  What is wrong.
	 * @param string $fix      What to do.
	 * @return array<string, mixed>
	 */
	private static function finding( string $code, string $level, string $property, string $message, string $fix ): array {
		return array(
			'code'       => $code,
			'level'      => $level,
			'kind'       => 'social',
			'item'       => null,
			'rule'       => '',
			'property'   => $property,
			'message'    => $message,
			'fix'        => $fix,
			'learn_more' => '',
		);
	}

	/**
	 * Words joined with ", " and a final " and ".
	 *
	 * @param string[] $words The words.
	 */
	private static function join( array $words ): string {
		$last = (string) array_pop( $words );
		if ( array() === $words ) {
			return $last;
		}
		/* translators: 1: a list of names separated by commas, 2: the last name. */
		return sprintf( __( '%1$s and %2$s', 'performant-schema-markup' ), implode( ', ', $words ), $last );
	}
}
