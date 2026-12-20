<?php
/**
 * The job runner (CORE C5).
 *
 * @package Performant\EmailLog
 */

namespace Performant\EmailLog\Tests\Core;

use Performant\EmailLog\Core\Events;
use Performant\EmailLog\Core\Jobs;
use WP_UnitTestCase;

/**
 * Covers src/Core/Jobs.php.
 */
class JobsTest extends WP_UnitTestCase {

	/**
	 * Deadlines the callbacks received.
	 *
	 * @var float[]
	 */
	private array $deadlines = array();

	public function set_up() {
		parent::set_up();
		Jobs::use_runner( 'wp-cron' );
		$this->deadlines = array();
	}

	public function tear_down() {
		Jobs::unschedule_all();
		Jobs::use_runner( null );
		delete_option( Jobs::STATE_OPTION );
		delete_option( Events::OPTION );
		parent::tear_down();
	}

	/**
	 * Register a job whose callback returns the given answers in turn.
	 *
	 * @param string $name    Job name.
	 * @param bool[] $answers Return values.
	 */
	private function register( string $name, array $answers ): void {
		Jobs::register(
			$name,
			array(
				'callback' => function ( float $deadline ) use ( &$answers ): bool {
					$this->deadlines[] = $deadline;
					return (bool) array_shift( $answers );
				},
			)
		);
	}

	/**
	 * Pending WP-Cron events of a hook.
	 *
	 * @param string $hook The hook.
	 * @return int[] Timestamps.
	 */
	private function pending( string $hook ): array {
		$found = array();
		foreach ( (array) _get_cron_array() as $time => $events ) {
			if ( isset( $events[ $hook ] ) ) {
				$found[] = (int) $time;
			}
		}
		return $found;
	}

	/**
	 * Fire a job's pending event as WP-Cron does: unschedule it, then run the hook.
	 *
	 * @param string $name Job name.
	 */
	private function fire( string $name ): void {
		$hook = 'perfmail_job_' . $name;
		$time = wp_next_scheduled( $hook );
		$this->assertNotFalse( $time, 'a pending run' );
		wp_unschedule_event( $time, $hook );
		do_action( $hook ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.DynamicHooknameFound -- perfmail_job_<name>.
	}

	public function test_more_work_schedules_the_next_run_until_done() {
		$this->register( 'more', array( true, true, false ) );
		$this->assertTrue( Jobs::start( 'more' ) );
		$this->fire( 'more' );
		$this->assertCount( 1, $this->pending( 'perfmail_job_more' ), 'after run 1' );
		$this->fire( 'more' );
		$this->assertCount( 1, $this->pending( 'perfmail_job_more' ), 'after run 2' );
		$this->fire( 'more' );
		$this->assertCount( 0, $this->pending( 'perfmail_job_more' ), 'after run 3' );
		$this->assertCount( 3, $this->deadlines );
	}

	public function test_second_start_while_pending_returns_false() {
		$this->register( 'twice', array() );
		$this->assertTrue( Jobs::start( 'twice' ) );
		$this->assertFalse( Jobs::start( 'twice' ) );
		$this->assertCount( 1, $this->pending( 'perfmail_job_twice' ) );
	}

	public function test_start_at_schedules_at_the_given_time() {
		$this->register( 'later', array() );
		$at = time() + 3600;
		$this->assertTrue( Jobs::start_at( 'later', $at ) );
		$this->assertSame( array( $at ), $this->pending( 'perfmail_job_later' ) );
		$this->assertFalse( Jobs::start_at( 'later', $at + 60 ) );
		$this->assertSame( $at, Jobs::status( 'later' )['scheduled'] );
	}

	public function test_daily_twice_leaves_one_recurring_event() {
		$this->register( 'day', array() );
		$this->assertTrue( Jobs::daily( 'day' ) );
		$this->assertFalse( Jobs::daily( 'day' ) );
		$this->assertCount( 1, $this->pending( 'perfmail_job_day_daily' ) );
		$this->assertSame( 'daily', wp_get_schedule( 'perfmail_job_day_daily' ) );
		$this->assertTrue( Jobs::start( 'day' ), 'a one-off run beside the daily one' );
	}

	public function test_cancel_and_unschedule_all_leave_no_event() {
		$this->register( 'a', array() );
		$this->register( 'b', array() );
		Jobs::start( 'a' );
		Jobs::daily( 'a' );
		Jobs::start( 'b' );
		Jobs::cancel( 'a' );
		$this->assertSame( array(), $this->pending( 'perfmail_job_a' ) );
		$this->assertSame( array(), $this->pending( 'perfmail_job_a_daily' ) );
		$this->assertCount( 1, $this->pending( 'perfmail_job_b' ) );
		Jobs::daily( 'b' );
		Jobs::unschedule_all();
		$this->assertSame( array(), $this->pending( 'perfmail_job_b' ) );
		$this->assertSame( array(), $this->pending( 'perfmail_job_b_daily' ) );
	}

	public function test_callback_gets_a_deadline_20_seconds_ahead() {
		$this->register( 'deadline', array( false ) );
		$now = microtime( true );
		Jobs::run( 'deadline' );
		$this->assertCount( 1, $this->deadlines );
		$this->assertEqualsWithDelta( $now + 20, $this->deadlines[0], 1 );
	}

	public function test_stop_request_lasts_until_the_next_start() {
		$this->register( 'stop', array() );
		$this->assertFalse( Jobs::stop_requested( 'stop' ) );
		Jobs::request_stop( 'stop' );
		$this->assertTrue( Jobs::stop_requested( 'stop' ) );
		Jobs::start( 'stop' );
		$this->assertFalse( Jobs::stop_requested( 'stop' ) );
	}

	public function test_progress_shows_in_status() {
		$this->register( 'progress', array() );
		Jobs::set_progress( 'progress', 3, 10 );
		$status = Jobs::status( 'progress' );
		$this->assertSame( array( 3, 10 ), $status['progress'] );
		$this->assertSame( 'wp-cron', $status['runner'] );
		$this->assertNull( $status['scheduled'] );
		$this->assertFalse( $status['running'] );
	}

	public function test_a_fresh_lock_skips_the_callback() {
		$this->register( 'x', array( false ) );
		add_option( 'perfmail_joblock_x', time() - 10, '', false );
		Jobs::run( 'x' );
		$this->assertSame( array(), $this->deadlines );
		$this->assertTrue( Jobs::status( 'x' )['running'] );
		delete_option( 'perfmail_joblock_x' );
	}

	public function test_a_stale_lock_is_replaced_and_the_lock_is_gone_after() {
		$this->register( 'x', array( false ) );
		add_option( 'perfmail_joblock_x', time() - 81, '', false );
		Jobs::run( 'x' );
		$this->assertCount( 1, $this->deadlines );
		$this->assertFalse( get_option( 'perfmail_joblock_x', false ) );
		$this->assertIsInt( Jobs::status( 'x' )['last_run'] );
	}

	public function test_a_throwing_callback_is_recorded_once_and_not_retried() {
		Jobs::register(
			'boom',
			array(
				'callback' => static function (): bool {
					throw new \RuntimeException( 'Could not reach someone@example.com' );
				},
			)
		);
		Jobs::start( 'boom' );
		$this->fire( 'boom' );

		$this->assertFalse( get_option( 'perfmail_joblock_boom', false ), 'lock released' );
		$this->assertSame( array(), $this->pending( 'perfmail_job_boom' ), 'no retry' );

		$failures = Events::recent( 20, 'failure' );
		$this->assertCount( 1, $failures );
		$this->assertSame( 'job', $failures[0]['type'] );
		$this->assertSame( 'RuntimeException', $failures[0]['message'] );
		$this->assertSame( array( 'job' => 'boom' ), $failures[0]['data'] );
		$this->assertStringNotContainsString( '@', (string) wp_json_encode( Events::recent() ) );

		$error = Jobs::status( 'boom' )['last_error'];
		$this->assertSame( 'Could not reach someone@example.com', $error[0] );
		$this->assertIsInt( $error[1] );
	}

	public function test_action_scheduler_runner() {
		if ( ! class_exists( 'WooCommerce' ) || ! function_exists( 'as_get_scheduled_actions' ) || ! did_action( 'action_scheduler_init' ) ) {
			$this->markTestSkipped( 'Action Scheduler runs only with WooCommerce loaded.' );
		}
		Jobs::use_runner( 'action-scheduler' );
		$this->register( 'as', array() );
		$pending = static function (): array {
			return as_get_scheduled_actions(
				array(
					'group'    => 'perfmail',
					'status'   => 'pending',
					'per_page' => -1,
				),
				'ids'
			);
		};
		$this->assertTrue( Jobs::start( 'as' ) );
		$this->assertCount( 1, $pending() );
		$this->assertFalse( Jobs::start( 'as' ) );
		$this->assertCount( 1, $pending() );
		$this->assertSame( array(), $this->pending( 'perfmail_job_as' ), 'not on WP-Cron' );
		Jobs::unschedule_all();
		$this->assertCount( 0, $pending() );
	}
}
