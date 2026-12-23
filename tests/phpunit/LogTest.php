<?php
/**
 * Log: insert a row, save its result, read it back (SPEC §8 F1, §10).
 *
 * @package Performant\EmailLog
 */

namespace Performant\EmailLog\Tests;

use Performant\EmailLog\Lifecycle;
use Performant\EmailLog\Log;
use Performant\EmailLog\LogQuery;
use WP_UnitTestCase;

/**
 * Covers src/Log.php.
 */
class LogTest extends WP_UnitTestCase {

	public function set_up() {
		parent::set_up();
		// CREATE/DROP TABLE commit implicitly: run without temporary-table rewriting.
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
	 * The columns Message::columns() gives for a one-recipient email.
	 *
	 * @return array<string, string>
	 */
	private function columns(): array {
		return array(
			'recipients'   => '{"to":["ann@lab.test"],"cc":[],"bcc":[]}',
			'addresses'    => ' ann@lab.test ',
			'subject'      => 'Hello',
			'from_email'   => 'shop@lab.test',
			'content_type' => 'text/plain',
			'source'       => 'core',
			'origin'       => 'site',
		);
	}

	/**
	 * The raw stored row.
	 *
	 * @param int $id Row id.
	 * @return array<string, mixed>
	 */
	private function stored( int $id ): array {
		global $wpdb;
		return $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . Lifecycle::table() . ' WHERE id = %d', $id ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.DirectDatabaseQuery
	}

	public function test_insert_adds_an_unknown_row_with_the_given_columns() {
		$id = Log::insert( $this->columns() );

		$this->assertIsInt( $id );
		$row = $this->stored( $id );
		$this->assertSame( 'unknown', $row['status'] );
		$this->assertSame( 'Hello', $row['subject'] );
		$this->assertSame( 'shop@lab.test', $row['from_email'] );
		$this->assertSame( ' ann@lab.test ', $row['addresses'] );
		$this->assertLessThanOrEqual( 2, abs( strtotime( $row['created'] . ' UTC' ) - time() ) );
		$this->assertSame( '', Log::last_error() );
	}

	public function test_insert_is_exactly_one_query() {
		global $wpdb;
		$before = $wpdb->num_queries;
		Log::insert( $this->columns() );
		$this->assertSame( 1, $wpdb->num_queries - $before );
	}

	public function test_set_result_sent_is_one_update() {
		global $wpdb;
		$id     = Log::insert( $this->columns() );
		$before = $wpdb->num_queries;

		$this->assertTrue(
			Log::set_result(
				$id,
				array(
					'status' => 'sent',
					'mailer' => 'mail',
				)
			)
		);

		$this->assertSame( 1, $wpdb->num_queries - $before );
		$row = $this->stored( $id );
		$this->assertSame( 'sent', $row['status'] );
		$this->assertSame( 'mail', $row['mailer'] );
	}

	public function test_set_result_failed_stores_error_and_cause_in_one_update() {
		global $wpdb;
		$id     = Log::insert( $this->columns() );
		$before = $wpdb->num_queries;

		$this->assertTrue(
			Log::set_result(
				$id,
				array(
					'status' => 'failed',
					'cause'  => 'smtp',
					'error'  => 'Could not connect',
				)
			)
		);

		$this->assertSame( 1, $wpdb->num_queries - $before );
		$row = $this->stored( $id );
		$this->assertSame( 'failed', $row['status'] );
		$this->assertSame( 'smtp', $row['cause'] );
		$this->assertSame( 'Could not connect', $row['error'] );
	}

	public function test_set_result_drops_keys_it_does_not_own() {
		$id = Log::insert( $this->columns() );

		Log::set_result(
			$id,
			array(
				'status'  => 'sent',
				'body'    => 'changed',
				'subject' => 'Changed',
				'bogus'   => 1,
			)
		);

		$row = $this->stored( $id );
		$this->assertSame( 'sent', $row['status'] );
		$this->assertNull( $row['body'] );
		$this->assertSame( 'Hello', $row['subject'] );
	}

	public function test_get_returns_the_row_without_addresses_body_or_headers() {
		$columns                = $this->columns();
		$columns['attachments'] = '["report.pdf"]';
		$id                     = Log::insert( $columns );

		$record = LogQuery::get( $id );

		$this->assertSame( $id, (int) $record['id'] );
		$this->assertSame( 'unknown', $record['status'] );
		$this->assertSame( 'Hello', $record['subject'] );
		$this->assertSame(
			array(
				'to'  => array( 'ann@lab.test' ),
				'cc'  => array(),
				'bcc' => array(),
			),
			$record['recipients']
		);
		$this->assertSame( array( 'report.pdf' ), $record['attachments'] );
		$this->assertArrayNotHasKey( 'addresses', $record );
		$this->assertArrayNotHasKey( 'body', $record );
		$this->assertArrayNotHasKey( 'headers', $record );
	}

	public function test_insert_writes_explicit_nulls_as_null() {
		$columns                = $this->columns();
		$columns['from_email']  = null;
		$columns['attachments'] = null;

		$id = Log::insert( $columns );

		$row = $this->stored( $id );
		$this->assertNull( $row['from_email'] );
		$this->assertNull( $row['attachments'] );
		$this->assertSame( array(), LogQuery::get( $id )['attachments'] );
	}

	public function test_get_of_a_missing_id_is_null() {
		$this->assertNull( LogQuery::get( 999999 ) );
	}

	public function test_insert_with_the_table_dropped_returns_null_and_prints_nothing() {
		global $wpdb;
		$this->drop();
		$show     = $wpdb->show_errors;
		$suppress = $wpdb->suppress_errors;
		$wpdb->show_errors( true );
		$wpdb->suppress_errors( false );
		$this->expectOutputString( '' );

		$this->assertNull( Log::insert( $this->columns() ) );

		$this->assertNotSame( '', Log::last_error() );
		$this->assertTrue( $wpdb->show_errors );
		$this->assertFalse( $wpdb->suppress_errors );
		$wpdb->show_errors( $show );
		$wpdb->suppress_errors( $suppress );
	}

	public function test_set_result_with_the_table_dropped_returns_false_and_prints_nothing() {
		global $wpdb;
		$id = Log::insert( $this->columns() );
		$this->drop();
		$show     = $wpdb->show_errors;
		$suppress = $wpdb->suppress_errors;
		$wpdb->show_errors( true );
		$wpdb->suppress_errors( false );
		$this->expectOutputString( '' );

		$this->assertFalse( Log::set_result( $id, array( 'status' => 'sent' ) ) );

		$this->assertNotSame( '', Log::last_error() );
		$this->assertTrue( $wpdb->show_errors );
		$this->assertFalse( $wpdb->suppress_errors );
		$wpdb->show_errors( $show );
		$wpdb->suppress_errors( $suppress );
	}

	public function test_last_error_is_empty_after_a_success() {
		Log::insert( $this->columns() );
		$this->assertSame( '', Log::last_error() );
	}
}
