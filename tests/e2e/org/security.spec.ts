import { test, expect } from '@wordpress/e2e-test-utils-playwright';
import { securityProbe } from '../utils/debug-log';
import { setPluginStatus } from '../utils/main-flow';

// Org pain suite, security (QUALITY §3, SPEC §13): every entry point of ours refuses anonymous users,
// subscribers and requests without a valid nonce, and nothing changes. An empty plugin has none. The
// PR that adds one (a REST route, an admin-ajax or admin-post action) lists it here and adds its
// refusals: anonymous, a subscriber with their own valid nonce, and the administrator with a missing
// or wrong one. tests/e2e/fixtures/security-probe.php lists our hooks and routes, and gives a user's
// own nonce for an action (`nonce_for`).
const REST: string[] = [ '/performant-email-log/v1', '/performant-email-log/v1/emails/(?P<id>\\d+)', '/performant-email-log/v1/emails/(?P<id>\\d+)/resend', '/performant-email-log/v1/emails/delete', '/performant-email-log/v1/settings', '/performant-email-log/v1/purge', '/performant-email-log/v1/jobs/cancel', '/performant-email-log/v1/status', '/performant-email-log/v1/test' ];
// The first entry is the namespace index WordPress adds itself (public, lists routes only).
const DELETE_ROUTES = [
	[ 'DELETE', '/performant-email-log/v1/emails/999999', undefined ],
	[ 'POST', '/performant-email-log/v1/emails/999999/resend', undefined ],
	[ 'POST', '/performant-email-log/v1/emails/delete', { ids: [ 999999 ] } ],
	[ 'POST', '/performant-email-log/v1/settings', { retention_days: 7 } ],
	[ 'POST', '/performant-email-log/v1/purge', { what: 'all' } ],
	[ 'POST', '/performant-email-log/v1/jobs/cancel', undefined ],
	[ 'GET', '/performant-email-log/v1/status', undefined ],
	[ 'POST', '/performant-email-log/v1/test', { to: 'owner@lab.test' } ],
] as const;
const AJAX: string[] = [];
const ADMIN_POST: string[] = [];

type Probe = { ajax: string[]; admin_post: string[]; rest: string[]; nonce: string };

test.describe( 'Org pain suite: our entry points', () => {
	test.beforeAll( async ( { requestUtils } ) => {
		await setPluginStatus( requestUtils, 'active' );
		securityProbe( 'on' );
	} );

	test.afterAll( () => securityProbe( 'off' ) );

	test( 'are the ones this spec checks', async ( { page } ) => {
		const response = await page.request.get( '/wp-admin/admin-ajax.php?action=e2e_security_probe' );
		expect( response.status(), 'the security probe answers' ).toBe( 200 );
		const found = ( await response.json() ) as Probe;
		expect( found.rest, 'REST routes of ours (add them to this spec)' ).toEqual( REST );
		expect( found.ajax, 'admin-ajax actions of ours (add them to this spec)' ).toEqual( AJAX );
		expect( found.admin_post, 'admin-post actions of ours (add them to this spec)' ).toEqual( ADMIN_POST );
	} );

	for ( const [ method, route, data ] of DELETE_ROUTES ) {
		test( `${ method } ${ route } refuses anonymous users and a missing or wrong nonce`, async ( { page, playwright, baseURL } ) => {
			const url = `${ baseURL }/?rest_route=${ route }`;
			const anonymous = await playwright.request.newContext();
			expect( ( await anonymous.fetch( url, { method, data } ) ).status(), 'anonymous' ).toBe( 401 );
			await anonymous.dispose();

			// Logged in as the administrator, with no nonce and with a wrong one.
			// Without a nonce WordPress treats the cookie as no login at all: 401.
			expect( ( await page.request.fetch( url, { method, data } ) ).status(), 'no nonce' ).toBe( 401 );
			const wrong = await page.request.fetch( url, { method, data, headers: { 'X-WP-Nonce': 'wrong' } } );
			expect( wrong.status(), 'wrong nonce' ).toBe( 403 );
		} );
	}
} );
