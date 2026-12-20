<?php
/**
 * Finds which plugin, theme or core file called wp_mail() (SPEC §8 F1).
 *
 * @package Performant\EmailLog
 */

namespace Performant\EmailLog;

/**
 * Reads a backtrace and the plugin list. No database query: the label is shown on every row (SPEC §10).
 */
final class Source {

	private const DEPTH   = 20;
	private const MAX     = 100;
	private const UNKNOWN = 'unknown';

	/**
	 * Plugin file (folder/main.php or single.php) => name. Read once per request.
	 *
	 * @var array<string, string>|null
	 */
	private static ?array $plugin_names = null;

	/**
	 * The source of the innermost wp_mail() call in a backtrace.
	 *
	 * @param array<int, array<string, mixed>>|null $trace A debug_backtrace() result; null takes the current one.
	 * @return string `plugin:<x>`, `mu-plugin:<x>`, `theme:<folder>`, `core` or `unknown`, at most 100 characters.
	 */
	public static function detect( ?array $trace = null ): string {
		// The backtrace is the only way to see the caller (SPEC §8 F1); no arguments are kept, and 20 frames is the cap (§10).
		$trace ??= debug_backtrace( DEBUG_BACKTRACE_IGNORE_ARGS, self::DEPTH ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions -- Required by F1; nothing is printed.

		foreach ( array_slice( $trace, 0, self::DEPTH ) as $frame ) {
			if ( 'wp_mail' === ( $frame['function'] ?? '' ) && empty( $frame['class'] ) ) {
				return self::classify( (string) ( $frame['file'] ?? '' ) );
			}
		}
		return self::UNKNOWN;
	}

	/**
	 * The screen's name for a stored source: the installed plugin's or theme's name, or the stored value.
	 *
	 * @param string $source A value from detect(), as stored.
	 * @return string Translatable text; the caller escapes it.
	 */
	public static function label( string $source ): string {
		if ( '' === $source || self::UNKNOWN === $source ) {
			return __( 'Unknown', 'performant-email-log' );
		}
		if ( 'core' === $source ) {
			return __( 'WordPress', 'performant-email-log' );
		}

		$parts = explode( ':', $source, 2 );
		$name  = $parts[1] ?? '';
		$label = null;
		if ( 'plugin' === $parts[0] ) {
			$label = self::plugin_name( $name );
		} elseif ( 'theme' === $parts[0] ) {
			$label = self::theme_name( $name );
		} elseif ( 'mu-plugin' === $parts[0] ) {
			$label = $name;
		}
		return $label ?? $source;
	}

	/**
	 * Classify the file that called wp_mail(), comparing the plain path first and the resolved one second.
	 *
	 * @param string $file The caller's file, as the backtrace gives it.
	 * @return string
	 */
	private static function classify( string $file ): string {
		if ( '' === $file ) {
			return self::UNKNOWN;
		}
		$source = self::classify_path( wp_normalize_path( $file ), false );
		if ( self::UNKNOWN !== $source ) {
			return self::cut( $source );
		}

		$real = realpath( $file );
		if ( false === $real ) {
			return self::UNKNOWN;
		}
		return self::cut( self::classify_path( wp_normalize_path( $real ), true ) );
	}

	/**
	 * Match a normalised path against the plugin, must-use, theme and core folders.
	 *
	 * @param string $path    The caller's path.
	 * @param bool   $resolve Whether the folders are resolved with realpath() too.
	 * @return string
	 */
	private static function classify_path( string $path, bool $resolve ): string {
		$folder = self::first_segment( $path, self::root( WP_PLUGIN_DIR, $resolve ) );
		if ( null !== $folder ) {
			return 'plugin:' . $folder;
		}

		$folder = self::first_segment( $path, self::root( WPMU_PLUGIN_DIR, $resolve ) );
		if ( null !== $folder ) {
			return 'mu-plugin:' . $folder;
		}

		foreach ( self::theme_roots() as $theme_root ) {
			$folder = self::first_segment( $path, self::root( $theme_root, $resolve ) );
			if ( null !== $folder ) {
				return 'theme:' . $folder;
			}
		}

		if ( self::is_core( $path, $resolve ) ) {
			return 'core';
		}
		return self::UNKNOWN;
	}

	/**
	 * Whether the path is inside wp-includes or wp-admin.
	 *
	 * @param string $path    The caller's path.
	 * @param bool   $resolve Whether the folders are resolved with realpath() too.
	 * @return bool
	 */
	private static function is_core( string $path, bool $resolve ): bool {
		// 'wp-includes' is WPINC; the literal keeps PHPStan, which has no WordPress constants, quiet.
		foreach ( array( 'wp-includes', 'wp-admin' ) as $folder ) {
			if ( null !== self::first_segment( $path, self::root( ABSPATH . $folder, $resolve ) ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * The first folder or file name of $path below $root, or null when $path is not below $root.
	 *
	 * @param string $path The normalised path.
	 * @param string $root The normalised folder.
	 * @return string|null
	 */
	private static function first_segment( string $path, string $root ): ?string {
		$prefix = rtrim( $root, '/' ) . '/';
		if ( ! str_starts_with( $path, $prefix ) ) {
			return null;
		}
		$segment = explode( '/', substr( $path, strlen( $prefix ) ), 2 )[0];
		return '' === $segment ? null : $segment;
	}

	/**
	 * A folder as a normalised path; resolved with realpath() when asked and it exists.
	 *
	 * @param string $dir     The folder.
	 * @param bool   $resolve Whether to resolve symlinks.
	 * @return string
	 */
	private static function root( string $dir, bool $resolve ): string {
		if ( $resolve && is_dir( $dir ) ) {
			$dir = (string) realpath( $dir );
		}
		return wp_normalize_path( $dir );
	}

	/**
	 * Every theme root as an absolute path, as WordPress registers them (relative ones are under WP_CONTENT_DIR).
	 *
	 * @return string[]
	 */
	private static function theme_roots(): array {
		$roots = array();
		foreach ( (array) get_theme_roots() as $root ) {
			$root    = (string) $root;
			$roots[] = str_starts_with( $root, ABSPATH ) || str_starts_with( $root, WP_CONTENT_DIR )
				? $root
				: WP_CONTENT_DIR . $root;
		}
		return $roots;
	}

	/**
	 * The name of the installed plugin in a folder or a single file, or null.
	 *
	 * @param string $folder The plugin folder, or single-file plugin's file name.
	 * @return string|null
	 */
	private static function plugin_name( string $folder ): ?string {
		foreach ( self::plugins() as $file => $name ) {
			if ( $file === $folder || str_starts_with( $file, $folder . '/' ) ) {
				return $name;
			}
		}
		return null;
	}

	/**
	 * The installed plugins' names, read once per request.
	 *
	 * @return array<string, string>
	 */
	private static function plugins(): array {
		if ( null === self::$plugin_names ) {
			if ( ! function_exists( 'get_plugins' ) ) {
				require_once ABSPATH . 'wp-admin/includes/plugin.php';
			}
			self::$plugin_names = array();
			foreach ( get_plugins() as $file => $data ) {
				self::$plugin_names[ (string) $file ] = (string) $data['Name'];
			}
		}
		return self::$plugin_names;
	}

	/**
	 * The name of an installed theme, or null when it is not installed.
	 *
	 * @param string $stylesheet The theme folder.
	 * @return string|null
	 */
	private static function theme_name( string $stylesheet ): ?string {
		$theme = wp_get_theme( $stylesheet );
		return $theme->exists() ? (string) $theme->get( 'Name' ) : null;
	}

	/**
	 * Cut to the column's length, in characters.
	 *
	 * @param string $source The source.
	 * @return string
	 */
	private static function cut( string $source ): string {
		return mb_substr( $source, 0, self::MAX, 'UTF-8' );
	}
}
