<?php
/**
 * The event log (CORE C6): counts and kinds of what the plugin did, never message content.
 *
 * @package Performant\EmailLog
 */

namespace Performant\EmailLog\Core;

/**
 * Keeps the newest 1,000 entries of the last 30 days in one option (SPEC §9 Data).
 * Callers pass only scalars: counts, kinds, job names. Never an address, subject, body
 * or the mailer's error text (SPEC Must never 8).
 */
final class Events {

	public const OPTION = 'perfmail_events';

	private const MAX_AGE = 30 * DAY_IN_SECONDS;

	private const CAP = 1000;

	/**
	 * Record something the plugin did.
	 *
	 * @param string                               $type What happened, e.g. `cleanup`.
	 * @param array<string, int|float|string|bool> $data Counts and kinds only.
	 */
	public static function record( string $type, array $data = array() ): void {
		self::write( 'event', $type, '', $data );
	}

	/**
	 * Record a failure.
	 *
	 * @param string                               $source  Which part failed, e.g. `job`.
	 * @param string                               $message A kind or class name, not free text that may hold an address.
	 * @param array<string, int|float|string|bool> $data    Counts and kinds only.
	 */
	public static function failure( string $source, string $message, array $data = array() ): void {
		self::write( 'failure', $source, $message, $data );
	}

	/**
	 * The newest entries first.
	 *
	 * @param int         $limit How many.
	 * @param string|null $kind  `event`, `failure`, or null for both.
	 * @return array<int, array<string, mixed>> Entries: `time`, `kind`, `type`, `message`, `data`.
	 */
	public static function recent( int $limit = 20, ?string $kind = null ): array {
		$entries = array_reverse( self::all() );
		if ( null !== $kind ) {
			$entries = array_values(
				array_filter(
					$entries,
					static function ( array $entry ) use ( $kind ): bool {
						return $entry['kind'] === $kind;
					}
				)
			);
		}
		return array_slice( $entries, 0, max( 0, $limit ) );
	}

	/**
	 * Remove the event log (uninstall).
	 */
	public static function uninstall(): void {
		delete_option( self::OPTION );
	}

	/**
	 * Append one entry, dropping old ones and keeping the newest 1,000.
	 *
	 * @param string               $kind    `event` or `failure`.
	 * @param string               $type    The type or source.
	 * @param string               $message The failure's message.
	 * @param array<string, mixed> $data    Scalars only.
	 */
	private static function write( string $kind, string $type, string $message, array $data ): void {
		$now     = time();
		$entries = array_values(
			array_filter(
				self::all(),
				static function ( array $entry ) use ( $now ): bool {
					return $entry['time'] >= $now - self::MAX_AGE;
				}
			)
		);

		$entries[] = array(
			'time'    => $now,
			'kind'    => $kind,
			'type'    => $type,
			'message' => $message,
			'data'    => array_filter( $data, 'is_scalar' ),
		);

		$entries = array_slice( $entries, -self::CAP );
		update_option( self::OPTION, $entries, false );
	}

	/**
	 * Every stored entry, oldest first.
	 *
	 * @return array<int, array<string, mixed>> Entries: `time`, `kind`, `type`, `message`, `data`.
	 */
	private static function all(): array {
		$entries = get_option( self::OPTION, array() );
		if ( ! is_array( $entries ) ) {
			return array();
		}
		return array_values(
			array_filter(
				$entries,
				static function ( $entry ): bool {
					return is_array( $entry ) && isset( $entry['time'], $entry['kind'], $entry['type'] );
				}
			)
		);
	}
}
