<?php
/**
 * The first-visit card on the Log tab (SPEC §8 F7, F3).
 *
 * @package Performant\EmailLog
 */

namespace Performant\EmailLog\Tests;

use Performant\EmailLog\Admin\Screen;
use WP_UnitTestCase;

/**
 * Covers the card in Screen::log_tab().
 */
class CardTest extends WP_UnitTestCase {

	public function set_up() {
		parent::set_up();
		delete_option( 'perfmail_settings' );
		wp_set_current_user(
			self::factory()->user->create(
				array(
					'role'       => 'administrator',
					'user_email' => 'owner@lab.test',
				)
			)
		);
	}

	public function tear_down() {
		delete_option( 'perfmail_settings' );
		parent::tear_down();
	}

	private function log_tab(): string {
		$_GET['tab'] = 'log';
		ob_start();
		Screen::render();
		$html = (string) ob_get_clean();
		unset( $_GET['tab'] );
		return $html;
	}

	public function test_a_fresh_install_shows_the_card_with_both_boxes_unticked(): void {
		$html = $this->log_tab();
		$this->assertStringContainsString( 'id="perfmail-card"', $html );
		$this->assertStringContainsString( 'Keep message content, so you can read an email and send it again', $html );
		$this->assertStringContainsString( 'Email me when an email fails', $html );
		$this->assertStringContainsString( 'If the site can&#039;t send any email, this alert can&#039;t arrive either. This screen still shows the failures.', $html );
		$this->assertStringContainsString( 'Password emails are never stored.', $html );
		$this->assertSame( 1, preg_match( '/<input type="checkbox" id="perfmail-card-store-bodies"[^>]*>/', $html, $store ) );
		$this->assertSame( 1, preg_match( '/<input type="checkbox" id="perfmail-card-alert-email"[^>]*>/', $html, $alert ) );
		$this->assertStringNotContainsString( 'checked', $store[0] . $alert[0] );
		$this->assertSame( 1, preg_match( '/<input type="email" id="perfmail-card-alert-address"[^>]*>/', $html, $address ) );
		$this->assertStringContainsString( 'value="owner@lab.test"', $address[0] );
		$this->assertLessThan( strpos( $html, 'id="perfmail-test"' ), strpos( $html, 'id="perfmail-card"' ) );
	}

	public function test_the_card_is_gone_once_answered(): void {
		update_option( 'perfmail_settings', array( 'offer_done' => true ), true );
		$this->assertStringNotContainsString( 'perfmail-card', $this->log_tab() );
	}
}
