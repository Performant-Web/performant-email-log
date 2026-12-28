<?php
/**
 * The test email and POST /test (SPEC §8 F5).
 *
 * @package Performant\EmailLog
 */

namespace Performant\EmailLog\Tests;

use Performant\EmailLog\Capture;
use Performant\EmailLog\Lifecycle;
use Performant\EmailLog\LogQuery;
use WP_REST_Request;

/**
 * Covers src/TestEmail.php and Rest::test().
 */
class TestEmailTest extends LabTestCase {

	public function set_up() {
		parent::set_up();
		// CREATE/DROP TABLE commit implicitly: run without temporary-table rewriting.
		remove_filter( 'query', array( $this, '_create_temporary_tables' ) );
		remove_filter( 'query', array( $this, '_drop_temporary_tables' ) );
		$this->drop();
		Lifecycle::activate( false );
		Capture::reset();
		do_action( 'rest_api_init' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WordPress's own hook.
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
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

	private function post( string $to ) {
		$request = new WP_REST_Request( 'POST', '/performant-email-log/v1/test' );
		$request->set_header( 'content-type', 'application/json' );
		$request->set_body( (string) wp_json_encode( array( 'to' => $to ) ) );
		return rest_get_server()->dispatch( $request );
	}

	public function test_a_test_to_the_owner_is_sent_once_and_logged(): void {
		$response = $this->post( 'owner@lab.test' );
		$data     = $response->get_data();
		$this->assertSame( 200, $response->get_status() );
		$this->assertCount( 1, perfmail_lab_sent() );
		$rows = LogQuery::list( array(), 1, 10 );
		$this->assertCount( 1, $rows );
		$this->assertSame( 'test', LogQuery::find( (int) $rows[0]['id'] )['origin'] );
		$this->assertSame( 'sent', $rows[0]['status'] );
		$this->assertTrue( $data['logged'] );
		$this->assertSame( (int) $rows[0]['id'], $data['id'] );
		$this->assertStringContainsString( "That doesn't prove it arrived.", $data['message'] );
		$this->assertStringContainsString( 'Check that inbox, and its spam folder.', $data['message'] );
	}

	public function test_a_failing_address_shows_the_cause_and_fix(): void {
		$data = $this->post( 'connect@lab.test' )->get_data();
		$rows = LogQuery::list( array(), 1, 10 );
		$this->assertSame( 'failed', $rows[0]['status'] );
		$this->assertSame( 'connect', $rows[0]['cause'] );
		$this->assertSame( 'failed', $data['status'] );
		$cause = \Performant\EmailLog\Causes::get( 'connect' );
		$this->assertStringContainsString( $cause['label'], $data['message'] );
		$this->assertStringContainsString( $cause['fix'], $data['message'] );
		$this->assertStringContainsString( (string) $data['error'], $data['message'] );
	}

	public function test_a_bad_address_is_400_and_sends_nothing(): void {
		foreach ( array( 'not-an-address', '', str_repeat( 'a', 250 ) . '@lab.test' ) as $to ) {
			$response = $this->post( $to );
			$this->assertSame( 400, $response->get_status() );
			$this->assertSame( 'perfmail_bad_address', $response->get_data()['code'] );
			$this->assertSame( 'to', $response->get_data()['data']['field'] );
		}
		$this->assertCount( 0, perfmail_lab_sent() );
		$this->assertSame( 0, LogQuery::count( array() ) );
	}

	public function test_a_hostile_to_is_400_and_sends_nothing(): void {
		foreach ( array( array( 'owner@lab.test' ), '<script>', str_repeat( 'a', 255 ) ) as $to ) {
			$request = new WP_REST_Request( 'POST', '/performant-email-log/v1/test' );
			$request->set_header( 'content-type', 'application/json' );
			$request->set_body( (string) wp_json_encode( array( 'to' => $to ) ) );
			$response = rest_get_server()->dispatch( $request );
			$this->assertSame( 400, $response->get_status() );
			$this->assertSame( 'perfmail_bad_address', $response->get_data()['code'] );
		}
		$this->assertCount( 0, perfmail_lab_sent() );
		$this->assertSame( 0, LogQuery::count( array() ) );
	}

	public function test_without_the_table_the_answer_says_it_was_not_logged(): void {
		global $wpdb;
		$this->enable_lab( 'Perfmail_Lab_Nocreate' );
		$wpdb->suppress_errors( true );
		$this->drop();
		$data = $this->post( 'owner@lab.test' )->get_data();
		$this->assertCount( 1, perfmail_lab_sent() );
		$this->assertFalse( $data['logged'] );
		$this->assertTrue( $data['wp_mail'] );
		$this->assertSame( 'WordPress reported success. This email could not be logged.', $data['message'] );
	}

	public function test_a_subscriber_gets_403_and_a_visitor_401(): void {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'subscriber' ) ) );
		$this->assertSame( 403, $this->post( 'owner@lab.test' )->get_status() );
		wp_set_current_user( 0 );
		$this->assertSame( 401, $this->post( 'owner@lab.test' )->get_status() );
		$this->assertCount( 0, perfmail_lab_sent() );
	}
}
