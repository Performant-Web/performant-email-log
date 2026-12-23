<?php
/**
 * The log table's write side: insert a row, save its result, delete rows, trim to the cap. Reads are in LogQuery.
 *
 * @package Performant\EmailLog
 */

namespace Performant\EmailLog;

/**
 * Every call is tried once with $wpdb's error output suppressed, so a failure prints nothing and writes
 * nothing to debug.log; the database error is kept for Capture to store (SPEC §8 F1).
 */
final class Log {

	/** Columns a result may set; any other key is dropped. */
	private const RESULT_FIELDS = array( 'status', 'from_email', 'content_type', 'mailer', 'error', 'cause' );

	/**
	 * The database error of the last call; kept so Capture can store it (SPEC §8 F1).
	 *
	 * @var string
	 */
	private static string $last_error = '';

	/**
	 * Insert a row with status `unknown` and the current time as `created`.
	 *
	 * @param array<string, mixed> $columns The column values (Message::columns() plus origin and source).
	 * @return int|null The new id, or null when the insert failed.
	 */
	public static function insert( array $columns ): ?int {
		global $wpdb;

		// Plain prepared SQL, not $wpdb->insert()/update(): those look up the table's columns first, one
		// more query on every request that sends an email (SPEC §10: exactly two).
		$row   = array_merge(
			$columns,
			array(
				'created' => gmdate( 'Y-m-d H:i:s' ),
				'status'  => 'unknown',
			)
		);
		$parts = self::split( $row );
		$names = $parts[0];
		$marks = $parts[1];
		$args  = $parts[2];

		$state = self::silence();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare,WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber,PluginCheck.Security.DirectDB.UnescapedDBParameter -- Our own table, written once per email; placeholders built from our own column names (SPEC §10).
		$done = $wpdb->query( $wpdb->prepare( 'INSERT INTO %i (' . implode( ', ', array_fill( 0, count( $names ), '%i' ) ) . ') VALUES (' . implode( ', ', $marks ) . ')', array_merge( array( Lifecycle::table() ), $names, $args ) ) );
		$id   = false === $done ? null : (int) $wpdb->insert_id;
		self::finish( $state );

		if ( null !== $id && 0 === $id % 100 ) {
			self::cap_after( $id );
		}
		return $id;
	}

	/**
	 * The most rows the log keeps (SPEC §8 F8): the perfmail_max_rows filter, 10,000 by default, never under 100.
	 */
	public static function cap(): int {
		return max( 100, (int) apply_filters( 'perfmail_max_rows', 10000 ) );
	}

	/**
	 * After every hundredth insert, one DELETE of the rows past the cap. Its failure is not a failed
	 * insert: the row was logged, and the daily trim catches up. The insert's error is kept for Capture.
	 *
	 * @param int $id The id just inserted.
	 */
	private static function cap_after( int $id ): void {
		global $wpdb;

		$state = array( $wpdb->hide_errors(), $wpdb->suppress_errors( true ) );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Our own table, once per hundred emails (SPEC §10).
		$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE id <= %d', Lifecycle::table(), $id - self::cap() ) );
		$wpdb->show_errors( $state[0] );
		$wpdb->suppress_errors( $state[1] );
	}

	/**
	 * Delete up to $limit rows created before a time, oldest first.
	 *
	 * @param string $utc   Y-m-d H:i:s in UTC.
	 * @param int    $limit Rows at most.
	 * @return int How many rows were removed.
	 */
	public static function delete_older_than( string $utc, int $limit ): int {
		global $wpdb;

		$state = self::silence();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Our own table; the created index covers it (SPEC §10).
		$done = $wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE created < %s ORDER BY id LIMIT %d', Lifecycle::table(), $utc, $limit ) );
		self::finish( $state );

		return false === $done ? 0 : (int) $done;
	}

	/**
	 * Delete up to $limit of the oldest rows past the newest $cap.
	 *
	 * @param int $cap   Rows to keep.
	 * @param int $limit Rows at most.
	 * @return int How many rows were removed; 0 when the table holds no more than $cap.
	 */
	public static function trim_to( int $cap, int $limit ): int {
		global $wpdb;

		$state = self::silence();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Our own table; the primary key covers it.
		$edge = $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM %i ORDER BY id DESC LIMIT 1 OFFSET %d', Lifecycle::table(), $cap ) );
		$done = false;
		if ( null !== $edge ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Our own table; the primary key covers it.
			$done = $wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE id <= %d ORDER BY id LIMIT %d', Lifecycle::table(), (int) $edge, $limit ) );
		}
		self::finish( $state );

		return false === $done ? 0 : (int) $done;
	}

	/**
	 * Remove the content of up to $limit rows that hold some, oldest first (SPEC §8 F8).
	 *
	 * @param int $limit Rows at most.
	 * @return int How many rows were changed.
	 */
	public static function remove_content( int $limit ): int {
		global $wpdb;

		$state = self::silence();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Our own table, 500 rows a batch (SPEC §10).
		$done = $wpdb->query( $wpdb->prepare( "UPDATE %i SET body = NULL, headers = NULL, body_state = 'removed' WHERE body_state IN ('stored','cut') ORDER BY id LIMIT %d", Lifecycle::table(), $limit ) );
		self::finish( $state );

		return false === $done ? 0 : (int) $done;
	}

	/**
	 * Delete up to $limit rows, oldest first (SPEC §8 F8, Empty the log).
	 *
	 * @param int $limit Rows at most.
	 * @return int How many rows were removed.
	 */
	public static function delete_batch( int $limit ): int {
		global $wpdb;

		$state = self::silence();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Our own table; the primary key covers it.
		$done = $wpdb->query( $wpdb->prepare( 'DELETE FROM %i ORDER BY id LIMIT %d', Lifecycle::table(), $limit ) );
		self::finish( $state );

		return false === $done ? 0 : (int) $done;
	}

	/**
	 * Save a result on a row: one UPDATE, with only the keys a result may set.
	 *
	 * @param int                  $id     Row id.
	 * @param array<string, mixed> $fields Any of status, from_email, content_type, mailer, error, cause.
	 * @return bool Whether the update went through.
	 */
	public static function set_result( int $id, array $fields ): bool {
		global $wpdb;

		$data = array_intersect_key( $fields, array_flip( self::RESULT_FIELDS ) );
		if ( ! $data ) {
			return true;
		}
		list( $names, $marks, $args ) = self::split( $data );
		$sets                         = array();
		foreach ( $marks as $i => $mark ) {
			$sets[] = '%i = ' . $mark;
		}
		$params = array( Lifecycle::table() );
		foreach ( $names as $i => $name ) {
			$params[] = $name;
			if ( '%s' === $marks[ $i ] ) {
				$params[] = array_shift( $args );
			}
		}
		$params[] = $id;
		$state    = self::silence();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare,WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber,PluginCheck.Security.DirectDB.UnescapedDBParameter -- Our own table, written once per email; placeholders built from our own column names (SPEC §10).
		$done = $wpdb->query( $wpdb->prepare( 'UPDATE %i SET ' . implode( ', ', $sets ) . ' WHERE id = %d', $params ) );
		self::finish( $state );

		return false !== $done;
	}

	/**
	 * Delete rows by id, content and all; ids that don't exist are ignored.
	 *
	 * @param int[] $ids Row ids.
	 * @return int How many rows were removed.
	 */
	public static function delete( array $ids ): int {
		global $wpdb;

		$ids = array_values( array_unique( array_filter( array_map( 'intval', $ids ), static fn( int $id ): bool => $id > 0 ) ) );
		if ( ! $ids ) {
			return 0;
		}
		$state = self::silence();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare,WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber,PluginCheck.Security.DirectDB.UnescapedDBParameter -- Our own table; one placeholder per integer id.
		$done = $wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE id IN (' . implode( ', ', array_fill( 0, count( $ids ), '%d' ) ) . ')', array_merge( array( Lifecycle::table() ), $ids ) ) );
		self::finish( $state );

		return false === $done ? 0 : (int) $done;
	}

	/**
	 * The database error text of the last call, or an empty string after a success.
	 */
	public static function last_error(): string {
		return self::$last_error;
	}

	/**
	 * Hide $wpdb's error output for one call and remember what it was.
	 *
	 * @return array{0: bool, 1: bool} The previous show_errors and suppress_errors values.
	 */
	public static function silence(): array {
		global $wpdb;

		self::$last_error = '';
		$show             = $wpdb->hide_errors();
		$suppress         = $wpdb->suppress_errors( true );
		return array( $show, $suppress );
	}

	/**
	 * Put back the error output settings and keep the error of the call just made.
	 *
	 * @param array{0: bool, 1: bool} $state What silence() returned.
	 */
	public static function finish( array $state ): void {
		global $wpdb;

		self::$last_error = (string) $wpdb->last_error;
		$wpdb->show_errors( $state[0] );
		$wpdb->suppress_errors( $state[1] );
	}

	/**
	 * Column names, placeholders and values for a write: NULL is written as the word NULL, the rest as strings.
	 *
	 * @param array<string, mixed> $data Column values.
	 * @return array{0: string[], 1: string[], 2: string[]} Names, one placeholder each, and the values for the %s ones.
	 */
	private static function split( array $data ): array {
		$names = array();
		$marks = array();
		$args  = array();
		foreach ( $data as $name => $value ) {
			$names[] = (string) $name;
			if ( null === $value ) {
				$marks[] = 'NULL';
			} else {
				$marks[] = '%s';
				$args[]  = (string) $value;
			}
		}
		return array( $names, $marks, $args );
	}
}
