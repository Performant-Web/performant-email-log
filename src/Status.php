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
			return self::line( 'red', $text, Screen::url( 'log' ), __( 'Send a test email', 'performant-email-log' ) );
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
	 * The header as escaped HTML: a native inline notice with the colour also said in words.
	 *
	 * @param string|null $table_error The database error when the table could not be created.
	 */
	public static function header( ?string $table_error = null ): string {
		$line    = self::main_line( $table_error );
		$classes = array(
			'red'   => array( 'notice-error', __( 'Status: failing', 'performant-email-log' ) ),
			'amber' => array( 'notice-warning', __( 'Status: warning', 'performant-email-log' ) ),
			'green' => array( 'notice-success', __( 'Status: OK', 'performant-email-log' ) ),
			'grey'  => array( 'notice-info', __( 'Status: no email yet', 'performant-email-log' ) ),
		);
		$html    = '<div class="notice ' . esc_attr( $classes[ $line['colour'] ][0] ) . ' inline" data-perfmail-notice="' . esc_attr( $line['colour'] ) . '"><p>';
		$html   .= '<strong class="screen-reader-text">' . esc_html( $classes[ $line['colour'] ][1] ) . '. </strong>' . esc_html( $line['text'] );
		if ( null !== $line['link'] ) {
			$html .= ' <a href="' . esc_url( $line['link'] ) . '">' . esc_html( $line['link_label'] ) . '</a>';
		}
		return $html . '</p></div>';
	}

	/**
	 * F2's text for the No result state.
	 */
	private static function no_result_text(): string {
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
