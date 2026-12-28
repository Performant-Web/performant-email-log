<?php
/**
 * The email view (SPEC §8 F4).
 *
 * @package Performant\EmailLog
 */

namespace Performant\EmailLog\Tests;

use Performant\EmailLog\Admin\EmailView;
use Performant\EmailLog\Admin\Screen;
use Performant\EmailLog\Lifecycle;
use Performant\EmailLog\Log;
use Performant\EmailLog\LogQuery;
use WP_UnitTestCase;

/**
 * Covers src/Admin/EmailView.php and LogQuery::find().
 */
class EmailViewTest extends WP_UnitTestCase {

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
	 * Insert a row and return its id.
	 *
	 * @param array<string, mixed> $extra Columns over the defaults.
	 */
	private function row( array $extra = array() ): int {
		$id = Log::insert(
			array_merge(
				array(
					'origin'       => 'site',
					'recipients'   => wp_json_encode(
						array(
							'to'  => array( 'ann@lab.test' ),
							'cc'  => array( 'cc@lab.test' ),
							'bcc' => array(),
						)
					),
					'addresses'    => ' ann@lab.test cc@lab.test ',
					'subject'      => 'Hello there',
					'content_type' => 'text/plain',
					'source'       => 'core',
					'attachments'  => wp_json_encode( array( 'a.pdf' ) ),
				),
				$extra
			)
		);
		$this->assertNotNull( $id );
		return $id;
	}

	private function view( string $id ): string {
		ob_start();
		EmailView::render( $id );
		return (string) ob_get_clean();
	}

	public function test_sent_row_shows_every_field_and_the_honest_line() {
		$id = $this->row();
		Log::set_result(
			$id,
			array(
				'status'     => 'sent',
				'mailer'     => 'smtp',
				'from_email' => 'me@lab.test',
			)
		);
		$html = $this->view( (string) $id );
		foreach ( array( 'Time', 'Result', 'Origin', 'This site', 'Mailer', 'smtp', 'me@lab.test', 'ann@lab.test', 'cc@lab.test', 'Bcc', 'Hello there', 'a.pdf', 'Not stored (Keep message content is off)' ) as $needle ) {
			$this->assertStringContainsString( $needle, $html );
		}
		$this->assertStringContainsString( esc_html( "WordPress handed this email to smtp without an error. That doesn't prove it arrived." ), $html );
		$this->assertStringContainsString( '—', $html );
	}

	public function test_markup_in_the_subject_and_address_is_printed_as_text() {
		$id   = $this->row(
			array(
				'subject'    => '<script>alert(1)</script>',
				'recipients' => wp_json_encode(
					array(
						'to'  => array( '<b>x</b> <ann@lab.test>' ),
						'cc'  => array(),
						'bcc' => array(),
					)
				),
			)
		);
		$html = $this->view( (string) $id );
		$this->assertStringContainsString( '&lt;script&gt;alert(1)&lt;/script&gt;', $html );
		$this->assertStringNotContainsString( '<script>', $html );
		$this->assertStringNotContainsString( '<b>x</b>', $html );
		$this->assertStringContainsString( '&lt;b&gt;x&lt;/b&gt;', $html );
	}

	public function test_plain_text_body_is_escaped() {
		$id   = $this->row(
			array(
				'body'       => 'Hi <b>there</b>',
				'body_state' => 'stored',
			)
		);
		$html = $this->view( (string) $id );
		$this->assertStringContainsString( '<pre class="perfmail-body">Hi &lt;b&gt;there&lt;/b&gt;</pre>', $html );
		$this->assertStringNotContainsString( '<iframe', $html );
	}

	public function test_html_body_only_inside_a_sandboxed_iframe_and_as_source() {
		$id   = $this->row(
			array(
				'content_type' => 'text/html',
				'body'         => '<p>Hi</p><script>x()</script>',
				'body_state'   => 'stored',
			)
		);
		$html = $this->view( (string) $id );
		$this->assertStringContainsString( '<iframe sandbox=""', $html );
		$this->assertStringNotContainsString( 'allow-', $html );
		$this->assertStringContainsString( 'srcdoc="&lt;meta http-equiv=&quot;Content-Security-Policy&quot; content=&quot;default-src &#039;none&#039;', $html );
		$this->assertStringNotContainsString( '<script>', $html );
		$this->assertStringContainsString( '&lt;p&gt;Hi&lt;/p&gt;&lt;script&gt;x()&lt;/script&gt;</pre>', $html );
	}

	public function test_missing_or_bad_id_says_so_with_a_link_back() {
		foreach ( array( '999999', 'abc', '0', '-1' ) as $raw ) {
			$html = $this->view( $raw );
			$this->assertStringContainsString( 'This email is no longer in the log.', $html );
			$this->assertStringContainsString( 'Back to the log', $html );
		}
	}

	public function test_resend_row_links_to_its_original() {
		$original = $this->row();
		$id       = $this->row(
			array(
				'origin'      => 'resend',
				'resent_from' => $original,
			)
		);
		$html     = $this->view( (string) $id );
		$this->assertStringContainsString( 'Sent again', $html );
		$this->assertStringContainsString( 'email=' . $original, $html );
	}

	public function test_failed_row_shows_the_error_word_for_word() {
		$id = $this->row();
		Log::set_result(
			$id,
			array(
				'status' => 'failed',
				'error'  => 'SMTP Error: Could not connect.',
			)
		);
		$this->assertStringContainsString( 'SMTP Error: Could not connect.', $this->view( (string) $id ) );
	}

	public function test_subscriber_gets_403() {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'subscriber' ) ) );
		$this->expectException( \WPDieException::class );
		Screen::render();
	}

	public function test_list_query_names_no_body_or_headers() {
		global $wpdb;
		$this->row();
		$queries = array();
		$catch   = static function ( $sql ) use ( &$queries ) {
			$queries[] = $sql;
			return $sql;
		};
		add_filter( 'query', $catch );
		LogQuery::list( array(), 1, 50 );
		remove_filter( 'query', $catch );
		$select = implode( "\n", array_filter( $queries, static fn( $q ) => str_contains( $q, 'SELECT' ) ) );
		$this->assertNotSame( '', $select );
		// Send again's has_type is an expression over the headers (SPEC §8 F6); no column of content is selected.
		$this->assertSame( 1, preg_match( '/SELECT (.*?) FROM /s', $select, $match ) );
		$columns = array_map( static fn( $c ) => trim( (string) preg_replace( '/^.* AS /s', '', $c ) ), explode( ', ', $match[1] ) );
		$this->assertNotContains( 'body', $columns );
		$this->assertNotContains( 'headers', $columns );
		$this->assertContains( 'has_type', $columns );
	}
}
