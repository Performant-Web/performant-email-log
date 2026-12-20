<?php
/**
 * Constants PHPStan can't see (defined by WordPress at runtime).
 *
 * @package Performant\EmailLog
 */

define( 'WP_UNINSTALL_PLUGIN', 'performant-email-log/performant-email-log.php' );

// Action Scheduler's functions, called only when it is loaded (CORE C5).
if ( ! function_exists( 'as_schedule_single_action' ) ) {
	/**
	 * Stub.
	 *
	 * @param array<mixed> $args Args.
	 */
	function as_schedule_single_action( int $timestamp, string $hook, array $args = array(), string $group = '', bool $unique = false, int $priority = 10 ): int {
		return 0;
	}

	/**
	 * Stub.
	 *
	 * @param array<mixed> $args Args.
	 */
	function as_schedule_recurring_action( int $timestamp, int $interval_in_seconds, string $hook, array $args = array(), string $group = '', bool $unique = false, int $priority = 10 ): int {
		return 0;
	}

	/**
	 * Stub.
	 *
	 * @param array<mixed> $args Args.
	 */
	function as_unschedule_all_actions( string $hook, array $args = array(), string $group = '' ): void {
	}

	/**
	 * Stub.
	 *
	 * @param array<string, mixed> $args Query.
	 * @return array<mixed>
	 */
	function as_get_scheduled_actions( array $args = array(), string $return_format = 'OBJECT' ): array {
		return array();
	}
}
