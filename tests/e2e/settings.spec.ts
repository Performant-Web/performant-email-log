import { test, expect } from '@wordpress/e2e-test-utils-playwright';
import { wpCli } from './utils/debug-log';
import { setPluginStatus } from './utils/main-flow';

// SPEC §8 F8, F10: the Settings tab sets how long the log keeps emails, saved through POST /settings.
const SETTINGS = '/wp-admin/tools.php?page=performant-email-log&tab=settings';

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
} );
