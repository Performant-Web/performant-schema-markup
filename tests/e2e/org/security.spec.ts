import { randomBytes } from 'node:crypto';
import type { APIRequestContext } from '@playwright/test';
import { test, expect } from '@wordpress/e2e-test-utils-playwright';
import { securityProbe, wpCli } from '../utils/debug-log';
import { setPluginStatus } from '../utils/main-flow';
import { submitLoginForm } from '../utils/login';

// Org pain suite, security (QUALITY §3, SPEC §13): every entry point of ours refuses anonymous users,
// subscribers and requests without a valid nonce, and nothing changes. The entry points are the five
// REST routes of Rest.php (#51, #60, and #89's four: enable, disable, settings, organization); an admin-ajax or admin-post action added later is listed here
// with its own refusals. tests/e2e/fixtures/security-probe.php lists our hooks and routes, and gives a
// user's own nonce for an action (`nonce_for`).
const NAMESPACE = '/performant-schema/v1';
const ROUTES: { method: 'GET' | 'POST'; path: string; params?: Record< string, string > }[] = [
	{ method: 'POST', path: '/check' },
	{ method: 'POST', path: '/check/page', params: { url: 'http://localhost:8888/' } },
	{ method: 'POST', path: '/check/cancel' },
	{ method: 'POST', path: '/enable' },
	{ method: 'POST', path: '/disable' },
	{ method: 'POST', path: '/settings' },
	{ method: 'POST', path: '/organization' },
	{ method: 'GET', path: '/status' },
	{ method: 'GET', path: '/pages' },
];
const REST: string[] = [ NAMESPACE, ...ROUTES.map( ( route ) => NAMESPACE + route.path ) ];
const AJAX: string[] = [];
const ADMIN_POST: string[] = [];

type Probe = { ajax: string[]; admin_post: string[]; rest: string[]; nonce: string };

async function probe( request: APIRequestContext, nonceFor = '' ): Promise< Probe > {
	const response = await request.get( `/wp-admin/admin-ajax.php?action=e2e_security_probe&nonce_for=${ nonceFor }` );
	expect( response.status(), 'the security probe answers' ).toBe( 200 );
	return ( await response.json() ) as Probe;
}

/** Call one route as the request's user. No nonce header when `nonce` is null. */
function call( request: APIRequestContext, route: ( typeof ROUTES )[ number ], nonce: string | null ) {
	const headers: Record< string, string > = null === nonce ? {} : { 'X-WP-Nonce': nonce };
	const url = `/index.php?rest_route=${ encodeURIComponent( NAMESPACE + route.path ) }`;
	const options = { headers, params: route.params };
	return 'GET' === route.method ? request.get( url, options ) : request.post( url, options );
}

/**
 * What a refused call must not touch: the check job's record (empty when no check was ever started),
 * the settings, the organisation values and the plan's state.
 */
function jobRecord(): string {
	return [ 'job_check', 'settings', 'organization', 'state' ]
		.map( ( name ) => wpCli( `option get perfschema_${ name } --format=json` ).trim() )
		.join( '\n' );
}

async function expectRefused( request: APIRequestContext, nonce: string | null, statuses: number[] ): Promise< void > {
	const before = jobRecord();
	for ( const route of ROUTES ) {
		const response = await call( request, route, nonce );
		expect( statuses, `${ route.method } ${ route.path } answered ${ response.status() }` ).toContain( response.status() );
		expect( await response.text(), 'no data in a refused answer' ).not.toContain( '"running"' );
	}
	expect( jobRecord(), 'nothing started, cancelled, switched or saved' ).toBe( before );
}

test.describe( 'Org pain suite: our entry points refuse callers without the right', () => {
	test.beforeAll( async ( { requestUtils } ) => {
		await setPluginStatus( requestUtils, 'active' );
		securityProbe( 'on' );
	} );

	test.afterAll( () => securityProbe( 'off' ) );

	test.describe( 'as the administrator', () => {
		test( 'the entry points are the ones this spec checks', async ( { page } ) => {
			const found = await probe( page.request );
			expect( found.rest, 'REST routes of ours (add them to this spec)' ).toEqual( REST );
			expect( found.ajax, 'admin-ajax actions of ours (add them to this spec)' ).toEqual( AJAX );
			expect( found.admin_post, 'admin-post actions of ours (add them to this spec)' ).toEqual( ADMIN_POST );
		} );

		test( 'without a nonce, or with a wrong one: 401 or 403, nothing changes', async ( { page } ) => {
			await expectRefused( page.request, null, [ 401, 403 ] );
			await expectRefused( page.request, 'a1b2c3d4e5', [ 401, 403 ] );
		} );

		test( 'with the nonce the same routes answer: the refusals above are the nonce\'s', async ( { page } ) => {
			const { nonce } = await probe( page.request, 'wp_rest' );
			const response = await call( page.request, ROUTES.find( ( route ) => '/status' === route.path )!, nonce );
			expect( response.status() ).toBe( 200 );
		} );
	} );

	test.describe( 'as a subscriber', () => {
		test.use( { storageState: { cookies: [], origins: [] } } );
		const login = 'perfschema_e2e_subscriber';
		const password = `E2e${ randomBytes( 16 ).toString( 'hex' ) }`;

		test.beforeAll( () => {
			wpCli( `user delete ${ login } --yes` );
			wpCli( `user create ${ login } ${ login }@example.test --role=subscriber --user_pass=${ password }` );
		} );

		test.afterAll( () => {
			wpCli( `user delete ${ login } --yes` );
		} );

		test( 'even with the subscriber\'s own valid nonce: 403, nothing changes', async ( { page } ) => {
			await submitLoginForm( page, login, password );
			const { nonce } = await probe( page.request, 'wp_rest' );
			expect( nonce ).not.toBe( '' );
			await expectRefused( page.request, nonce, [ 403 ] );
		} );
	} );

	test.describe( 'anonymous', () => {
		test.use( { storageState: { cookies: [], origins: [] } } );

		test( 'refused with 401 or 403, nothing changes', async ( { page } ) => {
			await expectRefused( page.request, null, [ 401, 403 ] );
		} );
	} );
} );
