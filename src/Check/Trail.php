<?php
/**
 * Reads the breadcrumb trail a page shows (SPEC F9, "Reading a visible trail").
 *
 * @package Performant\SchemaMarkup
 */

namespace Performant\SchemaMarkup\Check;

use WP_HTML_Tag_Processor;

/**
 * Finds the first breadcrumb element of the body and returns the names it shows. No query, no request.
 */
final class Trail {

	private const SKIPPED = array( 'SCRIPT', 'STYLE', 'TEMPLATE', 'NOSCRIPT' );

	/**
	 * The names of the trail, cleaned, in order; empty when the page shows no trail of two names or more.
	 *
	 * @param string $html The page's HTML.
	 * @return string[]
	 */
	public static function read( string $html ): array {
		$p       = new WP_HTML_Tag_Processor( $html );
		$in_body = false === stripos( $html, '<body' ); // A fragment has no body tag: all of it counts.
		$skip    = '';
		$skipped = 0;
		$depth   = 0;
		$link    = null;
		$names   = array();
		$tail    = '';
		while ( $p->next_token() ) {
			$type = $p->get_token_type();
			if ( '#text' === $type ) {
				if ( $skipped > 0 || $depth < 1 ) {
					continue;
				}
				$text = Extractor::clean( (string) $p->get_modifiable_text() );
				if ( null !== $link ) {
					$link .= ' ' . $text;
				} elseif ( self::has_word( $text ) ) {
					$tail = self::trim( $text );
				}
				continue;
			}
			if ( '#tag' !== $type ) {
				continue;
			}
			$tag    = $p->get_tag();
			$closer = $p->is_tag_closer();
			if ( $skipped > 0 ) {
				if ( $tag === $skip ) {
					$skipped += $closer ? -1 : 1;
				}
				continue;
			}
			if ( 'BODY' === $tag ) {
				$in_body = ! $closer;
				continue;
			}
			if ( ! $in_body ) {
				continue;
			}
			if ( ! $closer && in_array( $tag, self::SKIPPED, true ) ) {
				// SCRIPT and STYLE are read whole, with no closing-tag token.
				if ( 'SCRIPT' !== $tag && 'STYLE' !== $tag ) {
					$skip    = $tag;
					$skipped = 1;
				}
				continue;
			}
			if ( 0 === $depth ) {
				if ( ! $closer && self::is_trail( $p ) ) {
					$depth = in_array( $tag, Extractor::VOID, true ) ? 0 : 1;
				}
				continue;
			}
			if ( in_array( $tag, Extractor::VOID, true ) ) {
				continue;
			}
			if ( 'A' === $tag ) {
				if ( $closer ) {
					$name = self::trim( (string) $link );
					if ( self::has_word( $name ) ) {
						$names[] = $name;
					}
					$link = null;
					$tail = '';
				} else {
					$link = '';
				}
			}
			$depth += $closer ? -1 : 1;
			if ( 0 === $depth ) {
				break;
			}
		}
		if ( '' !== $tail ) {
			$names[] = $tail;
		}
		return count( $names ) >= 2 ? $names : array();
	}

	/**
	 * What the trail starts with: `none`, `home`, `site` (the site title) or `other`.
	 *
	 * @param string[] $names    Trail::read()'s result.
	 * @param string   $site_name The site title.
	 */
	public static function shown( array $names, string $site_name ): string {
		if ( array() === $names ) {
			return 'none';
		}
		if ( 'home' === $names[0] ) {
			return 'home';
		}
		$site = Extractor::clean( $site_name );
		return '' !== $site && $site === $names[0] ? 'site' : 'other';
	}

	/**
	 * Whether the element is a breadcrumb: its aria-label or a class word says so.
	 *
	 * @param WP_HTML_Tag_Processor $p At an opening tag.
	 */
	private static function is_trail( WP_HTML_Tag_Processor $p ): bool {
		$label = $p->get_attribute( 'aria-label' );
		if ( is_string( $label ) && in_array( strtolower( trim( $label ) ), array( 'breadcrumb', 'breadcrumbs' ), true ) ) {
			return true;
		}
		$class = $p->get_attribute( 'class' );
		if ( ! is_string( $class ) ) {
			return false;
		}
		foreach ( (array) preg_split( '/[\s-]+/', strtolower( $class ) ) as $word ) {
			if ( 0 === strpos( (string) $word, 'breadcrumb' ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * A cleaned text without separators at its ends, such as "› Post title".
	 *
	 * @param string $text A text.
	 */
	private static function trim( string $text ): string {
		return Extractor::clean( (string) preg_replace( '/^[^\p{L}\p{N}]+|[^\p{L}\p{N}]+$/u', '', Extractor::clean( $text ) ) );
	}

	/**
	 * Whether a text holds a letter or a digit (separators such as "›" do not).
	 *
	 * @param string $text A cleaned text.
	 */
	private static function has_word( string $text ): bool {
		return 1 === preg_match( '/[\p{L}\p{N}]/u', $text );
	}
}
