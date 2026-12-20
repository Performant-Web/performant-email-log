<?php
/**
 * GET /status (SPEC §9), and who may call the purge routes (Must never 8).
 *
 * @package Performant\EmailLog
 */

namespace Performant\EmailLog\Tests;

use Performant\EmailLog\Jobs\PurgeJob;
use Performant\EmailLog\Status;
use WP_REST_Request;
use WP_REST_Response;

/**
 * Covers Rest::status(), Rest::purge() and Rest::cancel() permissions.
 */
class StatusRestTest extends CleanupTestCase {

	/**
	 * The fixture's rows.
	 *
	 * @var array<int, array<string, mixed>>
	 */
	private array $rows;

	public function set_up() {
		parent::set_up();
		PurgeJob::register();
		do_action( 'rest_api_init' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WordPress's own hook.
		$this->rows = require dirname( __DIR__ ) . '/fixtures/emails.php';
	}

	private function call( string $method, string $route, array $body = array() ): WP_REST_Response {
		$request = new WP_REST_Request( $method, '/performant-email-log/v1' . $route );
		if ( $body ) {
			$request->set_header( 'content-type', 'application/json' );
			$request->set_body( (string) wp_json_encode( $body ) );
		}
		return rest_get_server()->dispatch( $request );
	}

	private function admin(): void {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
	}

	public function test_status_gives_the_main_line_and_the_last_24_hours_counts(): void {
		$this->admin();
		$this->assertCount( 40, $this->rows );
		$all = array_count_values( array_column( $this->rows, 'status' ) );
		$this->assertSame( array( 30, 7, 3 ), array( $all['sent'], $all['failed'], $all['unknown'] ) );
		$since    = gmdate( 'Y-m-d H:i:s', time() - DAY_IN_SECONDS );
		$expected = array(
			'sent'    => 0,
			'failed'  => 0,
			'unknown' => 0,
		);
		foreach ( $this->rows as $row ) {
			if ( $row['created'] >= $since ) {
				++$expected[ $row['status'] ];
			}
		}

		$response = $this->call( 'GET', '/status' );

		$this->assertSame( 200, $response->get_status() );
		$data = $response->get_data();
		$line = Status::main_line();
		$this->assertSame( $line['colour'], $data['colour'] );
		$this->assertSame( $line['text'], $data['text'] );
		$this->assertSame( $line['link'], $data['link'] );
		$this->assertSame( array(), $data['notes'] );
		$this->assertSame( $expected, $data['counts'] );
		$this->assertNull( $data['job'] );
	}

	public function test_status_holds_the_purge_while_it_runs(): void {
		$this->admin();
		$this->call( 'POST', '/purge', array( 'what' => 'all' ) );

		$this->assertSame(
			array(
				'what'  => 'all',
				'done'  => 0,
				'total' => 40,
			),
			$this->call( 'GET', '/status' )->get_data()['job']
		);

		wp_clear_scheduled_hook( 'perfmail_job_purge_all' );
		PurgeJob::run( 'all', microtime( true ) + 20 );
		$this->assertNull( $this->call( 'GET', '/status' )->get_data()['job'] );
	}

	/**
	 * Every new route refuses a subscriber and a logged-out request, and changes nothing.
	 *
	 * @dataProvider routes
	 * @param string $method HTTP method.
	 * @param string $route  Route under the namespace.
	 * @param array  $body   JSON body.
	 */
	public function test_subscribers_get_403_and_logged_out_requests_401( string $method, string $route, array $body ): void {
		wp_set_current_user( 0 );
		$this->assertSame( 401, $this->call( $method, $route, $body )->get_status() );

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'subscriber' ) ) );
		$this->assertSame( 403, $this->call( $method, $route, $body )->get_status() );

		$this->assertCount( 40, $this->ids() );
		$this->assertNull( PurgeJob::busy() );
	}

	public static function routes(): array {
		return array(
			'purge'  => array( 'POST', '/purge', array( 'what' => 'all' ) ),
			'cancel' => array( 'POST', '/jobs/cancel', array() ),
			'status' => array( 'GET', '/status', array() ),
		);
	}

	public function test_status_lists_the_stored_error_note_and_turns_green_amber(): void {
		$this->admin();
		global $wpdb;
		$wpdb->query( 'DELETE FROM ' . \Performant\EmailLog\Lifecycle::table() ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.DirectDatabaseQuery
		foreach ( array( 1, 2, 3 ) as $i ) {
			$wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
				\Performant\EmailLog\Lifecycle::table(),
				array(
					'created'    => gmdate( 'Y-m-d H:i:s', time() - 600 ),
					'status'     => 'sent',
					'origin'     => 'site',
					'recipients' => '{}',
					'addresses'  => 'a@lab.test',
					'subject'    => 'Hi ' . $i,
				)
			);
		}
		update_option(
			'perfmail_state',
			array(
				'last_error'      => 'Disk full',
				'last_error_time' => time(),
			),
			false
		);
		$data = $this->call( 'GET', '/status' )->get_data();
		$this->assertSame( 'amber', $data['colour'] );
		$this->assertSame( array( 'The last email could not be logged: Disk full' ), $data['notes'] );
		delete_option( 'perfmail_state' );
	}
}
