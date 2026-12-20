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

		$row   = array_merge(
			$columns,
			array(
				'created' => gmdate( 'Y-m-d H:i:s' ),
				'status'  => 'unknown',
			)
		);
		$state = self::silence();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Our own table, written once per email (SPEC §10).
		$done = $wpdb->insert( Lifecycle::table(), $row, self::formats( $row ) );
		$id   = false === $done ? null : (int) $wpdb->insert_id;
		self::finish( $state );

		return $id;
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

		$data  = array_intersect_key( $fields, array_flip( self::RESULT_FIELDS ) );
		$state = self::silence();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Our own table, written once per email (SPEC §10).
		$done = $wpdb->update( Lifecycle::table(), $data, array( 'id' => $id ), self::formats( $data ), array( '%d' ) );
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
	 * Every value is written as a string; NULL is written as NULL.
	 *
	 * @param array<string, mixed> $data Column values.
	 * @return string[]
	 */
	private static function formats( array $data ): array {
		return array_fill( 0, count( $data ), '%s' );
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
