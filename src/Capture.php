<?php
/**
 * Capture: the five mail hooks and the in-memory entries, one row per wp_mail() call (SPEC §8 F1, F2).
 *
 * @package Performant\EmailLog
 */

namespace Performant\EmailLog;

/**
 * Every callback returns what it was given and changes nothing on the mailer (Must never 1).
 * An entry is never removed; its marks (pre seen, settled, closed) say which call a hook belongs to.
 */
final class Capture {

	private const PRIORITY  = PHP_INT_MAX;
	private const MAX_ERROR = 500;
	private const MAX_TYPE  = 50;

	/**
	 * One entry per wp_mail() call, in the order the calls began.
	 *
	 * @var array<int, array<string, mixed>>
	 */
	private static array $entries = array();

	/**
	 * Origin (and resent_from) for the next wp_mail() call only.
	 *
	 * @var array{0: string, 1: int|null}|null
	 */
	private static ?array $next = null;

	/**
	 * Whether this request has already stored an error of ours (one write at most).
	 *
	 * @var bool
	 */
	private static bool $error_stored = false;

	/**
	 * Listen to the five hooks. Costs no query.
	 */
	public static function register(): void {
		add_filter( 'wp_mail', array( self::class, 'on_wp_mail' ), self::PRIORITY );
		add_filter( 'pre_wp_mail', array( self::class, 'on_pre_wp_mail' ), self::PRIORITY );
		add_action( 'phpmailer_init', array( self::class, 'on_phpmailer_init' ), self::PRIORITY );
		add_action( 'wp_mail_succeeded', array( self::class, 'on_succeeded' ), self::PRIORITY );
		add_action( 'wp_mail_failed', array( self::class, 'on_failed' ), self::PRIORITY );
	}

	/**
	 * Set the origin of the next email only; every other email is `site`.
	 *
	 * @param string   $origin      `test`, `resend` or `alert`.
	 * @param int|null $resent_from Original row id, for a resend.
	 */
	public static function next_origin( string $origin, ?int $resent_from = null ): void {
		self::$next = array( $origin, $resent_from );
	}

	/**
	 * The row id of the newest call, or null when that call was not logged (read right after wp_mail() returns).
	 */
	public static function last_logged_id(): ?int {
		$last = end( self::$entries );
		return false === $last || null === $last['id'] ? null : (int) $last['id'];
	}

	/**
	 * Forget the entries and the pending origin (tests only: a request keeps them to its end).
	 */
	public static function reset(): void {
		self::$entries = array();
		self::$next    = null;

		self::$error_stored = false;
	}

	/**
	 * Step 1: insert the row as `unknown` and add an entry.
	 *
	 * @param mixed $args The wp_mail() arguments.
	 * @return mixed The same.
	 */
	public static function on_wp_mail( $args ) {
		$entry = array(
			'id'      => null,
			'origin'  => 'site',
			'subject' => '',
			'mailer'  => null,
			'record'  => array(),
			'pre'     => false,
			'settled' => false,
			'closed'  => false,
		);
		try {
			if ( is_array( $args ) ) {
				$entry['subject'] = (string) ( $args['subject'] ?? '' );
				$entry            = self::log_call( $entry, $args );
			}
		} catch ( \Throwable $e ) {
			self::record_error( $e );
		}
		// Added even after an error, without a row id, so no later result goes to another row.
		self::$entries[] = $entry;
		return $args;
	}

	/**
	 * Step 2: a takeover ends the call here.
	 *
	 * @param mixed $pre The value passed in: null unless a plugin took over.
	 * @return mixed The same.
	 */
	public static function on_pre_wp_mail( $pre ) {
		try {
			self::take_over( $pre );
		} catch ( \Throwable $e ) {
			self::record_error( $e );
		}
		return $pre;
	}

	/**
	 * Mark the call as seen by pre_wp_mail, and settle it when a plugin took over.
	 *
	 * @param mixed $pre The value passed in.
	 */
	private static function take_over( $pre ): void {
		$key = self::newest( 'pre' );
		if ( null === $key ) {
			return;
		}
		self::$entries[ $key ]['pre'] = true;
		if ( null === $pre ) {
			return;
		}
		self::$entries[ $key ]['closed'] = true;
		if ( ! self::$entries[ $key ]['settled'] ) {
			if ( true === $pre ) {
				self::settle(
					$key,
					array(
						'status' => 'sent',
						'mailer' => 'plugin',
					)
				);
			} elseif ( false === $pre ) {
				self::settle(
					$key,
					array(
						'status' => 'failed',
						'cause'  => 'plugin',
					)
				);
			} else {
				self::$entries[ $key ]['settled'] = true;
			}
		}
	}

	/**
	 * Step 3: read From, ContentType and Mailer from the mailer, and nothing else (Must never 6).
	 *
	 * @param mixed $mailer The PHPMailer object.
	 */
	public static function on_phpmailer_init( $mailer ): void {
		try {
			self::read_mailer( $mailer );
		} catch ( \Throwable $e ) {
			self::record_error( $e );
		}
	}

	/**
	 * Keep the three values we read from the mailer.
	 *
	 * @param mixed $mailer The PHPMailer object.
	 */
	private static function read_mailer( $mailer ): void {
		$key = self::newest( 'closed' );
		if ( null === $key || ! is_object( $mailer ) ) {
			return;
		}
		// PHPMailer's own property names.
		// phpcs:disable WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase
		self::$entries[ $key ]['mailer'] = array(
			'from_email'   => isset( $mailer->From ) ? (string) $mailer->From : null,
			'content_type' => isset( $mailer->ContentType ) ? (string) $mailer->ContentType : null,
			'mailer'       => isset( $mailer->Mailer ) ? mb_substr( (string) $mailer->Mailer, 0, self::MAX_TYPE ) : null,
		);
		// phpcs:enable WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase
	}

	/**
	 * Step 4, success.
	 *
	 * @param mixed $data The mail data WordPress reports.
	 */
	public static function on_succeeded( $data = null ): void {
		try {
			$subject = is_array( $data ) && isset( $data['subject'] ) ? (string) $data['subject'] : null;
			self::report( $subject, array( 'status' => 'sent' ) );
		} catch ( \Throwable $e ) {
			self::record_error( $e );
		}
	}

	/**
	 * Step 4, failure.
	 *
	 * @param mixed $error The WP_Error.
	 */
	public static function on_failed( $error = null ): void {
		if ( ! $error instanceof \WP_Error ) {
			return;
		}
		try {
			$data    = $error->get_error_data();
			$message = $error->get_error_message();
			$subject = is_array( $data ) && isset( $data['subject'] ) ? (string) $data['subject'] : null;
			self::report(
				$subject,
				array(
					'status' => 'failed',
					'error'  => mb_substr( $message, 0, self::MAX_ERROR ),
					'cause'  => Causes::match( $message ), // The whole message, before the cut.
				)
			);
		} catch ( \Throwable $e ) {
			self::record_error( $e );
		}
	}

	/**
	 * Build and insert the row for one call.
	 *
	 * @param array<string, mixed> $entry The new entry.
	 * @param array<string, mixed> $args  The wp_mail() arguments.
	 * @return array<string, mixed> The entry, with its id when a row was written.
	 */
	private static function log_call( array $entry, array $args ): array {
		$origin     = self::$next ?? array( 'site', null );
		self::$next = null;

		$record           = Message::from_args( $args );
		$record['source'] = Source::detect();
		$record['origin'] = $origin[0];

		$filtered = apply_filters( 'perfmail_record', $record, $args );
		if ( false === $filtered ) {
			return $entry;
		}
		if ( is_array( $filtered ) ) {
			// Only these four keys may change.
			$record = array_merge( $record, array_intersect_key( $filtered, array_flip( array( 'recipients', 'subject', 'attachments', 'source' ) ) ) );
		}
		$record  = Message::limit( $record );
		$columns = array_merge( Message::columns( $record ), BodyPolicy::columns( $args ) );
		if ( null !== $origin[1] ) {
			$columns['resent_from'] = $origin[1];
		}

		$setup = Lifecycle::ensure_site();
		if ( null !== $setup ) {
			self::record_error( $setup );
		}
		$entry['origin'] = $origin[0];
		$entry['id']     = Log::insert( $columns );
		if ( null === $entry['id'] ) {
			self::record_error( Log::last_error() );
		}
		$entry['record'] = array(
			'from_email'   => $record['from_email'] ?? null,
			'content_type' => $record['content_type'] ?? null,
		);
		return $entry;
	}

	/**
	 * Give a reported result to the newest open call, when it is that call's to take.
	 *
	 * @param string|null          $subject The subject in the report, when it has one.
	 * @param array<string, mixed> $fields  The result fields.
	 */
	private static function report( ?string $subject, array $fields ): void {
		$key = self::newest( 'closed' );
		if ( null === $key ) {
			return;
		}
		$entry = self::$entries[ $key ];
		if ( $entry['settled'] || ( null !== $subject && $subject !== $entry['subject'] ) ) {
			return;
		}
		$source = is_array( $entry['mailer'] ) ? $entry['mailer'] : $entry['record'];
		$fields = array_merge(
			array(
				'from_email'   => $source['from_email'] ?? null,
				'content_type' => $source['content_type'] ?? null,
				'mailer'       => $source['mailer'] ?? null,
			),
			$fields
		);
		if ( null === $fields['mailer'] ) {
			unset( $fields['mailer'] );
		}
		self::settle( $key, $fields );
		// Our own report, the last thing the call does, closes it; one from inside pre_wp_mail waits for step 2.
		if ( $entry['pre'] ) {
			self::$entries[ $key ]['closed'] = true;
		}
	}

	/**
	 * Save a result on an entry's row and announce it.
	 *
	 * @param int                  $key    The entry's position.
	 * @param array<string, mixed> $fields The result fields.
	 */
	private static function settle( int $key, array $fields ): void {
		self::$entries[ $key ]['settled'] = true;
		$id                               = self::$entries[ $key ]['id'];
		if ( null === $id ) {
			return;
		}
		if ( ! Log::set_result( $id, $fields ) ) {
			self::record_error( Log::last_error() );
			return;
		}
		if ( 'failed' === $fields['status'] ) {
			// Called directly, not through perfmail_result, whose listener costs a row read on every email.
			Alerts::failed( $id, (string) self::$entries[ $key ]['origin'], time() );
		}
		if ( ! has_action( 'perfmail_result' ) ) {
			return;
		}
		$row = LogQuery::get( $id );
		if ( null !== $row ) {
			do_action( 'perfmail_result', $id, (string) $fields['status'], $row );
		}
	}

	/**
	 * Store an error of ours in perfmail_state, once per request; nothing is printed or logged.
	 * BodyPolicy's listeners use the same slot.
	 *
	 * @param \Throwable|string $error The exception, or a database error text.
	 */
	public static function record_error( $error ): void {
		if ( self::$error_stored ) {
			return;
		}
		self::$error_stored = true;
		$text               = $error instanceof \Throwable ? get_class( $error ) . ': ' . $error->getMessage() : (string) $error;
		try {
			$state                    = get_option( 'perfmail_state', array() );
			$state                    = is_array( $state ) ? $state : array();
			$state['last_error']      = '' === $text ? 'Unknown error' : mb_substr( $text, 0, self::MAX_ERROR );
			$state['last_error_time'] = time();
			update_option( 'perfmail_state', $state, false );
		} catch ( \Throwable $e ) {
			unset( $e ); // Nothing more can be done: the email goes on.
		}
	}

	/**
	 * The newest entry whose mark is not set.
	 *
	 * @param string $mark `pre` or `closed`.
	 * @return int|null Its position, or null.
	 */
	private static function newest( string $mark ): ?int {
		for ( $key = count( self::$entries ) - 1; $key >= 0; --$key ) {
			if ( ! self::$entries[ $key ][ $mark ] ) {
				return $key;
			}
		}
		return null;
	}
}
