import { test, expect } from '@wordpress/e2e-test-utils-playwright';
import { testsCli } from './utils/debug-log';
import { seedFixture } from './utils/fixture';
import { checkAll, forgetChecks, hasType, installLab, isOurs, ldBlocks, ldItems, removeLab, setLab, shownPage, switchOn } from './utils/lab';

// SPEC §12 F9 (breadcrumb.spec), criteria 1 and 3: our trail is printed where the lab theme shows
// "Home › Notes › title", and never beside a theme's own BreadcrumbList.
const PHONE = '+1 555 0100';
const TITLE = 'Breadcrumb lab post';

let postId = 0;
let postUrl = '';
let categoryId = 0;

const breadcrumbOn = () =>
	testsCli( `wp eval 'Performant\\SchemaMarkup\\Settings::set_kind( "breadcrumb", true );'` );

const postPlan = () =>
	testsCli( `wp eval 'echo Performant\\SchemaMarkup\\Plan::stored()["breadcrumb"]["post_types"]["post"]["plan"] ?? "";'` ).trim();

/** A fresh check run with the organisation details, then breadcrumb on and the site switched on. */
function runAndSwitchOn(): void {
	forgetChecks();
	testsCli( `wp eval 'update_option( "perfschema_organization", array( "name" => get_bloginfo( "name" ), "telephone" => "${ PHONE }" ) );'` );
	checkAll();
	breadcrumbOn();
	switchOn();
}

/** Every BreadcrumbList on the post: whether it is ours, and its names in order. */
async function trails( request: any ): Promise< { ours: boolean; names: string[] }[] > {
	const items = ldItems( ldBlocks( await ( await request.get( postUrl ) ).text() ) );
	return items
		.filter( ( { item } ) => hasType( item, 'BreadcrumbList' ) )
		.map( ( { item } ) => ( {
			ours: isOurs( item ),
			names: ( item.itemListElement ?? [] ).map( ( crumb: any ) => crumb.name ),
		} ) );
}

test.describe( 'Breadcrumb trail', () => {
	test.describe.configure( { timeout: 600_000 } );

	test.beforeAll( () => {
		seedFixture();
		installLab();
		setLab( { stubs: [], trail: 'home', theme_breadcrumb: false } );
		categoryId = Number( testsCli( 'wp term create category "Notes" --slug=lab-notes --porcelain' ).trim() );
		// Created last, so it is the newest post: the post type's sample page (F3).
		postId = Number( testsCli( `wp post create --post_title="${ TITLE }" --post_status=publish --post_category=${ categoryId } --porcelain` ).trim() );
		postUrl = testsCli( `wp post url ${ postId }` ).trim();
	} );

	test.afterAll( () => {
		forgetChecks();
		removeLab();
		testsCli( `wp post delete ${ postId } --force` );
		testsCli( `wp term delete category ${ categoryId }` );
	} );

	test( 'a post under a shown trail carries one trail of ours, Home, Notes, the title', async ( { request } ) => {
		runAndSwitchOn();
		expect( postPlan() ).toBe( 'print' );

		const found = await trails( request );
		expect( found ).toEqual( [ { ours: true, names: [ 'Home', 'Notes', TITLE ] } ] );

		testsCli( `wp performant-schema check --url='${ postUrl }'` );
		const row = shownPage( postUrl );
		const about = row.findings.filter( ( f: any ) => /breadcrumb/i.test( `${ f.code } ${ f.item }` ) );
		expect( about ).toEqual( [] );
	} );

	test( 'a theme printing its own BreadcrumbList leaves the plan at leave and no trail of ours', async ( { request } ) => {
		setLab( { stubs: [ 'theme' ], theme_breadcrumb: true } );
		try {
			runAndSwitchOn();
			expect( postPlan() ).toBe( 'leave' );
			const found = await trails( request );
			expect( found.filter( ( t ) => t.ours ) ).toEqual( [] );
			expect( found ).toHaveLength( 1 );
		} finally {
			setLab( { stubs: [], theme_breadcrumb: false } );
		}
	} );
} );
