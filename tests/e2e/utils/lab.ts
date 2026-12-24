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
	status?: Record< number, 404 | 301 >;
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
