<?php
/**
 * WP-CLI's API as far as src/Cli.php uses it, for PHPStan only (WP-CLI is not a dependency).
 *
 * @package Performant\SchemaMarkup
 */

namespace {
	class WP_CLI {
		/** @param string $name Name. @param callable $callable Callable. */
		public static function add_command( $name, $callable ) {}
		/** @param mixed $value Value. @param array<string,mixed> $assoc Options. */
		public static function print_value( $value, $assoc = array() ) {}
		/** @param string $message Message. */
		public static function log( $message ) {}
		/** @param string $message Message. */
		public static function success( $message ) {}
		/** @param string $message Message. @param bool|int $exit Exit. */
		public static function error( $message, $exit = true ) {}
		/**
		 * @param int $code Code.
		 * @return never
		 */
		public static function halt( $code ) {
			exit( $code );
		}
		/** @param string $key Key. @return mixed */
		public static function get_config( $key ) {}
	}
}

namespace WP_CLI\Utils {
	/** @param string $format Format. @param array<int,array<string,mixed>> $items Items. @param string[] $fields Fields. */
	function format_items( $format, $items, $fields ) {}
}
