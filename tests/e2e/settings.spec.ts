import { test, expect } from '@wordpress/e2e-test-utils-playwright';
import { testsCli, wpCli } from './utils/debug-log';
import { setPluginStatus } from './utils/main-flow';

// SPEC §8 F8, F10: the Settings tab sets how long the log keeps emails, saved through POST /settings.
const SETTINGS = '/wp-admin/tools.php?page=performant-email-log&tab=settings';
const LOG = '/wp-admin/tools.php?page=performant-email-log&tab=log';
const FIXTURE = 'wp-content/plugins/performant-email-log/tests/fixtures/emails.php';
const TRUNCATE = `wp eval 'global $wpdb; $wpdb->query( "TRUNCATE TABLE {$wpdb->prefix}perfmail_log" );'`;

test.describe( 'Settings tab', () => {
	test.beforeAll( async ( { requestUtils } ) => {
		await setPluginStatus( requestUtils, 'active' );
		wpCli( 'option delete perfmail_settings' );
	} );

	test.afterAll( () => {
		wpCli( 'option delete perfmail_settings' );
	} );

	test( 'saves how long the log keeps emails', async ( { page } ) => {
		await page.goto( SETTINGS );
		const select = page.getByLabel( 'Keep logged emails for' );
		await expect( select ).toHaveValue( '30' );

		await select.selectOption( '90' );
		await page.getByRole( 'button', { name: 'Save Changes' } ).click();
		await expect( page.getByText( 'Settings saved.' ) ).toBeVisible();

		await page.reload();
		await expect( page.getByLabel( 'Keep logged emails for' ) ).toHaveValue( '90' );
	} );

	// SPEC §8 F8: Empty the log, with the confirmation naming the rows, and the job run by cron.
	test( 'empties the log after the confirmation', async ( { page } ) => {
		testsCli( `${ TRUNCATE } && wp eval-file ${ FIXTURE }` );
		await page.goto( SETTINGS );
		await expect( page.getByRole( 'button', { name: 'Delete stored messages' } ) ).toBeDisabled();
		await expect( page.getByText( 'No message content is stored.' ) ).toBeVisible();

		let asked = '';
		page.once( 'dialog', async ( dialog ) => {
			asked = dialog.message();
			await dialog.accept();
		} );
		await page.getByRole( 'button', { name: 'Empty the log' } ).click();
		await expect( page.getByText( /0 of 40 rows done/ ) ).toBeVisible();
		expect( asked ).toBe( "Delete all 40 logged emails? This can't be undone." );

		// The job runs on Action Scheduler when it is active, otherwise on WP-Cron: run its event on both.
		// By name, since a WP-Cron spawn left running by the browser's requests makes --due-now skip.
		await expect( async () => {
			wpCli( 'action-scheduler run --hooks=perfmail_job_purge_all' );
			wpCli( 'cron event run perfmail_job_purge_all' );
			await expect( page.getByText( 'Done.' ) ).toBeVisible( { timeout: 4_000 } );
		} ).toPass( { timeout: 40_000 } );

		await page.goto( LOG );
		await expect( page.getByText( 'No email logged yet.' ).first() ).toBeVisible();
		testsCli( TRUNCATE );
	} );
} );
