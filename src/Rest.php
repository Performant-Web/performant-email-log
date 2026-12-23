<?php
/**
 * The REST routes under performant-email-log/v1 (SPEC §9; CORE C4).
 *
 * @package Performant\EmailLog
 */

namespace Performant\EmailLog;

use Performant\EmailLog\Admin\Screen;
use Performant\EmailLog\Core\Jobs;
use Performant\EmailLog\Jobs\CleanupJob;
use Performant\EmailLog\Jobs\PurgeJob;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;

/**
 * Every route needs the screen's capability; WordPress's cookie auth adds the wp_rest nonce for a
 * logged-in user (Must never 8: no public route).
 */
final class Rest {

	public const NAMESPACE = 'performant-email-log/v1';

	/** The most ids one bulk call takes. */
	public const MAX_IDS = 50;

	/**
	 * Register the routes (rest_api_init).
	 */
	public static function register(): void {
		register_rest_route(
			self::NAMESPACE,
			'/emails/(?P<id>\d+)',
			array(
				'methods'             => WP_REST_Server::DELETABLE,
				'callback'            => array( self::class, 'delete_one' ),
				'permission_callback' => array( self::class, 'can' ),
			)
		);
		register_rest_route(
			self::NAMESPACE,
			'/emails/(?P<id>\d+)/resend',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( self::class, 'resend' ),
				'permission_callback' => array( self::class, 'can' ),
			)
		);
		register_rest_route(
			self::NAMESPACE,
			'/emails/delete',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( self::class, 'delete_many' ),
				'permission_callback' => array( self::class, 'can' ),
			)
		);
		register_rest_route(
			self::NAMESPACE,
			'/settings',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( self::class, 'save_settings' ),
				'permission_callback' => array( self::class, 'can' ),
			)
		);
		$routes = array(
			'/purge'       => array( WP_REST_Server::CREATABLE, 'purge' ),
			'/jobs/cancel' => array( WP_REST_Server::CREATABLE, 'cancel' ),
			'/status'      => array( WP_REST_Server::READABLE, 'status' ),
			'/test'        => array( WP_REST_Server::CREATABLE, 'test' ),
		);
		foreach ( $routes as $route => $route_args ) {
			register_rest_route(
				self::NAMESPACE,
				$route,
				array(
					'methods'             => $route_args[0],
					'callback'            => array( self::class, $route_args[1] ),
					'permission_callback' => array( self::class, 'can' ),
				)
			);
		}
	}

	/**
	 * Who may call a route: the same people who see the screen.
	 */
	public static function can(): bool {
		return current_user_can( Screen::capability() );
	}

	/**
	 * DELETE /emails/<id>.
	 *
	 * @param WP_REST_Request $request The request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function delete_one( WP_REST_Request $request ) {
		if ( 0 === Log::delete( array( (int) $request['id'] ) ) ) {
			return new WP_Error( 'perfmail_not_found', __( 'That email is not in the log.', 'performant-email-log' ), array( 'status' => 404 ) );
		}
		return new WP_REST_Response( array( 'deleted' => 1 ), 200 );
	}

	/**
	 * POST /emails/<id>/resend: sends the row again (SPEC §8 F6). Takes no parameters: nothing sent can change the email.
	 *
	 * @param WP_REST_Request $request The request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function resend( WP_REST_Request $request ) {
		$answer = Resend::send( (int) $request['id'] );
		return is_wp_error( $answer ) ? $answer : new WP_REST_Response( $answer, 200 );
	}

	/**
	 * POST /emails/delete with `ids`.
	 *
	 * @param WP_REST_Request $request The request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function delete_many( WP_REST_Request $request ) {
		$ids = $request->get_param( 'ids' );
		$ok  = is_array( $ids ) && count( $ids ) >= 1 && count( $ids ) <= self::MAX_IDS;
		foreach ( $ok ? $ids : array() as $id ) {
			$ok = $ok && ( is_int( $id ) || ( is_string( $id ) && ctype_digit( $id ) ) ) && (int) $id > 0;
		}
		if ( ! $ok ) {
			return new WP_Error( 'perfmail_bad_ids', __( 'Send between 1 and 50 email ids.', 'performant-email-log' ), array( 'status' => 400 ) );
		}
		return new WP_REST_Response( array( 'deleted' => Log::delete( array_map( 'intval', $ids ) ) ), 200 );
	}

	/**
	 * POST /settings: save the settings sent; unknown keys are ignored. A lowered retention_days starts the CleanupJob at once
	 * (SPEC §8 F8); switching the alert on or off updates its state (SPEC §8 F7); keep_data sets perfmail_keep_data (SPEC §14).
	 *
	 * @param WP_REST_Request $request The request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function save_settings( WP_REST_Request $request ) {
		$old  = Screen::settings();
		$new  = self::read_settings( $request, $old );
		$keep = $request->get_param( 'keep_data' );
		if ( is_wp_error( $new ) ) {
			return $new;
		}
		if ( null !== $keep && ! is_bool( $keep ) ) {
			return self::refused( 'perfmail_bad_value', __( 'Send true or false.', 'performant-email-log' ), 'keep_data' );
		}
		if ( null !== $keep ) {
			// Its own option, autoload off: only uninstall reads it (SPEC §9, §14).
			update_option( Screen::KEEP_OPTION, $keep ? 1 : 0, false );
		}
		update_option( Screen::SETTINGS_OPTION, $new, true );
		if ( $new['retention_days'] < $old['retention_days'] ) {
			Jobs::start( CleanupJob::NAME );
		}
		if ( $new['alert_email'] && ! $old['alert_email'] ) {
			Alerts::switched_on();
		} elseif ( ! $new['alert_email'] && $old['alert_email'] ) {
			Alerts::switched_off();
		}
		return new WP_REST_Response( Screen::settings() + array( 'keep_data' => Screen::keep_data() ), 200 );
	}

	/**
	 * The settings after the request's values, or the first value refused.
	 *
	 * @param WP_REST_Request      $request  The request.
	 * @param array<string, mixed> $settings The saved settings.
	 * @return array<string, mixed>|WP_Error
	 */
	private static function read_settings( WP_REST_Request $request, array $settings ) {
		$days = $request->get_param( 'retention_days' );
		if ( null !== $days ) {
			if ( ! ( is_int( $days ) || ( is_string( $days ) && ctype_digit( $days ) ) ) || ! in_array( (int) $days, Screen::RETENTION_DAYS, true ) ) {
				return self::refused( 'perfmail_bad_value', __( 'Choose 7, 30, 90 or 365 days.', 'performant-email-log' ), 'retention_days' );
			}
			$settings['retention_days'] = (int) $days;
		}
		// Switching store_bodies off stops storing; content already stored stays (SPEC §8 F3). offer_done never goes back.
		foreach ( array( 'store_bodies', 'alert_email', 'offer_done' ) as $key ) {
			$value = $request->get_param( $key );
			if ( null === $value ) {
				continue;
			}
			if ( ! is_bool( $value ) ) {
				return self::refused( 'perfmail_bad_value', __( 'Send true or false.', 'performant-email-log' ), $key );
			}
			$settings[ $key ] = 'offer_done' === $key ? ( $settings[ $key ] || $value ) : $value;
		}
		$address = $request->get_param( 'alert_address' );
		if ( null !== $address ) {
			$settings['alert_address'] = is_string( $address ) ? trim( $address ) : '-';
		}
		$address = (string) $settings['alert_address'];
		$needed  = $settings['alert_email'] || '' !== $address;
		if ( $needed && ( strlen( $address ) > 254 || ! is_email( $address ) ) ) {
			return self::refused( 'perfmail_bad_address', __( 'Enter one email address for the alert.', 'performant-email-log' ), 'alert_address' );
		}
		return $settings;
	}

	/**
	 * A 400 answer naming the field.
	 *
	 * @param string $code    The error code.
	 * @param string $message What to do instead.
	 * @param string $field   The field refused.
	 */
	private static function refused( string $code, string $message, string $field ): WP_Error {
		return new WP_Error(
			$code,
			$message,
			array(
				'status' => 400,
				'field'  => $field,
			)
		);
	}

	/**
	 * POST /purge with `what` (bodies or all): starts a PurgeJob (SPEC §8 F8).
	 *
	 * @param WP_REST_Request $request The request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function purge( WP_REST_Request $request ) {
		$what = $request->get_param( 'what' );
		if ( ! is_string( $what ) || ! isset( PurgeJob::NAMES[ $what ] ) ) {
			return self::refused( 'perfmail_bad_value', __( 'Choose bodies or all.', 'performant-email-log' ), 'what' );
		}
		$total = PurgeJob::start( $what );
		if ( null === $total ) {
			return new WP_Error( 'perfmail_busy', __( 'A deletion is already running. Wait for it to finish, or cancel it.', 'performant-email-log' ), array( 'status' => 409 ) );
		}
		return new WP_REST_Response(
			array(
				'started' => $what,
				'total'   => $total,
			),
			202
		);
	}

	/**
	 * POST /jobs/cancel: stops a running PurgeJob after its current batch; 200 even when none runs.
	 */
	public static function cancel(): WP_REST_Response {
		return new WP_REST_Response( array( 'cancelled' => PurgeJob::cancel() ), 200 );
	}

	/**
	 * POST /test with `to`: sends the test email (SPEC §8 F5). The email's failure is data, not an HTTP error.
	 *
	 * @param WP_REST_Request $request The request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function test( WP_REST_Request $request ) {
		$to = $request->get_param( 'to' );
		$to = is_string( $to ) ? trim( $to ) : '';
		if ( strlen( $to ) > 254 || ! is_email( $to ) ) {
			return self::refused( 'perfmail_bad_address', __( 'Enter one email address.', 'performant-email-log' ), 'to' );
		}
		return new WP_REST_Response( TestEmail::send( $to ), 200 );
	}

	/**
	 * GET /status: the status header's main line, the 24-hour counts and a purge's progress.
	 */
	public static function status(): WP_REST_Response {
		$line  = Status::main_line();
		$notes = Status::notes();
		return new WP_REST_Response(
			array(
				'colour' => Status::colour_with_notes( $line['colour'], $notes ),
				'text'   => $line['text'],
				'link'   => $line['link'],
				'notes'  => array_column( $notes, 'text' ),
				'counts' => LogQuery::counts_since( gmdate( 'Y-m-d H:i:s', time() - DAY_IN_SECONDS ) ),
				'job'    => PurgeJob::progress(),
			),
			200
		);
	}
}
