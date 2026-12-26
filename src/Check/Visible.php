<?php
/**
 * Decides whether a marked-up value is shown on the page (SPEC F2).
 *
 * @package Performant\SchemaMarkup
 */

namespace Performant\SchemaMarkup\Check;

/**
 * One pure function: is this value of this property shown on this page. No request, no query.
 *
 * A missing value returns false; the caller records it as no_value (F4), not this class.
 */
final class Visible {

	/**
	 * Whether a value of a property is shown on the page.
	 *
	 * @param string   $property The property: headline, name, author, brand, email, address, telephone or image.
	 * @param mixed    $value    The value as marked up (a string, an object, or a list of either).
	 * @param string   $text     The page's text, as Extractor::extract() cleaned it.
	 * @param string[] $images   The page's image addresses, from Extractor::extract().
	 * @return bool
	 */
	public static function is_shown( string $property, mixed $value, string $text, array $images ): bool {
		if ( self::is_missing( $value ) ) {
			return false;
		}
		if ( 'openingHoursSpecification' === $property ) {
			return self::hours_shown( $value, $text ); // Every row, not any one.
		}
		if ( is_array( $value ) && self::is_list( $value ) ) {
			return self::any_member_shown( $property, $value, $text, $images );
		}

		switch ( $property ) {
			case 'headline':
			case 'name':
			case 'email':
				return self::text_shown( self::scalar_text( $value ), $text );
			case 'author':
			case 'brand':
				return self::text_shown( self::name_of( $value ), $text );
			case 'address':
				return self::text_shown( self::address_text( $value ), $text );
			case 'priceRange':
				return self::text_shown( self::scalar_text( $value ), $text );
			case 'telephone':
				return self::telephone_shown( $value, $text );
			case 'image':
				return self::image_shown( $value, $images );
			default:
				return false;
		}
	}

	/**
	 * Whether a list is shown because any one of its members is.
	 *
	 * @param string            $property The property.
	 * @param array<int, mixed> $members  The list.
	 * @param string            $text     The page's text.
	 * @param string[]          $images   The page's image addresses.
	 * @return bool
	 */
	private static function any_member_shown( string $property, array $members, string $text, array $images ): bool {
		// Each member is read as its own value, so a list of authors or addresses needs only one to be shown.
		foreach ( $members as $member ) {
			if ( self::is_shown( $property, $member, $text, $images ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Null, a blank string and an empty list are all missing.
	 *
	 * @param mixed $value The value.
	 * @return bool
	 */
	private static function is_missing( mixed $value ): bool {
		if ( null === $value ) {
			return true;
		}
		if ( is_string( $value ) ) {
			return '' === trim( $value );
		}
		return is_array( $value ) && array() === $value;
	}

	/**
	 * Whether an array is a list (keys 0..n-1). PHP 8.0 has no array_is_list().
	 *
	 * @param array<mixed> $value The array.
	 * @return bool
	 */
	private static function is_list( array $value ): bool {
		return array_keys( $value ) === range( 0, count( $value ) - 1 );
	}

	/**
	 * A scalar as text; anything else is no text.
	 *
	 * @param mixed $value The value.
	 * @return string
	 */
	private static function scalar_text( mixed $value ): string {
		if ( is_string( $value ) || is_int( $value ) || is_float( $value ) ) {
			return (string) $value;
		}
		return '';
	}

	/**
	 * The text of a name-like value: a plain string, or an object's name.
	 *
	 * @param mixed $value The value.
	 * @return string
	 */
	private static function name_of( mixed $value ): string {
		if ( is_array( $value ) ) {
			return self::scalar_text( $value['name'] ?? '' );
		}
		return self::scalar_text( $value );
	}

	/**
	 * The text of an address: its street address, or its postal code when there is no street address.
	 *
	 * @param mixed $value A plain string or a PostalAddress object.
	 * @return string
	 */
	private static function address_text( mixed $value ): string {
		if ( ! is_array( $value ) ) {
			return self::scalar_text( $value );
		}
		$street = self::scalar_text( $value['streetAddress'] ?? '' );
		return '' !== trim( $street ) ? $street : self::scalar_text( $value['postalCode'] ?? '' );
	}

	/**
	 * A text value is shown when the page's text contains it after the same clean-up.
	 *
	 * @param string $value The value's text.
	 * @param string $text  The page's cleaned text.
	 * @return bool
	 */
	private static function text_shown( string $value, string $text ): bool {
		$clean = Extractor::clean( $value );
		return '' !== $clean && str_contains( $text, $clean );
	}

	/**
	 * Opening hours are shown when the text holds every readable `opens` time as H:MM or HH:MM.
	 * A value with no readable `opens` (a plain string, say) gives no finding, so it counts as shown.
	 *
	 * @param mixed  $value The specification, one member or a list.
	 * @param string $text  The page's cleaned text.
	 * @return bool
	 */
	private static function hours_shown( mixed $value, string $text ): bool {
		$members = is_array( $value ) && self::is_list( $value ) ? $value : array( $value );
		foreach ( $members as $member ) {
			$opens = is_array( $member ) && is_string( $member['opens'] ?? null ) ? $member['opens'] : '';
			if ( 1 !== preg_match( '/^(\d{2}):(\d{2})$/', $opens, $time ) ) {
				continue;
			}
			$forms = array_unique( array( $opens, (int) $time[1] . ':' . $time[2] ) );
			$found = false;
			foreach ( $forms as $form ) {
				if ( 1 === preg_match( '/(?<!\d)' . preg_quote( $form, '/' ) . '(?!\d)/', $text ) ) {
					$found = true;
					break;
				}
			}
			if ( ! $found ) {
				return false;
			}
		}
		return true;
	}

	/**
	 * A telephone is shown when the page's digits contain the number's last 7 digits (all of them, when it has fewer).
	 *
	 * @param mixed  $value The number as marked up.
	 * @param string $text  The page's cleaned text.
	 * @return bool
	 */
	private static function telephone_shown( mixed $value, string $text ): bool {
		$digits = (string) preg_replace( '/\D/', '', self::scalar_text( $value ) );
		if ( '' === $digits ) {
			return false;
		}
		$needle = strlen( $digits ) > 7 ? substr( $digits, -7 ) : $digits;
		return str_contains( (string) preg_replace( '/\D/', '', $text ), $needle );
	}

	/**
	 * An image is shown when one of the page's image addresses contains the image's file stem.
	 *
	 * @param mixed    $value  The image's address, or an ImageObject read by its url, then its contentUrl.
	 * @param string[] $images The page's image addresses.
	 * @return bool
	 */
	private static function image_shown( mixed $value, array $images ): bool {
		$stem = self::image_stem( self::image_address( $value ) );
		if ( '' === $stem ) {
			return false;
		}
		foreach ( $images as $image ) {
			if ( str_contains( strtolower( $image ), $stem ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * The address of an image: a plain string, or an ImageObject's url, then its contentUrl.
	 *
	 * @param mixed $value The image as marked up.
	 * @return string
	 */
	private static function image_address( mixed $value ): string {
		if ( ! is_array( $value ) ) {
			return self::scalar_text( $value );
		}
		$url = self::scalar_text( $value['url'] ?? '' );
		return '' !== trim( $url ) ? $url : self::scalar_text( $value['contentUrl'] ?? '' );
	}

	/**
	 * The file name without its extension, with a trailing -<width>x<height>, -scaled or -rotated removed (each once, in that order).
	 *
	 * WordPress adds the sizes to a copy that a theme shows, so the stem is what both the upload and its copies share.
	 *
	 * @param string $address The image's address.
	 * @return string The stem, lower-cased; empty when there is no file name.
	 */
	private static function image_stem( string $address ): string {
		$path = (string) preg_replace( '/[?#].*$/', '', trim( $address ) );
		$stem = pathinfo( $path, PATHINFO_FILENAME );
		$stem = (string) preg_replace( '/-\d+x\d+$/', '', $stem, 1 );
		$stem = (string) preg_replace( '/-scaled$/', '', $stem, 1 );
		$stem = (string) preg_replace( '/-rotated$/', '', $stem, 1 );
		return strtolower( $stem );
	}
}
