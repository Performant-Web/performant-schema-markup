<?php
/**
 * Uninstall: removes every option, the transient, the table, the log and the scheduled jobs; with "Keep data"
 * the settings, organisation details, schema version, table and log stay (SPEC §14).
 *
 * @package Performant\SchemaMarkup
 */

// This file must parse on old PHP, as the bootstrap does: no PHP 8 syntax here.

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

require_once __DIR__ . '/src/Requirements.php';

// The host's PHP may have been downgraded since install: then load no PHP 8 code and leave the data.
if ( ! Performant\SchemaMarkup\Requirements::are_met( PHP_VERSION, get_bloginfo( 'version' ) ) ) {
	return;
}

require_once __DIR__ . '/src/Autoloader.php';
Performant\SchemaMarkup\Autoloader::register( __DIR__ . '/src' );
Performant\SchemaMarkup\Lifecycle::uninstall();
