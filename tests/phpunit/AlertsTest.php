<?php
/**
 * The failure alert email (SPEC §8 F7, Must never 5, §10).
 *
 * @package Performant\EmailLog
 */

namespace Performant\EmailLog\Tests;

use Performant\EmailLog\Admin\Screen;
use Performant\EmailLog\Alerts;
use Performant\EmailLog\Capture;
use Performant\EmailLog\Core\Jobs;
use Performant\EmailLog\Jobs\AlertJob;
use Performant\EmailLog\Lifecycle;
use Performant\EmailLog\LogQuery;

/**
 * Covers src/Alerts.php, src/Jobs/AlertJob.php and their calls from Capture and Lifecycle.
 */
class AlertsTest extends LabTestCase {

	private const HOOK = 'perfmail_job_alert';

	/**
	 * 10:00 UTC on a fixed day: the test clock.
	 *
	 * @var int
	 */
	private int $ten;

	public function set_up() {
		parent::set_up();
		// CREATE/DROP TABLE commit implicitly: run without temporary-table rewriting.
		remove_filter( 'query', array( $this, '_create_temporary_tables' ) );
		remove_filter( 'query', array( $this, '_drop_temporary_tables' ) );
		$this->drop();
		Lifecycle::activate( false );
		Capture::reset();
		Jobs::use_runner( 'wp-cron' );
		delete_option( 'perfmail_state' );
		delete_option( Screen::SETTINGS_OPTION );
		wp_clear_scheduled_hook( self::HOOK );
		$this->ten = (int) strtotime( '2026-12-20 10:00:00 UTC' );
	}

	public function tear_down() {
		wp_clear_scheduled_hook( self::HOOK );
		delete_option( 'perfmail_state' );
		delete_option( Screen::SETTINGS_OPTION );
		Jobs::use_runner( null );
		Capture::reset();
		$this->drop();
		parent::tear_down();
	}

	private function drop(): void {
		global $wpdb;
		$wpdb->query( 'DROP TABLE IF EXISTS ' . Lifecycle::table() ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.DirectDatabaseQuery
		delete_option( 'perfmail_db_version' );
	}

	private function alert_on( string $address = 'owner@lab.test' ): void {
		update_option(
			Screen::SETTINGS_OPTION,
			array(
				'alert_email'   => true,
				'alert_address' => $address,
			)
		);
	}

	/**
	 * A failed site email, logged while the alert is off, then reported to Alerts at a test time.
	 *
	 * @param int    $at      When it failed.
	 * @param string $subject Its subject.
	 */
	private function fail_at( int $at, string $subject = 'Order' ): int {
		$settings = get_option( Screen::SETTINGS_OPTION );
		delete_option( Screen::SETTINGS_OPTION );
		wp_mail( 'connect@lab.test', $subject, 'x' );
		$id = (int) Capture::last_logged_id();
		if ( false !== $settings ) {
			update_option( Screen::SETTINGS_OPTION, $settings );
		}
		Alerts::failed( $id, 'site', $at );
		return $id;
	}

	/**
	 * Run the job as the runner does: its scheduled event is taken off first.
	 *
	 * @param int $at The time.
	 */
	private function run_job( int $at ): void {
		wp_clear_scheduled_hook( self::HOOK );
		AlertJob::run( microtime( true ) + 20, $at );
	}

	/**
	 * The alert emails the lab recorded.
	 *
	 * @param string $to The alert address.
	 * @return array<int, array<string, mixed>>
	 */
	private function alerts( string $to = 'owner@lab.test' ): array {
		return array_values(
			array_filter(
				perfmail_lab_sent(),
				static fn( $sent ) => strtolower( (string) ( $sent['to'][0][0] ?? '' ) ) === $to
			)
		);
	}

	public function test_with_default_settings_failures_send_and_schedule_nothing(): void {
		for ( $i = 0; $i < 3; $i++ ) {
			wp_mail( 'connect@lab.test', 'Order', 'x' );
		}
		$this->assertFalse( wp_next_scheduled( self::HOOK ) );
		$this->assertArrayNotHasKey( 'alert_due', Alerts::state() );
		$this->run_job( $this->ten );
		$this->assertSame( array(), $this->alerts() );
	}

	public function test_a_failure_while_on_schedules_the_job(): void {
		$this->alert_on();
		$before = time();
		wp_mail( 'connect@lab.test', 'Order', 'x' );
		$due = (int) wp_next_scheduled( self::HOOK );
		$this->assertGreaterThanOrEqual( $before + 300, $due );
		$this->assertSame( $due, Alerts::state()['alert_due'] );
	}

	public function test_two_alerts_in_the_ten_to_eleven_example(): void {
		$this->alert_on();
		$this->fail_at( $this->ten, 'Order-A' );
		$this->fail_at( $this->ten + 120, 'Order-B' );
		$this->assertSame( $this->ten + 300, wp_next_scheduled( self::HOOK ) );

		$this->run_job( $this->ten + 300 );
		$alerts = $this->alerts();
		$this->assertCount( 1, $alerts );
		$args = $alerts[0]['args'];
		$this->assertStringEndsWith( '2 emails failed to send', $args['subject'] );
		$this->assertStringContainsString( 'Order-A', $args['message'] );
		$this->assertStringContainsString( 'Order-B', $args['message'] );
		$this->assertStringContainsString( 'At most one of these an hour.', $args['message'] );
		$this->assertStringContainsString( 'status=failed', $args['message'] );
		$this->assertStringNotContainsString( 'connect@lab.test', $args['message'] );
		$this->assertStringNotContainsString( 'owner@lab.test', $args['message'] );
		$this->assertArrayNotHasKey( 'alert_due', Alerts::state() );
		$this->assertSame( $this->ten + 300, Alerts::state()['alert_last_sent'] );

		$this->fail_at( $this->ten + 1200, 'Order-C' );
		$this->fail_at( $this->ten + 2400, 'Order-D' );
		$this->assertSame( $this->ten + 3900, wp_next_scheduled( self::HOOK ) );

		$this->run_job( $this->ten + 3900 );
		$alerts = $this->alerts();
		$this->assertCount( 2, $alerts );
		$second = $alerts[1]['args']['message'];
		$this->assertStringEndsWith( '2 emails failed to send', $alerts[1]['args']['subject'] );
		$this->assertStringContainsString( 'Order-C', $second );
		$this->assertStringContainsString( 'Order-D', $second );
		$this->assertStringNotContainsString( 'Order-A', $second );
	}

	public function test_fourteen_failures_list_the_ten_newest_and_and_four_more(): void {
		$this->alert_on();
		for ( $i = 1; $i <= 14; $i++ ) {
			$this->fail_at( $this->ten + $i, sprintf( 'Order-%02d', $i ) );
		}
		$this->run_job( $this->ten + 300 );
		$alerts = $this->alerts();
		$this->assertCount( 1, $alerts );
		$body = $alerts[0]['args']['message'];
		$this->assertStringEndsWith( '14 emails failed to send', $alerts[0]['args']['subject'] );
		$this->assertStringContainsString( 'Order-14', $body );
		$this->assertStringContainsString( 'Order-05', $body );
		$this->assertStringNotContainsString( 'Order-04', $body );
		$this->assertStringContainsString( 'and 4 more', $body );
	}

	public function test_a_long_subject_is_cut_to_eighty_characters(): void {
		$this->alert_on();
		$this->fail_at( $this->ten, str_repeat( 'a', 80 ) . 'TAIL' );
		$this->run_job( $this->ten + 300 );
		$body = $this->alerts()[0]['args']['message'];
		$this->assertStringContainsString( str_repeat( 'a', 80 ), $body );
		$this->assertStringNotContainsString( 'TAIL', $body );
		$this->assertStringEndsWith( '1 email failed to send', $this->alerts()[0]['args']['subject'] );
	}

	public function test_a_failed_alert_sets_its_error_and_schedules_nothing(): void {
		$this->alert_on( 'connect@lab.test' );
		$this->fail_at( $this->ten );
		$this->run_job( $this->ten + 300 );

		$row = LogQuery::find( (int) Capture::last_logged_id() );
		$this->assertSame( 'alert', $row['origin'] );
		$this->assertSame( 'failed', $row['status'] );
		$this->assertNotEmpty( Alerts::state()['alert_error'] );
		$this->assertFalse( wp_next_scheduled( self::HOOK ) );
		$this->assertArrayNotHasKey( 'alert_due', Alerts::state() );
	}

	public function test_a_sent_alert_clears_the_error(): void {
		$this->alert_on();
		update_option( 'perfmail_state', array( 'alert_error' => 'old' ), false );
		$this->fail_at( $this->ten );
		$this->run_job( $this->ten + 300 );
		$this->assertArrayNotHasKey( 'alert_error', Alerts::state() );
	}

	public function test_a_failed_test_email_schedules_nothing(): void {
		$this->alert_on();
		Capture::next_origin( 'test' );
		wp_mail( 'connect@lab.test', 'Test', 'x' );
		$this->assertFalse( wp_next_scheduled( self::HOOK ) );
		$this->assertArrayNotHasKey( 'alert_due', Alerts::state() );
	}

	public function test_switching_on_leaves_out_earlier_failures(): void {
		wp_mail( 'connect@lab.test', 'Earlier', 'x' );
		$this->alert_on();
		Alerts::switched_on();
		$this->run_job( $this->ten );
		$this->assertSame( array(), $this->alerts() );

		$this->fail_at( $this->ten, 'Later' );
		$this->run_job( $this->ten + 300 );
		$alerts = $this->alerts();
		$this->assertCount( 1, $alerts );
		$this->assertStringContainsString( 'Later', $alerts[0]['args']['message'] );
		$this->assertStringNotContainsString( 'Earlier', $alerts[0]['args']['message'] );
	}

	public function test_a_due_time_eleven_minutes_past_counts_as_empty(): void {
		$this->alert_on();
		update_option( 'perfmail_state', array( 'alert_due' => $this->ten - 660 ), false );
		$this->fail_at( $this->ten );
		$this->assertSame( $this->ten + 300, wp_next_scheduled( self::HOOK ) );
		$this->assertSame( $this->ten + 300, Alerts::state()['alert_due'] );
	}

	public function test_a_due_time_nine_minutes_past_is_kept(): void {
		$this->alert_on();
		update_option( 'perfmail_state', array( 'alert_due' => $this->ten - 540 ), false );
		$this->fail_at( $this->ten );
		$this->assertFalse( wp_next_scheduled( self::HOOK ) );
		$this->assertSame( $this->ten - 540, Alerts::state()['alert_due'] );
	}

	public function test_deactivate_clears_the_due_time_and_the_run(): void {
		$this->alert_on();
		$this->fail_at( $this->ten );
		$this->assertNotFalse( wp_next_scheduled( self::HOOK ) );
		Lifecycle::deactivate( false );
		$this->assertFalse( wp_next_scheduled( self::HOOK ) );
		$this->assertArrayNotHasKey( 'alert_due', Alerts::state() );
	}

	public function test_a_failure_costs_two_queries_with_the_alert_off(): void {
		$this->assertCount( 2, $this->queries_for_one_failure() );
	}

	public function test_a_failure_costs_at_most_four_queries_with_the_alert_on(): void {
		$this->alert_on();
		update_option( 'perfmail_state', array( 'last_error_time' => 1 ), false );
		wp_cache_delete( 'perfmail_state', 'options' );
		$queries = $this->queries_for_one_failure();
		$this->assertLessThanOrEqual( 4, count( $queries ) );
		$this->assertNotFalse( wp_next_scheduled( self::HOOK ) );
	}

	/**
	 * Our statements while one email fails; the job runner's own scheduling (the cron option) is not ours.
	 *
	 * @return string[]
	 */
	private function queries_for_one_failure(): array {
		$ours   = array();
		$listen = static function ( $sql ) use ( &$ours ) {
			if ( false !== strpos( (string) $sql, 'perfmail_' ) && false === strpos( (string) $sql, "'cron'" ) ) {
				$ours[] = $sql;
			}
			return $sql;
		};
		add_filter( 'query', $listen );
		wp_mail( 'connect@lab.test', 'Order', 'x' );
		remove_filter( 'query', $listen );
		return $ours;
	}
}
