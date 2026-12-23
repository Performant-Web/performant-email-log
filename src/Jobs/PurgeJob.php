<?php
/**
 * "Delete stored messages" and "Empty the log" (SPEC §8 F8): one job name per mode, one at a time.
 *
 * @package Performant\EmailLog
 */

namespace Performant\EmailLog\Jobs;

use Performant\EmailLog\Core\Events;
use Performant\EmailLog\Core\Jobs;
use Performant\EmailLog\Log;
use Performant\EmailLog\LogQuery;

/**
 * 500 rows a batch, 20 seconds a run. The total is counted once at start; done and total are kept in
 * the job's progress, so GET /status can show them and the next run carries on from them.
 */
final class PurgeJob {

	/** The job name of each mode, keyed by the `what` of POST /purge. */
	public const NAMES = array(
		'bodies' => 'purge_bodies',
		'all'    => 'purge_all',
	);

	private const BATCH = 500;

	/**
	 * Register both jobs with the runner. Adds their actions only.
	 */
	public static function register(): void {
		foreach ( self::NAMES as $what => $name ) {
			Jobs::register(
				$name,
				array(
					'callback'   => static fn( float $deadline ): bool => self::run( $what, $deadline ),
					'time_limit' => 20,
				)
			);
		}
	}

	/**
	 * The mode that is scheduled or running, or null.
	 */
	public static function busy(): ?string {
		foreach ( self::NAMES as $what => $name ) {
			$status = Jobs::status( $name );
			if ( null !== $status['scheduled'] || $status['running'] ) {
				return $what;
			}
		}
		return null;
	}

	/**
	 * Start a mode, unless a purge is scheduled or running.
	 *
	 * @param string $what bodies or all.
	 * @return int|null The rows to change, or null when busy.
	 */
	public static function start( string $what ): ?int {
		if ( null !== self::busy() ) {
			return null;
		}
		$total = 'bodies' === $what ? LogQuery::count_content() : LogQuery::count( array() );
		Jobs::set_progress( self::NAMES[ $what ], 0, $total );
		Jobs::start( self::NAMES[ $what ] );
		return $total;
	}

	/**
	 * Ask the running or scheduled purge to stop after its current batch.
	 *
	 * @return bool Whether one was asked.
	 */
	public static function cancel(): bool {
		$what = self::busy();
		if ( null === $what ) {
			return false;
		}
		Jobs::request_stop( self::NAMES[ $what ] );
		return true;
	}

	/**
	 * The running purge's progress for GET /status, or null.
	 *
	 * @return array{what: string, done: int, total: int}|null
	 */
	public static function progress(): ?array {
		$what = self::busy();
		if ( null === $what ) {
			return null;
		}
		$saved = Jobs::status( self::NAMES[ $what ] )['progress'] ?? null;
		return array(
			'what'  => $what,
			'done'  => is_array( $saved ) ? (int) ( $saved[0] ?? 0 ) : 0,
			'total' => is_array( $saved ) ? (int) ( $saved[1] ?? 0 ) : 0,
		);
	}

	/**
	 * One run of a mode.
	 *
	 * @param string $what     bodies or all.
	 * @param float  $deadline microtime() after which no new batch starts.
	 * @return bool True when there is more to do.
	 */
	public static function run( string $what, float $deadline ): bool {
		$name  = self::NAMES[ $what ];
		$saved = Jobs::status( $name )['progress'] ?? null;
		$done  = is_array( $saved ) ? (int) ( $saved[0] ?? 0 ) : 0;
		$total = is_array( $saved ) ? (int) ( $saved[1] ?? 0 ) : 0;

		do {
			if ( Jobs::stop_requested( $name ) ) {
				self::finish( $what, $done, true );
				return false;
			}
			$changed = 'bodies' === $what ? Log::remove_content( self::BATCH ) : Log::delete_batch( self::BATCH );
			$done   += $changed;
			Jobs::set_progress( $name, $done, max( $total, $done ) );
		} while ( self::BATCH === $changed && microtime( true ) < $deadline );

		if ( self::BATCH === $changed ) {
			return true;
		}
		self::finish( $what, $done, false );
		return false;
	}

	/**
	 * One event with the counts, and the progress cleared.
	 *
	 * @param string $what      bodies or all.
	 * @param int    $rows      Rows changed.
	 * @param bool   $cancelled Whether Cancel stopped it.
	 */
	private static function finish( string $what, int $rows, bool $cancelled ): void {
		Events::record(
			'purge',
			array(
				'what'      => $what,
				'rows'      => $rows,
				'cancelled' => $cancelled,
			)
		);
		Jobs::set_progress( self::NAMES[ $what ], 0, 0 );
	}
}
