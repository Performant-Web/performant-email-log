<?php
/**
 * Activation, schema upgrades, per-site tables and uninstall.
 *
 * @package Performant\EmailLog
 */

namespace Performant\EmailLog;

use Performant\EmailLog\Core\Events;
use Performant\EmailLog\Core\Jobs;
use Performant\EmailLog\Jobs\CleanupJob;

/**
 * Owns the log table's CREATE TABLE statement (SPEC §9) and the options that describe its state.
 */
final class Lifecycle {

	public const DB_VERSION = '1';

	private const SITES_PER_PAGE = 100;

	/**
	 * The current site's log table name.
	 */
	public static function table(): string {
		global $wpdb;
		return $wpdb->prefix . 'perfmail_log';
	}

	/**
	 * Create (dbDelta is idempotent) and verify the table on the current site.
	 *
	 * @return string|null The database error text, or null on success.
	 */
	public static function install_site(): ?string {
		global $wpdb;

		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		$table   = self::table();
		$charset = $wpdb->get_charset_collate();
		$sql     = "CREATE TABLE {$table} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			created datetime NOT NULL,
			status varchar(10) NOT NULL DEFAULT 'unknown',
			origin varchar(10) NOT NULL DEFAULT 'site',
			recipients text NOT NULL,
			addresses text NOT NULL,
			subject varchar(255) NOT NULL DEFAULT '',
			from_email varchar(254) DEFAULT NULL,
			content_type varchar(50) NOT NULL DEFAULT 'text/plain',
			mailer varchar(50) DEFAULT NULL,
			source varchar(100) NOT NULL DEFAULT '',
			attachments text DEFAULT NULL,
			cause varchar(20) DEFAULT NULL,
			error varchar(500) DEFAULT NULL,
			body_state varchar(10) NOT NULL DEFAULT 'off',
			headers text DEFAULT NULL,
			body mediumtext DEFAULT NULL,
			resent_from bigint(20) unsigned DEFAULT NULL,
			PRIMARY KEY  (id),
			KEY created (created),
			KEY status_created (status,created)
		) {$charset};";

		$wpdb->last_error = '';
		// Our own CREATE TABLE statement.
		dbDelta( $sql );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Verifying our own table.
		$found = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) );
		if ( $table !== $found ) {
			return trim( 'Could not create the table ' . $table . '. ' . $wpdb->last_error );
		}

		update_option( 'perfmail_db_version', self::DB_VERSION, true );
		// Autoloaded, so reading store_bodies for each email costs no query (SPEC §10); never overwrites saved settings.
		add_option( 'perfmail_settings', array(), '', true );
		// SPEC §14: the daily CleanupJob and its first run.
		Jobs::daily( CleanupJob::NAME );
		Jobs::start( CleanupJob::NAME );
		return null;
	}

	/**
	 * Bring the table back when it is missing.
	 *
	 * @return string|null The error text, or null.
	 */
	public static function ensure_table(): ?string {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Checking our own table.
		$found = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( self::table() ) ) );
		return self::table() === $found ? null : self::install_site();
	}

	/**
	 * Create the table on a site that never had it (no version option).
	 *
	 * @return string|null The error text when the install failed, or null.
	 */
	public static function ensure_site(): ?string {
		if ( false === get_option( 'perfmail_db_version', false ) ) {
			return self::install_site();
		}
		return null;
	}

	/**
	 * Run the schema upgrade when an older version is recorded (admin_init).
	 */
	public static function maybe_upgrade(): void {
		$version = get_option( 'perfmail_db_version', false );
		if ( false !== $version && version_compare( (string) $version, self::DB_VERSION, '<' ) ) {
			self::install_site();
		}
	}

	/**
	 * Plugin activation.
	 *
	 * @param bool $network_wide Whether activated for the whole network.
	 */
	public static function activate( bool $network_wide ): void {
		if ( $network_wide && is_multisite() ) {
			self::each_site( array( self::class, 'install_site' ) );
			return;
		}
		self::install_site();
	}

	/**
	 * Plugin deactivation: stop every scheduled job (SPEC §14).
	 *
	 * @param bool $network_wide Whether deactivated for the whole network.
	 */
	public static function deactivate( bool $network_wide ): void {
		if ( $network_wide && is_multisite() ) {
			self::each_site( array( self::class, 'stop_jobs' ) );
			return;
		}
		self::stop_jobs();
	}

	/**
	 * Stop every scheduled job on the current site and forget a due alert (SPEC §14).
	 */
	public static function stop_jobs(): void {
		Jobs::unschedule_all();
		Alerts::clear_due();
	}

	/**
	 * A new site on a network where the plugin is network-active.
	 *
	 * @param \WP_Site $site The new site.
	 */
	public static function on_new_site( $site ): void {
		// A sign-up finished from the front end has not loaded wp-admin/includes/plugin.php.
		if ( ! function_exists( 'is_plugin_active_for_network' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}
		if ( ! is_plugin_active_for_network( plugin_basename( PERFMAIL_FILE ) ) ) {
			return;
		}
		switch_to_blog( (int) $site->blog_id );
		self::install_site();
		restore_current_blog();
	}

	/**
	 * Add our table to the ones WordPress drops with a deleted site.
	 *
	 * @param string[] $tables Table names.
	 * @return string[]
	 */
	public static function drop_tables( $tables ): array {
		global $wpdb;
		$tables   = (array) $tables;
		$tables[] = $wpdb->prefix . 'perfmail_log';
		return $tables;
	}

	/**
	 * Uninstall: on every site, remove our data unless the owner chose to keep it.
	 */
	public static function uninstall(): void {
		if ( is_multisite() ) {
			self::each_site( array( self::class, 'uninstall_site' ) );
			return;
		}
		self::uninstall_site();
	}

	/**
	 * Uninstall the current site.
	 */
	public static function uninstall_site(): void {
		global $wpdb;
		if ( ! get_option( 'perfmail_keep_data' ) ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.SchemaChange,WordPress.DB.DirectDatabaseQuery.NoCaching -- Our own table.
			$wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', self::table() ) );
			delete_option( 'perfmail_settings' );
			Events::uninstall();
		}
		Jobs::unschedule_all();
		self::forget_scheduler_group();
		delete_option( Jobs::STATE_OPTION );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Our own lock options, one per job name.
		$locks = $wpdb->get_col( $wpdb->prepare( "SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s", $wpdb->esc_like( Jobs::LOCK_PREFIX ) . '%' ) );
		foreach ( $locks as $lock ) {
			delete_option( $lock );
		}
		delete_option( 'perfmail_db_version' );
		delete_option( 'perfmail_state' );
		delete_option( 'perfmail_keep_data' );
	}

	/**
	 * Remove our Action Scheduler group, with the actions and log lines filed under it.
	 *
	 * Action Scheduler cancels what we unschedule but keeps the rows and the group name, so the
	 * "perfmail" prefix would outlive the plugin (QUALITY §3.1). Straight SQL, because the
	 * scheduler's functions are not always loaded when WordPress runs uninstall.php.
	 */
	private static function forget_scheduler_group(): void {
		global $wpdb;
		$groups = $wpdb->prefix . 'actionscheduler_groups';
		// phpcs:disable WordPress.DB.DirectDatabaseQuery
		if ( $groups !== $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $groups ) ) ) ) {
			return;
		}
		$group_id = $wpdb->get_var( $wpdb->prepare( 'SELECT group_id FROM %i WHERE slug = %s', $groups, Jobs::GROUP ) );
		if ( null === $group_id ) {
			return;
		}
		$actions = $wpdb->prefix . 'actionscheduler_actions';
		$logs    = $wpdb->prefix . 'actionscheduler_logs';
		$wpdb->query( $wpdb->prepare( 'DELETE l FROM %i l INNER JOIN %i a ON a.action_id = l.action_id WHERE a.group_id = %d', $logs, $actions, $group_id ) );
		$wpdb->delete( $actions, array( 'group_id' => (int) $group_id ), array( '%d' ) );
		$wpdb->delete( $groups, array( 'group_id' => (int) $group_id ), array( '%d' ) );
		// phpcs:enable WordPress.DB.DirectDatabaseQuery
	}

	/**
	 * Run a callback on every site, 100 at a time.
	 *
	 * @param callable $callback Called under switch_to_blog().
	 */
	private static function each_site( callable $callback ): void {
		$offset = 0;
		$count  = 0;
		do {
			$ids   = get_sites(
				array(
					'fields'  => 'ids',
					'number'  => self::SITES_PER_PAGE,
					'offset'  => $offset,
					'orderby' => 'id',
					'order'   => 'ASC',
				)
			);
			$count = count( $ids );
			foreach ( $ids as $id ) {
				switch_to_blog( (int) $id );
				call_user_func( $callback );
				restore_current_blog();
			}
			$offset += self::SITES_PER_PAGE;
		} while ( self::SITES_PER_PAGE === $count );
	}
}
