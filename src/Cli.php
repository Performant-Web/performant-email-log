<?php
/**
 * WP-CLI commands (SPEC §8 F10): list, test, prune and status. A person at the shell counts as the owner.
 *
 * @package Performant\EmailLog
 */

namespace Performant\EmailLog;

use Performant\EmailLog\Core\Events;
use Performant\EmailLog\Jobs\CleanupJob;

/**
 * Registered only under WP-CLI. Exit codes: 0 finished, 1 stopped on an error, 2 a value we refuse.
 */
final class Cli {

	private const BATCH   = 500;
	private const COLUMNS = array( 'id', 'created', 'status', 'to', 'subject', 'cause', 'error', 'source', 'origin' );

	/**
	 * Where output and errors go; tests replace them (WP_CLI is not loaded under PHPUnit).
	 *
	 * @var array{out: ?callable, fail: ?callable}
	 */
	public static array $io = array(
		'out'  => null,
		'fail' => null,
	);

	/**
	 * List logged emails, newest first.
	 *
	 * ## OPTIONS
	 *
	 * [--status=<status>]
	 * : sent, failed or unknown.
	 *
	 * [--search=<text>]
	 * : Part of a recipient address or the subject.
	 *
	 * [--after=<date>]
	 * : First day, YYYY-MM-DD, in the site's time zone.
	 *
	 * [--before=<date>]
	 * : Last day, YYYY-MM-DD, in the site's time zone.
	 *
	 * [--limit=<n>]
	 * : 1 to 1,000. Default 50.
	 *
	 * [--format=<format>]
	 * : table, json or csv. Default table.
	 *
	 * @param string[]             $args  Positional arguments (none).
	 * @param array<string,string> $assoc Options.
	 */
	public function list( array $args, array $assoc ): void {
		unset( $args );
		$status = $assoc['status'] ?? '';
		$format = $assoc['format'] ?? 'table';
		$limit  = $this->number( $assoc['limit'] ?? '50', 1, 1000, 'limit' );
		if ( '' !== $status && ! in_array( $status, array( 'sent', 'failed', 'unknown' ), true ) ) {
			self::fail( 'Unknown --status. Use sent, failed or unknown.', 2 );
		}
		if ( ! in_array( $format, array( 'table', 'json', 'csv' ), true ) ) {
			self::fail( 'Unknown --format. Use table, json or csv.', 2 );
		}
		$filters = array(
			'status' => $status,
			's'      => $assoc['search'] ?? '',
			'from'   => $this->date( $assoc['after'] ?? '', 'after' ),
			'to'     => $this->date( $assoc['before'] ?? '', 'before' ),
		);
		$this->ready_or_fail();
		$rows = LogQuery::list( $filters, 1, $limit );
		if ( '' !== Log::last_error() ) {
			self::fail( Log::last_error(), 1 );
		}
		self::format( $format, array_map( array( $this, 'item' ), $rows ) );
	}

	/**
	 * Send a test email and print what happened.
	 *
	 * ## OPTIONS
	 *
	 * <address>
	 * : Where to send it.
	 *
	 * @param string[]             $args  The address.
	 * @param array<string,string> $assoc Options (none).
	 */
	public function test( array $args, array $assoc ): void {
		unset( $assoc );
		$address = (string) ( $args[0] ?? '' );
		if ( ! is_email( $address ) ) {
			self::fail( 'That is not an email address.', 2 );
		}
		$this->ready_or_fail();
		$result = TestEmail::send( $address );
		self::out( $result['message'] );
		if ( ! $result['logged'] ) {
			if ( ! $result['wp_mail'] ) {
				self::fail( 'wp_mail() returned false.', 1 );
			}
			return;
		}
		if ( 'sent' !== $result['status'] ) {
			self::fail( 'Test email ' . $result['status'] . ( $result['cause'] ? ' (cause: ' . $result['cause'] . ')' : '' ) . '.', 1 );
		}
	}

	/**
	 * Delete logged emails: by the retention setting, by age, or all.
	 *
	 * ## OPTIONS
	 *
	 * [--days=<n>]
	 * : Delete rows older than n days (0 to 365) instead of the retention setting.
	 *
	 * [--all]
	 * : Delete every row.
	 *
	 * @param string[]             $args  Positional arguments (none).
	 * @param array<string,string> $assoc Options.
	 */
	public function prune( array $args, array $assoc ): void {
		unset( $args );
		$all  = isset( $assoc['all'] );
		$days = isset( $assoc['days'] ) ? $this->number( $assoc['days'], 0, 365, 'days' ) : null;
		if ( $all && null !== $days ) {
			self::fail( 'Use --days or --all, not both.', 2 );
		}
		$this->ready_or_fail();
		$before = LogQuery::count( array() );
		if ( $all ) {
			$this->delete_all();
		} elseif ( null !== $days ) {
			$this->delete_older( $days );
		} else {
			CleanupJob::run( PHP_FLOAT_MAX );
		}
		self::out( sprintf( 'Deleted %d logged emails.', $before - LogQuery::count( array() ) ) );
	}

	/**
	 * Print the status header and the 24-hour counts.
	 *
	 * @param string[]             $args  Positional arguments (none).
	 * @param array<string,string> $assoc Options (none).
	 */
	public function status( array $args, array $assoc ): void {
		unset( $args, $assoc );
		$error  = $this->ready();
		$main   = Status::main_line( $error );
		$notes  = Status::notes();
		$counts = LogQuery::counts_since( gmdate( 'Y-m-d H:i:s', time() - DAY_IN_SECONDS ) );
		self::out( Status::colour_with_notes( $main['colour'], $notes ) . ': ' . $main['text'] );
		foreach ( $notes as $note ) {
			self::out( $note['text'] );
		}
		$items = array();
		foreach ( $counts as $result => $n ) {
			$items[] = array(
				'result' => $result,
				'count'  => $n,
			);
		}
		self::format( 'table', $items, array( 'result', 'count' ) );
	}

	/**
	 * Set up this site's table when it has none (SPEC §11).
	 *
	 * @return string|null The install error, or null.
	 */
	private function ready(): ?string {
		return Lifecycle::ensure_site();
	}

	/**
	 * As ready(), but stops with exit 1 on an install error.
	 */
	private function ready_or_fail(): void {
		$error = $this->ready();
		if ( null !== $error ) {
			self::fail( $error, 1 );
		}
	}

	/**
	 * Delete every row, in batches.
	 */
	private function delete_all(): void {
		$total = 0;
		do {
			$done   = Log::delete_batch( self::BATCH );
			$total += $done;
		} while ( self::BATCH === $done );
		// Like CleanupJob: nothing deleted, nothing recorded.
		if ( $total > 0 ) {
			Events::record(
				'cleanup',
				array(
					'expired'  => $total,
					'over_cap' => 0,
				)
			);
		}
	}

	/**
	 * Delete rows older than n days, then trim to the cap.
	 *
	 * @param int $days Age in days.
	 */
	private function delete_older( int $days ): void {
		$cutoff   = gmdate( 'Y-m-d H:i:s', time() - $days * DAY_IN_SECONDS );
		$expired  = 0;
		$over_cap = 0;
		do {
			$done     = Log::delete_older_than( $cutoff, self::BATCH );
			$expired += $done;
		} while ( self::BATCH === $done );
		do {
			$done      = Log::trim_to( Log::cap(), self::BATCH );
			$over_cap += $done;
		} while ( self::BATCH === $done );
		if ( $expired + $over_cap > 0 ) {
			Events::record(
				'cleanup',
				array(
					'expired'  => $expired,
					'over_cap' => $over_cap,
				)
			);
		}
	}

	/**
	 * An integer option in a range, or exit 2.
	 *
	 * @param mixed  $value Raw value.
	 * @param int    $min   Lowest.
	 * @param int    $max   Highest.
	 * @param string $name  Option name.
	 */
	private function number( $value, int $min, int $max, string $name ): int {
		$text = is_string( $value ) ? $value : '';
		if ( ! ctype_digit( $text ) || (int) $text < $min || (int) $text > $max ) {
			self::fail( sprintf( '--%1$s must be a whole number from %2$d to %3$d.', $name, $min, $max ), 2 );
		}
		return (int) $text;
	}

	/**
	 * A YYYY-MM-DD date, '' when not given, or exit 2.
	 *
	 * @param string $value Raw value.
	 * @param string $name  Option name.
	 */
	private function date( string $value, string $name ): string {
		if ( '' === $value ) {
			return '';
		}
		$date = \DateTimeImmutable::createFromFormat( '!Y-m-d', $value );
		if ( false === $date || $date->format( 'Y-m-d' ) !== $value ) {
			self::fail( sprintf( '--%s must be a date as YYYY-MM-DD.', $name ), 2 );
		}
		return $value;
	}

	/**
	 * One row as the nine columns.
	 *
	 * @param array<string, string> $row A LogQuery::list() row.
	 * @return array<string, string>
	 */
	private function item( array $row ): array {
		$recipients = json_decode( (string) $row['recipients'], true );
		$to         = is_array( $recipients ) ? (array) ( $recipients['to'] ?? array() ) : array();
		return array(
			'id'      => (string) $row['id'],
			'created' => (string) $row['created'],
			'status'  => (string) $row['status'],
			'to'      => implode( ',', array_map( 'strval', $to ) ),
			'subject' => (string) $row['subject'],
			'cause'   => (string) ( $row['cause'] ?? '' ),
			'error'   => (string) ( $row['error'] ?? '' ),
			'source'  => (string) $row['source'],
			'origin'  => (string) $row['origin'],
		);
	}

	/**
	 * Print items as table, json or csv.
	 *
	 * @param string                           $format Format.
	 * @param array<int, array<string, mixed>> $items  Rows.
	 * @param string[]                         $fields Columns; the nine by default.
	 */
	private static function format( string $format, array $items, array $fields = self::COLUMNS ): void {
		if ( function_exists( '\WP_CLI\Utils\format_items' ) && null === self::$io['out'] ) {
			\WP_CLI\Utils\format_items( $format, $items, $fields );
			return;
		}
		if ( 'json' === $format ) {
			self::out( (string) wp_json_encode( $items ) );
			return;
		}
		$lines = array( implode( ',', $fields ) );
		foreach ( $items as $item ) {
			$cells   = array_map( static fn( $field ) => '"' . str_replace( '"', '""', (string) $item[ $field ] ) . '"', $fields );
			$lines[] = implode( ',', $cells );
		}
		self::out( implode( "\n", $lines ) );
	}

	/**
	 * Print a line.
	 *
	 * @param string $text The line.
	 */
	private static function out( string $text ): void {
		if ( null !== self::$io['out'] ) {
			( self::$io['out'] )( $text );
			return;
		}
		\WP_CLI::line( $text );
	}

	/**
	 * Stop with a message and an exit code.
	 *
	 * @param string $message What went wrong.
	 * @param int    $code    1 or 2.
	 */
	private static function fail( string $message, int $code ): void {
		if ( null !== self::$io['fail'] ) {
			( self::$io['fail'] )( $message, $code );
			return;
		}
		\WP_CLI::error( $message, $code );
	}
}
