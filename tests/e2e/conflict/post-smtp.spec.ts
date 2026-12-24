import { mailPluginSuite } from '../utils/conflict';

// Recorded 2026-12-24 in the dev image, which has no sendmail: the plugin defines wp_mail() itself and
// sends without WordPress's mailer object, so phpmailer_init never runs and the row has no mailer. It fires
// wp_mail_failed (and wp_mail_succeeded on success) itself. A row with no mailer and no Content-Type header
// line can't be sent again (F6 line 6), so the readme's FAQ names Post SMTP (SPEC §15.1).
mailPluginSuite( 'post-smtp', {
	hooks: [ 'pre_wp_mail', 'wp_mail', 'wp_mail_failed' ],
	status: 'failed',
	mailer: null,
	cause: 'other',
	labRecords: 0,
} );
