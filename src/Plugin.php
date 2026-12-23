<?php
/**
 * Plugin entry point.
 *
 * @package Performant\SchemaMarkup
 */

namespace Performant\SchemaMarkup;

/**
 * Wires the components together on plugins_loaded. Components are added as they're built (SPEC §9, ROADMAP).
 */
final class Plugin {

	/**
	 * Whether boot() has run.
	 *
	 * @var bool
	 */
	private static bool $booted = false;

	/**
	 * Hook everything up, once.
	 */
	public static function boot(): void {
		if ( self::$booted ) {
			return;
		}
		self::$booted = true;

		Lifecycle::register();
		Pages::register();
		Rest::register();
		add_filter( 'debug_information', array( Status::class, 'site_health' ) );
		Admin\Screen::register();
		Output\Printer::register();
		Cli::register();
		Jobs::register(
			'check',
			array(
				'callback'   => array( Jobs\CheckJob::class, 'batch' ),
				'time_limit' => 20,
			)
		);

		/**
		 * Fires once the plugin has booted.
		 */
		do_action( 'perfschema_loaded' );
	}
}
