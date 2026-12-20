<?php
/**
 * Plugin Name:       Performant Schema Markup
 * Description:       Checks your structured data against Google's requirements on your own site, adds what's missing, and never duplicates your SEO plugin's.
 * Version:           0.1.0
 * Requires at least: 6.8
 * Requires PHP:      8.0
 * Author:            Performant
 * Author URI:        https://performantweb.com/
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       performant-schema-markup
 *
 * @package Performant\SchemaMarkup
 */

// This file must parse on old PHP so the requirement check can run: no PHP 8 syntax here.

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'PERFSCHEMA_VERSION', '0.1.0' );
define( 'PERFSCHEMA_FILE', __FILE__ );
define( 'PERFSCHEMA_DIR', __DIR__ );

require_once __DIR__ . '/src/Requirements.php';

if ( ! Performant\SchemaMarkup\Requirements::are_met( PHP_VERSION, get_bloginfo( 'version' ) ) ) {
	// The message is translated at display time (translations can't load this early), on the Plugins screen only.
	add_action( 'admin_notices', array( 'Performant\\SchemaMarkup\\Requirements', 'render_notice' ) );
	return;
}

require_once __DIR__ . '/src/Autoloader.php';
Performant\SchemaMarkup\Autoloader::register( __DIR__ . '/src' );

add_action( 'plugins_loaded', array( Performant\SchemaMarkup\Plugin::class, 'boot' ) );
register_activation_hook( PERFSCHEMA_FILE, array( 'Performant\\SchemaMarkup\\Lifecycle', 'activate' ) );
register_deactivation_hook( PERFSCHEMA_FILE, array( 'Performant\\SchemaMarkup\\Lifecycle', 'deactivate' ) );
