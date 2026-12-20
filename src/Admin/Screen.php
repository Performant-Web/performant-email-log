<?php
/**
 * Tools → Email Log: the menu entry, the tabs and the Log tab's page.
 *
 * @package Performant\EmailLog
 */

namespace Performant\EmailLog\Admin;

use Performant\EmailLog\Lifecycle;
use Performant\EmailLog\Status;

/**
 * One submenu under Tools, rendered by the server (SPEC §8 F10). Administrators only (Must never 8).
 */
final class Screen {

	public const SLUG = 'performant-email-log';

	/**
	 * Who may see the screen.
	 */
	public static function capability(): string {
		return (string) apply_filters( 'perfmail_capability', 'manage_options' );
	}

	/**
	 * Add the Tools entry (admin_menu).
	 */
	public static function register(): void {
		add_management_page(
			__( 'Email Log', 'performant-email-log' ),
			__( 'Email Log', 'performant-email-log' ),
			self::capability(),
			self::SLUG,
			array( self::class, 'render' )
		);
	}

	/**
	 * Load the list's script on our screen only (admin_enqueue_scripts).
	 *
	 * @param string $hook The admin page's hook suffix.
	 */
	public static function enqueue( string $hook ): void {
		if ( 'tools_page_' . self::SLUG !== $hook ) {
			return;
		}
		wp_enqueue_script( 'perfmail-log', plugins_url( 'assets/js/log.js', PERFMAIL_FILE ), array( 'wp-api-fetch', 'wp-i18n' ), PERFMAIL_VERSION, true );
		wp_set_script_translations( 'perfmail-log', 'performant-email-log' );
	}

	/**
	 * The screen's address, with a tab.
	 *
	 * @param string $tab log or settings.
	 */
	public static function url( string $tab = 'log' ): string {
		return add_query_arg(
			array(
				'page' => self::SLUG,
				'tab'  => $tab,
			),
			admin_url( 'tools.php' )
		);
	}

	/**
	 * The page.
	 */
	public static function render(): void {
		if ( ! current_user_can( self::capability() ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to access this page.', 'performant-email-log' ), '', array( 'response' => 403 ) );
		}
		$tab = isset( $_GET['tab'] ) && 'settings' === $_GET['tab'] ? 'settings' : 'log'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Reading which tab to show.

		echo '<div class="wrap"><h1>' . esc_html__( 'Email Log', 'performant-email-log' ) . '</h1>';
		$error = Lifecycle::ensure_site() ?? Lifecycle::ensure_table();
		echo Status::header( $error ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped inside Status.
		self::tabs( $tab );
		if ( 'settings' === $tab ) {
			echo '<h2>' . esc_html__( 'Settings', 'performant-email-log' ) . '</h2>';
		} else {
			self::log_tab( $error );
		}
		echo '</div>';
	}

	/**
	 * The two tab links.
	 *
	 * @param string $current The tab shown.
	 */
	private static function tabs( string $current ): void {
		$tabs = array(
			'log'      => __( 'Log', 'performant-email-log' ),
			'settings' => __( 'Settings', 'performant-email-log' ),
		);
		echo '<nav class="nav-tab-wrapper">';
		foreach ( $tabs as $key => $label ) {
			printf(
				'<a href="%s" class="nav-tab%s">%s</a>',
				esc_url( self::url( $key ) ),
				$key === $current ? ' nav-tab-active' : '',
				esc_html( $label )
			);
		}
		echo '</nav>';
	}

	/**
	 * The Log tab: a table error replaces the list (the status header shows it).
	 *
	 * @param string|null $error The error from making sure of the table, if any.
	 */
	private static function log_tab( ?string $error ): void {
		if ( null !== $error ) {
			return;
		}
		( new LogTable() )->render();
	}
}
