<?php
/**
 * Turns wp_mail()'s arguments into a logged record.
 *
 * @package Performant\EmailLog
 */

namespace Performant\EmailLog;

/**
 * Pure functions: no hooks, no database. Keeps as little as the job needs (SPEC §8 F1, Must never 2).
 */
final class Message {

	private const MAX_RECIPIENTS  = 50;
	private const MAX_ADDRESS     = 254;
	private const MAX_SUBJECT     = 255;
	private const MAX_ATTACHMENTS = 20;
	private const MAX_FILE_NAME   = 100;
	private const MAX_SOURCE      = 100;
	private const MAX_TYPE        = 50;
	private const JSON_FLAGS      = JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE;

	/**
	 * The record for wp_mail()'s arguments (before `source` and `origin` are added).
	 *
	 * @param array<string, mixed> $args The wp_mail() arguments: to, subject, headers, attachments, embeds.
	 * @return array<string, mixed>
	 */
	public static function from_args( array $args ): array {
		$lines = self::header_lines( $args['headers'] ?? array() );

		$record = array(
			'recipients'   => array(
				'to'  => self::entries( $args['to'] ?? array() ),
				'cc'  => self::header_entries( $lines, 'cc' ),
				'bcc' => self::header_entries( $lines, 'bcc' ),
			),
			'subject'      => (string) ( $args['subject'] ?? '' ),
			'attachments'  => array_merge(
				self::list_of( $args['attachments'] ?? array() ),
				self::list_of( $args['embeds'] ?? array() )
			),
			'from_email'   => self::from_email( $lines ),
			'content_type' => self::content_type( $lines ),
		);

		$record['attachments'] = array_map( 'wp_basename', $record['attachments'] );
		return self::limit( $record );
	}

	/**
	 * Apply the limits again, after the perfmail_record filter.
	 *
	 * @param array<string, mixed> $record The record.
	 * @return array<string, mixed>
	 */
	public static function limit( array $record ): array {
		$recipients = (array) ( $record['recipients'] ?? array() );
		$more       = max( 0, (int) ( $recipients['more'] ?? 0 ) );
		$room       = self::MAX_RECIPIENTS;
		$kept       = array();

		foreach ( array( 'to', 'cc', 'bcc' ) as $field ) {
			$kept[ $field ] = array();
			foreach ( self::list_of( $recipients[ $field ] ?? array() ) as $entry ) {
				if ( $room > 0 ) {
					$kept[ $field ][] = self::address( $entry );
					--$room;
				} else {
					++$more;
				}
			}
		}
		if ( $more > 0 ) {
			$kept['more'] = $more;
		}
		$record['recipients'] = $kept;

		$record['subject'] = self::cut( (string) ( $record['subject'] ?? '' ), self::MAX_SUBJECT );

		$names                 = array_map(
			static fn( string $name ): string => self::cut( $name, self::MAX_FILE_NAME ),
			self::list_of( $record['attachments'] ?? array() )
		);
		$record['attachments'] = array_slice( array_values( array_filter( $names, static fn( string $n ): bool => '' !== $n ) ), 0, self::MAX_ATTACHMENTS );

		if ( isset( $record['source'] ) ) {
			$record['source'] = self::cut( (string) $record['source'], self::MAX_SOURCE );
		}
		return $record;
	}

	/**
	 * The table's column values for a record.
	 *
	 * @param array<string, mixed> $record The record.
	 * @return array<string, mixed>
	 */
	public static function columns( array $record ): array {
		$recipients  = (array) ( $record['recipients'] ?? array() );
		$all         = array_merge(
			self::list_of( $recipients['to'] ?? array() ),
			self::list_of( $recipients['cc'] ?? array() ),
			self::list_of( $recipients['bcc'] ?? array() )
		);
		$attachments = self::list_of( $record['attachments'] ?? array() );

		return array(
			'recipients'   => wp_json_encode( $recipients, self::JSON_FLAGS ),
			'addresses'    => self::addresses_column( $all ),
			'subject'      => (string) ( $record['subject'] ?? '' ),
			'attachments'  => $attachments ? wp_json_encode( $attachments, self::JSON_FLAGS ) : null,
			'from_email'   => $record['from_email'] ?? null,
			'content_type' => $record['content_type'] ?? 'text/plain',
			'source'       => $record['source'] ?? null,
			'origin'       => $record['origin'] ?? null,
		);
	}

	/**
	 * The `addresses` column: each entry without white space, separated by single spaces, with a space
	 * on each side. Empty entries are left out; with none left the column is one space, so the
	 * search can still match on " ".
	 *
	 * @param string[] $entries Recipient entries.
	 * @return string
	 */
	private static function addresses_column( array $entries ): string {
		$compact = array_filter(
			array_map( static fn( string $a ): string => (string) preg_replace( '/\s+/u', '', $a ), $entries ),
			static fn( string $a ): bool => '' !== $a
		);
		return $compact ? ' ' . implode( ' ', $compact ) . ' ' : ' ';
	}

	/**
	 * Cut to a number of characters without breaking one.
	 *
	 * @param string $text Text.
	 * @param int    $max  Characters.
	 * @return string
	 */
	private static function cut( string $text, int $max ): string {
		return mb_substr( $text, 0, $max, 'UTF-8' );
	}

	/**
	 * A string (split on commas or line breaks) or a list, as a list of strings.
	 *
	 * @param mixed $value Value.
	 * @return string[]
	 */
	private static function list_of( $value ): array {
		if ( is_string( $value ) ) {
			$value = preg_split( '/[\r\n]+/', $value );
		}
		return array_values( array_map( 'strval', array_filter( (array) $value, 'is_scalar' ) ) );
	}

	/**
	 * Recipient entries from a `to` value: a comma-separated string or a list.
	 *
	 * @param mixed $value Value.
	 * @return string[]
	 */
	private static function entries( $value ): array {
		if ( is_string( $value ) ) {
			$value = explode( ',', $value );
		}
		return array_map( array( self::class, 'address' ), array_values( array_map( 'strval', array_filter( (array) $value, 'is_scalar' ) ) ) );
	}

	/**
	 * The address part of "Name <address>", lower-cased; an entry with no valid address is kept as given.
	 *
	 * @param string $entry Entry.
	 * @return string
	 */
	private static function address( string $entry ): string {
		$entry = trim( $entry );
		if ( preg_match( '/<([^<>]*)>\s*$/', $entry, $match ) ) {
			$inner = trim( $match[1] );
			if ( is_email( $inner ) ) {
				return self::cut( strtolower( $inner ), self::MAX_ADDRESS );
			}
		}
		if ( is_email( $entry ) ) {
			return self::cut( strtolower( $entry ), self::MAX_ADDRESS );
		}
		return self::cut( $entry, self::MAX_ADDRESS );
	}

	/**
	 * Header lines from a string (any line end) or a list.
	 *
	 * @param mixed $headers Headers.
	 * @return string[]
	 */
	private static function header_lines( $headers ): array {
		return array_values( array_filter( array_map( 'trim', self::list_of( $headers ) ), static fn( string $l ): bool => '' !== $l ) );
	}

	/**
	 * The values of every line named $name (case-insensitive), in order; empty when none.
	 *
	 * @param string[] $lines Header lines.
	 * @param string   $name  Header name, lower case.
	 * @return string[]
	 */
	private static function values( array $lines, string $name ): array {
		$values = array();
		foreach ( $lines as $line ) {
			$parts = explode( ':', $line, 2 );
			if ( 2 === count( $parts ) && strtolower( trim( $parts[0] ) ) === $name ) {
				$values[] = trim( $parts[1] );
			}
		}
		return $values;
	}

	/**
	 * Entries of every Cc or Bcc line.
	 *
	 * @param string[] $lines Header lines.
	 * @param string   $name  `cc` or `bcc`.
	 * @return string[]
	 */
	private static function header_entries( array $lines, string $name ): array {
		$entries = array();
		foreach ( self::values( $lines, $name ) as $value ) {
			foreach ( self::entries( $value ) as $entry ) {
				if ( '' !== $entry ) {
					$entries[] = $entry;
				}
			}
		}
		return $entries;
	}

	/**
	 * The From address, or null.
	 *
	 * @param string[] $lines Header lines.
	 * @return string|null
	 */
	private static function from_email( array $lines ): ?string {
		$values = self::values( $lines, 'from' );
		if ( ! $values ) {
			return null;
		}
		$address = self::address( $values[0] );
		return is_email( $address ) ? $address : null;
	}

	/**
	 * The content type without parameters, or text/plain.
	 *
	 * @param string[] $lines Header lines.
	 * @return string
	 */
	private static function content_type( array $lines ): string {
		$values = self::values( $lines, 'content-type' );
		$type   = $values ? strtolower( trim( explode( ';', $values[0] )[0] ) ) : '';
		return '' === $type ? 'text/plain' : self::cut( $type, self::MAX_TYPE );
	}
}
