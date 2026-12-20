<?php
/**
 * The log table's write side and single-row read: insert a row, save its result, read one back.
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

	/** Columns that are never handed back by get(): the plain address copy and the stored content. */
	private const HIDDEN_FIELDS = array( 'addresses', 'body', 'headers' );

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
	 * How many rows hold message content (body_state stored or cut).
	 */
	public static function count_content(): int {
		global $wpdb;

		$state = self::silence();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Our own table, on the Settings tab and at a purge's start.
		$count = $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM %i WHERE body_state IN ('stored','cut')", Lifecycle::table() ) );
		self::finish( $state );

		return (int) $count;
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
	 * One row as an array, shaped like the `$record` of the perfmail_result action (SPEC §9).
	 *
	 * @param int $id Row id.
	 * @return array<string, mixed>|null Null when there is no such row.
	 */
	public static function get( int $id ): ?array {
		global $wpdb;

		$state = self::silence();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Our own table; read only when a perfmail_result callback runs.
		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d', Lifecycle::table(), $id ), ARRAY_A );
		self::finish( $state );

		if ( ! is_array( $row ) ) {
			return null;
		}
		foreach ( self::HIDDEN_FIELDS as $field ) {
			unset( $row[ $field ] );
		}
		$row['recipients']  = self::decode( $row['recipients'] ?? null );
		$row['attachments'] = self::decode( $row['attachments'] ?? null );

		return $row;
	}

	/**
	 * One whole row for the email view: body and headers kept, recipients and attachments decoded (SPEC §8 F4).
	 *
	 * @param int $id Row id.
	 * @return array<string, mixed>|null Null when there is no such row.
	 */
	public static function find( int $id ): ?array {
		global $wpdb;

		$state = self::silence();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Our own table; one row, only when the email view is opened.
		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d', Lifecycle::table(), $id ), ARRAY_A );
		self::finish( $state );

		if ( ! is_array( $row ) ) {
			return null;
		}
		$row['recipients']  = self::decode( $row['recipients'] ?? null );
		$row['attachments'] = self::decode( $row['attachments'] ?? null );

		return $row;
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
	 * Rows whose To, Cc or Bcc holds exactly this address, oldest id first (SPEC §8 F9). The body comes back
	 * only for a row with stored content; the header lines never.
	 *
	 * @param string $address A valid address, already trimmed and lower-cased.
	 * @param int    $limit   Rows at most.
	 * @param int    $offset  Rows to skip.
	 * @return array<int, array<string, string|null>> id, created, subject, status, recipients, body_state, body.
	 */
	public static function matching( string $address, int $limit, int $offset ): array {
		global $wpdb;

		$state = self::silence();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Our own table, 500 rows a page, from the privacy tools only (SPEC §10).
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT id, created, subject, status, recipients, body_state, CASE WHEN body_state IN ('stored','cut') THEN body END AS body FROM %i WHERE addresses LIKE %s ORDER BY id LIMIT %d OFFSET %d", Lifecycle::table(), '% ' . $wpdb->esc_like( $address ) . ' %', $limit, $offset ), ARRAY_A );
		self::finish( $state );

		return is_array( $rows ) ? $rows : array();
	}

	/**
	 * The ids of up to $limit rows whose To, Cc or Bcc holds exactly this address, oldest first.
	 *
	 * @param string $address A valid address, already trimmed and lower-cased.
	 * @param int    $limit   Ids at most.
	 * @return int[]
	 */
	public static function matching_ids( string $address, int $limit ): array {
		global $wpdb;

		$state = self::silence();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Our own table, 500 ids a page, from the privacy eraser only (SPEC §10).
		$ids = $wpdb->get_col( $wpdb->prepare( 'SELECT id FROM %i WHERE addresses LIKE %s ORDER BY id LIMIT %d', Lifecycle::table(), '% ' . $wpdb->esc_like( $address ) . ' %', $limit ) );
		self::finish( $state );

		return array_map( 'intval', is_array( $ids ) ? $ids : array() );
	}

	/**
	 * One page of the list, newest first. Never selects body or headers (SPEC §9); `has_type` only says whether the headers hold a Content-Type: line.
	 *
	 * @param array<string, string> $filters status, from, to (Y-m-d) and s.
	 * @param int                   $page     Page number, from 1.
	 * @param int                   $per_page Rows a page.
	 * @return array<int, array<string, string>>
	 */
	public static function list( array $filters, int $page, int $per_page ): array {
		global $wpdb;

		list( $where, $args ) = self::where( $filters );

		// has_type answers Send again's line 6 without selecting the headers themselves (SPEC §8 F6).
		$type_lines = array( 'content-type:%', '%' . "\n" . 'content-type:%' );
		$args       = array_merge( $type_lines, array( Lifecycle::table() ), $args, array( $per_page, max( 0, $page - 1 ) * $per_page ) );
		$state      = self::silence();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare,WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber,PluginCheck.Security.DirectDB.UnescapedDBParameter -- Our own table; the WHERE text is built from fixed fragments with placeholders (SPEC §10).
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT id, created, status, cause, recipients, subject, source, origin, body_state, attachments, mailer, ( LOWER( headers ) LIKE %s OR LOWER( headers ) LIKE %s ) AS has_type FROM %i' . $where . ' ORDER BY created DESC, id DESC LIMIT %d OFFSET %d', $args ), ARRAY_A );
		self::finish( $state );

		return is_array( $rows ) ? $rows : array();
	}

	/**
	 * How many rows match the filters.
	 *
	 * @param array<string, string> $filters As for list().
	 */
	public static function count( array $filters ): int {
		global $wpdb;

		list( $where, $args ) = self::where( $filters );
		$state                = self::silence();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare,WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber,PluginCheck.Security.DirectDB.UnescapedDBParameter -- Our own table; fixed fragments (SPEC §10).
		$count = $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i' . $where, array_merge( array( Lifecycle::table() ), $args ) ) );
		self::finish( $state );

		return (int) $count;
	}

	/**
	 * How many rows of each result were created at or after a time, leaving out the alert email's own rows.
	 *
	 * @param string $utc Y-m-d H:i:s in UTC.
	 * @return array{sent: int, failed: int, unknown: int}
	 */
	public static function counts_since( string $utc ): array {
		global $wpdb;

		$state = self::silence();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Our own table; the status_created index covers it (SPEC §10).
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT status, COUNT(*) AS n FROM %i WHERE created >= %s AND origin <> 'alert' GROUP BY status", Lifecycle::table(), $utc ), ARRAY_A );
		self::finish( $state );

		$counts = array(
			'sent'    => 0,
			'failed'  => 0,
			'unknown' => 0,
		);
		foreach ( is_array( $rows ) ? $rows : array() as $row ) {
			if ( isset( $counts[ $row['status'] ] ) ) {
				$counts[ $row['status'] ] = (int) $row['n'];
			}
		}
		return $counts;
	}

	/**
	 * For the diagnostics block (SPEC §8 F10), in one query: the rows in the table, the newest row's mailer, and how many
	 * rows of each result and cause were created at or after a time, leaving out the alert email's own rows.
	 *
	 * @param string $utc Y-m-d H:i:s in UTC.
	 * @return array{rows: int, mailer: string, recent: array<string, array<string, int>>} `recent`: result, then cause
	 *                                                                                      ('' for none), to a count.
	 */
	public static function counts_by_cause_since( string $utc ): array {
		global $wpdb;

		$state = self::silence();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Our own table, capped at Log::cap() rows (SPEC §10).
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT status, cause, COUNT(*) AS n, SUM( created >= %s AND origin <> 'alert' ) AS recent, (SELECT mailer FROM %i ORDER BY id DESC LIMIT 1) AS mailer FROM %i GROUP BY status, cause", $utc, Lifecycle::table(), Lifecycle::table() ), ARRAY_A );
		self::finish( $state );

		$counts = array(
			'rows'   => 0,
			'mailer' => '',
			'recent' => array(),
		);
		foreach ( is_array( $rows ) ? $rows : array() as $row ) {
			$counts['rows']  += (int) $row['n'];
			$counts['mailer'] = (string) $row['mailer'];
			if ( (int) $row['recent'] > 0 ) {
				$counts['recent'][ (string) $row['status'] ][ (string) $row['cause'] ] = (int) $row['recent'];
			}
		}
		return $counts;
	}

	/**
	 * The newest failure at or after a time, leaving out the alert email's own rows (SPEC §8 F10's red line).
	 *
	 * @param string $utc Y-m-d H:i:s in UTC.
	 * @return array{cause: ?string, error: string}|null Null when there is none.
	 */
	public static function latest_failure_since( string $utc ): ?array {
		global $wpdb;

		$state = self::silence();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Our own table; only for the red line.
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT cause, error FROM %i WHERE status = 'failed' AND origin <> 'alert' AND created >= %s ORDER BY id DESC LIMIT 1", Lifecycle::table(), $utc ), ARRAY_A );
		self::finish( $state );

		return is_array( $row ) ? array(
			'cause' => isset( $row['cause'] ) ? (string) $row['cause'] : null,
			'error' => (string) ( $row['error'] ?? '' ),
		) : null;
	}

	/**
	 * The newest failures of origin `site` above an id, newest first (the alert email, SPEC §8 F7).
	 *
	 * @param int $id    Only rows above this id.
	 * @param int $limit At most this many.
	 * @return array<int, array<string, string>> id, created, subject, cause.
	 */
	public static function failures_after( int $id, int $limit ): array {
		global $wpdb;

		$state = self::silence();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Our own table; the primary key covers it; once per alert.
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT id, created, subject, cause FROM %i WHERE id > %d AND origin = 'site' AND status = 'failed' ORDER BY id DESC LIMIT %d", Lifecycle::table(), $id, $limit ), ARRAY_A );
		self::finish( $state );

		return is_array( $rows ) ? $rows : array();
	}

	/**
	 * How many failures of origin `site` are above an id.
	 *
	 * @param int $id Only rows above this id.
	 */
	public static function count_failures_after( int $id ): int {
		global $wpdb;

		$state = self::silence();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Our own table; once per alert run.
		$count = $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM %i WHERE id > %d AND origin = 'site' AND status = 'failed'", Lifecycle::table(), $id ) );
		self::finish( $state );

		return (int) $count;
	}

	/**
	 * The creation time (UTC) of the oldest failure of origin `site` above an id, or null.
	 *
	 * @param int $id Only rows above this id.
	 */
	public static function first_failure_after( int $id ): ?string {
		global $wpdb;

		$state = self::silence();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Our own table; once per alert.
		$created = $wpdb->get_var( $wpdb->prepare( "SELECT created FROM %i WHERE id > %d AND origin = 'site' AND status = 'failed' ORDER BY id ASC LIMIT 1", Lifecycle::table(), $id ) );
		self::finish( $state );

		return is_string( $created ) ? $created : null;
	}

	/**
	 * The highest row id, or 0 for an empty table.
	 */
	public static function max_id(): int {
		global $wpdb;

		$state = self::silence();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Our own table; when the alert is switched on.
		$max = $wpdb->get_var( $wpdb->prepare( 'SELECT MAX(id) FROM %i', Lifecycle::table() ) );
		self::finish( $state );

		return (int) $max;
	}

	/**
	 * Whether the table holds any row at all.
	 */
	public static function has_rows(): bool {
		global $wpdb;

		$state = self::silence();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Our own table.
		$one = $wpdb->get_var( $wpdb->prepare( 'SELECT 1 FROM %i LIMIT 1', Lifecycle::table() ) );
		self::finish( $state );

		return null !== $one;
	}

	/**
	 * The creation time of the newest row (UTC), or null for an empty table.
	 */
	public static function newest_created(): ?string {
		global $wpdb;

		$state = self::silence();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Our own table; the created index covers it.
		$created = $wpdb->get_var( $wpdb->prepare( 'SELECT MAX(created) FROM %i', Lifecycle::table() ) );
		self::finish( $state );

		return is_string( $created ) ? $created : null;
	}

	/**
	 * The WHERE text and its values for a set of filters.
	 *
	 * @param array<string, string> $filters status, from, to (Y-m-d, site time zone) and s.
	 * @return array{0: string, 1: string[]}
	 */
	private static function where( array $filters ): array {
		global $wpdb;

		$parts = array();
		$args  = array();
		$state = $filters['status'] ?? '';
		if ( in_array( $state, array( 'sent', 'failed', 'unknown' ), true ) ) {
			$parts[] = 'status = %s';
			$args[]  = $state;
		}
		$zone = wp_timezone();
		$utc  = new \DateTimeZone( 'UTC' );
		if ( ! empty( $filters['from'] ) ) {
			$start   = new \DateTimeImmutable( $filters['from'] . ' 00:00:00', $zone );
			$parts[] = 'created >= %s';
			$args[]  = $start->setTimezone( $utc )->format( 'Y-m-d H:i:s' );
		}
		if ( ! empty( $filters['to'] ) ) {
			$end     = ( new \DateTimeImmutable( $filters['to'] . ' 00:00:00', $zone ) )->modify( '+1 day' );
			$parts[] = 'created < %s';
			$args[]  = $end->setTimezone( $utc )->format( 'Y-m-d H:i:s' );
		}
		$search = trim( $filters['s'] ?? '' );
		if ( '' !== $search ) {
			$parts[] = '(addresses LIKE %s OR subject LIKE %s)';
			$args[]  = '%' . $wpdb->esc_like( strtolower( $search ) ) . '%';
			$args[]  = '%' . $wpdb->esc_like( $search ) . '%';
		}

		return array( $parts ? ' WHERE ' . implode( ' AND ', $parts ) : '', $args );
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
	private static function silence(): array {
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
	private static function finish( array $state ): void {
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

	/**
	 * A JSON column as an array; an empty array when it holds nothing usable.
	 *
	 * @param string|null $json The stored JSON.
	 * @return array<mixed>
	 */
	private static function decode( ?string $json ): array {
		$value = json_decode( (string) $json, true );
		return is_array( $value ) ? $value : array();
	}
}
