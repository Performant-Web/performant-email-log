<?php
/**
 * The CSV export's download request (SPEC §8 F11).
 *
 * @package Performant\EmailLog
 */

namespace Performant\EmailLog\Tests;

use Performant\EmailLog\Admin\ExportRequest;

/**
 * Covers the capability, nonce and filter checks, the headers and the file.
 */
class ExportHandlerTest extends CleanupTestCase {

	/**
	 * Run the handler with a query; return the file text and the die message and status.
	 *
	 * @param array<string, string> $query Query arguments; a valid nonce is added unless `_wpnonce` is set.
	 * @return array{0: string, 1: string, 2: int}
	 */
	private function request( array $query = array() ): array {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended
		$_GET   = array_merge( array( '_wpnonce' => wp_create_nonce( 'perfmail_export' ) ), $query );
		$stream = fopen( 'php://memory', 'w+' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen
		$status = 0;
		$died   = '';
		$handle = static function () use ( &$status, &$died ) {
			return static function ( $message, $title, $args ) use ( &$status, &$died ) {
				$status = (int) ( $args['response'] ?? 0 );
				$died   = (string) $message;
				throw new \RuntimeException( 'died' );
			};
		};
		add_filter( 'wp_die_handler', $handle );
		try {
			ExportRequest::handle( $stream, false );
		} catch ( \RuntimeException $e ) {
			unset( $e );
		}
		remove_filter( 'wp_die_handler', $handle );
		rewind( $stream );
		$text = (string) stream_get_contents( $stream );
		fclose( $stream ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
		$_GET = array();
		return array( $text, $died, $status );
	}

	private function as_role( string $role ): void {
		wp_set_current_user( self::factory()->user->create( array( 'role' => $role ) ) );
	}

	public function test_an_administrator_gets_the_file_and_the_headers(): void {
		$this->log( 3 );
		$this->as_role( 'administrator' );

		list( $text, $died ) = $this->request();

		$this->assertSame( '', $died );
		$this->assertSame( 4, count( array_filter( explode( "\r\n", substr( $text, 3 ) ) ) ) );
		$this->assertSame(
			array(
				'Content-Type: text/csv; charset=utf-8',
				'Content-Disposition: attachment; filename="email-log-' . wp_date( 'Y-m-d' ) . '.csv"',
				'Cache-Control: no-store',
				'X-Content-Type-Options: nosniff',
			),
			ExportRequest::headers()
		);
	}

	public function test_a_missing_and_a_wrong_nonce_answer_403_with_no_rows(): void {
		$this->log( 2 );
		$this->as_role( 'administrator' );

		foreach ( array( 'nope', '' ) as $nonce ) {
			list( $text, $died, $status ) = $this->request( array( '_wpnonce' => $nonce ) );
			$this->assertSame( 403, $status );
			$this->assertSame( 'The link has expired. Go back to the Log tab and try again.', $died );
			$this->assertSame( '', $text );
		}

		$_GET = array();
		$this->assertFalse( isset( $_GET['_wpnonce'] ) );
	}

	public function test_a_subscriber_gets_403_unless_the_capability_filter_allows(): void {
		$this->log( 2 );
		$this->as_role( 'subscriber' );

		list( $text, , $status ) = $this->request();
		$this->assertSame( 403, $status );
		$this->assertSame( '', $text );

		add_filter( 'perfmail_capability', static fn() => 'read' );
		list( $text, $died ) = $this->request();
		remove_all_filters( 'perfmail_capability' );
		$this->assertSame( '', $died );
		$this->assertNotSame( '', $text );
	}

	/**
	 * A bad filter value is refused, never dropped.
	 *
	 * @dataProvider bad_filters
	 *
	 * @param array<string, string> $query A query with one bad value.
	 */
	public function test_a_bad_filter_answers_400_and_writes_no_csv( array $query ): void {
		$this->log( 2 );
		$this->as_role( 'administrator' );

		list( $text, $died, $status ) = $this->request( $query );

		$this->assertSame( 400, $status );
		$this->assertSame( "That filter isn't valid.", html_entity_decode( $died, ENT_QUOTES ) );
		$this->assertSame( '', $text );
	}

	/**
	 * One query with one bad value each.
	 *
	 * @return array<string, array<int, array<string, string>>>
	 */
	public static function bad_filters(): array {
		return array(
			'status'   => array( array( 'status' => 'bogus' ) ),
			'bad from' => array( array( 'from' => '2026-13-01' ) ),
			'bad to'   => array( array( 'to' => 'yesterday' ) ),
		);
	}

	public function test_markup_and_lists_in_the_filters_answer_400_and_write_no_csv(): void {
		$this->log( 2 );
		$this->as_role( 'administrator' );
		foreach ( array( array( 's' => array( 'x' ) ), array( 'status' => array( 'sent' ) ), array( 'status' => '<script>' ), array( 'from' => '<script>' ), array( 'to' => '2026-02-30' ) ) as $query ) {
			list( $text, , $status ) = $this->request( $query );
			$this->assertSame( 400, $status );
			$this->assertSame( '', $text );
		}
	}

	public function test_the_logged_out_handler_redirects_to_the_login_page(): void {
		$this->log( 2 );
		wp_set_current_user( 0 );
		$location = '';
		$catch    = static function ( $url ) use ( &$location ) {
			$location = (string) $url;
			throw new \RuntimeException( 'redirect' );
		};
		add_filter( 'wp_redirect', $catch );
		try {
			ExportRequest::logged_out();
		} catch ( \RuntimeException $e ) {
			unset( $e );
		}
		remove_filter( 'wp_redirect', $catch );

		$this->assertStringContainsString( 'wp-login.php', $location );
	}

	public function test_a_string_from_admin_post_is_not_taken_for_the_stream() {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$_GET['_wpnonce'] = wp_create_nonce( 'perfmail_export' );
		ob_start();
		ExportRequest::handle( 'perfmail_export', false );
		$out = (string) ob_get_clean();
		unset( $_GET['_wpnonce'] );
		$this->assertStringStartsWith( "\xEF\xBB\xBF", $out );
	}
}
