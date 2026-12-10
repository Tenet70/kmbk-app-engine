<?php
/**
 * Main KMBK App Engine orchestrator and settings store.
 *
 * @package KMBKAppEngine
 */

declare(strict_types=1);

namespace KMBKAppEngine;

use KMBKAppEngine\Admin\AdminPage;
use KMBKAppEngine\Cli\CliCommand;
use KMBKAppEngine\Frontend\HeadAndPrompt;
use KMBKAppEngine\Pwa\IconGenerator;
use KMBKAppEngine\Pwa\ManifestEndpoint;
use KMBKAppEngine\Pwa\OfflineEndpoint;
use KMBKAppEngine\Pwa\ServiceWorkerEndpoint;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Plugin {

	private static ?Plugin $instance = null;
	private bool $booted             = false;

	public IconGenerator $icons;
	public ManifestEndpoint $manifest;
	public ServiceWorkerEndpoint $service_worker;
	public OfflineEndpoint $offline;
	public HeadAndPrompt $frontend;
	public AdminPage $admin;

	public static function instance(): self {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	private function __construct() {}

	/**
	 * Plugin activation: seed defaults and register rewrite rules.
	 */
	public static function activate(): void {
		$existing = get_option( 'kmbk_app_engine_settings', array() );
		if ( ! is_array( $existing ) || empty( $existing ) ) {
			update_option( 'kmbk_app_engine_settings', self::default_settings() );
		}
		update_option( 'kmbk_app_engine_version', KMBK_APP_ENGINE_VERSION );

		ManifestEndpoint::register_rewrite_rules();
		ServiceWorkerEndpoint::register_rewrite_rules();
		OfflineEndpoint::register_rewrite_rules();
		flush_rewrite_rules();
	}

	/**
	 * Plugin deactivation: flush rewrite rules.
	 */
	public static function deactivate(): void {
		flush_rewrite_rules();
	}

	/**
	 * Default PWA settings.
	 *
	 * @return array<string, mixed>
	 */
	public static function default_settings(): array {
		$site_name  = (string) get_bloginfo( 'name' );
		$short_name = mb_substr( trim( $site_name ) ?: 'My App', 0, 12 );

		return array(
			'enabled'                     => 1,
			'app_name'                    => $site_name ?: 'My WordPress App',
			'short_name'                  => $short_name,
			'description'                 => (string) get_bloginfo( 'description' ),
			'start_url'                   => self::default_start_path(),
			'utm_enabled'                 => 1,
			'utm_source'                  => 'pwa',
			'utm_medium'                  => 'homescreen',
			'utm_campaign'                => '',
			'display'                     => 'standalone',
			'orientation'                 => 'any',
			'categories'                  => array(),
			'theme_color'                 => '#0f172a',
			'theme_color_dark'            => '',
			'background_color'            => '#ffffff',
			'ios_status_bar'              => 'default',
			'ios_splash_enabled'          => 1,
			'icon_attachment_id'          => 0,
			'icon_maskable_bg'            => '#ffffff',
			'generated_icons'             => array(),
			'generated_splashes'          => array(),
			'screenshot_mobile_id'        => 0,
			'screenshot_desktop_id'       => 0,
			'share_target_enabled'        => 0,
			'share_target_action'         => '/',
			'share_target_param_title'    => 's',
			'share_target_param_text'     => 'shared_text',
			'share_target_param_url'      => 'shared_url',
			'cache_strategy'              => 'balanced',
			'cache_version'               => '1',
			'max_image_entries'           => 60,
			'max_page_entries'            => 50,
			'max_asset_entries'           => 80,
			'cache_ttl_hours'             => 24,
			'navigation_preload'          => 1,
			'bypass_woocommerce'          => 1,
			'bypass_logged_in'            => 1,
			'clear_cache_on_auth'         => 1,
			'excluded_urls'               => "/wp-admin/\n/wp-login.php\n/wp-json/\n/cart\n/checkout\n/my-account",
			'offline_mode'                => 'builtin',
			'offline_page_id'             => 0,
			'offline_heading'             => 'You are currently offline',
			'offline_message'             => 'Check your internet connection and tap below to reconnect.',
			'prompt_enabled'              => 1,
			'prompt_ios_enabled'          => 1,
			'prompt_position'             => 'bottom',
			'prompt_theme'                => 'auto',
			'prompt_title'                => 'Install ' . ( $site_name ?: 'App' ),
			'prompt_subtitle'             => 'Add to your home screen for instant access & offline support.',
			'prompt_button_label'         => 'Install',
			'prompt_cooldown_days'        => 14,
			'toast_offline_enabled'       => 1,
			'toast_update_enabled'        => 1,
			'delete_data_on_uninstall'    => 0,
		);
	}

	/**
	 * Compute the relative site path (handles subdirectory installs cleanly, e.g. /main-staging/).
	 */
	public static function default_start_path(): string {
		$path = (string) wp_parse_url( home_url( '/' ), PHP_URL_PATH );
		return '' !== $path ? trailingslashit( $path ) : '/';
	}

	/**
	 * Boot all plugin components.
	 */
	public function boot(): void {
		if ( $this->booted ) {
			return;
		}
		$this->booted = true;

		$this->maybe_upgrade();

		$this->icons          = new IconGenerator();
		$this->manifest       = new ManifestEndpoint();
		$this->service_worker = new ServiceWorkerEndpoint();
		$this->offline        = new OfflineEndpoint();
		$this->frontend       = new HeadAndPrompt();
		$this->admin          = new AdminPage();

		$this->manifest->register_hooks();
		$this->service_worker->register_hooks();
		$this->offline->register_hooks();
		$this->frontend->register_hooks();

		// Flag browser to clear cached HTML pages after login/logout so logged-in & logged-out views never mix.
		add_action( 'wp_login', array( $this, 'flag_auth_cache_clear' ) );
		add_action( 'wp_logout', array( $this, 'flag_auth_cache_clear' ) );

		if ( is_admin() ) {
			$this->admin->register_hooks();
		}

		if ( defined( 'WP_CLI' ) && WP_CLI ) {
			CliCommand::register();
		}

		/**
		 * Fires after KMBK App Engine Free Core has booted.
		 */
		do_action( 'kmbk_app_engine_loaded', $this );
	}

	/**
	 * Run lightweight version upgrade routine.
	 */
	private function maybe_upgrade(): void {
		$stored = (string) get_option( 'kmbk_app_engine_version', '' );
		if ( KMBK_APP_ENGINE_VERSION !== $stored ) {
			update_option( 'kmbk_app_engine_version', KMBK_APP_ENGINE_VERSION );
			add_action(
				'init',
				static function (): void {
					flush_rewrite_rules( false );
				},
				99
			);
		}
	}

	/**
	 * Set a short-lived non-HttpOnly flag cookie so pwa-client.js tells the SW to clear cached HTML pages on auth change.
	 */
	public function flag_auth_cache_clear(): void {
		if ( empty( $this->get_setting( 'clear_cache_on_auth', 1 ) ) || headers_sent() ) {
			return;
		}
		setcookie(
			'kmbkae_clear_pages',
			'1',
			array(
				'expires'  => time() + 120,
				'path'     => self::default_start_path(),
				'secure'   => is_ssl(),
				'httponly' => false,
				'samesite' => 'Lax',
			)
		);
	}

	/**
	 * Return all merged settings.
	 *
	 * @return array<string, mixed>
	 */
	public function get_settings(): array {
		$saved = get_option( 'kmbk_app_engine_settings', array() );
		if ( ! is_array( $saved ) ) {
			$saved = array();
		}
		return array_merge( self::default_settings(), $saved );
	}

	/**
	 * Return a single setting value.
	 *
	 * @param string $key     Setting key.
	 * @param mixed  $default Fallback value.
	 * @return mixed
	 */
	public function get_setting( string $key, $default = null ) {
		$settings = $this->get_settings();
		return array_key_exists( $key, $settings ) ? $settings[ $key ] : $default;
	}

	/**
	 * Update and persist merged settings.
	 *
	 * @param array<string, mixed> $partial Partial settings to merge.
	 */
	public function update_settings( array $partial ): void {
		$merged = array_merge( $this->get_settings(), $partial );
		update_option( 'kmbk_app_engine_settings', $merged );
	}

	/**
	 * Check whether KMBK App Engine Pro is active and licensed.
	 */
	public function is_pro_active(): bool {
		return (bool) apply_filters( 'kmbk_app_engine_is_pro_active', false );
	}

	/**
	 * Check whether a specific Pro feature entitlement is unlocked.
	 */
	public function has_feature( string $feature ): bool {
		return (bool) apply_filters( 'kmbk_app_engine_has_feature', false, $feature );
	}

	/**
	 * URL for the dynamic Web App Manifest.
	 */
	public function manifest_url(): string {
		if ( '' !== (string) get_option( 'permalink_structure', '' ) ) {
			return home_url( '/kmbk-app-manifest.webmanifest' );
		}
		return add_query_arg( 'kmbk_app_engine_manifest', '1', home_url( '/' ) );
	}

	/**
	 * URL for the dynamic root-scoped Service Worker.
	 */
	public function sw_url(): string {
		if ( '' !== (string) get_option( 'permalink_structure', '' ) ) {
			return home_url( '/kmbk-app-sw.js' );
		}
		return add_query_arg( 'kmbk_app_engine_sw', '1', home_url( '/' ) );
	}

	/**
	 * URL for the Offline Fallback Page.
	 */
	public function offline_url(): string {
		$mode = (string) $this->get_setting( 'offline_mode', 'builtin' );
		if ( 'page' === $mode ) {
			$page_id = absint( $this->get_setting( 'offline_page_id', 0 ) );
			if ( $page_id > 0 ) {
				$permalink = get_permalink( $page_id );
				if ( is_string( $permalink ) && '' !== $permalink ) {
					return $permalink;
				}
			}
		}

		if ( '' !== (string) get_option( 'permalink_structure', '' ) ) {
			return home_url( '/kmbk-app-offline/' );
		}
		return add_query_arg( 'kmbk_app_engine_offline', '1', home_url( '/' ) );
	}
}
