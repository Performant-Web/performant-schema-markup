import { outboundRequests, testsCli, wpCli, type OutboundRequest } from './debug-log';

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
	footer_text?: string;
	status?: Record< number, 404 | 301 >;
	extra_article_post?: number;
	trail?: '' | 'home' | 'start';
	theme_breadcrumb?: boolean;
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

// Helpers for the hardening specs (product, output, left-out, organization; SPEC §12). The check run
// goes through WP-CLI, which runs it to the end in one call (F7), so a spec needs no cron polling.

/** One JSON-LD block of a page: its parsed data (null when it isn't valid JSON) and whether it is ours. */
export type LdBlock = { ours: boolean; raw: string; data: any };

/** Every `application/ld+json` block of a page's HTML. */
export function ldBlocks( html: string ): LdBlock[] {
	return [ ...html.matchAll( /<script type="application\/ld\+json"([^>]*)>([\s\S]*?)<\/script>/g ) ].map( ( m ) => {
		let data: any = null;
		try {
			data = JSON.parse( m[ 2 ] );
		} catch {
			data = null;
		}
		return { ours: /\bdata-perfschema\b/.test( m[ 1 ] ), raw: m[ 2 ], data };
	} );
}

/** Every item of the blocks, flattened out of `@graph` lists and arrays, with the block it came from. */
export function ldItems( blocks: LdBlock[] ): { ours: boolean; item: any }[] {
	const items: { ours: boolean; item: any }[] = [];
	const walk = ( ours: boolean, value: any ) => {
		if ( Array.isArray( value ) ) {
			value.forEach( ( v ) => walk( ours, v ) );
		} else if ( value && typeof value === 'object' ) {
			if ( value[ '@graph' ] ) {
				walk( ours, value[ '@graph' ] );
			} else if ( value[ '@type' ] ) {
				items.push( { ours, item: value } );
			} else {
				Object.values( value ).forEach( ( v ) => walk( ours, v ) );
			}
		}
	};
	blocks.forEach( ( block ) => walk( block.ours, block.data ) );
	return items;
}

/** Whether an item has the given type. */
export function hasType( item: any, type: string ): boolean {
	return ( [] as string[] ).concat( item?.[ '@type' ] ?? [] ).includes( type );
}

/** Forget every row, the run's state and our settings, so the next check is a first one. */
export function forgetChecks(): void {
	testsCli(
		`wp eval 'Performant\\SchemaMarkup\\Pages::delete_not_in( array() ); delete_option( "perfschema_state" ); delete_option( "perfschema_settings" ); delete_option( "perfschema_organization" );'`
	);
}

/** A full check run, to the end (wp performant-schema check). */
export function checkAll(): string {
	return testsCli( 'wp performant-schema check' );
}

/** Switch on, as the plan says (wp performant-schema enable). */
export function switchOn(): string {
	return testsCli( 'wp performant-schema enable' );
}

/** The plan as WP-CLI prints it: the table and the left-out lines. */
export function planText(): string {
	return testsCli( 'wp performant-schema plan' );
}

/** One checked page's row: status, items, findings and notes (wp performant-schema show). */
export function shownPage( url: string ): { url: string; status: string; items: any[]; findings: any[]; notes: string[] } {
	return JSON.parse( testsCli( `wp performant-schema show '${ url.replace( /'/g, '' ) }' --format=json` ) );
}


/** The lab's stub sets for the §12 P1 and P4 specs: none, then each stub in turn. */
export const STUB_SETS: { name: string; stubs: NonNullable< LabSettings[ 'stubs' ] > }[] = [
	{ name: 'no stub', stubs: [] },
	{ name: 'lab-yoast-stub', stubs: [ 'yoast' ] },
	{ name: 'lab-rankmath-stub', stubs: [ 'rankmath' ] },
	{ name: 'lab-theme-stub', stubs: [ 'theme' ] },
];

/** Forget earlier checks and give the site the organisation details the plan needs. */
export function freshStart( phone: string ): void {
	forgetChecks();
	testsCli( `wp eval 'update_option( "perfschema_organization", array( "name" => get_bloginfo( "name" ), "telephone" => "${ phone }" ) );'` );
}

export type Sample = { label: string; url: string; id: number };

/** The newest published item of a type by post_modified_gmt, then ID (SPEC §8 F3). */
function newest( type: string ): Sample {
	const rows = JSON.parse( wpCli( `post list --post_type=${ type } --post_status=publish --posts_per_page=-1 --fields=ID,post_modified_gmt,url --format=json` ) || '[]' ) as { ID: number; post_modified_gmt: string; url: string }[];
	rows.sort( ( a, b ) => b.post_modified_gmt.localeCompare( a.post_modified_gmt ) || b.ID - a.ID );
	return { label: `newest ${ type }`, url: rows[ 0 ].url, id: rows[ 0 ].ID };
}

/** Whether WooCommerce is active on the dev site. */
export function wooActive(): boolean {
	return testsCli( 'wp plugin is-active woocommerce && echo yes || true' ).includes( 'yes' );
}

/** The sample pages (F3): home, the newest post, and the newest product when WooCommerce is on. */
export function samplePages(): Sample[] {
	const samples: Sample[] = [ { label: 'home', url: '/', id: 0 }, newest( 'post' ) ];
	if ( wooActive() ) {
		samples.push( newest( 'product' ) );
	}
	return samples;
}

/** Whether an item is ours: its @id holds #/perfschema/ (our block or our item in a stub's graph). */
export function isOurs( item: any ): boolean {
	return String( item?.[ '@id' ] ?? '' ).includes( '#/perfschema/' );
}
