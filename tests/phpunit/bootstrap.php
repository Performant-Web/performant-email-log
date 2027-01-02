<?php
/**
 * PHPUnit bootstrap: loads the WordPress test suite (wp-env tests-cli sets WP_TESTS_DIR) and the plugin.
 *
 * @package Performant\EmailLog
 */

$perfmail_tests_dir = getenv( 'WP_TESTS_DIR' );
if ( ! $perfmail_tests_dir ) {
	$perfmail_tests_dir = '/wordpress-phpunit';
}

if ( ! file_exists( $perfmail_tests_dir . '/includes/functions.php' ) ) {
	fwrite( STDERR, "WordPress test suite not found in {$perfmail_tests_dir}. Run the tests inside wp-env (see CLAUDE.md).\n" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite, WordPress.Security.EscapeOutput.OutputNotEscaped
	exit( 1 );
}

// The WordPress test suite reads this exact name.
define( 'WP_TESTS_PHPUNIT_POLYFILLS_PATH', dirname( __DIR__, 2 ) . '/vendor/yoast/phpunit-polyfills' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedConstantFound

require_once $perfmail_tests_dir . '/includes/functions.php';
require_once __DIR__ . '/accessible.php';

// WooCommerce, when the site has it (bin/dev up with WOOCOMMERCE=on); its tests skip without it.
$perfmail_woocommerce = dirname( __DIR__, 3 ) . '/woocommerce/woocommerce.php';

tests_add_filter(
	'muplugins_loaded',
	static function () use ( $perfmail_woocommerce ) {
		if ( file_exists( $perfmail_woocommerce ) ) {
			require $perfmail_woocommerce;
		}
		require dirname( __DIR__, 2 ) . '/performant-email-log.php';
	}
);

// WooCommerce's tables in the test database, as its own test suite creates them.
tests_add_filter(
	'setup_theme',
	static function () {
		if ( class_exists( 'WC_Install' ) ) {
			WC_Install::install();
			// Headers are already sent in a test run: no session cookie at logout.
			add_filter( 'woocommerce_set_cookie_enabled', '__return_false' );
		}
	}
);

require $perfmail_tests_dir . '/includes/bootstrap.php';

// get_plugin_data() for the header tests.
require_once ABSPATH . 'wp-admin/includes/plugin.php';

// The mail lab (SPEC §12): installed per test by LabTestCase, its plugins switched on per test.
define( 'PERFMAIL_LAB_UNIT', true ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedConstantFound -- The lab's own name.
$perfmail_lab_dir = dirname( __DIR__ ) . '/lab';
require_once $perfmail_lab_dir . '/mail-lab.php';
foreach ( array( 'lab-sender', 'lab-takeover', 'lab-nested', 'lab-double', 'lab-nocreate' ) as $perfmail_lab_plugin ) {
	require_once "{$perfmail_lab_dir}/plugins/{$perfmail_lab_plugin}/{$perfmail_lab_plugin}.php";
}
require_once __DIR__ . '/LabTestCase.php';
require_once __DIR__ . '/CleanupTestCase.php';
