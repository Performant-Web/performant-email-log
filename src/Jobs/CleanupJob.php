<?php
/**
 * Retention and the cap (SPEC §8 F8): deletes rows past the retention setting, then trims to the cap.
 *
 * @package Performant\EmailLog
 */

namespace Performant\EmailLog\Jobs;

use Performant\EmailLog\Admin\Screen;
use Performant\EmailLog\Core\Events;
use Performant\EmailLog\Core\Jobs;
use Performant\EmailLog\Log;

/**
 * Runs once a day, at once on activation and when the setting is lowered. 500 rows a batch, 20 seconds
 * a run; the running counts are kept in the job's progress ([ expired, over cap ]) between runs.
 */
final class CleanupJob {

	public const NAME = 'cleanup';

	private const BATCH = 500;

	/**
	 * Register the job with the runner. Adds its actions only.
	 */
	public static function register(): void {
		Jobs::register(
			self::NAME,
			array(
				'callback'   => array( self::class, 'run' ),
				'time_limit' => 20,
			)
		);
	}

	/**
	 * One run.
	 *
	 * @param float $deadline microtime() after which no new batch starts.
	 * @return bool True when there is more to do.
	 */
	public static function run( float $deadline ): bool {
		$saved    = Jobs::status( self::NAME )['progress'] ?? null;
		$expired  = is_array( $saved ) ? (int) ( $saved[0] ?? 0 ) : 0;
		$over_cap = is_array( $saved ) ? (int) ( $saved[1] ?? 0 ) : 0;
		$days     = (int) Screen::settings()['retention_days'];
		$cutoff   = gmdate( 'Y-m-d H:i:s', time() - $days * DAY_IN_SECONDS );

		do {
			$deleted  = Log::delete_older_than( $cutoff, self::BATCH );
			$expired += $deleted;
		} while ( self::BATCH === $deleted && microtime( true ) < $deadline );

		if ( self::BATCH !== $deleted ) {
			$cap = Log::cap();
			do {
				$deleted   = Log::trim_to( $cap, self::BATCH );
				$over_cap += $deleted;
			} while ( self::BATCH === $deleted && microtime( true ) < $deadline );
		}

		if ( self::BATCH === $deleted ) {
			Jobs::set_progress( self::NAME, $expired, $over_cap );
			return true;
		}
		self::finish( $expired, $over_cap, $expired + $over_cap > 0 && is_array( $saved ) );
		return false;
	}

	/**
	 * Store the time of the finished run and, when anything went, one event with the two counts.
	 *
	 * @param int  $expired   Rows past the retention setting.
	 * @param int  $over_cap  Rows past the cap.
	 * @param bool $had_saved Whether an earlier run kept counts that must be cleared.
	 */
	private static function finish( int $expired, int $over_cap, bool $had_saved ): void {
		$state                 = get_option( 'perfmail_state', array() );
		$state                 = is_array( $state ) ? $state : array();
		$state['cleanup_last'] = time();
		update_option( 'perfmail_state', $state, false );

		if ( $expired > 0 || $over_cap > 0 ) {
			Events::record(
				'cleanup',
				array(
					'expired'  => $expired,
					'over_cap' => $over_cap,
				)
			);
		}
		if ( $had_saved ) {
			Jobs::set_progress( self::NAME, 0, 0 );
		}
	}
}
