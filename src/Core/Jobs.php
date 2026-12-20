<?php
/**
 * The job runner (CORE C5): time-limited background jobs on Action Scheduler or WP-Cron.
 *
 * @package Performant\EmailLog
 */

namespace Performant\EmailLog\Core;

/**
 * A job is a callback called as `callback( float $deadline ): bool`; `true` means more work,
 * and the next run is scheduled now. One run per job at a time (a lock option); a run that
 * throws is recorded and not retried (STANDARDS N8).
 */
final class Jobs {

	public const STATE_OPTION = 'perfmail_jobs';

	public const LOCK_PREFIX = 'perfmail_joblock_';

	private const HOOK_PREFIX = 'perfmail_job_';

	private const GROUP = 'perfmail';

	private const DEFAULT_TIME_LIMIT = 20;

	private const STALE_LOCK_GRACE = 60;

	/**
	 * Registered jobs.
	 *
	 * @var array<string, array{callback: callable, time_limit: int}>
	 */
	private static array $jobs = array();

	/**
	 * The runner a test forced, or null to choose.
	 *
	 * @var string|null
	 */
	private static ?string $forced_runner = null;

	/**
	 * Register a job. Adds its actions; schedules nothing and costs no query.
	 *
	 * @param string               $name Job name.
	 * @param array<string, mixed> $args `callback` (callable) and `time_limit` (seconds, default 20).
	 */
	public static function register( string $name, array $args ): void {
		if ( ! is_callable( $args['callback'] ?? null ) ) {
			return;
		}
		self::$jobs[ $name ] = array(
			'callback'   => $args['callback'],
			'time_limit' => max( 1, (int) ( $args['time_limit'] ?? self::DEFAULT_TIME_LIMIT ) ),
		);

		$run = static function () use ( $name ): void {
			self::run( $name );
		};
		add_action( self::hook( $name ), $run );
		add_action( self::daily_hook( $name ), $run );
	}

	/**
	 * Start a run now, unless one is pending. Clears a stop request.
	 *
	 * @param string $name Job name.
	 * @return bool False when a run was already pending.
	 */
	public static function start( string $name ): bool {
		self::update_state( $name, array( 'stop' => false ) );
		return self::schedule( $name, time() );
	}

	/**
	 * One run at a given time, unless one is pending.
	 *
	 * @param string $name      Job name.
	 * @param int    $timestamp When.
	 * @return bool False when a run was already pending.
	 */
	public static function start_at( string $name, int $timestamp ): bool {
		return self::schedule( $name, $timestamp );
	}

	/**
	 * A run every 24 hours on its own hook, so a one-off run never moves the daily slot.
	 *
	 * @param string $name Job name.
	 * @return bool False when the daily run already exists.
	 */
	public static function daily( string $name ): bool {
		$hook = self::daily_hook( $name );
		if ( null !== self::next( $hook ) ) {
			return false;
		}
		if ( 'action-scheduler' === self::runner() ) {
			as_schedule_recurring_action( time(), DAY_IN_SECONDS, $hook, array(), self::GROUP );
			return true;
		}
		return true === wp_schedule_event( time(), 'daily', $hook );
	}

	/**
	 * Remove every pending run of a job, on both runners.
	 *
	 * @param string $name Job name.
	 */
	public static function cancel( string $name ): void {
		foreach ( array( self::hook( $name ), self::daily_hook( $name ) ) as $hook ) {
			wp_clear_scheduled_hook( $hook );
			if ( self::action_scheduler_ready() ) {
				as_unschedule_all_actions( $hook, array(), self::GROUP );
			}
		}
	}

	/**
	 * Remove every pending run of every job, registered or not (deactivation, uninstall).
	 */
	public static function unschedule_all(): void {
		foreach ( _get_cron_array() as $events ) {
			foreach ( array_keys( (array) $events ) as $hook ) {
				if ( str_starts_with( (string) $hook, self::HOOK_PREFIX ) ) {
					wp_clear_scheduled_hook( (string) $hook );
				}
			}
		}
		if ( self::action_scheduler_ready() ) {
			as_unschedule_all_actions( '', array(), self::GROUP );
		}
	}

	/**
	 * Ask a running job to stop after its current batch.
	 *
	 * @param string $name Job name.
	 */
	public static function request_stop( string $name ): void {
		self::update_state( $name, array( 'stop' => true ) );
	}

	/**
	 * Whether a stop was asked for since the last start().
	 *
	 * @param string $name Job name.
	 */
	public static function stop_requested( string $name ): bool {
		return ! empty( self::state( $name )['stop'] );
	}

	/**
	 * Record a job's progress.
	 *
	 * @param string $name  Job name.
	 * @param int    $done  Items done.
	 * @param int    $total Items in all.
	 */
	public static function set_progress( string $name, int $done, int $total ): void {
		self::update_state( $name, array( 'progress' => array( $done, $total ) ) );
	}

	/**
	 * What a job is doing.
	 *
	 * @param string $name Job name.
	 * @return array<string, mixed> `scheduled` (next time or null), `running`, `runner`, `last_run`,
	 *                              `last_error` ([ text, time ] or null), `progress` ([ done, total ] or null).
	 */
	public static function status( string $name ): array {
		$state = self::state( $name );
		$times = array_filter( array( self::next( self::hook( $name ) ), self::next( self::daily_hook( $name ) ) ) );
		$lock  = (int) get_option( self::LOCK_PREFIX . $name, 0 );
		return array(
			'scheduled'  => $times ? min( $times ) : null,
			'running'    => $lock > 0 && ! self::lock_is_stale( $name, $lock ),
			'runner'     => self::runner(),
			'last_run'   => $state['last_run'] ?? null,
			'last_error' => $state['last_error'] ?? null,
			'progress'   => $state['progress'] ?? null,
		);
	}

	/**
	 * Force a runner (tests only).
	 *
	 * @internal
	 * @param string|null $runner `action-scheduler`, `wp-cron`, or null to choose.
	 */
	public static function use_runner( ?string $runner ): void {
		self::$forced_runner = $runner;
	}

	/**
	 * Run a job once, under its lock. Hooked to the job's actions.
	 *
	 * @param string $name Job name.
	 */
	public static function run( string $name ): void {
		$job = self::$jobs[ $name ] ?? null;
		if ( null === $job || ! self::take_lock( $name ) ) {
			return;
		}
		try {
			$more = (bool) call_user_func( $job['callback'], microtime( true ) + $job['time_limit'] );
			self::update_state(
				$name,
				array(
					'last_run'   => time(),
					'last_error' => null,
				)
			);
			if ( $more ) {
				self::schedule( $name, time() );
			}
		} catch ( \Throwable $e ) {
			// The class, not the message: a message may hold an address (Must never 8).
			Events::failure( 'job', get_class( $e ), array( 'job' => $name ) );
			self::update_state(
				$name,
				array(
					'last_run'   => time(),
					'last_error' => array( mb_substr( $e->getMessage(), 0, 500 ), time() ),
				)
			);
		} finally {
			delete_option( self::LOCK_PREFIX . $name );
		}
	}

	/**
	 * Take the job's lock, replacing one left by a crashed run.
	 *
	 * @param string $name Job name.
	 */
	private static function take_lock( string $name ): bool {
		$option = self::LOCK_PREFIX . $name;
		if ( add_option( $option, time(), '', false ) ) {
			return true;
		}
		if ( ! self::lock_is_stale( $name, (int) get_option( $option, 0 ) ) ) {
			return false;
		}
		update_option( $option, time(), false );
		return true;
	}

	/**
	 * Whether a lock is older than the job's time limit plus a minute.
	 *
	 * @param string $name Job name.
	 * @param int    $time The lock's time.
	 */
	private static function lock_is_stale( string $name, int $time ): bool {
		$limit = self::$jobs[ $name ]['time_limit'] ?? self::DEFAULT_TIME_LIMIT;
		return $time < time() - ( $limit + self::STALE_LOCK_GRACE );
	}

	/**
	 * One run on the job's one-off hook, unless one is pending.
	 *
	 * @param string $name      Job name.
	 * @param int    $timestamp When.
	 */
	private static function schedule( string $name, int $timestamp ): bool {
		$hook = self::hook( $name );
		if ( null !== self::next( $hook ) ) {
			return false;
		}
		if ( 'action-scheduler' === self::runner() ) {
			return 0 < as_schedule_single_action( $timestamp, $hook, array(), self::GROUP );
		}
		return true === wp_schedule_single_event( $timestamp, $hook, array(), true );
	}

	/**
	 * The next pending run of a hook on either runner, or null.
	 *
	 * @param string $hook The hook.
	 */
	private static function next( string $hook ): ?int {
		$time = wp_next_scheduled( $hook );
		if ( false !== $time ) {
			return (int) $time;
		}
		if ( ! self::action_scheduler_ready() ) {
			return null;
		}
		// Pending only: the action that is running now must not count as the next run.
		$actions = as_get_scheduled_actions(
			array(
				'hook'     => $hook,
				'group'    => self::GROUP,
				'status'   => 'pending',
				'per_page' => 1,
				'orderby'  => 'date',
				'order'    => 'ASC',
			)
		);
		foreach ( $actions as $action ) {
			$date = $action->get_schedule()->get_date();
			return $date ? $date->getTimestamp() : time();
		}
		return null;
	}

	/**
	 * `action-scheduler` when it is loaded and initialised, otherwise `wp-cron`.
	 */
	private static function runner(): string {
		if ( null !== self::$forced_runner ) {
			return self::$forced_runner;
		}
		return self::action_scheduler_ready() ? 'action-scheduler' : 'wp-cron';
	}

	/**
	 * Whether Action Scheduler's functions can be called.
	 */
	private static function action_scheduler_ready(): bool {
		return function_exists( 'as_schedule_single_action' ) && did_action( 'action_scheduler_init' ) > 0;
	}

	/**
	 * The one-off hook.
	 *
	 * @param string $name Job name.
	 */
	private static function hook( string $name ): string {
		return self::HOOK_PREFIX . $name;
	}

	/**
	 * The daily hook.
	 *
	 * @param string $name Job name.
	 */
	private static function daily_hook( string $name ): string {
		return self::HOOK_PREFIX . $name . '_daily';
	}

	/**
	 * A job's stored state.
	 *
	 * @param string $name Job name.
	 * @return array<string, mixed>
	 */
	private static function state( string $name ): array {
		$all = get_option( self::STATE_OPTION, array() );
		return is_array( $all ) && is_array( $all[ $name ] ?? null ) ? $all[ $name ] : array();
	}

	/**
	 * Merge values into a job's stored state.
	 *
	 * @param string               $name   Job name.
	 * @param array<string, mixed> $values The values.
	 */
	private static function update_state( string $name, array $values ): void {
		$all          = get_option( self::STATE_OPTION, array() );
		$all          = is_array( $all ) ? $all : array();
		$all[ $name ] = array_merge( self::state( $name ), $values );
		update_option( self::STATE_OPTION, $all, false );
	}
}
