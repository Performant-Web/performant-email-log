<?php
/**
 * Plugin Name: Lab Double
 * Description: Test-only (SPEC §12). Takes over emails whose subject begins "double:", fires wp_mail_failed itself, returns false.
 *
 * @package Performant\EmailLog
 */

/**
 * The double failure.
 */
class Perfmail_Lab_Double {

	/** Switch it on. */
	public static function enable(): void {
		add_filter( 'pre_wp_mail', array( __CLASS__, 'take_over' ), 10, 2 );
	}

	/** Switch it off. */
	public static function disable(): void {
		remove_filter( 'pre_wp_mail', array( __CLASS__, 'take_over' ), 10 );
	}

	/**
	 * Fail the email on WordPress's behalf.
	 *
	 * @param mixed               $pre  What came before.
	 * @param array<string,mixed> $atts The wp_mail() arguments.
	 * @return mixed False for our emails, else $pre.
	 */
	public static function take_over( $pre, $atts = array() ) {
		$subject = is_array( $atts ) ? (string) ( $atts['subject'] ?? '' ) : '';
		if ( ! str_starts_with( $subject, 'double:' ) ) {
			return $pre;
		}
		do_action( 'wp_mail_failed', new WP_Error( 'wp_mail_failed', 'lab-double error', $atts ) );
		return false;
	}
}

if ( ! defined( 'PERFMAIL_LAB_UNIT' ) ) {
	Perfmail_Lab_Double::enable();
}
