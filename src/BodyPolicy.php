<?php
/**
 * BodyPolicy: whether, and how much of, an email's content is stored (SPEC §8 F3, Must never 2).
 *
 * @package Performant\EmailLog
 */

namespace Performant\EmailLog;

use Performant\EmailLog\Admin\Screen;

/**
 * Content is kept only while the owner switched it on, never for WordPress's password emails,
 * and never more than 100 KB of a body. Costs no query: the setting is an autoloaded option.
 */
final class BodyPolicy {

	public const MAX_BODY    = 102400;
	public const MAX_HEADERS = 4000;

	/**
	 * Recipients of password emails about to be sent in this request.
	 *
	 * @var string[]
	 */
	private static array $password_to = array();

	/**
	 * Listen to the two password-email filters. Each returns what it was given.
	 */
	public static function register(): void {
		add_filter( 'retrieve_password_notification_email', array( self::class, 'remember' ), PHP_INT_MAX );
		add_filter( 'wp_new_user_notification_email', array( self::class, 'remember' ), PHP_INT_MAX );
	}

	/**
	 * Forget the remembered password emails (tests only: a request keeps them to its end).
	 */
	public static function reset(): void {
		self::$password_to = array();
	}

	/**
	 * Remember a password email's recipient. WordPress changes the subject after these filters
	 * (wp_specialchars_decode, and sprintf for the new-user email), so the match is on `to` alone (SPEC §15.3).
	 *
	 * @param mixed $email The email WordPress is about to send.
	 * @return mixed The same.
	 */
	public static function remember( $email ) {
		try {
			if ( is_array( $email ) && isset( $email['to'] ) ) {
				self::$password_to[] = self::recipient_key( $email['to'] );
			}
		} catch ( \Throwable $e ) {
			Capture::record_error( $e );
		}
		return $email;
	}

	/**
	 * The content columns for one logged email.
	 *
	 * @param array<string, mixed> $args What WordPress passed to the wp_mail filter.
	 * @return array{body_state: string, body: string|null, headers: string|null}
	 */
	public static function columns( array $args ): array {
		$columns  = array(
			'body_state' => 'off',
			'body'       => null,
			'headers'    => null,
		);
		$password = self::is_password_email( $args );
		if ( empty( Screen::settings()['store_bodies'] ) ) {
			return $columns;
		}
		if ( $password || false === apply_filters( 'perfmail_store_body', true, $args ) ) {
			$columns['body_state'] = 'skipped';
			return $columns;
		}
		$body    = self::scalar_text( $args['message'] ?? '' );
		$headers = self::header_lines( $args['headers'] ?? null );
		if ( strlen( $body ) > self::MAX_BODY || strlen( (string) $headers ) > self::MAX_HEADERS ) {
			$columns['body_state'] = 'cut';
			$columns['body']       = mb_strcut( $body, 0, self::MAX_BODY, 'UTF-8' );
			$columns['headers']    = null === $headers ? null : mb_strcut( $headers, 0, self::MAX_HEADERS, 'UTF-8' );
			return $columns;
		}
		$columns['body_state'] = 'stored';
		$columns['body']       = $body;
		$columns['headers']    = $headers;
		return $columns;
	}

	/**
	 * Whether this call sends a remembered password email; a match is forgotten.
	 *
	 * @param array<string, mixed> $args The wp_mail() arguments.
	 */
	private static function is_password_email( array $args ): bool {
		if ( array() === self::$password_to || ! isset( $args['to'] ) ) {
			return false;
		}
		$key = array_search( self::recipient_key( $args['to'] ), self::$password_to, true );
		if ( false === $key ) {
			return false;
		}
		unset( self::$password_to[ $key ] );
		return true;
	}

	/**
	 * A `to` value, string or list, as one comparable string.
	 *
	 * @param mixed $to The recipients.
	 */
	private static function recipient_key( $to ): string {
		$list = is_array( $to ) ? $to : explode( ',', self::scalar_text( $to ) );
		$list = array_map( static fn( $one ): string => strtolower( trim( self::scalar_text( $one ) ) ), $list );
		return implode( ',', $list );
	}

	/**
	 * The header lines as passed, joined by line breaks; null when there are none.
	 *
	 * @param mixed $headers A string of lines or a list of lines.
	 */
	private static function header_lines( $headers ): ?string {
		if ( is_array( $headers ) ) {
			$headers = implode( "\n", array_map( array( self::class, 'scalar_text' ), $headers ) );
		}
		$headers = self::scalar_text( $headers );
		return '' === $headers ? null : $headers;
	}

	/**
	 * A value as text: a scalar cast with (string), anything else empty.
	 *
	 * @param mixed $value The value.
	 */
	private static function scalar_text( $value ): string {
		return is_scalar( $value ) ? (string) $value : '';
	}
}
