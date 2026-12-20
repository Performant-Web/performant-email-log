<?php
/**
 * POST /settings (SPEC §9) for retention_days (SPEC §8 F8, F10).
 *
 * @package Performant\EmailLog
 */

namespace Performant\EmailLog\Tests;

use Performant\EmailLog\Admin\Screen;
use Performant\EmailLog\Core\Jobs;
use WP_REST_Request;
use WP_REST_Response;
use WP_UnitTestCase;

/**
 * Covers Rest::save_settings() and Screen::settings().
 */
class SettingsRestTest extends WP_UnitTestCase {

	public function set_up() {
		parent::set_up();
		Jobs::use_runner( 'wp-cron' );
		Jobs::unschedule_all();
		delete_option( 'perfmail_settings' );
		do_action( 'rest_api_init' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WordPress's own hook.
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
	}

	public function tear_down() {
		Jobs::unschedule_all();
		Jobs::use_runner( null );
		parent::tear_down();
	}

	private function save( array $body ): WP_REST_Response {
		$request = new WP_REST_Request( 'POST', '/performant-email-log/v1/settings' );
		$request->set_header( 'content-type', 'application/json' );
		$request->set_body( (string) wp_json_encode( $body ) );
		return rest_get_server()->dispatch( $request );
	}

	public function test_defaults(): void {
		$this->assertSame(
			array(
				'store_bodies'   => false,
				'retention_days' => 30,
				'alert_email'    => false,
				'alert_address'  => '',
				'offer_done'     => false,
			),
			Screen::settings()
		);
	}

	public function test_admin_saves_retention_days(): void {
		$response = $this->save(
			array(
				'retention_days' => 90,
				'unknown'        => 1,
			)
		);
		$this->assertSame( 200, $response->get_status() );
		$this->assertSame( 90, $response->get_data()['retention_days'] );
		$this->assertSame( 90, get_option( 'perfmail_settings' )['retention_days'] );
		$this->assertArrayNotHasKey( 'unknown', get_option( 'perfmail_settings' ) );
	}

	public function test_a_value_not_offered_is_refused(): void {
		$response = $this->save( array( 'retention_days' => 45 ) );
		$this->assertSame( 400, $response->get_status() );
		$this->assertSame( 'perfmail_bad_value', $response->get_data()['code'] );
		$this->assertSame( 'retention_days', $response->get_data()['data']['field'] );
		$this->assertSame( 30, Screen::settings()['retention_days'] );
	}

	public function test_lowering_starts_the_cleanup_and_raising_does_not(): void {
		$this->save( array( 'retention_days' => 90 ) );
		$this->assertFalse( wp_next_scheduled( 'perfmail_job_cleanup' ) );

		$this->save( array( 'retention_days' => 7 ) );
		$this->assertIsInt( wp_next_scheduled( 'perfmail_job_cleanup' ) );
		$this->assertCount( 1, $this->runs() );
	}

	/**
	 * Pending one-off cleanup runs.
	 *
	 * @return int[]
	 */
	private function runs(): array {
		$found = array();
		foreach ( (array) _get_cron_array() as $time => $events ) {
			foreach ( (array) ( $events['perfmail_job_cleanup'] ?? array() ) as $unused ) {
				$found[] = (int) $time;
			}
		}
		return $found;
	}

	/**
	 * A subscriber and a logged-out request change nothing.
	 *
	 * @dataProvider refused_users
	 *
	 * @param bool $subscriber Whether a subscriber, otherwise logged out.
	 * @param int  $status     Expected status.
	 */
	public function test_others_are_refused( bool $subscriber, int $status ): void {
		wp_set_current_user( $subscriber ? self::factory()->user->create( array( 'role' => 'subscriber' ) ) : 0 );
		$this->assertSame( $status, $this->save( array( 'retention_days' => 7 ) )->get_status() );
		$this->assertFalse( get_option( 'perfmail_settings' ) );
	}

	public static function refused_users(): array {
		return array(
			'logged out' => array( false, 401 ),
			'subscriber' => array( true, 403 ),
		);
	}
}
