<?php
/**
 * Plugin Name: Lab Mailer
 * Description: Test-only (SPEC §12). Defines wp_mail() itself and records to the lab, as a mail plugin that replaces it would.
 *
 * @package Performant\EmailLog
 */

if ( ! function_exists( 'wp_mail' ) ) {
	/**
	 * A wp_mail() that sends nothing and records what it was given.
	 *
	 * @param string|string[] $to          Recipients.
	 * @param string          $subject     Subject.
	 * @param string          $message     Body.
	 * @param string|string[] $headers     Headers.
	 * @param string|string[] $attachments Attachments.
	 * @return bool Always true.
	 */
	function wp_mail( $to, $subject, $message, $headers = '', $attachments = array() ) { // phpcs:ignore Universal.NamingConventions.NoReservedKeywordParameterNames
		$args = apply_filters( 'wp_mail', compact( 'to', 'subject', 'message', 'headers', 'attachments' ) );
		if ( function_exists( 'perfmail_lab_record' ) ) {
			perfmail_lab_record( null, is_array( $args ) ? $args : array() );
		}
		return true;
	}
}
