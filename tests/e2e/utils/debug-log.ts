import { execFileSync } from 'node:child_process';

// wp-content/debug.log of the site under test, read and cleared through wp-env's tests-cli
// container, or directly when the tests run inside the site's own container (bin/check sets
// PERFSCHEMA_WP_ROOT to the WordPress folder).
const PLUGIN_PATH = 'plugins/performant-schema-markup/';

export function testsCli( script: string ): string {
	const options = { encoding: 'utf8', stdio: [ 'ignore', 'pipe', 'ignore' ] } as const;
	const root = process.env.PERFSCHEMA_WP_ROOT;
	if ( root ) {
		// WP-CLI's own 128M is too little for a cron run with WooCommerce on (the dev stack), and the
		// fatal lands in debug.log. The image's WP-CLI is a phar that ignores WP_CLI_PHP_ARGS, so the
		// limit goes to php -d, as bin/check does for its own calls (the same 512M wp-env's tests-cli has).
		const raised = 'WP_PHAR="$(command -v wp)"; wp() { php -d memory_limit=512M "$WP_PHAR" "$@"; }; ';
		return execFileSync( 'sh', [ '-c', raised + script ], { ...options, cwd: root } );
	}
	return execFileSync( 'npx', [ 'wp-env', 'run', 'tests-cli', 'sh', '-c', script ], options );
}

export function clearDebugLog(): void {
	testsCli( ': > wp-content/debug.log' );
}

/** Test-only switch: a deliberate PHP notice from our plugin's folder (tests/e2e/fixtures/deliberate-notice.php). */
export function deliberateNotice( on: boolean ): void {
	testsCli(
		on
			? 'mkdir -p wp-content/mu-plugins && cp wp-content/plugins/performant-schema-markup/tests/e2e/fixtures/deliberate-notice-loader.php wp-content/mu-plugins/perfschema-deliberate-notice.php'
			: 'rm -f wp-content/mu-plugins/perfschema-deliberate-notice.php'
	);
}

export function readDebugLog(): string {
	return testsCli( 'cat wp-content/debug.log 2>/dev/null || true' );
}

/**
 * Lines that are ours: anything mentioning our plugin's files, and any fatal error.
 * Core and other plugins may log deprecations on trunk or new PHP versions; those aren't ours to fix.
 */
export function ourLogLines( log: string ): string[] {
	return log
		.split( '\n' )
		.filter( ( line ) => line.includes( PLUGIN_PATH ) || /PHP Fatal error/.test( line ) );
}

/**
 * Test-only performance harness (tests/e2e/fixtures/perf-mu-plugin.php, QUALITY §5): `on` copies it into
 * the tests site's mu-plugins with an empty log, `off` removes it and its log.
 */
export function perfHarness( action: 'on' | 'off' ): void {
	testsCli(
		action === 'on'
			? 'mkdir -p wp-content/mu-plugins && cp wp-content/plugins/performant-schema-markup/tests/e2e/fixtures/perf-mu-plugin.php wp-content/mu-plugins/perfschema-perf.php && rm -f wp-content/perfschema-perf.json'
			: 'rm -f wp-content/mu-plugins/perfschema-perf.php wp-content/perfschema-perf.json'
	);
}

/** The harness's samples so far, keyed by request URI, then emptied. */
export function perfSamples(): Record< string, { queries: number; query_ms: number; memory: number; total_ms: number }[] > {
	const json = testsCli( 'cat wp-content/perfschema-perf.json 2>/dev/null || true; rm -f wp-content/perfschema-perf.json' );
	return json.trim() ? JSON.parse( json ) : {};
}

/**
 * Test-only outbound request logger (tests/e2e/fixtures/outbound-logger.php, QUALITY §3): `on` copies it
 * into the tests site's mu-plugins with an empty log, `off` removes it and its log.
 */
export function outboundLogger( action: 'on' | 'off' ): void {
	testsCli(
		action === 'on'
			? 'mkdir -p wp-content/mu-plugins && cp wp-content/plugins/performant-schema-markup/tests/e2e/fixtures/outbound-logger.php wp-content/mu-plugins/perfschema-outbound.php && rm -f wp-content/perfschema-outbound.jsonl'
			: 'rm -f wp-content/mu-plugins/perfschema-outbound.php wp-content/perfschema-outbound.jsonl'
	);
}

export type OutboundRequest = { url: string; loopback: boolean; callers: string[] };

/** The requests the logger has seen so far, then emptied. */
export function outboundRequests(): OutboundRequest[] {
	const lines = testsCli( 'cat wp-content/perfschema-outbound.jsonl 2>/dev/null || true; rm -f wp-content/perfschema-outbound.jsonl' );
	return lines.split( '\n' ).filter( ( line ) => line.trim() ).map( ( line ) => JSON.parse( line ) as OutboundRequest );
}

/** Run every cron event that is due, as WP-Cron would. */
export function runDueCron(): void {
	testsCli( 'wp cron event run --due-now' );
}

/** Each autoloaded option's size in bytes (name and value), keyed by name. */
export function autoloadedOptions(): Record< string, number > {
	return JSON.parse(
		testsCli( `wp eval '$sizes = array(); foreach ( wp_load_alloptions() as $name => $value ) { $sizes[ $name ] = strlen( $name ) + strlen( (string) $value ); } echo wp_json_encode( $sizes );'` )
	);
}

/** Delete our options (perfschema_*), so the next activation starts as a first one. */
export function forgetOurOptions(): void {
	testsCli( `wp option list --search='perfschema_*' --field=option_name | while read -r name; do wp option delete "$name"; done` );
}

/**
 * WP-CLI on the site under test, for a command the spec builds from its own constants (never from
 * test input). A failing command returns what it printed to stdout, so the spec can decide.
 */
export function wpCli( command: string ): string {
	return testsCli( `wp ${ command } || true` );
}

/**
 * Test-only security probe (tests/e2e/fixtures/security-probe.php, #42): `on` copies it into the tests
 * site's mu-plugins, `off` removes it.
 */
export function securityProbe( action: 'on' | 'off' ): void {
	testsCli(
		action === 'on'
			? 'mkdir -p wp-content/mu-plugins && cp wp-content/plugins/performant-schema-markup/tests/e2e/fixtures/security-probe.php wp-content/mu-plugins/perfschema-security-probe.php'
			: 'rm -f wp-content/mu-plugins/perfschema-security-probe.php'
	);
}
