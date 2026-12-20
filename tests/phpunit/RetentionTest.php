<?php
/**
 * Retention (SPEC §8 F8): the CleanupJob deletes rows past the setting.
 *
 * @package Performant\EmailLog
 */

namespace Performant\EmailLog\Tests;

use Performant\EmailLog\Core\Events;
use Performant\EmailLog\Jobs\CleanupJob;

/**
 * Covers src/Jobs/CleanupJob.php and Log::delete_older_than().
 */
class RetentionTest extends CleanupTestCase {

	public function test_rows_past_the_setting_go_and_younger_ones_stay(): void {
		update_option( 'perfmail_settings', array( 'retention_days' => 30 ) );
		list( $old, $young ) = $this->log( 2 );
		$this->age( array( $old ), 31 );
		$this->age( array( $young ), 29 );

		$this->assertFalse( CleanupJob::run( microtime( true ) + 20 ) );

		$this->assertSame( array( $young ), $this->ids() );
	}

	public function test_nothing_to_delete_costs_four_queries_and_writes_no_event(): void {
		$this->log( 3 );
		wp_cache_flush();
		$before = Events::recent( 100 );

		$queries = $this->queries_of_ours(
			function (): void {
				CleanupJob::run( microtime( true ) + 20 );
			}
		);

		$this->assertSame( 4, $queries );
		$this->assertCount( 3, $this->ids() );
		$state = get_option( 'perfmail_state' );
		$this->assertIsInt( $state['cleanup_last'] );
		$this->assertEqualsWithDelta( time(), $state['cleanup_last'], 5 );
		$this->assertSame( $before, Events::recent( 100 ) );
	}

	public function test_deleted_rows_write_one_event_with_the_two_counts(): void {
		$ids = $this->log( 3 );
		$this->age( array( $ids[0], $ids[1] ), 40 );

		CleanupJob::run( microtime( true ) + 20 );

		$events = array_values(
			array_filter(
				Events::recent( 100, 'event' ),
				static fn( array $entry ): bool => 'cleanup' === $entry['type']
			)
		);
		$this->assertCount( 1, $events );
		$this->assertSame(
			array(
				'expired'  => 2,
				'over_cap' => 0,
			),
			$events[0]['data']
		);
	}

	public function test_a_passed_deadline_stops_after_one_batch_and_asks_for_more(): void {
		$ids = $this->log( 1200 );
		$this->age( $ids, 60 );

		$this->assertTrue( CleanupJob::run( microtime( true ) - 1 ) );

		$this->assertCount( 700, $this->ids() );
		$this->assertArrayNotHasKey( 'cleanup_last', (array) get_option( 'perfmail_state', array() ) );
	}

	public function test_counts_carry_over_runs_into_one_event(): void {
		$ids = $this->log( 1200 );
		$this->age( $ids, 60 );

		CleanupJob::run( microtime( true ) - 1 );
		CleanupJob::run( microtime( true ) + 20 );

		$this->assertSame( array(), $this->ids() );
		$events = array_values(
			array_filter(
				Events::recent( 100, 'event' ),
				static fn( array $entry ): bool => 'cleanup' === $entry['type']
			)
		);
		$this->assertCount( 1, $events );
		$this->assertSame( 1200, $events[0]['data']['expired'] );
	}
}
