<?php
/**
 * Lifecycle: table, activation, ensure, uninstall, multisite.
 *
 * @package Performant\EmailLog
 */

namespace Performant\EmailLog\Tests;

use Performant\EmailLog\Core\Events;
use Performant\EmailLog\Core\Jobs;
use Performant\EmailLog\Lifecycle;
use WP_UnitTestCase;

/**
 * Covers src/Lifecycle.php.
 */
class LifecycleTest extends WP_UnitTestCase {

	private const COLUMNS = array(
		'id',
		'created',
		'status',
		'origin',
		'recipients',
		'addresses',
		'subject',
		'from_email',
		'content_type',
		'mailer',
		'source',
		'attachments',
		'cause',
		'error',
		'body_state',
		'headers',
		'body',
		'resent_from',
	);

	public function set_up() {
		parent::set_up();
		// CREATE/DROP TABLE commit implicitly: run without temporary-table rewriting.
		remove_filter( 'query', array( $this, '_create_temporary_tables' ) );
		remove_filter( 'query', array( $this, '_drop_temporary_tables' ) );
		$this->drop();
	}

	public function tear_down() {
		$this->drop();
		parent::tear_down();
	}

	private function drop(): void {
		global $wpdb;
		$wpdb->query( 'DROP TABLE IF EXISTS ' . Lifecycle::table() ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.DirectDatabaseQuery
		delete_option( 'perfmail_db_version' );
	}

	private function exists(): bool {
		global $wpdb;
		return Lifecycle::table() === $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( Lifecycle::table() ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	}

	public function test_activate_creates_table_columns_indexes_and_version() {
		global $wpdb;
		Lifecycle::activate( false );
		$this->assertTrue( $this->exists() );
		$this->assertSame( self::COLUMNS, $wpdb->get_col( 'DESCRIBE ' . Lifecycle::table() ) ); // phpcs:ignore WordPress.DB
		$keys = $wpdb->get_col( 'SHOW INDEX FROM ' . Lifecycle::table(), 2 ); // phpcs:ignore WordPress.DB
		$this->assertContains( 'created', $keys );
		$this->assertContains( 'status_created', $keys );
		$this->assertSame( '1', get_option( 'perfmail_db_version' ) );
		$autoload = $wpdb->get_var( $wpdb->prepare( "SELECT autoload FROM {$wpdb->options} WHERE option_name = %s", 'perfmail_db_version' ) ); // phpcs:ignore WordPress.DB
		$this->assertContains( $autoload, array( 'yes', 'on', 'auto-on', 'auto' ) );
	}

	public function test_second_activation_is_harmless() {
		Lifecycle::activate( false );
		Lifecycle::activate( false );
		$this->assertTrue( $this->exists() );
		$this->assertSame( '1', get_option( 'perfmail_db_version' ) );
	}

	public function test_ensure_table_restores_a_missing_table() {
		Lifecycle::activate( false );
		$this->drop();
		$this->assertNull( Lifecycle::ensure_table() );
		$this->assertTrue( $this->exists() );
	}

	public function test_failed_creation_returns_error_and_leaves_version_unset() {
		$break = static function ( $sql ) {
			return str_contains( $sql, 'CREATE TABLE' ) && str_contains( $sql, 'perfmail_log' ) ? 'CREATE TABLE broken (' : $sql;
		};
		global $wpdb;
		$quiet = $wpdb->suppress_errors( true );
		add_filter( 'query', $break );
		$error = Lifecycle::ensure_table();
		remove_filter( 'query', $break );
		$wpdb->suppress_errors( $quiet );
		$this->assertNotEmpty( $error );
		$this->assertFalse( get_option( 'perfmail_db_version', false ) );
	}

	public function test_ensure_site_creates_the_table_without_a_version() {
		Lifecycle::ensure_site();
		$this->assertTrue( $this->exists() );
	}

	public function test_upgrade_runs_for_an_older_version_only() {
		Lifecycle::maybe_upgrade();
		$this->assertFalse( $this->exists() );
		update_option( 'perfmail_db_version', '0' );
		Lifecycle::maybe_upgrade();
		$this->assertTrue( $this->exists() );
		$this->assertSame( '1', get_option( 'perfmail_db_version' ) );
	}

	public function test_uninstall_removes_everything() {
		Lifecycle::activate( false );
		update_option( 'perfmail_settings', array( 'a' => 1 ) );
		update_option( 'perfmail_state', array() );
		update_option( 'perfmail_keep_data', 0 );
		Lifecycle::uninstall();
		$this->assertFalse( $this->exists() );
		foreach ( array( 'perfmail_settings', 'perfmail_db_version', 'perfmail_state', 'perfmail_keep_data' ) as $name ) {
			$this->assertFalse( get_option( $name, false ), $name );
		}
	}

	public function test_uninstall_with_keep_leaves_table_and_settings() {
		Lifecycle::activate( false );
		update_option( 'perfmail_settings', array( 'a' => 1 ) );
		update_option( 'perfmail_state', array() );
		update_option( 'perfmail_keep_data', 1 );
		Lifecycle::uninstall();
		$this->assertTrue( $this->exists() );
		$this->assertSame( array( 'a' => 1 ), get_option( 'perfmail_settings' ) );
		foreach ( array( 'perfmail_db_version', 'perfmail_state', 'perfmail_keep_data' ) as $name ) {
			$this->assertFalse( get_option( $name, false ), $name );
		}
		delete_option( 'perfmail_settings' );
	}

	private function job_events(): array {
		$found = array();
		foreach ( (array) _get_cron_array() as $events ) {
			foreach ( array_keys( (array) $events ) as $hook ) {
				if ( str_starts_with( (string) $hook, 'perfmail_job_' ) ) {
					$found[] = $hook;
				}
			}
		}
		return $found;
	}

	public function test_activation_schedules_the_daily_cleanup_and_its_first_run() {
		Jobs::use_runner( 'wp-cron' );
		Jobs::unschedule_all();
		Lifecycle::activate( false );
		$events = $this->job_events();
		Jobs::unschedule_all();
		Jobs::use_runner( null );
		$this->assertSame( 1, count( array_keys( $events, 'perfmail_job_cleanup_daily', true ) ) );
		$this->assertSame( 1, count( array_keys( $events, 'perfmail_job_cleanup', true ) ) );
	}

	public function test_deactivation_leaves_no_job_event() {
		Jobs::use_runner( 'wp-cron' );
		Jobs::register( 'lifecycle', array( 'callback' => '__return_false' ) );
		Jobs::start( 'lifecycle' );
		Jobs::daily( 'lifecycle' );
		wp_schedule_single_event( time() + 60, 'perfmail_job_unregistered' );
		$this->assertNotEmpty( $this->job_events() );
		Lifecycle::deactivate( false );
		$this->assertSame( array(), $this->job_events() );
		Jobs::use_runner( null );
	}

	public function test_uninstall_removes_job_state_locks_and_events() {
		update_option( 'perfmail_keep_data', 0 );
		Jobs::set_progress( 'lifecycle', 1, 2 );
		add_option( 'perfmail_joblock_lifecycle', time(), '', false );
		add_option( 'perfmail_joblock_other', time(), '', false );
		Events::record( 'cleanup', array( 'rows' => 3 ) );
		wp_schedule_single_event( time() + 60, 'perfmail_job_lifecycle' );
		Lifecycle::uninstall();
		foreach ( array( 'perfmail_jobs', 'perfmail_joblock_lifecycle', 'perfmail_joblock_other', 'perfmail_events' ) as $name ) {
			$this->assertFalse( get_option( $name, false ), $name );
		}
		$this->assertSame( array(), $this->job_events() );
	}

	public function test_uninstall_with_keep_leaves_the_event_log() {
		update_option( 'perfmail_keep_data', 1 );
		Jobs::set_progress( 'lifecycle', 1, 2 );
		Events::record( 'cleanup', array( 'rows' => 3 ) );
		Lifecycle::uninstall();
		$this->assertCount( 1, Events::recent() );
		$this->assertFalse( get_option( 'perfmail_jobs', false ) );
		Events::uninstall();
	}

	public function test_network_activation_and_site_lifecycle() {
		if ( ! is_multisite() ) {
			$this->markTestSkipped( 'Multisite only.' );
		}
		global $wpdb;
		$first = self::factory()->blog->create();
		Lifecycle::activate( true );
		foreach ( get_sites( array( 'fields' => 'ids' ) ) as $id ) {
			$this->assertSame( 1, (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = %s', $wpdb->get_blog_prefix( $id ) . 'perfmail_log' ) ), "site $id" ); // phpcs:ignore WordPress.DB
		}
		$table = $wpdb->get_blog_prefix( $first ) . 'perfmail_log';
		wp_delete_site( $first );
		$this->assertNull( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) ) ); // phpcs:ignore WordPress.DB
		// Clean the network-activated tables.
		Lifecycle::uninstall();
	}
}
