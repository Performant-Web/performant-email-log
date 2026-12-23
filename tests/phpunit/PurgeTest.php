<?php
/**
 * "Delete stored messages" and "Empty the log" (SPEC §8 F8): PurgeJob and POST /purge, POST /jobs/cancel.
 *
 * @package Performant\EmailLog
 */

namespace Performant\EmailLog\Tests;

use Performant\EmailLog\LogQuery;

use Performant\EmailLog\Core\Events;
use Performant\EmailLog\Core\Jobs;
use Performant\EmailLog\Jobs\PurgeJob;
use Performant\EmailLog\Lifecycle;
use WP_REST_Request;
use WP_REST_Response;

/**
 * Covers src/Jobs/PurgeJob.php, LogQuery::count_content(), remove_content(), delete_batch() and the routes.
 */
class PurgeTest extends CleanupTestCase {

	public function set_up() {
		parent::set_up();
		PurgeJob::register();
		do_action( 'rest_api_init' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WordPress's own hook.
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
	}

	private function post( string $route, array $body = array() ): WP_REST_Response {
		$request = new WP_REST_Request( 'POST', '/performant-email-log/v1' . $route );
		$request->set_header( 'content-type', 'application/json' );
		$request->set_body( (string) wp_json_encode( $body ) );
		return rest_get_server()->dispatch( $request );
	}

	/**
	 * What the runner does when it picks up the scheduled run: take it off the schedule.
	 *
	 * @param string $name Job name.
	 */
	private function take_scheduled( string $name ): void {
		wp_clear_scheduled_hook( 'perfmail_job_' . $name );
	}

	private function store_content(): void {
		global $wpdb;
		$wpdb->query( 'UPDATE ' . Lifecycle::table() . " SET body = 'Body text', headers = 'Reply-To: shop@lab.test', body_state = IF(id % 2, 'stored', 'cut')" ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.DirectDatabaseQuery
	}

	private function purge_events(): array {
		return array_values(
			array_filter(
				Events::recent( 100, 'event' ),
				static fn( array $entry ): bool => 'purge' === $entry['type']
			)
		);
	}

	public function test_purge_bodies_removes_every_rows_content_and_deletes_none(): void {
		global $wpdb;
		$this->log( 1200 );
		$this->store_content();

		$response = $this->post( '/purge', array( 'what' => 'bodies' ) );
		$this->assertSame( 202, $response->get_status() );
		$this->assertSame(
			array(
				'started' => 'bodies',
				'total'   => 1200,
			),
			$response->get_data()
		);
		$this->take_scheduled( 'purge_bodies' );
		$runs = 0;
		while ( PurgeJob::run( 'bodies', microtime( true ) - 1 ) ) {
			++$runs;
		}

		$this->assertSame( 2, $runs );
		$this->assertCount( 1200, $this->ids() );
		$table = Lifecycle::table();
		$this->assertSame( '0', $wpdb->get_var( "SELECT COUNT(*) FROM {$table} WHERE body IS NOT NULL OR headers IS NOT NULL" ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery
		$this->assertSame( '1200', $wpdb->get_var( "SELECT COUNT(*) FROM {$table} WHERE body_state = 'removed'" ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery
		$events = $this->purge_events();
		$this->assertCount( 1, $events );
		$this->assertSame(
			array(
				'what'      => 'bodies',
				'rows'      => 1200,
				'cancelled' => false,
			),
			$events[0]['data']
		);
		$this->assertNull( PurgeJob::progress() );
	}

	public function test_purge_all_cancelled_after_its_first_batch_keeps_the_rest(): void {
		$this->log( 1200 );

		$this->assertSame( 202, $this->post( '/purge', array( 'what' => 'all' ) )->get_status() );
		$this->take_scheduled( 'purge_all' );
		$this->assertTrue( PurgeJob::run( 'all', microtime( true ) - 1 ) );
		Jobs::request_stop( 'purge_all' );
		$this->assertFalse( PurgeJob::run( 'all', microtime( true ) + 20 ) );

		$this->assertCount( 700, $this->ids() );
		$events = $this->purge_events();
		$this->assertCount( 1, $events );
		$this->assertSame(
			array(
				'what'      => 'all',
				'rows'      => 500,
				'cancelled' => true,
			),
			$events[0]['data']
		);
		$stored = (string) wp_json_encode( get_option( Events::OPTION ) );
		$this->assertStringNotContainsString( '@', $stored );
		$this->assertStringNotContainsString( 'Hello', $stored );

		$again = $this->post( '/purge', array( 'what' => 'all' ) );
		$this->assertSame( 202, $again->get_status() );
		$this->assertSame( 700, $again->get_data()['total'] );
	}

	public function test_a_second_purge_while_one_is_scheduled_answers_409(): void {
		$this->log( 3 );
		$this->assertSame( 202, $this->post( '/purge', array( 'what' => 'bodies' ) )->get_status() );

		$response = $this->post( '/purge', array( 'what' => 'all' ) );

		$this->assertSame( 409, $response->get_status() );
		$this->assertSame( 'perfmail_busy', $response->get_data()['code'] );
		$this->assertCount( 3, $this->ids() );
	}

	public function test_an_unknown_what_answers_400_naming_the_field(): void {
		$response = $this->post( '/purge', array( 'what' => 'x' ) );

		$this->assertSame( 400, $response->get_status() );
		$this->assertSame( 'perfmail_bad_value', $response->get_data()['code'] );
		$this->assertSame( 'what', $response->get_data()['data']['field'] );
		$this->assertNull( PurgeJob::busy() );
	}

	public function test_cancel_with_nothing_running_answers_200_false(): void {
		$response = $this->post( '/jobs/cancel' );

		$this->assertSame( 200, $response->get_status() );
		$this->assertSame( array( 'cancelled' => false ), $response->get_data() );
	}

	public function test_cancel_stops_a_scheduled_purge_before_its_first_batch(): void {
		$this->log( 3 );
		$this->post( '/purge', array( 'what' => 'all' ) );

		$this->assertSame( array( 'cancelled' => true ), $this->post( '/jobs/cancel' )->get_data() );
		$this->take_scheduled( 'purge_all' );
		$this->assertFalse( PurgeJob::run( 'all', microtime( true ) + 20 ) );

		$this->assertCount( 3, $this->ids() );
	}
}
