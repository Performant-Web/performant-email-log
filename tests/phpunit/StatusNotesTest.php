<?php
/**
 * The status header's notes (SPEC §8 F10): our write error, the alert's error and a replaced wp_mail().
 *
 * @package Performant\EmailLog
 */

namespace Performant\EmailLog\Tests;

use Performant\EmailLog\LogQuery;

use Performant\EmailLog\Admin\Screen;
use Performant\EmailLog\Lifecycle;
use Performant\EmailLog\Status;

/**
 * Covers Status::notes(), the amber rule and LogQuery::newest_created().
 */
class StatusNotesTest extends LabTestCase {

	/**
	 * A plugin folder made for a test, removed afterwards.
	 *
	 * @var string
	 */
	private string $folder = '';

	public function set_up() {
		parent::set_up();
		remove_filter( 'query', array( $this, '_create_temporary_tables' ) );
		remove_filter( 'query', array( $this, '_drop_temporary_tables' ) );
		$this->drop();
		delete_option( 'perfmail_state' );
		Lifecycle::activate( false );
	}

	public function tear_down() {
		if ( '' !== $this->folder ) {
			array_map( 'wp_delete_file', (array) glob( $this->folder . '/*' ) );
			rmdir( $this->folder ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_rmdir -- Test fixture.
			wp_cache_delete( 'plugins', 'plugins' );
		}
		$this->drop();
		delete_option( 'perfmail_state' );
		delete_option( 'perfmail_settings' );
		parent::tear_down();
	}

	private function drop(): void {
		global $wpdb;
		$wpdb->query( 'DROP TABLE IF EXISTS ' . Lifecycle::table() ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.DirectDatabaseQuery
		delete_option( 'perfmail_db_version' );
	}

	private function add( string $status, int $n, int $age = 60 ): void {
		global $wpdb;
		for ( $i = 0; $i < $n; $i++ ) {
			$wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
				Lifecycle::table(),
				array(
					'created'    => gmdate( 'Y-m-d H:i:s', time() - $age ),
					'status'     => $status,
					'origin'     => 'site',
					'recipients' => '{}',
					'addresses'  => 'a@lab.test',
					'subject'    => 'Hi',
				)
			);
		}
	}

	private function store_error( string $text, int $age = 0 ): void {
		update_option(
			'perfmail_state',
			array(
				'last_error'      => $text,
				'last_error_time' => time() - $age,
			),
			false
		);
	}

	public function test_the_write_error_shows_until_a_newer_email_is_logged() {
		$this->store_error( 'Disk full' );
		$notes = Status::notes();
		$this->assertSame( 'The last email could not be logged: Disk full', $notes[0]['text'] );

		$this->add( 'sent', 1, 0 );
		$this->store_error( 'Disk full', 30 );
		$this->assertSame( array(), Status::notes() );
	}

	public function test_the_replaced_mail_function_note_names_the_plugin() {
		$this->folder = WP_PLUGIN_DIR . '/lab-mailer';
		mkdir( $this->folder ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_mkdir -- Test fixture.
		$file = $this->folder . '/lab-mailer.php';
		copy( dirname( __DIR__ ) . '/lab/plugins/lab-mailer/lab-mailer.php', $file );
		wp_cache_delete( 'plugins', 'plugins' );

		$notes = Status::notes( $file );
		$this->assertSame( "Another plugin (Lab Mailer) replaces WordPress's mail function. Emails it sends may not appear here.", $notes[0]['text'] );
		$this->assertSame( array(), Status::notes( ABSPATH . 'wp-includes/pluggable.php' ) );
		$this->assertSame( ABSPATH . 'wp-includes/pluggable.php', Status::mail_function_file() );
	}

	public function test_green_with_a_note_is_amber_with_the_green_text() {
		$this->add( 'sent', 3 );
		$this->store_error( 'Disk full', -5 );
		$html = Status::header();
		$this->assertStringContainsString( 'data-perfmail-notice="amber"', $html );
		$this->assertStringContainsString( '3 emails sent in the last 24 hours, none failed.', $html );
		$this->assertStringContainsString( 'The last email could not be logged: Disk full', $html );
	}

	public function test_red_keeps_its_colour_with_the_note_under_it() {
		$this->add( 'failed', 2, 600 );
		$this->store_error( 'Disk full' );
		$html = Status::header();
		$this->assertStringContainsString( 'data-perfmail-notice="red"', $html );
		$this->assertStringContainsString( 'all 2 failed', $html );
		$this->assertStringContainsString( 'The last email could not be logged: Disk full', $html );
	}

	public function test_the_error_is_escaped() {
		$this->store_error( '<b>x</b>' );
		$this->assertStringContainsString( '&lt;b&gt;x&lt;/b&gt;', Status::header() );
	}

	public function test_the_alert_error_note_is_under_a_red_header() {
		$this->add( 'failed', 2, 600 );
		$this->alert_error( 'Could not connect' );
		$html = Status::header( null );
		$this->assertStringContainsString( 'data-perfmail-notice="red"', $html );
		$this->assertStringContainsString( 'all 2 failed', $html );
		$this->assertStringContainsString( 'The alert email to owner@lab.test could not be sent: Could not connect. Failed emails still show on this screen.', $html );
	}

	public function test_the_alert_error_note_turns_green_amber() {
		$this->add( 'sent', 3 );
		$this->alert_error( '<b>x</b>' );
		$html = Status::header();
		$this->assertStringContainsString( 'data-perfmail-notice="amber"', $html );
		$this->assertStringContainsString( '3 emails sent in the last 24 hours, none failed.', $html );
		$this->assertStringContainsString( 'could not be sent: &lt;b&gt;x&lt;/b&gt;.', $html );
	}

	public function test_the_alert_note_comes_after_the_write_error() {
		$this->store_error( 'Disk full' );
		$this->alert_error( 'Could not connect' );
		$notes = Status::notes( ABSPATH . 'wp-includes/pluggable.php' );
		$this->assertSame( array( 'write_error', 'alert_error' ), array_column( $notes, 'key' ) );
	}

	private function alert_error( string $error ): void {
		update_option(
			'perfmail_settings',
			array(
				'alert_email'   => true,
				'alert_address' => 'owner@lab.test',
			),
			true
		);
		$state                = get_option( 'perfmail_state', array() );
		$state['alert_error'] = $error;
		update_option( 'perfmail_state', $state, false );
	}

	public function test_the_screen_with_the_notes_stays_within_the_query_budget() {
		global $wpdb;
		$this->store_error( 'Disk full' );
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$_GET['tab'] = 'log';
		$before      = $wpdb->num_queries;
		ob_start();
		Screen::render();
		$html = (string) ob_get_clean();
		unset( $_GET['tab'] );
		$this->assertLessThanOrEqual( 8, $wpdb->num_queries - $before );
		$this->assertStringContainsString( 'could not be logged', $html );
	}
}
