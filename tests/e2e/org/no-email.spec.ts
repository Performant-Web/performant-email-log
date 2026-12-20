import { test, expect } from '@wordpress/e2e-test-utils-playwright';
import { runDueCron, testsCli } from '../utils/debug-log';
import { labSent, mailLab } from '../utils/lab';
import { mainFlow, setPluginStatus } from '../utils/main-flow';

// Org pain suite, no-email (QUALITY §3, SPEC §6 Must never 1 and 5): with default settings, activating the
// plugin, the main flow and the due cron events make no wp_mail() call from our files. The test-only mail
// lab (tests/lab/mail-lab.php) records every email handed to wp_mail(); our own log's `source` column names
// the plugin that made each call. The emails SPEC names (test email, Send again, alert) need the owner to start
// them or switch them on, and are covered by tests/phpunit/NoOutboundTest.php.
const OURS = 'plugin:performant-email-log';

/** How many logged emails have our plugin as their source. */
function ownEmails(): number {
	return Number(
		testsCli( `wp eval 'global $wpdb; echo (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->prefix}perfmail_log WHERE source = %s", "${ OURS }" ) );'` ).trim()
	);
}

test.describe( 'Org pain suite: no unnamed emails', () => {
	test.describe.configure( { timeout: 300_000 } );

	test.afterAll( async ( { requestUtils } ) => {
		mailLab( 'off' );
		await setPluginStatus( requestUtils, 'active' );
		await requestUtils.deleteAllPages();
	} );

	test( 'activation, the main flow and cron send no email from our files', async ( { browser, page, admin, editor, requestUtils } ) => {
		await setPluginStatus( requestUtils, 'inactive' );
		mailLab( 'on' );
		labSent();

		await setPluginStatus( requestUtils, 'active' );
		await mainFlow( { browser, page, admin, editor, requestUtils } );
		runDueCron();

		expect( ownEmails(), 'logged emails whose source is our plugin' ).toBe( 0 );
		const sent = labSent();
		expect( sent.map( ( record ) => record.args.subject ), 'emails handed to wp_mail() with default settings' ).toEqual( [] );
	} );
} );
