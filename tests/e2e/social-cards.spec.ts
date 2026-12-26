import { test, expect } from '@wordpress/e2e-test-utils-playwright';
import { testsCli, wpCli } from './utils/debug-log';
import { seedFixture } from './utils/fixture';
import { checkAll, forgetChecks, installLab, removeLab, setLab, shownPage, switchOn } from './utils/lab';

// SPEC §12 F8 (social-cards.spec): we print the card tags nothing else prints, once each, marked data-perfschema.
const TAGS = [ 'og:title', 'og:type', 'og:url', 'og:site_name', 'og:description', 'og:image', 'twitter:card', 'twitter:title', 'twitter:description', 'twitter:image' ];

/** Our own <meta> elements of a page's HTML, as name => count. */
function ourTags( html: string ): Record< string, number > {
	const counts: Record< string, number > = {};
	for ( const m of html.matchAll( /<meta [^>]*data-perfschema>/g ) ) {
		const name = /(?:property|name)="([^"]+)"/.exec( m[ 0 ] )?.[ 1 ] ?? '?';
		counts[ name ] = ( counts[ name ] ?? 0 ) + 1;
	}
	return counts;
}

test.describe( 'Social cards', () => {
	test.describe.configure( { timeout: 600_000 } );

	let postUrl = '';

	test.beforeAll( () => {
		installLab();
		seedFixture();
		forgetChecks();
		// A post with a title, an excerpt and a featured image, newest so it is the sample page.
		const id = testsCli(
			`wp eval 'echo wp_insert_post( array( "post_type" => "post", "post_status" => "publish", "post_title" => "Card lab post", "post_excerpt" => "A short excerpt for the cards.", "post_content" => "Body." ) );'`
		).trim();
		const png = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==';
		testsCli(
			`wp eval '$u = wp_upload_bits( "card-lab.png", null, base64_decode( "${ png }" ) ); $a = wp_insert_attachment( array( "post_mime_type" => "image/png", "post_title" => "Card lab", "post_status" => "inherit" ), $u["file"], ${ id } ); set_post_thumbnail( ${ id }, $a );'`
		);
		postUrl = testsCli( `wp eval 'echo get_permalink( ${ id } );'` ).trim();
		expect( postUrl, 'the card lab post exists' ).toMatch( /^http/ );
	} );

	test.afterAll( () => {
		forgetChecks();
		removeLab();
	} );

	test( 'prints each tag once, steps aside for the theme, and is silent when off', async ( { request } ) => {
		setLab( { stubs: [], show_excerpt: true, theme_cards: [] } );
		checkAll();
		switchOn();
		const counts = ourTags( await ( await request.get( postUrl ) ).text() );
		for ( const name of TAGS ) {
			expect( counts[ name ], `${ name } once` ).toBe( 1 );
		}
		const codes = shownPage( postUrl ).findings.map( ( f ) => f.code );
		expect( codes ).not.toContain( 'card_missing' );
		expect( codes ).not.toContain( 'card_duplicate' );

		setLab( { stubs: [ 'theme' ], theme_cards: [ 'og:title', 'og:image' ] } );
		checkAll();
		const after = ourTags( await ( await request.get( postUrl ) ).text() );
		expect( after[ 'og:title' ], 'the theme prints og:title' ).toBeUndefined();
		expect( after[ 'og:image' ], 'the theme prints og:image' ).toBeUndefined();

		testsCli( 'wp performant-schema disable' );
		for ( const path of [ '/', postUrl ] ) {
			expect( ( await ( await request.get( path ) ).text() ).includes( 'data-perfschema' ), `nothing on ${ path } when off` ).toBe( false );
		}
	} );
} );
