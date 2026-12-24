import { test, expect } from '@wordpress/e2e-test-utils-playwright';
import { clearDebugLog, readDebugLog, siteLanguage } from '../utils/debug-log';
import { labPlugin, mailLab } from '../utils/lab';
import { OUR_SCREEN, setPluginStatus } from '../utils/main-flow';

// Org pain suite, textdomain (QUALITY §3, #66): in German, the admin, our screen, a sent email and the
// front end log no "translation loading … triggered too early" notice for our domain: we translate
// nothing before `init`. WordPress loads a domain just in time only when a translation file exists, so
// the spec brings a test-only one (tests/e2e/fixtures/performant-email-log-de_DE.l10n.php); our screen's
// heading in German shows it was used. Untranslatable strings are PHPCS's i18n sniffs' job.
const DOMAIN = 'performant-email-log';
const HEADING = 'E-Mail-Protokoll';

test.describe( 'Org pain suite: text domain', () => {
	test.beforeAll( async ( { requestUtils } ) => {
		await setPluginStatus( requestUtils, 'active' );
		siteLanguage( 'de_DE' );
		mailLab( 'on' );
		labPlugin( 'lab-sender', 'on' );
	} );

	test.afterAll( () => {
		labPlugin( 'lab-sender', 'off' );
		mailLab( 'off' );
		siteLanguage( 'en_US' );
	} );

	test( 'no early text-domain loading of ours in a non-English locale', async ( { browser, page } ) => {
		clearDebugLog();

		await page.goto( '/wp-admin/index.php' );
		if ( OUR_SCREEN === null ) {
			throw new Error( 'our screen path is not set' );
		}
		await page.goto( OUR_SCREEN );
		await expect( page.getByRole( 'heading', { level: 1, name: HEADING } ), 'our strings are translated' ).toBeVisible();

		// The Settings tab renders its own strings and enqueues settings.js: an early call there must show too.
		await page.goto( OUR_SCREEN + '&tab=settings' );
		await expect( page.getByRole( 'heading', { level: 1, name: HEADING } ), 'our strings are translated on Settings' ).toBeVisible();

		// One email through lab-sender, so Capture's hooks run under the locale.
		const sent = await page.request.get( '/wp-admin/admin-post.php?action=perfmail_lab_send&subject=Textdomain%20email' );
		expect( sent.status(), 'the lab sends the email' ).toBeLessThan( 400 );

		const visitor = await browser.newContext( { storageState: { cookies: [], origins: [] } } );
		await ( await visitor.newPage() ).goto( '/' );
		await visitor.close();

		const early = readDebugLog()
			.split( '\n' )
			.filter( ( line ) => line.includes( '_load_textdomain_just_in_time' ) && line.includes( `<code>${ DOMAIN }</code>` ) );
		expect( early, 'translations of ours loaded before init' ).toEqual( [] );
	} );
} );
