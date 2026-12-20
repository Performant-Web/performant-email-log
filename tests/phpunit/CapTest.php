<?php
/**
 * The cap (SPEC §8 F8): the delete after every hundredth insert and the CleanupJob's trim.
 *
 * @package Performant\EmailLog
 */

namespace Performant\EmailLog\Tests;

use Performant\EmailLog\Jobs\CleanupJob;
use Performant\EmailLog\Log;

/**
 * Covers Log::cap(), the delete in Log::insert() and Log::trim_to().
 */
class CapTest extends CleanupTestCase {

	public function set_up() {
		parent::set_up();
		add_filter( 'perfmail_max_rows', array( $this, 'two_hundred' ) );
	}

	public function tear_down() {
		remove_filter( 'perfmail_max_rows', array( $this, 'two_hundred' ) );
		parent::tear_down();
	}

	public function two_hundred(): int {
		return 200;
	}

	public function test_inserts_keep_the_table_within_the_cap_plus_99(): void {
		$this->log( 350 );
		$this->assertSame( range( 101, 350 ), $this->ids() );

		$this->log( 50 );
		$this->assertSame( range( 201, 400 ), $this->ids() );
	}

	public function test_the_job_trims_to_the_cap(): void {
		$this->log( 350 );

		$this->assertFalse( CleanupJob::run( microtime( true ) + 20 ) );

		$this->assertSame( range( 151, 350 ), $this->ids() );
	}

	public function test_the_hundredth_insert_costs_one_more_query(): void {
		$this->log( 98 );
		$ninety_ninth = $this->queries_of_ours(
			function (): void {
				$this->log( 1 );
			}
		);
		$hundredth    = $this->queries_of_ours(
			function (): void {
				$this->log( 1 );
			}
		);
		$this->assertSame( $ninety_ninth + 1, $hundredth );
	}

	public function test_a_cap_under_100_counts_as_100(): void {
		add_filter( 'perfmail_max_rows', static fn(): int => 50, 20 );
		$this->assertSame( 100, Log::cap() );
	}
}
