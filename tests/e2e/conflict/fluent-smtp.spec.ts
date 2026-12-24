import { mailPluginSuite } from '../utils/conflict';

// Recorded 2026-12-24: with no connection set up the plugin leaves wp_mail() to WordPress, so the email
// reaches the lab and every hook runs as without it (SPEC §15.1, readme FAQ).
mailPluginSuite( 'fluent-smtp', {
	hooks: [ 'wp_mail', 'pre_wp_mail', 'phpmailer_init', 'wp_mail_succeeded' ],
	status: 'sent',
	mailer: 'mail',
	cause: null,
	labRecords: 1,
} );
