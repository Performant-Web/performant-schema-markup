<?php
/**
 * Listens on WooCommerce's product markup filter (SPEC F5).
 *
 * @package Performant\SchemaMarkup
 */

namespace Performant\SchemaMarkup\Output;

/**
 * Records what WooCommerce prints, then completes the single product's Product with the brand it lacks.
 * It never prints or appends a Product of its own.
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
	 * @param mixed $product The product it describes.
	 * @return mixed The markup, with the brand added when it was missing.
	 */
	public static function product( $markup, $product = null ) {
		Printer::fired( 'woocommerce' );
		if ( ! is_array( $markup ) ) {
			return $markup;
		}
		// Recorded as it came, before we touch it (F1).
		Printer::found( 'woocommerce', array( $markup ) );
		// Only the page's own product: a related product or an email is never changed.
		if ( ! $product instanceof \WC_Product || $product->get_id() !== get_queried_object_id() || ! Printer::wants( 'product' ) ) {
			return $markup;
		}
		$merged = Merger::merge( $markup, Builder::product_brand( $product ) );
		if ( array() === $merged['added'] ) {
			return $markup;
		}
		Printer::added( 'product', $merged['added'] );
		return $merged['item'];
	}
}
