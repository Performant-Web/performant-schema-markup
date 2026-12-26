import { test, expect } from '@wordpress/e2e-test-utils-playwright';
import { testsCli, wpCli } from './utils/debug-log';
import { seedFixture } from './utils/fixture';
import { checkAll, forgetChecks, hasType, installLab, ldBlocks, ldItems, removeLab, setLab, shownPage, switchOn } from './utils/lab';

// SPEC §12 F5 (output.spec): what a visitor's page holds once switched on, on the lab. Query counts
// stay in PHPUnit (#52); the real SEO plugins are #80.
const PHONE = '+1 555 0100';

const newest = ( type: string ) =>
	testsCli( `wp post list --post_type=${ type } --post_status=publish --orderby=modified --order=DESC --posts_per_page=1 --field=url` ).trim();

test.describe( 'Output', () => {
	test.describe.configure( { timeout: 600_000 } );

	test.beforeAll( () => {
		seedFixture();
		installLab();
		setLab( { stubs: [], footer_phone: PHONE, hide_author: false, hide_image: false } );
		forgetChecks();
		testsCli( `wp eval 'update_option( "perfschema_organization", array( "name" => get_bloginfo( "name" ), "telephone" => "${ PHONE }" ) );'` );
		checkAll();
		switchOn();
	} );

	test.afterAll( () => {
		forgetChecks();
		removeLab();
	} );

	const html = async ( request: any, url: string ) => ( await request.get( url ) ).text();

	test( 'a post with a featured image has one Article of ours, and its check is ok', async ( { request } ) => {
		const post = newest( 'post' );
		const blocks = ldBlocks( await html( request, post ) );
		const ours = blocks.filter( ( b ) => b.ours );
		expect( ours ).toHaveLength( 1 );
		const articles = ldItems( ours ).filter( ( { item } ) => hasType( item, 'Article' ) );
		expect( articles ).toHaveLength( 1 );
		for ( const property of [ 'headline', 'datePublished', 'dateModified', 'author', 'image' ] ) {
			expect( articles[ 0 ].item[ property ], property ).toBeTruthy();
		}
		testsCli( `wp performant-schema check --url='${ post }'` );
		// Since #168 a page with no og:/twitter: tags is a warning for that alone (card_missing); nothing else is wrong.
		const shown = shownPage( post );
		expect( shown.findings.filter( ( f ) => f.kind !== 'social' ), JSON.stringify( shown.findings ) ).toEqual( [] );
		expect( shown.status ).toBe( shown.findings.length ? 'warning' : 'ok' );
	} );

	test( 'an archive, a search page and a page hold nothing of ours', async ( { request } ) => {
		const page = newest( 'page' );
		for ( const url of [ '/?cat=1', '/?s=Fixture', page ] ) {
			const body = await html( request, url );
			expect( ldBlocks( body ).filter( ( b ) => b.ours ), url ).toHaveLength( 0 );
			expect( body, url ).not.toContain( '#/perfschema/' );
		}
	} );

	test( 'a title with </script><b> stays inside a valid block', async ( { requestUtils, request } ) => {
		const title = 'Escape </script><b>bold</b>';
		const post = await requestUtils.createPost( { title, content: 'Escape text.', status: 'publish' } );
		try {
			const body = await html( request, post.link );
			const ours = ldBlocks( body ).filter( ( b ) => b.ours );
			expect( ours ).toHaveLength( 1 );
			expect( ours[ 0 ].data, 'the block is valid JSON' ).not.toBeNull();
			expect( ours[ 0 ].raw ).not.toMatch( /[<>]/ );
			const article = ldItems( ours ).find( ( { item } ) => hasType( item, 'Article' ) );
			expect( article?.item.headline ).toBe( 'Escape bold' );
		} finally {
			await requestUtils.rest( { method: 'DELETE', path: `/wp/v2/posts/${ post.id }`, params: { force: true } } );
		}
	} );

	test( "the Yoast stub's Organization is completed, and no block of ours is printed", async ( { requestUtils, request } ) => {
		setLab( { stubs: [ 'yoast' ] } );
		const logo = testsCli( `wp post list --post_type=attachment --post_mime_type=image --posts_per_page=1 --field=ID` ).trim();
		await requestUtils.rest( {
			method: 'POST',
			path: '/performant-schema/v1/organization',
			data: { name: wpCli( 'option get blogname' ).trim(), telephone: PHONE, logo: Number( logo ) },
		} );
		const blocks = ldBlocks( await html( request, '/' ) );
		expect( blocks.filter( ( b ) => b.ours ) ).toHaveLength( 0 );
		const organizations = ldItems( blocks ).filter( ( { item } ) => hasType( item, 'Organization' ) );
		expect( organizations ).toHaveLength( 1 );
		const organization = organizations[ 0 ].item;
		expect( organization.name ).toBeTruthy();
		expect( organization.url ).toBeTruthy();
		expect( organization.telephone ).toBe( PHONE );
		expect( organization.logo ).toBeTruthy();
	} );

	// The lab's Rank Math stub always holds an Article (its richSnippet) on posts, so the post gets one
	// Article, Rank Math's, completed with what ours has and it lacks; never a second one or a block of ours.
	test( 'the Rank Math stub gets one Article, completed by ours', async ( { request } ) => {
		setLab( { stubs: [ 'rankmath' ] } );
		const blocks = ldBlocks( await html( request, newest( 'post' ) ) );
		expect( blocks.filter( ( b ) => b.ours ) ).toHaveLength( 0 );
		const articles = ldItems( blocks ).filter( ( { item } ) => hasType( item, 'Article' ) );
		expect( articles ).toHaveLength( 1 );
		expect( articles[ 0 ].item.dateModified, 'our dateModified, which the stub lacks' ).toBeTruthy();
		expect( articles[ 0 ].item.image, 'our image, which the stub lacks' ).toBeTruthy();
		setLab( { stubs: [] } );
	} );
} );
