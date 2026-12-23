<?php
/**
 * The failure alert email (SPEC §8 F7, steps 2 and 3): one plain-text email for the failures since the last.
 *
 * @package Performant\EmailLog
 */

namespace Performant\EmailLog\Jobs;

use Performant\EmailLog\Admin\Screen;
use Performant\EmailLog\Alerts;
use Performant\EmailLog\Capture;
use Performant\EmailLog\Causes;
use Performant\EmailLog\Core\Events;
use Performant\EmailLog\Core\Jobs;
use Performant\EmailLog\LogQuery;

/**
 * Names no recipient of the failed emails. The alert's own row has origin `alert`, so its failure
 * never schedules another alert (Must never 5).
 */
final class AlertJob {

	/** Failures listed in the email; the rest are counted. */
	private const LISTED = 10;

	private const SUBJECT_LENGTH = 80;

	/**
	 * Register the job with the runner. Adds its actions only.
	 */
	public static function register(): void {
		Jobs::register(
			Alerts::JOB,
			array(
				'callback'   => static fn( float $deadline ): bool => self::run( $deadline ),
				'time_limit' => 20,
			)
		);
	}

	/**
	 * One run: send the alert when it is still wanted.
	 *
	 * @param float    $deadline microtime() limit (one email, so unused).
	 * @param int|null $now      The time; time() when null.
	 * @return bool Always false: there is never more to do.
	 */
	public static function run( float $deadline, ?int $now = null ): bool {
		unset( $deadline );
		$now   = $now ?? time();
		$after = (int) ( Alerts::state()['alert_last_id'] ?? 0 );
		$count = Alerts::enabled() ? LogQuery::count_failures_after( $after ) : 0;
		if ( 0 === $count ) {
			Alerts::clear_due();
			return false;
		}
		$failures = LogQuery::failures_after( $after, self::LISTED );
		$first    = LogQuery::first_failure_after( $after ) ?? (string) $failures[ count( $failures ) - 1 ]['created'];
		$address  = (string) Screen::settings()['alert_address'];

		Capture::next_origin( 'alert' );
		$result = (bool) wp_mail( $address, self::subject( $count ), self::body( $count, $failures, $first ) );

		$error = self::error( $result );
		Alerts::sent( (int) $failures[0]['id'], $now, $error );
		Events::record(
			'alert',
			array(
				'failures' => $count,
				'status'   => null === $error ? 'sent' : 'failed',
			)
		);
		return false;
	}

	/**
	 * The alert's own error, or null when it was sent.
	 *
	 * @param bool $result What wp_mail() returned.
	 */
	private static function error( bool $result ): ?string {
		$id  = Capture::last_logged_id();
		$row = null === $id ? null : LogQuery::get( $id );
		if ( null === $row ) {
			return $result ? null : __( 'WordPress reported a failure.', 'performant-email-log' );
		}
		if ( 'failed' !== $row['status'] ) {
			return null;
		}
		$error = (string) ( $row['error'] ?? '' );
		return '' === $error ? Causes::get( (string) ( $row['cause'] ?? 'other' ) )['label'] : $error;
	}

	/**
	 * "[Site] 3 emails failed to send".
	 *
	 * @param int $count Failures.
	 */
	private static function subject( int $count ): string {
		return sprintf(
			'[%s] %s',
			wp_specialchars_decode( (string) get_option( 'blogname' ), ENT_QUOTES ),
			sprintf(
				/* translators: %d: how many emails failed. */
				_n( '%d email failed to send', '%d emails failed to send', $count, 'performant-email-log' ),
				$count
			)
		);
	}

	/**
	 * The plain-text body.
	 *
	 * @param int                               $count    Failures in all.
	 * @param array<int, array<string, string>> $failures The newest, newest first.
	 * @param string                            $first    The first failure's created time (UTC).
	 */
	private static function body( int $count, array $failures, string $first ): string {
		$lines   = array();
		$lines[] = sprintf(
			/* translators: 1: time of the first failure, 2: time of the last failure. */
			__( 'First failure: %1$s. Last failure: %2$s.', 'performant-email-log' ),
			self::time( $first ),
			self::time( (string) $failures[0]['created'] )
		);
		$lines[] = '';
		foreach ( $failures as $failure ) {
			$lines[] = sprintf(
				'%s  %s  (%s)',
				self::time( (string) $failure['created'] ),
				mb_substr( (string) $failure['subject'], 0, self::SUBJECT_LENGTH ),
				Causes::get( (string) ( $failure['cause'] ?? 'other' ) )['label']
			);
		}
		if ( $count > count( $failures ) ) {
			$lines[] = sprintf(
				/* translators: %d: how many more failures there are. */
				__( 'and %d more', 'performant-email-log' ),
				$count - count( $failures )
			);
		}
		$lines[] = '';
		$lines[] = add_query_arg( 'status', 'failed', Screen::url( 'log' ) );
		$lines[] = '';
		$lines[] = __( 'You asked for this on the Email Log screen. At most one of these an hour.', 'performant-email-log' );
		return implode( "\n", $lines );
	}

	/**
	 * A stored UTC time in the site's time zone.
	 *
	 * @param string $utc Y-m-d H:i:s in UTC.
	 */
	private static function time( string $utc ): string {
		return (string) wp_date( 'Y-m-d H:i', (int) strtotime( $utc . ' UTC' ) );
	}
}
