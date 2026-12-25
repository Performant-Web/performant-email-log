<?php
/**
 * The log table's read side: single rows, the list and its counts, the failures, and the privacy matches.
 *
 * @package Performant\EmailLog
 */

namespace Performant\EmailLog;

/**
 * Read-only queries of the table. Each call goes through Log::silence() and Log::finish(), so a failure prints
 * nothing and Log::last_error() still reports it (SPEC §8 F1).
 */
final class LogQuery {

	/** Columns that are never handed back by get(): the plain address copy and the stored content. */
	private const HIDDEN_FIELDS = array( 'addresses', 'body', 'headers' );

	/**
	 * How many rows hold message content (body_state stored or cut).
	 */
	public static function count_content(): int {
		global $wpdb;

		$state = Log::silence();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Our own table, on the Settings tab and at a purge's start.
		$count = $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM %i WHERE body_state IN ('stored','cut')", Lifecycle::table() ) );
		Log::finish( $state );

		return (int) $count;
	}

	/**
	 * One row as an array, shaped like the `$record` of the perfmail_result action (SPEC §9).
	 *
	 * @param int $id Row id.
	 * @return array<string, mixed>|null Null when there is no such row.
	 */
	public static function get( int $id ): ?array {
		global $wpdb;

		$state = Log::silence();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Our own table; read only when a perfmail_result callback runs.
		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d', Lifecycle::table(), $id ), ARRAY_A );
		Log::finish( $state );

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

		$state = Log::silence();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Our own table; one row, only when the email view is opened.
		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d', Lifecycle::table(), $id ), ARRAY_A );
		Log::finish( $state );

		if ( ! is_array( $row ) ) {
			return null;
		}
		$row['recipients']  = self::decode( $row['recipients'] ?? null );
		$row['attachments'] = self::decode( $row['attachments'] ?? null );

		return $row;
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

		$state = Log::silence();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Our own table, 500 rows a page, from the privacy tools only (SPEC §10).
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT id, created, subject, status, recipients, body_state, CASE WHEN body_state IN ('stored','cut') THEN body END AS body FROM %i WHERE addresses LIKE %s ORDER BY id LIMIT %d OFFSET %d", Lifecycle::table(), '% ' . $wpdb->esc_like( $address ) . ' %', $limit, $offset ), ARRAY_A );
		Log::finish( $state );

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

		$state = Log::silence();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Our own table, 500 ids a page, from the privacy eraser only (SPEC §10).
		$ids = $wpdb->get_col( $wpdb->prepare( 'SELECT id FROM %i WHERE addresses LIKE %s ORDER BY id LIMIT %d', Lifecycle::table(), '% ' . $wpdb->esc_like( $address ) . ' %', $limit ) );
		Log::finish( $state );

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
		$state      = Log::silence();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare,WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber,PluginCheck.Security.DirectDB.UnescapedDBParameter -- Our own table; the WHERE text is built from fixed fragments with placeholders (SPEC §10).
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT id, created, status, cause, recipients, subject, source, origin, body_state, attachments, mailer, ( LOWER( headers ) LIKE %s OR LOWER( headers ) LIKE %s ) AS has_type FROM %i' . $where . ' ORDER BY created DESC, id DESC LIMIT %d OFFSET %d', $args ), ARRAY_A );
		Log::finish( $state );

		return is_array( $rows ) ? $rows : array();
	}

	/**
	 * One batch of rows for the CSV export, newest first, after the last row already written (SPEC §8 F11).
	 * Never selects body, headers, body_state or addresses.
	 *
	 * @param array<string, string>                $filters As for list().
	 * @param array{created: string, id: int}|null $after   The last row written, or null for the first batch.
	 * @param int                                  $limit   Rows at most.
	 * @return array<int, array<string, string|null>>|null Null when the database reported an error.
	 */
	public static function batch( array $filters, ?array $after, int $limit ): ?array {
		global $wpdb;

		list( $where, $args ) = self::where( $filters );
		if ( null !== $after ) {
			$where .= ( '' === $where ? ' WHERE ' : ' AND ' ) . '(created < %s OR (created = %s AND id < %d))';
			$args[] = $after['created'];
			$args[] = $after['created'];
			$args[] = (int) $after['id'];
		}
		$args  = array_merge( array( Lifecycle::table() ), $args, array( $limit ) );
		$state = Log::silence();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare,WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber,PluginCheck.Security.DirectDB.UnescapedDBParameter -- Our own table; fixed fragments, 500 rows a query (SPEC §10).
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT id, created, status, origin, recipients, from_email, subject, cause, error, source, mailer, attachments FROM %i' . $where . ' ORDER BY created DESC, id DESC LIMIT %d', $args ), ARRAY_A );
		$fail = '' !== (string) $wpdb->last_error;
		Log::finish( $state );

		return $fail || ! is_array( $rows ) ? null : $rows;
	}

	/**
	 * How many rows match the filters.
	 *
	 * @param array<string, string> $filters As for list().
	 */
	public static function count( array $filters ): int {
		global $wpdb;

		list( $where, $args ) = self::where( $filters );
		$state                = Log::silence();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare,WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber,PluginCheck.Security.DirectDB.UnescapedDBParameter -- Our own table; fixed fragments (SPEC §10).
		$count = $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i' . $where, array_merge( array( Lifecycle::table() ), $args ) ) );
		Log::finish( $state );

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

		$state = Log::silence();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Our own table; the status_created index covers it (SPEC §10).
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT status, COUNT(*) AS n FROM %i WHERE created >= %s AND origin <> 'alert' GROUP BY status", Lifecycle::table(), $utc ), ARRAY_A );
		Log::finish( $state );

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

		$state = Log::silence();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Our own table, capped at Log::cap() rows (SPEC §10).
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT status, cause, COUNT(*) AS n, SUM( created >= %s AND origin <> 'alert' ) AS recent, (SELECT mailer FROM %i ORDER BY id DESC LIMIT 1) AS mailer FROM %i GROUP BY status, cause", $utc, Lifecycle::table(), Lifecycle::table() ), ARRAY_A );
		Log::finish( $state );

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

		$state = Log::silence();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Our own table; only for the red line.
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT cause, error FROM %i WHERE status = 'failed' AND origin <> 'alert' AND created >= %s ORDER BY id DESC LIMIT 1", Lifecycle::table(), $utc ), ARRAY_A );
		Log::finish( $state );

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

		$state = Log::silence();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Our own table; the primary key covers it; once per alert.
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT id, created, subject, cause FROM %i WHERE id > %d AND origin = 'site' AND status = 'failed' ORDER BY id DESC LIMIT %d", Lifecycle::table(), $id, $limit ), ARRAY_A );
		Log::finish( $state );

		return is_array( $rows ) ? $rows : array();
	}

	/**
	 * How many failures of origin `site` are above an id.
	 *
	 * @param int $id Only rows above this id.
	 */
	public static function count_failures_after( int $id ): int {
		global $wpdb;

		$state = Log::silence();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Our own table; once per alert run.
		$count = $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM %i WHERE id > %d AND origin = 'site' AND status = 'failed'", Lifecycle::table(), $id ) );
		Log::finish( $state );

		return (int) $count;
	}

	/**
	 * The creation time (UTC) of the oldest failure of origin `site` above an id, or null.
	 *
	 * @param int $id Only rows above this id.
	 */
	public static function first_failure_after( int $id ): ?string {
		global $wpdb;

		$state = Log::silence();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Our own table; once per alert.
		$created = $wpdb->get_var( $wpdb->prepare( "SELECT created FROM %i WHERE id > %d AND origin = 'site' AND status = 'failed' ORDER BY id ASC LIMIT 1", Lifecycle::table(), $id ) );
		Log::finish( $state );

		return is_string( $created ) ? $created : null;
	}

	/**
	 * The highest row id, or 0 for an empty table.
	 */
	public static function max_id(): int {
		global $wpdb;

		$state = Log::silence();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Our own table; when the alert is switched on.
		$max = $wpdb->get_var( $wpdb->prepare( 'SELECT MAX(id) FROM %i', Lifecycle::table() ) );
		Log::finish( $state );

		return (int) $max;
	}

	/**
	 * Whether the table holds any row at all.
	 */
	public static function has_rows(): bool {
		global $wpdb;

		$state = Log::silence();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Our own table.
		$one = $wpdb->get_var( $wpdb->prepare( 'SELECT 1 FROM %i LIMIT 1', Lifecycle::table() ) );
		Log::finish( $state );

		return null !== $one;
	}

	/**
	 * The creation time of the newest row (UTC), or null for an empty table.
	 */
	public static function newest_created(): ?string {
		global $wpdb;

		$state = Log::silence();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Our own table; the created index covers it.
		$created = $wpdb->get_var( $wpdb->prepare( 'SELECT MAX(created) FROM %i', Lifecycle::table() ) );
		Log::finish( $state );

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
