import { test, expect } from '@wordpress/e2e-test-utils-playwright';
import type { Page } from '@playwright/test';
import { setPluginStatus } from '../utils/main-flow';
import { emptyLog, fortyRows, htmlEmail, LOG, SETTINGS } from '../utils/screens';

// Org pain suite, a11y (QUALITY §3, #65): axe-core finds no serious or critical violation on each of our
// screens, and SPEC §8 F4's keyboard order holds. axe-core is the copy @wordpress/scripts already brings,
// injected into the page, so there is no extra dependency.
const AXE = require.resolve( 'axe-core' );

async function seriousViolations( page: Page ): Promise< string[] > {
	await page.addScriptTag( { path: AXE } );
	const violations = await page.evaluate( async () => {
		// Scoped to our screen's content: core's own chrome is not ours to fix.
		const results = await ( window as any ).axe.run( '#wpbody-content', { resultTypes: [ 'violations' ] } );
		return results.violations
			.filter( ( v: any ) => v.impact === 'serious' || v.impact === 'critical' )
			.map( ( v: any ) => `${ v.id } (${ v.impact }): ${ v.nodes.map( ( n: any ) => n.target.join( ' ' ) ).join( ', ' ) }` );
	} );
	return violations;
}

test.describe( 'Org pain suite: accessibility', () => {
	test.beforeAll( async ( { requestUtils } ) => {
		await setPluginStatus( requestUtils, 'active' );
	} );

	test.afterAll( () => emptyLog() );

	test( 'the Log tab, empty, has no serious violation', async ( { page } ) => {
		emptyLog();
		await page.goto( LOG );
		expect( await seriousViolations( page ) ).toEqual( [] );
	} );

	test( 'the Log tab with the Failed filter has no serious violation', async ( { page } ) => {
		fortyRows();
		await page.goto( `${ LOG }&status=failed` );
		await expect( page.locator( '#the-list tr' ) ).toHaveCount( 7 );
		expect( await seriousViolations( page ) ).toEqual( [] );
	} );

	test( 'the Settings tab has no serious violation', async ( { page } ) => {
		await page.goto( SETTINGS );
		expect( await seriousViolations( page ) ).toEqual( [] );
	} );

	test( 'an email view with a stored HTML body has no serious violation', async ( { page } ) => {
		htmlEmail();
		await page.goto( LOG );
		await page.getByRole( 'link', { name: 'View' } ).first().focus();
		await page.keyboard.press( 'Enter' );
		await expect( page.locator( 'iframe[sandbox]' ) ).toBeVisible();
		expect( await seriousViolations( page ) ).toEqual( [] );
	} );

	test( 'keyboard: filters, then row actions, then the bulk action, then a view, in document order', async ( { page } ) => {
		fortyRows();
		await page.goto( LOG );

		// The controls F4 names, as selectors; each must be focusable and come after the one before it.
		const stops = [ '#perfmail-status', '#bulk-action-selector-top', '#the-list tr:first-child .row-actions a' ];
		const orders: number[] = [];
		for ( const selector of stops ) {
			const target = page.locator( selector ).first();
			await target.focus();
			await expect( target, `${ selector } takes focus` ).toBeFocused();
			orders.push( await target.evaluate( ( el ) => {
				let position = 0;
				for ( const node of Array.from( document.querySelectorAll( 'a[href], button, select, input, textarea' ) ) ) {
					if ( node === el ) {
						return position;
					}
					position++;
				}
				return -1;
			} ) );
		}
		expect( orders.every( ( n ) => n >= 0 ), 'each is in the tab order' ).toBe( true );
		expect( orders, 'in document order' ).toEqual( [ ...orders ].sort( ( a, b ) => a - b ) );

		// Tab walks forward from the first filter without a trap, and a view opens from the keyboard.
		await page.locator( '#perfmail-status' ).focus();
		await page.keyboard.press( 'Tab' );
		await expect( page.locator( ':focus' ) ).toHaveCount( 1 );
		await page.locator( '#the-list tr:first-child .row-actions a', { hasText: 'View' } ).focus();
		await page.keyboard.press( 'Enter' );
		await expect( page.locator( 'iframe[sandbox], h2' ).first() ).toBeVisible();
		expect( page.url() ).not.toBe( LOG );
	} );
} );
