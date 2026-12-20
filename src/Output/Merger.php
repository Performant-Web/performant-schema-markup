<?php
/**
 * Adds only the properties another source's item lacks (SPEC F5).
 *
 * @package Performant\SchemaMarkup
 */

namespace Performant\SchemaMarkup\Output;

/**
 * Pure merge: their item stays as it is, we append what it is missing. Nothing is changed or removed.
 */
final class Merger {

	/**
	 * Merge our item into theirs.
	 *
	 * @param array<string, mixed> $theirs The other source's item.
	 * @param array<string, mixed> $ours   Our item for the same thing.
	 * @return array{item: array<string, mixed>, added: string[]}
	 */
	public static function merge( array $theirs, array $ours ): array {
		$added = array();
		foreach ( $ours as $key => $value ) {
			$key = (string) $key;
			// @-keywords describe the block or node, not a property (@id, @type, @context, @graph).
			if ( str_starts_with( $key, '@' ) || self::is_missing( $value ) ) {
				continue;
			}
			if ( array_key_exists( $key, $theirs ) && ! self::is_missing( $theirs[ $key ] ) ) {
				continue;
			}
			$theirs[ $key ] = $value;
			$added[]        = $key;
		}
		return array(
			'item'  => $theirs,
			'added' => $added,
		);
	}

	/**
	 * Missing is absent, null, an empty string or an empty list (SPEC F2). 0, false, "0" and spaces are values.
	 *
	 * @param mixed $value A property value.
	 */
	private static function is_missing( $value ): bool {
		return null === $value || '' === $value || array() === $value;
	}
}
