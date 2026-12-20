<?php
/**
 * Plugin Name: Lab Sender
 * Description: Test-only (SPEC §12). Calls wp_mail(), from a function and from an admin-post action.
 *
 * @package Performant\EmailLog
 */

/**
 * Send an email. The direct caller of wp_mail(), which is the frame Source reads.
 *
 * @param string|string[] $to          Recipients.
 * @param string          $subject     Subject.
 * @param string          $message     Body.
 * @param string|string[] $headers     Headers.
 * @param string|string[] $attachments Attachment paths.
 * @return bool What wp_mail() returned.
 */
function perfmail_lab_send( $to, $subject, $message, $headers = '', $attachments = array() ) {
	return wp_mail( $to, $subject, $message, $headers, $attachments );
}

/**
 * The admin-post action, for Playwright.
 */
class Perfmail_Lab_Sender {

	/** Switch the action on. */
	public static function enable(): void {
		add_action( 'admin_post_perfmail_lab_send', array( __CLASS__, 'handle' ) );
	}

	/** Switch the action off. */
	public static function disable(): void {
		remove_action( 'admin_post_perfmail_lab_send', array( __CLASS__, 'handle' ) );
	}

	/** Send what the request asks for, then answer with the result. */
	public static function handle(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( 'Forbidden', '', array( 'response' => 403 ) );
		}
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- A dev-only lab action, administrators only.
		$to      = isset( $_GET['to'] ) ? sanitize_text_field( wp_unslash( $_GET['to'] ) ) : 'ok@lab.test';
		$subject = isset( $_GET['subject'] ) ? sanitize_text_field( wp_unslash( $_GET['subject'] ) ) : 'Lab';
		// phpcs:enable
		$result = perfmail_lab_send( $to, $subject, 'Lab message' );
		wp_die( $result ? 'sent' : 'failed', '', array( 'response' => 200 ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Literal.
	}
}

if ( ! defined( 'PERFMAIL_LAB_UNIT' ) ) {
	Perfmail_Lab_Sender::enable();
}
