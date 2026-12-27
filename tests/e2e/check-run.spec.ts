import { test, expect } from '@wordpress/e2e-test-utils-playwright';
import { outboundLogger, outboundRequests, runDueCron, testsCli } from './utils/debug-log';
import { installLab, removeLab } from './utils/lab';

// The screen's main flow (SPEC §8 F7, F3, §12 check-run.spec): the empty state, Check now with the
// progress line moving to the end, the list, a row's findings, and only requests to the site's own host.
const SCREEN = '/wp-admin/tools.php?page=performant-schema-markup';
const OURS = 'plugins/performant-schema-markup/';

function forgetRun(): void {
	testsCli( `wp eval 'Performant\\SchemaMarkup\\Pages::delete_not_in( array() ); delete_option( "perfschema_state" );'` );
}

test.describe( 'Check run', () => {
	test.describe.configure( { timeout: 600_000 } );

	test.beforeAll( () => {
		installLab();
		forgetRun();
	} );

	test.afterAll( () => {
		outboundLogger( 'off' );
		removeLab();
	} );

	test( 'Check now runs to the end and the list shows each page', async ( { page } ) => {
		await page.goto( SCREEN );
		await expect( page.locator( '[data-perfschema-header]' ) ).toHaveAttribute( 'data-colour', 'grey' );
		await expect( page.locator( '[data-perfschema-header-text]' ).filter( { hasText: 'See what structured data your site already has.' } ) ).toBeVisible();
		await expect( page.locator( '[data-perfschema-pages]' ) ).toHaveCount( 0 );

		outboundLogger( 'on' );
		await page.getByRole( 'button', { name: 'Check now' } ).click();
		const progress = page.locator( '[data-perfschema-progress-text]' );
		await expect( progress ).toBeVisible();

		const seen = new Set< string >();
		const list = page.locator( '[data-perfschema-pages]' );
		await expect
			.poll(
				async () => {
					if ( await progress.isVisible() ) {
						seen.add( ( await progress.innerText() ).trim() );
					}
					runDueCron();
					return list.count();
				},
				{ timeout: 240_000, intervals: [ 2_000 ] }
			)
			.toBeGreaterThan( 0 );
		await expect( list ).toBeVisible();
		expect( seen.size, 'the progress line moved' ).toBeGreaterThan( 1 );

		const all = Number( ( await page.locator( '.subsubsub a' ).first().innerText() ).match( /\((\d+)\)/ )?.[ 1 ] );
		expect( all ).toBeGreaterThan( 0 );
		await expect( page.locator( '[data-perfschema-row]' ) ).toHaveCount( Math.min( all, 20 ) );
		await expect( page.locator( '[data-perfschema-header]' ) ).not.toHaveAttribute( 'data-colour', 'grey' );
		await expect( page.locator( '[data-perfschema-rules-date]' ) ).toContainText( "Checked against Google's published requirements as read on" );

		const row = page.locator( '[data-perfschema-row]' ).first();
		await row.locator( 'summary' ).click();
		await expect( row.getByRole( 'button', { name: 'Check again' } ) ).toBeVisible();
		await expect( row.locator( '[data-perfschema-rich]' ) ).toHaveAttribute( 'href', 'https://search.google.com/test/rich-results' );
		const withFindings = page.locator( '[data-perfschema-row]:has([data-perfschema-findings])' ).first();
		if ( ( await withFindings.count() ) > 0 ) {
			// Since #168 every page without card tags has a finding, so this can be the row opened above: don't close it.
			if ( ! ( await withFindings.locator( 'details' ).evaluate( ( el: HTMLDetailsElement ) => el.open ) ) ) {
				await withFindings.locator( 'summary' ).click();
			}
			await expect( withFindings.locator( '[data-perfschema-findings] li em' ).first() ).toBeVisible();
		}

		const requests = outboundRequests();
		expect( requests.length ).toBeGreaterThan( 0 );
		// WooCommerce (on in every check, #114) asks woocommerce.com from the cron events this spec runs: not ours.
		const ours = requests.filter( ( request ) => ! request.loopback && request.callers.some( ( file ) => file.startsWith( OURS ) ) );
		expect( ours, 'no request to another host from our files' ).toEqual( [] );
		expect( requests.some( ( request ) => request.url.includes( 'perfschema_check' ) ) ).toBe( true );
	} );

	test( 'The archive pages setting adds the category "Notes" to the list (F12)', async ( { page } ) => {
		// Start with the setting off, as a fresh site has it, so a leftover from an earlier run can't make the click a no-op.
		testsCli( `wp eval 'Performant\\SchemaMarkup\\Settings::set_check_archives( false );'` );
		testsCli(
			`wp eval '$c = wp_insert_term( "Notes", "category" ); $id = is_wp_error( $c ) ? $c->error_data["term_exists"] : $c["term_id"]; for ( $i = 1; $i <= 2; $i++ ) { wp_insert_post( array( "post_title" => "Note $i", "post_status" => "publish", "post_category" => array( $id ) ) ); }'`
		);
		try {
			await page.goto( `${ SCREEN }&tab=settings` );
			const saved = page.waitForResponse( ( response ) => decodeURIComponent( response.url() ).includes( 'performant-schema/v1/settings' ) && response.request().method() === 'POST' );
			await page.getByLabel( 'Also check category, tag and other archive pages' ).check();
			expect( ( await saved ).ok() ).toBe( true );

			await page.goto( SCREEN );
			await page.getByRole( 'button', { name: 'Check now' } ).click();
			await expect
				.poll(
					async () => {
						runDueCron();
						await page.goto( `${ SCREEN }&post_type=term` );
						return page.locator( '[data-perfschema-row]' ).filter( { hasText: 'Notes' } ).count();
					},
					{ timeout: 240_000, intervals: [ 3_000 ] }
				)
				.toBe( 1 );
			await page.goto( SCREEN );
			await expect( page.locator( '[data-perfschema-progress-text]' ) ).toBeHidden( { timeout: 240_000 } );
		} finally {
			// Later specs count rows and posts, so leave the site as found.
			testsCli( `wp eval '$t = get_term_by( "name", "Notes", "category" ); if ( $t ) { foreach ( get_posts( array( "category" => $t->term_id, "numberposts" => -1, "post_status" => "any", "fields" => "ids" ) ) as $p ) { wp_delete_post( $p, true ); } wp_delete_term( $t->term_id, "category" ); } Performant\\SchemaMarkup\\Settings::set_check_archives( false );'` );
		}
		expect( testsCli( `wp eval 'echo (int) get_term_by( "name", "Notes", "category" ), (int) Performant\\SchemaMarkup\\Settings::get()["check_archives"];'` ).trim() ).toBe( '00' );
	} );
} );
