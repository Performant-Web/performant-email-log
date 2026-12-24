<?php
/**
 * The status header's main line (SPEC §8 F10).
 *
 * @package Performant\EmailLog
 */

namespace Performant\EmailLog\Tests;

use Performant\EmailLog\LogQuery;

use Performant\EmailLog\Admin\Screen;
use Performant\EmailLog\Lifecycle;
use Performant\EmailLog\Status;

/**
 * Covers src/Status.php and LogQuery::counts_since().
 */
class StatusTest extends LabTestCase {

	public function set_up() {
		parent::set_up();
		remove_filter( 'query', array( $this, '_create_temporary_tables' ) );
		remove_filter( 'query', array( $this, '_drop_temporary_tables' ) );
		$this->drop();
		Lifecycle::activate( false );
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

	/**
	 * Insert rows.
	 *
	 * @param string $status Result.
	 * @param int    $n      How many.
	 * @param int    $age    Seconds old.
	 * @param string $origin Origin.
	 */
	private function add( string $status, int $n, int $age = 60, string $origin = 'site' ): void {
		global $wpdb;
		for ( $i = 0; $i < $n; $i++ ) {
			$wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
				Lifecycle::table(),
				array(
					'created'    => gmdate( 'Y-m-d H:i:s', time() - $age ),
					'status'     => $status,
					'origin'     => $origin,
					'recipients' => '{}',
					'addresses'  => 'a@lab.test',
					'subject'    => 'Hi',
				)
			);
		}
	}

	public function test_amber_when_some_failed() {
		$this->add( 'sent', 3 );
		$this->add( 'failed', 1 );
		$line = Status::main_line();
		$this->assertSame( 'amber', $line['colour'] );
		$this->assertSame( '1 of 4 emails failed in the last 24 hours.', $line['text'] );
		$this->assertStringContainsString( 'status=failed', $line['link'] );
	}

	public function test_red_when_all_failed_and_the_higher_line_wins() {
		$this->add( 'failed', 2 );
		$this->add( 'unknown', 1 );
		$line = Status::main_line();
		$this->assertSame( 'red', $line['colour'] );
		$this->assertSame( 'No email was sent in the last 24 hours: all 2 failed.', $line['text'] );
		$this->assertNotNull( $line['link'] );
	}

	public function test_amber_when_only_no_result() {
		$this->add( 'unknown', 2 );
		$line = Status::main_line();
		$this->assertSame( 'amber', $line['colour'] );
		$this->assertStringStartsWith( '2 emails in the last 24 hours ended with no result. The request ended before WordPress reported a result.', $line['text'] );
	}

	public function test_green() {
		$this->add( 'sent', 3 );
		$line = Status::main_line();
		$this->assertSame( 'green', $line['colour'] );
		$this->assertSame( '3 emails sent in the last 24 hours, none failed.', $line['text'] );
	}

	public function test_green_with_no_result_note() {
		$this->add( 'sent', 3 );
		$this->add( 'unknown', 1 );
		$this->assertSame( '3 emails sent in the last 24 hours, none failed. 1 ended with no result.', Status::main_line()['text'] );
	}

	public function test_grey_with_old_rows_only() {
		$this->add( 'failed', 2, 2 * DAY_IN_SECONDS );
		$line = Status::main_line();
		$this->assertSame( 'grey', $line['colour'] );
		$this->assertSame( 'No email was sent in the last 24 hours.', $line['text'] );
	}

	public function test_grey_empty_state_without_rows() {
		$line = Status::main_line();
		$this->assertSame( 'grey', $line['colour'] );
		$this->assertStringStartsWith( 'No email logged yet.', $line['text'] );
	}

	public function test_alert_rows_are_not_counted() {
		$this->add( 'failed', 2, 60, 'alert' );
		$this->assertSame( 'grey', Status::main_line()['colour'] );
	}

	public function test_red_with_the_database_error_when_the_table_cannot_be_made() {
		global $wpdb;
		$this->enable_lab( 'Perfmail_Lab_Nocreate' );
		$wpdb->suppress_errors( true );
		$this->drop();
		$error = Lifecycle::ensure_table();
		$this->assertNotNull( $error );
		$line = Status::main_line( $error );
		$this->assertSame( 'red', $line['colour'] );
		$this->assertSame( "The plugin's table could not be created: " . $error, $line['text'] );
	}

	public function test_header_is_a_native_notice_with_the_colour_in_words() {
		$this->add( 'sent', 1 );
		$html = Status::header();
		$this->assertStringContainsString( 'notice notice-success inline', $html );
		$this->assertStringContainsString( 'data-perfmail-notice', $html );
		$this->assertStringContainsString( 'Status: OK', $html );
	}

	public function test_the_screen_with_the_header_stays_within_the_query_budget() {
		global $wpdb;
		// Requiring the fixture inserts its 40 rows into the log table; the render must see them.
		$rows = require dirname( __DIR__ ) . '/fixtures/emails.php';
		$this->assertCount( 40, $rows );
		$stored = (int) $wpdb->get_var( 'SELECT COUNT(*) FROM ' . Lifecycle::table() ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.DirectDatabaseQuery
		$this->assertSame( 40, $stored );
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		// The test database has no salt options yet; WordPress creates them on the first nonce.
		// That one-time setup is not ours, so it runs before the count starts.
		wp_create_nonce( 'perfmail_budget' );
		$_GET['tab'] = 'log';
		$before      = $wpdb->num_queries;
		ob_start();
		Screen::render();
		$html = (string) ob_get_clean();
		unset( $_GET['tab'] );
		$this->assertLessThanOrEqual( 8, $wpdb->num_queries - $before );
		$this->assertStringContainsString( 'data-perfmail-notice', $html );
		// The list body must hold at least one row, so the test fails if the list stops rendering.
		$body = strpos( $html, 'id="the-list"' );
		$this->assertNotFalse( $body );
		$this->assertGreaterThan( 0, substr_count( substr( $html, $body ), '<tr' ) );
	}
}
