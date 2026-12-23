<?php
/**
 * The personal-data exporter, eraser and policy text (SPEC §8 F9).
 *
 * @package Performant\EmailLog
 */

namespace Performant\EmailLog\Tests;

use Performant\EmailLog\Core\Events;
use Performant\EmailLog\Lifecycle;
use Performant\EmailLog\Log;
use Performant\EmailLog\LogQuery;
use Performant\EmailLog\Privacy;

/**
 * Covers src/Privacy.php, LogQuery::matching() and LogQuery::matching_ids().
 */
class PrivacyTest extends CleanupTestCase {

	/**
	 * Log one row.
	 *
	 * @param array<string, string[]> $recipients to, cc, bcc.
	 * @param string|null             $body       Stored body, or null for none.
	 * @return int The row id.
	 */
	private function row( array $recipients, ?string $body = null ): int {
		global $wpdb;
		$recipients += array(
			'to'  => array(),
			'cc'  => array(),
			'bcc' => array(),
		);
		$all         = array_merge( $recipients['to'], $recipients['cc'], $recipients['bcc'] );
		$id          = (int) Log::insert(
			array(
				'recipients' => (string) wp_json_encode( $recipients ),
				'addresses'  => ' ' . implode( ' ', $all ) . ' ',
				'subject'    => 'Order for ' . $all[0],
				'source'     => 'core',
				'origin'     => 'site',
			)
		);
		Log::set_result( $id, array( 'status' => 'sent' ) );
		if ( null !== $body ) {
			$wpdb->query( $wpdb->prepare( 'UPDATE %i SET body = %s, headers = %s, body_state = %s WHERE id = %d', Lifecycle::table(), $body, 'Reply-To: shop@lab.test', 'stored', $id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		}
		return $id;
	}

	/** The four rows of F9's criteria. */
	private function four_rows(): array {
		return array(
			$this->row( array( 'to' => array( 'ann@lab.test' ) ), 'Hello Ann' ),
			$this->row( array( 'to' => array( 'ann@lab.test', 'bob@lab.test' ) ), 'Hello both' ),
			$this->row(
				array(
					'to' => array( 'bob@lab.test' ),
					'cc' => array( 'ann@lab.test' ),
				)
			),
			$this->row( array( 'to' => array( 'joann@lab.test' ) ), 'Hello Jo' ),
		);
	}

	/**
	 * An item's data as name => value.
	 *
	 * @param array<string, mixed> $item Export item.
	 * @return array<string, string>
	 */
	private function fields( array $item ): array {
		return array_column( $item['data'], 'value', 'name' );
	}

	private function erase_events(): array {
		return array_values( array_filter( Events::recent( 100, 'event' ), static fn( array $e ): bool => 'erase' === $e['type'] ) );
	}

	public function test_export_returns_the_three_matching_rows_with_body_only_for_the_sole_recipient(): void {
		$ids    = $this->four_rows();
		$result = Privacy::export( 'Ann@Lab.test', 1 );

		$this->assertTrue( $result['done'] );
		$this->assertCount( 3, $result['data'] );
		$this->assertSame( array( 'perfmail-' . $ids[0], 'perfmail-' . $ids[1], 'perfmail-' . $ids[2] ), array_column( $result['data'], 'item_id' ) );
		foreach ( $result['data'] as $item ) {
			$this->assertSame( 'performant-email-log', $item['group_id'] );
			$this->assertSame( 'Logged emails', $item['group_label'] );
			$this->assertStringNotContainsString( 'Reply-To', (string) wp_json_encode( $item ) );
			$this->assertStringNotContainsString( 'joann', (string) wp_json_encode( $item ) );
		}
		$first  = $this->fields( $result['data'][0] );
		$second = $this->fields( $result['data'][1] );
		$third  = $this->fields( $result['data'][2] );

		$this->assertSame( 'Hello Ann', $first['Message'] );
		$this->assertSame( 'Message stored; not included because it was sent to several people.', $second['Message'] );
		$this->assertArrayNotHasKey( 'Message', $third );
		$this->assertSame( array( 'To', 'To', 'Cc' ), array( $first['Sent as'], $second['Sent as'], $third['Sent as'] ) );
		$this->assertSame( 'Sent', $first['Result'] );
		$this->assertSame( 'Order for ann@lab.test', $first['Subject'] );
		$this->assertNotEmpty( $first['Time'] );
	}

	public function test_erase_deletes_every_matching_row_whole_and_records_only_the_count(): void {
		$ids    = $this->four_rows();
		$result = Privacy::erase( 'ann@lab.test', 1 );

		$this->assertSame(
			array(
				'items_removed'  => true,
				'items_retained' => false,
				'messages'       => array(),
				'done'           => true,
			),
			$result
		);
		$this->assertNull( LogQuery::get( $ids[0] ) );
		$this->assertNull( LogQuery::get( $ids[1] ) );
		$this->assertNull( LogQuery::get( $ids[2] ) );
		$this->assertNotNull( LogQuery::get( $ids[3] ) );
		$events = $this->erase_events();
		$this->assertCount( 1, $events );
		$this->assertSame( 3, $events[0]['data']['rows'] );
		$this->assertStringNotContainsString( 'ann@', (string) wp_json_encode( get_option( Events::OPTION ) ) );
	}

	public function test_an_upper_case_address_is_erased(): void {
		$this->row( array( 'to' => array( 'ann@lab.test' ) ) );
		$this->assertTrue( Privacy::erase( ' ANN@LAB.TEST ', 1 )['items_removed'] );
		$this->assertFalse( LogQuery::has_rows() );
	}

	public function test_1200_matching_rows_take_three_eraser_calls(): void {
		$this->log( 1200 );
		$done = array();
		for ( $page = 1; $page <= 3; $page++ ) {
			$result = Privacy::erase( 'ann@lab.test', $page );
			$this->assertTrue( $result['items_removed'] );
			$done[] = $result['done'];
		}
		$this->assertSame( array( false, false, true ), $done );
		$this->assertFalse( LogQuery::has_rows() );
		$this->assertSame( array( 500, 500, 200 ), array_map( static fn( array $e ): int => $e['data']['rows'], array_reverse( $this->erase_events() ) ) );
	}

	public function test_1200_matching_rows_take_three_exporter_pages_by_id(): void {
		$ids  = $this->log( 1200 );
		$seen = array();
		$done = array();
		for ( $page = 1; $page <= 3; $page++ ) {
			$result = Privacy::export( 'ann@lab.test', $page );
			$seen   = array_merge( $seen, array_column( $result['data'], 'item_id' ) );
			$done[] = $result['done'];
		}
		$this->assertSame( array( false, false, true ), $done );
		$this->assertSame( array_map( static fn( int $id ): string => 'perfmail-' . $id, $ids ), $seen );
	}

	public function test_an_address_that_matches_nothing(): void {
		$this->four_rows();
		$erase = Privacy::erase( 'nobody@lab.test', 1 );
		$this->assertFalse( $erase['items_removed'] );
		$this->assertTrue( $erase['done'] );
		$this->assertSame( array(), $this->erase_events() );

		$export = Privacy::export( 'nobody@lab.test', 1 );
		$this->assertSame( array(), $export['data'] );
		$this->assertTrue( $export['done'] );
	}

	public function test_an_invalid_address_matches_nothing_without_a_query(): void {
		global $wpdb;
		$this->four_rows();
		$before = $wpdb->num_queries;
		$this->assertSame(
			array(
				'data' => array(),
				'done' => true,
			),
			Privacy::export( '%', 1 )
		);
		$this->assertFalse( Privacy::erase( '%', 1 )['items_removed'] );
		$this->assertSame( $before, $wpdb->num_queries );
	}

	public function test_exporter_eraser_and_policy_text_are_registered(): void {
		Privacy::register();

		$exporters = apply_filters( 'wp_privacy_personal_data_exporters', array() ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WordPress's own hook.
		$erasers   = apply_filters( 'wp_privacy_personal_data_erasers', array() ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WordPress's own hook.
		$this->assertSame( 'Email Log', $exporters['performant-email-log']['exporter_friendly_name'] );
		$this->assertSame( array( Privacy::class, 'export' ), $exporters['performant-email-log']['callback'] );
		$this->assertSame( 'Email Log', $erasers['performant-email-log']['eraser_friendly_name'] );
		$this->assertSame( array( Privacy::class, 'erase' ), $erasers['performant-email-log']['callback'] );
		$this->assertNotFalse( has_action( 'admin_init', array( Privacy::class, 'add_policy_text' ) ) );

		// wp_add_privacy_policy_content() accepts text only in the admin, during admin_init.
		set_current_screen( 'tools' );
		$GLOBALS['wp_current_filter'][] = 'admin_init'; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Pretend to be inside admin_init; popped straight after.
		Privacy::add_policy_text();
		array_pop( $GLOBALS['wp_current_filter'] );
		$property = new \ReflectionProperty( \WP_Privacy_Policy_Content::class, 'policy_content' );
		$property->setAccessible( true );
		$ours = array_values( array_filter( $property->getValue(), static fn( array $p ): bool => 'Performant Email Log' === $p['plugin_name'] ) );
		$this->assertCount( 1, $ours );
		$this->assertStringContainsString( 'Keep message content', $ours[0]['policy_text'] );
		$this->assertStringContainsString( '30 days', $ours[0]['policy_text'] );
	}
}
