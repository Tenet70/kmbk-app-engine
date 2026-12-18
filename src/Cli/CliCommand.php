<?php
/**
 * WP-CLI commands for KMBK App Engine (`wp kmbk-app ...`).
 *
 * @package KMBKAppEngine\Cli
 */

declare(strict_types=1);

namespace KMBKAppEngine\Cli;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class CliCommand {

	public static function register(): void {
		if ( ! class_exists( '\WP_CLI' ) ) {
			return;
		}
		\WP_CLI::add_command( 'kmbk-app', self::class );
	}

	/**
	 * Display KMBK App Engine status, URLs, and health probes.
	 *
	 * ## EXAMPLES
	 *
	 *     wp kmbk-app status
	 */
	public function status(): void {
		$plugin   = kmbk_app_engine();
		$settings = $plugin->get_settings();
		$icons    = $plugin->icons->get_active_icons();

		\WP_CLI::line( 'KMBK App Engine v' . KMBK_APP_ENGINE_VERSION . ( $plugin->is_pro_active() ? ' (Pro Active)' : ' (Free)' ) );
		\WP_CLI::line( 'Enabled:         ' . ( ! empty( $settings['enabled'] ) ? 'yes' : 'no' ) );
		\WP_CLI::line( 'App Name:        ' . (string) $settings['app_name'] );
		\WP_CLI::line( 'Manifest URL:    ' . $plugin->manifest_url() );
		\WP_CLI::line( 'Service Worker:  ' . $plugin->sw_url() . ' (Cache v' . (string) $settings['cache_version'] . ')' );
		\WP_CLI::line( 'Offline URL:     ' . $plugin->offline_url() );
		\WP_CLI::line( 'Icons Ready:     ' . ( ( ! empty( $icons['icon_192'] ) && ! empty( $icons['icon_512'] ) ) ? 'yes' : 'no' ) );
		\WP_CLI::line( 'iOS Splashes:    ' . count( is_array( $settings['generated_splashes'] ?? null ) ? $settings['generated_splashes'] : array() ) );
	}

	/**
	 * Increment Service Worker cache version to refresh client caches cleanly.
	 *
	 * ## EXAMPLES
	 *
	 *     wp kmbk-app bump-cache
	 */
	public function bump_cache(): void {
		$plugin = kmbk_app_engine();
		$next   = absint( $plugin->get_setting( 'cache_version', '1' ) ) + 1;
		$plugin->update_settings( array( 'cache_version' => (string) $next ) );
		\WP_CLI::success( 'Service Worker cache version bumped to v' . $next . '.' );
	}

	/**
	 * Regenerate standard, maskable, Apple Touch icons and iOS splash screens from the configured master icon.
	 *
	 * ## EXAMPLES
	 *
	 *     wp kmbk-app regen-icons
	 */
	public function regen_icons(): void {
		$plugin  = kmbk_app_engine();
		$s       = $plugin->get_settings();
		$icon_id = absint( $s['icon_attachment_id'] ?? 0 );
		if ( $icon_id <= 0 ) {
			\WP_CLI::error( 'No master app icon attachment ID configured.' );
		}

		$icons   = $plugin->icons->generate_from_attachment( $icon_id, (string) ( $s['icon_maskable_bg'] ?? '#ffffff' ) );
		$splashes = ! empty( $s['ios_splash_enabled'] ) ? $plugin->icons->generate_ios_splashes( $icon_id, (string) ( $s['background_color'] ?? '#ffffff' ) ) : array();
		$plugin->update_settings(
			array(
				'generated_icons'    => $icons,
				'generated_splashes' => $splashes,
			)
		);
		\WP_CLI::success( sprintf( 'Regenerated %d icon variants and %d iOS splash screens.', count( $icons ), count( $splashes ) ) );
	}

	/**
	 * Flush WordPress rewrite rules for PWA endpoints.
	 *
	 * ## EXAMPLES
	 *
	 *     wp kmbk-app flush-rewrites
	 */
	public function flush_rewrites(): void {
		flush_rewrite_rules();
		\WP_CLI::success( 'WordPress rewrite rules flushed.' );
	}

	/**
	 * Export KMBK App Engine settings as JSON to stdout.
	 *
	 * ## EXAMPLES
	 *
	 *     wp kmbk-app export > pwa-settings.json
	 */
	public function export(): void {
		$payload = array(
			'version'  => KMBK_APP_ENGINE_VERSION,
			'core'     => kmbk_app_engine()->get_settings(),
			'pro'      => get_option( 'kmbk_app_engine_pro_settings', array() ),
		);
		\WP_CLI::line( (string) wp_json_encode( $payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES ) );
	}

	/**
	 * Import KMBK App Engine settings from a JSON file.
	 *
	 * ## OPTIONS
	 *
	 * <file>
	 * : Path to JSON settings file.
	 *
	 * ## EXAMPLES
	 *
	 *     wp kmbk-app import pwa-settings.json
	 *
	 * @param array<int, string> $args Positional args.
	 */
	public function import( array $args ): void {
		$file = $args[0] ?? '';
		if ( '' === $file || ! file_exists( $file ) ) {
			\WP_CLI::error( 'Settings JSON file not found.' );
		}
		require_once ABSPATH . 'wp-admin/includes/file.php';
		WP_Filesystem();
		global $wp_filesystem;
		$raw  = ( $wp_filesystem instanceof \WP_Filesystem_Base ) ? $wp_filesystem->get_contents( $file ) : false;
		$data = is_string( $raw ) ? json_decode( $raw, true ) : null;
		if ( ! is_array( $data ) || empty( $data['core'] ) || ! is_array( $data['core'] ) ) {
			\WP_CLI::error( 'Invalid KMBK App Engine JSON payload.' );
		}
		kmbk_app_engine()->update_settings( $data['core'] );
		if ( ! empty( $data['pro'] ) && is_array( $data['pro'] ) ) {
			update_option( 'kmbk_app_engine_pro_settings', $data['pro'] );
		}
		\WP_CLI::success( 'Imported KMBK App Engine settings successfully.' );
	}
}
