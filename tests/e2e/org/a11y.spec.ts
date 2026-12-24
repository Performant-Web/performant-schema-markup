import fs from 'node:fs';
import { test, expect } from '@wordpress/e2e-test-utils-playwright';
import { outboundLogger, testsCli } from '../utils/debug-log';
import { installLab, removeLab } from '../utils/lab';

// Org pain suite, a11y (QUALITY §3, SPEC §12 F7): axe-core on each of our screens, the Pages tab with the
// lab's check run finished and the Settings tab: no serious or critical violation. axe-core comes with
// @wordpress/scripts' tools (no dependency of ours); it is put into the page as a script.
const SCREEN = '/wp-admin/tools.php?page=performant-schema-markup';
const SCREENS = { Pages: SCREEN, Settings: `${ SCREEN }&tab=settings` };

test.describe( 'Org pain suite: accessibility', () => {
	test.describe.configure( { timeout: 600_000 } );

	test.beforeAll( () => {
		installLab();
		testsCli( `wp eval 'Performant\\SchemaMarkup\\Jobs\\CheckJob::run_to_end();'` );
	} );

	test.afterAll( () => {
		outboundLogger( 'off' );
		removeLab();
	} );

	for ( const [ name, url ] of Object.entries( SCREENS ) ) {
		test( `${ name } tab has no serious or critical axe-core violation`, async ( { page } ) => {
			await page.goto( url );
			await expect( page.locator( '[data-perfschema-header]' ) ).toBeVisible();
			if ( name === 'Pages' ) {
				await expect( page.locator( '[data-perfschema-pages]' ) ).toBeVisible();
				await page.locator( '[data-perfschema-row] summary' ).first().click();
			}
			const source = fs.readFileSync( require.resolve( 'axe-core/axe.min.js' ), 'utf8' );
			await page.evaluate( source );
			const results = await page.evaluate( () =>
				( window as any ).axe.run( '#wpbody-content', { runOnly: { type: 'tag', values: [ 'wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa', 'wcag22aa' ] } } )
			);
			const bad = results.violations.filter( ( v: any ) => [ 'serious', 'critical' ].includes( v.impact ) );
			expect( bad.map( ( v: any ) => `${ v.id }: ${ v.nodes.map( ( n: any ) => n.target.join( ' ' ) ).join( ', ' ) }` ) ).toEqual( [] );
		} );
	}
} );
