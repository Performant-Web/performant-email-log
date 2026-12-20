<?php
/**
 * Plugin Name: Lab Nested
 * Description: Test-only (SPEC §12). Sends one email from its wp_mail_failed callback, the first time it runs.
 *
 * @package Performant\EmailLog
 */

/**
 * The nested send.
 */
class Perfmail_Lab_Nested {

	/**
	 * Whether the nested email has been sent.
	 *
	 * @var bool
	 */
	private static bool $ran = false;

	/** Switch it on, and arm it again. */
	public static function enable(): void {
		self::$ran = false;
		add_action( 'wp_mail_failed', array( __CLASS__, 'send' ), 10 );
	}

	/** Switch it off. */
	public static function disable(): void {
		remove_action( 'wp_mail_failed', array( __CLASS__, 'send' ), 10 );
	}

	/** Send the inner email, once. */
	public static function send(): void {
		if ( self::$ran ) {
			return;
		}
		self::$ran = true;
		wp_mail( 'ok@lab.test', 'nested: inner', 'x' );
	}
}

if ( ! defined( 'PERFMAIL_LAB_UNIT' ) ) {
	Perfmail_Lab_Nested::enable();
}
