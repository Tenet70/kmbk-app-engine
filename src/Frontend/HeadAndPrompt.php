<?php
/**
 * Frontend PWA <head> tags, Service Worker registration, Android + iOS Install Prompt, and Shortcode.
 *
 * @package KMBKAppEngine\Frontend
 */

declare(strict_types=1);

namespace KMBKAppEngine\Frontend;

use KMBKAppEngine\Plugin;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class HeadAndPrompt {

	public function register_hooks(): void {
		add_action( 'wp_head', array( $this, 'render_head_tags' ), 2 );
		add_action( 'wp_enqueue_scripts', array( $this, 'enqueue_assets' ) );
		add_shortcode( 'kmbk_app_engine_install', array( $this, 'render_install_shortcode' ) );
	}

	/**
	 * Output Manifest link, theme-color, and full iOS Safari Web App meta tags.
	 */
	public function render_head_tags(): void {
		$plugin   = kmbk_app_engine();
		$settings = $plugin->get_settings();
		if ( empty( $settings['enabled'] ) ) {
			return;
		}

		$theme     = sanitize_hex_color( (string) $settings['theme_color'] ) ?: '#0f172a';
		$short     = (string) ( $settings['short_name'] ?: get_bloginfo( 'name' ) );
		$icons     = $plugin->icons->get_active_icons();
		$apple_url = $icons['apple_180'] ?? ( $icons['icon_192'] ?? '' );

		echo "\n<!-- KMBK App Engine PWA -->\n";
		echo '<link rel="manifest" href="' . esc_url( $plugin->manifest_url() ) . '" />' . "\n";
		echo '<meta name="theme-color" content="' . esc_attr( $theme ) . '" />' . "\n";
		echo '<meta name="mobile-web-app-capable" content="yes" />' . "\n";
		echo '<meta name="apple-mobile-web-app-capable" content="yes" />' . "\n";
		echo '<meta name="apple-mobile-web-app-status-bar-style" content="default" />' . "\n";
		echo '<meta name="apple-mobile-web-app-title" content="' . esc_attr( $short ) . '" />' . "\n";
		if ( '' !== $apple_url ) {
			echo '<link rel="apple-touch-icon" sizes="180x180" href="' . esc_url( $apple_url ) . '" />' . "\n";
		}

		/**
		 * Allow Pro add-on to output additional PWA head tags (e.g. iOS splash screens).
		 */
		do_action( 'kmbk_app_engine_head_tags', $settings );
	}

	/**
	 * Enqueue ultra-lightweight PWA runtime & install banner UI.
	 */
	public function enqueue_assets(): void {
		$plugin   = kmbk_app_engine();
		$settings = $plugin->get_settings();
		if ( empty( $settings['enabled'] ) ) {
			return;
		}

		wp_enqueue_style(
			'kmbk-app-engine-prompt',
			KMBK_APP_ENGINE_URL . 'assets/css/pwa-prompt.css',
			array(),
			KMBK_APP_ENGINE_VERSION
		);

		wp_enqueue_script(
			'kmbk-app-engine-client',
			KMBK_APP_ENGINE_URL . 'assets/js/pwa-client.js',
			array(),
			KMBK_APP_ENGINE_VERSION,
			true
		);

		$icons    = $plugin->icons->get_active_icons();
		$icon_url = $icons['icon_192'] ?? ( $icons['icon_512'] ?? '' );

		$config = array(
			'swUrl'            => $plugin->sw_url(),
			'swScope'          => Plugin::default_start_path(),
			'appName'          => (string) ( $settings['app_name'] ?: get_bloginfo( 'name' ) ),
			'iconUrl'          => $icon_url,
			'themeColor'       => sanitize_hex_color( (string) $settings['theme_color'] ) ?: '#0f172a',
			'promptEnabled'    => ! empty( $settings['prompt_enabled'] ),
			'promptIosEnabled' => ! empty( $settings['prompt_ios_enabled'] ),
			'promptPosition'   => in_array( $settings['prompt_position'], array( 'bottom', 'top' ), true ) ? $settings['prompt_position'] : 'bottom',
			'promptTitle'      => (string) ( $settings['prompt_title'] ?: __( 'Install App', 'kmbk-app-engine' ) ),
			'promptSubtitle'   => (string) ( $settings['prompt_subtitle'] ?? '' ),
			'promptButton'     => (string) ( $settings['prompt_button_label'] ?: __( 'Install', 'kmbk-app-engine' ) ),
			'cooldownDays'     => max( 0, absint( $settings['prompt_cooldown_days'] ?? 14 ) ),
			'toastOffline'     => ! empty( $settings['toast_offline_enabled'] ),
			'toastUpdate'      => ! empty( $settings['toast_update_enabled'] ),
			'promptDelayMs'    => 2500,
			'i18n'             => array(
				'iosStep1'       => __( 'Tap the Share button in Safari', 'kmbk-app-engine' ),
				'iosStep2'       => __( 'Scroll down and tap "Add to Home Screen"', 'kmbk-app-engine' ),
				'iosStep3'       => __( 'Tap "Add" in the top-right corner', 'kmbk-app-engine' ),
				'dismiss'        => __( 'Not now', 'kmbk-app-engine' ),
				'gotIt'          => __( 'Got it', 'kmbk-app-engine' ),
				'offlineToast'   => __( 'You are offline — showing cached pages.', 'kmbk-app-engine' ),
				'onlineToast'    => __( 'Back online!', 'kmbk-app-engine' ),
				'updateToast'    => __( 'New version available', 'kmbk-app-engine' ),
				'reloadLabel'    => __( 'Refresh', 'kmbk-app-engine' ),
				'alreadyInstalled' => __( 'App Installed', 'kmbk-app-engine' ),
			),
		);

		/**
		 * Filter the frontend JS runtime configuration (e.g. Pro targeting rules & telemetry).
		 *
		 * @param array<string, mixed> $config   Frontend config.
		 * @param array<string, mixed> $settings Plugin settings.
		 */
		$config = (array) apply_filters( 'kmbk_app_engine_client_config', $config, $settings );

		wp_add_inline_script(
			'kmbk-app-engine-client',
			'window.kmbkAppEngineConfig = ' . wp_json_encode( $config ) . ';',
			'before'
		);
	}

	/**
	 * Render [kmbk_app_engine_install label="Install App" class=""] shortcode button.
	 *
	 * @param array<string, mixed> $atts Shortcode attributes.
	 */
	public function render_install_shortcode( $atts = array() ): string {
		$atts = shortcode_atts(
			array(
				'label' => (string) kmbk_app_engine()->get_setting( 'prompt_button_label', __( 'Install App', 'kmbk-app-engine' ) ),
				'class' => '',
			),
			(array) $atts,
			'kmbk_app_engine_install'
		);

		$theme = sanitize_hex_color( (string) kmbk_app_engine()->get_setting( 'theme_color', '#0f172a' ) ) ?: '#0f172a';
		$extra = sanitize_html_class( (string) $atts['class'] );

		return sprintf(
			'<button type="button" class="kmbkae-install-btn %s" data-kmbkae-install-trigger="1" style="--kmbkae-accent:%s;">%s</button>',
			esc_attr( $extra ),
			esc_attr( $theme ),
			esc_html( (string) $atts['label'] )
		);
	}
}
