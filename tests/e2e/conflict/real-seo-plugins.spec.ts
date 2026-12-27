import { test, expect } from '@wordpress/e2e-test-utils-playwright';
import type { APIRequestContext, Page } from '@playwright/test';
import { runDueCron, testsCli, wpCli } from '../utils/debug-log';
import { installLab, removeLab, setLab } from '../utils/lab';

// The nightly conflict leg (SPEC §11, §12; QUALITY §2): F4 and F5 beside the real Yoast SEO and Rank Math,
// in place of lab-yoast-stub and lab-rankmath-stub. It answers SPEC §15 questions 1, 2 and 5.
// The real plugins come from the factory's conflict-set tooling. Where one is not installed (the dev
// stack, the PR gate) its run skips; on the conflict leg (PERFSCHEMA_CONFLICTS_REQUIRED=1) it fails instead,
// so a missing plugin can't leave the nightly green with every test skipped.
// To see that failure: PERFSCHEMA_CONFLICTS_REQUIRED=1 bin/check --gate (bin/check passes the flag to Playwright).
const SCREEN = '/wp-admin/tools.php?page=performant-schema-markup';
const PLUGINS = [
	{ name: 'Yoast SEO', slug: 'wordpress-seo', source: 'yoast' },
	{ name: 'Rank Math', slug: 'seo-by-rank-math', source: 'rankmath' },
];
const WOOCOMMERCE = { name: 'WooCommerce', slug: 'woocommerce' };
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

function ofType( html: string, type: string ): Item[] {
	return items( html )
		.filter( ( { item } ) => types( item ).includes( type ) )
		.map( ( { item } ) => item );
}

function state(): { plan: Record< string, { plan: string; sources: unknown } > } {
	return JSON.parse( wpCli( 'option get perfschema_state --format=json' ) || '{"plan":{}}' );
}

function version( slug: string ): string {
	return wpCli( `plugin get ${ slug } --field=version` ).trim();
}

/** Whether a plugin is active now. WP-CLI's exit status is not used: wpCli returns what was printed. */
function isActive( slug: string ): boolean {
	return wpCli( `plugin is-active ${ slug } && echo yes` ).includes( 'yes' );
}

/**
 * Whether a plugin is installed. A missing one skips its test, except on the conflict leg, where it fails
 * with the message below: the nightly must show the run, not a skip.
 */
function installed( name: string, slug: string ): boolean {
	if ( wpCli( `plugin is-installed ${ slug } && echo yes` ).includes( 'yes' ) ) {
		return true;
	}
	if ( process.env.PERFSCHEMA_CONFLICTS_REQUIRED === '1' ) {
		throw new Error( `${ name } is required for the conflict run but is not installed in this site` );
	}
	return false;
}

/** Runs a check from the screen and waits until its plan or page list is there (WP-Cron driven). */
async function finishCheck( page: Page ): Promise< void > {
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

/** Starts a new run and drives it with WP-Cron until its progress line has gone, so the site is in its finished state. */
async function finishNewRun( page: Page ): Promise< void > {
	await page.goto( SCREEN );
	const progress = page.locator( '[data-perfschema-progress-text]' );
	await page.getByRole( 'button', { name: 'Check now' } ).click();
	await expect( progress ).toBeVisible();
	await expect
		.poll(
			async () => {
				runDueCron();
				return progress.isVisible();
			},
			{ timeout: 240_000, intervals: [ 2_000 ] }
		)
		.toBe( false );
	await expect( page.locator( '[data-perfschema-pages]' ) ).toBeVisible();
}

/** On each URL: one Organization, at most one Article, and no block of ours beside theirs. Returns the Organizations. */
async function expectNoDuplicates( request: APIRequestContext, urls: string[] ): Promise< Item[][] > {
	const found: Item[][] = [];
	for ( const url of urls ) {
		const html = await ( await request.get( url ) ).text();
		const organizations = ofType( html, 'Organization' );
		expect( organizations.length, `Organization items on ${ url }` ).toBe( 1 );
		expect( ofType( html, 'Article' ).length, `Article items on ${ url }` ).toBeLessThanOrEqual( 1 );
		expect( html, 'no block of ours beside theirs' ).not.toContain( 'data-perfschema' );
		found.push( organizations );
	}
	return found;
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
			test.skip( ! installed( plugin.name, plugin.slug ), `${ plugin.name } is not installed (conflict leg only)` );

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
				const [ homeOrganizations ] = await expectNoDuplicates( request, [ '/', postUrl ] );
				expect( JSON.stringify( homeOrganizations[ 0 ] ), 'telephone added to their Organization' ).toContain( '555 0100' );

				// Our Article is added or completed on the post; their `author` is not touched. We cannot read
				// "before" from the real plugin, so the check is: with ours off the author is the same.
				const withOurs = ofType( await ( await request.get( postUrl ) ).text(), 'Article' )[ 0 ];
				expect( withOurs, 'one Article on the post' ).toBeTruthy();
				wpCli( 'plugin deactivate performant-schema-markup' );
				const without = ofType( await ( await request.get( postUrl ) ).text(), 'Article' )[ 0 ];
				wpCli( 'plugin activate performant-schema-markup' );
				expect( without, 'one Article on the post with our plugin off' ).toBeTruthy();
				const theirAuthor = without.author;
				if ( theirAuthor !== undefined ) {
					expect( JSON.stringify( withOurs.author ), 'their author, byte for byte' ).toBe( JSON.stringify( theirAuthor ) );
				} else {
					// The real plugin prints no author here: recorded for SPEC §15, not a pass for nothing.
					testInfo.annotations.push( { type: 'no-author', description: versionNote } );
				}

				// §12 P1 no-duplicates after the next finished run: the same checks once the run has run.
				await finishNewRun( page );
				await expectNoDuplicates( request, [ '/', postUrl ] );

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
		test.skip( ! installed( 'Rank Math', 'seo-by-rank-math' ), 'Rank Math is not installed (conflict leg only)' );
		test.skip( ! installed( WOOCOMMERCE.name, WOOCOMMERCE.slug ), 'WooCommerce is not installed (conflict leg only)' );

		installLab();
		// WooCommerce is on by default in the dev stack (.dev.env, #114): leave it as it was found.
		const wooWasActive = isActive( WOOCOMMERCE.slug );
		try {
			setLab( { stubs: [] } );
			wpCli( 'plugin activate woocommerce seo-by-rank-math' );
			const url = wpCli( 'post list --post_type=product --post_status=publish --posts_per_page=1 --field=url' ).trim().split( '\n' )[ 0 ];
			test.skip( ! url, 'the fixture has no product' );
			const count = ofType( await ( await request.get( url ) ).text(), 'Product' ).length;
			// Recorded, not judged: SPEC §15 question 5 takes this number and the versions.
			testInfo.annotations.push( {
				type: 'product-items',
				description: `${ count } (WooCommerce ${ version( WOOCOMMERCE.slug ) }, Rank Math ${ version( 'seo-by-rank-math' ) })`,
			} );
			expect( count, 'at least one Product item' ).toBeGreaterThan( 0 );
			void page;
		} finally {
			wpCli( 'plugin deactivate seo-by-rank-math' );
			if ( ! wooWasActive ) {
				wpCli( `plugin deactivate ${ WOOCOMMERCE.slug }` );
			}
			removeLab();
		}
	} );
} );
