import fs from 'node:fs';
import path from 'node:path';
import { test, expect } from '@wordpress/e2e-test-utils-playwright';
import { testsCli } from './debug-log';
import { labSent, mailLab, type LabRecord } from './lab';

// The conflict suite (SPEC §11, §15.1): one spec per plugin in tests/e2e/conflict/. Each installs its
// plugin from wordpress.org, so it runs only in the nightly matrix (PERFMAIL_CONFLICT=all, or a list of
// slugs), or when the plugin's zip has been downloaded to artifacts/conflict-zips/<slug>.zip (the site has
// no way out to wordpress.org in the dev stack).
const FIXTURES = 'wp-content/plugins/performant-email-log/tests/e2e/fixtures';

// WooCommerce alone takes most of WP-CLI's 128M; every conflict command gets more room.
export const WP = 'php -d memory_limit=512M "$(command -v wp)"';

export type Hook = 'wp_mail' | 'pre_wp_mail' | 'phpmailer_init' | 'wp_mail_succeeded' | 'wp_mail_failed';

export type Row = { status: string; mailer: string | null; cause: string | null; source: string; subject: string; attachments: string | null };

/** Where to install the plugin from, or null when this run is not one of the conflict runs. */
function installSource( slug: string ): string | null {
	if ( fs.existsSync( path.join( process.cwd(), 'artifacts/conflict-zips', `${ slug }.zip` ) ) ) {
		return `wp-content/plugins/performant-email-log/artifacts/conflict-zips/${ slug }.zip`;
	}
	const wanted = ( process.env.PERFMAIL_CONFLICT ?? '' ).split( ',' ).map( ( s ) => s.trim() );
	return wanted.includes( 'all' ) || wanted.includes( slug ) ? slug : null;
}

/** Skip the file outside the conflict runs; otherwise install, activate and, after, remove the plugin. */
export function withPlugin( slug: string ): void {
	const source = installSource( slug );
	test.skip( null === source, `Conflict spec: runs in the nightly matrix (PERFMAIL_CONFLICT=${ slug }) only.` );

	test.beforeAll( () => {
		testsCli( `${ WP } plugin activate performant-email-log && ${ WP } plugin install ${ source } --activate --force` );
		mailLab( 'on' );
		testsCli( `mkdir -p wp-content/mu-plugins && cp ${ FIXTURES }/hook-probe.php wp-content/mu-plugins/perfmail-hook-probe.php` );
		emptyLog();
	} );

	test.afterAll( () => {
		testsCli( `${ WP } plugin deactivate ${ slug }; ${ WP } plugin delete ${ slug }; rm -f wp-content/mu-plugins/perfmail-hook-probe.php wp-content/perfmail-hooks.log` );
		mailLab( 'off' );
		emptyLog();
	} );
}

export function emptyLog(): void {
	testsCli( `${ WP } eval 'global $wpdb; $wpdb->query( "TRUNCATE TABLE {$wpdb->prefix}perfmail_log" );'` );
}

/** Our log's rows, oldest first. */
export function rows(): Row[] {
	return JSON.parse(
		testsCli(
			`${ WP } eval 'global $wpdb; echo wp_json_encode( $wpdb->get_results( "SELECT status, mailer, cause, source, subject, attachments FROM {$wpdb->prefix}perfmail_log ORDER BY id", ARRAY_A ) );'`
		)
	) as Row[];
}

/** The hooks that ran since the last call, in order, then forgotten. */
export function hooksRan(): Hook[] {
	const text = testsCli( 'cat wp-content/perfmail-hooks.log 2>/dev/null || true; rm -f wp-content/perfmail-hooks.log' );
	return text.split( '\n' ).filter( ( line ) => line.trim() ) as Hook[];
}

/** Call wp_mail() once from WP-CLI and return what it returned and what the lab recorded. */
function sendThroughCli(): { result: string; lab: LabRecord[] } {
	labSent();
	const result = testsCli( `${ WP } eval 'var_export( wp_mail( "ok@lab.test", "Conflict check", "Conflict body", array( "X-Lab: 1" ) ) );'` ).trim();
	return { result, lab: labSent() };
}

/**
 * With our plugin active and then inactive, the same wp_mail() call returns the same and hands the
 * mailer the same email (SPEC §6.1): the lab's records match.
 */
export function sameWithAndWithoutUs(): void {
	const withUs = sendThroughCli();
	testsCli( `${ WP } plugin deactivate performant-email-log` );
	let without;
	try {
		without = sendThroughCli();
	} finally {
		testsCli( `${ WP } plugin activate performant-email-log` );
	}
	expect( withUs ).toEqual( without );
}

export type MailPluginOutcome = { hooks: Hook[]; status: string; mailer: string | null; cause: string | null; labRecords: number };

/**
 * A mail plugin in its default configuration (SPEC §11): the test email (F5) gets one row, and the hooks,
 * the row and the lab match what was recorded for the readme's FAQ (SPEC §15.1).
 */
export function mailPluginSuite( slug: string, outcome: MailPluginOutcome ): void {
	test.describe( `Conflict: ${ slug }`, () => {
		withPlugin( slug );

		test( 'the test email gets one row, with the recorded hooks and result', async ( { page } ) => {
			await page.goto( '/wp-admin/tools.php?page=performant-email-log' );
			await page.getByLabel( 'Send a test email to' ).fill( 'ok@lab.test' );
			hooksRan();
			labSent();
			await page.getByRole( 'button', { name: 'Send test email' } ).click();
			await expect( page.locator( '#perfmail-test-result' ) ).not.toBeEmpty();

			const logged = rows();
			expect( logged ).toHaveLength( 1 );
			expect( { status: logged[ 0 ].status, mailer: logged[ 0 ].mailer, cause: logged[ 0 ].cause } ).toEqual( {
				status: outcome.status,
				mailer: outcome.mailer,
				cause: outcome.cause,
			} );
			expect( hooksRan() ).toEqual( outcome.hooks );
			expect( labSent() ).toHaveLength( outcome.labRecords );
		} );

		test( 'the email is the same with our plugin inactive', () => {
			sameWithAndWithoutUs();
		} );
	} );
}
