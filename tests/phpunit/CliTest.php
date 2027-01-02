<?php
/**
 * WP-CLI commands (SPEC §8 F10).
 *
 * @package Performant\EmailLog
 */

namespace Performant\EmailLog\Tests;

use Performant\EmailLog\Cli;
use Performant\EmailLog\Core\Events;
use Performant\EmailLog\Log;
use Performant\EmailLog\LogQuery;

/**
 * Covers src/Cli.php with the WP-CLI output and exit layer replaced.
 */
class CliTest extends CleanupTestCase {

	/**
	 * Lines printed.
	 *
	 * @var string[]
	 */
	private array $lines = array();

	public function set_up() {
		parent::set_up();
		$this->lines = array();
		Cli::$io     = array(
			'out'  => function ( string $text ) {
				$this->lines[] = $text;
			},
			'fail' => function ( string $message, int $code ) {
				throw new \RuntimeException( $message, $code ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped
			},
		);
		perfmail_lab_install();
		perfmail_lab_reset();
	}

	public function tear_down() {
		Cli::$io = array(
			'out'  => null,
			'fail' => null,
		);
		perfmail_lab_reset();
		parent::tear_down();
	}

	/**
	 * Run a command; returns its exit code.
	 *
	 * @param string   $command list, test, prune or status.
	 * @param string[] $args    Positional arguments.
	 * @param array    $assoc   Options.
	 */
	private function run_cli( string $command, array $args = array(), array $assoc = array() ): int {
		try {
			( new Cli() )->$command( $args, $assoc );
		} catch ( \RuntimeException $e ) {
			return $e->getCode();
		}
		return 0;
	}

	private function age_row( int $id, int $days ): void {
		global $wpdb;
		$wpdb->update( \Performant\EmailLog\Lifecycle::table(), array( 'created' => gmdate( 'Y-m-d H:i:s', time() - $days * DAY_IN_SECONDS ) ), array( 'id' => $id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	}

	public function test_list_failed_csv_newest_first(): void {
		$ids = $this->log( 40 );
		foreach ( array_slice( $ids, 0, 7 ) as $i => $id ) {
			Log::set_result( $id, array( 'status' => 'failed' ) );
			$this->age_row( $id, 7 - $i );
		}
		$options = array(
			'status' => 'failed',
			'format' => 'csv',
		);
		$this->assertSame( 0, $this->run_cli( 'list', array(), $options ) );
		$rows = array_map( static fn( $line ) => str_getcsv( $line, ',', '"', '' ), explode( "\n", $this->lines[0] ) );
		$this->assertCount( 8, $rows );
		$this->assertSame( array( 'id', 'created', 'status', 'to', 'subject', 'cause', 'error', 'source', 'origin' ), $rows[0] );
		$this->assertSame( (string) $ids[6], $rows[1][0], 'The newest failure comes first.' );
		$this->assertSame( 'ann@lab.test', $rows[1][3] );
	}

	public function test_list_refuses_bad_values_with_exit_2(): void {
		$this->log( 1 );
		$this->assertSame( 2, $this->run_cli( 'list', array(), array( 'limit' => '0' ) ) );
		$this->assertSame( 2, $this->run_cli( 'list', array(), array( 'limit' => 'x' ) ) );
		$this->assertSame( 2, $this->run_cli( 'list', array(), array( 'status' => 'bounced' ) ) );
		$this->assertSame( 2, $this->run_cli( 'list', array(), array( 'format' => 'yaml' ) ) );
		$this->assertSame( 2, $this->run_cli( 'list', array(), array( 'after' => '2026-13-01' ) ) );
	}

	public function test_list_with_no_rows_exits_0(): void {
		$this->assertSame( 0, $this->run_cli( 'list', array(), array( 'format' => 'json' ) ) );
		$this->assertSame( '[]', $this->lines[0] );
	}

	public function test_test_command_exit_codes(): void {
		$this->assertSame( 2, $this->run_cli( 'test', array( 'not-an-address' ) ) );
		$this->assertSame( 0, $this->run_cli( 'test', array( 'owner@lab.test' ) ) );
		$this->assertSame( 1, $this->run_cli( 'test', array( 'auth@lab.test' ) ) );
		$this->assertStringContainsString( 'auth', implode( "\n", $this->lines ) );
	}

	public function test_prune_refuses_days_with_all(): void {
		$both = array(
			'days' => '0',
			'all'  => true,
		);
		$this->assertSame( 2, $this->run_cli( 'prune', array(), $both ) );
		$this->assertSame( 2, $this->run_cli( 'prune', array(), array( 'days' => '366' ) ) );
	}

	public function test_prune_days_keeps_newer_rows(): void {
		$ids = $this->log( 2 );
		$this->age_row( $ids[0], 31 );
		$this->age_row( $ids[1], 29 );
		$this->assertSame( 0, $this->run_cli( 'prune', array(), array( 'days' => '30' ) ) );
		$this->assertSame( array( 'Deleted 1 logged emails.' ), $this->lines );
		$this->assertNull( LogQuery::get( $ids[0] ) );
		$this->assertNotNull( LogQuery::get( $ids[1] ) );
	}

	public function test_prune_all_empties_the_log(): void {
		$this->log( 1200 );
		$this->assertSame( 0, $this->run_cli( 'prune', array(), array( 'all' => true ) ) );
		$this->assertSame( 0, LogQuery::count( array() ) );
		$this->assertSame( array( 'Deleted 1200 logged emails.' ), $this->lines );
	}

	public function test_prune_all_on_empty_log_records_no_event(): void {
		$before = count( Events::recent( 1000 ) );
		$this->assertSame( 0, $this->run_cli( 'prune', array(), array( 'all' => true ) ) );
		$this->assertSame( array( 'Deleted 0 logged emails.' ), $this->lines );
		$this->assertCount( $before, Events::recent( 1000 ) );
	}

	public function test_prune_all_records_one_cleanup_event(): void {
		$this->log( 3 );
		$before = count( Events::recent( 1000 ) );
		$this->assertSame( 0, $this->run_cli( 'prune', array(), array( 'all' => true ) ) );
		$recent = Events::recent( 1000 );
		$this->assertCount( $before + 1, $recent );
		$this->assertSame( 'cleanup', $recent[0]['type'] );
		$this->assertSame( 3, $recent[0]['data']['expired'] );
		$this->assertSame( 0, $recent[0]['data']['over_cap'] );
	}

	public function test_status_prints_colour_and_main_line_on_red(): void {
		$ids = $this->log( 2 );
		foreach ( $ids as $id ) {
			Log::set_result( $id, array( 'status' => 'failed' ) );
		}
		$this->assertSame( 0, $this->run_cli( 'status' ) );
		$this->assertStringStartsWith( 'red: No email was sent in the last 24 hours', $this->lines[0] );
	}
}
