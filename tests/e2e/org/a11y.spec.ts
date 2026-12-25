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

// A real Tab walk in the page's order (SPEC §8 F4): focus starts on `startSelector`, each press moves
// focus, and the walk stops at the element labelled `stopLabel` (or after 100 presses). Returns the labels visited.
// The View link is marked with data-perfmail-walk="view" by the caller, since an id would not be a stable label.
async function tabWalk( page: Page, startSelector: string, stopLabel: string ): Promise< string[] > {
	await page.locator( startSelector ).focus();
	const visited: string[] = [];
	for ( let press = 0; press < 100; press++ ) {
		await page.keyboard.press( 'Tab' );
		const label = await page.evaluate( () => {
			const el = document.activeElement as HTMLElement | null;
			return el ? ( el.id ? `#${ el.id }` : el.getAttribute( 'data-perfmail-walk' ) || el.tagName.toLowerCase() ) : 'none';
		} );
		visited.push( label );
		if ( label === stopLabel ) {
			break;
		}
	}
	return visited;
}

async function markViewLink( page: Page ): Promise< void > {
	await page.locator( '#the-list tr:first-child .row-actions a', { hasText: 'View' } ).first().evaluate( ( el ) => el.setAttribute( 'data-perfmail-walk', 'view' ) );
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

	test( 'keyboard: from the Result filter, Tab reaches the top bulk action, then the first row\'s View link, then Enter opens the email view', async ( { page } ) => {
		fortyRows();
		await page.goto( LOG );
		await page.locator( '#perfmail-status' ).focus();
		await expect( page.locator( '#perfmail-status' ), 'the Result filter takes focus' ).toBeFocused();
		await markViewLink( page );

		const visited = await tabWalk( page, '#perfmail-status', 'view' );

		expect( visited[ 0 ], 'the first Tab leaves the Result filter' ).not.toBe( '#perfmail-status' );
		expect( visited, 'the top bulk action is reached' ).toContain( '#bulk-action-selector-top' );
		expect( visited[ visited.length - 1 ], 'the walk reaches the View link within 100 presses, with no trap' ).toBe( 'view' );
		expect( visited.indexOf( '#bulk-action-selector-top' ), 'bulk action comes before the View link' ).toBeLessThan( visited.length - 1 );

		await page.keyboard.press( 'Enter' );
		await expect( page.locator( 'dl.perfmail-email' ), 'the email view opens' ).toBeVisible();
		expect( page.url() ).not.toBe( LOG );
	} );

	test( 'keyboard self-check: with the top bulk action out of the Tab order, the walk does not visit it', async ( { page } ) => {
		// The walk above can only fail if the bulk action is reachable by Tab; this proves the walk would notice it missing.
		fortyRows();
		await page.goto( LOG );
		await page.locator( '#bulk-action-selector-top' ).evaluate( ( el ) => el.setAttribute( 'tabindex', '-1' ) );
		await markViewLink( page );

		const visited = await tabWalk( page, '#perfmail-status', 'view' );

		expect( visited, 'the bulk action is not in the walk once removed from the Tab order' ).not.toContain( '#bulk-action-selector-top' );
	} );
} );
