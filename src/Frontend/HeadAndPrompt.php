<?php
/**
 * Frontend PWA <head> tags, iOS Splash Screens, Service Worker registration,
 * Android + iOS Install Prompt, Shortcode, and Gutenberg Install Button Block.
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
		add_action( 'init', array( $this, 'register_block' ) );
	}

	/**
	 * Register zero-build Gutenberg block: kmbk-app-engine/install-button.
	 */
	public function register_block(): void {
		if ( ! function_exists( 'register_block_type' ) ) {
			return;
		}

		wp_register_script(
			'kmbk-app-engine-block',
			'',
			array( 'wp-blocks', 'wp-element', 'wp-block-editor', 'wp-components', 'wp-i18n' ),
			KMBK_APP_ENGINE_VERSION,
			true
		);

		$block_js = <<<'JS'
(function (blocks, element, blockEditor, components, i18n) {
	var el = element.createElement;
	var __ = i18n.__;
	var InspectorControls = blockEditor.InspectorControls;
	var useBlockProps = blockEditor.useBlockProps;
	var PanelBody = components.PanelBody;
	var TextControl = components.TextControl;

	blocks.registerBlockType('kmbk-app-engine/install-button', {
		title: __('PWA Install Button', 'kmbk-app-engine'),
		description: __('Renders an App Engine install button for Android, Desktop, and iOS Safari.', 'kmbk-app-engine'),
		icon: 'smartphone',
		category: 'widgets',
		attributes: {
			label: { type: 'string', default: 'Install App' },
			className: { type: 'string', default: '' }
		},
		edit: function (props) {
			var blockProps = useBlockProps();
			return el(
				element.Fragment,
				null,
				el(
					InspectorControls,
					null,
					el(
						PanelBody,
						{ title: __('Install Button Settings', 'kmbk-app-engine'), initialOpen: true },
						el(TextControl, {
							label: __('Button Label', 'kmbk-app-engine'),
							value: props.attributes.label,
							onChange: function (val) { props.setAttributes({ label: val }); }
						})
					)
				),
				el(
					'div',
					blockProps,
					el(
						'button',
						{
							type: 'button',
							style: {
								display: 'inline-flex',
								alignItems: 'center',
								gap: '8px',
								padding: '10px 18px',
								borderRadius: '10px',
								border: 0,
								background: '#0f172a',
								color: '#ffffff',
								fontWeight: 600,
								cursor: 'default'
							}
						},
						props.attributes.label || __('Install App', 'kmbk-app-engine')
					)
				)
			);
		},
		save: function () {
			return null;
		}
	});
})(window.wp.blocks, window.wp.element, window.wp.blockEditor, window.wp.components, window.wp.i18n);
JS;

		wp_add_inline_script( 'kmbk-app-engine-block', $block_js );

		register_block_type(
			'kmbk-app-engine/install-button',
			array(
				'api_version'     => 2,
				'editor_script'   => 'kmbk-app-engine-block',
				'attributes'      => array(
					'label'     => array(
						'type'    => 'string',
						'default' => 'Install App',
					),
					'className' => array(
						'type'    => 'string',
						'default' => '',
					),
				),
				'render_callback' => array( $this, 'render_install_block' ),
			)
		);
	}

	/**
	 * Server-side render callback for the Gutenberg install button block.
	 *
	 * @param array<string, mixed> $attributes Block attributes.
	 */
	public function render_install_block( array $attributes ): string {
		return $this->render_install_shortcode(
			array(
				'label' => (string) ( $attributes['label'] ?? 'Install App' ),
				'class' => (string) ( $attributes['className'] ?? '' ),
			)
		);
	}

	/**
	 * Output Manifest link, light/dark theme-color, iOS meta tags, and iOS splash screens.
	 */
	public function render_head_tags(): void {
		$plugin   = kmbk_app_engine();
		$settings = $plugin->get_settings();
		if ( empty( $settings['enabled'] ) ) {
			return;
		}

		$theme      = sanitize_hex_color( (string) $settings['theme_color'] ) ?: '#0f172a';
		$theme_dark = sanitize_hex_color( (string) ( $settings['theme_color_dark'] ?? '' ) );
		$short      = (string) ( $settings['short_name'] ?: get_bloginfo( 'name' ) );
		$status_bar = in_array( $settings['ios_status_bar'] ?? 'default', array( 'default', 'black', 'black-translucent' ), true ) ? (string) $settings['ios_status_bar'] : 'default';
		$icons      = $plugin->icons->get_active_icons();
		$apple_url  = $icons['apple_180'] ?? ( $icons['icon_192'] ?? '' );

		echo "\n<!-- KMBK App Engine PWA -->\n";
		echo '<link rel="manifest" href="' . esc_url( $plugin->manifest_url() ) . '" />' . "\n";
		if ( $theme_dark ) {
			echo '<meta name="theme-color" media="(prefers-color-scheme: light)" content="' . esc_attr( $theme ) . '" />' . "\n";
			echo '<meta name="theme-color" media="(prefers-color-scheme: dark)" content="' . esc_attr( $theme_dark ) . '" />' . "\n";
		} else {
			echo '<meta name="theme-color" content="' . esc_attr( $theme ) . '" />' . "\n";
		}
		echo '<meta name="mobile-web-app-capable" content="yes" />' . "\n";
		echo '<meta name="apple-mobile-web-app-capable" content="yes" />' . "\n";
		echo '<meta name="apple-mobile-web-app-status-bar-style" content="' . esc_attr( $status_bar ) . '" />' . "\n";
		echo '<meta name="apple-mobile-web-app-title" content="' . esc_attr( $short ) . '" />' . "\n";
		if ( '' !== $apple_url ) {
			echo '<link rel="apple-touch-icon" sizes="180x180" href="' . esc_url( $apple_url ) . '" />' . "\n";
		}

		// Auto-generated branded iOS Splash Screens (apple-touch-startup-image).
		if ( ! empty( $settings['ios_splash_enabled'] ) && ! empty( $settings['generated_splashes'] ) && is_array( $settings['generated_splashes'] ) ) {
			foreach ( $settings['generated_splashes'] as $splash ) {
				if ( ! is_array( $splash ) || empty( $splash['url'] ) || empty( $splash['media'] ) ) {
					continue;
				}
				echo '<link rel="apple-touch-startup-image" media="' . esc_attr( (string) $splash['media'] ) . '" href="' . esc_url( (string) $splash['url'] ) . '" />' . "\n";
			}
		}

		/**
		 * Allow Pro add-on to output additional PWA head tags.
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
			'promptPosition'   => in_array( $settings['prompt_position'], array( 'bottom', 'top' ), true ) ? (string) $settings['prompt_position'] : 'bottom',
			'promptTheme'      => in_array( $settings['prompt_theme'] ?? 'auto', array( 'auto', 'light', 'dark' ), true ) ? (string) $settings['prompt_theme'] : 'auto',
			'promptTitle'      => (string) ( $settings['prompt_title'] ?: __( 'Install App', 'kmbk-app-engine' ) ),
			'promptSubtitle'   => (string) ( $settings['prompt_subtitle'] ?? '' ),
			'promptButton'     => (string) ( $settings['prompt_button_label'] ?: __( 'Install', 'kmbk-app-engine' ) ),
			'cooldownDays'     => max( 0, absint( $settings['prompt_cooldown_days'] ?? 14 ) ),
			'toastOffline'     => ! empty( $settings['toast_offline_enabled'] ),
			'toastUpdate'      => ! empty( $settings['toast_update_enabled'] ),
			'promptDelayMs'    => 2500,
			'minPageviews'     => 1,
			'minScrollPct'     => 0,
			'deviceTarget'     => 'all',
			'isLoggedIn'       => is_user_logged_in(),
			'i18n'             => array(
				'iosStep1'         => __( 'Tap the Share button in Safari', 'kmbk-app-engine' ),
				'iosStep2'         => __( 'Scroll down and tap "Add to Home Screen"', 'kmbk-app-engine' ),
				'iosStep3'         => __( 'Tap "Add" in the top-right corner', 'kmbk-app-engine' ),
				'dismiss'          => __( 'Not now', 'kmbk-app-engine' ),
				'gotIt'            => __( 'Got it', 'kmbk-app-engine' ),
				'offlineToast'     => __( 'You are offline — showing cached pages.', 'kmbk-app-engine' ),
				'onlineToast'      => __( 'Back online!', 'kmbk-app-engine' ),
				'updateToast'      => __( 'New version available', 'kmbk-app-engine' ),
				'reloadLabel'      => __( 'Refresh', 'kmbk-app-engine' ),
				'alreadyInstalled' => __( 'App Installed', 'kmbk-app-engine' ),
			),
		);

		/**
		 * Filter the frontend JS runtime configuration (e.g. Pro targeting rules, Push & telemetry).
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
