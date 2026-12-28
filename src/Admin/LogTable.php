<?php
/**
 * The Log tab's list, filters and search (SPEC §8 F4).
 *
 * @package Performant\EmailLog
 */

namespace Performant\EmailLog\Admin;

use Performant\EmailLog\Causes;
use Performant\EmailLog\Export;
use Performant\EmailLog\LogQuery;
use Performant\EmailLog\Resend;
use Performant\EmailLog\Source;
use Performant\EmailLog\Status;

defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'WP_List_Table' ) ) {
	require_once ABSPATH . 'wp-admin/includes/class-wp-list-table.php';
}

/**
 * WordPress's own list table; 50 a page, newest first, no column sorting.
 */
final class LogTable extends \WP_List_Table {

	public const PER_PAGE = 50;

	/**
	 * The filters from the address, as LogQuery::list() takes them.
	 *
	 * @var array<string, string>
	 */
	private array $filters;

	/**
	 * Set up the list.
	 *
	 * @param array<string, mixed>|null $query The GET parameters; the request's own by default.
	 */
	public function __construct( ?array $query = null ) {
		parent::__construct(
			array(
				'singular' => 'email',
				'plural'   => 'emails',
				'ajax'     => false,
			)
		);
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- A read-only list; every value is checked below.
		$query         = wp_unslash( $query ?? $_GET );
		$status        = $query['status'] ?? '';
		$text          = $query['s'] ?? '';
		$this->filters = array(
			'status' => in_array( $status, array( 'sent', 'failed', 'unknown' ), true ) ? $status : '',
			'from'   => self::date( $query['from'] ?? '' ),
			'to'     => self::date( $query['to'] ?? '' ),
			's'      => is_string( $text ) ? trim( $text ) : '',
		);
		// No Screen Options, so no column is ever hidden by a stored preference; no column sorting.
		$this->_column_headers = array( $this->get_columns(), array(), array(), 'subject' );
	}

	/**
	 * A Y-m-d date, or an empty string.
	 *
	 * @param mixed $value The raw value.
	 */
	private static function date( $value ): string {
		$value = is_string( $value ) ? $value : '';
		$date  = \DateTimeImmutable::createFromFormat( '!Y-m-d', $value );
		return $date && $date->format( 'Y-m-d' ) === $value ? $value : '';
	}

	/**
	 * Print the filters (when there is anything to filter) and the list, or the empty state.
	 *
	 * @param int|null $page The page; the request's `paged` by default.
	 */
	public function render( ?int $page = null ): void {
		$active = array_filter( $this->filters );
		$total  = LogQuery::count( $this->filters );
		if ( 0 === $total && ! $active && ! LogQuery::has_rows() ) {
			echo '<p>' . esc_html( Status::empty_state() ) . '</p>';
			return;
		}
		$page = $page ?? $this->get_pagenum();
		$this->set_pagination_args(
			array(
				'total_items' => $total,
				'per_page'    => self::PER_PAGE,
			)
		);
		$this->items = LogQuery::list( $this->filters, $page, self::PER_PAGE );
		$this->filter_form( (bool) $active, $total );
		echo '<form method="post" id="perfmail-list">';
		$this->display();
		echo '</form>';
	}

	/**
	 * The filter and search form (a GET form, so the filters stay in the address).
	 *
	 * @param bool $active Whether any filter is set.
	 * @param int  $total  How many emails match the filters.
	 */
	private function filter_form( bool $active, int $total ): void {
		$states = array(
			''        => __( 'All results', 'performant-email-log' ),
			'sent'    => __( 'Sent', 'performant-email-log' ),
			'failed'  => __( 'Failed', 'performant-email-log' ),
			'unknown' => __( 'No result', 'performant-email-log' ),
		);
		echo '<form method="get" class="perfmail-filters"><input type="hidden" name="page" value="' . esc_attr( Screen::SLUG ) . '"><input type="hidden" name="tab" value="log">';
		echo '<label for="perfmail-status" class="screen-reader-text">' . esc_html__( 'Result', 'performant-email-log' ) . '</label><select name="status" id="perfmail-status">';
		foreach ( $states as $value => $label ) {
			printf( '<option value="%s"%s>%s</option>', esc_attr( $value ), selected( $this->filters['status'], $value, false ), esc_html( $label ) );
		}
		echo '</select> ';
		echo '<label for="perfmail-from">' . esc_html__( 'From', 'performant-email-log' ) . '</label> <input type="date" name="from" id="perfmail-from" value="' . esc_attr( $this->filters['from'] ) . '"> ';
		echo '<label for="perfmail-to">' . esc_html__( 'To', 'performant-email-log' ) . '</label> <input type="date" name="to" id="perfmail-to" value="' . esc_attr( $this->filters['to'] ) . '"> ';
		echo '<label for="perfmail-s" class="screen-reader-text">' . esc_html__( 'Search recipients and subject', 'performant-email-log' ) . '</label><input type="search" name="s" id="perfmail-s" value="' . esc_attr( $this->filters['s'] ) . '"> ';
		echo '<input type="submit" class="button" value="' . esc_attr__( 'Filter', 'performant-email-log' ) . '">';
		if ( $active ) {
			echo ' <a href="' . esc_url( Screen::url( 'log' ) ) . '">' . esc_html__( 'Clear filters', 'performant-email-log' ) . '</a>';
		}
		if ( $total > 0 ) {
			echo ' ' . $this->export_link( $total ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in export_link().
		}
		echo '</form>';
		if ( $total > Export::MAX_ROWS ) {
			printf(
				'<p class="description">%s</p>',
				esc_html(
					sprintf(
						/* translators: 1: 10,000, 2: the number of matching emails. */
						__( 'The file holds the newest %1$s of %2$s. Narrow the dates to get the rest.', 'performant-email-log' ),
						number_format_i18n( Export::MAX_ROWS ),
						number_format_i18n( $total )
					)
				)
			);
		}
	}

	/**
	 * The Export to CSV button: a nonce link carrying only the active filters.
	 *
	 * @param int $total How many emails match the filters.
	 */
	private function export_link( int $total ): string {
		$url = wp_nonce_url(
			add_query_arg( array_map( 'rawurlencode', array_filter( $this->filters ) ), admin_url( 'admin-post.php?action=perfmail_export' ) ),
			'perfmail_export'
		);
		$max = number_format_i18n( Export::MAX_ROWS );
		/* translators: %s: 10,000. */
		$text = $total > Export::MAX_ROWS ? sprintf( __( 'Export the newest %s to CSV', 'performant-email-log' ), $max ) : __( 'Export to CSV', 'performant-email-log' );
		return '<a class="button" href="' . esc_url( $url ) . '">' . esc_html( $text ) . '</a>';
	}

	/**
	 * The columns.
	 *
	 * @return array<string, string>
	 */
	public function get_columns() {
		return array(
			'cb'      => '<input type="checkbox">',
			'time'    => __( 'Time', 'performant-email-log' ),
			'to'      => __( 'To', 'performant-email-log' ),
			'subject' => __( 'Subject', 'performant-email-log' ),
			'result'  => __( 'Result', 'performant-email-log' ),
			'source'  => __( 'Source', 'performant-email-log' ),
		);
	}

	/**
	 * The primary column: what a phone's collapsed row keeps, and where the row actions sit.
	 */
	protected function get_default_primary_column_name() {
		return 'subject';
	}

	/**
	 * The bulk actions; the script runs them (without JavaScript they do nothing).
	 *
	 * @return array<string, string>
	 */
	protected function get_bulk_actions() {
		return array( 'delete' => __( 'Delete', 'performant-email-log' ) );
	}

	/**
	 * The row's checkbox.
	 *
	 * @param array<string, string> $item The row.
	 */
	protected function column_cb( $item ): string {
		$id = esc_attr( $item['id'] );
		// A label per row, as core's own list tables have: a screen reader says which email a box is for.
		return '<label class="screen-reader-text" for="perfmail-cb-' . $id . '">' . esc_html__( 'Select this email', 'performant-email-log' ) . '</label>'
			. '<input type="checkbox" id="perfmail-cb-' . $id . '" name="ids[]" value="' . $id . '">';
	}

	/**
	 * The subject cell, with the row actions under it. Subject is the primary column so a phone's collapsed row shows it.
	 *
	 * @param array<string, string> $item The row.
	 */
	protected function column_subject( $item ): string {
		$delete  = '<a href="#" class="perfmail-delete submitdelete" data-id="' . esc_attr( $item['id'] ) . '">' . esc_html__( 'Delete', 'performant-email-log' ) . '</a>';
		$view    = '<a href="' . esc_url( EmailView::url( (int) $item['id'] ) ) . '">' . esc_html__( 'View', 'performant-email-log' ) . '</a>';
		$actions = array( 'view' => $view );
		if ( null === Resend::refusal( $item ) ) {
			$recipients        = json_decode( $item['recipients'], true );
			$actions['resend'] = EmailView::resend_link( (int) $item['id'], is_array( $recipients ) ? $recipients : array() );
		}
		$actions['delete'] = $delete;
		return $this->column_default( $item, 'subject' ) . $this->row_actions( $actions );
	}

	/**
	 * The text when no row matches.
	 */
	public function no_items(): void {
		echo esc_html__( 'No emails match.', 'performant-email-log' ) . ' <a href="' . esc_url( Screen::url( 'log' ) ) . '">' . esc_html__( 'Clear filters', 'performant-email-log' ) . '</a>';
	}

	/**
	 * One cell; every value is escaped as text.
	 *
	 * @param array<string, string> $item        The row.
	 * @param string                $column_name The column.
	 */
	public function column_default( $item, $column_name ): string {
		switch ( $column_name ) {
			case 'time':
				$time = strtotime( $item['created'] . ' UTC' );
				return esc_html( (string) wp_date( 'Y-m-d H:i:s', false === $time ? null : $time ) );
			case 'to':
				return esc_html( self::first_recipient( $item['recipients'] ) );
			case 'subject':
				return '<a href="' . esc_url( EmailView::url( (int) $item['id'] ) ) . '">' . esc_html( $item['subject'] ) . '</a>';
			case 'result':
				return esc_html( self::result_text( $item ) );
			case 'source':
				return esc_html( Source::label( $item['source'] ) );
		}
		return '';
	}

	/**
	 * The first address, with "+n" for the rest.
	 *
	 * @param string $json The stored recipients.
	 */
	private static function first_recipient( string $json ): string {
		$data = json_decode( $json, true );
		$data = is_array( $data ) ? $data : array();
		$all  = array_merge( (array) ( $data['to'] ?? array() ), (array) ( $data['cc'] ?? array() ), (array) ( $data['bcc'] ?? array() ) );
		if ( ! $all ) {
			return '';
		}
		$more = count( $all ) - 1 + (int) ( $data['more'] ?? 0 );
		return (string) $all[0] . ( $more > 0 ? ' +' . $more : '' );
	}

	/**
	 * The Result cell: "Failed: <cause label>" for a failure with a cause.
	 *
	 * @param array<string, string> $item The row.
	 */
	private static function result_text( array $item ): string {
		$label = self::result_label( $item['status'] );
		if ( 'failed' !== $item['status'] || empty( $item['cause'] ) ) {
			return $label;
		}
		/* translators: 1: "Failed", 2: the label of the cause. */
		return sprintf( __( '%1$s: %2$s', 'performant-email-log' ), $label, Causes::get( $item['cause'] )['label'] );
	}

	/**
	 * The label of a stored result.
	 *
	 * @param string $status sent, failed or unknown.
	 */
	private static function result_label( string $status ): string {
		if ( 'sent' === $status ) {
			return __( 'Sent', 'performant-email-log' );
		}
		return 'failed' === $status ? __( 'Failed', 'performant-email-log' ) : __( 'No result', 'performant-email-log' );
	}
}
