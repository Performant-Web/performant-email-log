import { test, expect } from '@wordpress/e2e-test-utils-playwright';
import { testsCli } from './utils/debug-log';
import { setPluginStatus } from './utils/main-flow';

// SPEC §12 Must never 7: a stored message's preview makes no request to any host and runs no script.
const SCREEN = '/wp-admin/tools.php?page=performant-email-log';

test.describe( 'Email view preview', () => {
	test.beforeAll( async ( { requestUtils } ) => {
		await setPluginStatus( requestUtils, 'active' );
		// The meta refresh is a navigation, which the CSP's default-src does not cover; the sandbox is what stops it.
		const body = '<p>Hello</p><script>window.top.perfmailMarker=1;document.title="ran"</script><img src="https://evil-img.example/p.png"><link rel="stylesheet" href="https://evil-css.example/s.css"><meta http-equiv="refresh" content="0;url=https://evil-refresh.lab.test/">';
		testsCli( `wp eval 'global $wpdb; $wpdb->query( "TRUNCATE TABLE {$wpdb->prefix}perfmail_log" ); $wpdb->insert( "{$wpdb->prefix}perfmail_log", array( "created" => gmdate( "Y-m-d H:i:s" ), "status" => "sent", "recipients" => "{\\"to\\":[\\"ann@lab.test\\"]}", "addresses" => " ann@lab.test ", "subject" => "Preview me", "content_type" => "text/html", "body_state" => "stored", "body" => ${ JSON.stringify( body ).replace( /'/g, '' ) } ) );'` );
	} );

	test.afterAll( () => {
		testsCli( `wp eval 'global $wpdb; $wpdb->query( "TRUNCATE TABLE {$wpdb->prefix}perfmail_log" );'` );
	} );

	test( 'opening a view makes no outside request and runs no script', async ( { page } ) => {
		const hosts = new Set< string >();
		page.on( 'request', ( request ) => {
			const url = new URL( request.url() );
			// The admin bar's own Gravatar is core's, not the preview's: look at the page's requests for the
			// message's hosts, and at every request made from inside the preview frame.
			const inPreview = request.frame() !== page.mainFrame();
			if ( url.protocol.startsWith( 'http' ) && ( inPreview || /evil-/.test( url.host ) ) ) {
				hosts.add( url.host );
			}
		} );
		await page.goto( SCREEN );
		const siteHost = new URL( page.url() ).host;
		await page.locator( '#the-list tr' ).first().hover();
		await page.getByRole( 'link', { name: 'View' } ).first().click();
		// Locate by the attribute's presence, then assert its value, so a loosened sandbox fails on this line.
		const preview = page.locator( 'iframe[sandbox]' );
		await expect( preview ).toBeVisible();
		await expect( preview ).toHaveAttribute( 'sandbox', '' );
		// Wait for the preview document itself, not the whole page: networkidle is timing-dependent (QUALITY §8.1).
		const frame = await ( await preview.elementHandle() )?.contentFrame();
		expect( frame ).toBeTruthy();
		await frame!.waitForLoadState( 'load' );
		expect( [ ...hosts ].filter( ( h ) => h !== siteHost ) ).toEqual( [] );
		expect( await page.evaluate( () => ( window as any ).perfmailMarker ) ).toBeUndefined();
	} );
} );
