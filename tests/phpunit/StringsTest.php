<?php
/**
 * Must never 9: no translated string says "delivered" (SPEC §12).
 *
 * @package Performant\EmailLog
 */

namespace Performant\EmailLog\Tests;

use WP_UnitTestCase;

/**
 * Scans the source for strings passed to a translation function.
 */
class StringsTest extends WP_UnitTestCase {

	public function test_no_translated_string_says_deliver() {
		$files = new \RecursiveIteratorIterator( new \RecursiveDirectoryIterator( dirname( __DIR__, 2 ) . '/src' ) );
		$found = 0;
		foreach ( $files as $file ) {
			if ( 'php' !== $file->getExtension() ) {
				continue;
			}
			$tokens = token_get_all( (string) file_get_contents( $file->getPathname() ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Reading our own source file.
			foreach ( $tokens as $i => $token ) {
				if ( ! is_array( $token ) || T_STRING !== $token[0] || ! in_array( $token[1], array( '__', '_e', '_n', '_x', 'esc_html__', 'esc_html_e', 'esc_attr__' ), true ) ) {
					continue;
				}
				// The function's string arguments: every string literal up to the closing parenthesis.
				for ( $j = $i + 1; isset( $tokens[ $j ] ) && ')' !== $tokens[ $j ]; $j++ ) {
					if ( is_array( $tokens[ $j ] ) && T_CONSTANT_ENCAPSED_STRING === $tokens[ $j ][0] ) {
						++$found;
						$this->assertStringNotContainsStringIgnoringCase( 'deliver', $tokens[ $j ][1], $file->getPathname() );
					}
				}
			}
		}
		$this->assertGreaterThan( 20, $found );
	}

	/**
	 * The readme is what WordPress.org shows: it must say what the plugin stores and sends (SPEC §13),
	 * and must never say an email was delivered (Must never 9).
	 */
	public function test_readme_has_privacy_and_external_services_and_never_says_deliver() {
		$readme = (string) file_get_contents( dirname( __DIR__, 2 ) . '/readme.txt' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Reading our own readme.

		$this->assertStringNotContainsStringIgnoringCase( 'deliver', $readme );
		$this->assertStringContainsString( "== Privacy ==\n", $readme );
		$this->assertStringContainsString( "== External services ==\n", $readme );
	}
}
