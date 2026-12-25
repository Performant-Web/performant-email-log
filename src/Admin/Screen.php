<?php
/**
 * Tools → Email Log: the menu entry, the tabs and the Log tab's page.
 *
 * @package Performant\EmailLog
 */

namespace Performant\EmailLog\Admin;

use Performant\EmailLog\Jobs\PurgeJob;
use Performant\EmailLog\Lifecycle;
use Performant\EmailLog\Log;
use Performant\EmailLog\LogQuery;
use Performant\EmailLog\Status;

/**
 * One submenu under Tools, rendered by the server (SPEC §8 F10). Administrators only (Must never 8).
 */
final class Screen {

	public const SLUG = 'performant-email-log';

	public const SETTINGS_OPTION = 'perfmail_settings';

	/** Keep the log and settings on uninstall (SPEC §9, §14): its own option, autoload off. */
	public const KEEP_OPTION = 'perfmail_keep_data';

	/** The choices for how long the log keeps a row (SPEC §8 F8, F10). */
	public const RETENTION_DAYS = array( 7, 30, 90, 365 );

	private const DEFAULTS = array(
		'store_bodies'   => false,
		'retention_days' => 30,
		'alert_email'    => false,
		'alert_address'  => '',
		'offer_done'     => false,
	);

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
	 * At phone width core hides only the cells after the primary one (Subject), so Time and To, which come before it,
	 * would overlap in a collapsed row. Hide them until the row is opened; core shows the other cells then.
	 */
	private const PHONE_LIST_CSS = '@media screen and (max-width: 782px) { .wp-list-table.emails thead th.column-time, .wp-list-table.emails thead th.column-to, .wp-list-table.emails tbody tr:not(.is-expanded) td.column-time, .wp-list-table.emails tbody tr:not(.is-expanded) td.column-to { display: none; } }';

	/**
	 * Load the list's script and its phone-width rule on our screen only (admin_enqueue_scripts).
	 *
	 * @param string $hook The admin page's hook suffix.
	 */
	public static function enqueue( string $hook ): void {
		if ( 'tools_page_' . self::SLUG !== $hook ) {
			return;
		}
		wp_add_inline_style( 'list-tables', self::PHONE_LIST_CSS );
		wp_enqueue_script( 'perfmail-log', plugins_url( 'assets/js/log.js', PERFMAIL_FILE ), array( 'wp-api-fetch', 'wp-i18n' ), PERFMAIL_VERSION, true );
		wp_set_script_translations( 'perfmail-log', 'performant-email-log' );
		if ( isset( $_GET['tab'] ) && 'settings' === $_GET['tab'] ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Reading which tab is shown.
			wp_enqueue_script( 'perfmail-settings', plugins_url( 'assets/js/settings.js', PERFMAIL_FILE ), array( 'wp-api-fetch', 'wp-i18n' ), PERFMAIL_VERSION, true );
			wp_set_script_translations( 'perfmail-settings', 'performant-email-log' );
		}
	}

	/**
	 * The stored settings (one autoloaded option, SPEC §9) over their defaults.
	 *
	 * @return array<string, mixed>
	 */
	public static function settings(): array {
		$stored   = get_option( self::SETTINGS_OPTION, array() );
		$settings = array_merge( self::DEFAULTS, is_array( $stored ) ? array_intersect_key( $stored, self::DEFAULTS ) : array() );
		if ( ! in_array( (int) $settings['retention_days'], self::RETENTION_DAYS, true ) ) {
			$settings['retention_days'] = self::DEFAULTS['retention_days'];
		}
		$settings['retention_days'] = (int) $settings['retention_days'];
		return $settings;
	}

	/**
	 * Whether uninstall keeps the log and settings.
	 */
	public static function keep_data(): bool {
		return (bool) get_option( self::KEEP_OPTION, false );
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
		Status::prime_options();
		$notes = null === $error ? Status::notes() : array();
		echo Status::header( $error, $notes ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped inside Status.
		self::tabs( $tab );
		if ( 'settings' === $tab ) {
			self::settings_tab();
		} elseif ( isset( $_GET['email'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Reading which email to show.
			if ( null === $error ) {
				EmailView::render( sanitize_text_field( wp_unslash( (string) $_GET['email'] ) ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			}
		} else {
			self::log_tab( $error );
		}
		self::foot( $notes );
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
		if ( ! self::settings()['offer_done'] ) {
			self::card();
		}
		self::test_form();
		if ( null !== $error ) {
			return;
		}
		( new LogTable() )->render();
	}

	/**
	 * The first-visit card (SPEC §8 F7, F3): both boxes unticked; log.js posts Save or No thanks, either sets offer_done.
	 */
	private static function card(): void {
		echo '<div class="card perfmail-card" id="perfmail-card"><h2>' . esc_html__( 'Choose what the log does for you', 'performant-email-log' ) . '</h2>';
		echo '<form id="perfmail-offer"><p><label><input type="checkbox" id="perfmail-card-store-bodies" name="store_bodies" value="1" aria-describedby="perfmail-card-store-bodies-note"> ';
		echo esc_html__( 'Keep message content, so you can read an email and send it again', 'performant-email-log' ) . '</label></p>';
		echo '<p class="description" id="perfmail-card-store-bodies-note">' . esc_html( self::content_warning() ) . '</p>';
		self::alert_fields( 'perfmail-card-', false, wp_get_current_user()->user_email );
		echo '<p><button type="submit" class="button button-primary">' . esc_html__( 'Save', 'performant-email-log' ) . '</button> ';
		echo '<button type="button" class="button perfmail-offer-no">' . esc_html__( 'No thanks', 'performant-email-log' ) . '</button></p>';
		echo '<div id="perfmail-offer-result" aria-live="polite"></div></form></div>';
	}

	/**
	 * The alert switch, its address and F7's limit line.
	 *
	 * @param string $prefix  The fields' id prefix.
	 * @param bool   $on      Whether the switch is ticked.
	 * @param string $address The address shown.
	 */
	private static function alert_fields( string $prefix, bool $on, string $address ): void {
		printf(
			'<p><label><input type="checkbox" id="%1$salert-email" name="alert_email" value="1"%2$s> %3$s</label></p>',
			esc_attr( $prefix ),
			checked( $on, true, false ),
			esc_html__( 'Email me when an email fails', 'performant-email-log' )
		);
		printf(
			'<p><label for="%1$salert-address">%2$s</label> <input type="email" id="%1$salert-address" name="alert_address" class="regular-text" maxlength="254" value="%3$s" aria-describedby="%1$salert-note"></p>',
			esc_attr( $prefix ),
			esc_html__( 'Send the alert to', 'performant-email-log' ),
			esc_attr( $address )
		);
		echo '<p class="description" id="' . esc_attr( $prefix ) . 'alert-note">' . esc_html__( "If the site can't send any email, this alert can't arrive either. This screen still shows the failures.", 'performant-email-log' ) . '</p>';
	}

	/**
	 * F3's warning beside "Keep message content".
	 */
	private static function content_warning(): string {
		return __( "Stored messages can include order details and personal information. Anyone who can read this site's database or its backups can read them. Password emails are never stored.", 'performant-email-log' );
	}

	/**
	 * The test email form (SPEC §8 F5): log.js sends it through POST /test and shows the answer under it.
	 */
	private static function test_form(): void {
		$user = wp_get_current_user();
		echo '<form id="perfmail-test" class="perfmail-test" data-view="' . esc_url( EmailView::url( 0 ) ) . '">';
		echo '<p><label for="perfmail-test-to">' . esc_html__( 'Send a test email to', 'performant-email-log' ) . '</label> ';
		printf( '<input type="email" id="perfmail-test-to" name="to" class="regular-text" value="%s" required> ', esc_attr( $user->user_email ) );
		echo '<button type="submit" class="button">' . esc_html__( 'Send test email', 'performant-email-log' ) . '</button></p>';
		echo '<div id="perfmail-test-result" aria-live="polite"></div></form>';
	}

	/**
	 * The Settings tab: how long the log keeps emails and whether it keeps content. settings.js saves it through POST /settings.
	 */
	private static function settings_tab(): void {
		$current = self::settings()['retention_days'];
		echo '<h2>' . esc_html__( 'Settings', 'performant-email-log' ) . '</h2>';
		echo '<div id="perfmail-settings-notice" aria-live="polite"></div>';
		echo '<form id="perfmail-settings"><table class="form-table" role="presentation"><tr><th scope="row">';
		echo '<label for="perfmail-retention-days">' . esc_html__( 'Keep logged emails for', 'performant-email-log' ) . '</label></th><td>';
		echo '<select id="perfmail-retention-days" name="retention_days">';
		foreach ( self::RETENTION_DAYS as $days ) {
			printf(
				'<option value="%d"%s>%s</option>',
				(int) $days,
				selected( $current, $days, false ),
				/* translators: %d: number of days. */
				esc_html( sprintf( _n( '%d day', '%d days', $days, 'performant-email-log' ), $days ) )
			);
		}
		echo '</select><p class="description">' . esc_html(
			sprintf(
				/* translators: %s: the most emails the log keeps, e.g. 10,000. */
				__( 'Older emails are deleted automatically once a day. The log also keeps at most %s emails.', 'performant-email-log' ),
				number_format_i18n( Log::cap() )
			)
		) . '</p>';
		self::purge_button( 'all', __( 'Empty the log', 'performant-email-log' ), LogQuery::count( array() ), __( 'The log is empty.', 'performant-email-log' ) );
		echo '</td></tr><tr><th scope="row">' . esc_html__( 'Message content', 'performant-email-log' ) . '</th><td>';
		self::store_bodies_switch();
		self::purge_button( 'bodies', __( 'Delete stored messages', 'performant-email-log' ), LogQuery::count_content(), __( 'No message content is stored.', 'performant-email-log' ) );
		$settings = self::settings();
		echo '</td></tr><tr><th scope="row">' . esc_html__( 'Failure alert', 'performant-email-log' ) . '</th><td>';
		self::alert_fields( 'perfmail-', ! empty( $settings['alert_email'] ), '' !== $settings['alert_address'] ? (string) $settings['alert_address'] : wp_get_current_user()->user_email );
		echo '</td></tr></table>';
		$job = PurgeJob::progress();
		printf(
			'<div id="perfmail-purge" aria-live="polite" data-running="%s"></div>',
			esc_attr( null === $job ? '' : $job['what'] )
		);
		submit_button( __( 'Save Changes', 'performant-email-log' ) );
		echo '</form>';
	}

	/**
	 * The "Keep message content" switch, with F3's warning beside it (SPEC §8 F3).
	 */
	private static function store_bodies_switch(): void {
		printf(
			'<p><label><input type="checkbox" id="perfmail-store-bodies" name="store_bodies" value="1" aria-describedby="perfmail-store-bodies-note"%s> %s</label></p>',
			checked( ! empty( self::settings()['store_bodies'] ), true, false ),
			esc_html__( 'Keep message content', 'performant-email-log' )
		);
		echo '<p class="description" id="perfmail-store-bodies-note">' . esc_html( self::content_warning() ) . '</p>';
	}

	/**
	 * A purge button (SPEC §8 F8): settings.js confirms with the row count and starts POST /purge.
	 *
	 * @param string $what  bodies or all.
	 * @param string $label The button's text.
	 * @param int    $rows  The rows it would change.
	 * @param string $none  The text shown instead when there are none.
	 */
	private static function purge_button( string $what, string $label, int $rows, string $none ): void {
		printf(
			'<p><button type="button" class="button perfmail-purge" data-what="%s" data-rows="%d"%s>%s</button></p>',
			esc_attr( $what ),
			(int) $rows,
			disabled( 0, $rows, false ),
			esc_html( $label )
		);
		if ( 0 === $rows ) {
			echo '<p class="description">' . esc_html( $none ) . '</p>';
		}
	}

	/**
	 * The foot of both tabs (SPEC §8 F10): the Keep switch and the Copy diagnostics block. log.js saves the switch and copies
	 * the block; without JavaScript the block can still be selected.
	 *
	 * @param array<int, array{key: string, text: string}> $notes The header's notes.
	 */
	private static function foot( array $notes ): void {
		$block = Status::diagnostics( $notes ); // First: it reads the Keep option with the others in one query.
		echo '<div class="perfmail-foot"><hr>';
		printf(
			'<p><label><input type="checkbox" id="perfmail-keep-data" name="keep_data" value="1" aria-describedby="perfmail-keep-data-note"%s> %s</label></p>',
			checked( self::keep_data(), true, false ),
			esc_html__( 'Keep the log and settings when the plugin is deleted', 'performant-email-log' )
		);
		echo '<p class="description" id="perfmail-keep-data-note">' . esc_html__( 'The log is then no longer emptied automatically', 'performant-email-log' ) . '</p>';
		echo '<div id="perfmail-keep-data-result" aria-live="polite"></div>';
		echo '<h2><label for="perfmail-diagnostics">' . esc_html__( 'Copy diagnostics', 'performant-email-log' ) . '</label></h2>';
		echo '<textarea id="perfmail-diagnostics" class="large-text code" rows="12" readonly>' . esc_textarea( $block ) . '</textarea>';
		echo '<p><button type="button" class="button" id="perfmail-copy-diagnostics" hidden>' . esc_html__( 'Copy', 'performant-email-log' ) . '</button> ';
		echo '<span id="perfmail-copy-result" aria-live="polite"></span></p></div>';
	}
}
