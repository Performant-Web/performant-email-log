import { testsCli } from './debug-log';

// The four screens of Tools → Email Log that the a11y and visual specs cover (SPEC §8 F4).
export const LOG = '/wp-admin/tools.php?page=performant-email-log&tab=log';
export const SETTINGS = '/wp-admin/tools.php?page=performant-email-log&tab=settings';
const FIXTURE = 'wp-content/plugins/performant-email-log/tests/fixtures/emails.php';
const TRUNCATE = `wp eval 'global $wpdb; $wpdb->query( "TRUNCATE TABLE {$wpdb->prefix}perfmail_log" );'`;

export function emptyLog(): void {
	testsCli( TRUNCATE );
}

export function fortyRows(): void {
	testsCli( `${ TRUNCATE } && wp eval-file ${ FIXTURE }` );
}

/** One HTML email with its body kept, so the view has a preview to show. */
export function htmlEmail(): void {
	const body = '<p>Hello <strong>Ann</strong></p>';
	testsCli(
		`${ TRUNCATE } && wp eval 'global $wpdb; $wpdb->insert( "{$wpdb->prefix}perfmail_log", array( "created" => gmdate( "Y-m-d H:i:s" ), "status" => "sent", "recipients" => "{\\"to\\":[\\"ann@lab.test\\"]}", "addresses" => " ann@lab.test ", "subject" => "Screen email", "content_type" => "text/html", "body_state" => "stored", "body" => ${ JSON.stringify( body ) } ) );'`
	);
}

export function rtl( action: 'on' | 'off' ): void {
	testsCli(
		action === 'on'
			? 'mkdir -p wp-content/mu-plugins && cp wp-content/plugins/performant-email-log/tests/e2e/fixtures/rtl.php wp-content/mu-plugins/perfmail-rtl.php'
			: 'rm -f wp-content/mu-plugins/perfmail-rtl.php'
	);
}
