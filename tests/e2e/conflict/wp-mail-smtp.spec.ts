import { mailPluginSuite } from '../utils/conflict';

// Recorded 2026-12-24 in the dev image (factory#292), which has no sendmail: in its default setup the plugin
// replaces WordPress's mailer object with its own, so the lab never sees the email and PHP's mail() fails.
// All of our hooks that wp_mail() fires run, and the row says what the mailer said (SPEC §15.1, readme FAQ).
mailPluginSuite( 'wp-mail-smtp', {
	hooks: [ 'wp_mail', 'pre_wp_mail', 'phpmailer_init', 'wp_mail_failed' ],
	status: 'failed',
	mailer: 'mail',
	cause: 'mail-function',
	labRecords: 0,
} );
