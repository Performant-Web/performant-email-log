<?php
/**
 * Causes: a cause, a fix and the error for every failure (SPEC §8 F2).
 *
 * @package Performant\EmailLog
 */

namespace Performant\EmailLog\Tests;

use Performant\EmailLog\Admin\EmailView;
use Performant\EmailLog\Admin\LogTable;
use Performant\EmailLog\Causes;
use Performant\EmailLog\Lifecycle;
use Performant\EmailLog\LogQuery;
use Performant\EmailLog\Status;

/**
 * Covers src/Causes.php and where its result is shown.
 */
class CausesTest extends LabTestCase {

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
	 * The newest row.
	 *
	 * @return array<string, mixed>
	 */
	private function newest(): array {
		global $wpdb;
		$id = (int) $wpdb->get_var( 'SELECT MAX(id) FROM ' . Lifecycle::table() ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.DirectDatabaseQuery
		return LogQuery::find( $id );
	}

	/**
	 * The email view as text.
	 *
	 * @param int $id Row id.
	 */
	private function view( int $id ): string {
		ob_start();
		EmailView::render( (string) $id );
		return (string) ob_get_clean();
	}

	/**
	 * The lab's failing addresses and the cause each should get.
	 *
	 * @return array<string, array{0: string, 1: string}>
	 */
	public function lab_causes(): array {
		return array(
			'mail function' => array( 'mailfn@lab.test', 'mail-function' ),
			'connect'       => array( 'connect@lab.test', 'connect' ),
			'auth'          => array( 'auth@lab.test', 'auth' ),
			'from'          => array( 'from@lab.test', 'from' ),
			'recipient'     => array( 'badrcpt@lab.test', 'recipient' ),
		);
	}

	/**
	 * Each lab error gets its cause, label and fix.
	 *
	 * @dataProvider lab_causes
	 * @param string $to    The lab address.
	 * @param string $cause The expected key.
	 */
	public function test_each_lab_error_has_its_cause_and_is_shown( string $to, string $cause ) {
		list( , $messages ) = $this->send( $to );
		$row                = $this->newest();
		$this->assertSame( 'failed', $row['status'] );
		$this->assertSame( $cause, $row['cause'] );
		$html = $this->view( (int) $row['id'] );
		$info = Causes::get( $cause );
		$this->assertStringContainsString( esc_html( $info['label'] ), $html );
		$this->assertStringContainsString( esc_html( $info['fix'] ), $html );
		$this->assertStringContainsString( esc_html( $messages[0] ), $html );
	}

	public function test_an_unknown_error_is_other_and_shown_word_for_word() {
		$this->assertSame( 'other', Causes::match( 'Postmark said: quota exceeded' ) );
		$info = Causes::get( 'nonsense' );
		$this->assertSame( 'Other error', $info['label'] );
		$this->assertSame( '', $info['fix'] );
	}

	public function test_a_long_error_is_cut_to_500_and_still_matches() {
		$text  = 'SMTP Error: Could not authenticate. ' . str_repeat( 'x', 700 );
		$error = new \WP_Error( 'wp_mail_failed', $text, array( 'subject' => 'Hi' ) );
		$this->assertSame( 'auth', Causes::match( $text ) );
		$report = static function ( $args ) use ( $error ) {
			do_action( 'wp_mail_failed', $error ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WordPress's own hook.
			return $args;
		};
		add_filter( 'wp_mail', $report, PHP_INT_MAX );
		wp_mail( 'ok@lab.test', 'Hi', 'x' );
		remove_filter( 'wp_mail', $report, PHP_INT_MAX );
		$row = $this->newest();
		$this->assertSame( 500, mb_strlen( (string) $row['error'] ) );
		$this->assertSame( 'auth', $row['cause'] );
	}

	public function test_a_long_error_matches_even_when_the_cut_loses_the_text() {
		$text = str_repeat( 'x', 600 ) . ' SMTP Error: Could not authenticate.';
		$this->assertSame( 'auth', Causes::match( $text ) );
	}

	public function test_invalid_address_names_from_or_recipient() {
		$this->assertSame( 'from', Causes::match( 'Invalid address:  (From): nobody' ) );
		$this->assertSame( 'recipient', Causes::match( 'Invalid address:  (to): nobody' ) );
		$this->assertSame( 'recipient', Causes::match( 'You must provide at least one recipient email address.' ) );
		$this->assertSame( 'connect', Causes::match( 'SMTP connect() failed. https://github.com/PHPMailer/PHPMailer/wiki/Troubleshooting' ) );
	}

	public function test_a_translated_error_still_matches() {
		wp_mail( 'ok@lab.test', 'Hi', 'x' ); // Loads WP_PHPMailer.
		$filter = static fn( $translation, $text, $domain ) => in_array( $domain, array( 'default', '' ), true ) && 'SMTP Error: Could not authenticate.' === $text ? 'SMTP-Fehler: Authentifizierung fehlgeschlagen.' : $translation;
		add_filter( 'gettext', $filter, 10, 3 );
		Causes::forget();
		$this->assertSame( 'auth', Causes::match( 'SMTP-Fehler: Authentifizierung fehlgeschlagen.' ) );
		$this->assertSame( 'auth', Causes::match( 'SMTP Error: Could not authenticate.' ) );
		remove_filter( 'gettext', $filter, 10 );
		Causes::forget();
	}

	public function test_every_key_has_copy_and_guides_are_ours() {
		foreach ( Causes::KEYS as $key ) {
			$info = Causes::get( $key );
			$this->assertNotSame( '', $info['label'], $key );
			if ( 'other' !== $key ) {
				$this->assertNotSame( '', $info['fix'], $key );
				$this->assertNotSame( '', $info['cause'], $key );
			}
		}
		foreach ( Causes::GUIDES as $url ) {
			$this->assertSame( 'performantweb.com', wp_parse_url( $url, PHP_URL_HOST ) );
		}
	}

	public function test_the_list_shows_the_cause_label() {
		$this->send( 'connect@lab.test' );
		ob_start();
		( new LogTable( array() ) )->render( 1 );
		$html = (string) ob_get_clean();
		$this->assertStringContainsString( '>Failed: Could not reach the mail server<', $html );
	}

	public function test_the_red_header_names_the_latest_cause_and_fix() {
		$this->send( 'connect@lab.test' );
		$this->send( 'auth@lab.test' );
		$line = Status::main_line();
		$this->assertSame( 'red', $line['colour'] );
		$this->assertStringContainsString( 'all 2 failed. Latest cause: The mail server refused the sign-in. ' . Causes::get( 'auth' )['fix'], $line['text'] );
	}

	public function test_a_failed_email_costs_two_queries_of_ours() {
		$ours  = 0;
		$count = static function ( $query ) use ( &$ours ) {
			if ( false !== strpos( $query, Lifecycle::table() ) ) {
				++$ours;
			}
			return $query;
		};
		add_filter( 'query', $count );
		$this->send( 'auth@lab.test' );
		remove_filter( 'query', $count );
		$this->assertSame( 2, $ours );
	}
}
