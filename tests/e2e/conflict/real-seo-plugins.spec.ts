import { test, expect } from '@wordpress/e2e-test-utils-playwright';
import { runDueCron, testsCli, wpCli } from '../utils/debug-log';
import { installLab, removeLab, setLab } from '../utils/lab';

// The nightly conflict leg (SPEC §11, §12; QUALITY §2): F4 and F5 beside the real Yoast SEO and Rank Math,
// in place of lab-yoast-stub and lab-rankmath-stub. It answers SPEC §15 questions 1, 2 and 5.
// The real plugins come from the factory's conflict-set tooling. Where one is not installed (the dev
// stack, the PR gate) its run skips; the nightly must show it ran, not skipped.
const SCREEN = '/wp-admin/tools.php?page=performant-schema-markup';
const PLUGINS = [
	{ name: 'Yoast SEO', slug: 'wordpress-seo', source: 'yoast' },
	{ name: 'Rank Math', slug: 'seo-by-rank-math', source: 'rankmath' },
];
const JSON_LD = /<script type="application\/ld\+json"([^>]*)>([\s\S]*?)<\/script>/g;

type Item = Record< string, unknown >;

/** Every JSON-LD item on a page, flattened out of @graph lists, with whether the block is ours. */
function items( html: string ): { item: Item; ours: boolean }[] {
	const found: { item: Item; ours: boolean }[] = [];
	for ( const [ , attributes, body ] of html.matchAll( JSON_LD ) ) {
		let data: unknown;
		try {
			data = JSON.parse( body );
		} catch {
			continue;
		}
		const walk = ( value: unknown ): void => {
			if ( Array.isArray( value ) ) {
				value.forEach( walk );
			} else if ( value && typeof value === 'object' ) {
				const object = value as Item;
				if ( object[ '@type' ] ) {
					found.push( { item: object, ours: attributes.includes( 'data-perfschema' ) || String( object[ '@id' ] ?? '' ).includes( 'perfschema' ) } );
				}
				Object.values( object ).forEach( walk );
			}
		};
		walk( data );
	}
	return found;
}

function types( item: Item ): string[] {
	return [ item[ '@type' ] ].flat().map( String );
}

function state(): { plan: Record< string, { plan: string; sources: unknown } > } {
	return JSON.parse( wpCli( 'option get perfschema_state --format=json' ) || '{"plan":{}}' );
}

function version( slug: string ): string {
	return wpCli( `plugin get ${ slug } --field=version` ).trim();
}

async function finishCheck( page: import( '@playwright/test' ).Page ): Promise< void > {
	await page.goto( SCREEN );
	await page.getByRole( 'button', { name: 'Check now' } ).click();
	await expect
		.poll(
			async () => {
				runDueCron();
				return page.locator( '[data-perfschema-plan], [data-perfschema-pages]' ).count();
			},
			{ timeout: 240_000, intervals: [ 2_000 ] }
		)
		.toBeGreaterThan( 0 );
}

function resetOurs(): void {
	testsCli(
		`wp eval 'Performant\\SchemaMarkup\\Pages::delete_not_in( array() ); delete_option( "perfschema_state" ); delete_option( "perfschema_settings" );'`
	);
}

test.describe( 'Real SEO plugins (conflict leg)', () => {
	test.describe.configure( { timeout: 600_000 } );

	for ( const plugin of PLUGINS ) {
		test( `F4 and F5 beside ${ plugin.name }`, async ( { page, request }, testInfo ) => {
			test.skip( ! wpCli( `plugin is-installed ${ plugin.slug } && echo yes` ).includes( 'yes' ), `${ plugin.name } is not installed (conflict leg only)` );

			installLab();
			try {
				// Our plugin's own home and post are what the checks sample; the lab theme gives them a body.
				setLab( { stubs: [], footer_phone: '+1 555 0100' } );
				wpCli( `plugin activate ${ plugin.slug }` );
				resetOurs();
				wpCli( `option update perfschema_organization '{"name":"Lab","telephone":"+1 555 0100"}' --format=json` );
				const versionNote = `${ plugin.name } ${ version( plugin.slug ) }, ${ new Date().toISOString().slice( 0, 10 ) }`;
				testInfo.annotations.push( { type: 'plugin-version', description: versionNote } );

				// F4 criteria 2: the plan is `complete` and names the plugin.
				await finishCheck( page );
				const plan = state().plan;
				expect( plan.organization.plan, 'Organization plan' ).toBe( 'complete' );
				expect( plan.article.plan, 'Article plan' ).toBe( 'complete' );
				expect( JSON.stringify( plan.article.sources ) ).toContain( plugin.source );

				// F4 criteria 8: with the theme stub printing an Article too, the kind is left alone.
				setLab( { stubs: [ 'theme' ] } );
				await finishCheck( page );
				expect( state().plan.article.plan, 'Article plan with the theme stub' ).toBe( 'leave' );
				setLab( { stubs: [] } );
				await finishCheck( page );
				await page.getByRole( 'button', { name: 'Switch on' } ).click();
				await expect( page.locator( '[data-perfschema-plan]' ) ).toHaveCount( 0 );

				// F5 criteria 3 to 6 and §12 P1 no-duplicates, after Switch on, on the home page and a post.
				const postUrl = wpCli( 'post list --post_type=post --post_status=publish --posts_per_page=1 --field=url' ).trim().split( '\n' )[ 0 ];
				for ( const url of [ '/', postUrl ] ) {
					const html = await ( await request.get( url ) ).text();
					const all = items( html );
					const organizations = all.filter( ( { item } ) => types( item ).includes( 'Organization' ) );
					const articles = all.filter( ( { item } ) => types( item ).includes( 'Article' ) );
					expect( organizations.length, `Organization items on ${ url }` ).toBe( 1 );
					expect( articles.length, `Article items on ${ url }` ).toBeLessThanOrEqual( 1 );
					expect( html, 'no block of ours beside theirs' ).not.toContain( 'data-perfschema' );
					if ( url === '/' ) {
						expect( JSON.stringify( organizations[ 0 ].item ), 'telephone added to their Organization' ).toContain( '555 0100' );
					}
				}
				// Our Article is added or completed on the post; their `author` is not touched. We cannot read
				// "before" from the real plugin, so the check is: with ours off the author is the same.
				const withOurs = items( await ( await request.get( postUrl ) ).text() ).find( ( { item } ) => types( item ).includes( 'Article' ) );
				expect( withOurs, 'one Article on the post' ).toBeTruthy();
				wpCli( 'plugin deactivate performant-schema-markup' );
				const without = items( await ( await request.get( postUrl ) ).text() ).find( ( { item } ) => types( item ).includes( 'Article' ) );
				wpCli( 'plugin activate performant-schema-markup' );
				if ( without && withOurs?.item.author ) {
					expect( JSON.stringify( withOurs.item.author ), 'their author, byte for byte' ).toBe( JSON.stringify( without.item.author ) );
				}

				// Open questions 1 and 2: the data's shape, and where the filter runs. Recorded in the report
				// for SPEC §15; an @id on every entity is what F1's source rule needs.
				const html = await ( await request.get( '/' ) ).text();
				const noId = items( html ).filter( ( { item } ) => ! item[ '@id' ] && ! types( item ).includes( 'ListItem' ) );
				testInfo.annotations.push( { type: 'items-without-@id', description: JSON.stringify( noId.map( ( { item } ) => types( item ) ) ) } );
				const first = html.indexOf( 'application/ld+json' );
				expect( first, 'JSON-LD printed in the head, before our wp_head 99 would run' ).toBeGreaterThan( -1 );
				expect( first, 'in the head' ).toBeLessThan( html.indexOf( '</head>' ) );
			} finally {
				wpCli( `plugin deactivate ${ plugin.slug }` );
				resetOurs();
				removeLab();
			}
		} );
	}

	test( 'a product page with WooCommerce and Rank Math (open question 5)', async ( { page, request }, testInfo ) => {
		test.skip( ! wpCli( 'plugin is-installed seo-by-rank-math && echo yes' ).includes( 'yes' ), 'Rank Math is not installed (conflict leg only)' );
		test.skip( ! wpCli( 'plugin is-installed woocommerce && echo yes' ).includes( 'yes' ), 'WooCommerce is not installed' );

		installLab();
		try {
			setLab( { stubs: [] } );
			wpCli( 'plugin activate woocommerce seo-by-rank-math' );
			const url = wpCli( 'post list --post_type=product --post_status=publish --posts_per_page=1 --field=url' ).trim().split( '\n' )[ 0 ];
			test.skip( ! url, 'the fixture has no product' );
			const count = items( await ( await request.get( url ) ).text() ).filter( ( { item } ) => types( item ).includes( 'Product' ) ).length;
			// Recorded, not judged: SPEC §15 question 5 takes this number and the versions.
			testInfo.annotations.push( {
				type: 'product-items',
				description: `${ count } (WooCommerce ${ version( 'woocommerce' ) }, Rank Math ${ version( 'seo-by-rank-math' ) })`,
			} );
			expect( count, 'at least one Product item' ).toBeGreaterThan( 0 );
			void page;
		} finally {
			wpCli( 'plugin deactivate seo-by-rank-math' );
			removeLab();
		}
	} );
} );
