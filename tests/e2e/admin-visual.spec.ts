import { test, expect } from '@wordpress/e2e-test-utils-playwright';
import { setPluginStatus } from './utils/main-flow';
import { emptyLog, fortyRows, htmlEmail, LOG, rtl, SETTINGS } from './utils/screens';

// Org pain suite, admin visual (QUALITY §3, #65): a screenshot of each of our screens, left-to-right and
// right-to-left. Baselines come from the update-baselines workflow, not from a pull request.
const SCREENS: Array< { name: string; url: string; seed: () => void } > = [
	{ name: 'log-empty', url: LOG, seed: emptyLog },
	{ name: 'log-failed', url: `${ LOG }&status=failed`, seed: fortyRows },
	{ name: 'settings', url: SETTINGS, seed: emptyLog },
	{ name: 'email-view', url: LOG, seed: htmlEmail },
];

for ( const direction of [ 'ltr', 'rtl' ] as const ) {
	test.describe( `Org pain suite: admin visual, ${ direction }`, () => {
		test.beforeAll( async ( { requestUtils } ) => {
			await setPluginStatus( requestUtils, 'active' );
			rtl( direction === 'rtl' ? 'on' : 'off' );
		} );

		test.afterAll( () => {
			rtl( 'off' );
			emptyLog();
		} );

		for ( const screen of SCREENS ) {
			test( `${ screen.name }`, async ( { page } ) => {
				screen.seed();
				await page.goto( screen.url );
				expect( await page.evaluate( () => getComputedStyle( document.documentElement ).direction ), 'the page direction' ).toBe( direction );
				if ( screen.name === 'email-view' ) {
					await page.locator( '#the-list tr' ).first().hover(); // row actions show on hover
					await page.getByRole( 'link', { name: 'View' } ).first().click();
					await expect( page.locator( 'iframe[sandbox]' ) ).toBeVisible();
				}
				await expect( page.locator( '#wpbody-content' ) ).toHaveScreenshot( `${ screen.name }-${ direction }.png`, {
					// The diagnostics block lists this site's PHP, database, WordPress and active plugins, which differ by setup.
					mask: [ page.locator( 'time, .column-time, iframe, #perfmail-diagnostics' ) ],
					animations: 'disabled',
				} );
			} );
		}
	} );
}
