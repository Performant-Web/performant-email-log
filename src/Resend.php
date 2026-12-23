<?php
/**
 * Send again (SPEC §8 F6): one logged email sent once more, exactly as stored, to the same recipients.
 *
 * @package Performant\EmailLog
 */

namespace Performant\EmailLog;

use WP_Error;

/**
 * Sends only what the row holds, to the row's own To, Cc and Bcc recipients (SPEC §13). Never changes the original row.
 */
final class Resend {

	/**
	 * Whether stored header lines hold a Content-Type: line (at a line start, any case).
	 */
	private const TYPE_LINE = '/(?:^|\n)content-type:/i';

	/**
	 * Why a row can't be sent again: the `reason` of F6's first matching line, or null when it can be.
	 *
	 * @param array<string, mixed> $row A row from LogQuery::find(), or from LogQuery::list() (JSON columns as text, `has_type` for the headers).
	 */
	public static function refusal( array $row ): ?string {
		$recipients  = self::json( $row['recipients'] ?? array() );
		$attachments = self::json( $row['attachments'] ?? array() );
		$state       = (string) ( $row['body_state'] ?? 'off' );
		$mailer      = $row['mailer'] ?? null;
		$has_type    = array_key_exists( 'has_type', $row ) ? (bool) $row['has_type'] : 1 === preg_match( self::TYPE_LINE, (string) ( $row['headers'] ?? '' ) );

		$lines = array(
			'alert'       => 'alert' === ( $row['origin'] ?? '' ),
			'no-body'     => in_array( $state, array( 'off', 'skipped', 'removed' ), true ),
			'cut'         => 'cut' === $state,
			'attachments' => array() !== $attachments,
			'recipients'  => array_key_exists( 'more', $recipients ),
			'type'        => ( null === $mailer || 'plugin' === $mailer ) && ! $has_type,
		);
		foreach ( $lines as $reason => $applies ) {
			if ( $applies ) {
				return $reason;
			}
		}
		return null;
	}

	/**
	 * The text the view shows for a refusal.
	 *
	 * @param string $reason A reason from refusal().
	 */
	public static function refusal_text( string $reason ): string {
		$texts = array(
			'alert'       => __( "Alerts aren't sent again.", 'performant-email-log' ),
			'no-body'     => __( "Can't be sent again: the message content was not stored.", 'performant-email-log' ),
			'cut'         => __( "Can't be sent again: only part of the message was stored.", 'performant-email-log' ),
			'attachments' => __( "Can't be sent again: it had attachments, which are not kept. Send it again from where it was created.", 'performant-email-log' ),
			'recipients'  => __( "Can't be sent again: it had more than 50 recipients, and only 50 are kept.", 'performant-email-log' ),
			'type'        => __( "Can't be sent again: whether this email was plain text or HTML was not recorded.", 'performant-email-log' ),
		);
		return $texts[ $reason ] ?? '';
	}

	/**
	 * Send the row again.
	 *
	 * @param int $id The original row's id.
	 * @return array<string, mixed>|WP_Error TestEmail::result()'s array; a WP_Error for no such row (404) or a refusal (409).
	 */
	public static function send( int $id ) {
		$row = LogQuery::find( $id );
		if ( null === $row ) {
			return new WP_Error( 'perfmail_not_found', __( 'That email is not in the log.', 'performant-email-log' ), array( 'status' => 404 ) );
		}
		$reason = self::refusal( $row );
		if ( null !== $reason ) {
			return new WP_Error(
				'perfmail_cannot_resend',
				self::refusal_text( $reason ),
				array(
					'status' => 409,
					'reason' => $reason,
				)
			);
		}
		$type = static fn(): string => (string) $row['content_type'];
		// The type the original had, even when a filter (not a header line) set it the first time (SPEC §8 F6).
		add_filter( 'wp_mail_content_type', $type, PHP_INT_MAX );
		Capture::next_origin( 'resend', $id );
		try {
			$result = (bool) wp_mail( array_map( 'strval', (array) ( $row['recipients']['to'] ?? array() ) ), (string) $row['subject'], (string) $row['body'], (string) $row['headers'] );
		} finally {
			remove_filter( 'wp_mail_content_type', $type, PHP_INT_MAX );
		}
		return TestEmail::result( $result );
	}

	/**
	 * A JSON column as an array, whether already decoded or still text.
	 *
	 * @param mixed $value The value.
	 * @return array<mixed>
	 */
	private static function json( $value ): array {
		if ( is_string( $value ) ) {
			$value = json_decode( $value, true );
		}
		return is_array( $value ) ? $value : array();
	}
}
