<?php
/**
 * The CSV export's download request (SPEC §8 F11).
 *
 * @package Performant\EmailLog
 */

namespace Performant\EmailLog\Admin;

use Performant\EmailLog\Export;

/**
 * Answers admin-post.php?action=perfmail_export: checks, then headers, then the file.
 * Nothing of the log is sent before every check has passed.
 */
final class ExportRequest {

	/**
	 * A logged-out visitor goes to the login page (admin-post.php would otherwise answer an empty 400).
	 */
	public static function logged_out(): void {
		auth_redirect();
	}

	/**
	 * Check the request and send the file.
	 *
	 * @param mixed $stream An open stream for the file; php://output by default.
	 * @param bool  $stop   Whether to stop the request afterwards (false in tests).
	 */
	public static function handle( $stream = null, bool $stop = true ): void {
		if ( ! current_user_can( Screen::capability() ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to access this page.' ), '', array( 'response' => 403 ) ); // phpcs:ignore WordPress.WP.I18n.MissingArgDomain -- WordPress's own string.
		}

		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Only compared by wp_verify_nonce().
		$nonce = isset( $_GET['_wpnonce'] ) ? wp_unslash( $_GET['_wpnonce'] ) : '';
		if ( ! is_string( $nonce ) || ! wp_verify_nonce( $nonce, 'perfmail_export' ) ) {
			wp_die( esc_html__( 'The link has expired. Go back to the Log tab and try again.', 'performant-email-log' ), '', array( 'response' => 403 ) );
		}

		$filters = self::filters( wp_unslash( $_GET ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Verified above; every value is checked in filters().
		if ( null === $filters ) {
			wp_die( esc_html__( "That filter isn't valid.", 'performant-email-log' ), '', array( 'response' => 400 ) );
		}

		if ( ! headers_sent() ) {
			foreach ( self::headers() as $line ) {
				header( $line );
			}
		}
		// admin-post.php passes the action name as the first argument, so anything but a stream means the response.
		$stream = is_resource( $stream ) ? $stream : fopen( 'php://output', 'w' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen
		if ( false !== $stream ) {
			Export::write( $stream, $filters );
		}

		if ( $stop ) {
			exit;
		}
	}

	/**
	 * The response headers.
	 *
	 * @return string[]
	 */
	public static function headers(): array {
		return array(
			'Content-Type: text/csv; charset=utf-8',
			'Content-Disposition: attachment; filename="email-log-' . wp_date( 'Y-m-d' ) . '.csv"',
			'Cache-Control: no-store',
			'X-Content-Type-Options: nosniff',
		);
	}

	/**
	 * The filters from the query, or null when one is not valid.
	 *
	 * @param array<string, mixed> $query The unslashed query arguments.
	 * @return array<string, string>|null
	 */
	private static function filters( array $query ): ?array {
		$status = $query['status'] ?? '';
		$from   = $query['from'] ?? '';
		$to     = $query['to'] ?? '';
		$text   = $query['s'] ?? '';
		if ( ! is_string( $status ) || ! is_string( $text ) || ! self::is_date( $from ) || ! self::is_date( $to ) ) {
			return null;
		}
		if ( '' !== $status && ! in_array( $status, array( 'sent', 'failed', 'unknown' ), true ) ) {
			return null;
		}
		return array(
			'status' => $status,
			'from'   => $from,
			'to'     => $to,
			's'      => trim( $text ),
		);
	}

	/**
	 * Whether a value is empty or a real Y-m-d date.
	 *
	 * @param mixed $value The raw value.
	 */
	private static function is_date( $value ): bool {
		if ( ! is_string( $value ) ) {
			return false;
		}
		if ( '' === $value ) {
			return true;
		}
		$date = \DateTimeImmutable::createFromFormat( '!Y-m-d', $value );
		return $date && $date->format( 'Y-m-d' ) === $value;
	}
}
