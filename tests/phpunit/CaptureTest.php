<?php
/**
 * Capture: one row per wp_mail() call with its result (SPEC §8 F1, F2).
 *
 * @package Performant\EmailLog
 */

// These tests drive WordPress's own mail hooks directly.
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound, WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound

namespace Performant\EmailLog\Tests;

use Performant\EmailLog\Capture;
use Performant\EmailLog\Lifecycle;

/**
 * Covers src/Capture.php.
 */
class CaptureTest extends LabTestCase {

	/**
	 * Statements of ours seen by the query filter.
	 *
	 * @var string[]
	 */
	private array $queries = array();

	public function set_up() {
		parent::set_up();
		// CREATE/DROP TABLE commit implicitly: run without temporary-table rewriting.
		remove_filter( 'query', array( $this, '_create_temporary_tables' ) );
		remove_filter( 'query', array( $this, '_drop_temporary_tables' ) );
		$this->drop();
		Lifecycle::activate( false );
		Capture::reset();
		$this->queries = array();
		add_filter( 'query', array( $this, 'count_query' ) );
	}

	public function tear_down() {
		remove_filter( 'query', array( $this, 'count_query' ) );
		remove_all_filters( 'perfmail_record' );
		remove_all_actions( 'perfmail_result' );
		delete_option( 'perfmail_lab_takeover' );
		Capture::reset();
		$this->drop();
		parent::tear_down();
	}

	public function count_query( $sql ) {
		if ( false !== strpos( (string) $sql, 'perfmail_log' ) ) {
			$this->queries[] = $sql;
		}
		return $sql;
	}

	private function drop(): void {
		global $wpdb;
		$wpdb->query( 'DROP TABLE IF EXISTS ' . Lifecycle::table() ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.DirectDatabaseQuery
		delete_option( 'perfmail_db_version' );
	}

	/**
	 * All rows, oldest first.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private function rows(): array {
		global $wpdb;
		return $wpdb->get_results( 'SELECT * FROM ' . Lifecycle::table() . ' ORDER BY id', ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.DirectDatabaseQuery
	}

	public function test_one_email_gives_one_sent_row_and_two_queries() {
		wp_mail( 'ann@lab.test', 'Hello', 'Body text' );
		$ours = $this->queries;

		$rows = $this->rows();
		$this->assertCount( 1, $rows );
		$this->assertSame( 'sent', $rows[0]['status'] );
		$this->assertSame( '{"to":["ann@lab.test"],"cc":[],"bcc":[]}', $rows[0]['recipients'] );
		$this->assertSame( 'Hello', $rows[0]['subject'] );
		$this->assertNull( $rows[0]['body'] );
		$this->assertSame( 'off', $rows[0]['body_state'] );
		$this->assertSame( 'site', $rows[0]['origin'] );
		$this->assertSame( 'mail', $rows[0]['mailer'] );
		$this->assertCount( 2, $ours );
	}

	public function test_two_emails_make_four_queries() {
		wp_mail( 'ann@lab.test', 'One', 'x' );
		wp_mail( 'bob@lab.test', 'Two', 'x' );
		$ours = $this->queries;

		$this->assertCount( 2, $this->rows() );
		$this->assertCount( 4, $ours );
	}

	public function test_source_is_the_calling_plugin() {
		// The lab's own file lives in our folder, so a copy stands in at WordPress's plugins folder.
		$dir  = WP_PLUGIN_DIR . '/lab-sender';
		$file = $dir . '/lab-sender.php';
		wp_mkdir_p( $dir );
		file_put_contents( $file, "<?php\nfunction perfmail_lab_copy_send() { return wp_mail( 'ann@lab.test', 'Hi', 'x' ); }\n" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
		require_once $file;
		try {
			perfmail_lab_copy_send();
			$source = $this->rows()[0]['source'];
		} finally {
			wp_delete_file( $file );
			rmdir( $dir ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		}

		$this->assertSame( 'plugin:lab-sender', $source );
	}

	public function test_takeover_true_is_sent_by_plugin_and_false_is_failed() {
		$this->enable_lab( 'Perfmail_Lab_Takeover' );

		update_option( 'perfmail_lab_takeover', true );
		$this->assertTrue( wp_mail( 'ann@lab.test', 'A', 'x' ) );
		update_option( 'perfmail_lab_takeover', false );
		$this->assertFalse( wp_mail( 'ann@lab.test', 'B', 'x' ) );

		$rows = $this->rows();
		$this->assertSame( 'sent', $rows[0]['status'] );
		$this->assertSame( 'plugin', $rows[0]['mailer'] );
		$this->assertSame( 'failed', $rows[1]['status'] );
		$this->assertSame( 'plugin', $rows[1]['cause'] );
		$this->assertNull( $rows[1]['error'] );
	}

	public function test_the_return_value_is_the_same_without_our_hooks() {
		$this->enable_lab( 'Perfmail_Lab_Takeover' );
		update_option( 'perfmail_lab_takeover', true );
		$with = wp_mail( 'ann@lab.test', 'A', 'x' );

		remove_filter( 'wp_mail', array( Capture::class, 'on_wp_mail' ), PHP_INT_MAX );
		remove_filter( 'pre_wp_mail', array( Capture::class, 'on_pre_wp_mail' ), PHP_INT_MAX );
		$without = wp_mail( 'ann@lab.test', 'A', 'x' );
		Capture::register();

		$this->assertSame( $without, $with );
	}

	public function test_nested_call_gives_two_rows() {
		$this->enable_lab( 'Perfmail_Lab_Nested' );

		wp_mail( 'connect@lab.test', 'Outer', 'x' );

		$rows = $this->rows();
		$this->assertCount( 2, $rows );
		$this->assertSame( 'Outer', $rows[0]['subject'] );
		$this->assertSame( 'failed', $rows[0]['status'] );
		$this->assertSame( 'connect', $rows[0]['cause'] );
		$this->assertSame( 'SMTP Error: Could not connect to SMTP host.', $rows[0]['error'] );
		$this->assertSame( 'sent', $rows[1]['status'] );
	}

	public function test_nested_with_double_gives_two_failed_rows_with_their_own_errors() {
		$this->enable_lab( 'Perfmail_Lab_Nested' );
		$this->enable_lab( 'Perfmail_Lab_Double' );

		wp_mail( 'connect@lab.test', 'Outer', 'x' );

		$rows = $this->rows();
		$this->assertCount( 2, $rows );
		$this->assertSame( 'Outer', $rows[0]['subject'] );
		$this->assertSame( 'failed', $rows[0]['status'] );
		$this->assertSame( 'SMTP Error: Could not connect to SMTP host.', $rows[0]['error'] );
		$this->assertSame( 'double: inner', $rows[1]['subject'] );
		$this->assertSame( 'failed', $rows[1]['status'] );
		$this->assertSame( 'lab-double error', $rows[1]['error'] );
		$this->assertSame( 'connect', $rows[0]['cause'] );
		$this->assertSame( 'other', $rows[1]['cause'] );
	}

	public function test_double_alone_gives_one_failed_row() {
		$this->enable_lab( 'Perfmail_Lab_Double' );

		wp_mail( 'ann@lab.test', 'double: one', 'x' );

		$rows = $this->rows();
		$this->assertCount( 1, $rows );
		$this->assertSame( 'failed', $rows[0]['status'] );
		$this->assertSame( 'lab-double error', $rows[0]['error'] );
	}

	public function test_record_filter_false_writes_no_row_but_the_email_is_sent() {
		add_filter( 'perfmail_record', '__return_false' );

		wp_mail( 'ann@lab.test', 'Hi', 'x' );

		$this->assertCount( 0, $this->rows() );
		$this->assertCount( 1, perfmail_lab_sent() );
	}

	public function test_more_than_fifty_addresses_are_cut() {
		$to = array();
		for ( $i = 1; $i <= 60; $i++ ) {
			$to[] = "u{$i}@lab.test";
		}
		wp_mail( $to, 'Many', 'x' );

		$recipients = json_decode( $this->rows()[0]['recipients'], true );
		$this->assertCount( 50, $recipients['to'] );
		$this->assertSame( 10, $recipients['more'] );
	}

	public function test_a_long_error_is_cut_to_500_characters() {
		add_filter(
			'pre_wp_mail',
			static function ( $pre, $atts ) {
				do_action( 'wp_mail_failed', new \WP_Error( 'x', str_repeat( 'é', 700 ), $atts ) );
				return false;
			},
			5,
			2
		);
		wp_mail( 'ann@lab.test', 'Long', 'x' );

		$this->assertSame( 500, mb_strlen( $this->rows()[0]['error'] ) );
	}

	public function test_a_report_outside_any_call_changes_no_row() {
		wp_mail( 'ann@lab.test', 'Hi', 'x' );
		$before = $this->rows();

		do_action( 'wp_mail_succeeded', array( 'subject' => 'Hi' ) );
		do_action( 'wp_mail_failed', new \WP_Error( 'x', 'late', array( 'subject' => 'Hi' ) ) );

		$this->assertSame( $before, $this->rows() );
	}

	public function test_next_origin_marks_only_the_next_row() {
		Capture::next_origin( 'test' );
		wp_mail( 'ann@lab.test', 'One', 'x' );
		wp_mail( 'ann@lab.test', 'Two', 'x' );

		$rows = $this->rows();
		$this->assertSame( 'test', $rows[0]['origin'] );
		$this->assertSame( 'site', $rows[1]['origin'] );
	}

	public function test_an_email_never_reported_stays_unknown() {
		$args = apply_filters( 'wp_mail', array( 'to' => 'ann@lab.test', 'subject' => 'Lost', 'message' => 'x', 'headers' => '', 'attachments' => array() ) );
		apply_filters( 'pre_wp_mail', null, $args );

		$this->assertSame( 'unknown', $this->rows()[0]['status'] );
	}

	public function test_credentials_are_never_stored() {
		wp_mail( 'ann@lab.test', 'Hi', 'x' );
		wp_mail( 'connect@lab.test', 'Hi', 'x' );

		$text = wp_json_encode( $this->rows() ) . wp_json_encode( wp_load_alloptions() );
		$this->assertStringNotContainsString( 'LAB-USER-MARKER', $text );
		$this->assertStringNotContainsString( 'LAB-PASS-MARKER', $text );
	}

	public function test_the_lab_sees_the_same_arguments_with_and_without_our_hooks() {
		wp_mail( 'ann@lab.test', 'Hi', 'x', array( 'Cc: cy@lab.test' ) );
		$with = perfmail_lab_sent()[0]['args'];

		perfmail_lab_reset();
		remove_filter( 'wp_mail', array( Capture::class, 'on_wp_mail' ), PHP_INT_MAX );
		wp_mail( 'ann@lab.test', 'Hi', 'x', array( 'Cc: cy@lab.test' ) );
		$without = perfmail_lab_sent()[0]['args'];
		Capture::register();

		$this->assertSame( $without, $with );
	}

	public function test_result_action_runs_for_sent_and_failed_but_not_unknown() {
		$seen = array();
		add_action(
			'perfmail_result',
			static function ( $id, $status, $record ) use ( &$seen ) {
				$seen[] = array( $id, $status, $record );
			},
			10,
			3
		);

		wp_mail( 'ann@lab.test', 'Fine', 'x' );
		wp_mail( 'connect@lab.test', 'Bad', 'x' );
		$args = apply_filters( 'wp_mail', array( 'to' => 'ann@lab.test', 'subject' => 'Lost', 'message' => 'x', 'headers' => '', 'attachments' => array() ) );
		apply_filters( 'pre_wp_mail', null, $args );

		$this->assertCount( 2, $seen );
		$this->assertSame( 'sent', $seen[0][1] );
		$this->assertSame( 'failed', $seen[1][1] );
		$this->assertSame( array( 'to' => array( 'ann@lab.test' ), 'cc' => array(), 'bcc' => array() ), $seen[0][2]['recipients'] );
		$this->assertArrayNotHasKey( 'body', $seen[0][2] );
		$this->assertSame( 'Bad', $seen[1][2]['subject'] );
	}
}
