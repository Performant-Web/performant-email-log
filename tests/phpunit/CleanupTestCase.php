<?php
/**
 * Shared set-up for the retention and cap tests: a fresh table and rows written through Log::insert().
 *
 * @package Performant\EmailLog
 */

namespace Performant\EmailLog\Tests;

use Performant\EmailLog\Core\Jobs;
use Performant\EmailLog\Jobs\CleanupJob;
use Performant\EmailLog\Lifecycle;
use Performant\EmailLog\Log;
use WP_UnitTestCase;

/**
 * A fresh log table (ids from 1) for each test, and no pending job runs.
 */
abstract class CleanupTestCase extends WP_UnitTestCase {

	public function set_up() {
		parent::set_up();
		// CREATE/DROP TABLE commit implicitly: run without temporary-table rewriting.
		remove_filter( 'query', array( $this, '_create_temporary_tables' ) );
		remove_filter( 'query', array( $this, '_drop_temporary_tables' ) );
		$this->drop();
		Jobs::use_runner( 'wp-cron' );
		Lifecycle::activate( false );
		Jobs::unschedule_all();
		delete_option( Jobs::STATE_OPTION );
		delete_option( 'perfmail_state' );
		delete_option( 'perfmail_events' );
		delete_option( 'perfmail_settings' );
		CleanupJob::register();
	}

	public function tear_down() {
		$this->drop();
		Jobs::unschedule_all();
		Jobs::use_runner( null );
		parent::tear_down();
	}

	private function drop(): void {
		global $wpdb;
		$wpdb->query( 'DROP TABLE IF EXISTS ' . Lifecycle::table() ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.DirectDatabaseQuery
		delete_option( 'perfmail_db_version' );
	}

	/**
	 * Log $count emails through Log::insert().
	 *
	 * @param int $count How many.
	 * @return int[] Their ids.
	 */
	protected function log( int $count ): array {
		$ids = array();
		for ( $i = 0; $i < $count; $i++ ) {
			$ids[] = (int) Log::insert(
				array(
					'recipients' => '{"to":["ann@lab.test"],"cc":[],"bcc":[]}',
					'addresses'  => ' ann@lab.test ',
					'subject'    => 'Hello',
					'source'     => 'core',
					'origin'     => 'site',
				)
			);
		}
		return $ids;
	}

	/**
	 * Move rows back in time.
	 *
	 * @param int[] $ids  Row ids.
	 * @param int   $days Days ago.
	 */
	protected function age( array $ids, int $days ): void {
		global $wpdb;
		$created = gmdate( 'Y-m-d H:i:s', time() - $days * DAY_IN_SECONDS );
		$wpdb->query( $wpdb->prepare( 'UPDATE ' . Lifecycle::table() . ' SET created = %s WHERE id IN (' . implode( ',', array_map( 'intval', $ids ) ) . ')', $created ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery
	}

	/**
	 * The ids in the table, lowest first.
	 *
	 * @return int[]
	 */
	protected function ids(): array {
		global $wpdb;
		return array_map( 'intval', $wpdb->get_col( 'SELECT id FROM ' . Lifecycle::table() . ' ORDER BY id' ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.DirectDatabaseQuery
	}

	/**
	 * Count the queries of ours (naming perfmail_log or perfmail_state) that $run makes.
	 *
	 * @param callable $run The code to measure.
	 */
	protected function queries_of_ours( callable $run ): int {
		$count  = 0;
		$filter = static function ( $sql ) use ( &$count ) {
			if ( str_contains( (string) $sql, 'perfmail_log' ) || str_contains( (string) $sql, 'perfmail_state' ) ) {
				++$count;
			}
			return $sql;
		};
		add_filter( 'query', $filter );
		$run();
		remove_filter( 'query', $filter );
		return $count;
	}
}
