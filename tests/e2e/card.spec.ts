import { test, expect } from '@wordpress/e2e-test-utils-playwright';
import { wpCli } from './utils/debug-log';
import { setPluginStatus } from './utils/main-flow';

// SPEC §8 F7: the first-visit card on the Log tab, answered once with Save or No thanks.
const LOG = '/wp-admin/tools.php?page=performant-email-log&tab=log';
const SETTINGS = '/wp-admin/tools.php?page=performant-email-log&tab=settings';

test.describe( 'First-visit card', () => {
	test.beforeAll( async ( { requestUtils } ) => {
		await setPluginStatus( requestUtils, 'active' );
	} );

	test.beforeEach( () => {
		wpCli( 'option delete perfmail_settings' );
	} );

	test.afterAll( () => {
		wpCli( 'option delete perfmail_settings' );
	} );

	test( 'No thanks leaves both switches off and the card gone', async ( { page } ) => {
		await page.goto( LOG );
		const card = page.locator( '#perfmail-card' );
		await expect( card ).toBeVisible();
		await expect( card.getByLabel( 'Keep message content, so you can read an email and send it again' ) ).not.toBeChecked();
		await expect( card.getByLabel( 'Email me when an email fails' ) ).not.toBeChecked();

		await card.getByRole( 'button', { name: 'No thanks' } ).click();
		await expect( card ).toBeHidden();
		await page.goto( LOG );
		await expect( page.locator( '#perfmail-card' ) ).toHaveCount( 0 );

		await page.goto( SETTINGS );
		await expect( page.getByLabel( 'Keep message content' ) ).not.toBeChecked();
		await expect( page.getByLabel( 'Email me when an email fails' ) ).not.toBeChecked();
	} );

	test( 'Save switches the alert on', async ( { page } ) => {
		await page.goto( LOG );
		const card = page.locator( '#perfmail-card' );
		await card.getByLabel( 'Email me when an email fails' ).check();
		await card.getByLabel( 'Send the alert to' ).fill( 'owner@lab.test' );
		await card.getByRole( 'button', { name: 'Save', exact: true } ).click();
		await expect( card ).toBeHidden();

		await page.goto( SETTINGS );
		await expect( page.getByLabel( 'Email me when an email fails' ) ).toBeChecked();
		await expect( page.getByLabel( 'Send the alert to' ) ).toHaveValue( 'owner@lab.test' );
		await expect( page.getByLabel( 'Keep message content' ) ).not.toBeChecked();
	} );
} );
