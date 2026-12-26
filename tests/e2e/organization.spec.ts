import { test, expect } from '@wordpress/e2e-test-utils-playwright';
import { testsCli } from './utils/debug-log';
import { seedFixture } from './utils/fixture';
import { checkAll, forgetChecks, hasType, installLab, ldBlocks, ldItems, removeLab, setLab, shownPage, switchOn } from './utils/lab';

// SPEC §12 F6 (organization.spec): the organisation form on the Settings tab, and the held phone of
// F4 "Checked before printed".
const SCREEN = '/wp-admin/tools.php?page=performant-schema-markup';
const PHONE = '+1 555 0100';
const NEW_PHONE = '+1 555 0199';
const NOT_ADDED = "Not added: this isn't shown on your home page. Add it to the page, for example in the footer, then save again.";

const stored = () => testsCli( 'wp option get perfschema_organization --format=json' ).trim();

async function homeOrganization( request: any ): Promise< any > {
	const items = ldItems( ldBlocks( await ( await request.get( '/' ) ).text() ) );
	return items.find( ( { ours, item } ) => ours && hasType( item, 'Organization' ) )?.item;
}

test.describe( 'Organization', () => {
	test.describe.configure( { timeout: 600_000 } );

	test.beforeAll( () => {
		seedFixture();
		installLab();
		setLab( { stubs: [], footer_phone: PHONE } );
		forgetChecks();
		testsCli( `wp eval 'update_option( "perfschema_organization", array( "name" => get_bloginfo( "name" ), "telephone" => "${ PHONE }" ) );'` );
		checkAll();
		switchOn();
	} );

	test.afterAll( () => {
		forgetChecks();
		removeLab();
	} );

	test( 'an email not on the home page is left out with the note', async ( { page, request } ) => {
		await page.goto( SCREEN );
		await page.locator( '.nav-tab', { hasText: 'Settings' } ).click();
		const form = page.locator( '[data-perfschema-organization]' );
		await form.getByLabel( 'Phone' ).fill( PHONE );
		await form.getByLabel( 'Email' ).fill( 'nobody@example.com' );
		await form.getByRole( 'button', { name: 'Save organisation details' } ).click();
		await expect( form.locator( '[data-perfschema-field="email"] [data-perfschema-field-note]' ) ).toHaveText( NOT_ADDED );
		await expect( form.locator( '[data-perfschema-field="telephone"] [data-perfschema-field-note]' ) ).toBeHidden();

		const home = shownPage( new URL( '/', page.url() ).href );
		expect( home.findings.filter( ( f ) => f.code === 'not_shown_ours' && f.property === 'email' ) ).toEqual( [] );
		const organization = await homeOrganization( request );
		expect( organization?.telephone ).toBe( PHONE );
		expect( organization?.email ).toBeUndefined();
	} );

	test( 'a small logo and a bad profile link are refused, and nothing is saved', async ( { page, requestUtils } ) => {
		const small = testsCli(
			`wp eval '$f = wp_upload_dir()["path"] . "/perfschema-small.png"; $i = imagecreatetruecolor( 100, 100 ); imagepng( $i, $f ); $id = wp_insert_attachment( array( "post_mime_type" => "image/png", "post_title" => "Small logo", "post_status" => "inherit" ), $f ); require_once ABSPATH . "wp-admin/includes/image.php"; wp_update_attachment_metadata( $id, wp_generate_attachment_metadata( $id, $f ) ); echo $id;'`
		).trim();
		try {
			const before = stored();
			await page.goto( SCREEN );
			await page.locator( '.nav-tab', { hasText: 'Settings' } ).click();
			const form = page.locator( '[data-perfschema-organization]' );
			await form.locator( 'input[name="logo"]' ).evaluate( ( input: HTMLInputElement, id ) => ( input.value = id ), small );
			await form.getByRole( 'button', { name: 'Save organisation details' } ).click();
			await expect( page.getByText( 'The logo must be at least 112 by 112 pixels.' ).first() ).toBeVisible();
			expect( stored() ).toBe( before );

			await form.locator( 'input[name="logo"]' ).evaluate( ( input: HTMLInputElement ) => ( input.value = '0' ) );
			await form.getByLabel( 'Profile link 1', { exact: true } ).fill( 'ftp://example.com/us' );
			await form.getByRole( 'button', { name: 'Save organisation details' } ).click();
			await expect( page.getByText( /profile link \(same_as\)/i ).first() ).toBeVisible();
			expect( stored() ).toBe( before );

			// The form has ten link fields, so the eleventh goes through the same route the form uses.
			const eleven = Array.from( { length: 11 }, ( _, i ) => `https://example.com/${ i }` );
			const refused = await requestUtils
				.rest( { method: 'POST', path: '/performant-schema/v1/organization', data: { name: 'Lab', same_as: eleven } } )
				.then( () => null, ( error: any ) => error );
			expect( JSON.stringify( refused ) ).toContain( 'same_as' );
			expect( stored() ).toBe( before );
		} finally {
			testsCli( `wp post delete ${ Number( small ) } --force` );
		}
	} );

	test( 'a phone changed while a check runs is held until a check sees it', async ( { requestUtils, request } ) => {
		await requestUtils.rest( { method: 'POST', path: '/performant-schema/v1/check' } );
		try {
			const saved: any = await requestUtils.rest( {
				method: 'POST',
				path: '/performant-schema/v1/organization',
				data: { name: testsCli( 'wp option get blogname' ).trim(), telephone: NEW_PHONE },
			} );
			expect( saved.rechecked ).toBe( false );
			expect( ( await homeOrganization( request ) )?.telephone ).toBeUndefined();
		} finally {
			await requestUtils.rest( { method: 'POST', path: '/performant-schema/v1/check/cancel' } );
		}
		setLab( { footer_phone: NEW_PHONE } );
		checkAll();
		expect( ( await homeOrganization( request ) )?.telephone ).toBe( NEW_PHONE );
	} );

	test( 'with a business type the home item is a Restaurant with its hours, once', async ( { requestUtils, request } ) => {
		const street = '1 Lab Street';
		setLab( { stubs: [], footer_phone: PHONE, footer_text: `${ street }. Open 9:00 to 17:00` } );
		forgetChecks();
		await requestUtils.rest( {
			method: 'POST',
			path: '/performant-schema/v1/organization',
			data: {
				name: testsCli( 'wp option get blogname' ).trim(),
				telephone: PHONE,
				street_address: street,
				business_type: 'Restaurant',
				opening_hours: [ { days: [ 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday' ], opens: '09:00', closes: '17:00' } ],
			},
		} );
		checkAll();
		switchOn();
		const items = ldItems( ldBlocks( await ( await request.get( '/' ) ).text() ) ).filter( ( { ours } ) => ours );
		const mine = items.filter( ( { item } ) => hasType( item, 'Restaurant' ) );
		expect( mine ).toHaveLength( 1 );
		expect( items.filter( ( { item } ) => hasType( item, 'Organization' ) ) ).toHaveLength( 0 );
		expect( mine[ 0 ].item.openingHoursSpecification ).toEqual( [
			{ '@type': 'OpeningHoursSpecification', dayOfWeek: [ 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday' ], opens: '09:00', closes: '17:00' },
		] );
		const home = shownPage( new URL( '/', 'http://localhost:8888' ).href );
		expect( home.findings.filter( ( f ) => f.code === 'duplicate' ) ).toEqual( [] );
	} );
} );
