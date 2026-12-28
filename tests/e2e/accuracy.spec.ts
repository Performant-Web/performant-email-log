import { readFileSync } from 'node:fs';
import type { Page } from '@playwright/test';
import { test, expect } from '@wordpress/e2e-test-utils-playwright';
import { setPluginStatus } from './utils/main-flow';
import { mailLab } from './utils/lab';
import { testsCli, wpCli } from './utils/debug-log';
import { emptyLog, LOG } from './utils/screens';

// #137, P7: each fact the Log tab states about the site, compared with a direct SQL count on the table,
// not with LogQuery (our code compared with itself proves nothing). SPEC F2, F4, F10, F11.
// The spec builds its own state through the mail lab (SPEC §12) and shares no fixture with other specs.

// The F2 labels of the two causes the lab produces, written out here rather than read from Causes.
const LABELS: Record< string, string > = {
	connect: 'Could not reach the mail server',
	auth: 'The mail server refused the sign-in',
};
const RECENT = "created >= UTC_TIMESTAMP() - INTERVAL 24 HOUR AND origin <> 'alert'";
const SEARCH = 'connect';

let table = '';

/** Rows of a query, as arrays of tab-separated cells. Throws when WP-CLI answers nothing. */
function sql( query: string ): string[][] {
	const out = wpCli( `db query "${ query.replace( /\{t\}/g, table ) }" --skip-column-names` ).trim();
	return out ? out.split( '\n' ).map( ( line ) => line.split( '\t' ) ) : [];
}

function sqlCount( where = '' ): number {
	const value = sql( `SELECT COUNT(*) FROM {t}${ where ? ` WHERE ${ where }` : '' }` )[ 0 ]?.[ 0 ];
	expect( value, `SQL answered a count for "${ where }"` ).toMatch( /^\d+$/ );
	return Number( value );
}

function recentByStatus(): { sent: number; failed: number; unknown: number } {
	const counts = { sent: 0, failed: 0, unknown: 0 };
	for ( const [ status, n ] of sql( `SELECT status, COUNT(*) FROM {t} WHERE ${ RECENT } GROUP BY status` ) ) {
		counts[ status as keyof typeof counts ] = Number( n );
	}
	return counts;
}

function send( to: string, subject: string ): void {
	testsCli( `wp eval 'wp_mail( "${ to }", "${ subject }", "Accuracy body" );'` );
}

/** The numbers in the status header's main line, without the "24" of "24 hours". */
async function headerNumbers( page: Page ): Promise< number[] > {
	await page.goto( LOG );
	const text = await page.locator( '[data-perfmail-notice] > p' ).first().innerText();
	return ( text.replace( /\b24 hours\b/g, '' ).match( /\d+/g ) ?? [] ).map( Number );
}

/** The list's "N items" count and its row count, for a query string. */
async function listed( page: Page, query = '' ): Promise< { total: number; rows: number } > {
	await page.goto( `${ LOG }${ query }` );
	const total = Number( ( await page.locator( '.displaying-num' ).first().innerText() ).replace( /\D/g, '' ) );
	return { total, rows: await page.locator( '#the-list tr' ).count() };
}

test.describe.serial( 'Screen claims against SQL', () => {
	test.beforeAll( async ( { requestUtils } ) => {
		await setPluginStatus( requestUtils, 'active' );
		table = `${ wpCli( 'db prefix' ).trim() }perfmail_log`;
		expect( table, 'the table prefix' ).toMatch( /^\w+perfmail_log$/ );
		wpCli( 'option delete perfmail_settings' ); // No alert email: its rows would be origin `alert`.
		mailLab( 'on' );
		emptyLog();
		send( 'ok@lab.test', 'Accuracy sent one' );
		send( 'ok@lab.test', 'Accuracy sent two' );
		send( 'ok@lab.test', 'Accuracy reconnect notice' );
		send( 'ok@lab.test', 'Accuracy sent yesterday' );
		sql( "UPDATE {t} SET created = UTC_TIMESTAMP() - INTERVAL 25 HOUR WHERE subject = 'Accuracy sent yesterday'" );
		send( 'die@lab.test', 'Accuracy no result' ); // Ends the request while sending: the row stays unknown.
	} );

	test.afterAll( () => {
		emptyLog();
		mailLab( 'off' );
		wpCli( 'option delete perfmail_settings' );
	} );

	test( 'status header, sent and no result only: its numbers are the 24-hour sent and unknown counts', async ( { page } ) => {
		const recent = recentByStatus();
		expect( recent, 'the state this test needs' ).toEqual( { sent: 3, failed: 0, unknown: 1 } );
		expect( await headerNumbers( page ) ).toEqual( [ recent.sent, recent.unknown ] );
	} );

	test( 'status header, with failures: its numbers are the 24-hour failed count and the 24-hour total', async ( { page } ) => {
		send( 'connect@lab.test', 'Accuracy connect failure' );
		send( 'auth@lab.test', 'Accuracy auth failure' );
		const recent = recentByStatus();
		expect( recent.failed, 'the state this test needs' ).toBe( 2 );
		expect( await headerNumbers( page ) ).toEqual( [ recent.failed, recent.sent + recent.failed + recent.unknown ] );
	} );

	test( 'log list: the total and the rows under each filter and a search', async ( { page } ) => {
		const all = sqlCount();
		expect( all, 'the state this test needs' ).toBe( 7 );
		expect( await listed( page ) ).toEqual( { total: all, rows: all } );
		for ( const status of [ 'sent', 'failed', 'unknown' ] ) {
			const count = sqlCount( `status = '${ status }'` );
			expect( await listed( page, `&status=${ status }` ), `status=${ status }` ).toEqual( { total: count, rows: count } );
		}
		const found = sqlCount( `addresses LIKE '%${ SEARCH }%' OR subject LIKE '%${ SEARCH }%'` );
		expect( found, 'the search matches an address and a subject' ).toBe( 2 );
		expect( await listed( page, `&s=${ SEARCH }` ), `s=${ SEARCH }` ).toEqual( { total: found, rows: found } );
	} );

	test( 'cause labels: each failed row shows the F2 label of its stored cause', async ( { page } ) => {
		const failed = sql( "SELECT id, cause FROM {t} WHERE status = 'failed' ORDER BY id" );
		expect( failed.map( ( [ , cause ] ) => cause ) ).toEqual( [ 'connect', 'auth' ] );
		await page.goto( LOG );
		for ( const [ id, cause ] of failed ) {
			const row = page.locator( '#the-list tr' ).filter( { has: page.locator( `input[name="ids[]"][value="${ id }"]` ) } );
			await expect( row.locator( 'td.column-result' ), `row ${ id }` ).toHaveText( `Failed: ${ LABELS[ cause ] }` );
		}
	} );

	test( 'export: the CSV with no filter has one data row per row in the table', async ( { page } ) => {
		await page.goto( LOG );
		const [ file ] = await Promise.all( [
			page.waitForEvent( 'download' ),
			page.getByRole( 'link', { name: 'Export to CSV' } ).click(),
		] );
		const lines = readFileSync( ( await file.path() ) as string, 'utf8' ).split( /\r?\n/ ).filter( Boolean );
		expect( lines.length - 1 ).toBe( sqlCount() );
	} );
} );
