<?php
/**
 * The Log tab's list on the 40-row fixture (SPEC §8 F4, §10).
 *
 * @package Performant\EmailLog
 */

namespace Performant\EmailLog\Tests;

use Performant\EmailLog\Admin\LogTable;
use Performant\EmailLog\Admin\Screen;
use Performant\EmailLog\Lifecycle;
use Performant\EmailLog\LogQuery;

/**
 * Covers src/Admin/LogTable.php and the list queries of src/Log.php.
 */
class LogTableTest extends LabTestCase {

	/**
	 * The fixture's rows.
	 *
	 * @var array<int, array<string, mixed>>
	 */
	private array $rows;

	public function set_up() {
		parent::set_up();
		remove_filter( 'query', array( $this, '_create_temporary_tables' ) );
		remove_filter( 'query', array( $this, '_drop_temporary_tables' ) );
		$this->drop();
		Lifecycle::activate( false );
		$this->rows = require dirname( __DIR__ ) . '/fixtures/emails.php';
	}

	public function tear_down() {
		unset( $_GET['tab'] );
		$this->drop();
		parent::tear_down();
	}

	private function drop(): void {
		global $wpdb;
		$wpdb->query( 'DROP TABLE IF EXISTS ' . Lifecycle::table() ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.DirectDatabaseQuery
		delete_option( 'perfmail_db_version' );
	}

	/**
	 * Ids of the rows a filter lists, all pages.
	 *
	 * @param array<string, string> $filters The filters.
	 * @return int[]
	 */
	private function ids( array $filters ): array {
		return array_map( 'intval', array_column( LogQuery::list( $filters, 1, 100 ), 'id' ) );
	}

	/**
	 * Ids of the fixture rows a callback keeps, newest first.
	 *
	 * @param callable $keep Takes a row.
	 * @return int[]
	 */
	private function expected( callable $keep ): array {
		$rows = array_filter( $this->rows, $keep );
		usort(
			$rows,
			static fn( $a, $b ) => array( $b['created'], $b['id'] ) <=> array( $a['created'], $a['id'] )
		);
		return array_column( $rows, 'id' );
	}

	private function html( array $query = array(), int $page = 1 ): string {
		ob_start();
		( new LogTable( $query ) )->render( $page );
		return (string) ob_get_clean();
	}

	public function test_failed_filter_lists_the_seven_failed_rows_newest_first() {
		$this->assertCount( 7, $this->expected( static fn( $r ) => 'failed' === $r['status'] ) );
		$this->assertSame( $this->expected( static fn( $r ) => 'failed' === $r['status'] ), $this->ids( array( 'status' => 'failed' ) ) );
	}

	public function test_search_on_addresses_and_subject() {
		$this->assertSame( $this->expected( static fn( $r ) => str_contains( $r['addresses'], 'ann@' ) ), $this->ids( array( 's' => 'ann@' ) ) );
		$this->assertSame( $this->expected( static fn( $r ) => str_contains( strtolower( $r['subject'] ), 'invoice' ) ), $this->ids( array( 's' => 'invoice' ) ) );
		$cc = $this->ids( array( 's' => 'cc' ) );
		$this->assertSame( $this->expected( static fn( $r ) => str_contains( $r['addresses'], 'cc' ) || str_contains( strtolower( $r['subject'] ), 'cc' ) ), $cc );
		$this->assertNotEmpty( $cc );
		$this->assertLessThan( 40, count( $cc ) );
	}

	public function test_wildcards_match_literally() {
		$this->assertSame( array(), $this->ids( array( 's' => '%' ) ) );
		$this->assertSame( array(), $this->ids( array( 's' => 'ann_@' ) ) );
		$this->assertCount( 40, $this->ids( array( 's' => '' ) ) );
	}

	/**
	 * A stored `%` or `_` is a character to find, so each search lists only the row that holds it.
	 */
	public function test_a_stored_percent_or_underscore_is_found_by_a_search() {
		global $wpdb;
		$base = $this->rows[0];
		unset( $base['id'] );
		$percent_row = array_merge(
			$base,
			array(
				'subject'   => '50% off',
				'addresses' => 'sale@lab.test',
			)
		);
		$wpdb->insert( Lifecycle::table(), $percent_row ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$percent = (int) $wpdb->insert_id;

		$under_row = array_merge(
			$base,
			array(
				'subject'   => 'Hi',
				'addresses' => ' ann_x@lab.test ',
			)
		);
		$wpdb->insert( Lifecycle::table(), $under_row ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$underscore = (int) $wpdb->insert_id;
		$this->assertSame( array( $percent ), $this->ids( array( 's' => '%' ) ) );
		$this->assertSame( array( $underscore ), $this->ids( array( 's' => 'ann_x@' ) ) );
		$this->assertSame( array(), $this->ids( array( 's' => 'ann_@' ) ) );
	}

	public function test_hostile_filters_are_ignored(): void {
		$query = array(
			'status' => '<script>',
			'from'   => 'yesterday',
			'to'     => '2026-02-30',
			's'      => array( 'x' ),
		);
		$html  = $this->html( $query );
		$this->assertSame( 40, substr_count( $html, 'class="perfmail-delete' ) );
		$this->assertStringNotContainsString( '<script>', $html );
		$this->assertSame( 40, substr_count( $this->html( array( 'status' => array( 'sent' ) ) ), 'class="perfmail-delete' ) );
	}

	public function test_markup_in_a_subject_or_address_is_printed_as_text_and_the_search_box_is_escaped(): void {
		global $wpdb;
		$base = $this->rows[0];
		unset( $base['id'] );
		$wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			Lifecycle::table(),
			array_merge(
				$base,
				array(
					'subject'    => '<script>alert(1)</script>',
					'recipients' => wp_json_encode( array( 'to' => array( '<b>x</b> <ann@lab.test>' ) ) ),
					'addresses'  => ' ann@lab.test ',
				)
			)
		);
		$html = $this->html( array( 's' => '"><script>alert(2)</script>' ) );
		$this->assertStringNotContainsString( '<script>', $html );
		$this->assertStringContainsString( 'value="&quot;&gt;&lt;script&gt;', $html );

		$html = $this->html();
		$this->assertStringContainsString( '&lt;script&gt;alert(1)&lt;/script&gt;', $html );
		$this->assertStringNotContainsString( '<script>', $html );
		$this->assertStringNotContainsString( '<b>x</b>', $html );
		$this->assertStringContainsString( '&lt;b&gt;x&lt;/b&gt;', $html );
	}

	public function test_a_day_in_the_site_time_zone() {
		update_option( 'timezone_string', 'Pacific/Auckland' );
		$zone = wp_timezone();
		$day  = ( new \DateTimeImmutable( $this->rows[10]['created'], new \DateTimeZone( 'UTC' ) ) )->setTimezone( $zone )->format( 'Y-m-d' );
		$want = $this->expected(
			static fn( $r ) => ( new \DateTimeImmutable( $r['created'], new \DateTimeZone( 'UTC' ) ) )->setTimezone( $zone )->format( 'Y-m-d' ) === $day
		);
		$this->assertNotEmpty( $want );
		$this->assertLessThan( 40, count( $want ) );
		$range = array(
			'from' => $day,
			'to'   => $day,
		);
		$this->assertSame( $want, $this->ids( $range ) );
	}

	public function test_paging() {
		$this->assertSame( 40, LogQuery::count( array() ) );
		$this->assertCount( 40, LogQuery::list( array(), 1, 50 ) );
		global $wpdb;
		for ( $i = 0; $i < 20; $i++ ) {
			$wpdb->insert( Lifecycle::table(), array_diff_key( $this->rows[0], array( 'id' => 1 ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		}
		$this->assertCount( 50, LogQuery::list( array(), 1, 50 ) );
		$this->assertCount( 10, LogQuery::list( array(), 2, 50 ) );
	}

	public function test_the_three_states() {
		$this->assertStringContainsString( 'No emails match.', $this->html( array( 's' => 'zzz-none' ) ) );
		$this->assertStringContainsString( 'Clear filters', $this->html( array( 's' => 'zzz-none' ) ) );
		$this->drop_rows();
		$this->assertStringContainsString( 'No email logged yet.', $this->html() );
		$this->assertStringNotContainsString( '<table', $this->html() );
	}

	/**
	 * The third state: the table is missing and cannot be made, so the header's error shows and no list or filters render.
	 */
	public function test_a_table_that_cannot_be_made_shows_the_error_and_no_list() {
		global $wpdb;
		$this->enable_lab( 'Perfmail_Lab_Nocreate' );
		$suppress = $wpdb->suppress_errors( true );
		$this->drop();
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$_GET['tab'] = 'log';
		ob_start();
		Screen::render();
		$html = (string) ob_get_clean();
		$wpdb->suppress_errors( $suppress );
		$this->assertStringContainsString( 'notice-error', $html );
		$this->assertStringContainsString( 'table could not be created:', $html );
		$this->assertStringNotContainsString( '<table', $html );
		$this->assertStringNotContainsString( 'id="perfmail-status"', $html );
		$this->assertStringNotContainsString( 'No email logged yet.', $html );
	}

	public function test_subject_is_the_primary_column() {
		$table  = new LogTable( array() );
		$method = perfmail_accessible( new \ReflectionMethod( $table, 'get_primary_column_name' ) );
		$this->assertSame( 'subject', $method->invoke( $table ) );
		$this->assertSame( array( 'cb', 'time', 'to', 'subject', 'result', 'source' ), array_keys( $table->get_columns() ) );
	}

	/**
	 * The row actions belong to the subject cell (the phone's primary column), never to the time cell.
	 */
	public function test_row_actions_sit_in_the_subject_cell_not_the_time_cell() {
		$item = LogQuery::list( array(), 1, 1 )[0];
		ob_start();
		( new LogTable( array() ) )->single_row( $item );
		$row = (string) ob_get_clean();
		// Core renders the primary column as a <th scope="row"> from WordPress 6.9, and as a <td> before that; the others are <td>.
		$this->assertSame( 1, preg_match( '/<(th|td)[^>]*\bcolumn-subject\b[^>]*>(.*?)<\/\1>/s', $row, $subject ) );
		$this->assertSame( 1, preg_match( '/<td[^>]*\bcolumn-time\b[^>]*>(.*?)<\/td>/s', $row, $time ) );
		$this->assertStringContainsString( 'row-actions', $subject[2] );
		$this->assertStringNotContainsString( 'row-actions', $time[1] );
	}

	/**
	 * The Time cell is UTC in the database and the site's time zone on screen.
	 */
	public function test_the_time_cell_shows_the_created_time_in_the_site_zone() {
		update_option( 'timezone_string', 'Europe/Berlin' );
		$table = new LogTable( array() );
		$this->assertSame( '2026-12-20 11:00:00', $table->column_default( array( 'created' => '2026-12-20 10:00:00' ), 'time' ) );
	}

	public function test_capability_is_filterable() {
		$this->assertSame( 'manage_options', Screen::capability() );
		add_filter( 'perfmail_capability', static fn() => 'edit_posts' );
		$this->assertSame( 'edit_posts', Screen::capability() );
	}

	public function test_rendering_the_list_makes_few_queries() {
		global $wpdb;
		$before = $wpdb->num_queries;
		$html   = $this->html();
		$this->assertLessThanOrEqual( 8, $wpdb->num_queries - $before );
		$this->assertSame( 40, substr_count( $html, '<tr' ) - 2 );
	}

	/**
	 * The export link's query arguments, or null when there is no link.
	 *
	 * @param string $html The rendered list.
	 * @return array<string, string>|null
	 */
	private function export_args( string $html ): ?array {
		if ( ! preg_match( '/<a class="button" href="([^"]*perfmail_export[^"]*)">([^<]*)</', $html, $m ) ) {
			return null;
		}
		$url = html_entity_decode( $m[1] );
		parse_str( (string) wp_parse_url( $url, PHP_URL_QUERY ), $args );
		$args['_text'] = $m[2];
		return $args;
	}

	public function test_the_export_link_carries_only_the_active_filters_and_a_nonce() {
		$args = $this->export_args( $this->html( array( 'status' => 'failed' ) ) );
		$this->assertNotNull( $args );
		$this->assertSame( 'perfmail_export', $args['action'] );
		$this->assertSame( 'failed', $args['status'] );
		$this->assertNotFalse( wp_verify_nonce( $args['_wpnonce'], 'perfmail_export' ) );
		$this->assertSame( array( 'action', 'status', '_wpnonce', '_text' ), array_keys( $args ) );
		$this->assertSame( 'Export to CSV', $args['_text'] );
	}

	public function test_no_export_link_without_rows_or_matches() {
		$this->assertNull( $this->export_args( $this->html( array( 's' => 'zzz-none' ) ) ) );
		$this->drop_rows();
		$this->assertNull( $this->export_args( $this->html() ) );
	}

	public function test_over_10000_rows_the_link_says_so() {
		global $wpdb;
		$row = array_diff_key( $this->rows[0], array( 'id' => 1 ) );
		$wpdb->query( 'DELETE FROM ' . Lifecycle::table() ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.DirectDatabaseQuery
		$cols = '`' . implode( '`,`', array_keys( $row ) ) . '`';
		$vals = $wpdb->prepare( '(' . implode( ',', array_fill( 0, count( $row ), '%s' ) ) . ')', array_values( $row ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.PreparedSQLPlaceholders
		$wpdb->query( 'INSERT INTO ' . Lifecycle::table() . ' (' . $cols . ') VALUES ' . implode( ',', array_fill( 0, 10005, $vals ) ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.DirectDatabaseQuery
		$html = $this->html();
		$this->assertSame( 'Export the newest 10,000 to CSV', $this->export_args( $html )['_text'] );
		$this->assertStringContainsString( 'The file holds the newest 10,000 of 10,005. Narrow the dates to get the rest.', $html );
	}

	public function test_the_export_link_adds_no_query() {
		global $wpdb;
		$before = $wpdb->num_queries;
		$this->html();
		$with = $wpdb->num_queries - $before;
		$this->assertLessThanOrEqual( 8, $with );
		$before = $wpdb->num_queries;
		$this->html( array( 's' => 'zzz-none' ) );
		$this->assertLessThanOrEqual( $with, $wpdb->num_queries - $before );
	}

	private function drop_rows(): void {
		global $wpdb;
		$wpdb->query( 'DELETE FROM ' . Lifecycle::table() ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.DirectDatabaseQuery
	}

	/**
	 * The phone-width rule Screen::enqueue() adds to the list's stylesheet, as one string.
	 */
	private function list_style(): string {
		return implode( "\n", (array) wp_styles()->get_data( 'list-tables', 'after' ) );
	}

	public function test_our_screen_adds_the_phone_width_rule_to_the_list_style() {
		Screen::enqueue( 'tools_page_' . Screen::SLUG );
		$css = $this->list_style();
		$this->assertStringContainsString( '@media screen and (max-width: 782px)', $css );
		$this->assertStringContainsString( 'td.column-time', $css );
		$this->assertStringContainsString( 'td.column-to', $css );
	}

	public function test_other_screens_get_no_phone_width_rule() {
		global $wp_styles;
		$wp_styles = null; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Fresh stylesheet registry for this test only.
		Screen::enqueue( 'index.php' );
		$this->assertSame( '', $this->list_style() );
		$wp_styles = null; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Reset for later tests.
	}
}
