<?php
/**
 * The test email (SPEC §8 F5): one wp_mail() call to an address the owner typed, and what to tell them about it.
 *
 * @package Performant\EmailLog
 */

namespace Performant\EmailLog;

use Performant\EmailLog\Admin\EmailView;

/**
 * Sent only when the owner presses the button (SPEC §13). Never changes how any other email is sent.
 */
final class TestEmail {

	/**
	 * Send the test email and describe the result.
	 *
	 * @param string $to A valid address.
	 * @return array<string, mixed> Logged: logged, id, status, cause, error, message. Not logged: logged, wp_mail, message.
	 */
	public static function send( string $to ): array {
		$subject = sprintf(
			/* translators: %s: the site's title. */
			__( 'Test email from %s', 'performant-email-log' ),
			wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES )
		);
		$body = sprintf(
			/* translators: %s: the site's address. */
			__( 'This is a test email from %s, sent by Performant Email Log.', 'performant-email-log' ),
			home_url()
		) . "\n" . sprintf(
			/* translators: %s: the date and time. */
			__( 'Sent at %s.', 'performant-email-log' ),
			wp_date( 'Y-m-d H:i:s T' )
		);

		Capture::next_origin( 'test' );
		return self::result( (bool) wp_mail( $to, $subject, $body ) );
	}

	/**
	 * Describe the email wp_mail() just sent (also for Send again).
	 *
	 * @param bool $result What wp_mail() returned.
	 * @return array<string, mixed> Logged: logged, id, status, cause, error, message. Not logged: logged, wp_mail, message.
	 */
	public static function result( bool $result ): array {
		$id  = Capture::last_logged_id();
		$row = null === $id ? null : LogQuery::get( $id );
		if ( null === $row ) {
			return array(
				'logged'  => false,
				'wp_mail' => $result,
				'message' => self::answer( null, $result ),
			);
		}
		return array(
			'logged'  => true,
			'id'      => $id,
			'status'  => (string) $row['status'],
			'cause'   => empty( $row['cause'] ) ? null : (string) $row['cause'],
			'error'   => empty( $row['error'] ) ? null : (string) $row['error'],
			'message' => self::answer( $row, $result ),
		);
	}

	/**
	 * The text shown under the form (also for Send again and WP-CLI).
	 *
	 * @param array<string, mixed>|null $row    The logged row, or null when there is none.
	 * @param bool                      $result What wp_mail() returned.
	 */
	public static function answer( ?array $row, bool $result ): string {
		if ( null === $row ) {
			$first = $result ? __( 'WordPress reported success.', 'performant-email-log' ) : __( 'WordPress reported a failure.', 'performant-email-log' );
			return $first . ' ' . __( 'This email could not be logged.', 'performant-email-log' );
		}
		$text = EmailView::result_text( $row );
		if ( 'sent' === $row['status'] ) {
			$text .= ' ' . __( 'Check that inbox, and its spam folder.', 'performant-email-log' );
		}
		return $text;
	}
}
