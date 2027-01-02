<?php
/**
 * The mail lab (SPEC §12) does what it says.
 *
 * @package Performant\EmailLog
 */

namespace Performant\EmailLog\Tests;

/**
 * Covers tests/lab.
 */
class MailLabTest extends LabTestCase {

	public function test_an_ordinary_email_succeeds_and_is_recorded() {
		$result = wp_mail( 'ok@lab.test', 'Hi', 'x', array( 'Cc: Cy <cy@lab.test>' ) );

		$this->assertTrue( $result );
		$sent = perfmail_lab_sent();
		$this->assertCount( 1, $sent );
		$this->assertSame( 'text/plain', $sent[0]['content_type'] );
		$this->assertSame( 'cy@lab.test', $sent[0]['cc'][0][0] );
		$this->assertSame( 'Hi', $sent[0]['args']['subject'] );
		$this->assertSame( 'ok@lab.test', $sent[0]['to'][0][0] );
	}

	public function test_the_credential_markers_are_set() {
		wp_mail( 'ok@lab.test', 'Hi', 'x' );
		$this->assertSame( 'LAB-USER-MARKER', $GLOBALS['phpmailer']->Username );
		$this->assertSame( 'LAB-PASS-MARKER', $GLOBALS['phpmailer']->Password );
	}

	/**
	 * Each failing address makes wp_mail() fail.
	 *
	 * @dataProvider failing_addresses
	 * @param string $address The address.
	 */
	public function test_each_failing_address_fails_with_a_message( string $address ) {
		list( $result, $messages ) = $this->send( $address );

		$this->assertFalse( $result );
		$this->assertCount( 1, $messages );
		$this->assertNotSame( '', $messages[0] );
	}

	public function failing_addresses(): array {
		return array(
			'connect' => array( 'connect@lab.test' ),
			'auth'    => array( 'auth@lab.test' ),
			'mailfn'  => array( 'mailfn@lab.test' ),
			'from'    => array( 'from@lab.test' ),
			'badrcpt' => array( 'badrcpt@lab.test' ),
		);
	}

	public function test_takeover_with_false_stops_the_email_and_records_nothing() {
		$this->enable_lab( 'Perfmail_Lab_Takeover' );
		update_option( 'perfmail_lab_takeover', false );

		$this->assertFalse( wp_mail( 'ok@lab.test', 'Hi', 'x' ) );
		$this->assertSame( array(), perfmail_lab_sent() );
	}

	public function test_nested_sends_one_further_email() {
		$this->enable_lab( 'Perfmail_Lab_Nested' );

		$this->send( 'connect@lab.test' );

		$subjects = wp_list_pluck( wp_list_pluck( perfmail_lab_sent(), 'args' ), 'subject' );
		$this->assertSame( array( 'Hi', 'double: inner' ), $subjects );
	}

	public function test_double_fires_its_own_failure_and_returns_false() {
		$this->enable_lab( 'Perfmail_Lab_Double' );

		list( $result, $messages ) = $this->send( 'ok@lab.test', 'double: one' );

		$this->assertFalse( $result );
		$this->assertSame( array( 'lab-double error' ), $messages );
	}

	public function test_nocreate_breaks_our_create_table() {
		global $wpdb;
		$this->enable_lab( 'Perfmail_Lab_Nocreate' );
		$wpdb->suppress_errors( true );

		$this->assertFalse( $wpdb->query( "CREATE TABLE {$wpdb->prefix}perfmail_log (id int)" ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
	}

	public function test_each_lab_plugin_is_off_after_disable() {
		global $wpdb;
		foreach ( array( 'Perfmail_Lab_Takeover', 'Perfmail_Lab_Nested', 'Perfmail_Lab_Double', 'Perfmail_Lab_Nocreate' ) as $lab_class ) {
			$lab_class::enable();
			$lab_class::disable();
		}
		update_option( 'perfmail_lab_takeover', false );

		list( $result, $messages ) = $this->send( 'ok@lab.test', 'double: one' );
		$this->assertTrue( $result );
		$this->assertSame( array(), $messages );

		$this->send( 'connect@lab.test' );
		$this->assertCount( 2, perfmail_lab_sent(), 'No nested email.' );

		// The emails above made Capture set the site up (no version option here): drop its table first.
		$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}perfmail_log" ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.DirectDatabaseQuery
		$wpdb->suppress_errors( true );
		$wpdb->query( "CREATE TABLE {$wpdb->prefix}perfmail_log (id int)" ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		$this->assertSame( '', $wpdb->last_error );
		$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}perfmail_log" ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.DirectDatabaseQuery
	}

	public function test_the_lab_postsend_is_the_only_send_path() {
		wp_mail( 'ok@lab.test', 'Hi', 'x' );

		$this->assertInstanceOf( 'Perfmail_Lab_Mailer', $GLOBALS['phpmailer'] );
		$this->assertSame( 'Perfmail_Lab_Mailer', perfmail_accessible( new \ReflectionMethod( $GLOBALS['phpmailer'], 'postSend' ) )->class );
		$this->assertSame( 'mail', $GLOBALS['phpmailer']->Mailer );
	}
}
