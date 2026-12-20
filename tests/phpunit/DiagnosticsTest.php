<?php
/**
 * The Copy diagnostics block and Site Health → Info (SPEC §8 F10, Must never 8, §10), and the screen's foot.
 *
 * @package Performant\EmailLog
 */

namespace Performant\EmailLog\Tests;

use Performant\EmailLog\Admin\Screen;
use Performant\EmailLog\Lifecycle;
use Performant\EmailLog\Status;

/**
 * Covers Status::diagnostics(), Status::site_health_info() and Screen's foot.
 */
class DiagnosticsTest extends CleanupTestCase {

	private const MARKER = 'MARKER-error-text-8c1f';

	/**
	 * The fixture's rows plus the marker row.
	 *
	 * @var array<int, array<string, mixed>>
	 */
	private array $rows;

	public function set_up() {
		parent::set_up();
		global $wpdb;
		$this->rows = require dirname( __DIR__ ) . '/fixtures/emails.php';
		$marker     = array(
			'created'    => gmdate( 'Y-m-d H:i:s', time() - 60 ),
			'status'     => 'failed',
			'origin'     => 'site',
			'recipients' => '{"to":["marker@lab.test"],"cc":[],"bcc":[]}',
			'addresses'  => ' marker@lab.test ',
			'subject'    => 'Marker subject 77',
			'source'     => 'core',
			'mailer'     => 'smtp',
			'error'      => self::MARKER,
			'cause'      => 'connect',
		);
		$wpdb->insert( Lifecycle::table(), $marker ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$this->rows[] = $marker;
		update_option(
			'perfmail_settings',
			array(
				'alert_email'   => true,
				'alert_address' => 'owner@lab.test',
				'store_bodies'  => false,
			)
		);
		update_option( 'perfmail_state', array( 'alert_error' => self::MARKER ) );
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
	}

	public function tear_down() {
		delete_option( 'perfmail_keep_data' );
		parent::tear_down();
	}

	public function test_the_block_holds_no_address_subject_or_error_text(): void {
		$block = Status::diagnostics();

		$this->assertNotEmpty( $this->rows );
		foreach ( $this->rows as $row ) {
			$this->assertStringNotContainsString( (string) $row['subject'], $block );
			foreach ( array_filter( explode( ' ', (string) $row['addresses'] ) ) as $address ) {
				$this->assertStringNotContainsString( $address, $block );
			}
			if ( ! empty( $row['error'] ) ) {
				$this->assertStringNotContainsString( (string) $row['error'], $block );
			}
		}
		$this->assertStringNotContainsString( self::MARKER, $block );
		$this->assertStringNotContainsString( 'owner@lab.test', $block );
		$this->assertStringNotContainsString( '@', $block );
	}

	public function test_the_block_holds_the_counts_and_the_switches(): void {
		$since    = gmdate( 'Y-m-d H:i:s', time() - DAY_IN_SECONDS );
		$expected = array(
			'sent'    => 0,
			'failed'  => 0,
			'unknown' => 0,
		);
		foreach ( $this->rows as $row ) {
			if ( $row['created'] >= $since ) {
				++$expected[ $row['status'] ];
			}
		}

		$block = Status::diagnostics();

		$this->assertStringContainsString( 'Rows in the log: 41', $block );
		$this->assertStringContainsString( 'Results, last 24 hours: sent=' . $expected['sent'] . ', failed=' . $expected['failed'] . ', unknown=' . $expected['unknown'], $block );
		$this->assertStringContainsString( 'Causes, last 24 hours: connect=1', $block );
		$this->assertStringContainsString( 'Keep message content: off', $block );
		$this->assertStringContainsString( 'Email me when an email fails: on', $block );
		$this->assertStringContainsString( 'Retention (days): 30', $block );
		$this->assertStringContainsString( "Newest row's mailer: smtp", $block );
		$this->assertStringContainsString( 'wp_mail() defined by: WordPress', $block );
		$this->assertStringContainsString( 'Last cleanup (UTC): never', $block );
		$this->assertStringContainsString( 'runner=wp-cron', $block );
		$this->assertStringContainsString( 'Status: amber some_failed', $block );
	}

	public function test_site_health_info_has_our_section_with_the_same_facts(): void {
		// Plugin::boot() adds the filter only under is_admin(), which the test bootstrap is not.
		add_filter( 'debug_information', array( Status::class, 'site_health_info' ) );
		$info = apply_filters( 'debug_information', array() ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WordPress's own filter.

		$this->assertArrayHasKey( 'performant-email-log', $info );
		$block = Status::diagnostics();
		foreach ( $info['performant-email-log']['fields'] as $field ) {
			$this->assertStringContainsString( $field['label'] . ': ' . $field['value'], $block );
			$this->assertArrayNotHasKey( 'private', $field );
		}
		$this->assertSame( '41', $info['performant-email-log']['fields']['rows']['value'] );
	}

	public function test_building_it_costs_five_queries_of_ours_or_fewer(): void {
		Status::diagnostics(); // Warm WordPress's own caches, as a page load would have.
		wp_cache_flush();
		$ours   = array();
		$filter = static function ( $sql ) use ( &$ours ) {
			if ( str_contains( (string) $sql, 'perfmail' ) ) {
				$ours[] = $sql;
			}
			return $sql;
		};
		add_filter( 'query', $filter );
		Status::site_health_info( array() );
		remove_filter( 'query', $filter );

		$this->assertLessThanOrEqual( 5, count( $ours ), implode( "\n", $ours ) );
	}

	public function test_the_foot_renders_on_both_tabs(): void {
		foreach ( array( 'log', 'settings' ) as $tab ) {
			$_GET['tab'] = $tab;
			ob_start();
			Screen::render();
			$html = (string) ob_get_clean();
			unset( $_GET['tab'] );

			$this->assertStringContainsString( 'id="perfmail-keep-data"', $html, $tab );
			$this->assertStringContainsString( 'Keep the log and settings when the plugin is deleted', $html, $tab );
			$this->assertStringContainsString( 'The log is then no longer emptied automatically', $html, $tab );
			$this->assertMatchesRegularExpression( '/<textarea id="perfmail-diagnostics"[^>]*readonly>Performant Email Log/', $html, $tab );
			$this->assertStringContainsString( 'Copy diagnostics', $html, $tab );
		}
	}

	public function test_the_keep_box_shows_the_saved_choice(): void {
		update_option( 'perfmail_keep_data', 1, false );
		$_GET['tab'] = 'settings';
		ob_start();
		Screen::render();
		$html = (string) ob_get_clean();
		unset( $_GET['tab'] );

		$this->assertMatchesRegularExpression( '/id="perfmail-keep-data"[^>]*checked/', $html );
	}
}
