<?php
/**
 * Runner for `wp eval-file`: seeds the product fixture site (SPEC §12).
 *
 * @package Performant\SchemaMarkup
 */

/**
 * The seed function lives next to this file so PHPUnit can call it too.
 */
require_once __DIR__ . '/fixture.php';

schemalab_seed();
