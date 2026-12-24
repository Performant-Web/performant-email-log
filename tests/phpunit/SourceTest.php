<?php
/**
 * Source: which plugin, theme or core file called wp_mail() (SPEC §8 F1).
 *
 * @package Performant\EmailLog
 */

namespace Performant\EmailLog\Tests;

use Performant\EmailLog\Capture;
use Performant\EmailLog\Lifecycle;
use Performant\EmailLog\Source;

/**
 * Covers Source::detect() with built traces, a real wp_mail() call, Source::label(), and the
 * wp-cron.php and WP-CLI call stacks (SPEC §12 edge cases).
 */
class SourceTest extends LabTestCase {

	public function set_up() {
		parent::set_up();
		// CREATE/DROP TABLE commit implicitly: run without temporary-table rewriting.
		remove_filter( 'query', array( $this, '_create_temporary_tables' ) );
		remove_filter( 'query', array( $this, '_drop_temporary_tables' ) );
		$this->drop();
		Lifecycle::activate( false );
		Capture::reset();
	}

	public function tear_down() {
		Capture::reset();
		$this->drop();
		parent::tear_down();
	}

	private function drop(): void {
		global $wpdb;
		$wpdb->query( 'DROP TABLE IF EXISTS ' . Lifecycle::table() ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.DirectDatabaseQuery
		delete_option( 'perfmail_db_version' );
	}

	/**
	 * Every logged row, oldest first.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private function rows(): array {
		global $wpdb;
		return $wpdb->get_results( 'SELECT * FROM ' . Lifecycle::table() . ' ORDER BY id', ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.DirectDatabaseQuery
	}

	/**
	 * Load a send function from a file in WordPress's plugins folder, as the lab-sender plugin, so Source reads that folder.
	 */
	private function load_lab_sender_copy(): void {
		$dir  = WP_PLUGIN_DIR . '/lab-sender';
		$file = $dir . '/source-send.php';
		wp_mkdir_p( $dir );
		file_put_contents( $file, "<?php\nfunction perfmail_source_send( \$subject ) { return wp_mail( 'ann@lab.test', \$subject, 'x' ); }\n" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
		try {
			require_once $file;
		} finally {
			wp_delete_file( $file );
			rmdir( $dir ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		}
	}

	/**
	 * Call $command through $depth extra frames, as a deep dispatcher stack does.
	 *
	 * @param int      $depth   How many frames to add.
	 * @param callable $command The call to make at the bottom.
	 * @return mixed
	 */
	private function nest( int $depth, callable $command ) {
		return 0 === $depth ? $command() : $this->nest( $depth - 1, $command );
	}

	public function test_a_wp_cron_event_send_logs_one_row_from_the_plugin(): void {
		$this->load_lab_sender_copy();
		add_action(
			'perfmail_source_cron',
			function () {
				$this->nest( 25, static fn() => perfmail_source_send( 'Cron' ) );
			}
		);
		wp_schedule_single_event( time() - 1, 'perfmail_source_cron' );

		// wp-cron.php runs each due event with do_action_ref_array(), as here.
		foreach ( wp_get_ready_cron_jobs() as $hooks ) {
			foreach ( $hooks as $hook => $events ) {
				foreach ( $events as $event ) {
					do_action_ref_array( $hook, $event['args'] ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.DynamicHooknameFound -- Whatever hook was scheduled, as wp-cron.php runs it.
				}
			}
		}
		wp_clear_scheduled_hook( 'perfmail_source_cron' );

		$rows = $this->rows();
		$this->assertCount( 1, $rows );
		$this->assertSame( 'plugin:lab-sender', $rows[0]['source'] );
	}

	public function test_a_wp_cli_command_send_logs_one_row_from_the_plugin(): void {
		$this->load_lab_sender_copy();
		// WP-CLI is not loaded under PHPUnit (src/Cli.php), so the command's callback is called through a stand-in dispatcher stack.
		$command = static fn() => perfmail_source_send( 'CLI' );
		$this->nest( 25, $command );

		$rows = $this->rows();
		$this->assertCount( 1, $rows );
		$this->assertSame( 'plugin:lab-sender', $rows[0]['source'] );
	}

	/**
	 * Build one backtrace frame.
	 *
	 * @param string $file     The file the call was made from.
	 * @param string $name The function called.
	 * @return array<string, string>
	 */
	private function frame( string $file, string $name = 'wp_mail' ): array {
		return array(
			'file'     => $file,
			'line'     => 1,
			'function' => $name,
		);
	}

	/**
	 * A trace whose wp_mail() frame was called from $file.
	 *
	 * @param string $file The caller of wp_mail().
	 * @return array<int, array<string, string>>
	 */
	private function trace_from( string $file ): array {
		return array(
			$this->frame( '/site/wp-content/plugins/x/send.php', 'Some\Sender::run' ),
			$this->frame( $file ),
			$this->frame( '/site/wp-admin/index.php', 'do_action' ),
		);
	}

	public function test_a_plugin_folder_gives_its_name() {
		$file = WP_PLUGIN_DIR . '/lab-sender/lab-sender.php';
		$this->assertSame( 'plugin:lab-sender', Source::detect( $this->trace_from( $file ) ) );
	}

	public function test_a_single_file_plugin_keeps_its_extension() {
		$file = WP_PLUGIN_DIR . '/hello.php';
		$this->assertSame( 'plugin:hello.php', Source::detect( $this->trace_from( $file ) ) );
	}

	public function test_a_must_use_plugin_gives_mu_plugin() {
		$file = WPMU_PLUGIN_DIR . '/x.php';
		$this->assertSame( 'mu-plugin:x.php', Source::detect( $this->trace_from( $file ) ) );
	}

	public function test_a_theme_file_gives_the_theme_folder() {
		$file = get_theme_root() . '/twentytwentyfive/functions.php';
		$this->assertSame( 'theme:twentytwentyfive', Source::detect( $this->trace_from( $file ) ) );
	}

	public function test_wordpress_files_give_core() {
		$this->assertSame( 'core', Source::detect( $this->trace_from( ABSPATH . WPINC . '/pluggable.php' ) ) );
		$this->assertSame( 'core', Source::detect( $this->trace_from( ABSPATH . 'wp-admin/includes/x.php' ) ) );
	}

	public function test_anything_else_is_unknown() {
		$this->assertSame( 'unknown', Source::detect( $this->trace_from( '/somewhere/else/mailer.php' ) ) );
	}

	public function test_a_trace_without_wp_mail_is_unknown() {
		$trace = array( $this->frame( '/site/wp-includes/pluggable.php', 'wp_new_user_notification' ) );
		$this->assertSame( 'unknown', Source::detect( $trace ) );
	}

	public function test_a_method_named_wp_mail_is_not_the_call() {
		$trace = array(
			array(
				'file'     => WP_PLUGIN_DIR . '/lab-sender/lab-sender.php',
				'line'     => 1,
				'function' => 'wp_mail',
				'class'    => 'Some\Mailer',
			),
		);
		$this->assertSame( 'unknown', Source::detect( $trace ) );
	}

	public function test_the_innermost_wp_mail_frame_wins() {
		$trace = array(
			$this->frame( WP_PLUGIN_DIR . '/inner/inner.php' ),
			$this->frame( WP_PLUGIN_DIR . '/outer/outer.php' ),
		);
		$this->assertSame( 'plugin:inner', Source::detect( $trace ) );
	}

	public function test_a_long_folder_name_is_cut_to_100_characters() {
		$folder = str_repeat( 'a', 150 );
		$source = Source::detect( $this->trace_from( WP_PLUGIN_DIR . "/{$folder}/x.php" ) );
		$this->assertSame( 100, strlen( $source ) );
		$this->assertStringStartsWith( 'plugin:aaa', $source );
	}

	public function test_a_real_wp_mail_call_from_core_gives_core() {
		$seen = null;
		$hook = static function ( $args ) use ( &$seen ) {
			$seen = Source::detect();
			return $args;
		};
		add_filter( 'wp_mail', $hook );

		$user_id = self::factory()->user->create( array( 'user_email' => 'ann@lab.test' ) );
		wp_new_user_notification( $user_id, null, 'admin' );

		remove_filter( 'wp_mail', $hook );
		$this->assertSame( 'core', $seen );
	}

	public function test_label_gives_the_plugin_name() {
		$this->assertSame( 'Performant Email Log', Source::label( 'plugin:performant-email-log' ) );
	}

	public function test_label_gives_the_theme_name() {
		$theme = wp_get_theme();
		$this->assertSame( (string) $theme->get( 'Name' ), Source::label( 'theme:' . $theme->get_stylesheet() ) );
	}

	public function test_label_gives_the_stored_value_when_not_installed() {
		$this->assertSame( 'plugin:not-installed', Source::label( 'plugin:not-installed' ) );
	}

	public function test_label_names_core_and_unknown() {
		$this->assertSame( 'WordPress', Source::label( 'core' ) );
		$this->assertSame( 'Unknown', Source::label( 'unknown' ) );
	}

	public function test_label_makes_no_database_query() {
		global $wpdb;
		$theme  = wp_get_theme();
		$before = $wpdb->num_queries;

		Source::label( 'plugin:performant-email-log' );
		Source::label( 'theme:' . $theme->get_stylesheet() );
		Source::label( 'core' );

		$this->assertSame( $before, $wpdb->num_queries );
	}
}
