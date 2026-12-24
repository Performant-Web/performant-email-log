import { test, expect } from '@wordpress/e2e-test-utils-playwright';
import { testsCli } from '../utils/debug-log';
import { WP, emptyLog, rows, withPlugin } from '../utils/conflict';

// SPEC §11: a Contact Form 7 submission's notification is logged with source plugin:contact-form-7.
test.describe( 'Conflict: contact-form-7', () => {
	withPlugin( 'contact-form-7' );

	test( 'the notification is logged with its source', async ( { page, requestUtils } ) => {
		const formId = testsCli(
			`${ WP } eval '$form = WPCF7_ContactForm::get_template( array( "title" => "Lab form" ) ); $form->save(); echo (int) $form->id();'`
		).trim();
		const created = await requestUtils.createPage( {
			title: 'Lab form page',
			content: `[contact-form-7 id="${ formId }"]`,
			status: 'publish',
		} );
		emptyLog();

		await page.goto( `/?page_id=${ created.id }` );
		await page.locator( 'input[name="your-name"]' ).fill( 'Lab' );
		await page.locator( 'input[name="your-email"]' ).fill( 'ok@lab.test' );
		await page.locator( 'input[name="your-subject"]' ).fill( 'Lab subject' );
		await page.locator( 'textarea[name="your-message"]' ).fill( 'Lab message' );
		await page.getByRole( 'button', { name: 'Submit' } ).click();
		await expect( page.locator( '.wpcf7-response-output' ) ).toContainText( 'Thank you for your message' );

		const logged = rows();
		expect( logged ).toHaveLength( 1 );
		expect( logged[ 0 ].source ).toBe( 'plugin:contact-form-7' );
		expect( logged[ 0 ].status ).toBe( 'sent' );
	} );
} );
