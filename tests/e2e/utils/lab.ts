import { expect, type Page } from '@playwright/test';
import { outboundRequests, runDueCron, testsCli, wpCli, type OutboundRequest } from './debug-log';

// The schema lab (SPEC §12, tests/lab/): dev-only stubs, a theme and 404/301 pages, loaded by one
// must-use loader that is copied in by installLab() and removed by removeLab().
const LOADER = 'wp-content/mu-plugins/schemalab-loader.php';
const PREVIOUS_THEME = 'wp-content/schemalab-previous-theme';

export type LabSettings = {
	stubs?: ( 'yoast' | 'rankmath' | 'theme' | 'broken' )[];
	theme_stub_post_types?: string[];
	yoast_local_business?: boolean;
	rankmath_product?: boolean;
	hide_author?: boolean;
	hide_image?: boolean;
	footer_phone?: string;
	status?: Record< number, 404 | 301 >;
	extra_article_post?: number;
};

/** Copy the loader in and switch to the lab theme, remembering the one the site had. */
export function installLab(): void {
	testsCli(
		`mkdir -p wp-content/mu-plugins && cp wp-content/plugins/performant-schema-markup/tests/lab/lab-loader.php ${ LOADER }`
	);
	testsCli( `[ -f ${ PREVIOUS_THEME } ] || wp theme list --status=active --field=name > ${ PREVIOUS_THEME }` );
	wpCli( 'theme activate schema-lab' );
}

/**
 * Remove the loader and its option, and switch back to the previous theme. If that theme's file is
 * missing, fall back to another installed theme: the lab theme calls the loader's functions and would
 * fatal once the loader is gone.
 */
export function removeLab(): void {
	const previous = testsCli( `cat ${ PREVIOUS_THEME } 2>/dev/null || true` ).trim();
	const target = /^[\w-]+$/.test( previous ) && previous !== 'schema-lab' ? previous : firstOtherTheme();
	if ( target ) {
		wpCli( `theme activate ${ target }` );
	}
	wpCli( 'option delete schemalab_settings' );
	testsCli( `rm -f ${ LOADER } ${ PREVIOUS_THEME }` );
}

/** The first installed theme that is not the lab's, or '' when there is none. */
function firstOtherTheme(): string {
	const names = testsCli( 'wp theme list --field=name' ).split( '\n' ).map( ( name ) => name.trim() );
	return names.find( ( name ) => /^[\w-]+$/.test( name ) && name !== 'schema-lab' ) ?? '';
}

/** Merge settings into the lab's option and save them through WP-CLI. */
export function setLab( settings: LabSettings ): void {
	// Base64 keeps the JSON clear of the shell's quoting.
	const encoded = Buffer.from( JSON.stringify( settings ) ).toString( 'base64' );
	testsCli(
		`wp eval '$new = json_decode( base64_decode( "${ encoded }" ), true ); $old = get_option( "schemalab_settings", array() ); update_option( "schemalab_settings", array_merge( is_array( $old ) ? $old : array(), $new ), false );'`
	);
}

/** The outbound logger's entries that are our check requests (the request log, SPEC §12). */
export function checkRequests(): OutboundRequest[] {
	return outboundRequests().filter( ( request ) => request.url.includes( 'perfschema_check' ) );
}

const SCREEN = '/wp-admin/tools.php?page=performant-schema-markup';
const PHONE = '+1 555 0100';
export const STUB_SETS: { name: string; stubs: NonNullable< LabSettings[ 'stubs' ] > }[] = [
	{ name: 'no stub', stubs: [] },
	{ name: 'lab-yoast-stub', stubs: [ 'yoast' ] },
	{ name: 'lab-rankmath-stub', stubs: [ 'rankmath' ] },
	{ name: 'lab-theme-stub', stubs: [ 'theme' ] },
];

/** Forget any earlier run and give the site the organisation details the plan needs. */
export function forgetRun(): void {
	testsCli(
		`wp eval 'Performant\\SchemaMarkup\\Pages::delete_not_in( array() ); delete_option( "perfschema_state" ); delete_option( "perfschema_settings" ); update_option( "perfschema_organization", array( "name" => get_bloginfo( "name" ), "telephone" => "${ PHONE }" ) );'`
	);
}

/** Press Check now and drive the cron until the plan or the list shows. */
export async function finishCheck( page: Page ): Promise< void > {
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

/** Press Switch on when the plan is showing. */
export async function switchOn( page: Page ): Promise< void > {
	const plan = page.locator( '[data-perfschema-plan]' );
	if ( await plan.count() ) {
		await plan.getByRole( 'button', { name: 'Switch on' } ).click();
		await expect( plan ).toHaveCount( 0 );
	}
}

export type Sample = { label: string; path: string; id: number };

/** The newest published item of a type by post_modified_gmt, then ID (SPEC §8 F3), as a path. */
function newest( type: string ): Sample {
	const rows = JSON.parse( wpCli( `post list --post_type=${ type } --post_status=publish --posts_per_page=-1 --fields=ID,post_modified_gmt,url --format=json` ) || '[]' ) as { ID: number; post_modified_gmt: string; url: string }[];
	rows.sort( ( a, b ) => b.post_modified_gmt.localeCompare( a.post_modified_gmt ) || b.ID - a.ID );
	return { label: `newest ${ type }`, path: new URL( rows[ 0 ].url ).pathname + new URL( rows[ 0 ].url ).search, id: rows[ 0 ].ID };
}

/** The sample pages: home, the newest post, and the newest product when WooCommerce is on. */
export function samplePages(): Sample[] {
	const samples: Sample[] = [ { label: 'home', path: '/', id: 0 }, newest( 'post' ) ];
	if ( wpCli( 'plugin is-active woocommerce && echo yes' ).includes( 'yes' ) ) {
		samples.push( newest( 'product' ) );
	}
	return samples;
}

export type LdItem = { item: Record< string, unknown >; types: string[]; ours: boolean };

/** Every JSON-LD item on a page, @graph members included. Ours has an @id containing #/perfschema/. */
export function ldItems( html: string ): LdItem[] {
	const found: LdItem[] = [];
	for ( const [ , body ] of html.matchAll( /<script type="application\/ld\+json"[^>]*>([\s\S]*?)<\/script>/g ) ) {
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
				const item = value as Record< string, unknown >;
				if ( item[ '@type' ] ) {
					found.push( { item, types: [ item[ '@type' ] ].flat().map( String ), ours: String( item[ '@id' ] ?? '' ).includes( '#/perfschema/' ) } );
				}
				Object.values( item ).forEach( walk );
			}
		};
		walk( data );
	}
	return found;
}
