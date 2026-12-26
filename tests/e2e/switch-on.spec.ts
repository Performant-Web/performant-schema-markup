import { test, expect } from '@wordpress/e2e-test-utils-playwright';
import { runDueCron, testsCli, wpCli } from './utils/debug-log';
import { installLab, removeLab, setLab } from './utils/lab';

// The plan and Switch on, the Settings tab and the organisation form (SPEC §8 F4, F6, F7; §12 switch-on.spec),
// on the lab fixture with no SEO plugin.
const SCREEN = '/wp-admin/tools.php?page=performant-schema-markup';
const PHONE = '+1 555 0100';

// The settings route as both permalink forms show it: /wp-json/performant-schema/v1/settings and
// /?rest_route=/performant-schema/v1/settings. Matching the decoded path covers both.
const SETTINGS_ROUTE = 'performant-schema/v1/settings';
const isSettingsRoute = ( url: URL ): boolean => decodeURIComponent( url.href ).includes( SETTINGS_ROUTE );

// The name is the site title, which the lab theme shows on the home page; the phone is in its footer.
function forgetRun(): void {
	testsCli(
		`wp eval 'Performant\\SchemaMarkup\\Pages::delete_not_in( array() ); delete_option( "perfschema_state" ); delete_option( "perfschema_settings" ); update_option( "perfschema_organization", array( "name" => get_bloginfo( "name" ), "telephone" => "${ PHONE }" ) );'`
	);
}

test.describe( 'Switch on', () => {
	test.describe.configure( { timeout: 600_000 } );

	test.beforeAll( () => {
		installLab();
		setLab( { footer_phone: PHONE } );
		forgetRun();
	} );

	test.afterAll( () => {
		wpCli( 'option delete perfschema_organization' );
		forgetRun();
		removeLab();
	} );

	test( 'the plan, Switch on, the Settings tab and the organisation form', async ( { page, request } ) => {
		await page.goto( SCREEN );
		await page.getByRole( 'button', { name: 'Check now' } ).click();
		const plan = page.locator( '[data-perfschema-plan]' );
		await expect
			.poll(
				async () => {
					runDueCron();
					return page.locator( '[data-perfschema-pages]' ).count();
				},
				{ timeout: 240_000, intervals: [ 2_000 ] }
			)
			.toBeGreaterThan( 0 );
		await expect( page.locator( '[data-perfschema-pages]' ) ).toBeVisible();

		await expect( plan ).toBeVisible();
		// Every kind: organisation, article, product, then Social cards and Breadcrumb trail (#174).
		await expect( plan.locator( '[data-perfschema-plan-kind]' ) ).toHaveCount( 5 );
		await plan.getByRole( 'button', { name: 'Switch on' } ).click();
		await expect( page.locator( '[data-perfschema-pages]' ) ).toBeVisible();
		await expect( plan ).toHaveCount( 0 );

		await page.locator( '.nav-tab', { hasText: 'Settings' } ).click();
		await expect( page.locator( 'input[data-perfschema-kind="organization"]' ) ).toBeChecked();
		await expect( page.getByRole( 'button', { name: 'Switch everything off' } ) ).toBeVisible();

		const form = page.locator( '[data-perfschema-organization]' );
		await form.getByLabel( 'Phone' ).fill( PHONE );
		await form.getByLabel( 'Email' ).fill( 'nobody@example.com' );
		await form.getByRole( 'button', { name: 'Save organisation details' } ).click();
		await expect( form.locator( '[data-perfschema-field="email"] [data-perfschema-field-note]' ) ).toHaveText(
			"Not added: this isn't shown on your home page. Add it to the page, for example in the footer, then save again."
		);

		// Keep data: a failed save leaves the box as it was saved and says why.
		const keep = page.locator( '[data-perfschema-keep-data]' );
		const saved = await keep.isChecked();
		await page.route(
			isSettingsRoute,
			( route ) => route.fulfill( { status: 500, contentType: 'application/json', body: JSON.stringify( { code: 'failed', message: 'Could not save.' } ) } )
		);
		await keep.click();
		await expect( page.locator( '#perfschema-screen [data-perfschema-notice]' ) ).toBeVisible();
		await expect( keep ).toBeEnabled();
		await expect( keep ).toBeChecked( { checked: saved } );
		await page.unroute( isSettingsRoute );

		const html = await ( await request.get( '/' ) ).text();
		const blocks = [ ...html.matchAll( /<script type="application\/ld\+json" data-perfschema>([\s\S]*?)<\/script>/g ) ];
		expect( blocks ).toHaveLength( 1 );
		const json = JSON.stringify( JSON.parse( blocks[ 0 ][ 1 ] ) );
		expect( json ).toContain( '"Organization"' );
		expect( json ).toContain( '"telephone"' );
		expect( json ).not.toContain( '"email"' );
	} );
} );
