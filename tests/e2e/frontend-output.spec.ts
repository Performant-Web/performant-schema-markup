import { test, expect } from '@wordpress/e2e-test-utils-playwright';
import { testsCli, wpCli } from './utils/debug-log';
import { seedFixture } from './utils/fixture';
import { finishCheck, forgetRun, installLab, removeLab, setLab, STUB_SETS, switchOn } from './utils/lab';

// Nothing of ours before Switch on; after it only JSON-LD blocks and, on a check request, one comment; no
// visible text, script or style (SPEC §6.6, §12 P4 frontend-output).
const TOKEN = 'frontendoutputtoken0123456789ab';
const OURS = /data-perfschema|<!--\s*perfschema|performant-schema-markup\/(?!tests\/lab\/)/;
/** The first thing of ours in some HTML, or '' (JSON-escaped slashes read as plain ones). */
function oursIn( html: string ): string {
	const plain = html.replace( /\\\//g, '/' );
	const at = plain.search( OURS );
	return at < 0 ? '' : plain.slice( Math.max( 0, at - 80 ), at + 80 );
}

const LD = /<script type="application\/ld\+json"[^>]*>[\s\S]*?<\/script>/g;

function lines( command: string ): string {
	return wpCli( command ).trim().split( '\n' )[ 0 ];
}

function labPaths(): string[] {
	const path = ( url: string ): string => new URL( url ).pathname + new URL( url ).search;
	const paths = [ '/', path( lines( 'post list --post_type=post --post_status=publish --posts_per_page=1 --field=url' ) ), path( lines( 'post list --post_type=page --post_status=publish --posts_per_page=1 --field=url' ) ) ];
	if ( wpCli( 'plugin is-active woocommerce && echo yes' ).includes( 'yes' ) ) {
		paths.push( path( lines( 'post list --post_type=product --post_status=publish --posts_per_page=1 --field=url' ) ) );
	}
	paths.push( path( lines( 'term list category --field=url --number=1' ) ), '/?s=fixture', '/no-such-page-perfschema-lab/' );
	return paths;
}

test.describe( 'Front-end output', () => {
	test.describe.configure( { timeout: 900_000 } );

	test.beforeAll( () => {
		installLab();
		seedFixture();
	} );

	test.afterAll( () => {
		testsCli( 'wp transient delete perfschema_check_token' );
		wpCli( 'option delete perfschema_organization' );
		testsCli( `wp eval 'Performant\\SchemaMarkup\\Pages::delete_not_in( array() ); delete_option( "perfschema_state" ); delete_option( "perfschema_settings" );'` );
		removeLab();
	} );

	for ( const set of STUB_SETS ) {
		test( `with ${ set.name }`, async ( { page, browser } ) => {
			// A visitor, logged out: an admin's page also carries the admin bar and Query Monitor's panel,
			// which lists every hooked callback, ours included.
			const visitor = await browser.newContext( { baseURL: test.info().project.use.baseURL, storageState: { cookies: [], origins: [] } } );
			const request = visitor.request;
			const view = await visitor.newPage();
			setLab( { stubs: set.stubs, footer_phone: '+1 555 0100', extra_article_post: 0 } );
			forgetRun();
			const paths = labPaths();
			const before: Record< string, string > = {};

			for ( const path of paths ) {
				const response = await request.get( path );
				expect( oursIn( await response.text() ), `nothing of ours on ${ path } before Switch on` ).toBe( '' );
				await view.goto( path );
				before[ path ] = await view.evaluate( () => document.body.innerText );
			}

			await finishCheck( page );
			await switchOn( page );

			for ( const path of paths ) {
				const html = await ( await request.get( path ) ).text();
				const outside = html.replace( LD, '' );
				expect( oursIn( outside ), `only JSON-LD of ours on ${ path }` ).toBe( '' );
				expect( html.includes( '<!-- perfschema-check' ), `no comment without a token on ${ path }` ).toBe( false );
				await view.goto( path );
				expect( await view.evaluate( () => document.body.innerText ), `visible text on ${ path }` ).toBe( before[ path ] );
			}

			testsCli( `wp transient set perfschema_check_token ${ TOKEN } 600` );
			for ( const path of paths ) {
				const url = path + ( path.includes( '?' ) ? '&' : '?' ) + 'perfschema_check=' + TOKEN;
				const html = await ( await request.get( url ) ).text();
				expect( html.match( /<!-- perfschema-check /g ) ?? [], `one comment on ${ path }` ).toHaveLength( 1 );
				expect( oursIn( html.replace( LD, '' ).replace( /<!-- perfschema-check [\s\S]*?-->/, '' ) ), `nothing else of ours on ${ path }` ).toBe( '' );
			}
			testsCli( 'wp transient delete perfschema_check_token' );
			await visitor.close();
		} );
	}
} );
