<?php
/**
 * Listens on WooCommerce's product markup filter (SPEC F5).
 *
 * @package Performant\SchemaMarkup
 */

namespace Performant\SchemaMarkup\Output;

/**
 * For now it only records what WooCommerce prints; completing it comes with milestone 2.
 */
final class WooAdapter {

	/**
	 * Hook the filter.
	 */
	public static function listen(): void {
		add_filter( 'woocommerce_structured_data_product', array( self::class, 'product' ), 99, 2 );
	}

	/**
	 * WooCommerce's product markup.
	 *
	 * @param mixed $markup  The markup.
	 * @param mixed $current Its context (unused).
	 * @return mixed The markup, unchanged.
	 */
	public static function product( $markup, $current = null ) {
		unset( $current );
		Printer::fired( 'woocommerce' );
		if ( is_array( $markup ) ) {
			Printer::found( 'woocommerce', array( $markup ) );
		}
		return $markup;
	}
}
