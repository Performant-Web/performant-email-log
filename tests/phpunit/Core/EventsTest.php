<?php
/**
 * The event log (CORE C6).
 *
 * @package Performant\EmailLog
 */

namespace Performant\EmailLog\Tests\Core;

use Performant\EmailLog\Core\Events;
use WP_UnitTestCase;

/**
 * Covers src/Core/Events.php.
 */
class EventsTest extends WP_UnitTestCase {

	public function tear_down() {
		Events::uninstall();
		parent::tear_down();
	}

	public function test_an_entry_older_than_30_days_is_dropped_on_the_next_write() {
		Events::record( 'old' );
		$entries            = get_option( Events::OPTION );
		$entries[0]['time'] = time() - 31 * DAY_IN_SECONDS;
		update_option( Events::OPTION, $entries, false );
		Events::record( 'cleanup', array( 'rows' => 2 ) );
		$recent = Events::recent();
		$this->assertCount( 1, $recent );
		$this->assertSame( 'cleanup', $recent[0]['type'] );
		$this->assertSame( array( 'rows' => 2 ), $recent[0]['data'] );
	}

	public function test_the_newest_1000_are_kept_in_time_order() {
		for ( $i = 1; $i <= 1005; $i++ ) {
			Events::record( 'n', array( 'i' => $i ) );
		}
		$entries = get_option( Events::OPTION );
		$this->assertCount( 1000, $entries );
		$this->assertSame( 6, $entries[0]['data']['i'] );
		$this->assertSame( 1005, $entries[999]['data']['i'] );
		$this->assertSame( 1005, Events::recent( 1 )[0]['data']['i'] );
	}

	public function test_recent_failures_newest_first() {
		for ( $i = 1; $i <= 8; $i++ ) {
			Events::failure( 'job', 'RuntimeException', array( 'i' => $i ) );
			Events::record( 'cleanup', array( 'i' => $i ) );
		}
		$failures = Events::recent( 5, 'failure' );
		$this->assertCount( 5, $failures );
		$this->assertSame( array( 8, 7, 6, 5, 4 ), array_column( array_column( $failures, 'data' ), 'i' ) );
		foreach ( $failures as $failure ) {
			$this->assertSame( 'failure', $failure['kind'] );
			$this->assertSame( 'RuntimeException', $failure['message'] );
		}
	}

	public function test_only_scalars_are_kept_in_data() {
		Events::record(
			'x',
			array(
				'rows' => 1,
				'list' => array( 'a@example.com' ),
			)
		);
		$this->assertSame( array( 'rows' => 1 ), Events::recent( 1 )[0]['data'] );
	}

	public function test_the_option_is_not_autoloaded() {
		global $wpdb;
		Events::record( 'x' );
		$autoload = $wpdb->get_var( $wpdb->prepare( "SELECT autoload FROM {$wpdb->options} WHERE option_name = %s", Events::OPTION ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$this->assertContains( $autoload, array( 'no', 'off' ) );
	}
}
