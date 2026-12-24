import { test, expect } from '@wordpress/e2e-test-utils-playwright';
import { testsCli } from '../utils/debug-log';
import { labSent } from '../utils/lab';
import { WP, emptyLog, rows, withPlugin } from '../utils/conflict';

// SPEC §11: a WooCommerce order email with a PDF attached is logged with the file's name.
test.describe( 'Conflict: woocommerce', () => {
	withPlugin( 'woocommerce' );

	test( 'an order email with a PDF is logged with its base name', () => {
		// Activation from WP-CLI can stop short of WooCommerce's tables; its installer is idempotent.
		testsCli( `${ WP } eval 'WC_Install::install();'` );
		emptyLog();
		labSent();
		testsCli( `${ WP } eval-file wp-content/plugins/performant-email-log/tests/e2e/fixtures/conflict-woo-order.php` );

		const logged = rows();
		expect( logged ).toHaveLength( 1 );
		expect( logged[ 0 ].status ).toBe( 'sent' );
		expect( logged[ 0 ].source ).toBe( 'plugin:woocommerce' );
		expect( JSON.parse( logged[ 0 ].attachments ?? '[]' ) ).toEqual( [ 'perfmail-invoice-1001.pdf' ] );
		expect( labSent() ).toHaveLength( 1 );
	} );
} );
