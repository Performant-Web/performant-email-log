<?php
/**
 * Send again and POST /emails/<id>/resend (SPEC §8 F6).
 *
 * @package Performant\EmailLog
 */

namespace Performant\EmailLog\Tests;

use Performant\EmailLog\Admin\EmailView;
use Performant\EmailLog\Admin\LogTable;
use Performant\EmailLog\Capture;
use Performant\EmailLog\Lifecycle;
use Performant\EmailLog\Log;
use Performant\EmailLog\LogQuery;
use Performant\EmailLog\Resend;
use WP_REST_Request;

/**
 * Covers src/Resend.php, Rest::resend() and the Send again action in the list and the view.
 */
class ResendTest extends LabTestCase {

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

	/**
	 * A stored, sent row that can be sent again, with columns over the defaults.
	 *
	 * @param array<string, mixed> $extra Columns.
	 */
	private function row( array $extra = array() ): int {
		$mailer = array_key_exists( 'mailer', $extra ) ? $extra['mailer'] : 'smtp';
		unset( $extra['mailer'] );
		$id = Log::insert(
			array_merge(
				array(
					'origin'       => 'site',
					'recipients'   => wp_json_encode(
						array(
							'to'  => array( 'ann@lab.test' ),
							'cc'  => array( 'cy@lab.test' ),
							'bcc' => array(),
						)
					),
					'addresses'    => ' ann@lab.test cy@lab.test ',
					'subject'      => 'Your order',
					'content_type' => 'text/plain',
					'source'       => 'core',
					'attachments'  => wp_json_encode( array() ),
					'body_state'   => 'stored',
					'body'         => 'Thanks for your order.',
					'headers'      => 'Cc: Cy <cy@lab.test>',
				),
				$extra
			)
		);
		$this->assertNotNull( $id );
		Log::set_result(
			$id,
			array(
				'status' => 'sent',
				'mailer' => $mailer,
			)
		);
		return $id;
	}

	private function post( int $id ) {
		$request = new WP_REST_Request( 'POST', '/performant-email-log/v1/emails/' . $id . '/resend' );
		$request->set_header( 'content-type', 'application/json' );
		$request->set_body( (string) wp_json_encode( array( 'to' => 'mallory@lab.test' ) ) );
		return rest_get_server()->dispatch( $request );
	}

	private function view( int $id ): string {
		ob_start();
		EmailView::render( (string) $id );
		return (string) ob_get_clean();
	}

	private function list_html(): string {
		ob_start();
		( new LogTable( array() ) )->render( 1 );
		return (string) ob_get_clean();
	}

	public function test_sends_once_to_the_same_recipients_and_logs_a_resend_row(): void {
		$id    = $this->row();
		$calls = array();
		$spy   = static function ( $args ) use ( &$calls ) {
			$calls[] = $args;
			return $args;
		};
		add_filter( 'wp_mail', $spy, 1 );
		$response = $this->post( $id );
		remove_filter( 'wp_mail', $spy, 1 );

		$this->assertSame( 200, $response->get_status() );
		$this->assertCount( 1, $calls );
		$this->assertSame( array( 'ann@lab.test' ), $calls[0]['to'] );
		$this->assertSame( 'Your order', $calls[0]['subject'] );
		$this->assertSame( 'Thanks for your order.', $calls[0]['message'] );
		$this->assertSame( 'Cc: Cy <cy@lab.test>', $calls[0]['headers'] );

		$sent = perfmail_lab_sent();
		$this->assertCount( 1, $sent );
		$this->assertSame( 'ann@lab.test', $sent[0]['to'][0][0] );
		$this->assertSame( 'cy@lab.test', $sent[0]['cc'][0][0] );

		$data = $response->get_data();
		$new  = LogQuery::find( (int) $data['id'] );
		$this->assertNotSame( $id, $data['id'] );
		$this->assertSame( 'resend', $new['origin'] );
		$this->assertSame( (string) $id, (string) $new['resent_from'] );
		$this->assertSame( 'sent', $data['status'] );
	}

	public function test_the_list_and_view_offer_it_with_every_address(): void {
		$id = $this->row();
		foreach ( array( $this->list_html(), $this->view( $id ) ) as $html ) {
			$this->assertStringContainsString( 'class="perfmail-resend', $html );
			$this->assertStringContainsString( 'data-to="ann@lab.test"', $html );
			$this->assertStringContainsString( 'data-cc="cy@lab.test"', $html );
		}
	}

	public function test_an_html_type_set_by_a_filter_goes_out_as_html_once(): void {
		$id = $this->row( array( 'content_type' => 'text/html' ) );
		$this->assertSame( 200, $this->post( $id )->get_status() );
		wp_mail( 'bo@lab.test', 'Next', 'Plain' );
		$sent = perfmail_lab_sent();
		$this->assertCount( 2, $sent );
		$this->assertSame( 'text/html', $sent[0]['content_type'] );
		$this->assertSame( 'text/plain', $sent[1]['content_type'] );
	}

	/**
	 * Each line of F6's table, in order.
	 *
	 * @return array<string, array{0: array<string, mixed>, 1: string, 2: string}>
	 */
	public function refusals(): array {
		return array(
			'alert'       => array( array( 'origin' => 'alert' ), 'alert', "Alerts aren't sent again." ),
			'off'         => array(
				array(
					'body_state' => 'off',
					'body'       => null,
					'headers'    => null,
				),
				'no-body',
				"Can't be sent again: the message content was not stored.",
			),
			'skipped'     => array( array( 'body_state' => 'skipped' ), 'no-body', "Can't be sent again: the message content was not stored." ),
			'removed'     => array( array( 'body_state' => 'removed' ), 'no-body', "Can't be sent again: the message content was not stored." ),
			'cut'         => array( array( 'body_state' => 'cut' ), 'cut', "Can't be sent again: only part of the message was stored." ),
			'attachments' => array( array( 'attachments' => wp_json_encode( array( 'a.pdf' ) ) ), 'attachments', "Can't be sent again: it had attachments, which are not kept. Send it again from where it was created." ),
			'recipients'  => array(
				array(
					'recipients' => wp_json_encode(
						array(
							'to'   => array( 'ann@lab.test' ),
							'more' => 3,
						)
					),
				),
				'recipients',
				"Can't be sent again: it had more than 50 recipients, and only 50 are kept.",
			),
			'type null'   => array( array( 'mailer' => null ), 'type', "Can't be sent again: whether this email was plain text or HTML was not recorded." ),
			'type plugin' => array( array( 'mailer' => 'plugin' ), 'type', "Can't be sent again: whether this email was plain text or HTML was not recorded." ),
		);
	}

	/**
	 * Each line refuses in the list, the view and the route.
	 *
	 * @dataProvider refusals
	 *
	 * @param array<string, mixed> $extra  Columns.
	 * @param string               $reason The reason.
	 * @param string               $text   The view's text.
	 */
	public function test_each_refusal_line( array $extra, string $reason, string $text ): void {
		$id = $this->row( $extra );
		$this->assertStringNotContainsString( 'perfmail-resend', $this->list_html() );
		$this->assertStringContainsString( esc_html( $text ), $this->view( $id ) );
		$this->assertStringNotContainsString( 'class="perfmail-resend', $this->view( $id ) );
		$response = $this->post( $id );
		$this->assertSame( 409, $response->get_status() );
		$this->assertSame( 'perfmail_cannot_resend', $response->get_data()['code'] );
		$this->assertSame( $reason, $response->get_data()['data']['reason'] );
		$this->assertCount( 0, perfmail_lab_sent() );
	}

	public function test_a_plugin_row_with_a_content_type_line_is_not_refused(): void {
		$headers = "Cc: Cy <cy@lab.test>\nContent-Type: text/html; charset=UTF-8";
		$id      = $this->row(
			array(
				'mailer'  => 'plugin',
				'headers' => $headers,
			)
		);
		$this->assertNull( Resend::refusal( LogQuery::find( $id ) ) );
		$this->assertStringContainsString( 'class="perfmail-resend', $this->list_html() );
		$this->assertSame( 200, $this->post( $id )->get_status() );
	}

	public function test_a_failure_answers_200_with_the_cause_and_leaves_the_original(): void {
		$id       = $this->row(
			array(
				'recipients' => wp_json_encode( array( 'to' => array( 'connect@lab.test' ) ) ),
				'headers'    => '',
			)
		);
		$before   = LogQuery::find( $id );
		$response = $this->post( $id );
		$data     = $response->get_data();
		$this->assertSame( 200, $response->get_status() );
		$this->assertSame( 'failed', $data['status'] );
		$this->assertSame( 'connect', $data['cause'] );
		$this->assertStringContainsString( \Performant\EmailLog\Causes::get( 'connect' )['fix'], $data['message'] );
		$this->assertNotSame( $id, $data['id'] );
		$this->assertSame( $before, LogQuery::find( $id ) );
	}

	public function test_an_unknown_id_is_404(): void {
		$response = $this->post( 999999 );
		$this->assertSame( 404, $response->get_status() );
		$this->assertSame( 'perfmail_not_found', $response->get_data()['code'] );
	}

	public function test_a_subscriber_gets_403_and_a_visitor_401(): void {
		$id = $this->row();
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'subscriber' ) ) );
		$this->assertSame( 403, $this->post( $id )->get_status() );
		wp_set_current_user( 0 );
		$this->assertSame( 401, $this->post( $id )->get_status() );
		$this->assertCount( 0, perfmail_lab_sent() );
	}

	public function test_the_list_query_selects_no_body_or_headers(): void {
		$this->row();
		$rows = LogQuery::list( array(), 1, 10 );
		$this->assertArrayNotHasKey( 'body', $rows[0] );
		$this->assertArrayNotHasKey( 'headers', $rows[0] );
		$this->assertArrayHasKey( 'has_type', $rows[0] );
	}
}
