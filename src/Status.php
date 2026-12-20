<?php
/**
 * The status header: the main line above the tabs (SPEC §8 F10).
 *
 * @package Performant\EmailLog
 */

namespace Performant\EmailLog;

use Performant\EmailLog\Admin\Screen;

/**
 * Colour and text of the first matching line of F10's table, from the last 24 hours of the log.
 */
final class Status {

	/**
	 * The text of an empty log (F4); also the grey line when there are no rows at all.
	 */
	public static function empty_state(): string {
		return __( 'No email logged yet. Every email this site sends from now on appears here. Send a test email to see it work.', 'performant-email-log' );
	}

	/**
	 * The main line.
	 *
	 * @param string|null $table_error The database error when the table could not be created.
	 * @return array{colour: string, text: string, link: ?string, link_label: string}
	 */
	public static function main_line( ?string $table_error = null ): array {
		if ( null !== $table_error ) {
			/* translators: %s: the database error. */
			return self::line( 'red', sprintf( __( "The plugin's table could not be created: %s", 'performant-email-log' ), $table_error ) );
		}
		$counts = Log::counts_since( gmdate( 'Y-m-d H:i:s', time() - DAY_IN_SECONDS ) );
		$sent   = $counts['sent'];
		$failed = $counts['failed'];
		$none   = $counts['unknown'];
		$all    = $sent + $failed + $none;

		if ( $failed > 0 && 0 === $sent ) {
			/* translators: %d: how many emails failed. */
			$text = sprintf( _n( 'No email was sent in the last 24 hours: all %d failed.', 'No email was sent in the last 24 hours: all %d failed.', $failed, 'performant-email-log' ), $failed );
			return self::line( 'red', $text . self::latest_cause_text(), Screen::url( 'log' ), __( 'Send a test email', 'performant-email-log' ) );
		}
		if ( $failed > 0 ) {
			/* translators: 1: how many emails failed, 2: how many were logged in all. */
			$text = sprintf( _n( '%1$d of %2$d email failed in the last 24 hours.', '%1$d of %2$d emails failed in the last 24 hours.', $all, 'performant-email-log' ), $failed, $all );
			return self::line( 'amber', $text, add_query_arg( 'status', 'failed', Screen::url( 'log' ) ), __( 'Show the failed emails', 'performant-email-log' ) );
		}
		if ( $none > 0 && 0 === $sent ) {
			/* translators: %d: how many emails ended with no result. */
			$text = sprintf( _n( '%d email in the last 24 hours ended with no result.', '%d emails in the last 24 hours ended with no result.', $none, 'performant-email-log' ), $none );
			return self::line( 'amber', $text . ' ' . self::no_result_text() );
		}
		if ( $sent > 0 ) {
			/* translators: %d: how many emails were sent. */
			$text = sprintf( _n( '%d email sent in the last 24 hours, none failed.', '%d emails sent in the last 24 hours, none failed.', $sent, 'performant-email-log' ), $sent );
			if ( $none > 0 ) {
				/* translators: %d: how many emails ended with no result. */
				$text .= ' ' . sprintf( _n( '%d ended with no result.', '%d ended with no result.', $none, 'performant-email-log' ), $none );
			}
			return self::line( 'green', $text );
		}
		return self::line( 'grey', Log::has_rows() ? __( 'No email was sent in the last 24 hours.', 'performant-email-log' ) : self::empty_state() );
	}

	/**
	 * " Latest cause: <label>. <fix>" for the newest failure in the last 24 hours; empty when it has no cause.
	 */
	private static function latest_cause_text(): string {
		$failure = Log::latest_failure_since( gmdate( 'Y-m-d H:i:s', time() - DAY_IN_SECONDS ) );
		if ( null === $failure || null === $failure['cause'] || '' === $failure['cause'] ) {
			return '';
		}
		$cause = Causes::get( $failure['cause'] );
		/* translators: %s: the label of the cause, such as "Could not reach the mail server". */
		$text = ' ' . sprintf( __( 'Latest cause: %s.', 'performant-email-log' ), $cause['label'] );
		return '' === $cause['fix'] ? $text : $text . ' ' . $cause['fix'];
	}

	/**
	 * The header as escaped HTML: a native inline notice with the colour also said in words.
	 *
	 * @param string|null $table_error The database error when the table could not be created.
	 */
	public static function header( ?string $table_error = null ): string {
		$line           = self::main_line( $table_error );
		$notes          = null === $table_error ? self::notes() : array();
		$line['colour'] = self::colour_with_notes( $line['colour'], $notes );
		$classes        = array(
			'red'   => array( 'notice-error', __( 'Status: failing', 'performant-email-log' ) ),
			'amber' => array( 'notice-warning', __( 'Status: warning', 'performant-email-log' ) ),
			'green' => array( 'notice-success', __( 'Status: OK', 'performant-email-log' ) ),
			'grey'  => array( 'notice-info', __( 'Status: no email yet', 'performant-email-log' ) ),
		);
		$html           = '<div class="notice ' . esc_attr( $classes[ $line['colour'] ][0] ) . ' inline" data-perfmail-notice="' . esc_attr( $line['colour'] ) . '"><p>';
		$html          .= '<strong class="screen-reader-text">' . esc_html( $classes[ $line['colour'] ][1] ) . '. </strong>' . esc_html( $line['text'] );
		if ( null !== $line['link'] ) {
			$html .= ' <a href="' . esc_url( $line['link'] ) . '">' . esc_html( $line['link_label'] ) . '</a>';
		}
		$html .= '</p>';
		foreach ( $notes as $note ) {
			$html .= '<p data-perfmail-note="' . esc_attr( $note['key'] ) . '">' . esc_html( $note['text'] ) . '</p>';
		}
		return $html . '</div>';
	}

	/**
	 * F10's colour rule: a green or grey main line with at least one note is amber.
	 *
	 * @param string                                       $colour The main line's colour.
	 * @param array<int, array{key: string, text: string}> $notes  The notes.
	 */
	public static function colour_with_notes( string $colour, array $notes ): string {
		return $notes && in_array( $colour, array( 'green', 'grey' ), true ) ? 'amber' : $colour;
	}

	/**
	 * The notes under the main line, in F10's order.
	 *
	 * @param string|null $mail_file The file defining wp_mail(); null reads it from PHP.
	 * @return array<int, array{key: string, text: string}>
	 */
	public static function notes( ?string $mail_file = null ): array {
		$notes = array();
		$error = self::write_error();
		if ( null !== $error ) {
			$notes[] = array(
				'key'  => 'write_error',
				/* translators: %s: the database or PHP error. */
				'text' => sprintf( __( 'The last email could not be logged: %s', 'performant-email-log' ), $error ),
			);
		}
		$alert = self::alert_error();
		if ( null !== $alert ) {
			$notes[] = array(
				'key'  => 'alert_error',
				/* translators: 1: the alert's address, 2: the error. */
				'text' => sprintf( __( 'The alert email to %1$s could not be sent: %2$s. Failed emails still show on this screen.', 'performant-email-log' ), Screen::settings()['alert_address'], $alert ),
			);
		}
		$mail_file = $mail_file ?? self::mail_function_file();
		if ( null !== $mail_file && wp_normalize_path( $mail_file ) !== wp_normalize_path( ABSPATH . 'wp-includes/pluggable.php' ) ) {
			$notes[] = array(
				'key'  => 'wp_mail_replaced',
				/* translators: %s: the name of the plugin that replaces wp_mail(). */
				'text' => sprintf( __( "Another plugin (%s) replaces WordPress's mail function. Emails it sends may not appear here.", 'performant-email-log' ), self::owner_name( $mail_file ) ),
			);
		}
		return $notes;
	}

	/**
	 * The file that defines wp_mail().
	 */
	public static function mail_function_file(): ?string {
		try {
			$file = ( new \ReflectionFunction( 'wp_mail' ) )->getFileName();
		} catch ( \ReflectionException $e ) {
			unset( $e );
			return null;
		}
		return false === $file ? null : $file;
	}

	/**
	 * The stored write error, when it is newer than the newest row (F1).
	 */
	private static function write_error(): ?string {
		$state = get_option( 'perfmail_state', array() );
		$text  = is_array( $state ) ? (string) ( $state['last_error'] ?? '' ) : '';
		$time  = is_array( $state ) ? (int) ( $state['last_error_time'] ?? 0 ) : 0;
		if ( '' === $text || 0 === $time ) {
			return null;
		}
		$newest = Log::newest_created();
		if ( null !== $newest && strtotime( $newest . ' UTC' ) >= $time ) {
			return null;
		}
		return $text;
	}

	/**
	 * The alert email's own error (SPEC §8 F7), while the alert is on.
	 */
	private static function alert_error(): ?string {
		$error = (string) ( Alerts::state()['alert_error'] ?? '' );
		return '' === $error || empty( Screen::settings()['alert_email'] ) ? null : $error;
	}

	/**
	 * The name of the plugin whose folder or file holds a file, else the file's base name.
	 *
	 * @param string $file Absolute path.
	 */
	private static function owner_name( string $file ): string {
		$file = wp_normalize_path( $file );
		if ( defined( 'WPMU_PLUGIN_DIR' ) && str_starts_with( $file, trailingslashit( wp_normalize_path( WPMU_PLUGIN_DIR ) ) ) ) {
			if ( ! function_exists( 'get_mu_plugins' ) ) {
				require_once ABSPATH . 'wp-admin/includes/plugin.php';
			}
			foreach ( get_mu_plugins() as $key => $data ) {
				if ( trailingslashit( wp_normalize_path( WPMU_PLUGIN_DIR ) ) . $key === $file && '' !== $data['Name'] ) {
					return $data['Name'];
				}
			}
		}
		$root = trailingslashit( wp_normalize_path( WP_PLUGIN_DIR ) );
		if ( str_starts_with( $file, $root ) ) {
			if ( ! function_exists( 'get_plugins' ) ) {
				require_once ABSPATH . 'wp-admin/includes/plugin.php';
			}
			$relative = substr( $file, strlen( $root ) );
			$folder   = strtok( $relative, '/' );
			foreach ( get_plugins() as $key => $data ) {
				$same_file   = $key === $relative;
				$same_folder = false !== strpos( $relative, '/' ) && 0 === strpos( $key, $folder . '/' );
				if ( ( $same_file || $same_folder ) && '' !== $data['Name'] ) {
					return $data['Name'];
				}
			}
		}
		return basename( $file );
	}

	/**
	 * F2's text for the No result state.
	 */
	public static function no_result_text(): string {
		return __( "The request ended before WordPress reported a result. Usual causes: the connection to the mail server timed out, PHP ran out of time or memory, or a mail plugin that doesn't report its result. Send a test email to see which.", 'performant-email-log' );
	}

	/**
	 * Shape a line.
	 *
	 * @param string      $colour red, amber, green or grey.
	 * @param string      $text   The text.
	 * @param string|null $link   An address to link to.
	 * @param string      $label  The link's words.
	 * @return array{colour: string, text: string, link: ?string, link_label: string}
	 */
	private static function line( string $colour, string $text, ?string $link = null, string $label = '' ): array {
		return array(
			'colour'     => $colour,
			'text'       => $text,
			'link'       => $link,
			'link_label' => $label,
		);
	}
}
