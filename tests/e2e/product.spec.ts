import { test, expect } from '@wordpress/e2e-test-utils-playwright';
import { testsCli } from './utils/debug-log';
import { seedFixture } from './utils/fixture';
import { checkAll, forgetChecks, hasType, ldBlocks, ldItems, shownPage, switchOn } from './utils/lab';

// SPEC §12 P3, F5 (product.spec): WooCommerce's Product is checked and completed with the brand, never
// replaced. The three fixture products (#9): no price, no image, and price, image and brand "Northwind".
const SCREEN = '/wp-admin/tools.php?page=performant-schema-markup';

function productUrls(): string[] {
	// Oldest first by post_modified_gmt: without a price, without an image, with everything.
	return testsCli( 'wp post list --post_type=product --post_status=publish --orderby=modified --order=ASC --field=url' )
		.split( '\n' )
		.map( ( line ) => line.trim() )
		.filter( Boolean );
}

test.describe( 'Product', () => {
	test.describe.configure( { timeout: 600_000 } );

	test.beforeAll( () => {
		seedFixture();
		forgetChecks();
	} );

	test.afterAll( () => {
		forgetChecks();
	} );

	test( 'each fixture product gets its row, and the branded one its brand', async ( { page, request } ) => {
		const urls = productUrls();
		expect( urls, 'WooCommerce is on and the fixture made three products' ).toHaveLength( 3 );
		const [ noPrice, noImage, full ] = urls;
		checkAll();

		const none = shownPage( noPrice );
		expect( none.status ).toBe( 'warning' );
		expect( none.findings.some( ( f ) => f.code === 'missing_item' ) ).toBe( true );

		const plain = shownPage( noImage );
		expect( plain.status ).toBe( 'warning' );
		expect( plain.findings.some( ( f ) => f.level === 'warning' && JSON.stringify( f.property ).includes( 'image' ) ) ).toBe( true );

		const complete = shownPage( full );
		// Since #168 a page with no og:/twitter: tags is a warning for that alone (card_missing); nothing else is wrong.
		expect( complete.findings.filter( ( f ) => f.kind !== 'social' ), JSON.stringify( complete.findings ) ).toEqual( [] );
		expect( complete.status, JSON.stringify( complete.findings ) ).toBe( complete.findings.length ? 'warning' : 'ok' );

		// The Pages tab shows the same rows.
		await page.goto( SCREEN );
		await expect( page.locator( '[data-perfschema-pages]' ) ).toBeVisible();

		switchOn();
		for ( const url of urls ) {
			const products = ldItems( ldBlocks( await ( await request.get( url ) ).text() ) ).filter( ( { item } ) => hasType( item, 'Product' ) );
			expect( products.length, `at most one Product on ${ url }` ).toBeLessThanOrEqual( 1 );
			if ( url === full ) {
				expect( products ).toHaveLength( 1 );
				expect( products[ 0 ].ours, 'WooCommerce printed it, not us' ).toBe( false );
				expect( products[ 0 ].item.brand?.name ).toBe( 'Northwind' );
			} else if ( products.length ) {
				expect( products[ 0 ].item.brand, 'a product with no brand is left unchanged' ).toBeUndefined();
			}
		}
	} );
} );
