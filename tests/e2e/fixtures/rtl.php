<?php
/**
 * Test-only: makes the admin right-to-left without a language pack (tests/e2e/org/admin-visual.spec.ts).
 */

add_action(
	'init',
	static function () {
		global $wp_locale;
		$wp_locale->text_direction = 'rtl';
	},
	0
);
