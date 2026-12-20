<?php
/**
 * The mail lab (SPEC §12): a mailer that sends nothing, answers by the first recipient's address, and
 * records every email it is handed. Dev only: tests/ never ships (.distignore).
 *
 * As a mu-plugin (tests/e2e/utils/lab.ts `mailLab`) it installs itself and appends each record to
 * wp-content/perfmail-lab.jsonl. PHPUnit defines PERFMAIL_LAB_UNIT, installs it per test
 * (tests/phpunit/LabTestCase.php) and reads records in memory.
 *
 * @package Performant\EmailLog
 */

require_once ABSPATH . WPINC . '/PHPMailer/PHPMailer.php';
require_once ABSPATH . WPINC . '/PHPMailer/SMTP.php';
require_once ABSPATH . WPINC . '/PHPMailer/Exception.php';

use PHPMailer\PHPMailer\Exception as PerfmailLabException;
use PHPMailer\PHPMailer\PHPMailer as PerfmailLabPHPMailer;

/**
 * A PHPMailer whose postSend() sends nothing.
 */
class Perfmail_Lab_Mailer extends PerfmailLabPHPMailer {

	/** Recipient address => the key, in the bundled PHPMailer's language strings, of its error. */
	const FAILURES = array(
		'connect@lab.test' => 'connect_host',
		'auth@lab.test'    => 'authenticate',
		'mailfn@lab.test'  => 'instantiate',
		'from@lab.test'    => 'from_failed',
		'badrcpt@lab.test' => 'recipients_failed',
	);

	/**
	 * Set the credential markers (Must never 6) and throw exceptions, as wp_mail() does.
	 */
	public function __construct() {
		parent::__construct( true );
		$this->Username = 'LAB-USER-MARKER';
		$this->Password = 'LAB-PASS-MARKER';
	}

	/**
	 * Record the email, then answer by its first recipient.
	 *
	 * @return bool True when the lab accepts the email.
	 * @throws PerfmailLabException For the addresses in FAILURES.
	 */
	public function postSend() {
		perfmail_lab_record( $this );

		$to    = $this->getToAddresses();
		$first = strtolower( (string) ( $to[0][0] ?? '' ) );

		if ( 'die@lab.test' === $first ) {
			exit;
		}
		if ( isset( self::FAILURES[ $first ] ) ) {
			throw new PerfmailLabException( $this->lang( self::FAILURES[ $first ] ) ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Not output.
		}
		return true;
	}
}

/**
 * Put a lab mailer where wp_mail() will find it.
 */
function perfmail_lab_install(): void {
	$GLOBALS['phpmailer'] = new Perfmail_Lab_Mailer(); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- That is the point.
	if ( ! has_filter( 'wp_mail', 'perfmail_lab_remember_args' ) ) {
		add_filter( 'wp_mail', 'perfmail_lab_remember_args', PHP_INT_MAX );
	}
}

/**
 * Keep wp_mail()'s arguments as the wp_mail filter returned them, for the record.
 *
 * @param array<string,mixed> $args The arguments.
 * @return array<string,mixed> The same.
 */
function perfmail_lab_remember_args( $args ) {
	perfmail_lab_state( 'args', is_array( $args ) ? $args : array() );
	return $args;
}

/**
 * The lab's small state: the pending arguments and the records so far.
 *
 * @param string     $key   'args' or 'sent'.
 * @param mixed|null $value New value, or null to read.
 * @return mixed The value.
 */
function perfmail_lab_state( string $key, $value = null ) {
	static $state = array(
		'args' => array(),
		'sent' => array(),
	);
	if ( null !== $value ) {
		$state[ $key ] = $value;
	}
	return $state[ $key ];
}

/**
 * Record an email handed to the lab.
 *
 * @param Perfmail_Lab_Mailer|null $mailer The mailer, or null when wp_mail() was replaced (lab-mailer).
 * @param array<string,mixed>|null $args   The arguments, when not the pending ones.
 */
function perfmail_lab_record( $mailer, ?array $args = null ): void {
	$record = array(
		'args'         => $args ?? perfmail_lab_state( 'args' ),
		'to'           => $mailer ? $mailer->getToAddresses() : array(),
		'cc'           => $mailer ? $mailer->getCcAddresses() : array(),
		'bcc'          => $mailer ? $mailer->getBccAddresses() : array(),
		'content_type' => $mailer ? $mailer->ContentType : '',
		'from'         => $mailer ? $mailer->From : '',
	);
	perfmail_lab_state( 'args', array() );

	$sent   = perfmail_lab_state( 'sent' );
	$sent[] = $record;
	perfmail_lab_state( 'sent', $sent );

	if ( ! defined( 'PERFMAIL_LAB_UNIT' ) ) {
		file_put_contents( WP_CONTENT_DIR . '/perfmail-lab.jsonl', wp_json_encode( $record ) . "\n", FILE_APPEND | LOCK_EX ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- Test log.
	}
}

/**
 * The emails the lab has recorded since the last reset.
 *
 * @return array<int,array<string,mixed>> Records.
 */
function perfmail_lab_sent(): array {
	return perfmail_lab_state( 'sent' );
}

/**
 * Forget the recorded emails.
 */
function perfmail_lab_reset(): void {
	perfmail_lab_state( 'sent', array() );
	perfmail_lab_state( 'args', array() );
}

if ( ! defined( 'PERFMAIL_LAB_UNIT' ) ) {
	// The dev site's host is `localhost`, which gives the invalid default From address wordpress@localhost.
	add_filter(
		'wp_mail_from',
		static function () {
			return 'lab@lab.test';
		},
		1
	);
	perfmail_lab_install();
}
