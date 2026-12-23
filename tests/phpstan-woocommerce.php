<?php
/**
 * WooCommerce's API as far as src/ uses it, for PHPStan only (WooCommerce is not a dependency).
 *
 * @package Performant\SchemaMarkup
 */

/**
 * A WooCommerce product.
 */
class WC_Product {
	/** @return int The product ID. */
	public function get_id() {
		return 0;
	}
}
