<?php
/**
 * Lab stub: a block that is not valid JSON (a trailing comma) on single posts (SPEC §12).
 *
 * @package Performant\SchemaMarkup
 */

add_action(
	'wp_head',
	static function (): void {
		if ( is_singular( 'post' ) ) {
			echo '<script type="application/ld+json">{"@context":"https://schema.org","@type":"Article","headline":"Broken",}</script>' . "\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- a fixed string.
		}
	}
);
