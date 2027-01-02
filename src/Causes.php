<?php
/**
 * Causes: what an error from the mailer means, and what to do (SPEC §8 F2).
 *
 * @package Performant\EmailLog
 */

namespace Performant\EmailLog;

/**
 * Recognises an error by PHPMailer's own language strings (SPEC §15.2), in English and in the
 * site's language. Other mailers' texts are `other`, which hides nothing.
 *
 * PHPMailer keys and their English text (WordPress 6.8):
 * - instantiate: "Could not instantiate mail function." (mail-function)
 * - connect_host: "SMTP Error: Could not connect to SMTP host." (connect)
 * - smtp_connect_failed: "SMTP connect() failed. https://github.com/PHPMailer/PHPMailer/wiki/Troubleshooting" (connect)
 * - authenticate: "SMTP Error: Could not authenticate." (auth)
 * - from_failed: "The following From address failed: " (from)
 * - invalid_address: "Invalid address: " (from when the message names (From), else recipient)
 * - recipients_failed: "SMTP Error: The following recipients failed: " (recipient)
 * - provide_address: "You must provide at least one recipient email address." (recipient)
 */
final class Causes {

	/**
	 * Every key, in table order.
	 */
	public const KEYS = array( 'mail-function', 'connect', 'auth', 'from', 'recipient', 'plugin', 'other' );

	/**
	 * Key => "Learn more" URL. Empty until performantweb.com publishes a guide; a key without one shows no link.
	 *
	 * @var array<string, string>
	 */
	public const GUIDES = array();

	/**
	 * PHPMailer language keys per cause, in the order they are tried. `from` comes before `recipient`
	 * so an invalid (From) address is not taken for a recipient.
	 */
	private const LANG_KEYS = array(
		'mail-function' => array( 'instantiate' ),
		'connect'       => array( 'connect_host', 'smtp_connect_failed' ),
		'auth'          => array( 'authenticate' ),
		'from'          => array( 'from_failed' ),
		'recipient'     => array( 'recipients_failed', 'provide_address' ),
	);

	/**
	 * Cause => the texts to look for, built on first use.
	 *
	 * @var array<string, string[]>|null
	 */
	private static ?array $texts = null;

	/**
	 * The key of the first cause whose text the error contains; `other` when none.
	 *
	 * @param string $error The mailer's error, whole.
	 */
	public static function match( string $error ): string {
		$texts = self::texts();
		foreach ( self::LANG_KEYS as $key => $unused ) {
			if ( self::contains_any( $error, $texts[ $key ] ) ) {
				return $key;
			}
		}
		if ( self::contains_any( $error, $texts['invalid_address'] ) ) {
			return false !== stripos( $error, '(From)' ) ? 'from' : 'recipient';
		}
		return 'other';
	}

	/**
	 * A key's guide URL, if any.
	 *
	 * @param string $key A cause key.
	 */
	private static function guide_for( string $key ): ?string {
		// The map is empty until a guide is published; static analysis sees only that.
		/**
		 * The map, typed for analysis.
		 *
		 * @var array<string, string> $guides
		 */
		$guides = self::GUIDES;
		return $guides[ $key ] ?? null;
	}

	/**
	 * Forget the built texts, for a request that changes language (and for tests).
	 */
	public static function forget(): void {
		self::$texts = null;
	}

	/**
	 * Label, cause sentence, fix and guide of a key; an unknown key is `other`.
	 *
	 * @param string $key A cause key.
	 * @return array{label: string, cause: string, fix: string, guide: ?string}
	 */
	public static function get( string $key ): array {
		$all = self::all();
		$row = $all[ $key ] ?? $all['other'];
		return array(
			'label' => $row[0],
			'cause' => $row[1],
			'fix'   => $row[2],
			'guide' => self::guide_for( $key ),
		);
	}

	/**
	 * The copy, per key: label, cause sentence, fix.
	 *
	 * @return array<string, array{0: string, 1: string, 2: string}>
	 */
	private static function all(): array {
		return array(
			'mail-function' => array(
				__( "The server's mail function isn't working", 'performant-email-log' ),
				__( "PHP's mail() function could not be started.", 'performant-email-log' ),
				__( "This server can't send email by itself. Ask your host to enable it, or set up a mail plugin that sends through a mail service.", 'performant-email-log' ),
			),
			'connect'       => array(
				__( 'Could not reach the mail server', 'performant-email-log' ),
				__( 'The site could not connect to the mail server, or the connection timed out.', 'performant-email-log' ),
				__( 'Check the server name and port in your mail plugin. Some hosts block outgoing mail ports: ask yours.', 'performant-email-log' ),
			),
			'auth'          => array(
				__( 'The mail server refused the sign-in', 'performant-email-log' ),
				__( 'The mail server rejected the user name or password.', 'performant-email-log' ),
				__( 'Check the user name and password in your mail plugin. Gmail and Microsoft accounts may need an app password or a sign-in connection.', 'performant-email-log' ),
			),
			'from'          => array(
				__( 'The From address was refused', 'performant-email-log' ),
				__( 'The From address is invalid or was rejected.', 'performant-email-log' ),
				__( 'Use a From address on your own domain that your mail service allows.', 'performant-email-log' ),
			),
			'recipient'     => array(
				__( 'A recipient address was refused', 'performant-email-log' ),
				__( 'An address is invalid, was rejected, or no recipient was given.', 'performant-email-log' ),
				__( 'Check the address. The email was not sent to anyone.', 'performant-email-log' ),
			),
			'plugin'        => array(
				__( 'Your mail plugin reported a failure', 'performant-email-log' ),
				__( 'A plugin that took over sending returned a failure.', 'performant-email-log' ),
				__( "Your mail plugin didn't say why. Look at its own log or settings.", 'performant-email-log' ),
			),
			'other'         => array( __( 'Other error', 'performant-email-log' ), '', '' ),
		);
	}

	/**
	 * Whether the error contains any of the texts.
	 *
	 * @param string   $error The error.
	 * @param string[] $texts Texts.
	 */
	private static function contains_any( string $error, array $texts ): bool {
		foreach ( $texts as $text ) {
			if ( '' !== $text && false !== stripos( $error, $text ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * PHPMailer's strings per cause, the site's language and English, without a trailing period or
	 * colon; once per request.
	 *
	 * @return array<string, string[]>
	 */
	private static function texts(): array {
		if ( null !== self::$texts ) {
			return self::$texts;
		}
		foreach ( array( 'PHPMailer.php', 'SMTP.php', 'Exception.php' ) as $file ) {
			require_once ABSPATH . 'wp-includes/PHPMailer/' . $file;
		}
		$keys = array( 'invalid_address' );
		foreach ( self::LANG_KEYS as $list ) {
			$keys = array_merge( $keys, $list );
		}
		$maps  = self::read( $keys );
		$texts = array();
		foreach ( array_merge( self::LANG_KEYS, array( 'invalid_address' => array( 'invalid_address' ) ) ) as $cause => $list ) {
			$texts[ $cause ] = array();
			foreach ( $list as $key ) {
				foreach ( $maps as $map ) {
					$text = trim( rtrim( trim( $map[ $key ] ), '.:' ) );
					if ( '' !== $text && ! in_array( $text, $texts[ $cause ], true ) ) {
						$texts[ $cause ][] = $text;
					}
				}
			}
		}
		self::$texts = $texts;
		return $texts;
	}

	/**
	 * The strings of some PHPMailer keys: the site's language first, then English. PHPMailer keeps its
	 * strings in one static array that WordPress fills through gettext (in the PHPMailer of WordPress
	 * 6.8 it is a property of each mailer, with nothing to put back), so English is read with every
	 * translation switched off, and a static array is put back as it was.
	 *
	 * @param string[] $keys PHPMailer language keys.
	 * @return array<int, array<string, string>>
	 */
	private static function read( array $keys ): array {
		$class  = class_exists( '\WP_PHPMailer', false ) ? '\WP_PHPMailer' : '\PHPMailer\PHPMailer\PHPMailer';
		$mailer = new $class();
		$access = \Closure::bind(
			static function ( ?array $set = null ): array {
				if ( ! ( new \ReflectionProperty( \PHPMailer\PHPMailer\PHPMailer::class, 'language' ) )->isStatic() ) {
					return array();
				}
				$before = \PHPMailer\PHPMailer\PHPMailer::$language;
				if ( null !== $set ) {
					\PHPMailer\PHPMailer\PHPMailer::$language = $set;
				}
				return $before;
			},
			null,
			\PHPMailer\PHPMailer\PHPMailer::class
		);
		$lang   = \Closure::bind(
			fn( string $key ): string => $this->lang( $key ), // phpcs:ignore PHPCompatibility.Variables.ForbiddenThisUseContexts -- Bound to the mailer.
			$mailer,
			\PHPMailer\PHPMailer\PHPMailer::class
		);
		$mailer->setLanguage( 'en' ); // WordPress fills the strings in the site's language, now.
		$site         = $access();
		$maps         = array( array_combine( $keys, array_map( $lang, $keys ) ) );
		$untranslated = static fn( $translation, $text ) => $text;
		add_filter( 'gettext', $untranslated, PHP_INT_MAX, 2 );
		try {
			$mailer->setLanguage( 'en' );
			$maps[] = array_combine( $keys, array_map( $lang, $keys ) );
		} finally {
			remove_filter( 'gettext', $untranslated, PHP_INT_MAX );
			$access( $site );
		}
		return $maps;
	}
}
