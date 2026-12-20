import { test, expect } from '@wordpress/e2e-test-utils-playwright';
import { testsCli } from './utils/debug-log';
import { mailLab } from './utils/lab';
import { setPluginStatus } from './utils/main-flow';

// SPEC §8 F5: the form on the Log tab sends a test email and shows the result under it.
const SCREEN = '/wp-admin/tools.php?page=performant-email-log';

test.describe( 'Test email', () => {
	test.beforeAll( async ( { requestUtils } ) => {
		await setPluginStatus( requestUtils, 'active' );
		mailLab( 'on' );
		testsCli( `wp eval 'global $wpdb; $wpdb->query( "TRUNCATE TABLE {$wpdb->prefix}perfmail_log" );'` );
	} );

	test.afterAll( () => {
		mailLab( 'off' );
		testsCli( `wp eval 'global $wpdb; $wpdb->query( "TRUNCATE TABLE {$wpdb->prefix}perfmail_log" );'` );
	} );

	test( 'sends to owner@lab.test and the row is at the top of the list', async ( { page } ) => {
		await page.goto( SCREEN );
		await page.getByLabel( 'Send a test email to' ).fill( 'owner@lab.test' );
		await page.getByRole( 'button', { name: 'Send test email' } ).click();
		const result = page.locator( '#perfmail-test-result' );
		await expect( result ).toContainText( 'WordPress handed this email to' );
		await expect( result ).toContainText( 'Check that inbox, and its spam folder.' );
		await expect( result.getByRole( 'link', { name: 'View this email' } ) ).toBeVisible();

		await page.reload();
		await expect( page.locator( '#the-list tr' ).first() ).toContainText( 'Test email from' );
		await expect( page.locator( '#the-list tr' ).first() ).toContainText( 'owner@lab.test' );
	} );
} );
