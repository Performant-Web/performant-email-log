<?php
/**
 * Uninstall: removes the log table and options unless the owner chose to keep them (SPEC §14).
 * Later components add their own cleanup (event log, jobs).
 *
 * @package Performant\EmailLog
 */

// This file must parse on old PHP, as the bootstrap does: no PHP 8 syntax here.

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

require_once __DIR__ . '/src/Requirements.php';

// Requirements not met: the plugin never booted, so it created nothing.
if ( ! Performant\EmailLog\Requirements::are_met( PHP_VERSION, get_bloginfo( 'version' ) ) ) {
	return;
}

require_once __DIR__ . '/src/Autoloader.php';
Performant\EmailLog\Autoloader::register( __DIR__ . '/src' );

Performant\EmailLog\Lifecycle::uninstall();
