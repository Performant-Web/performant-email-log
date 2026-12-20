<?php
/**
 * Test-only: the leftover scan of QUALITY §3.1 for tests/e2e/org/lifecycle.spec.ts. Run with
 * `wp eval-file <this file>`, with the plugin inactive or uninstalled: it uses no plugin code.
 *
 * Prints a JSON list of what still carries our prefix, each as `<where>:<name>`: options and network
 * options, user and post meta keys, cron hooks on any site, Action Scheduler groups, tables, and an
 * uploads folder.
 *
 * @package Performant\EmailLog
 */

// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.NamingConventions.PrefixAllGlobals -- a test-only scan.

global $wpdb;
$perfmail_like  = '%' . $wpdb->esc_like( 'perfmail' ) . '%';
$perfmail_found = array();
$perfmail_scan  = static function ( string $where, string $sql ) use ( $wpdb, &$perfmail_found ) {
	foreach ( (array) $wpdb->get_col( $sql ) as $name ) {
		$perfmail_found[] = $where . ':' . $name;
	}
};

$perfmail_sites = is_multisite() ? get_sites(
	array(
		'fields' => 'ids',
		'number' => 0,
	)
) : array( get_current_blog_id() );
foreach ( $perfmail_sites as $perfmail_site ) {
	if ( is_multisite() ) {
		switch_to_blog( (int) $perfmail_site );
	}
	$perfmail_scan( 'option', $wpdb->prepare( "SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s", $perfmail_like ) );
	$perfmail_scan( 'postmeta', $wpdb->prepare( "SELECT DISTINCT meta_key FROM {$wpdb->postmeta} WHERE meta_key LIKE %s", $perfmail_like ) );
	wp_cache_delete( 'cron', 'options' );
	foreach ( (array) _get_cron_array() as $perfmail_hooks ) {
		foreach ( array_keys( (array) $perfmail_hooks ) as $perfmail_hook ) {
			if ( false !== strpos( (string) $perfmail_hook, 'perfmail' ) ) {
				$perfmail_found[] = 'cron:' . $perfmail_hook;
			}
		}
	}
	// Tables named with this site's prefix: the database also holds other installs' (Plugin Check's `wp_pc_`).
	$perfmail_scan( 'table', $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $wpdb->prefix . 'perfmail' ) . '%' ) );
	$perfmail_groups = $wpdb->prefix . 'actionscheduler_groups';
	if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $perfmail_groups ) ) ) ) {
		$perfmail_scan( 'actionscheduler_group', $wpdb->prepare( "SELECT slug FROM {$perfmail_groups} WHERE slug LIKE %s", $perfmail_like ) );
	}
	if ( is_multisite() ) {
		restore_current_blog();
	}
}
if ( is_multisite() ) {
	$perfmail_scan( 'sitemeta', $wpdb->prepare( "SELECT DISTINCT meta_key FROM {$wpdb->sitemeta} WHERE meta_key LIKE %s", $perfmail_like ) );
}
$perfmail_scan( 'usermeta', $wpdb->prepare( "SELECT DISTINCT meta_key FROM {$wpdb->usermeta} WHERE meta_key LIKE %s", $perfmail_like ) );
foreach ( (array) glob( wp_upload_dir( null, false )['basedir'] . '/*perfmail*' ) as $perfmail_path ) {
	$perfmail_found[] = 'uploads:' . basename( (string) $perfmail_path );
}

$perfmail_found = array_values( array_unique( $perfmail_found ) );
sort( $perfmail_found );
echo wp_json_encode( $perfmail_found );
