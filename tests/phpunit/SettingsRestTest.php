<?php
/**
 * POST /settings (SPEC §9) for retention_days (SPEC §8 F8, F10) and the email alert (SPEC §8 F7).
 *
 * @package Performant\EmailLog
 */

namespace Performant\EmailLog\Tests;

use Performant\EmailLog\Admin\Screen;
use Performant\EmailLog\Core\Events;
use Performant\EmailLog\Core\Jobs;
use Performant\EmailLog\Lifecycle;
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

	public function test_admin_saves_store_bodies(): void {
		$response = $this->save( array( 'store_bodies' => true ) );
		$this->assertSame( 200, $response->get_status() );
		$this->assertTrue( $response->get_data()['store_bodies'] );
		$this->assertTrue( Screen::settings()['store_bodies'] );

		$this->assertSame( 200, $this->save( array( 'store_bodies' => false ) )->get_status() );
		$this->assertFalse( Screen::settings()['store_bodies'] );
	}

	public function test_store_bodies_must_be_a_boolean(): void {
		$response = $this->save( array( 'store_bodies' => 'yes' ) );
		$this->assertSame( 400, $response->get_status() );
		$this->assertSame( 'perfmail_bad_value', $response->get_data()['code'] );
		$this->assertSame( 'store_bodies', $response->get_data()['data']['field'] );
		$this->assertFalse( Screen::settings()['store_bodies'] );
	}

	public function test_settings_tab_shows_the_switch_and_its_warning(): void {
		$_GET['tab'] = 'settings';
		ob_start();
		Screen::render();
		$html = (string) ob_get_clean();
		unset( $_GET['tab'] );
		$this->assertSame( 1, preg_match( '/<input type="checkbox" id="perfmail-store-bodies" name="store_bodies"[^>]*>/', $html, $input ) );
		$this->assertStringNotContainsString( 'checked', $input[0] );
		$this->assertStringContainsString( 'Keep message content', $html );
		$this->assertStringContainsString( 'Stored messages can include order details and personal information. Anyone who can read this site&#039;s database or its backups can read them. Password emails are never stored.', $html );
	}

	public function test_a_value_not_offered_is_refused(): void {
		$response = $this->save( array( 'retention_days' => 45 ) );
		$this->assertSame( 400, $response->get_status() );
		$this->assertSame( 'perfmail_bad_value', $response->get_data()['code'] );
		$this->assertSame( 'retention_days', $response->get_data()['data']['field'] );
		$this->assertSame( 30, Screen::settings()['retention_days'] );
	}

	public function test_retention_days_as_text_or_a_list_is_refused(): void {
		foreach ( array( 'thirty', '<script>', array( 30 ), '30 ' ) as $days ) {
			$response = $this->save( array( 'retention_days' => $days ) );
			$this->assertSame( 400, $response->get_status() );
			$this->assertSame( 'perfmail_bad_value', $response->get_data()['code'] );
			$this->assertSame( 'retention_days', $response->get_data()['data']['field'] );
		}
		$this->assertFalse( get_option( 'perfmail_settings' ) );
	}

	public function test_a_hostile_alert_address_is_refused_and_nothing_is_saved(): void {
		foreach ( array( '<script>@x', str_repeat( 'a', 250 ) . '@lab.test', array( 'a@lab.test' ) ) as $address ) {
			$response = $this->save( array( 'alert_address' => $address ) );
			$this->assertSame( 400, $response->get_status() );
			$this->assertSame( 'perfmail_bad_address', $response->get_data()['code'] );
		}
		$this->assertFalse( get_option( 'perfmail_settings' ) );
	}

	public function test_lowering_starts_the_cleanup_and_raising_does_not(): void {
		$this->save( array( 'retention_days' => 90 ) );
		$this->assertFalse( wp_next_scheduled( 'perfmail_job_cleanup' ) );

		$this->save( array( 'retention_days' => 7 ) );
		$this->assertIsInt( wp_next_scheduled( 'perfmail_job_cleanup' ) );
		$this->assertCount( 1, $this->runs() );
	}

	public function test_switching_the_alert_on_saves_the_address_and_skips_earlier_failures(): void {
		Lifecycle::activate( false );
		global $wpdb;
		foreach ( array( 1, 2 ) as $unused ) {
			$wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
				Lifecycle::table(),
				array(
					'created'    => gmdate( 'Y-m-d H:i:s' ),
					'status'     => 'failed',
					'origin'     => 'site',
					'recipients' => '{}',
					'addresses'  => 'a@lab.test',
					'subject'    => 'Hi',
				)
			);
		}
		$highest  = (int) $wpdb->insert_id;
		$response = $this->save(
			array(
				'alert_email'   => true,
				'alert_address' => ' owner@lab.test ',
			)
		);
		$this->assertSame( 200, $response->get_status() );
		$this->assertTrue( Screen::settings()['alert_email'] );
		$this->assertSame( 'owner@lab.test', Screen::settings()['alert_address'] );
		$this->assertSame( $highest, get_option( 'perfmail_state' )['alert_last_id'] );
	}

	public function test_the_alert_needs_a_valid_address(): void {
		$response = $this->save(
			array(
				'alert_email'   => true,
				'alert_address' => 'not-an-address',
			)
		);
		$this->assertSame( 400, $response->get_status() );
		$this->assertSame( 'perfmail_bad_address', $response->get_data()['code'] );
		$this->assertSame( 'alert_address', $response->get_data()['data']['field'] );
		$this->assertFalse( Screen::settings()['alert_email'] );

		$this->assertSame( 400, $this->save( array( 'alert_email' => true ) )->get_status() );
		$this->assertSame( 200, $this->save( array( 'alert_email' => false ) )->get_status() );
	}

	public function test_alert_email_must_be_a_boolean(): void {
		$response = $this->save( array( 'alert_email' => 'yes' ) );
		$this->assertSame( 400, $response->get_status() );
		$this->assertSame( 'perfmail_bad_value', $response->get_data()['code'] );
		$this->assertSame( 'alert_email', $response->get_data()['data']['field'] );
	}

	public function test_switching_the_alert_off_clears_its_state_and_job(): void {
		$this->save(
			array(
				'alert_email'   => true,
				'alert_address' => 'owner@lab.test',
			)
		);
		update_option(
			'perfmail_state',
			array(
				'alert_due'     => time() + 300,
				'alert_error'   => 'Could not connect',
				'alert_last_id' => 4,
			),
			false
		);
		Jobs::start_at( 'alert', time() + 300 );
		$this->assertIsInt( wp_next_scheduled( 'perfmail_job_alert' ) );

		$this->assertSame( 200, $this->save( array( 'alert_email' => false ) )->get_status() );
		$state = get_option( 'perfmail_state' );
		$this->assertArrayNotHasKey( 'alert_due', $state );
		$this->assertArrayNotHasKey( 'alert_error', $state );
		$this->assertFalse( wp_next_scheduled( 'perfmail_job_alert' ) );
	}

	public function test_offer_done_stays_done(): void {
		$this->assertSame( 200, $this->save( array( 'offer_done' => true ) )->get_status() );
		$this->assertTrue( Screen::settings()['offer_done'] );
		$this->save( array( 'offer_done' => false ) );
		$this->assertTrue( Screen::settings()['offer_done'] );
		$this->assertFalse( Screen::settings()['alert_email'] );
		$this->assertFalse( Screen::settings()['store_bodies'] );
	}

	public function test_the_settings_stay_small_with_the_longest_address(): void {
		$address  = str_repeat( 'a', 64 ) . '@' . str_repeat( 'b', 63 ) . '.' . str_repeat( 'c', 63 ) . '.' . str_repeat( 'd', 56 ) . '.test';
		$response = $this->save(
			array(
				'store_bodies'   => true,
				'retention_days' => 365,
				'alert_email'    => true,
				'alert_address'  => $address,
				'offer_done'     => true,
			)
		);
		$this->assertSame( 254, strlen( $address ) );
		$this->assertSame( 200, $response->get_status() );
		$size = strlen( maybe_serialize( get_option( 'perfmail_settings' ) ) ) + strlen( maybe_serialize( get_option( 'perfmail_db_version', '1' ) ) );
		$this->assertLessThan( 600, $size );
	}

	public function test_settings_tab_shows_the_alert_switch_and_address(): void {
		$_GET['tab'] = 'settings';
		ob_start();
		Screen::render();
		$html = (string) ob_get_clean();
		unset( $_GET['tab'] );
		$this->assertSame( 1, preg_match( '/<input type="checkbox" id="perfmail-alert-email" name="alert_email"[^>]*>/', $html, $input ) );
		$this->assertStringNotContainsString( 'checked', $input[0] );
		$this->assertSame( 1, preg_match( '/<input type="email" id="perfmail-alert-address" name="alert_address"[^>]*>/', $html, $address ) );
		$this->assertStringContainsString( 'value="' . esc_attr( wp_get_current_user()->user_email ) . '"', $address[0] );
		$this->assertStringContainsString( 'If the site can&#039;t send any email, this alert can&#039;t arrive either.', $html );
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

	public function test_keep_data_true_sets_its_own_option_with_autoload_off(): void {
		global $wpdb;
		delete_option( 'perfmail_keep_data' );

		$response = $this->save( array( 'keep_data' => true ) );

		$this->assertSame( 200, $response->get_status() );
		$this->assertTrue( $response->get_data()['keep_data'] );
		$this->assertSame( 1, (int) get_option( 'perfmail_keep_data' ) );
		$autoload = $wpdb->get_var( $wpdb->prepare( "SELECT autoload FROM {$wpdb->options} WHERE option_name = %s", 'perfmail_keep_data' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$this->assertContains( $autoload, array( 'off', 'no' ) );
		$this->assertArrayNotHasKey( 'keep_data', (array) get_option( 'perfmail_settings', array() ) );

		$this->save( array( 'keep_data' => false ) );
		$this->assertSame( 0, (int) get_option( 'perfmail_keep_data' ) );
		delete_option( 'perfmail_keep_data' );
	}

	public function test_keep_data_not_a_boolean_answers_400_naming_it(): void {
		delete_option( 'perfmail_keep_data' );

		$response = $this->save( array( 'keep_data' => 'yes' ) );

		$this->assertSame( 400, $response->get_status() );
		$this->assertSame( 'perfmail_bad_value', $response->get_data()['code'] );
		$this->assertSame( 'keep_data', $response->get_data()['data']['field'] );
		$this->assertFalse( get_option( 'perfmail_keep_data', false ) );
	}

	public function test_uninstall_after_keep_data_keeps_the_table_settings_and_event_log(): void {
		global $wpdb;
		remove_filter( 'query', array( $this, '_create_temporary_tables' ) );
		remove_filter( 'query', array( $this, '_drop_temporary_tables' ) );
		$wpdb->query( 'DROP TABLE IF EXISTS ' . Lifecycle::table() ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.DirectDatabaseQuery
		delete_option( 'perfmail_db_version' );
		Lifecycle::activate( false );
		Events::record( 'cleanup', array( 'expired' => 1 ) );
		update_option( 'perfmail_state', array( 'cleanup_last' => 1 ) );
		$this->save(
			array(
				'retention_days' => 90,
				'keep_data'      => true,
			)
		);

		Lifecycle::uninstall();

		$this->assertSame( Lifecycle::table(), $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', Lifecycle::table() ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$this->assertSame( 90, Screen::settings()['retention_days'] );
		$this->assertNotEmpty( Events::recent() );
		foreach ( array( 'perfmail_state', 'perfmail_db_version', 'perfmail_keep_data', Jobs::STATE_OPTION ) as $name ) {
			$this->assertFalse( get_option( $name, false ), $name );
		}
		$wpdb->query( 'DROP TABLE IF EXISTS ' . Lifecycle::table() ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.DirectDatabaseQuery
		Events::uninstall();
	}
}
