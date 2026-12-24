<?php
/**
 * Conflict suite (SPEC §11, §15.1): records, one line each, which of the five hooks we use ran, in order,
 * into wp-content/perfmail-hooks.log. Copied into mu-plugins by tests/e2e/utils/conflict.ts.
 * Dev only: tests/ never ships (.distignore).
 *
 * @package Performant\EmailLog
 */

foreach ( array( 'wp_mail', 'pre_wp_mail', 'phpmailer_init', 'wp_mail_succeeded', 'wp_mail_failed' ) as $perfmail_probe_hook ) {
	add_filter(
		$perfmail_probe_hook,
		static function ( $value = null ) use ( $perfmail_probe_hook ) {
			file_put_contents( WP_CONTENT_DIR . '/perfmail-hooks.log', $perfmail_probe_hook . "\n", FILE_APPEND | LOCK_EX ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- Test log.
			return $value;
		},
		-1000
	);
}
