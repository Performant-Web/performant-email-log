<?php
/**
 * The CSV export's rows and cells (SPEC §8 F11).
 *
 * @package Performant\EmailLog
 */

namespace Performant\EmailLog\Tests;

use Performant\EmailLog\Core\Events;
use Performant\EmailLog\Export;
use Performant\EmailLog\Log;
use Performant\EmailLog\LogQuery;

/**
 * Covers the columns, the escaping, the filters, the 10,000 limit and the database-error stop.
 */
class ExportTest extends CleanupTestCase {

	private const NAMES = array( 'id', 'created', 'status', 'origin', 'to', 'cc', 'bcc', 'from', 'subject', 'cause', 'error', 'source', 'mailer', 'attachments' );

	/**
	 * Run the export into memory and return the text after the byte-order mark.
	 *
	 * @param array<string, string> $filters Filters.
	 */
	private function export( array $filters = array() ): string {
		$stream = fopen( 'php://memory', 'w+' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen
		Export::write( $stream, $filters );
		rewind( $stream );
		$text = (string) stream_get_contents( $stream );
		fclose( $stream ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
		$this->assertSame( "\xEF\xBB\xBF", substr( $text, 0, 3 ) );
		return substr( $text, 3 );
	}

	/**
	 * Parse the file into rows keyed by column name, header first.
	 *
	 * @param string $csv The file after the mark.
	 * @return array<int, array<string, string>>
	 */
	private function parse( string $csv ): array {
		$stream = fopen( 'php://memory', 'w+' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen
		fwrite( $stream, $csv ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite
		rewind( $stream );
		$rows  = array();
		$cells = fgetcsv( $stream, 0, ',', '"', '' );
		while ( false !== $cells ) {
			$rows[] = $cells;
			$cells  = fgetcsv( $stream, 0, ',', '"', '' );
		}
		fclose( $stream ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
		$header = array_shift( $rows );
		$this->assertSame( self::NAMES, $header );
		return array_map( static fn( array $r ): array => array_combine( self::NAMES, $r ), $rows );
	}

	private function small(): void {
		$this->assertCount( 40, require dirname( __DIR__ ) . '/fixtures/emails.php' );
	}

	/**
	 * Log one row with the given columns.
	 *
	 * @param array<string, string> $columns Columns.
	 */
	private function put( array $columns ): int {
		return (int) Log::insert(
			array_merge(
				array(
					'recipients' => '{"to":["ann@lab.test"],"cc":[],"bcc":[]}',
					'addresses'  => ' ann@lab.test ',
					'subject'    => 'Hello',
					'source'     => 'core',
					'origin'     => 'site',
				),
				$columns
			)
		);
	}

	public function test_the_whole_log_is_written_newest_first_with_every_column(): void {
		$this->small();

		$csv  = $this->export();
		$rows = $this->parse( $csv );

		$this->assertSame( 41, count( array_filter( explode( "\r\n", $csv ) ) ) );
		$this->assertCount( 40, $rows );
		$sorted = $rows;
		usort( $sorted, static fn( $a, $b ) => array( $b['created'], (int) $b['id'] ) <=> array( $a['created'], (int) $a['id'] ) );
		$this->assertSame( $sorted, $rows );
		$this->assertSame( 'user39@lab.test', $rows[39]['to'] );
	}

	public function test_the_filters_select_the_rows_the_list_shows(): void {
		$this->small();

		$failed = $this->parse( $this->export( array( 'status' => 'failed' ) ) );
		$this->assertCount( 7, $failed );
		$this->assertSame( array( 'failed' ), array_unique( array_column( $failed, 'status' ) ) );

		$search = array( 's' => 'ann@' );
		$listed = array_column( LogQuery::list( $search, 1, 100 ), 'id' );
		$this->assertSame( array_map( 'intval', $listed ), array_map( 'intval', array_column( $this->parse( $this->export( $search ) ), 'id' ) ) );

		$day  = wp_date( 'Y-m-d', time() - 2 * DAY_IN_SECONDS );
		$days = array(
			'from' => $day,
			'to'   => $day,
		);
		$this->assertSame( LogQuery::count( $days ), count( $this->parse( $this->export( $days ) ) ) );
		$this->assertGreaterThan( 0, LogQuery::count( $days ) );
	}

	public function test_no_message_content_leaves_the_log(): void {
		$this->put(
			array(
				'body'       => 'SECRET-BODY-TEXT',
				'body_state' => 'stored',
				'headers'    => 'Reply-To: secret@lab.test',
			)
		);

		$csv = $this->export();

		$this->assertStringNotContainsString( 'SECRET-BODY-TEXT', $csv );
		$this->assertStringNotContainsString( 'Reply-To', $csv );
		$this->assertSame( 'id,created,status,origin,to,cc,bcc,from,subject,cause,error,source,mailer,attachments', strtok( $csv, "\r" ) );
		$this->assertStringNotContainsString( 'stored', $csv );
	}

	public function test_cells_are_neutralised_and_quoted(): void {
		$this->put( array( 'subject' => '=HYPERLINK("http://lab.test","x")' ) );
		$this->put(
			array(
				'subject' => 'Order, "rush"',
				'error'   => '@evil',
			)
		);
		$this->put( array( 'subject' => "Two\nlines" ) );
		$this->put(
			array(
				'recipients'  => '{"to":["a@lab.test","b@lab.test"],"cc":["c@lab.test"],"bcc":[],"more":3}',
				'attachments' => '["a.pdf","b.png"]',
			)
		);

		$rows = array_column( $this->parse( $this->export() ), null, 'id' );
		$ids  = array_keys( $rows );
		sort( $ids );

		$this->assertSame( '\'=HYPERLINK("http://lab.test","x")', $rows[ $ids[0] ]['subject'] );
		$this->assertSame( 'Order, "rush"', $rows[ $ids[1] ]['subject'] );
		$this->assertSame( "'@evil", $rows[ $ids[1] ]['error'] );
		$this->assertSame( "Two\nlines", $rows[ $ids[2] ]['subject'] );
		$this->assertSame( 'a@lab.test b@lab.test', $rows[ $ids[3] ]['to'] );
		$this->assertSame( 'c@lab.test', $rows[ $ids[3] ]['cc'] );
		$this->assertSame( 'a.pdf b.png', $rows[ $ids[3] ]['attachments'] );
		$this->assertStringContainsString( '"Order, ""rush"""', $this->export() );
	}

	public function test_ten_thousand_rows_are_written_in_twenty_content_free_queries(): void {
		global $wpdb;
		$this->assertSame( 10000, require dirname( __DIR__ ) . '/fixtures/emails-large.php' );
		$this->log( 5 );
		$seen   = array();
		$filter = static function ( $sql ) use ( &$seen ) {
			if ( str_contains( (string) $sql, 'perfmail_log' ) ) {
				$seen[] = (string) $sql;
			}
			return $sql;
		};
		add_filter( 'query', $filter );
		$csv = $this->export();
		remove_filter( 'query', $filter );

		$this->assertCount( 10000, $this->parse( $csv ) );
		$this->assertCount( 20, $seen );
		foreach ( $seen as $sql ) {
			$this->assertDoesNotMatchRegularExpression( '/\bbody\b|\bheaders\b|SELECT\s+\*/i', $sql );
		}
	}

	public function test_a_database_error_stops_the_file_after_the_last_whole_batch(): void {
		$this->log( 1600 );
		$calls  = 0;
		$filter = static function ( $sql ) use ( &$calls ) {
			if ( str_contains( (string) $sql, 'ORDER BY created DESC' ) && 3 === ++$calls ) {
				return 'SELEC broken';
			}
			return $sql;
		};
		add_filter( 'query', $filter );
		$csv = $this->export();
		remove_filter( 'query', $filter );

		$this->assertCount( 1000, $this->parse( $csv ) );
		$failures = Events::recent( 10, 'failure' );
		$this->assertCount( 1, $failures );
		$this->assertSame( 'export', $failures[0]['type'] );
		$this->assertSame( 'db_error', $failures[0]['message'] );
		$this->assertSame( array( 'rows' => 1000 ), $failures[0]['data'] );
		$this->assertCount( 0, Events::recent( 10, 'event' ) );
	}

	public function test_a_finished_export_records_one_event_with_the_row_count_only(): void {
		$this->log( 3 );

		$this->export();

		$events = Events::recent( 10, 'event' );
		$this->assertCount( 1, $events );
		$this->assertSame( 'export', $events[0]['type'] );
		$this->assertSame( array( 'rows' => 3 ), $events[0]['data'] );
	}

	public function test_an_empty_log_gives_the_header_line_only(): void {
		$csv = $this->export();

		$this->assertSame( 1, count( array_filter( explode( "\r\n", $csv ) ) ) );
	}
}
