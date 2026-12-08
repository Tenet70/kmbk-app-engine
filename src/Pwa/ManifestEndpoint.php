<?php
/**
 * Dynamic Web App Manifest endpoint (/kmbk-app-manifest.webmanifest & ?kmbk_app_engine_manifest=1).
 *
 * @package KMBKAppEngine\Pwa
 */

declare(strict_types=1);

namespace KMBKAppEngine\Pwa;

use KMBKAppEngine\Plugin;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class ManifestEndpoint {

	public function register_hooks(): void {
		add_action( 'init', array( self::class, 'register_rewrite_rules' ) );
		add_filter( 'query_vars', array( $this, 'register_query_vars' ) );
		add_action( 'template_redirect', array( $this, 'maybe_serve_manifest' ), 1 );
	}

	public static function register_rewrite_rules(): void {
		add_rewrite_rule( '^kmbk-app-manifest\.webmanifest$', 'index.php?kmbk_app_engine_manifest=1', 'top' );
	}

	/**
	 * @param array<int, string> $vars Query vars.
	 * @return array<int, string>
	 */
	public function register_query_vars( array $vars ): array {
		$vars[] = 'kmbk_app_engine_manifest';
		return $vars;
	}

	/**
	 * Build the Web App Manifest array.
	 *
	 * @return array<string, mixed>
	 */
	public function build_manifest(): array {
		$plugin   = kmbk_app_engine();
		$settings = $plugin->get_settings();
		$scope    = Plugin::default_start_path();
		$start    = trim( (string) ( $settings['start_url'] ?? $scope ) );
		if ( '' === $start ) {
			$start = $scope;
		}

		$icons_map = $plugin->icons->get_active_icons();
		$icons     = array();

		if ( ! empty( $icons_map['icon_192'] ) ) {
			$icons[] = array(
				'src'     => esc_url_raw( $icons_map['icon_192'] ),
				'sizes'   => '192x192',
				'type'    => 'image/png',
				'purpose' => 'any',
			);
		}
		if ( ! empty( $icons_map['icon_512'] ) ) {
			$icons[] = array(
				'src'     => esc_url_raw( $icons_map['icon_512'] ),
				'sizes'   => '512x512',
				'type'    => 'image/png',
				'purpose' => 'any',
			);
		}
		if ( ! empty( $icons_map['maskable_192'] ) ) {
			$icons[] = array(
				'src'     => esc_url_raw( $icons_map['maskable_192'] ),
				'sizes'   => '192x192',
				'type'    => 'image/png',
				'purpose' => 'maskable',
			);
		}
		if ( ! empty( $icons_map['maskable_512'] ) ) {
			$icons[] = array(
				'src'     => esc_url_raw( $icons_map['maskable_512'] ),
				'sizes'   => '512x512',
				'type'    => 'image/png',
				'purpose' => 'maskable',
			);
		}

		$manifest = array(
			'id'               => $scope,
			'name'             => (string) ( $settings['app_name'] ?: get_bloginfo( 'name' ) ),
			'short_name'       => mb_substr( (string) ( $settings['short_name'] ?: get_bloginfo( 'name' ) ), 0, 16 ),
			'description'      => (string) ( $settings['description'] ?? '' ),
			'start_url'        => $start,
			'scope'            => $scope,
			'display'          => in_array( $settings['display'], array( 'standalone', 'fullscreen', 'minimal-ui', 'browser' ), true ) ? $settings['display'] : 'standalone',
			'orientation'      => in_array( $settings['orientation'], array( 'any', 'portrait', 'landscape', 'natural' ), true ) ? $settings['orientation'] : 'any',
			'background_color' => sanitize_hex_color( (string) $settings['background_color'] ) ?: '#ffffff',
			'theme_color'      => sanitize_hex_color( (string) $settings['theme_color'] ) ?: '#0f172a',
			'lang'             => str_replace( '_', '-', get_locale() ),
			'dir'              => is_rtl() ? 'rtl' : 'ltr',
			'icons'            => $icons,
		);

		/**
		 * Filter the generated Web App Manifest array (e.g. to add shortcuts, screenshots, or share_target).
		 *
		 * @param array<string, mixed> $manifest Manifest data.
		 * @param array<string, mixed> $settings Plugin settings.
		 */
		return (array) apply_filters( 'kmbk_app_engine_manifest', $manifest, $settings );
	}

	public function maybe_serve_manifest(): void {
		if ( ! get_query_var( 'kmbk_app_engine_manifest' ) ) {
			return;
		}

		status_header( 200 );
		header( 'Content-Type: application/manifest+json; charset=utf-8' );
		header( 'Cache-Control: public, max-age=3600' );
		header( 'X-Robots-Tag: noindex' );

		echo wp_json_encode( $this->build_manifest(), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES );
		exit;
	}
}
