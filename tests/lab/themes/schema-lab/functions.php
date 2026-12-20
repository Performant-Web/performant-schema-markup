<?php
/**
 * Schema lab theme setup.
 *
 * @package Performant\SchemaMarkup
 */

add_action(
	'after_setup_theme',
	static function (): void {
		add_theme_support( 'title-tag' );
		add_theme_support( 'post-thumbnails' );
		add_theme_support( 'woocommerce' );
	}
);
