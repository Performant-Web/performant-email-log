<?php
/**
 * Must never 4 (SPEC §6, §12): no HTTP request and no email SPEC does not name, across every flow and job.
 *
 * @package Performant\EmailLog
 */

namespace Performant\EmailLog\Tests;

use Performant\EmailLog\Admin\EmailView;
use Performant\EmailLog\Admin\Screen;
use Performant\EmailLog\Capture;
use Performant\EmailLog\Cli;
use Performant\EmailLog\Core\Jobs;
use Performant\EmailLog\Jobs\AlertJob;
use Performant\EmailLog\Jobs\CleanupJob;
use Performant\EmailLog\Jobs\PurgeJob;
use Performant\EmailLog\Lifecycle;
use Performant\EmailLog\Log;
use Performant\EmailLog\Privacy;
use Performant\EmailLog\Status;
use Performant\EmailLog\TestEmail;
use WP_Error;
use WP_REST_Request;

/**
 * Runs every flow and job under an HTTP trap and reads the emails they made.
 */
class NoOutboundTest extends LabTestCase {

	/**
	 * URLs the trap saw.
	 *
	 * @var string[]
	 */
	private array $requests = array();

	/**
	 * Output lines of the CLI stub.
	 *
	 * @var string[]
	 */
	private array $lines = array();

	/**
	 * The trap.
	 *
	 * @var callable
	 */
	private $trap;

	public function set_up() {
		parent::set_up();
		// CREATE/DROP TABLE commit implicitly: run without temporary-table rewriting.
		remove_filter( 'query', array( $this, '_create_temporary_tables' ) );
		remove_filter( 'query', array( $this, '_drop_temporary_tables' ) );
		$this->drop();
		$this->requests = array();
		$this->trap     = function ( $pre, $args, $url ) {
			unset( $pre, $args );
			$this->requests[] = (string) $url;
			return new WP_Error( 'perfmail_trap', 'No HTTP request is allowed.' );
		};
		add_filter( 'pre_http_request', $this->trap, PHP_INT_MAX, 3 );
		Jobs::use_runner( 'wp-cron' );
		Cli::$io = array(
			'out'  => function ( string $text ) {
				$this->lines[] = $text;
			},
			'fail' => function ( string $message, int $code ) {
				throw new \RuntimeException( $message, $code ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped
			},
		);
	}

	public function tear_down() {
		remove_filter( 'pre_http_request', $this->trap, PHP_INT_MAX );
		Cli::$io = array(
			'out'  => null,
			'fail' => null,
		);
		delete_option( Screen::SETTINGS_OPTION );
		Jobs::unschedule_all();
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

	private function post( string $route ): int {
		$request = new WP_REST_Request( 'POST', '/performant-email-log/v1' . $route );
		$request->set_header( 'content-type', 'application/json' );
		$request->set_body( '{}' );
		return rest_get_server()->dispatch( $request )->get_status();
	}

	/**
	 * Origins of the logged emails, oldest first, leaving out the site's own.
	 *
	 * @return string[]
	 */
	private function origins(): array {
		global $wpdb;
		return $wpdb->get_col( 'SELECT origin FROM ' . Lifecycle::table() . " WHERE origin <> 'site' ORDER BY id" ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.DirectDatabaseQuery
	}

	public function test_no_flow_or_job_makes_a_request_or_an_unnamed_email(): void {
		Lifecycle::activate( false );
		Capture::reset();
		Jobs::unschedule_all();
		do_action( 'rest_api_init' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WordPress's own hook.
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		CleanupJob::register();
		PurgeJob::register();
		AlertJob::register();

		// F5: the test email.
		TestEmail::send( 'owner@lab.test' );

		// F6: Send again of a stored row.
		$id = (int) Log::insert(
			array(
				'origin'       => 'site',
				'recipients'   => (string) wp_json_encode(
					array(
						'to'  => array( 'cy@lab.test' ),
						'cc'  => array(),
						'bcc' => array(),
					)
				),
				'addresses'    => ' cy@lab.test ',
				'subject'      => 'Your order',
				'content_type' => 'text/plain',
				'source'       => 'core',
				'attachments'  => (string) wp_json_encode( array() ),
				'body_state'   => 'stored',
				'body'         => 'Thanks.',
				'headers'      => '',
			)
		);
		Log::set_result(
			$id,
			array(
				'status' => 'sent',
				'mailer' => 'smtp',
			)
		);
		$this->assertSame( 200, $this->post( '/emails/' . $id . '/resend' ) );

		// F7: a failure with the alert on, then the job at the test clock.
		update_option(
			Screen::SETTINGS_OPTION,
			array(
				'alert_email'   => true,
				'alert_address' => 'owner@lab.test',
			)
		);
		wp_mail( 'connect@lab.test', 'Order', 'x' );
		$failed = (int) Capture::last_logged_id();
		wp_clear_scheduled_hook( 'perfmail_job_alert' );
		AlertJob::run( microtime( true ) + 20, time() + HOUR_IN_SECONDS );
		delete_option( Screen::SETTINGS_OPTION );

		// F9: the privacy tools, on a row they can find.
		Log::insert(
			array(
				'recipients' => '{"to":["ann@lab.test"],"cc":[],"bcc":[]}',
				'addresses'  => ' ann@lab.test ',
				'subject'    => 'Hello',
				'source'     => 'core',
				'origin'     => 'site',
			)
		);
		Privacy::export( 'ann@lab.test', 1 );
		Privacy::erase( 'ann@lab.test', 1 );

		// Diagnostics.
		Status::diagnostics();
		apply_filters( 'debug_information', array() ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WordPress's own hook.

		// F10: every subcommand.
		$cli = new Cli();
		$cli->list( array(), array() );
		$cli->test( array( 'owner@lab.test' ), array() );
		$cli->status( array(), array() );

		// The screens and one email view.
		$view = (int) Log::insert(
			array(
				'recipients' => '{"to":["ann@lab.test"],"cc":[],"bcc":[]}',
				'addresses'  => ' ann@lab.test ',
				'subject'    => 'Seen',
				'source'     => 'core',
				'origin'     => 'site',
			)
		);
		foreach ( array( 'log', 'settings' ) as $tab ) {
			$_GET['tab'] = $tab;
			ob_start();
			Screen::render();
			ob_end_clean();
		}
		$_GET['tab']   = 'log';
		$_GET['email'] = (string) $view;
		ob_start();
		Screen::render();
		EmailView::render( (string) $view );
		ob_end_clean();
		unset( $_GET['tab'], $_GET['email'] );

		$origins = $this->origins();

		// F8: clean-up and both purges.
		CleanupJob::run( microtime( true ) + 20 );
		PurgeJob::run( 'bodies', microtime( true ) + 20 );
		PurgeJob::run( 'all', microtime( true ) + 20 );
		$cli->prune( array(), array() );
		$cli->prune( array(), array( 'all' => true ) );

		$this->assertGreaterThan( 0, $failed );
		$this->assertSame( array(), $this->requests, 'HTTP requests made (SPEC §6.4)' );
		$this->assertSame( array( 'test', 'resend', 'alert', 'test' ), $origins, 'Emails of ours, in order (SPEC §6.1)' );
	}
}
