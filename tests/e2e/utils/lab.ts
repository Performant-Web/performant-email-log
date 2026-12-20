import { testsCli } from './debug-log';

// The mail lab (SPEC §12, tests/lab/): a mailer that sends nothing, and the lab plugins.
const LAB = 'wp-content/plugins/performant-email-log/tests/lab';

export type LabPluginName = 'lab-sender' | 'lab-takeover' | 'lab-mailer' | 'lab-nested' | 'lab-double' | 'lab-nocreate';

/** `on` copies the lab mailer into the tests site's mu-plugins with an empty record, `off` removes both. */
export function mailLab( action: 'on' | 'off' ): void {
	testsCli(
		action === 'on'
			? `mkdir -p wp-content/mu-plugins && cp ${ LAB }/mail-lab.php wp-content/mu-plugins/perfmail-lab.php && rm -f wp-content/perfmail-lab.jsonl`
			: 'rm -f wp-content/mu-plugins/perfmail-lab.php wp-content/perfmail-lab.jsonl'
	);
}

/** `on` copies a lab plugin into wp-content/plugins and activates it, `off` deactivates and removes it. */
export function labPlugin( name: LabPluginName, action: 'on' | 'off' ): void {
	testsCli(
		action === 'on'
			? `rm -rf wp-content/plugins/${ name } && cp -r ${ LAB }/plugins/${ name } wp-content/plugins/${ name } && wp plugin activate ${ name }`
			: `wp plugin deactivate ${ name }; rm -rf wp-content/plugins/${ name }`
	);
}

export type LabRecord = {
	args: Record< string, unknown >;
	to: string[][];
	cc: string[][];
	bcc: string[][];
	content_type: string;
	from: string;
};

/** The emails the lab has recorded so far, then emptied. */
export function labSent(): LabRecord[] {
	const lines = testsCli( 'cat wp-content/perfmail-lab.jsonl 2>/dev/null || true; rm -f wp-content/perfmail-lab.jsonl' );
	return lines.split( '\n' ).filter( ( line ) => line.trim() ).map( ( line ) => JSON.parse( line ) as LabRecord );
}
