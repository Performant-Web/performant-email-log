<?php
/**
 * The §10 and §12 checks that need the large product fixture: 10,000 rows, half with a 20 KB body.
 * Nightly only: run with `vendor/bin/phpunit --group large`. Timings (300 ms, 500 ms) are judged nightly, not asserted.
 *
 * @package Performant\EmailLog
 */

namespace Performant\EmailLog\Tests;

use Performant\EmailLog\Admin\Screen;
use Performant\EmailLog\Jobs\CleanupJob;
use Performant\EmailLog\Jobs\PurgeJob;
use Performant\EmailLog\Lifecycle;
use Performant\EmailLog\LogQuery;

/**
 * Covers the list, the search, the two jobs' batch size and the cap at scale.
 *
 * @group large
 */
class LargeLogTest extends CleanupTestCase {

	/**
	 * Load the fixture into the fresh table.
	 */
	private function load(): void {
		$this->assertSame( 10000, require dirname( __DIR__ ) . '/fixtures/emails-large.php' );
		$this->assertCount( 10000, $this->ids() );
	}

	/**
	 * Every query of ours that reached the database while $run ran: our table or one of our options (SPEC §10).
	 *
	 * @param callable $run The code to measure.
	 * @return string[]
	 */
	private function queries_during( callable $run ): array {
		$seen   = array();
		$filter = static function ( $sql ) use ( &$seen ) {
			if ( str_contains( (string) $sql, 'perfmail_' ) ) {
				$seen[] = (string) $sql;
			}
			return $sql;
		};
		add_filter( 'query', $filter );
		$run();
		remove_filter( 'query', $filter );
		return $seen;
	}

	public function test_the_log_tab_stays_within_eight_queries_and_never_selects_content(): void {
		$this->load();
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		wp_create_nonce( 'perfmail_large' ); // WordPress's one-time salt setup is not ours to count.
		$_GET['tab'] = 'log';
		$start       = microtime( true );
		$queries     = $this->queries_during(
			static function (): void {
				ob_start();
				Screen::render();
				ob_end_clean();
			}
		);
		fwrite( STDERR, sprintf( "\nLog tab at 10,000 rows: %d ms, %d queries of ours\n", ( microtime( true ) - $start ) * 1000, count( $queries ) ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite -- Nightly timing line.
		unset( $_GET['tab'] );

		$this->assertNotEmpty( $queries );
		$this->assertLessThanOrEqual( 8, count( $queries ) );
		foreach ( $queries as $sql ) {
			$this->assertDoesNotMatchRegularExpression( '/\bbody\b|\bheaders\b|SELECT\s+\*/i', $sql );
		}
	}

	public function test_a_search_makes_exactly_two_list_queries(): void {
		$this->load();
		$start   = microtime( true );
		$queries = $this->queries_during(
			static function (): void {
				LogQuery::list( array( 's' => 'ann@' ), 1, 50 );
				LogQuery::count( array( 's' => 'ann@' ) );
			}
		);
		fwrite( STDERR, sprintf( "\nSearch at 10,000 rows: %d ms\n", ( microtime( true ) - $start ) * 1000 ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite -- Nightly timing line.
		$this->assertCount( 2, $queries );
		$this->assertSame( 2000, LogQuery::count( array( 's' => 'ann@' ) ) );
	}

	public function test_the_cleanup_job_stops_a_batch_at_500_rows(): void {
		$this->load();
		$this->age( $this->ids(), 90 );

		$this->assertTrue( CleanupJob::run( 0.0 ) );

		$this->assertCount( 9500, $this->ids() );
	}

	public function test_the_purge_job_stops_a_batch_at_500_rows(): void {
		$this->load();
		PurgeJob::register();

		// Batches run in ascending id order. The fixture stores a body on even i, so the first
		// 500 rows (i = 0..499) hold 250 stored bodies: 5000 - 250 = 4750 remain with a body.
		$this->assertTrue( PurgeJob::run( 'all', 0.0 ) );
		$this->assertCount( 9500, $this->ids() );
		$this->assertSame( 4750, LogQuery::count_content() );

		// The bodies batch empties the next 500 stored rows: 4750 - 500 = 4250.
		$this->assertTrue( PurgeJob::run( 'bodies', 0.0 ) );
		$this->assertSame( 4250, LogQuery::count_content() );
	}

	public function test_the_table_holds_at_most_cap_plus_99_after_25000_emails(): void {
		global $wpdb;
		$this->assertSame( 10000, \Performant\EmailLog\Log::cap() );
		perfmail_lab_install();
		$max = 0;
		for ( $i = 1; $i <= 25000; $i++ ) {
			wp_mail( 'ann@lab.test', 'Hi ' . $i, 'x' );
			if ( 0 === $i % 100 ) {
				$max = max( $max, (int) $wpdb->get_var( 'SELECT COUNT(*) FROM ' . Lifecycle::table() ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.DirectDatabaseQuery
			}
		}
		$rows = (int) $wpdb->get_var( 'SELECT COUNT(*) FROM ' . Lifecycle::table() ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.DirectDatabaseQuery
		$this->assertLessThanOrEqual( 10099, max( $max, $rows ) );
		$this->assertGreaterThanOrEqual( 10000, $rows );
		perfmail_lab_reset();
	}
}
