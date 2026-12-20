<?php
/**
 * Source: which plugin, theme or core file called wp_mail() (SPEC §8 F1).
 *
 * @package Performant\EmailLog
 */

namespace Performant\EmailLog\Tests;

use Performant\EmailLog\Source;
use WP_UnitTestCase;

/**
 * Covers Source::detect() with built traces, a real wp_mail() call, and Source::label().
 */
class SourceTest extends WP_UnitTestCase {

	/**
	 * Build one backtrace frame.
	 *
	 * @param string $file     The file the call was made from.
	 * @param string $name The function called.
	 * @return array<string, string>
	 */
	private function frame( string $file, string $name = 'wp_mail' ): array {
		return array(
			'file'     => $file,
			'line'     => 1,
			'function' => $name,
		);
	}

	/**
	 * A trace whose wp_mail() frame was called from $file.
	 *
	 * @param string $file The caller of wp_mail().
	 * @return array<int, array<string, string>>
	 */
	private function trace_from( string $file ): array {
		return array(
			$this->frame( '/site/wp-content/plugins/x/send.php', 'Some\Sender::run' ),
			$this->frame( $file ),
			$this->frame( '/site/wp-admin/index.php', 'do_action' ),
		);
	}

	public function test_a_plugin_folder_gives_its_name() {
		$file = WP_PLUGIN_DIR . '/lab-sender/lab-sender.php';
		$this->assertSame( 'plugin:lab-sender', Source::detect( $this->trace_from( $file ) ) );
	}

	public function test_a_single_file_plugin_keeps_its_extension() {
		$file = WP_PLUGIN_DIR . '/hello.php';
		$this->assertSame( 'plugin:hello.php', Source::detect( $this->trace_from( $file ) ) );
	}

	public function test_a_must_use_plugin_gives_mu_plugin() {
		$file = WPMU_PLUGIN_DIR . '/x.php';
		$this->assertSame( 'mu-plugin:x.php', Source::detect( $this->trace_from( $file ) ) );
	}

	public function test_a_theme_file_gives_the_theme_folder() {
		$file = get_theme_root() . '/twentytwentyfive/functions.php';
		$this->assertSame( 'theme:twentytwentyfive', Source::detect( $this->trace_from( $file ) ) );
	}

	public function test_wordpress_files_give_core() {
		$this->assertSame( 'core', Source::detect( $this->trace_from( ABSPATH . WPINC . '/pluggable.php' ) ) );
		$this->assertSame( 'core', Source::detect( $this->trace_from( ABSPATH . 'wp-admin/includes/x.php' ) ) );
	}

	public function test_anything_else_is_unknown() {
		$this->assertSame( 'unknown', Source::detect( $this->trace_from( '/somewhere/else/mailer.php' ) ) );
	}

	public function test_a_trace_without_wp_mail_is_unknown() {
		$trace = array( $this->frame( '/site/wp-includes/pluggable.php', 'wp_new_user_notification' ) );
		$this->assertSame( 'unknown', Source::detect( $trace ) );
	}

	public function test_a_method_named_wp_mail_is_not_the_call() {
		$trace = array(
			array(
				'file'     => WP_PLUGIN_DIR . '/lab-sender/lab-sender.php',
				'line'     => 1,
				'function' => 'wp_mail',
				'class'    => 'Some\Mailer',
			),
		);
		$this->assertSame( 'unknown', Source::detect( $trace ) );
	}

	public function test_the_innermost_wp_mail_frame_wins() {
		$trace = array(
			$this->frame( WP_PLUGIN_DIR . '/inner/inner.php' ),
			$this->frame( WP_PLUGIN_DIR . '/outer/outer.php' ),
		);
		$this->assertSame( 'plugin:inner', Source::detect( $trace ) );
	}

	public function test_a_long_folder_name_is_cut_to_100_characters() {
		$folder = str_repeat( 'a', 150 );
		$source = Source::detect( $this->trace_from( WP_PLUGIN_DIR . "/{$folder}/x.php" ) );
		$this->assertSame( 100, strlen( $source ) );
		$this->assertStringStartsWith( 'plugin:aaa', $source );
	}

	public function test_a_real_wp_mail_call_from_core_gives_core() {
		$seen = null;
		$hook = static function ( $args ) use ( &$seen ) {
			$seen = Source::detect();
			return $args;
		};
		add_filter( 'wp_mail', $hook );

		$user_id = self::factory()->user->create( array( 'user_email' => 'ann@lab.test' ) );
		wp_new_user_notification( $user_id, null, 'admin' );

		remove_filter( 'wp_mail', $hook );
		$this->assertSame( 'core', $seen );
	}

	public function test_label_gives_the_plugin_name() {
		$this->assertSame( 'Performant Email Log', Source::label( 'plugin:performant-email-log' ) );
	}

	public function test_label_gives_the_theme_name() {
		$theme = wp_get_theme();
		$this->assertSame( (string) $theme->get( 'Name' ), Source::label( 'theme:' . $theme->get_stylesheet() ) );
	}

	public function test_label_gives_the_stored_value_when_not_installed() {
		$this->assertSame( 'plugin:not-installed', Source::label( 'plugin:not-installed' ) );
	}

	public function test_label_names_core_and_unknown() {
		$this->assertSame( 'WordPress', Source::label( 'core' ) );
		$this->assertSame( 'Unknown', Source::label( 'unknown' ) );
	}

	public function test_label_makes_no_database_query() {
		global $wpdb;
		$theme  = wp_get_theme();
		$before = $wpdb->num_queries;

		Source::label( 'plugin:performant-email-log' );
		Source::label( 'theme:' . $theme->get_stylesheet() );
		Source::label( 'core' );

		$this->assertSame( $before, $wpdb->num_queries );
	}
}
