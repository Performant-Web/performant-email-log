<?php
/**
 * The CSV export's rows and cells (SPEC §8 F11).
 *
 * @package Performant\EmailLog
 */

namespace Performant\EmailLog;

use Performant\EmailLog\Core\Events;

/**
 * Writes the logged emails the filters select to a stream, 500 rows at a time, never message content.
 * The caller (the request's handler) checks the capability and nonce first.
 */
final class Export {

	public const MAX_ROWS = 10000;

	public const BATCH = 500;

	private const COLUMNS = array( 'id', 'created', 'status', 'origin', 'to', 'cc', 'bcc', 'from', 'subject', 'cause', 'error', 'source', 'mailer', 'attachments' );

	/**
	 * Write the byte-order mark, the header line and up to MAX_ROWS rows.
	 *
	 * @param resource              $stream  An open stream.
	 * @param array<string, string> $filters As for LogQuery::list().
	 * @return int Rows written.
	 */
	public static function write( $stream, array $filters ): int {
		fwrite( $stream, "\xEF\xBB\xBF" . self::line( self::COLUMNS ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite -- A stream the caller opened.

		$written = 0;
		$after   = null;
		while ( $written < self::MAX_ROWS ) {
			$rows = LogQuery::batch( $filters, $after, min( self::BATCH, self::MAX_ROWS - $written ) );
			if ( null === $rows ) {
				Events::failure( 'export', 'db_error', array( 'rows' => $written ) );
				return $written;
			}
			foreach ( $rows as $row ) {
				fwrite( $stream, self::line( self::cells( $row ) ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite -- A stream the caller opened.
			}
			$written += count( $rows );
			if ( count( $rows ) < self::BATCH ) {
				break;
			}
			$last  = end( $rows );
			$after = array(
				'created' => (string) $last['created'],
				'id'      => (int) $last['id'],
			);
		}

		Events::record( 'export', array( 'rows' => $written ) );
		return $written;
	}

	/**
	 * One row's cells, in column order.
	 *
	 * @param array<string, string|null> $row A row from LogQuery::batch().
	 * @return string[]
	 */
	private static function cells( array $row ): array {
		$people = json_decode( (string) $row['recipients'], true );
		$people = is_array( $people ) ? $people : array();
		$files  = json_decode( (string) $row['attachments'], true );

		return array(
			(string) $row['id'],
			(string) $row['created'],
			(string) $row['status'],
			(string) $row['origin'],
			self::names( $people['to'] ?? array() ),
			self::names( $people['cc'] ?? array() ),
			self::names( $people['bcc'] ?? array() ),
			(string) $row['from_email'],
			(string) $row['subject'],
			(string) $row['cause'],
			(string) $row['error'],
			(string) $row['source'],
			(string) $row['mailer'],
			self::names( $files ),
		);
	}

	/**
	 * A list of strings as one space-separated cell.
	 *
	 * @param mixed $items Decoded JSON.
	 */
	private static function names( $items ): string {
		return is_array( $items ) ? implode( ' ', array_filter( array_map( 'strval', array_filter( $items, 'is_scalar' ) ) ) ) : '';
	}

	/**
	 * One CSV line, with RFC 4180 quoting and a quote in front of a cell a spreadsheet would run as a formula.
	 * Not fputcsv(): its escape character mangles a backslash before a quote.
	 *
	 * @param string[] $cells The cells.
	 */
	private static function line( array $cells ): string {
		$out = array();
		foreach ( $cells as $cell ) {
			if ( '' !== $cell && false !== strpos( "=+-@\t\r", $cell[0] ) ) {
				$cell = "'" . $cell;
			}
			if ( preg_match( '/[",\r\n]/', $cell ) ) {
				$cell = '"' . str_replace( '"', '""', $cell ) . '"';
			}
			$out[] = $cell;
		}
		return implode( ',', $out ) . "\r\n";
	}
}
