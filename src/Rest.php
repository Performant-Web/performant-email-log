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
	 * POST /settings: save the settings sent; unknown keys are ignored. A lowered retention_days
	 * starts the CleanupJob at once (SPEC §8 F8).
	 *
	 * @param WP_REST_Request $request The request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function save_settings( WP_REST_Request $request ) {
		$old  = Screen::settings();
		$new  = $old;
		$days = $request->get_param( 'retention_days' );
		if ( null !== $days ) {
			$valid = ( is_int( $days ) || ( is_string( $days ) && ctype_digit( $days ) ) ) && in_array( (int) $days, Screen::RETENTION_DAYS, true );
			if ( ! $valid ) {
				return new WP_Error(
					'perfmail_bad_value',
					__( 'Choose 7, 30, 90 or 365 days.', 'performant-email-log' ),
					array(
						'status' => 400,
						'field'  => 'retention_days',
					)
				);
			}
			$new['retention_days'] = (int) $days;
		}
		update_option( Screen::SETTINGS_OPTION, $new, true );
		if ( $new['retention_days'] < $old['retention_days'] ) {
			Jobs::start( CleanupJob::NAME );
		}
		return new WP_REST_Response( Screen::settings(), 200 );
	}
}
