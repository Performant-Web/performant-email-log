import { test, expect } from '@wordpress/e2e-test-utils-playwright';
import { labPlugin, mailLab } from './utils/lab';
import { testsCli, wpCli } from './utils/debug-log';
import { setPluginStatus } from './utils/main-flow';

// SPEC §12, P1: on a fresh activation, one email sent through lab-sender is on the list with no setup step.
test.describe( 'Fresh install', () => {
	test.afterAll( async ( { requestUtils } ) => {
		labPlugin( 'lab-sender', 'off' );
		mailLab( 'off' );
		await setPluginStatus( requestUtils, 'active' );
	} );

	test( 'the first email appears on the list', async ( { page, requestUtils } ) => {
		await setPluginStatus( requestUtils, 'inactive' );
		expect( wpCli( 'plugin uninstall performant-email-log --skip-delete' ) ).toContain( 'Success' );
		await setPluginStatus( requestUtils, 'active' );
		mailLab( 'on' );
		labPlugin( 'lab-sender', 'on' );
		testsCli( 'true' );

		const sent = await page.request.get( '/wp-admin/admin-post.php?action=perfmail_lab_send&subject=Fresh%20install%20email' );
		expect( await sent.text() ).toContain( 'sent' );

		await page.goto( '/wp-admin/tools.php?page=performant-email-log' );
		await expect( page.locator( '#the-list tr' ) ).toHaveCount( 1 );
		await expect( page.locator( '#the-list' ) ).toContainText( 'Fresh install email' );
		await expect( page.locator( '#the-list' ) ).toContainText( 'Sent' );
	} );
} );
