import fs from 'node:fs';
import path from 'node:path';
import { test, expect } from '@wordpress/e2e-test-utils-playwright';
import { outboundLogger, outboundRequests, runDueCron, testsCli } from './utils/debug-log';
import { installLab, removeLab } from './utils/lab';
import { setPluginStatus } from './utils/main-flow';

// A fresh install asks for nothing and says nothing off the site (SPEC §12 P2, Must never 5): no account,
// key or card, no licence code in the build, no request on activation or on a visit to both tabs, a check
// that asks only the site's own host, and no link to another host that carries a page address.
const SCREEN = '/wp-admin/tools.php?page=performant-schema-markup';
const TABS = [ SCREEN, `${ SCREEN }&tab=settings` ];
const OURS = 'plugins/performant-schema-markup/';
const ASKING = /\baccount\b|\blicen[cs]e\b|\bcard\b|\bupgrade\b/i;

/** Every .php file under a folder. */
function phpFiles( dir: string ): string[] {
	return fs.readdirSync( dir, { withFileTypes: true } ).flatMap( ( entry ) => {
		const full = path.join( dir, entry.name );
		return entry.isDirectory() ? phpFiles( full ) : full.endsWith( '.php' ) ? [ full ] : [];
	} );
}

test.describe( 'Fresh install', () => {
	test.describe.configure( { timeout: 600_000 } );

	test.beforeAll( () => {
		const source = path.join( process.cwd(), 'src' );
		const hits = phpFiles( source ).filter( ( file ) => /licen[cs]e_key|activate_license/.test( fs.readFileSync( file, 'utf8' ) ) );
		expect( hits, 'no licence code in the build (src/)' ).toEqual( [] );
		installLab();
	} );

	test.afterAll( async ( { requestUtils } ) => {
		outboundLogger( 'off' );
		removeLab();
		await setPluginStatus( requestUtils, 'active' );
	} );

	test( 'activation and both tabs make no request, and ask for nothing', async ( { page, requestUtils } ) => {
		await setPluginStatus( requestUtils, 'inactive' );
		outboundLogger( 'on' );
		await setPluginStatus( requestUtils, 'active' );

		for ( const tab of TABS ) {
			await page.goto( tab );
			await expect( page.locator( '[data-perfschema-header]' ) ).toBeVisible();
			const text = await page.locator( '#wpbody-content' ).innerText();
			expect( text, `${ tab } asks for an account, a key or a card, or offers an upgrade` ).not.toMatch( ASKING );
		}
		runDueCron();
		expect( outboundRequests(), 'requests made on activation and a visit to both tabs' ).toEqual( [] );
	} );

	test( 'a check asks only the site\'s own host, and no outside link carries a page address', async ( { page, baseURL } ) => {
		const site = new URL( baseURL ?? 'http://localhost' ).host;
		// A clean start: with rows kept from before, the list would show at once and no batch would have run.
		testsCli( `wp eval 'Performant\\SchemaMarkup\\Pages::delete_not_in( array() ); delete_option( "perfschema_state" );'` );
		outboundRequests();
		await page.goto( SCREEN );
		await page.getByRole( 'button', { name: 'Check now' } ).click();
		const list = page.locator( '[data-perfschema-pages]' );
		await expect
			.poll( async () => { runDueCron(); return list.count(); }, { timeout: 240_000, intervals: [ 2_000 ] } )
			.toBeGreaterThan( 0 );

		// Other plugins' own requests (WooCommerce's promotions, say) are theirs; only ours count. The list
		// above showing rows is the proof the check ran.
		const ours = outboundRequests().filter( ( request ) => request.callers.some( ( file ) => file.startsWith( OURS ) ) );
		expect( ours.filter( ( request ) => ! request.loopback && new URL( request.url ).host !== site ), 'requests from our files to another host' ).toEqual( [] );

		for ( const tab of TABS ) {
			await page.goto( tab );
			const links = await page.locator( '#wpbody-content a[href]' ).evaluateAll( ( anchors ) => anchors.map( ( a ) => ( a as HTMLAnchorElement ).href ) );
			const outside = links.filter( ( href ) => /^https?:/.test( href ) && new URL( href ).host !== site );
			expect( outside.filter( ( href ) => new URL( href ).search !== '' || new URL( href ).hash !== '' ), `${ tab }: outside links carrying a query` ).toEqual( [] );
		}
	} );
} );
