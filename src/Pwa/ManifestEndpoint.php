<?php
/**
 * Dynamic Web App Manifest endpoint (/kmbk-app-manifest.webmanifest & ?kmbk_app_engine_manifest=1).
 *
 * Includes richer PWA install UI screenshots, categories, UTM start_url tracking,
 * display_override, launch_handler, and optional Web Share Target.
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

	/**
	 * Standard W3C Web App Manifest categories.
	 *
	 * @return array<int, string>
	 */
	public static function allowed_categories(): array {
		return array(
			'business',
			'shopping',
			'news',
			'productivity',
			'utilities',
			'lifestyle',
			'entertainment',
			'education',
			'social',
			'finance',
			'food',
			'health',
			'travel',
			'sports',
		);
	}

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

		// Append optional UTM source tracking parameters for installed app analytics.
		if ( ! empty( $settings['utm_enabled'] ) ) {
			$utm_params = array();
			$utm_source = sanitize_key( (string) ( $settings['utm_source'] ?? 'pwa' ) );
			$utm_medium = sanitize_key( (string) ( $settings['utm_medium'] ?? 'homescreen' ) );
			$utm_camp   = sanitize_key( (string) ( $settings['utm_campaign'] ?? '' ) );
			if ( '' !== $utm_source ) {
				$utm_params['utm_source'] = $utm_source;
			}
			if ( '' !== $utm_medium ) {
				$utm_params['utm_medium'] = $utm_medium;
			}
			if ( '' !== $utm_camp ) {
				$utm_params['utm_campaign'] = $utm_camp;
			}
			if ( ! empty( $utm_params ) ) {
				$start = add_query_arg( $utm_params, $start );
			}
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

		$display = in_array( $settings['display'], array( 'standalone', 'fullscreen', 'minimal-ui', 'browser' ), true ) ? (string) $settings['display'] : 'standalone';

		$manifest = array(
			'id'               => $scope,
			'name'             => (string) ( $settings['app_name'] ?: get_bloginfo( 'name' ) ),
			'short_name'       => mb_substr( (string) ( $settings['short_name'] ?: get_bloginfo( 'name' ) ), 0, 16 ),
			'description'      => (string) ( $settings['description'] ?? '' ),
			'start_url'        => $start,
			'scope'            => $scope,
			'display'          => $display,
			'display_override' => 'standalone' === $display ? array( 'window-controls-overlay', 'standalone', 'minimal-ui' ) : array( $display, 'standalone' ),
			'launch_handler'   => array( 'client_mode' => array( 'navigate-existing', 'auto' ) ),
			'orientation'      => in_array( $settings['orientation'], array( 'any', 'portrait', 'landscape', 'natural' ), true ) ? (string) $settings['orientation'] : 'any',
			'background_color' => sanitize_hex_color( (string) $settings['background_color'] ) ?: '#ffffff',
			'theme_color'      => sanitize_hex_color( (string) $settings['theme_color'] ) ?: '#0f172a',
			'lang'             => str_replace( '_', '-', get_locale() ),
			'dir'              => is_rtl() ? 'rtl' : 'ltr',
			'icons'            => $icons,
		);

		// W3C Categories.
		$cats = is_array( $settings['categories'] ?? null ) ? array_values( array_intersect( $settings['categories'], self::allowed_categories() ) ) : array();
		if ( ! empty( $cats ) ) {
			$manifest['categories'] = $cats;
		}

		// Richer PWA Install UI screenshots (narrow mobile + wide desktop).
		$screenshots = array();
		foreach ( array( 'screenshot_mobile_id' => 'narrow', 'screenshot_desktop_id' => 'wide' ) as $setting_key => $form_factor ) {
			$att_id = absint( $settings[ $setting_key ] ?? 0 );
			if ( $att_id <= 0 ) {
				continue;
			}
			$img = wp_get_attachment_image_src( $att_id, 'full' );
			if ( ! is_array( $img ) || empty( $img[0] ) ) {
				continue;
			}
			$mime = get_post_mime_type( $att_id );
			$entry = array(
				'src'         => esc_url_raw( (string) $img[0] ),
				'sizes'       => ( ! empty( $img[1] ) && ! empty( $img[2] ) ) ? ( (int) $img[1] . 'x' . (int) $img[2] ) : ( 'narrow' === $form_factor ? '720x1280' : '1280x720' ),
				'type'        => is_string( $mime ) && '' !== $mime ? $mime : 'image/png',
				'form_factor' => $form_factor,
				'label'       => (string) ( $settings['app_name'] ?: get_bloginfo( 'name' ) ) . ( 'narrow' === $form_factor ? ' Mobile' : ' Desktop' ),
			);
			$screenshots[] = $entry;
		}
		if ( ! empty( $screenshots ) ) {
			$manifest['screenshots'] = $screenshots;
		}

		// Optional Web Share Target API (allows Android apps to share links/text into this WordPress site).
		if ( ! empty( $settings['share_target_enabled'] ) ) {
			$action = trim( (string) ( $settings['share_target_action'] ?? $scope ) );
			if ( '' === $action ) {
				$action = $scope;
			}
			$params = array();
			foreach ( array( 'title' => 'share_target_param_title', 'text' => 'share_target_param_text', 'url' => 'share_target_param_url' ) as $k => $sk ) {
				$val = sanitize_key( (string) ( $settings[ $sk ] ?? '' ) );
				if ( '' !== $val ) {
					$params[ $k ] = $val;
				}
			}
			if ( ! empty( $params ) ) {
				$manifest['share_target'] = array(
					'action'  => $action,
					'method'  => 'GET',
					'enctype' => 'application/x-www-form-urlencoded',
					'params'  => $params,
				);
			}
		}

		/**
		 * Filter the generated Web App Manifest array (e.g. to add shortcuts, screenshots, or related_applications).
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
