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

	/**
	 * Action Scheduler tables this test created, dropped in tear_down.
	 *
	 * @var string[]
	 */
	private array $scheduler_tables = array();

	public function set_up() {
		parent::set_up();
		// CREATE/DROP TABLE commit implicitly: run without temporary-table rewriting.
		remove_filter( 'query', array( $this, '_create_temporary_tables' ) );
		remove_filter( 'query', array( $this, '_drop_temporary_tables' ) );
		$this->drop();
	}

	public function tear_down() {
		global $wpdb;
		foreach ( $this->scheduler_tables as $table ) {
			$wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', $table ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		}
		$this->scheduler_tables = array();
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

	/**
	 * Insert rows with only the NOT NULL columns set; returns their ids.
	 *
	 * @param int $count How many rows.
	 * @return int[]
	 */
	private function insert_rows( int $count ): array {
		global $wpdb;
		$ids = array();
		for ( $i = 1; $i <= $count; $i++ ) {
			$wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
				Lifecycle::table(),
				array(
					'created'    => "2026-01-0$i 00:00:00",
					'status'     => 'sent',
					'subject'    => "Subject $i",
					'recipients' => '',
					'addresses'  => '',
				)
			);
			$ids[] = (int) $wpdb->insert_id;
		}
		return $ids;
	}

	/**
	 * Every log row's id, subject and status, in id order.
	 *
	 * @return array<int, array<string, string>>
	 */
	private function rows(): array {
		global $wpdb;
		return $wpdb->get_results( 'SELECT id, subject, status FROM ' . Lifecycle::table() . ' ORDER BY id', ARRAY_A ); // phpcs:ignore WordPress.DB
	}

	public function test_upgrade_from_an_older_version_keeps_rows_and_settings() {
		Lifecycle::activate( false );
		$settings = array(
			'store_bodies'   => true,
			'retention_days' => 30,
		);
		update_option( 'perfmail_settings', $settings );
		$ids    = $this->insert_rows( 3 );
		$before = $this->rows();
		update_option( 'perfmail_db_version', '0' );

		Lifecycle::maybe_upgrade();

		$this->assertSame( Lifecycle::DB_VERSION, get_option( 'perfmail_db_version' ) );
		$this->assertCount( 3, $before );
		$this->assertSame( $before, $this->rows(), 'Rows keep their id, subject and status.' );
		$this->assertSame( $ids, array_map( 'intval', array_column( $this->rows(), 'id' ) ) );
		$this->assertSame( $settings, get_option( 'perfmail_settings' ) );
		delete_option( 'perfmail_settings' );
	}

	public function test_upgrade_at_the_current_version_runs_no_schema_query() {
		Lifecycle::activate( false );
		$this->insert_rows( 1 );
		$before = $this->rows();

		$statements = array();
		$watch      = static function ( $sql ) use ( &$statements ) {
			$statements[] = $sql;
			return $sql;
		};

		add_filter( 'query', $watch );
		Lifecycle::maybe_upgrade();
		remove_filter( 'query', $watch );

		$schema = array_filter( $statements, static fn( $sql ) => 1 === preg_match( '/^\s*(CREATE|ALTER|DROP)\b/i', $sql ) );
		$this->assertSame( array(), array_values( $schema ) );
		$this->assertSame( Lifecycle::DB_VERSION, get_option( 'perfmail_db_version' ) );
		$this->assertSame( $before, $this->rows() );
	}

	public function test_running_the_upgrade_twice_gives_the_same_result() {
		Lifecycle::activate( false );
		$settings = array(
			'store_bodies'   => true,
			'retention_days' => 30,
		);
		update_option( 'perfmail_settings', $settings );
		$this->insert_rows( 3 );
		$before = $this->rows();
		update_option( 'perfmail_db_version', '0' );
		Lifecycle::maybe_upgrade();
		$once = $this->rows();

		// Force the upgrade again: the second run must not depend on the version being stale.
		update_option( 'perfmail_db_version', '0' );
		Lifecycle::maybe_upgrade();

		$this->assertSame( $before, $once );
		$this->assertSame( $once, $this->rows() );
		$this->assertSame( Lifecycle::DB_VERSION, get_option( 'perfmail_db_version' ) );
		$this->assertSame( $settings, get_option( 'perfmail_settings' ) );
		delete_option( 'perfmail_settings' );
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

	/**
	 * The Action Scheduler table names on this site, without creating them.
	 *
	 * @return array{groups: string, actions: string, logs: string}
	 */
	private function scheduler_table_names(): array {
		global $wpdb;
		return array(
			'groups'  => $wpdb->prefix . 'actionscheduler_groups',
			'actions' => $wpdb->prefix . 'actionscheduler_actions',
			'logs'    => $wpdb->prefix . 'actionscheduler_logs',
		);
	}

	/**
	 * Skip when Action Scheduler's real tables exist: the test must not create over them.
	 */
	private function skip_if_real_scheduler_tables(): void {
		global $wpdb;
		foreach ( $this->scheduler_table_names() as $table ) {
			if ( $table === $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) ) ) { // phpcs:ignore WordPress.DB.DirectDatabaseQuery
				$this->markTestSkipped( "Action Scheduler's real table $table exists; this test only runs on its own copies." );
			}
		}
	}

	/**
	 * Create the three tables with only the columns forget_scheduler_group() uses.
	 *
	 * @return array{groups: string, actions: string, logs: string}
	 */
	private function create_scheduler_tables(): array {
		global $wpdb;
		$tables  = $this->scheduler_table_names();
		$columns = array(
			'groups'  => 'group_id bigint(20) unsigned NOT NULL AUTO_INCREMENT, slug varchar(255) NOT NULL, PRIMARY KEY (group_id)',
			'actions' => 'action_id bigint(20) unsigned NOT NULL AUTO_INCREMENT, group_id bigint(20) unsigned NOT NULL, PRIMARY KEY (action_id)',
			'logs'    => 'log_id bigint(20) unsigned NOT NULL AUTO_INCREMENT, action_id bigint(20) unsigned NOT NULL, PRIMARY KEY (log_id)',
		);
		foreach ( $tables as $key => $table ) {
			$this->scheduler_tables[] = $table;
			$wpdb->query( "CREATE TABLE $table ( {$columns[ $key ]} )" ); // phpcs:ignore WordPress.DB
		}
		return $tables;
	}

	/**
	 * A group with two actions, one log line per action.
	 *
	 * @param array  $tables The scheduler table names.
	 * @param string $slug   The group slug.
	 * @return array{group: int, actions: int[], logs: int[]}
	 */
	private function seed_group( array $tables, string $slug ): array {
		global $wpdb;
		$wpdb->insert( $tables['groups'], array( 'slug' => $slug ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$seeded = array(
			'group'   => (int) $wpdb->insert_id,
			'actions' => array(),
			'logs'    => array(),
		);
		for ( $i = 0; $i < 2; $i++ ) {
			$wpdb->insert( $tables['actions'], array( 'group_id' => $seeded['group'] ), array( '%d' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$seeded['actions'][] = (int) $wpdb->insert_id;
			$wpdb->insert( $tables['logs'], array( 'action_id' => (int) $wpdb->insert_id ), array( '%d' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$seeded['logs'][] = (int) $wpdb->insert_id;
		}
		return $seeded;
	}

	/**
	 * Integer ids in one column of a table.
	 *
	 * @param string $table  The table.
	 * @param string $column The id column.
	 * @return int[]
	 */
	private function ids( string $table, string $column ): array {
		global $wpdb;
		return array_map( 'intval', $wpdb->get_col( $wpdb->prepare( 'SELECT %i FROM %i ORDER BY %i', $column, $table, $column ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	}

	public function test_uninstall_removes_only_our_scheduler_group() {
		$this->skip_if_real_scheduler_tables();
		$tables = $this->create_scheduler_tables();
		$ours   = $this->seed_group( $tables, Jobs::GROUP );
		$theirs = $this->seed_group( $tables, 'otherplugin' );
		update_option( 'perfmail_keep_data', 1 );

		Lifecycle::uninstall_site();

		$this->assertSame( array( $theirs['group'] ), $this->ids( $tables['groups'], 'group_id' ), 'Only the other group is left.' );
		$this->assertSame( $theirs['actions'], $this->ids( $tables['actions'], 'action_id' ), 'Only the other group\'s actions are left.' );
		$this->assertSame( $theirs['logs'], $this->ids( $tables['logs'], 'log_id' ), 'Only the other group\'s log lines are left.' );
		$this->assertNotContains( $ours['group'], $this->ids( $tables['groups'], 'group_id' ) );
	}

	public function test_uninstall_without_scheduler_tables_has_no_database_error() {
		$this->skip_if_real_scheduler_tables();
		global $wpdb;
		$errors = array();
		// Each query resets last_error, so read it before the next query and once at the end.
		$watch = static function ( $sql ) use ( $wpdb, &$errors ) {
			if ( '' !== $wpdb->last_error ) {
				$errors[] = $wpdb->last_error;
			}
			return $sql;
		};

		$wpdb->last_error = '';
		add_filter( 'query', $watch );
		Lifecycle::uninstall_site();
		remove_filter( 'query', $watch );
		if ( '' !== $wpdb->last_error ) {
			$errors[] = $wpdb->last_error;
		}
		$this->assertSame( array(), array_unique( $errors ) );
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
