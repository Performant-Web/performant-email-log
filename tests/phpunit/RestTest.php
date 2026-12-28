<?php
/**
 * The delete routes (SPEC §8 F4, §9).
 *
 * @package Performant\EmailLog
 */

namespace Performant\EmailLog\Tests;

use Performant\EmailLog\Lifecycle;
use Performant\EmailLog\Log;
use Performant\EmailLog\LogQuery;
use WP_REST_Request;
use WP_UnitTestCase;

/**
 * Covers src/Rest.php and Log::delete().
 */
class RestTest extends WP_UnitTestCase {

	/**
	 * Fixture row ids, newest first.
	 *
	 * @var int[]
	 */
	private array $ids;

	public function set_up() {
		parent::set_up();
		remove_filter( 'query', array( $this, '_create_temporary_tables' ) );
		remove_filter( 'query', array( $this, '_drop_temporary_tables' ) );
		$this->drop();
		Lifecycle::activate( false );
		$rows      = require dirname( __DIR__ ) . '/fixtures/emails.php';
		$this->ids = array_map( 'intval', array_column( $rows, 'id' ) );
		do_action( 'rest_api_init' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WordPress's own hook.
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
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

	private function call( string $method, string $route, array $body = array() ): \WP_REST_Response {
		$request = new WP_REST_Request( $method, '/performant-email-log/v1' . $route );
		$request->set_header( 'content-type', 'application/json' );
		$request->set_body( (string) wp_json_encode( $body ) );
		return rest_get_server()->dispatch( $request );
	}

	private function remaining(): int {
		return LogQuery::count( array() );
	}

	public function test_fixture_has_ids(): void {
		$this->assertCount( 40, $this->ids );
		$this->assertNotContains( 0, $this->ids );
	}

	public function test_admin_deletes_one_row(): void {
		$response = $this->call( 'DELETE', '/emails/' . $this->ids[0] );
		$this->assertSame( 200, $response->get_status() );
		$this->assertSame( array( 'deleted' => 1 ), $response->get_data() );
		$this->assertSame( 39, $this->remaining() );
		$this->assertNull( LogQuery::get( $this->ids[0] ) );
		$this->assertNotNull( LogQuery::get( $this->ids[1] ) );
	}

	public function test_unknown_id_is_404(): void {
		$response = $this->call( 'DELETE', '/emails/9999999' );
		$this->assertSame( 404, $response->get_status() );
		$this->assertSame( 'perfmail_not_found', $response->get_data()['code'] );
		$this->assertSame( 40, $this->remaining() );
	}

	public function test_bulk_deletes_exactly_those_and_ignores_missing(): void {
		$response = $this->call( 'POST', '/emails/delete', array( 'ids' => array( $this->ids[2], $this->ids[3], (string) $this->ids[4], 9999999 ) ) );
		$this->assertSame( 200, $response->get_status() );
		$this->assertSame( array( 'deleted' => 3 ), $response->get_data() );
		$this->assertSame( 37, $this->remaining() );
		$this->assertNull( LogQuery::get( $this->ids[3] ) );
		$this->assertNotNull( LogQuery::get( $this->ids[5] ) );
	}

	/**
	 * Bad ids answer 400 and delete nothing.
	 *
	 * @dataProvider bad_ids
	 * @param mixed $ids The ids sent.
	 */
	public function test_bad_ids_are_400( $ids ): void {
		$response = $this->call( 'POST', '/emails/delete', null === $ids ? array() : array( 'ids' => $ids ) );
		$this->assertSame( 400, $response->get_status() );
		$this->assertSame( 'perfmail_bad_ids', $response->get_data()['code'] );
		$this->assertSame( 40, $this->remaining() );
	}

	public function bad_ids(): array {
		return array(
			'missing'      => array( null ),
			'empty'        => array( array() ),
			'51 ids'       => array( range( 1, 51 ) ),
			'a string'     => array( array( 1, 'x' ) ),
			'zero'         => array( array( 0 ) ),
			'not an array' => array( '1' ),
		);
	}

	/**
	 * A non-numeric id matches no route, so WordPress answers 404 and no row changes.
	 */
	public function test_a_non_integer_id_in_the_path_is_no_route(): void {
		foreach ( array(
			'DELETE' => '/emails/abc',
			'POST'   => '/emails/abc/resend',
		) as $method => $route ) {
			$response = $this->call( $method, $route );
			$this->assertSame( 404, $response->get_status() );
			$this->assertSame( 'rest_no_route', $response->get_data()['code'] );
		}
		$this->assertSame( 40, $this->remaining() );
	}

	public function test_ids_as_a_string_or_with_markup_are_400(): void {
		foreach ( array( '1,2', array( '<script>' ), array( 1.5 ), array( '1; DROP' ) ) as $ids ) {
			$response = $this->call( 'POST', '/emails/delete', array( 'ids' => $ids ) );
			$this->assertSame( 400, $response->get_status() );
			$this->assertSame( 'perfmail_bad_ids', $response->get_data()['code'] );
		}
		$this->assertSame( 40, $this->remaining() );
	}

	public function test_a_purge_of_something_else_is_400_and_starts_no_job(): void {
		foreach ( array( '<script>', array( 'all' ), 'ALL', '' ) as $what ) {
			$response = $this->call( 'POST', '/purge', array( 'what' => $what ) );
			$this->assertSame( 400, $response->get_status() );
			$this->assertSame( 'perfmail_bad_value', $response->get_data()['code'] );
		}
		$this->assertSame( 40, $this->remaining() );
		$this->assertFalse( \Performant\EmailLog\Jobs\PurgeJob::progress()['running'] ?? false );
	}

	/**
	 * A visitor without the capability is refused.
	 *
	 * @dataProvider visitors
	 * @param int $user_role_id 0 for logged out, else a subscriber.
	 * @param int $status       The status expected.
	 */
	public function test_refused_without_capability( int $user_role_id, int $status ): void {
		wp_set_current_user( $user_role_id ? self::factory()->user->create( array( 'role' => 'subscriber' ) ) : 0 );
		$this->assertSame( $status, $this->call( 'DELETE', '/emails/' . $this->ids[0] )->get_status() );
		$this->assertSame( $status, $this->call( 'POST', '/emails/delete', array( 'ids' => array( $this->ids[0] ) ) )->get_status() );
		$this->assertSame( 40, $this->remaining() );
	}

	public function visitors(): array {
		return array(
			'logged out' => array( 0, 401 ),
			'subscriber' => array( 1, 403 ),
		);
	}
}
