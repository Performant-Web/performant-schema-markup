import { test, expect } from '@wordpress/e2e-test-utils-playwright';
import { perfHarness, perfSamples, runDueCron, testsCli } from './utils/debug-log';

// The large fixture (SPEC §10, §12 P5, Must never 7), nightly only: 2,100 posts, the cap filtered to 2,000,
// a check run to the end through the job runner in batches of 20 pages or fewer, the event log under its
// cap, and the Pages tab with 500 rows at 10 queries of ours or fewer and under 300 ms.
// Run: PERFSCHEMA_LARGE=1 npx playwright test tests/e2e/large.spec.ts
const SCREEN = '/wp-admin/tools.php?page=performant-schema-markup';
const PLUGIN_DIR = 'wp-content/plugins/performant-schema-markup';
const LOADER = 'wp-content/mu-plugins/perfschema-large.php';
const EVAL = `require_once "${ PLUGIN_DIR }/tests/fixtures/schema/large.php";`;

type Progress = { running: boolean; done: number; of: number };

function progress(): Progress {
	return JSON.parse( testsCli( `wp eval 'echo wp_json_encode( Performant\\SchemaMarkup\\Jobs\\CheckJob::progress() );'` ) );
}

test.describe( 'Large fixture @nightly', () => {
	test.skip( process.env.PERFSCHEMA_LARGE !== '1', 'Nightly only: set PERFSCHEMA_LARGE=1.' );
	test.describe.configure( { timeout: 3_600_000 } );

	test.beforeAll( () => {
		testsCli( `mkdir -p wp-content/mu-plugins && cp ${ PLUGIN_DIR }/tests/fixtures/schema/large.php ${ LOADER }` );
		expect( Number( testsCli( `wp eval '${ EVAL } echo perfschema_large_seed();'` ).trim() ) ).toBe( 2100 );
		testsCli( `wp eval 'Performant\\SchemaMarkup\\Pages::delete_not_in( array() ); delete_option( "perfschema_state" ); delete_option( "perfschema_log" );'` );
	} );

	test.afterAll( () => {
		perfHarness( 'off' );
		testsCli( `wp eval '${ EVAL } perfschema_large_clear();'` );
		testsCli( `wp eval 'Performant\\SchemaMarkup\\Pages::delete_not_in( array() ); delete_option( "perfschema_state" );'` );
		testsCli( `rm -f ${ LOADER }` );
	} );

	test( 'a run to the end keeps its batches, rows and log inside the budgets', async ( { page } ) => {
		await page.goto( SCREEN );
		await page.getByRole( 'button', { name: 'Check now' } ).click();

		// Each change of `done` is one batch. An empty list would make Math.max() -Infinity and pass,
		// so the count is checked first: 2,000 checked pages at 20 or fewer per batch is at least 100.
		const batches: number[] = [];
		let last = 0;
		await expect
			.poll( () => {
				runDueCron();
				const now = progress();
				if ( now.done > last ) {
					batches.push( now.done - last );
					last = now.done;
				}
				return now.running;
			}, { timeout: 3_000_000, intervals: [ 1_000 ] } )
			.toBe( false );
		console.log( `Batch sizes: ${ batches.join( ',' ) }` );
		expect( batches.length, 'batches seen' ).toBeGreaterThanOrEqual( 100 );
		expect( Math.max( ...batches ), 'pages in the largest batch' ).toBeLessThanOrEqual( 20 );

		const state = JSON.parse( testsCli( `wp eval 'echo wp_json_encode( get_option( "perfschema_state" ) );'` ) );
		const rows = Number( testsCli( `wp eval 'global $wpdb; echo $wpdb->get_var( "SELECT COUNT(*) FROM " . Performant\\SchemaMarkup\\Lifecycle::table() );'` ).trim() );
		expect( state.total, 'total pages the site holds' ).toBeGreaterThanOrEqual( 2100 );
		expect( rows, 'rows stored: the cap' ).toBeLessThanOrEqual( 2000 );
		expect( state.checked, 'pages checked' ).toBeLessThanOrEqual( 2000 );

		const log = Number( testsCli( `wp eval '$l = get_option( "perfschema_log", array() ); echo is_array( $l ) ? count( $l ) : 0;'` ).trim() );
		expect( log, 'event log entries under the cap (1,000)' ).toBeLessThanOrEqual( 1000 );
	} );

	test( 'the Pages tab with 500 rows: 10 queries of ours or fewer, under 300 ms', async ( { page } ) => {
		expect( Number( testsCli( `wp eval '${ EVAL } echo perfschema_large_trim();'` ).trim() ) ).toBe( 500 );
		perfHarness( 'on' );
		await page.setExtraHTTPHeaders( { 'X-Perfschema-Perf': '1' } );
		// Another admin screen is the baseline: what the screen costs beyond it is ours.
		await page.goto( '/wp-admin/tools.php' );
		await page.goto( SCREEN );
		await page.goto( SCREEN );
		const samples = perfSamples();
		const of = ( needle: RegExp ) => Object.entries( samples ).filter( ( [ uri ] ) => needle.test( uri ) ).flatMap( ( [ , rows ] ) => rows );
		const base = of( /tools\.php$/ )[ 0 ];
		const ours = of( /page=performant-schema-markup/ ).slice( -1 )[ 0 ];
		expect( base && ours, 'the harness sampled both screens' ).toBeTruthy();
		console.log( `Pages tab, 500 rows: ${ ours.queries - base.queries } queries of ours, ${ ours.total_ms } ms` );
		expect( ours.queries - base.queries, 'queries of ours' ).toBeLessThanOrEqual( 10 );
		expect( ours.total_ms, 'server time (ms)' ).toBeLessThan( 300 );
		runDueCron();
	} );
} );
