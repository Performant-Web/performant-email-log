<?php
/**
 * When a failure alert is due, and the alert state in perfmail_state (SPEC §8 F7).
 *
 * @package Performant\EmailLog
 */

namespace Performant\EmailLog;

use Performant\EmailLog\Admin\Screen;
use Performant\EmailLog\Core\Jobs;

/**
 * Only failures with origin `site` count, and only while the owner has the alert switched on
 * (Must never 5). Every method takes the time as an argument, so tests move time without sleeping.
 */
final class Alerts {

	public const JOB = 'alert';

	private const STATE_OPTION = 'perfmail_state';

	/** The wait after a first failure, so failures close together go in one email. */
	private const WAIT = 300;

	/** At most one alert email in this many seconds (Must never 5). */
	private const GAP = 3600;

	/** A due time this far in the past means its scheduled run was lost. */
	private const LOST_AFTER = 600;

	/**
	 * A failure was saved: schedule one alert run, unless one is already due.
	 * No query unless the failure counts; then at most two of ours (SPEC §10).
	 *
	 * @param int    $id     The failed row's id.
	 * @param string $origin The row's origin.
	 * @param int    $now    The time.
	 */
	public static function failed( int $id, string $origin, int $now ): void {
		unset( $id ); // The job reads every failure above alert_last_id; the id itself is not needed.
		if ( 'site' !== $origin || ! self::enabled() ) {
			return;
		}
		$state = self::state();
		$due   = (int) ( $state['alert_due'] ?? 0 );
		if ( $due > 0 && $due >= $now - self::LOST_AFTER ) {
			return;
		}
		if ( $due > 0 ) {
			Jobs::cancel( self::JOB ); // A lost run may still be listed; it must not block the new one.
		}
		$state['alert_due'] = max( $now + self::WAIT, (int) ( $state['alert_last_sent'] ?? 0 ) + self::GAP );
		self::save( $state );
		Jobs::start_at( self::JOB, $state['alert_due'] );
	}

	/**
	 * The switch went on: earlier failures are never mailed.
	 */
	public static function switched_on(): void {
		$state                  = self::state();
		$state['alert_last_id'] = LogQuery::max_id();
		unset( $state['alert_due'], $state['alert_error'] );
		self::save( $state );
	}

	/**
	 * The switch went off: no alert is due, and the alert's last error no longer shows.
	 */
	public static function switched_off(): void {
		$state = self::state();
		unset( $state['alert_due'], $state['alert_error'] );
		self::save( $state );
		Jobs::cancel( self::JOB );
	}

	/**
	 * Clear the due time (the job ran, or the plugin was deactivated).
	 */
	public static function clear_due(): void {
		$state = self::state();
		if ( ! isset( $state['alert_due'] ) ) {
			return;
		}
		unset( $state['alert_due'] );
		self::save( $state );
	}

	/**
	 * Record a sent alert: what it covered, when, and its result.
	 *
	 * @param int         $last_id The highest failure id it covered.
	 * @param int         $now     The time.
	 * @param string|null $error   The alert's own error, or null when it was sent.
	 */
	public static function sent( int $last_id, int $now, ?string $error ): void {
		$state                    = self::state();
		$state['alert_last_id']   = $last_id;
		$state['alert_last_sent'] = $now;
		unset( $state['alert_due'] );
		if ( null === $error ) {
			unset( $state['alert_error'] );
		} else {
			$state['alert_error'] = $error;
		}
		self::save( $state );
	}

	/**
	 * Whether the owner switched the alert on and gave an address.
	 */
	public static function enabled(): bool {
		$settings = Screen::settings();
		return ! empty( $settings['alert_email'] ) && '' !== (string) $settings['alert_address'];
	}

	/**
	 * The stored run state.
	 *
	 * @return array<string, mixed>
	 */
	public static function state(): array {
		$state = get_option( self::STATE_OPTION, array() );
		return is_array( $state ) ? $state : array();
	}

	/**
	 * Store the run state (autoload off, SPEC §11).
	 *
	 * @param array<string, mixed> $state The state.
	 */
	private static function save( array $state ): void {
		update_option( self::STATE_OPTION, $state, false );
	}
}
