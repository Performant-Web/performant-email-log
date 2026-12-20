<?php
/**
 * Base class for tests that send mail: the lab mailer installed, the lab plugins on demand.
 *
 * @package Performant\EmailLog
 */

namespace Performant\EmailLog\Tests;

use WP_UnitTestCase;

/**
 * Installs the lab mailer after WordPress's own reset, and switches the lab plugins off afterwards.
 */
abstract class LabTestCase extends WP_UnitTestCase {

	/**
	 * Lab plugin classes enabled by this test.
	 *
	 * @var string[]
	 */
	private array $enabled = array();

	public function set_up() {
		parent::set_up();
		perfmail_lab_install();
		perfmail_lab_reset();
	}

	public function tear_down() {
		foreach ( $this->enabled as $lab_class ) {
			$lab_class::disable();
		}
		$this->enabled = array();
		perfmail_lab_reset();
		parent::tear_down();
	}

	/**
	 * Switch a lab plugin on for this test.
	 *
	 * @param string $lab_class Its class, such as Perfmail_Lab_Nested.
	 */
	protected function enable_lab( string $lab_class ): void {
		$lab_class::enable();
		$this->enabled[] = $lab_class;
	}

	/**
	 * Run wp_mail() and say what it returned, with the wp_mail_failed messages.
	 *
	 * @param string|string[] $to      Recipients.
	 * @param string          $subject Subject.
	 * @return array{0:bool,1:string[]} Result and failure messages.
	 */
	protected function send( $to, string $subject = 'Hi' ): array {
		$messages = array();
		$listener = static function ( $error ) use ( &$messages ) {
			$messages[] = $error->get_error_message();
		};
		add_action( 'wp_mail_failed', $listener );
		$result = wp_mail( $to, $subject, 'x' );
		remove_action( 'wp_mail_failed', $listener );
		return array( $result, $messages );
	}
}
