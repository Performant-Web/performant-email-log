<?php
/**
 * One logged email: every stored field and a sandboxed preview (SPEC §8 F4).
 *
 * @package Performant\EmailLog
 */

namespace Performant\EmailLog\Admin;

use Performant\EmailLog\Causes;
use Performant\EmailLog\LogQuery;
use Performant\EmailLog\Resend;
use Performant\EmailLog\Source;
use Performant\EmailLog\Status;

/**
 * Rendered by the server. Every value is escaped as text; HTML goes only into a sandboxed iframe (Must never 7).
 */
final class EmailView {

	/** Blocks every request and script inside the preview; only inline styles and data: images remain. */
	private const CSP = "<meta http-equiv=\"Content-Security-Policy\" content=\"default-src 'none'; style-src 'unsafe-inline'; img-src data:\">";

	/**
	 * The view's address.
	 *
	 * @param int $id Row id.
	 */
	public static function url( int $id ): string {
		return add_query_arg( 'email', $id, Screen::url( 'log' ) );
	}

	/**
	 * Print the view.
	 *
	 * @param string $raw The `email` value from the address.
	 */
	public static function render( string $raw ): void {
		$row = ctype_digit( $raw ) && (int) $raw > 0 ? LogQuery::find( (int) $raw ) : null;
		if ( null === $row ) {
			echo '<p>' . esc_html__( 'This email is no longer in the log.', 'performant-email-log' ) . ' <a href="' . esc_url( Screen::url( 'log' ) ) . '">' . esc_html__( 'Back to the log', 'performant-email-log' ) . '</a></p>';
			return;
		}
		echo '<p><a href="' . esc_url( Screen::url( 'log' ) ) . '">' . esc_html__( 'Back to the log', 'performant-email-log' ) . '</a></p>';
		echo '<h2>' . esc_html( '' !== $row['subject'] ? $row['subject'] : __( '(no subject)', 'performant-email-log' ) ) . '</h2>';
		self::fields( $row );
		self::guide( $row );
		self::resend( $row );
		self::content( $row );
	}

	/**
	 * The definition list of stored fields.
	 *
	 * @param array<string, mixed> $row The row.
	 */
	private static function fields( array $row ): void {
		$rec  = $row['recipients'];
		$time = strtotime( $row['created'] . ' UTC' );
		$more = (int) ( $rec['more'] ?? 0 );
		$list = static fn( string $key ): string => implode( ', ', array_map( 'strval', (array) ( $rec[ $key ] ?? array() ) ) ) . ( $more > 0 && 'to' === $key ? self::more( $more ) : '' );

		$items = array(
			array( __( 'Time', 'performant-email-log' ), (string) wp_date( 'Y-m-d H:i:s', false === $time ? null : $time ) ),
			array( __( 'Result', 'performant-email-log' ), self::result_label( $row['status'] ) . '. ' . self::result_text( $row ) ),
			array( __( 'Origin', 'performant-email-log' ), self::origin_label( $row['origin'] ) ),
			array( __( 'Source', 'performant-email-log' ), Source::label( $row['source'] ) ),
			array( __( 'Mailer', 'performant-email-log' ), (string) $row['mailer'] ),
			array( __( 'From', 'performant-email-log' ), (string) $row['from_email'] ),
			array( __( 'To', 'performant-email-log' ), $list( 'to' ) ),
			array( __( 'Cc', 'performant-email-log' ), $list( 'cc' ) ),
			array( __( 'Bcc', 'performant-email-log' ), $list( 'bcc' ) ),
			array( __( 'Subject', 'performant-email-log' ), (string) $row['subject'] ),
			array( __( 'Attachments', 'performant-email-log' ), implode( ', ', array_map( 'strval', $row['attachments'] ) ) ),
			array( __( 'Message content', 'performant-email-log' ), self::state_label( $row['body_state'] ) ),
		);
		echo '<dl class="perfmail-email">';
		foreach ( $items as list( $label, $value ) ) {
			echo '<dt><strong>' . esc_html( $label ) . '</strong></dt><dd>' . esc_html( '' !== $value ? $value : '—' ) . '</dd>';
		}
		if ( 'resend' === $row['origin'] && ! empty( $row['resent_from'] ) ) {
			echo '<dt><strong>' . esc_html__( 'Sends again', 'performant-email-log' ) . '</strong></dt><dd><a href="' . esc_url( self::url( (int) $row['resent_from'] ) ) . '">';
			/* translators: %d: the original email's number. */
			echo esc_html( sprintf( __( 'Email #%d', 'performant-email-log' ), (int) $row['resent_from'] ) ) . '</a></dd>';
		}
		echo '</dl>';
	}

	/**
	 * The "Learn more" link of a failure's cause, when a guide exists.
	 *
	 * @param array<string, mixed> $row The row.
	 */
	private static function guide( array $row ): void {
		if ( 'failed' !== $row['status'] || empty( $row['cause'] ) ) {
			return;
		}
		$guide = Causes::get( (string) $row['cause'] )['guide'];
		if ( null !== $guide ) {
			echo '<p><a href="' . esc_url( $guide ) . '">' . esc_html__( 'Learn more', 'performant-email-log' ) . '</a></p>';
		}
	}

	/**
	 * The Send again button and its answer, or why it can't be sent again (SPEC §8 F6).
	 *
	 * @param array<string, mixed> $row The row.
	 */
	private static function resend( array $row ): void {
		$reason = Resend::refusal( $row );
		if ( null !== $reason ) {
			echo '<p class="perfmail-no-resend">' . esc_html( Resend::refusal_text( $reason ) ) . '</p>';
			return;
		}
		echo '<p>' . self::resend_link( (int) $row['id'], $row['recipients'], 'button' ) . '</p>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in resend_link().
		echo '<p class="perfmail-resend-result" aria-live="polite"></p>';
	}

	/**
	 * The Send again link; the script reads the addresses from it for the confirmation.
	 *
	 * @param int                  $id         Row id.
	 * @param array<string, mixed> $recipients The decoded recipients.
	 * @param string               $css_class  Extra class.
	 */
	public static function resend_link( int $id, array $recipients, string $css_class = '' ): string {
		$list = static fn( string $key ): string => implode( ', ', array_map( 'strval', (array) ( $recipients[ $key ] ?? array() ) ) );
		return sprintf(
			'<a href="#" class="perfmail-resend %1$s" data-id="%2$d" data-to="%3$s" data-cc="%4$s" data-bcc="%5$s" data-view="%6$s">%7$s</a>',
			esc_attr( $css_class ),
			$id,
			esc_attr( $list( 'to' ) ),
			esc_attr( $list( 'cc' ) ),
			esc_attr( $list( 'bcc' ) ),
			esc_url( self::url( 0 ) ),
			esc_html__( 'Send again', 'performant-email-log' )
		);
	}

	/**
	 * "and n more".
	 *
	 * @param int $n How many recipients are not listed.
	 */
	private static function more( int $n ): string {
		/* translators: %d: how many more recipients. */
		return ' ' . sprintf( __( 'and %d more', 'performant-email-log' ), $n );
	}

	/**
	 * Headers, then the body: escaped text for text/plain, a sandboxed preview and the source otherwise.
	 *
	 * @param array<string, mixed> $row The row.
	 */
	private static function content( array $row ): void {
		if ( ! empty( $row['headers'] ) ) {
			echo '<h3>' . esc_html__( 'Headers', 'performant-email-log' ) . '</h3><pre class="perfmail-headers">' . esc_html( (string) $row['headers'] ) . '</pre>';
		}
		if ( null === $row['body'] || '' === $row['body'] ) {
			return;
		}
		$body = (string) $row['body'];
		if ( 0 === stripos( (string) $row['content_type'], 'text/plain' ) ) {
			echo '<h3>' . esc_html__( 'Message', 'performant-email-log' ) . '</h3><pre class="perfmail-body">' . esc_html( $body ) . '</pre>';
			return;
		}
		echo '<h3>' . esc_html__( 'Preview', 'performant-email-log' ) . '</h3>';
		echo '<iframe sandbox="" title="' . esc_attr__( 'Preview of the message', 'performant-email-log' ) . '" style="width:100%;height:500px;border:1px solid #c3c4c7;background:#fff" srcdoc="' . esc_attr( self::CSP . $body ) . '"></iframe>';
		echo '<h3>' . esc_html__( 'Source', 'performant-email-log' ) . '</h3><pre class="perfmail-source">' . esc_html( $body ) . '</pre>';
	}

	/**
	 * F2's text for the stored result.
	 *
	 * @param array<string, mixed> $row The row.
	 */
	public static function result_text( array $row ): string {
		if ( 'failed' === $row['status'] ) {
			return self::failure_text( $row );
		}
		if ( 'sent' !== $row['status'] ) {
			return Status::no_result_text();
		}
		$mailer = (string) $row['mailer'];
		$name   = 'plugin' === $mailer ? __( 'a mail plugin', 'performant-email-log' ) : ( '' === $mailer ? __( 'the mailer', 'performant-email-log' ) : $mailer );
		/* translators: %s: the mailer's name. */
		return sprintf( __( "WordPress handed this email to %s without an error. That doesn't prove it arrived.", 'performant-email-log' ), $name );
	}

	/**
	 * A failure's label, cause sentence and fix, then the error word for word.
	 *
	 * @param array<string, mixed> $row The row.
	 */
	private static function failure_text( array $row ): string {
		$error = (string) $row['error'];
		if ( empty( $row['cause'] ) ) {
			return $error;
		}
		$cause = Causes::get( (string) $row['cause'] );
		$parts = array_filter( array( $cause['label'] . '.', $cause['cause'], $cause['fix'] ), static fn( $part ) => '.' !== $part && '' !== $part );
		/* translators: %s: the mailer's error message, as the mailer wrote it. */
		$parts[] = sprintf( __( 'Error: %s', 'performant-email-log' ), $error );
		return implode( ' ', $parts );
	}

	/**
	 * The label of a stored result.
	 *
	 * @param string $status sent, failed or unknown.
	 */
	private static function result_label( string $status ): string {
		$labels = array(
			'sent'   => __( 'Sent', 'performant-email-log' ),
			'failed' => __( 'Failed', 'performant-email-log' ),
		);
		return $labels[ $status ] ?? __( 'No result', 'performant-email-log' );
	}

	/**
	 * The label of an origin.
	 *
	 * @param string $origin site, test, resend or alert.
	 */
	private static function origin_label( string $origin ): string {
		$labels = array(
			'test'   => __( 'Test email', 'performant-email-log' ),
			'resend' => __( 'Sent again', 'performant-email-log' ),
			'alert'  => __( 'Failure alert', 'performant-email-log' ),
		);
		return $labels[ $origin ] ?? __( 'This site', 'performant-email-log' );
	}

	/**
	 * The label of a body_state.
	 *
	 * @param string $state off, skipped, cut, stored or removed.
	 */
	private static function state_label( string $state ): string {
		$labels = array(
			'skipped' => __( 'Not stored: a password email, or excluded by code', 'performant-email-log' ),
			'cut'     => __( 'Stored in part (the first 100 KB)', 'performant-email-log' ),
			'stored'  => __( 'Stored', 'performant-email-log' ),
			'removed' => __( 'Deleted', 'performant-email-log' ),
		);
		return $labels[ $state ] ?? __( 'Not stored (Keep message content is off)', 'performant-email-log' );
	}
}
