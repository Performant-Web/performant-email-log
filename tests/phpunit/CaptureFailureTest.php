<?php
/**
 * Capture: an error of ours never stops or changes an email (SPEC Must never 1, F1 "When our own write fails").
 *
 * @package Performant\EmailLog
 */

// These tests drive WordPress's own mail hooks directly.
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound, WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound

namespace Performant\EmailLog\Tests;

use Performant\EmailLog\Capture;
use Performant\EmailLog\Lifecycle;

/**
 * Covers the catch-all in src/Capture.php.
 */
class CaptureFailureTest extends LabTestCase {

	public function set_up() {
		parent::set_up();
		// CREATE/DROP TABLE commit implicitly: run without temporary-table rewriting.
		remove_filter( 'query', array( $this, '_create_temporary_tables' ) );
		remove_filter( 'query', array( $this, '_drop_temporary_tables' ) );
		$this->drop();
		Lifecycle::activate( false );
		delete_option( 'perfmail_state' );
		Capture::reset();
	}

	public function tear_down() {
		remove_all_filters( 'perfmail_record' );
		remove_all_filters( 'pre_update_option_perfmail_state' );
		remove_all_filters( 'query' );
		remove_all_actions( 'perfmail_result' );
		Capture::reset();
		$this->drop();
		delete_option( 'perfmail_state' );
		parent::tear_down();
	}

	private function drop(): void {
		global $wpdb;
		$wpdb->query( 'DROP TABLE IF EXISTS ' . Lifecycle::table() ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.DirectDatabaseQuery
		delete_option( 'perfmail_db_version' );
	}

	private function hooks( bool $on ): void {
		$map = array(
			'wp_mail'           => 'on_wp_mail',
			'pre_wp_mail'       => 'on_pre_wp_mail',
			'phpmailer_init'    => 'on_phpmailer_init',
			'wp_mail_succeeded' => 'on_succeeded',
			'wp_mail_failed'    => 'on_failed',
		);
		foreach ( $map as $hook => $method ) {
			remove_filter( $hook, array( Capture::class, $method ), PHP_INT_MAX );
		}
		if ( $on ) {
			Capture::register();
		}
	}

	/**
	 * One email, with the lab's view of it.
	 *
	 * @return array{0: mixed, 1: array<string, mixed>}
	 */
	private function mail(): array {
		perfmail_lab_reset();
		$result = wp_mail( array( 'a@lab.test' ), 'Hi', 'x', array( 'Cc: c@lab.test', 'Bcc: b@lab.test', 'Content-Type: text/html' ) );
		$sent   = perfmail_lab_sent();
		$this->assertCount( 1, $sent );
		unset( $sent[0]['args']['headers'] );
		return array( $result, $sent[0] );
	}

	private function baseline(): array {
		$this->hooks( false );
		$baseline = $this->mail();
		$this->hooks( true );
		return $baseline;
	}

	private function state(): array {
		wp_cache_delete( 'perfmail_state', 'options' );
		wp_cache_delete( 'alloptions', 'options' );
		$state = get_option( 'perfmail_state' );
		return is_array( $state ) ? $state : array();
	}

	private function assert_unchanged_and_recorded( array $baseline ): void {
		$this->expectOutputString( '' );
		$got = $this->mail();
		$this->assertSame( $baseline[0], $got[0] );
		$this->assertEquals( $baseline[1], $got[1] );
		$state = $this->state();
		$this->assertNotEmpty( $state['last_error'] );
		$this->assertGreaterThan( 0, $state['last_error_time'] );
	}

	private function thrower(): \Closure {
		return static function () {
			throw new \RuntimeException( 'boom' );
		};
	}

	public function test_table_dropped() {
		global $wpdb;
		$baseline = $this->baseline();
		$wpdb->query( 'DROP TABLE ' . Lifecycle::table() ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.DirectDatabaseQuery
		$this->assert_unchanged_and_recorded( $baseline );
	}

	public function test_exception_in_wp_mail_callback() {
		$baseline = $this->baseline();
		add_filter( 'perfmail_record', $this->thrower() );
		$this->assert_unchanged_and_recorded( $baseline );
		$this->assertStringContainsString( 'RuntimeException: boom', $this->state()['last_error'] );
	}

	public function test_exception_in_pre_wp_mail_callback() {
		Capture::on_wp_mail( array( 'to' => 'a@lab.test', 'subject' => 'Hi' ) );
		add_action( 'perfmail_result', $this->thrower() );
		$this->assertTrue( Capture::on_pre_wp_mail( true ) );
		$this->assertStringContainsString( 'boom', $this->state()['last_error'] );
	}

	public function test_exception_in_phpmailer_init_callback() {
		$mailer = new class() {
			public function __isset( $name ) {
				throw new \RuntimeException( 'boom' );
			}
		};
		Capture::on_wp_mail( array( 'to' => 'a@lab.test', 'subject' => 'Hi' ) );
		Capture::on_phpmailer_init( $mailer );
		$this->assertStringContainsString( 'boom', $this->state()['last_error'] );
	}

	public function test_exception_in_succeeded_callback() {
		Capture::on_wp_mail( array( 'to' => 'a@lab.test', 'subject' => 'Hi' ) );
		add_action( 'perfmail_result', $this->thrower() );
		Capture::on_succeeded( array( 'subject' => 'Hi' ) );
		$this->assertStringContainsString( 'boom', $this->state()['last_error'] );
	}

	public function test_exception_in_failed_callback() {
		$error = new class( 'x', 'bad' ) extends \WP_Error {
			public function get_error_message( $code = '' ) {
				throw new \RuntimeException( 'boom' );
			}
		};
		Capture::on_wp_mail( array( 'to' => 'a@lab.test', 'subject' => 'Hi' ) );
		Capture::on_failed( $error );
		$this->assertStringContainsString( 'boom', $this->state()['last_error'] );
	}

	public function test_database_error_on_insert() {
		$baseline = $this->baseline();
		add_filter( 'query', fn( $sql ) => 0 === strpos( $sql, 'INSERT INTO' ) && false !== strpos( $sql, 'perfmail_log' ) ? 'INSERT BROKEN' : $sql );
		$this->assert_unchanged_and_recorded( $baseline );
	}

	public function test_database_error_on_update() {
		$baseline = $this->baseline();
		add_filter( 'query', fn( $sql ) => 0 === strpos( $sql, 'UPDATE' ) && false !== strpos( $sql, 'perfmail_log' ) ? 'UPDATE BROKEN' : $sql );
		$this->assert_unchanged_and_recorded( $baseline );
	}

	public function test_error_is_written_once_per_request() {
		// Count every attempt to write the state option, before WordPress compares values.
		$writes = 0;
		add_filter(
			'pre_update_option_perfmail_state',
			static function ( $value ) use ( &$writes ) {
				++$writes;
				return $value;
			}
		);
		add_filter( 'perfmail_record', $this->thrower() );

		wp_mail( 'a@lab.test', 'One', 'x' );
		$this->assertSame( 1, $writes );

		// Same request: a second failure must not write again, so the option stays absent.
		delete_option( 'perfmail_state' );
		wp_mail( 'b@lab.test', 'Two', 'x' );
		$this->assertSame( 1, $writes );
		$this->assertSame( array(), $this->state() );

		// A new request (Capture::reset) may write once more.
		Capture::reset();
		wp_mail( 'c@lab.test', 'Three', 'x' );
		$this->assertSame( 2, $writes );
		$this->assertNotEmpty( $this->state()['last_error'] );
	}

	public function test_missing_site_is_set_up_before_the_insert() {
		$this->drop();
		$this->assertFalse( get_option( 'perfmail_db_version', false ) );
		wp_mail( 'a@lab.test', 'Hi', 'x' );
		global $wpdb;
		$this->assertSame( Lifecycle::DB_VERSION, get_option( 'perfmail_db_version' ) );
		$this->assertSame( 1, (int) $wpdb->get_var( 'SELECT COUNT(*) FROM ' . Lifecycle::table() ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.DirectDatabaseQuery
	}

	public function test_no_error_leaves_state_alone_and_costs_two_queries() {
		$ours = array();
		add_filter(
			'query',
			static function ( $sql ) use ( &$ours ) {
				if ( false !== strpos( (string) $sql, 'perfmail_' ) ) {
					$ours[] = $sql;
				}
				return $sql;
			}
		);
		wp_mail( 'a@lab.test', 'Hi', 'x' );
		$this->assertCount( 2, $ours );
		$this->assertSame( array(), $this->state() );
	}
}
