<?php
/**
 * Plugin entry point.
 *
 * @package Performant\EmailLog
 */

namespace Performant\EmailLog;

/**
 * Wires the components together on plugins_loaded. Components are added as they're built (SPEC §9, ROADMAP).
 */
final class Plugin {

	/**
	 * Whether boot() has run.
	 *
	 * @var bool
	 */
	private static bool $booted = false;

	/**
	 * Hook everything up, once.
	 */
	public static function boot(): void {
		if ( self::$booted ) {
			return;
		}
		self::$booted = true;

		add_action( 'admin_init', array( Lifecycle::class, 'maybe_upgrade' ) );
		add_action( 'wp_initialize_site', array( Lifecycle::class, 'on_new_site' ), 200 );
		add_filter( 'wpmu_drop_tables', array( Lifecycle::class, 'drop_tables' ) );

		BodyPolicy::register();
		Jobs\CleanupJob::register();
		Jobs\PurgeJob::register();
		Jobs\AlertJob::register();

		add_action( 'rest_api_init', array( Rest::class, 'register' ) );
		Privacy::register();

		if ( defined( 'WP_CLI' ) && WP_CLI ) {
			\WP_CLI::add_command( 'performant-email-log', Cli::class );
		}

		if ( is_admin() ) {
			add_action( 'admin_menu', array( Admin\Screen::class, 'register' ) );
			add_action( 'admin_enqueue_scripts', array( Admin\Screen::class, 'enqueue' ) );
			add_action( 'admin_post_perfmail_export', array( Admin\ExportRequest::class, 'handle' ) );
			add_action( 'admin_post_nopriv_perfmail_export', array( Admin\ExportRequest::class, 'logged_out' ) );
			add_filter( 'debug_information', array( Status::class, 'site_health_info' ) );
		}

		/**
		 * Fires once the plugin has booted.
		 */
		do_action( 'perfmail_loaded' );
	}
}
