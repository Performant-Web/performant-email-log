<?php
/**
 * Plugin Name:       Performant Email Log
 * Description:       Logs every email your site sends and shows which ones failed, and why. Message content is kept only if you switch it on.
 * Version:           0.1.0
 * Requires at least: 6.8
 * Requires PHP:      8.0
 * Author:            Performant
 * Author URI:        https://performantweb.com/
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       performant-email-log
 *
 * @package Performant\EmailLog
 */

// This file must parse on old PHP so the requirement check can run: no PHP 8 syntax here.

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'PERFMAIL_VERSION', '0.1.0' );
define( 'PERFMAIL_FILE', __FILE__ );
define( 'PERFMAIL_DIR', __DIR__ );

require_once __DIR__ . '/src/Requirements.php';

if ( ! Performant\EmailLog\Requirements::are_met( PHP_VERSION, get_bloginfo( 'version' ) ) ) {
	// The message is translated at display time (translations can't load this early), on the Plugins screen only.
	add_action( 'admin_notices', array( 'Performant\\EmailLog\\Requirements', 'render_notice' ) );
	return;
}

require_once __DIR__ . '/src/Autoloader.php';
Performant\EmailLog\Autoloader::register( __DIR__ . '/src' );
// Registered when the file loads, not on plugins_loaded: a plugin that mails earlier is logged too (SPEC §8 F1).
Performant\EmailLog\Capture::register();

add_action( 'plugins_loaded', array( Performant\EmailLog\Plugin::class, 'boot' ) );
register_activation_hook( __FILE__, array( Performant\EmailLog\Lifecycle::class, 'activate' ) );
register_deactivation_hook( __FILE__, array( Performant\EmailLog\Lifecycle::class, 'deactivate' ) );
