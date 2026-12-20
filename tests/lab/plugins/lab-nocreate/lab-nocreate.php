<?php
/**
 * Plugin Name: Lab Nocreate
 * Description: Test-only (SPEC §12). Breaks a CREATE TABLE statement naming perfmail_log, so the table cannot be created.
 *
 * @package Performant\EmailLog
 */

/**
 * The broken CREATE TABLE.
 */
class Perfmail_Lab_Nocreate {

	/** Switch it on. */
	public static function enable(): void {
		add_filter( 'query', array( __CLASS__, 'break_create' ), 1 );
	}

	/** Switch it off. */
	public static function disable(): void {
		remove_filter( 'query', array( __CLASS__, 'break_create' ), 1 );
	}

	/**
	 * Turn our CREATE TABLE into a statement MySQL rejects.
	 *
	 * @param mixed $query The statement.
	 * @return mixed The statement, broken when it creates our table.
	 */
	public static function break_create( $query ) {
		if ( is_string( $query ) && preg_match( '/^\s*CREATE\s+(TEMPORARY\s+)?TABLE\b[^(]*perfmail_log/i', $query ) ) {
			return 'CREATE TABLE perfmail_lab_broken (';
		}
		return $query;
	}
}

if ( ! defined( 'PERFMAIL_LAB_UNIT' ) ) {
	Perfmail_Lab_Nocreate::enable();
}
