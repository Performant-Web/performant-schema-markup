<?php
/**
 * Reads a page's HTML into items, text, images and notes (SPEC F1).
 *
 * @package Performant\SchemaMarkup
 */

namespace Performant\SchemaMarkup\Check;

use WP_HTML_Tag_Processor;

/**
 * Pure reader: HTML in, a structured page out. No request, no query, no storage.
 */
final class Extractor {

	private const MAX_ITEMS  = 50;
	private const MAX_DEPTH  = 3;
	private const SKIPPED    = array( 'NOSCRIPT', 'TEMPLATE' );
	public const VOID        = array( 'AREA', 'BASE', 'BR', 'COL', 'EMBED', 'HR', 'IMG', 'INPUT', 'LINK', 'META', 'SOURCE', 'TRACK', 'WBR' );
	private const MAX_TAGS   = 40;
	private const IMAGE_ATTS = array( 'src', 'srcset', 'data-src', 'data-srcset' );

	/**
	 * Read a page.
	 *
	 * @param string $html      The page's HTML.
	 * @param bool   $truncated Whether the fetcher cut the body at its size limit.
	 * @return array{items: array<int, array<string, mixed>>, unparsable: string[], text: string, images: string[], marker: array<string, mixed>, notes: string[], tags: array<int, array{name: string, content: string, ours: bool}>}
	 */
	public static function extract( string $html, bool $truncated = false ): array {
		$scan   = self::scan_tags( $html );
		$raw    = array();
		$bad    = array();
		$ours   = array();
		$notes  = $scan['notes'];
		$marker = self::read_marker( $html );
		if ( $scan['more_tags'] ) {
			$notes[] = 'partial';
		}

		foreach ( $scan['blocks'] as $index => $block ) {
			$data = json_decode( $block['text'], true );
			if ( JSON_ERROR_NONE !== json_last_error() ) {
				$bad[] = mb_substr( $block['text'], 0, 200 );
				continue;
			}
			$ours[ $index ] = $block['ours'];
			foreach ( self::objects_of( $data ) as $obj ) {
				$raw[] = array(
					'block' => $index,
					'data'  => $obj,
				);
			}
		}

		$items = self::merge_by_id( $raw );
		if ( count( $items ) > self::MAX_ITEMS || $truncated ) {
			$notes[] = 'partial';
		}
		$items = array_slice( $items, 0, self::MAX_ITEMS );
		$items = self::finish_items( $items, $ours, $marker );

		return array(
			'items'      => $items,
			'unparsable' => $bad,
			'text'       => self::page_text( $html ),
			'images'     => array_values( array_unique( $scan['images'] ) ),
			'marker'     => $marker,
			'notes'      => array_values( array_unique( $notes ) ),
			'tags'       => $scan['tags'],
		);
	}

	/**
	 * Clean a text the way page text is cleaned, so values and page compare equal.
	 *
	 * @param string $text Any text.
	 * @return string Entities decoded, white space collapsed, trimmed, lower-cased.
	 */
	public static function clean( string $text ): string {
		$text = html_entity_decode( $text, ENT_QUOTES | ENT_HTML5, 'UTF-8' );
		$text = (string) preg_replace( '/\s+/u', ' ', $text );
		return mb_strtolower( trim( $text ) );
	}

	/**
	 * One pass over every tag: JSON-LD blocks, image addresses and the other-format note.
	 *
	 * @param string $html The page's HTML.
	 * @return array{blocks: array<int, array{text: string, ours: bool}>, images: string[], notes: string[], tags: array<int, array{name: string, content: string, ours: bool}>, more_tags: bool}
	 */
	private static function scan_tags( string $html ): array {
		$p      = new WP_HTML_Tag_Processor( $html );
		$blocks = array();
		$images = array();
		$notes  = array();
		$tags   = array();
		$more   = false;
		while ( $p->next_tag() ) {
			$tag = $p->get_tag();
			if ( 'META' === $tag ) {
				$card = self::card_tag( $p );
				if ( null !== $card && count( $tags ) >= self::MAX_TAGS ) {
					$more = true;
				} elseif ( null !== $card ) {
					$tags[] = $card;
				}
			}
			if ( null !== $p->get_attribute( 'itemscope' ) || null !== $p->get_attribute( 'typeof' ) ) {
				$notes[] = 'other_format';
			}
			if ( 'SCRIPT' === $tag ) {
				$type = $p->get_attribute( 'type' );
				if ( is_string( $type ) && 'application/ld+json' === strtolower( trim( $type ) ) ) {
					$blocks[] = array(
						'text' => (string) $p->get_modifiable_text(),
						'ours' => null !== $p->get_attribute( 'data-perfschema' ),
					);
				}
			} elseif ( 'IMG' === $tag || 'SOURCE' === $tag ) {
				foreach ( self::IMAGE_ATTS as $att ) {
					$value = $p->get_attribute( $att );
					if ( is_string( $value ) ) {
						array_push( $images, ...self::addresses( $value, str_ends_with( $att, 'srcset' ) ) );
					}
				}
			}
		}
		return array(
			'blocks'    => $blocks,
			'images'    => $images,
			'notes'     => $notes,
			'tags'      => $tags,
			'more_tags' => $more,
		);
	}

	/**
	 * A card tag: a meta whose property starts with og: or whose name starts with twitter: (SPEC F8).
	 *
	 * @param WP_HTML_Tag_Processor $p The processor, on a META tag.
	 * @return array{name: string, content: string, ours: bool}|null
	 */
	private static function card_tag( WP_HTML_Tag_Processor $p ): ?array {
		foreach ( array(
			'property' => 'og:',
			'name'     => 'twitter:',
		) as $att => $prefix ) {
			$value = $p->get_attribute( $att );
			if ( is_string( $value ) && str_starts_with( strtolower( trim( $value ) ), $prefix ) ) {
				$content = $p->get_attribute( 'content' );
				return array(
					'name'    => strtolower( trim( $value ) ),
					'content' => is_string( $content ) ? $content : '',
					'ours'    => null !== $p->get_attribute( 'data-perfschema' ),
				);
			}
		}
		return null;
	}

	/**
	 * Addresses in an attribute value; a srcset gives each candidate's address.
	 *
	 * @param string $value  Attribute value.
	 * @param bool   $is_set Whether it is a srcset.
	 * @return string[]
	 */
	private static function addresses( string $value, bool $is_set ): array {
		if ( ! $is_set ) {
			return '' === trim( $value ) ? array() : array( trim( $value ) );
		}
		$out = array();
		foreach ( explode( ',', $value ) as $candidate ) {
			$parts = preg_split( '/\s+/', trim( $candidate ) );
			if ( is_array( $parts ) && '' !== $parts[0] ) {
				$out[] = $parts[0];
			}
		}
		return $out;
	}

	/**
	 * The page's visible text: title and body text without hidden parts, plus every alt value.
	 *
	 * @param string $html The page's HTML.
	 * @return string Cleaned text.
	 */
	private static function page_text( string $html ): string {
		$p     = new WP_HTML_Tag_Processor( $html );
		$parts = array();
		$name  = '';
		$depth = 0;
		while ( $p->next_token() ) {
			$type = $p->get_token_type();
			if ( '#tag' !== $type ) {
				if ( '#text' === $type && 0 === $depth ) {
					$parts[] = (string) $p->get_modifiable_text();
				}
				continue;
			}
			$tag    = $p->get_tag();
			$closer = $p->is_tag_closer();
			if ( $depth > 0 ) {
				if ( $tag === $name ) {
					$depth += $closer ? -1 : 1;
				}
				continue;
			}
			if ( $closer ) {
				continue;
			}
			// The processor reads SCRIPT and STYLE (and TITLE, whose text we keep) whole, with no closing-tag token.
			if ( 'TITLE' === $tag ) {
				$parts[] = (string) $p->get_modifiable_text();
			}
			if ( 'SCRIPT' === $tag || 'STYLE' === $tag ) {
				continue;
			}
			$alt = $p->get_attribute( 'alt' );
			if ( is_string( $alt ) ) {
				$parts[] = ' ' . $alt . ' ';
			}
			$hidden = in_array( $tag, self::SKIPPED, true ) || null !== $p->get_attribute( 'hidden' );
			if ( $hidden && ! in_array( $tag, self::VOID, true ) ) {
				$name  = $tag;
				$depth = 1;
			}
		}
		return self::clean( implode( ' ', $parts ) );
	}

	/**
	 * The last perfschema-check comment, or the empty marker when absent or invalid.
	 *
	 * @param string $html The page's HTML.
	 * @return array<string, mixed>
	 */
	private static function read_marker( string $html ): array {
		$marker = array(
			'fired'   => array(),
			'found'   => array(),
			'added'   => array(),
			'printed' => array(),
		);
		if ( ! preg_match_all( '/<!--\s*perfschema-check\s+(\{.*?\})\s*-->/s', $html, $m ) ) {
			return $marker;
		}
		$data = json_decode( (string) end( $m[1] ), true );
		if ( ! is_array( $data ) ) {
			return $marker;
		}
		foreach ( array_keys( $marker ) as $key ) {
			if ( ! isset( $data[ $key ] ) || ! is_array( $data[ $key ] ) ) {
				return $marker;
			}
		}
		return array_intersect_key( $data, $marker );
	}

	/**
	 * The item objects a decoded block holds.
	 *
	 * @param mixed $data Decoded JSON.
	 * @return array<int, array<string, mixed>> Objects that have an @type.
	 */
	private static function objects_of( $data ): array {
		if ( ! is_array( $data ) ) {
			return array();
		}
		if ( ! self::is_list( $data ) ) {
			$data = isset( $data['@graph'] ) && is_array( $data['@graph'] ) ? $data['@graph'] : array( $data );
		}
		$out = array();
		foreach ( $data as $obj ) {
			if ( is_array( $obj ) && ! self::is_list( $obj ) && self::types_of( $obj ) ) {
				$out[] = $obj;
			}
		}
		return $out;
	}

	/**
	 * Whether an array is a JSON list (PHP 8.0 has no array_is_list).
	 *
	 * @param array<mixed> $value Decoded JSON array.
	 * @return bool
	 */
	private static function is_list( array $value ): bool {
		return array_keys( $value ) === range( 0, count( $value ) - 1 ) || array() === $value;
	}

	/**
	 * The @type values of an object.
	 *
	 * @param array<string, mixed> $obj An item.
	 * @return string[]
	 */
	private static function types_of( array $obj ): array {
		$type = $obj['@type'] ?? array();
		$type = is_array( $type ) ? $type : array( $type );
		return array_values( array_filter( $type, 'is_string' ) );
	}

	/**
	 * Fold items with the same non-empty @id into the first one; the first value of each property wins.
	 *
	 * @param array<int, array{block: int, data: array<string, mixed>}> $raw Items in document order.
	 * @return array<int, array{block: int, data: array<string, mixed>}>
	 */
	private static function merge_by_id( array $raw ): array {
		$out  = array();
		$seen = array();
		foreach ( $raw as $item ) {
			$id = $item['data']['@id'] ?? '';
			if ( ! is_string( $id ) || '' === $id ) {
				$out[] = $item;
			} elseif ( isset( $seen[ $id ] ) ) {
				$at         = $seen[ $id ];
				$out[ $at ] = array(
					'block' => $out[ $at ]['block'],
					'data'  => $out[ $at ]['data'] + $item['data'],
				);
			} else {
				$seen[ $id ] = count( $out );
				$out[]       = $item;
			}
		}
		return $out;
	}

	/**
	 * Resolve references and add types, kind, id and source to each item.
	 *
	 * @param array<int, array{block: int, data: array<string, mixed>}> $items  Merged items.
	 * @param array<int, bool>                                          $ours   Block index => has data-perfschema.
	 * @param array<string, mixed>                                      $marker The page's marker.
	 * @return array<int, array<string, mixed>>
	 */
	private static function finish_items( array $items, array $ours, array $marker ): array {
		$by_id   = array();
		$found   = array();
		$sources = array();
		foreach ( $items as $i => $item ) {
			$id = is_string( $item['data']['@id'] ?? null ) ? $item['data']['@id'] : '';
			if ( '' !== $id ) {
				$by_id[ $id ] = $item['data'];
			}
			$found[ $i ] = self::is_ours( $id, ! empty( $ours[ $item['block'] ] ) ) ? 'ours' : self::line_two_source( $id, $marker );
			if ( '' !== $found[ $i ] && ! isset( $sources[ $item['block'] ] ) ) {
				$sources[ $item['block'] ] = $found[ $i ];
			}
		}
		$out = array();
		foreach ( $items as $i => $item ) {
			$id     = is_string( $item['data']['@id'] ?? null ) ? $item['data']['@id'] : '';
			$types  = self::types_of( $item['data'] );
			$source = $found[ $i ];
			if ( '' === $source ) {
				$source = '' === $id ? ( $sources[ $item['block'] ] ?? 'other' ) : 'other';
			}
			$out[] = array(
				'types'  => $types,
				'kind'   => Rules::kind_of( $types ),
				'id'     => $id,
				'source' => $source,
				'block'  => $item['block'],
				'data'   => self::resolve_all( $item['data'], 0, $by_id ),
			);
		}
		return $out;
	}

	/**
	 * Whether an item is ours: its block carries data-perfschema, or its @id has our suffix.
	 *
	 * @param string $id        Item @id.
	 * @param bool   $own_block Whether the block's script has data-perfschema.
	 * @return bool
	 */
	private static function is_ours( string $id, bool $own_block ): bool {
		return $own_block || str_contains( $id, '#/perfschema/' );
	}

	/**
	 * The known source whose marker ids hold this @id's hash.
	 *
	 * @param string               $id     Item @id.
	 * @param array<string, mixed> $marker The page's marker.
	 * @return string Source slug, or '' when none.
	 */
	private static function line_two_source( string $id, array $marker ): string {
		if ( '' === $id ) {
			return '';
		}
		$hash = hash( 'crc32b', $id );
		foreach ( array_keys( Rules::SOURCES ) as $source ) {
			$ids = $marker['found'][ $source ]['ids'] ?? null;
			if ( 'ours' !== $source && 'other' !== $source && is_array( $ids ) && in_array( $hash, $ids, true ) ) {
				return $source;
			}
		}
		return '';
	}

	/**
	 * Resolve @id references in every property of an object.
	 *
	 * @param array<string, mixed>        $data  Item or nested object.
	 * @param int                         $depth Steps already followed.
	 * @param array<string, array<mixed>> $by_id Items on the page by @id.
	 * @return array<string, mixed>
	 */
	private static function resolve_all( array $data, int $depth, array $by_id ): array {
		foreach ( $data as $key => $value ) {
			if ( '@id' !== $key && is_array( $value ) ) {
				$data[ $key ] = self::resolve( $value, $depth, $by_id );
			}
		}
		return $data;
	}

	/**
	 * Resolve one value: a bare reference becomes the item it names, up to three steps deep.
	 *
	 * @param array<mixed>                $value Property value.
	 * @param int                         $depth Steps already followed.
	 * @param array<string, array<mixed>> $by_id Items on the page by @id.
	 * @return array<mixed>
	 */
	private static function resolve( array $value, int $depth, array $by_id ): array {
		if ( 1 === count( $value ) && is_string( $value['@id'] ?? null ) ) {
			if ( $depth < self::MAX_DEPTH && isset( $by_id[ $value['@id'] ] ) ) {
				return self::resolve_all( $by_id[ $value['@id'] ], $depth + 1, $by_id );
			}
			return $value;
		}
		foreach ( $value as $key => $member ) {
			if ( is_array( $member ) ) {
				$value[ $key ] = self::resolve( $member, $depth, $by_id );
			}
		}
		return $value;
	}
}
