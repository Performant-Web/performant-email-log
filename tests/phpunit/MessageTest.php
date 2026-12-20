<?php
/**
 * Message: wp_mail() arguments to a record (SPEC §8 F1).
 *
 * @package Performant\EmailLog
 */

namespace Performant\EmailLog\Tests;

use Performant\EmailLog\Message;
use WP_UnitTestCase;

/**
 * Covers Message::from_args(), limit() and columns().
 */
class MessageTest extends WP_UnitTestCase {

	public function test_the_f1_example() {
		$record = Message::from_args(
			array(
				'to'          => 'Ann Lee <Ann@Lab.test>, bob@lab.test',
				'subject'     => 'Hi',
				'headers'     => array( 'Cc: Cy <cy@lab.test>', 'bcc: dee@lab.test' ),
				'attachments' => array( '/tmp/invoice-1001.pdf' ),
			)
		);
		$this->assertSame( array( 'ann@lab.test', 'bob@lab.test' ), $record['recipients']['to'] );
		$this->assertSame( array( 'cy@lab.test' ), $record['recipients']['cc'] );
		$this->assertSame( array( 'dee@lab.test' ), $record['recipients']['bcc'] );
		$this->assertSame( array( 'invoice-1001.pdf' ), $record['attachments'] );
		$this->assertNull( $record['from_email'] );
		$this->assertSame( 'text/plain', $record['content_type'] );

		$columns = Message::columns( $record );
		$this->assertSame( ' ann@lab.test bob@lab.test cy@lab.test dee@lab.test ', $columns['addresses'] );
		$this->assertSame( '["invoice-1001.pdf"]', $columns['attachments'] );
		foreach ( array( 'Ann Lee', 'Cy', '/tmp/' ) as $needle ) {
			$this->assertStringNotContainsString( $needle, implode( ' ', array_map( 'strval', $columns ) ) );
		}
	}

	public function test_sixty_addresses_give_fifty_and_more() {
		$to = array();
		for ( $i = 1; $i <= 60; $i++ ) {
			$to[] = "u$i@lab.test";
		}
		$record = Message::from_args( array( 'to' => $to ) );
		$this->assertCount( 50, $record['recipients']['to'] );
		$this->assertSame( 10, $record['recipients']['more'] );
	}

	public function test_an_empty_recipient_is_one_empty_entry() {
		$record = Message::from_args( array( 'to' => array( '' ) ) );
		$this->assertSame( array( '' ), $record['recipients']['to'] );
	}

	public function test_long_subject_with_emoji_is_cut_by_characters() {
		$subject = str_repeat( "a\u{1F600}", 150 );
		$record  = Message::from_args( array( 'subject' => $subject ) );
		$this->assertSame( 255, mb_strlen( $record['subject'], 'UTF-8' ) );
		$this->assertSame( mb_substr( $subject, 0, 255, 'UTF-8' ), $record['subject'] );
		$this->assertTrue( mb_check_encoding( $record['subject'], 'UTF-8' ) );
	}

	public function test_headers_as_one_string() {
		$record = Message::from_args( array( 'headers' => "Cc: a@lab.test\r\nBcc: b@lab.test\nX-Other: 1" ) );
		$this->assertSame( array( 'a@lab.test' ), $record['recipients']['cc'] );
		$this->assertSame( array( 'b@lab.test' ), $record['recipients']['bcc'] );
	}

	public function test_a_cc_line_with_three_addresses() {
		$record = Message::from_args( array( 'headers' => array( 'Cc: a@lab.test, B <b@lab.test>, c@lab.test' ) ) );
		$this->assertSame( array( 'a@lab.test', 'b@lab.test', 'c@lab.test' ), $record['recipients']['cc'] );
	}

	public function test_addresses_are_lower_cased() {
		$record = Message::from_args( array( 'to' => 'ANN@LAB.TEST' ) );
		$this->assertSame( array( 'ann@lab.test' ), $record['recipients']['to'] );
	}

	public function test_an_entry_without_an_address_is_kept_as_given() {
		$record = Message::from_args( array( 'to' => ' Not An Address ' ) );
		$this->assertSame( array( 'Not An Address' ), $record['recipients']['to'] );
	}

	public function test_embeds_missing_and_present() {
		$this->assertSame( array(), Message::from_args( array() )['attachments'] );
		$record = Message::from_args(
			array(
				'attachments' => "/a/one.pdf\n/b/two.pdf",
				'embeds'      => array( '/c/logo.png' ),
			)
		);
		$this->assertSame( array( 'one.pdf', 'two.pdf', 'logo.png' ), $record['attachments'] );
		$this->assertNull( Message::columns( Message::from_args( array() ) )['attachments'] );
	}

	public function test_attachment_names_are_limited() {
		$files = array();
		for ( $i = 0; $i < 25; $i++ ) {
			$files[] = '/x/' . str_repeat( 'n', 150 ) . $i;
		}
		$record = Message::from_args( array( 'attachments' => $files ) );
		$this->assertCount( 20, $record['attachments'] );
		$this->assertSame( 100, strlen( $record['attachments'][0] ) );
	}

	public function test_from_and_content_type() {
		$record = Message::from_args(
			array( 'headers' => array( 'From: Shop <Shop@Lab.test>', 'Content-Type: text/html; charset=UTF-8' ) )
		);
		$this->assertSame( 'shop@lab.test', $record['from_email'] );
		$this->assertSame( 'text/html', $record['content_type'] );
	}

	public function test_from_without_an_address_is_null() {
		foreach ( array( 'From: Shop', 'From: Shop <not-an-email>' ) as $header ) {
			$this->assertNull( Message::from_args( array( 'headers' => array( $header ) ) )['from_email'], $header );
		}
	}

	public function test_from_as_a_bare_address() {
		$record = Message::from_args( array( 'headers' => array( 'From: shop@lab.test' ) ) );
		$this->assertSame( 'shop@lab.test', $record['from_email'] );
	}

	public function test_addresses_with_no_usable_entry_is_one_space() {
		$record  = Message::from_args( array( 'to' => array( '' ) ) );
		$columns = Message::columns( $record );
		$this->assertSame( ' ', $columns['addresses'] );
		$this->assertStringContainsString( '"to":[""]', $columns['recipients'] );
	}

	public function test_empty_entries_are_left_out_of_addresses() {
		$columns = Message::columns( Message::from_args( array( 'to' => array( '', 'ann@lab.test' ) ) ) );
		$this->assertSame( ' ann@lab.test ', $columns['addresses'] );
	}

	public function test_json_keeps_slashes_unescaped() {
		$record  = Message::from_args(
			array(
				'to'          => 'a/b@lab.test',
				'attachments' => 'x/y.pdf',
			)
		);
		$columns = Message::columns( $record );
		$this->assertStringContainsString( 'a/b@lab.test', $columns['recipients'] );
		$this->assertStringNotContainsString( '\\/', $columns['recipients'] );
		$this->assertSame( '["y.pdf"]', $columns['attachments'] );
	}

	public function test_limit_cuts_a_filtered_record() {
		$to = array();
		for ( $i = 1; $i <= 55; $i++ ) {
			$to[] = "u$i@lab.test";
		}
		$record = Message::limit(
			array(
				'recipients'  => array(
					'to'  => $to,
					'cc'  => array( 'c@lab.test' ),
					'bcc' => array(),
				),
				'subject'     => str_repeat( 'é', 300 ),
				'attachments' => array(),
				'source'      => str_repeat( 's', 150 ),
			)
		);
		$this->assertCount( 50, $record['recipients']['to'] );
		$this->assertSame( array(), $record['recipients']['cc'] );
		$this->assertSame( 6, $record['recipients']['more'] );
		$this->assertSame( 255, mb_strlen( $record['subject'], 'UTF-8' ) );
		$this->assertSame( 100, strlen( $record['source'] ) );
	}

	public function test_json_is_unescaped() {
		$record  = Message::from_args(
			array(
				'to'          => 'zoë@lab.test',
				'attachments' => array( '/a/é/b/ü.pdf' ),
			)
		);
		$columns = Message::columns(
			$record + array(
				'source' => 'plugin/x',
				'origin' => 'o',
			)
		);
		$this->assertStringContainsString( 'zoë@lab.test', $columns['recipients'] );
		$this->assertSame( '["ü.pdf"]', $columns['attachments'] );
		$this->assertSame( 'plugin/x', $columns['source'] );
	}
}
