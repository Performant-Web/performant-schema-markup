import { test, expect } from '@wordpress/e2e-test-utils-playwright';
import type { Page } from '@playwright/test';
import { testsCli } from './utils/debug-log';
import { seedFixture } from './utils/fixture';
import { checkAll, forgetChecks, hasType, installLab, ldBlocks, ldItems, planText, removeLab, setLab, switchOn } from './utils/lab';

// SPEC §12 Must never 3 (left-out.spec): nothing of ours marks up what a reader can't see. The lab
// theme hides the author's name and the featured image; the plan leaves them out, and every shown
// value of ours is in the page's text. Showing them again brings them back (F4).
const PHONE = '+1 555 0100';

const newest = () =>
	testsCli( 'wp post list --post_type=post --post_status=publish --orderby=modified --order=DESC --posts_per_page=1 --field=url' ).trim();

/** The plan's "Left out (article):" lines, as `wp performant-schema plan` prints them. */
function articleLeftOut(): string {
	return planText().split( 'Left out (article):' )[ 1 ]?.split( /\nLeft out \(/ )[ 0 ] ?? '';
}

/** The shown values of an item of ours (SPEC §8 F4: name, headline, author's name, phone, email, address). */
function shownValues( item: any ): string[] {
	const values = [ item.headline, item.name, item.telephone, item.email, item.author?.name ];
	if ( item.address && typeof item.address === 'object' ) {
		values.push( ...Object.entries( item.address ).filter( ( [ key ] ) => key !== '@type' ).map( ( [ , v ] ) => v ) );
	}
	return values.filter( ( v ): v is string => typeof v === 'string' && v !== '' );
}

/** Every item of ours on the page, and every shown value of them that its text lacks. */
async function unseen( page: Page, url: string ): Promise< { items: any[]; missing: string[] } > {
	await page.goto( url );
	const text = await page.evaluate( () => document.body.innerText );
	const items = ldItems( ldBlocks( await page.content() ) ).filter( ( i ) => i.ours ).map( ( i ) => i.item );
	const missing = items.flatMap( shownValues ).filter( ( value ) => ! text.includes( value ) );
	return { items, missing };
}

test.describe( 'Left out', () => {
	test.describe.configure( { timeout: 600_000 } );

	test.beforeAll( () => {
		seedFixture();
		installLab();
		setLab( { stubs: [], footer_phone: PHONE, hide_author: true, hide_image: true } );
		forgetChecks();
		testsCli( `wp eval 'update_option( "perfschema_organization", array( "name" => get_bloginfo( "name" ), "telephone" => "${ PHONE }" ) );'` );
	} );

	test.afterAll( () => {
		forgetChecks();
		removeLab();
	} );

	test( 'what the theme hides is left out, and comes back once shown', async ( { page } ) => {
		checkAll();
		const left = articleLeftOut();
		expect( left ).toMatch( /^\s*author \(/m );
		expect( left ).toMatch( /^\s*image \(/m );
		switchOn();

		const post = newest();
		for ( const url of [ '/', post ] ) {
			const { items, missing } = await unseen( page, url );
			expect( items.length, `an item of ours on ${ url }` ).toBeGreaterThan( 0 );
			expect( missing, `no shown value of ours is absent from ${ url }` ).toEqual( [] );
		}
		const hidden = ( await unseen( page, post ) ).items.find( ( item ) => hasType( item, 'Article' ) );
		// Without this, an absent Article would make the two checks below pass vacuously.
		expect( hidden, 'an Article of ours on the post' ).toBeDefined();
		expect( hidden?.author ).toBeUndefined();
		expect( hidden?.image ).toBeUndefined();

		// F4: the theme shows them again, Check now, and the next page view prints them.
		setLab( { hide_author: false, hide_image: false } );
		checkAll();
		expect( articleLeftOut() ).not.toMatch( /^\s*author \(/m );
		const shown = await unseen( page, post );
		expect( shown.missing ).toEqual( [] );
		const article = shown.items.find( ( item ) => hasType( item, 'Article' ) );
		expect( article?.author?.name ).toBeTruthy();
	} );
} );
