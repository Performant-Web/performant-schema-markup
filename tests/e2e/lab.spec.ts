import { test, expect } from '@wordpress/e2e-test-utils-playwright';
import { testsCli } from './utils/debug-log';
import { installLab, removeLab, setLab } from './utils/lab';

// The schema lab proves itself (SPEC §12): each stub prints its block, the lab theme hides what it is
// told to, the status pages answer 404 and 301, and removing the lab leaves nothing behind.
function blocks( html: string ): string[] {
	return [ ...html.matchAll( /<script type="application\/ld\+json"[^>]*>([\s\S]*?)<\/script>/g ) ].map( ( m ) => m[ 1 ] );
}

test.describe( 'Schema lab', () => {
	test.describe.configure( { timeout: 300_000 } );

	let postId = 0;
	let link = '';
	let statusIds: number[] = [];

	test.beforeAll( async ( { requestUtils } ) => {
		const post = await requestUtils.createPost( { title: 'Lab post', content: 'Lab text.', status: 'publish' } );
		postId = post.id;
		link = post.link;
		const gone = await requestUtils.createPost( { title: 'Lab gone', content: 'x', status: 'publish' } );
		const moved = await requestUtils.createPost( { title: 'Lab moved', content: 'x', status: 'publish' } );
		statusIds = [ gone.id, moved.id ];
		installLab();
	} );

	test.afterAll( async ( { requestUtils } ) => {
		removeLab();
		for ( const id of [ postId, ...statusIds ] ) {
			await requestUtils.rest( { method: 'DELETE', path: `/wp/v2/posts/${ id }`, params: { force: true } } );
		}
	} );

	const html = async ( request: any, url: string ) => ( await request.get( url ) ).text();

	test( 'each stub prints its block', async ( { request } ) => {
		setLab( { stubs: [ 'yoast' ] } );
		const yoast = blocks( await html( request, link ) ).map( ( b ) => JSON.parse( b ) );
		const graph = yoast.find( ( b ) => b[ '@graph' ] )[ '@graph' ];
		const article = graph.find( ( n: any ) => n[ '@type' ] === 'Article' );
		const person = graph.find( ( n: any ) => n[ '@type' ] === 'Person' );
		expect( article.author[ '@id' ] ).toBe( person[ '@id' ] );

		setLab( { stubs: [ 'rankmath' ] } );
		const rank = blocks( await html( request, link ) ).map( ( b ) => JSON.parse( b ) );
		expect( JSON.stringify( rank ) ).toContain( '#richSnippet' );

		setLab( { stubs: [ 'theme' ] } );
		const theme = blocks( await html( request, link ) ).map( ( b ) => JSON.parse( b ) );
		expect( theme.some( ( b ) => b[ '@type' ] === 'Article' && ! b[ '@id' ] && typeof b.author === 'string' ) ).toBe( true );

		setLab( { stubs: [ 'broken' ] } );
		const broken = blocks( await html( request, link ) );
		expect( broken.length ).toBeGreaterThan( 0 );
		expect( () => JSON.parse( broken[ 0 ] ) ).toThrow();
	} );

	test( 'the theme hides the author, and the status pages answer 404 and 301', async ( { request } ) => {
		setLab( { stubs: [], hide_author: false } );
		expect( await html( request, link ) ).toMatch( /class="byline">\s*admin/ );
		setLab( { hide_author: true } );
		const main = ( await html( request, link ) ).match( /<main>([\s\S]*?)<\/main>/ )?.[ 1 ] ?? '';
		const visible = main.replace( /<[^>]+>/g, ' ' );
		expect( visible ).toContain( 'Lab text' );
		expect( visible ).not.toMatch( /\badmin\b/ );

		setLab( { status: { [ statusIds[ 0 ] ]: 404, [ statusIds[ 1 ] ]: 301 } } );
		const gone = await request.get( `/?p=${ statusIds[ 0 ] }` );
		expect( gone.status() ).toBe( 404 );
		const moved = await request.get( `/?p=${ statusIds[ 1 ] }`, { maxRedirects: 0 } );
		expect( moved.status() ).toBe( 301 );
		expect( moved.headers().location ).toBe( new URL( '/', link ).href );
	} );

	test( 'removing the lab leaves nothing behind', async () => {
		removeLab();
		// `wp option get` exits non-zero when the option is gone; testsCli() throws on that, wpCli() would not.
		expect( () => testsCli( 'wp option get schemalab_settings' ) ).toThrow();
		expect( testsCli( 'ls wp-content/mu-plugins 2>/dev/null || true' ) ).not.toContain( 'schemalab' );
		expect( testsCli( 'wp option get stylesheet' ).trim() ).not.toBe( 'schema-lab' );
	} );
} );
