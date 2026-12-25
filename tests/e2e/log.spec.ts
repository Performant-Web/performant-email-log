import { test, expect } from '@wordpress/e2e-test-utils-playwright';
import { testsCli, wpCli } from './utils/debug-log';
import { setPluginStatus } from './utils/main-flow';
import { submitLoginForm } from './utils/login';

// SPEC §8 F4: Tools → Email Log lists the 40-row fixture (tests/fixtures/emails.php) on one page, the
// filters and search narrow it, and only administrators get in (Must never 8).
const SCREEN = '/wp-admin/tools.php?page=performant-email-log';
const FIXTURE = 'wp-content/plugins/performant-email-log/tests/fixtures/emails.php';

test.describe( 'Log tab', () => {
	test.beforeAll( async ( { requestUtils } ) => {
		await setPluginStatus( requestUtils, 'active' );
		testsCli( `wp eval 'global $wpdb; $wpdb->query( "TRUNCATE TABLE {$wpdb->prefix}perfmail_log" );' && wp eval-file ${ FIXTURE }` );
	} );

	test.afterAll( () => {
		wpCli( 'user delete perfmail-sub --yes' );
		testsCli( `wp eval 'global $wpdb; $wpdb->query( "TRUNCATE TABLE {$wpdb->prefix}perfmail_log" );'` );
	} );

	test( 'lists 40 rows, filters by result and searches', async ( { page } ) => {
		await page.goto( SCREEN );
		await expect( page.locator( '#the-list tr' ) ).toHaveCount( 40 );

		await page.goto( `${ SCREEN }&status=failed` );
		await expect( page.locator( '#the-list tr' ) ).toHaveCount( 7 );

		await page.goto( `${ SCREEN }&s=ann%40` );
		await expect( page.locator( '#the-list tr' ) ).toHaveCount( 8 );
		await expect( page.getByRole( 'link', { name: 'Clear filters' } ) ).toBeVisible();
	} );

	test( 'bulk Delete removes exactly the ticked rows after the confirmation', async ( { page } ) => {
		await page.goto( SCREEN );
		const boxes = page.locator( '#the-list input[name="ids[]"]' );
		for ( const i of [ 0, 1, 2 ] ) {
			await boxes.nth( i ).check();
		}
		await page.locator( '#bulk-action-selector-top' ).selectOption( 'delete' );
		page.once( 'dialog', ( dialog ) => dialog.accept() );
		await Promise.all( [ page.waitForNavigation(), page.locator( '#doaction' ).click() ] );
		await expect( page.locator( '#the-list tr' ) ).toHaveCount( 37 );
	} );

	test( 'answers a subscriber with 403 and a visitor with the login page', async ( { browser } ) => {
		wpCli( 'user create perfmail-sub perfmail-sub@lab.test --role=subscriber --user_pass=perfmail-sub-pass' );
		const context = await browser.newContext( { storageState: { cookies: [], origins: [] } } );
		const page = await context.newPage();

		await page.goto( SCREEN );
		expect( page.url() ).toContain( 'wp-login.php' );

		await submitLoginForm( page, 'perfmail-sub', 'perfmail-sub-pass' );
		const response = await page.goto( SCREEN );
		expect( response?.status() ).toBe( 403 );
		await context.close();
	} );
} );

// SPEC §8 F4 at phone width: core hides only the cells after the primary one, so Time and To come before it and
// stay shown. Screen::enqueue() hides them in a collapsed row (design-guidance: screens readable at 390 px).
test.describe( 'Log tab at 390 px', () => {
	test.use( { viewport: { width: 390, height: 844 } } );

	test.beforeAll( async ( { requestUtils } ) => {
		await setPluginStatus( requestUtils, 'active' );
		testsCli( `wp eval 'global $wpdb; $wpdb->query( "TRUNCATE TABLE {$wpdb->prefix}perfmail_log" );' && wp eval-file ${ FIXTURE }` );
	} );

	test.afterAll( () => {
		testsCli( `wp eval 'global $wpdb; $wpdb->query( "TRUNCATE TABLE {$wpdb->prefix}perfmail_log" );'` );
	} );

	test( 'a collapsed row shows its checkbox and Subject; opening it shows Time and To; hovering shows the actions', async ( { page } ) => {
		await page.goto( SCREEN );
		const row = page.locator( '#the-list tr' ).first();

		await expect( row.locator( 'td.column-time' ) ).toBeHidden();
		await expect( row.locator( 'td.column-to' ) ).toBeHidden();
		await expect( row.locator( '.column-subject' ) ).toBeVisible();

		await row.locator( '.toggle-row' ).last().click();
		await expect( row.locator( 'td.column-time' ) ).toBeVisible();
		await expect( row.locator( 'td.column-to' ) ).toBeVisible();

		await row.hover();
		await expect( row.getByRole( 'link', { name: 'View', exact: true } ) ).toBeVisible();
	} );
} );
