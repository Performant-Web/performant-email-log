import { readFileSync } from 'node:fs';
import { test, expect } from '@wordpress/e2e-test-utils-playwright';
import { testsCli, wpCli } from './utils/debug-log';
import { setPluginStatus } from './utils/main-flow';

// SPEC §12 F11: "Export to CSV" on the Log tab downloads the listed emails; only administrators may.
const SCREEN = '/wp-admin/tools.php?page=performant-email-log';
const FIXTURE = 'wp-content/plugins/performant-email-log/tests/fixtures/emails.php';

test.describe( 'CSV export', () => {
	test.beforeAll( async ( { requestUtils } ) => {
		await setPluginStatus( requestUtils, 'active' );
		testsCli( `wp eval 'global $wpdb; $wpdb->query( "TRUNCATE TABLE {$wpdb->prefix}perfmail_log" );' && wp eval-file ${ FIXTURE }` );
	} );

	test.afterAll( () => {
		wpCli( 'user delete perfmail-exp-sub --yes' );
		testsCli( `wp eval 'global $wpdb; $wpdb->query( "TRUNCATE TABLE {$wpdb->prefix}perfmail_log" );'` );
	} );

	async function download( page: import( '@playwright/test' ).Page ) {
		const [ file ] = await Promise.all( [
			page.waitForEvent( 'download' ),
			page.getByRole( 'link', { name: 'Export to CSV' } ).click(),
		] );
		const lines = readFileSync( ( await file.path() ) as string, 'utf8' ).split( /\r?\n/ ).filter( Boolean );
		return { name: file.suggestedFilename(), lines };
	}

	test( 'downloads the list, honours the filter, refuses a subscriber, goes nowhere else', async ( { page, browser } ) => {
		const hosts: string[] = [];
		page.on( 'request', ( request ) => {
			const url = new URL( request.url() );
			if ( url.pathname.endsWith( 'admin-post.php' ) ) {
				hosts.push( url.host );
			}
		} );

		await page.goto( SCREEN );
		const href = ( await page.getByRole( 'link', { name: 'Export to CSV' } ).getAttribute( 'href' ) ) as string;
		const all = await download( page );
		expect( all.name ).toMatch( /^email-log-\d{4}-\d{2}-\d{2}/ );
		expect( all.lines ).toHaveLength( 41 );

		await page.goto( `${ SCREEN }&status=failed` );
		expect( ( await download( page ) ).lines ).toHaveLength( 8 );
		// The export's own requests go to the site and nowhere else.
		expect( hosts ).toHaveLength( 2 );
		expect( new Set( hosts ).size ).toBe( 1 );

		wpCli( 'user create perfmail-exp-sub perfmail-exp-sub@lab.test --role=subscriber --user_pass=perfmail-exp-sub-pass' );
		const context = await browser.newContext( { storageState: { cookies: [], origins: [] } } );
		const sub = await context.newPage();
		await sub.goto( '/wp-login.php' );
		await sub.fill( '#user_login', 'perfmail-exp-sub' );
		await sub.fill( '#user_pass', 'perfmail-exp-sub-pass' );
		await sub.click( '#wp-submit' );
		const response = await sub.request.get( new URL( href, page.url() ).toString(), { failOnStatusCode: false } );
		expect( response.status() ).toBe( 403 );
		await context.close();
	} );
} );
