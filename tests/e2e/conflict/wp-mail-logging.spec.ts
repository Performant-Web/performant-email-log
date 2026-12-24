import { test, expect } from '@wordpress/e2e-test-utils-playwright';
import { testsCli } from '../utils/debug-log';
import { labSent } from '../utils/lab';
import { WP, emptyLog, rows, sameWithAndWithoutUs, withPlugin } from '../utils/conflict';

// SPEC §11: with WP Mail Logging, both plugins log the email and neither changes it.
test.describe( 'Conflict: wp-mail-logging', () => {
	withPlugin( 'wp-mail-logging' );

	test( 'both plugins log one email', () => {
		emptyLog();
		labSent();
		testsCli( `${ WP } eval 'wp_mail( "ok@lab.test", "Logged twice", "Body" );'` );

		const ours = rows().filter( ( row ) => 'Logged twice' === row.subject );
		expect( ours ).toHaveLength( 1 );
		expect( ours[ 0 ].status ).toBe( 'sent' );
		const theirs = testsCli(
			`${ WP } eval 'global $wpdb; echo (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->prefix}wpml_mails WHERE subject = \\"Logged twice\\"" );'`
		).trim();
		expect( theirs ).toBe( '1' );
		expect( labSent() ).toHaveLength( 1 );
	} );

	test( 'the email is the same with our plugin inactive', () => {
		sameWithAndWithoutUs();
	} );
} );
