<?php
/**
 * Multisite: an older site, a new site, a switched-site email, network deactivate and reactivate (SPEC §11, §14).
 *
 * @package Performant\EmailLog
 */

namespace Performant\EmailLog\Tests;

use Performant\EmailLog\Admin\Screen;
use Performant\EmailLog\Alerts;
use Performant\EmailLog\Cli;
use Performant\EmailLog\Core\Jobs;
use Performant\EmailLog\Lifecycle;

/**
 * Covers the multisite lines of SPEC §11 in src/Lifecycle.php and src/Capture.php.
 */
class MultisiteTest extends LabTestCase {

	/**
	 * Sites made by a test, removed afterwards.
	 *
	 * @var int[]
	 */
	private array $sites = array();

	public function set_up() {
		parent::set_up();
		if ( ! is_multisite() ) {
			$this->markTestSkipped( 'Multisite only.' );
		}
		// CREATE/DROP TABLE commit implicitly: run without temporary-table rewriting.
		remove_filter( 'query', array( $this, '_create_temporary_tables' ) );
		remove_filter( 'query', array( $this, '_drop_temporary_tables' ) );
		Jobs::use_runner( 'wp-cron' );
	}

	public function tear_down() {
		if ( is_multisite() ) {
			$this->set_network_active( false );
			foreach ( $this->sites as $id ) {
				wp_delete_site( $id );
			}
			Lifecycle::uninstall();
			Jobs::use_runner( null );
		}
		parent::tear_down();
	}

	private function set_network_active( bool $on ): void {
		$active  = (array) get_site_option( 'active_sitewide_plugins', array() );
		$name    = plugin_basename( PERFMAIL_FILE );
		$active  = array_diff_key( $active, array( $name => 1 ) );
		$active += $on ? array( $name => time() ) : array();
		update_site_option( 'active_sitewide_plugins', $active );
	}

	private function make_site(): int {
		$id            = (int) self::factory()->blog->create();
		$this->sites[] = $id;
		return $id;
	}

	private function has_table( int $id ): bool {
		global $wpdb;
		$table = $wpdb->get_blog_prefix( $id ) . 'perfmail_log';
		return $table === $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	}

	private function rows( int $id ): int {
		global $wpdb;
		return (int) $wpdb->get_var( 'SELECT COUNT(*) FROM ' . $wpdb->get_blog_prefix( $id ) . 'perfmail_log' ); // phpcs:ignore WordPress.DB
	}

	private function count_events( string $hook ): int {
		$count = 0;
		foreach ( (array) _get_cron_array() as $events ) {
			$count += isset( $events[ $hook ] ) ? count( $events[ $hook ] ) : 0;
		}
		return $count;
	}

	/**
	 * Assert a site is set up as activation sets it up.
	 *
	 * @param int $id The site.
	 */
	private function assert_set_up( int $id ): void {
		switch_to_blog( $id );
		$this->assertTrue( $this->has_table( $id ), "table $id" );
		$this->assertSame( '1', get_option( 'perfmail_db_version' ), "version $id" );
		$this->assertSame( 1, $this->count_events( 'perfmail_job_cleanup_daily' ), "daily $id" );
		$this->assertSame( 1, $this->count_events( 'perfmail_job_cleanup' ), "first run $id" );
		restore_current_blog();
	}

	/**
	 * A site made before network activation: no table, no version.
	 */
	private function older_site(): int {
		$id = $this->make_site();
		$this->assertFalse( $this->has_table( $id ) );
		$this->set_network_active( true );
		switch_to_blog( $id );
		$this->assertFalse( get_option( 'perfmail_db_version', false ) );
		restore_current_blog();
		return $id;
	}

	public function test_older_site_is_set_up_by_an_email() {
		$id = $this->older_site();
		switch_to_blog( $id );
		wp_mail( 'a@example.com', 'Hi', 'x' );
		restore_current_blog();
		$this->assert_set_up( $id );
		$this->assertSame( 1, $this->rows( $id ) );
	}

	public function test_older_site_is_set_up_by_the_screen() {
		$id = $this->older_site();
		switch_to_blog( $id );
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		grant_super_admin( get_current_user_id() );
		set_current_screen( 'tools_page_performant-email-log' );
		ob_start();
		Screen::render();
		ob_end_clean();
		restore_current_blog();
		$this->assert_set_up( $id );
	}

	public function test_older_site_is_set_up_by_a_cli_command() {
		$id = $this->older_site();

		Cli::$io = array(
			'out'  => static function () {},
			'fail' => static function ( string $message, int $code ) {
				throw new \RuntimeException( $message, $code ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped
			},
		);
		switch_to_blog( $id );
		( new Cli() )->status( array(), array() );
		restore_current_blog();
		Cli::$io = array(
			'out'  => null,
			'fail' => null,
		);
		$this->assert_set_up( $id );
	}

	public function test_switched_site_email_lands_in_that_sites_table_only() {
		$a = get_current_blog_id();
		$b = $this->make_site();
		$this->set_network_active( true );
		Lifecycle::activate( true );
		switch_to_blog( $b );
		update_option( 'perfmail_settings', array( 'store_bodies' => 1 ) );
		restore_current_blog();
		update_option( 'perfmail_settings', array( 'store_bodies' => 0 ) );

		switch_to_blog( $b );
		wp_mail( 'b@example.com', 'For B', 'secret' );
		restore_current_blog();

		$this->assertSame( 0, $this->rows( $a ) );
		$this->assertSame( 1, $this->rows( $b ) );
		global $wpdb;
		$row = $wpdb->get_row( 'SELECT body_state, body FROM ' . $wpdb->get_blog_prefix( $b ) . 'perfmail_log', ARRAY_A ); // phpcs:ignore WordPress.DB
		$this->assertNotSame( 'off', $row['body_state'] );
		$this->assertStringContainsString( 'secret', (string) $row['body'] );
	}

	public function test_new_site_is_set_up_only_while_network_active() {
		$this->set_network_active( true );
		$on = $this->make_site();
		$this->assert_set_up( $on );

		$this->set_network_active( false );
		$off = $this->make_site();
		$this->assertFalse( $this->has_table( $off ) );
		switch_to_blog( $off );
		$this->assertFalse( get_option( 'perfmail_db_version', false ) );
		$this->assertSame( 0, $this->count_events( 'perfmail_job_cleanup_daily' ) );
		restore_current_blog();

		$table = $GLOBALS['wpdb']->get_blog_prefix( $on ) . 'perfmail_log';
		wp_delete_site( $on );
		$this->assertNull( $GLOBALS['wpdb']->get_var( $GLOBALS['wpdb']->prepare( 'SHOW TABLES LIKE %s', $GLOBALS['wpdb']->esc_like( $table ) ) ) ); // phpcs:ignore WordPress.DB
	}

	public function test_on_new_site_loads_the_plugin_functions_it_needs() {
		$this->set_network_active( false );
		$site = get_site( $this->make_site() );
		// The guard is a plain function_exists check: calling again after the load is harmless.
		Lifecycle::on_new_site( $site );
		$this->assertTrue( function_exists( 'is_plugin_active_for_network' ) );
		$this->assertFalse( $this->has_table( (int) $site->blog_id ) );
	}

	public function test_network_deactivate_and_reactivate_cover_every_site() {
		$this->set_network_active( true );
		$this->sites = array_merge( $this->sites, self::factory()->blog->create_many( 100 ) );
		$ids         = get_sites(
			array(
				'fields'  => 'ids',
				'number'  => 500,
				'orderby' => 'id',
			)
		);
		$this->assertGreaterThan( 100, count( $ids ) );

		Lifecycle::activate( true );
		foreach ( $ids as $id ) {
			switch_to_blog( (int) $id );
			update_option( 'perfmail_state', array( 'alert_due' => time() + 60 ) );
			restore_current_blog();
		}

		Lifecycle::deactivate( true );
		foreach ( $ids as $id ) {
			switch_to_blog( (int) $id );
			$this->assertSame( 0, $this->count_events( 'perfmail_job_cleanup_daily' ), "off $id" );
			$this->assertSame( 0, $this->count_events( 'perfmail_job_alert' ) + $this->count_events( 'perfmail_job_alert_daily' ), "alert $id" );
			$this->assertArrayNotHasKey( 'alert_due', Alerts::state(), "due $id" );
			restore_current_blog();
		}

		Lifecycle::activate( true );
		foreach ( $ids as $id ) {
			switch_to_blog( (int) $id );
			$this->assertSame( 1, $this->count_events( 'perfmail_job_cleanup_daily' ), "on $id" );
			restore_current_blog();
		}
	}
}
