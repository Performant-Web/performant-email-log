<?php
/**
 * WordPress's privacy tools for the log: the exporter, the eraser and the privacy-policy text.
 *
 * @package Performant\EmailLog
 */

namespace Performant\EmailLog;

use Performant\EmailLog\Core\Events;

/**
 * One exporter and one eraser keyed by email address, and suggested policy text (SPEC §8 F9, §13, CORE C13).
 * A row matches when the address is exactly one of its To, Cc or Bcc addresses.
 */
final class Privacy {

	/** The key of our exporter and eraser, and the export's group id. */
	public const KEY = 'performant-email-log';

	/** Matching rows a page (SPEC §10). */
	public const PAGE = 500;

	/**
	 * Add the exporter, the eraser and the policy text.
	 */
	public static function register(): void {
		add_filter( 'wp_privacy_personal_data_exporters', array( self::class, 'add_exporter' ) );
		add_filter( 'wp_privacy_personal_data_erasers', array( self::class, 'add_eraser' ) );
		add_action( 'admin_init', array( self::class, 'add_policy_text' ) );
	}

	/**
	 * Add our exporter to WordPress's list.
	 *
	 * @param mixed $exporters The list.
	 * @return array<string, mixed>
	 */
	public static function add_exporter( $exporters ): array {
		$exporters              = is_array( $exporters ) ? $exporters : array();
		$exporters[ self::KEY ] = array(
			'exporter_friendly_name' => __( 'Email Log', 'performant-email-log' ),
			'callback'               => array( self::class, 'export' ),
		);
		return $exporters;
	}

	/**
	 * Add our eraser to WordPress's list.
	 *
	 * @param mixed $erasers The list.
	 * @return array<string, mixed>
	 */
	public static function add_eraser( $erasers ): array {
		$erasers              = is_array( $erasers ) ? $erasers : array();
		$erasers[ self::KEY ] = array(
			'eraser_friendly_name' => __( 'Email Log', 'performant-email-log' ),
			'callback'             => array( self::class, 'erase' ),
		);
		return $erasers;
	}

	/**
	 * One page of the export: 500 matching rows by id.
	 *
	 * @param string $email The address asked for.
	 * @param int    $page  Page number, from 1.
	 * @return array{data: array<int, array<string, mixed>>, done: bool}
	 */
	public static function export( $email, $page = 1 ): array {
		$address = self::address( $email );
		if ( '' === $address ) {
			return array(
				'data' => array(),
				'done' => true,
			);
		}
		$rows  = LogQuery::matching( $address, self::PAGE, ( max( 1, (int) $page ) - 1 ) * self::PAGE );
		$items = array();
		foreach ( $rows as $row ) {
			$items[] = array(
				'group_id'    => self::KEY,
				'group_label' => __( 'Logged emails', 'performant-email-log' ),
				'item_id'     => 'perfmail-' . $row['id'],
				'data'        => self::item_data( $row, $address ),
			);
		}
		return array(
			'data' => $items,
			'done' => count( $rows ) < self::PAGE,
		);
	}

	/**
	 * One page of erasing: up to 500 matching rows, each deleted whole.
	 *
	 * @param string $email The address asked for.
	 * @param int    $page  Page number; unused, since deleted rows leave the match.
	 * @return array{items_removed: bool, items_retained: bool, messages: string[], done: bool}
	 */
	public static function erase( $email, $page = 1 ): array {
		unset( $page );
		$address = self::address( $email );
		$ids     = '' === $address ? array() : LogQuery::matching_ids( $address, self::PAGE );
		$removed = $ids ? Log::delete( $ids ) : 0;
		if ( $removed > 0 ) {
			// The count only: never the address (SPEC Must never 8).
			Events::record( 'erase', array( 'rows' => $removed ) );
		}
		return array(
			'items_removed'  => $removed > 0,
			'items_retained' => false,
			'messages'       => array(),
			'done'           => count( $ids ) < self::PAGE,
		);
	}

	/**
	 * Suggest our part of the site's privacy policy (Settings → Privacy).
	 */
	public static function add_policy_text(): void {
		if ( ! function_exists( 'wp_add_privacy_policy_content' ) ) {
			return;
		}
		$paragraphs = array(
			__( 'This site keeps a log of the emails it sends. For each email the log holds the recipients’ email addresses, the subject, the From address, the names of any attached files, whether sending succeeded or failed, and which plugin or theme sent it.', 'performant-email-log' ),
			__( 'The message itself is kept only when the site owner switches on “Keep message content”, and never for password emails.', 'performant-email-log' ),
			__( 'Logged emails are deleted after 30 days by default; the site owner can choose 7, 30, 90 or 365 days. The log keeps at most 10,000 emails, and the oldest are deleted first.', 'performant-email-log' ),
			__( 'Nothing in the log is sent anywhere outside this site.', 'performant-email-log' ),
			__( 'The site owner can export or erase the logged emails sent to an address with Tools → Export Personal Data and Tools → Erase Personal Data. Erasing deletes each logged email that names the address, including its copy for anyone else it was sent to.', 'performant-email-log' ),
		);
		$text       = '';
		foreach ( $paragraphs as $paragraph ) {
			$text .= '<p class="privacy-policy-tutorial">' . esc_html( $paragraph ) . '</p>';
		}
		wp_add_privacy_policy_content( 'Performant Email Log', wp_kses_post( $text ) );
	}

	/**
	 * The export's name/value pairs for one row. Header lines are never read, so never exported.
	 *
	 * @param array<string, string|null> $row     A row from LogQuery::matching().
	 * @param string                     $address The address asked for.
	 * @return array<int, array{name: string, value: string}>
	 */
	private static function item_data( array $row, string $address ): array {
		$recipients = json_decode( (string) $row['recipients'], true );
		$recipients = is_array( $recipients ) ? $recipients : array();
		$data       = array(
			self::pair( __( 'Time', 'performant-email-log' ), self::time( (string) $row['created'] ) ),
			self::pair( __( 'Subject', 'performant-email-log' ), (string) $row['subject'] ),
			self::pair( __( 'Result', 'performant-email-log' ), self::result( (string) $row['status'] ) ),
			self::pair( __( 'Sent as', 'performant-email-log' ), self::sent_as( $recipients, $address ) ),
		);
		if ( in_array( $row['body_state'], array( 'stored', 'cut' ), true ) ) {
			$data[] = self::pair(
				__( 'Message', 'performant-email-log' ),
				self::only_recipient( $recipients )
					? (string) $row['body']
					: __( 'Message stored; not included because it was sent to several people.', 'performant-email-log' )
			);
		}
		return $data;
	}

	/**
	 * Whether the row was sent to one address only: one entry in To, Cc and Bcc together, none left out.
	 *
	 * @param array<string, mixed> $recipients The row's recipients JSON, decoded.
	 */
	private static function only_recipient( array $recipients ): bool {
		$count = 0;
		foreach ( array( 'to', 'cc', 'bcc' ) as $list ) {
			$count += is_array( $recipients[ $list ] ?? null ) ? count( $recipients[ $list ] ) : 0;
		}
		return 1 === $count && empty( $recipients['more'] );
	}

	/**
	 * To, Cc and/or Bcc: the lists that hold the address.
	 *
	 * @param array<string, mixed> $recipients The row's recipients JSON, decoded.
	 * @param string               $address    The address asked for.
	 */
	private static function sent_as( array $recipients, string $address ): string {
		$labels = array(
			'to'  => __( 'To', 'performant-email-log' ),
			'cc'  => __( 'Cc', 'performant-email-log' ),
			'bcc' => __( 'Bcc', 'performant-email-log' ),
		);
		$found  = array();
		foreach ( $labels as $list => $label ) {
			$entries = is_array( $recipients[ $list ] ?? null ) ? $recipients[ $list ] : array();
			if ( in_array( $address, array_map( static fn( $entry ): string => strtolower( (string) $entry ), $entries ), true ) ) {
				$found[] = $label;
			}
		}
		return implode( ', ', $found );
	}

	/**
	 * A result's label (SPEC §8 F2).
	 *
	 * @param string $status sent, failed or unknown.
	 */
	private static function result( string $status ): string {
		if ( 'sent' === $status ) {
			return __( 'Sent', 'performant-email-log' );
		}
		return 'failed' === $status ? __( 'Failed', 'performant-email-log' ) : __( 'No result', 'performant-email-log' );
	}

	/**
	 * A stored UTC time in the site's time zone and formats.
	 *
	 * @param string $utc Y-m-d H:i:s in UTC.
	 */
	private static function time( string $utc ): string {
		$stamp = strtotime( $utc . ' UTC' );
		$shown = false === $stamp ? false : wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $stamp );
		return false === $shown ? $utc : $shown;
	}

	/**
	 * One name/value pair of an export item.
	 *
	 * @param string $name  Label.
	 * @param string $value Value.
	 * @return array{name: string, value: string}
	 */
	private static function pair( string $name, string $value ): array {
		return array(
			'name'  => $name,
			'value' => $value,
		);
	}

	/**
	 * The address trimmed and lower-cased, or an empty string when it is not a valid address.
	 *
	 * @param mixed $email What WordPress passed.
	 */
	private static function address( $email ): string {
		$address = strtolower( trim( (string) $email ) );
		return is_email( $address ) ? $address : '';
	}
}
