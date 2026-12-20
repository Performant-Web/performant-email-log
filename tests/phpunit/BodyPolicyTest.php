<?php
/**
 * BodyPolicy: message content is stored only while switched on (SPEC §8 F3, Must never 2).
 *
 * @package Performant\EmailLog
 */

// phpcs:disable WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound

namespace Performant\EmailLog\Tests;

use Performant\EmailLog\BodyPolicy;
use Performant\EmailLog\Capture;
use Performant\EmailLog\Lifecycle;

/**
 * Covers src/BodyPolicy.php and its call from Capture.
 */
class BodyPolicyTest extends LabTestCase {

	/**
	 * Statements of ours seen by the query filter.
	 *
	 * @var string[]
	 */
	private array $queries = array();

	public function set_up() {
		parent::set_up();
		// CREATE/DROP TABLE commit implicitly: run without temporary-table rewriting.
		remove_filter( 'query', array( $this, '_create_temporary_tables' ) );
		remove_filter( 'query', array( $this, '_drop_temporary_tables' ) );
		$this->drop();
		Lifecycle::activate( false );
		Capture::reset();
		BodyPolicy::reset();
		delete_option( 'perfmail_settings' );
		$this->queries = array();
	}

	public function tear_down() {
		remove_filter( 'query', array( $this, 'count_query' ) );
		remove_all_filters( 'perfmail_store_body' );
		Capture::reset();
		BodyPolicy::reset();
		delete_option( 'perfmail_settings' );
		$this->drop();
		parent::tear_down();
	}

	public function count_query( $sql ) {
		if ( false !== strpos( (string) $sql, 'perfmail_log' ) ) {
			$this->queries[] = $sql;
		}
		return $sql;
	}

	private function drop(): void {
		global $wpdb;
		$wpdb->query( 'DROP TABLE IF EXISTS ' . Lifecycle::table() ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.DirectDatabaseQuery
		delete_option( 'perfmail_db_version' );
	}

	private function store( bool $on ): void {
		update_option( 'perfmail_settings', array( 'store_bodies' => $on ), true );
	}

	/**
	 * All rows, oldest first.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private function rows(): array {
		global $wpdb;
		return $wpdb->get_results( 'SELECT * FROM ' . Lifecycle::table() . ' ORDER BY id', ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.DirectDatabaseQuery
	}

	public function test_default_settings_store_nothing(): void {
		wp_mail( 'ann@lab.test', 'Hello', str_repeat( 'a', 2000 ), array( 'Reply-To: shop@lab.test' ) );
		$row = $this->rows()[0];
		$this->assertSame( 'off', $row['body_state'] );
		$this->assertNull( $row['body'] );
		$this->assertNull( $row['headers'] );
	}

	public function test_switched_on_stores_the_body_and_header_lines(): void {
		$this->store( true );
		$body = str_repeat( "Zoë's order\r\n", 150 );
		wp_mail( 'ann@lab.test', 'Hello', $body, array( 'Reply-To: shop@lab.test' ) );
		$row = $this->rows()[0];
		$this->assertSame( 'stored', $row['body_state'] );
		$this->assertSame( $body, $row['body'] );
		$this->assertSame( 'Reply-To: shop@lab.test', $row['headers'] );
	}

	public function test_header_lines_are_joined_by_line_breaks_and_none_is_null(): void {
		$this->store( true );
		$this->assertSame(
			"Reply-To: shop@lab.test\nCc: Cy <cy@lab.test>",
			BodyPolicy::columns( array( 'message' => 'x', 'headers' => array( 'Reply-To: shop@lab.test', 'Cc: Cy <cy@lab.test>' ) ) )['headers']
		);
		$columns = BodyPolicy::columns( array( 'message' => 'x', 'headers' => array() ) );
		$this->assertSame( 'stored', $columns['body_state'] );
		$this->assertNull( $columns['headers'] );
	}

	public function test_a_long_body_is_cut_to_whole_characters(): void {
		$this->store( true );
		wp_mail( 'ann@lab.test', 'Long', str_repeat( 'é', 75000 ) );
		$row = $this->rows()[0];
		$this->assertSame( 'cut', $row['body_state'] );
		$this->assertLessThanOrEqual( 102400, strlen( $row['body'] ) );
		$this->assertGreaterThan( 102300, strlen( $row['body'] ) );
		$this->assertTrue( mb_check_encoding( $row['body'], 'UTF-8' ) );
	}

	public function test_exactly_100_kb_is_stored_and_one_byte_more_is_cut(): void {
		$this->store( true );
		$this->assertSame( 'stored', BodyPolicy::columns( array( 'message' => str_repeat( 'a', 102400 ) ) )['body_state'] );
		$columns = BodyPolicy::columns( array( 'message' => str_repeat( 'a', 102401 ) ) );
		$this->assertSame( 'cut', $columns['body_state'] );
		$this->assertSame( 102400, strlen( $columns['body'] ) );
	}

	public function test_long_header_lines_are_cut_to_4000_bytes(): void {
		$this->store( true );
		$columns = BodyPolicy::columns( array( 'message' => 'x', 'headers' => array( 'X-Long: ' . str_repeat( 'b', 5000 ) ) ) );
		$this->assertSame( 'cut', $columns['body_state'] );
		$this->assertSame( 4000, strlen( $columns['headers'] ) );
		$this->assertSame( 'x', $columns['body'] );
	}

	public function test_password_reset_email_is_skipped_and_the_next_is_stored(): void {
		$this->store( true );
		$user = self::factory()->user->create_and_get( array( 'user_email' => 'fixture@lab.test' ) );
		$this->assertTrue( retrieve_password( $user->user_login ) );
		wp_mail( 'fixture@lab.test', 'Your order', 'Thanks' );

		$rows = $this->rows();
		$this->assertCount( 2, $rows );
		$this->assertSame( 'skipped', $rows[0]['body_state'] );
		$this->assertNull( $rows[0]['body'] );
		$this->assertNull( $rows[0]['headers'] );
		$this->assertSame( 'fixture@lab.test', json_decode( $rows[0]['recipients'], true )['to'][0] );
		$this->assertSame( 'stored', $rows[1]['body_state'] );
		$this->assertSame( 'Thanks', $rows[1]['body'] );
	}

	public function test_new_user_email_is_skipped(): void {
		$this->store( true );
		$user = self::factory()->user->create( array( 'user_email' => 'newbie@lab.test' ) );
		wp_new_user_notification( $user, null, 'user' );

		$rows = $this->rows();
		$this->assertCount( 1, $rows );
		$this->assertSame( 'skipped', $rows[0]['body_state'] );
		$this->assertNull( $rows[0]['body'] );
	}

	public function test_the_filter_can_skip_one_subject(): void {
		$this->store( true );
		add_filter(
			'perfmail_store_body',
			static function ( $store, $args ) {
				return 'Secret' === $args['subject'] ? false : $store;
			},
			10,
			2
		);
		wp_mail( 'ann@lab.test', 'Secret', 'code 1234' );
		wp_mail( 'ann@lab.test', 'Open', 'hello' );

		$rows = $this->rows();
		$this->assertSame( 'skipped', $rows[0]['body_state'] );
		$this->assertNull( $rows[0]['body'] );
		$this->assertSame( 'stored', $rows[1]['body_state'] );
	}

	public function test_switching_off_keeps_stored_content(): void {
		$this->store( true );
		wp_mail( 'ann@lab.test', 'One', 'b1' );
		wp_mail( 'ann@lab.test', 'Two', 'b2' );
		wp_mail( 'ann@lab.test', 'Three', 'b3' );
		$this->store( false );
		wp_mail( 'ann@lab.test', 'Four', 'b4' );

		$rows = $this->rows();
		$this->assertSame( array( 'stored', 'stored', 'stored', 'off' ), array_column( $rows, 'body_state' ) );
		$this->assertSame( array( 'b1', 'b2', 'b3', null ), array_column( $rows, 'body' ) );
	}

	public function test_storing_still_costs_two_queries(): void {
		$this->store( true );
		add_filter( 'query', array( $this, 'count_query' ) );
		wp_mail( 'ann@lab.test', 'Hello', 'Body text', array( 'Reply-To: shop@lab.test' ) );
		$ours = $this->queries;
		$this->assertCount( 2, $ours );
		$this->assertSame( 'stored', $this->rows()[0]['body_state'] );
	}

	public function test_listener_returns_the_email_unchanged(): void {
		$email = array( 'to' => 'a@lab.test', 'subject' => 'S', 'message' => 'M', 'headers' => '' );
		$this->assertSame( $email, BodyPolicy::remember( $email ) );
		$this->assertSame( 'not an array', BodyPolicy::remember( 'not an array' ) );
	}
}
