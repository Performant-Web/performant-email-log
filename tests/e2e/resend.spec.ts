import { test, expect } from '@wordpress/e2e-test-utils-playwright';
import { testsCli, wpCli } from './utils/debug-log';
import { labSent, mailLab } from './utils/lab';
import { setPluginStatus } from './utils/main-flow';

// SPEC §8 F6: Send again from an email's view names every address, then shows the result with a link to the new row.
const SCREEN = '/wp-admin/tools.php?page=performant-email-log';
const TRUNCATE = `wp eval 'global $wpdb; $wpdb->query( "TRUNCATE TABLE {$wpdb->prefix}perfmail_log" );'`;

test.describe( 'Send again', () => {
	test.beforeAll( async ( { requestUtils } ) => {
		await setPluginStatus( requestUtils, 'active' );
		mailLab( 'on' );
		testsCli( TRUNCATE );
		wpCli( `option update perfmail_settings '{"store_bodies":true}' --format=json` );
		testsCli( `wp eval 'wp_mail( "ann@lab.test", "Resend me", "Hello again", array( "Cc: Cy <cy@lab.test>" ) );'` );
		labSent();
	} );

	test.afterAll( () => {
		mailLab( 'off' );
		testsCli( TRUNCATE );
		wpCli( 'option delete perfmail_settings' );
	} );

	test( 'from a stored row, confirms the addresses and shows the Sent line', async ( { page } ) => {
		await page.goto( SCREEN );
		await page.locator( '#the-list tr' ).first().getByRole( 'link', { name: 'Resend me' } ).click();

		let question = '';
		page.once( 'dialog', ( dialog ) => {
			question = dialog.message();
			dialog.accept();
		} );
		await page.getByRole( 'link', { name: 'Send again' } ).click();

		const result = page.locator( '.perfmail-resend-result' );
		await expect( result ).toContainText( 'WordPress handed this email to' );
		expect( question ).toBe( 'Send this email again? To: ann@lab.test. Cc: cy@lab.test.' );
		const link = result.getByRole( 'link', { name: 'View the new email' } );
		await expect( link ).toBeVisible();

		const sent = labSent();
		expect( sent ).toHaveLength( 1 );
		expect( sent[ 0 ].cc[ 0 ][ 0 ] ).toBe( 'cy@lab.test' );

		await link.click();
		await expect( page.locator( '.perfmail-email' ) ).toContainText( 'Sent again' );
	} );
} );
