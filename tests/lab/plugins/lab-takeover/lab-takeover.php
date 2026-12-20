<?php
/**
 * Plugin Name: Lab Takeover
 * Description: Test-only (SPEC §12). Answers pre_wp_mail with the option perfmail_lab_takeover (true or false).
 *
 * @package Performant\EmailLog
 */

/**
 * The pre_wp_mail takeover.
 */
class Perfmail_Lab_Takeover {

	/** Switch it on. */
	public static function enable(): void {
		add_filter( 'pre_wp_mail', array( __CLASS__, 'answer' ) );
	}

	/** Switch it off. */
	public static function disable(): void {
		remove_filter( 'pre_wp_mail', array( __CLASS__, 'answer' ) );
	}

	/**
	 * Take the email over.
	 *
	 * @return bool The option's value.
	 */
	public static function answer(): bool {
		return (bool) get_option( 'perfmail_lab_takeover', false );
	}
}

if ( ! defined( 'PERFMAIL_LAB_UNIT' ) ) {
	Perfmail_Lab_Takeover::enable();
}
