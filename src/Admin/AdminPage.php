<?php
/**
 * KMBK App Engine WP Admin Dashboard
 * (Live Health Check + Endpoint Probes + Conflict Detector, Identity & Icons/Splashes/Screenshots,
 * Caching & Offline, Install Prompt, and Settings Export/Import).
 *
 * @package KMBKAppEngine\Admin
 */

declare(strict_types=1);

namespace KMBKAppEngine\Admin;

use KMBKAppEngine\Plugin;
use KMBKAppEngine\Pwa\ManifestEndpoint;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class AdminPage {

	public function register_hooks(): void {
		add_action( 'admin_menu', array( $this, 'register_menu' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_assets' ) );
		add_action( 'admin_post_kmbkae_save_settings', array( $this, 'handle_save_settings' ) );
		add_action( 'admin_post_kmbkae_quick_action', array( $this, 'handle_quick_action' ) );
		add_action( 'admin_post_kmbkae_export_settings', array( $this, 'handle_export_settings' ) );
		add_action( 'admin_post_kmbkae_import_settings', array( $this, 'handle_import_settings' ) );
	}

	public function register_menu(): void {
		add_menu_page(
			__( 'KMBK App Engine', 'kmbk-app-engine' ),
			__( 'KMBK App Engine', 'kmbk-app-engine' ),
			'manage_options',
			'kmbk-app-engine',
			array( $this, 'render_page' ),
			'dashicons-smartphone',
			62
		);
	}

	public function enqueue_assets( string $hook ): void {
		if ( false === strpos( $hook, 'kmbk-app-engine' ) ) {
			return;
		}

		wp_enqueue_media();
		wp_enqueue_style(
			'kmbk-app-engine-admin',
			KMBK_APP_ENGINE_URL . 'assets/css/admin.css',
			array(),
			KMBK_APP_ENGINE_VERSION
		);
		wp_enqueue_script(
			'kmbk-app-engine-admin',
			KMBK_APP_ENGINE_URL . 'assets/js/admin.js',
			array( 'jquery' ),
			KMBK_APP_ENGINE_VERSION,
			true
		);
	}

	/**
	 * Build the list of admin tabs (extensible by KMBK App Engine Pro).
	 *
	 * @return array<string, string>
	 */
	private function get_tabs(): array {
		$tabs = array(
			'health'   => __( 'Health & Setup', 'kmbk-app-engine' ),
			'identity' => __( 'App Identity & Icons', 'kmbk-app-engine' ),
			'caching'  => __( 'Caching & Offline', 'kmbk-app-engine' ),
			'prompt'   => __( 'Install Prompt', 'kmbk-app-engine' ),
		);

		return (array) apply_filters( 'kmbk_app_engine_admin_tabs', $tabs );
	}

	/**
	 * Probe live Manifest and Service Worker endpoints via HTTP HEAD/GET to verify real server headers.
	 *
	 * @param bool $force Bypass transient cache.
	 * @return array<string, array{ok: bool, code: int, note: string}>
	 */
	private function run_live_endpoint_probes( bool $force = false ): array {
		if ( ! $force ) {
			$cached = get_transient( 'kmbk_app_engine_live_probe' );
			if ( is_array( $cached ) ) {
				return $cached;
			}
		}

		$plugin = kmbk_app_engine();
		$args   = array(
			'timeout'     => 6,
			'redirection' => 2,
			'sslverify'   => false,
		);

		$results = array();

		// 1. Manifest probe.
		$m_res = wp_remote_get( $plugin->manifest_url(), $args );
		if ( is_wp_error( $m_res ) ) {
			$results['manifest'] = array(
				'ok'   => false,
				'code' => 0,
				/* translators: %s: Error message from wp_remote_get. */
				'note' => sprintf( __( 'Could not reach manifest (%s). Check firewall or loopback requests.', 'kmbk-app-engine' ), $m_res->get_error_message() ),
			);
		} else {
			$code = (int) wp_remote_retrieve_response_code( $m_res );
			$ct   = strtolower( (string) wp_remote_retrieve_header( $m_res, 'content-type' ) );
			$body = json_decode( (string) wp_remote_retrieve_body( $m_res ), true );
			$ok   = ( 200 === $code ) && is_array( $body ) && ! empty( $body['name'] );
			$results['manifest'] = array(
				'ok'   => $ok,
				'code' => $code,
				'note' => $ok
					/* translators: %s: Content-Type header value. */
					? sprintf( __( 'HTTP 200 OK (%s) — Valid JSON manifest returned.', 'kmbk-app-engine' ), $ct ?: 'application/manifest+json' )
					/* translators: 1: HTTP status code, 2: Content-Type header value. */
					: sprintf( __( 'HTTP %1$d (%2$s) — Manifest did not return valid JSON. Try Flush Rewrite Rules.', 'kmbk-app-engine' ), $code, $ct ),
			);
		}

		// 2. Service Worker probe.
		$sw_res = wp_remote_head( $plugin->sw_url(), $args );
		if ( is_wp_error( $sw_res ) ) {
			$results['sw'] = array(
				'ok'   => false,
				'code' => 0,
				/* translators: %s: Error message from wp_remote_head. */
				'note' => sprintf( __( 'Could not reach Service Worker (%s).', 'kmbk-app-engine' ), $sw_res->get_error_message() ),
			);
		} else {
			$code    = (int) wp_remote_retrieve_response_code( $sw_res );
			$ct      = strtolower( (string) wp_remote_retrieve_header( $sw_res, 'content-type' ) );
			$allowed = (string) wp_remote_retrieve_header( $sw_res, 'service-worker-allowed' );
			$ok      = ( 200 === $code ) && false !== strpos( $ct, 'javascript' ) && '' !== $allowed;
			$results['sw'] = array(
				'ok'   => $ok,
				'code' => $code,
				'note' => $ok
					/* translators: 1: Content-Type header value, 2: Service-Worker-Allowed header value. */
					? sprintf( __( 'HTTP 200 OK (%1$s, Service-Worker-Allowed: %2$s).', 'kmbk-app-engine' ), $ct, $allowed )
					/* translators: 1: HTTP status code, 2: Content-Type header value, 3: Service-Worker-Allowed header value. */
					: sprintf( __( 'HTTP %1$d (Content-Type: %2$s, Service-Worker-Allowed: %3$s) — Check Nginx/CDN rewrite or header rules.', 'kmbk-app-engine' ), $code, $ct ?: 'missing', $allowed ?: 'missing' ),
			);
		}

		set_transient( 'kmbk_app_engine_live_probe', $results, 300 );
		return $results;
	}

	/**
	 * Detect active WordPress plugins known to register competing Service Workers.
	 *
	 * @return array<int, string>
	 */
	private function detect_conflicting_plugins(): array {
		$active = (array) get_option( 'active_plugins', array() );
		$known  = array(
			'super-progressive-web-apps/'        => 'SuperPWA',
			'pwa-for-wp/'                        => 'PWA for WP & AMP',
			'pwa/pwa.php'                        => 'WordPress PWA Feature Plugin',
			'onesignal-free-web-push-notifications/' => 'OneSignal Web Push',
			'webpushr-web-push-notifications/'   => 'WebPushr',
			'progressier/'                       => 'Progressier',
		);

		$found = array();
		foreach ( $active as $plugin_file ) {
			foreach ( $known as $needle => $label ) {
				if ( false !== strpos( (string) $plugin_file, $needle ) ) {
					$found[] = $label;
				}
			}
		}
		return array_values( array_unique( $found ) );
	}

	/**
	 * Handle quick actions (bump SW cache version, flush rewrite rules, or run live probe).
	 */
	public function handle_quick_action(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Unauthorized.', 'kmbk-app-engine' ) );
		}
		check_admin_referer( 'kmbkae_quick_action', 'kmbkae_quick_nonce' );

		$act    = sanitize_key( (string) wp_unslash( $_POST['kmbkae_action'] ?? '' ) );
		$plugin = kmbk_app_engine();
		$msg    = 'updated';

		if ( 'bump_cache' === $act ) {
			$cur = absint( $plugin->get_setting( 'cache_version', '1' ) );
			$plugin->update_settings( array( 'cache_version' => (string) ( $cur + 1 ) ) );
			$msg = 'cache_bumped';
		} elseif ( 'flush_rewrites' === $act ) {
			flush_rewrite_rules();
			delete_transient( 'kmbk_app_engine_live_probe' );
			$msg = 'rewrites_flushed';
		} elseif ( 'run_probe' === $act ) {
			$this->run_live_endpoint_probes( true );
			$msg = 'probe_refreshed';
		}

		wp_safe_redirect(
			add_query_arg(
				array(
					'page'       => 'kmbk-app-engine',
					'tab'        => 'health',
					'kmbkae_msg' => $msg,
				),
				admin_url( 'admin.php' )
			)
		);
		exit;
	}

	/**
	 * Export core + Pro settings as a downloadable JSON file.
	 */
	public function handle_export_settings(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Unauthorized.', 'kmbk-app-engine' ) );
		}
		check_admin_referer( 'kmbkae_export_settings', 'kmbkae_export_nonce' );

		$payload = array(
			'plugin'      => 'kmbk-app-engine',
			'version'     => KMBK_APP_ENGINE_VERSION,
			'exported_at' => gmdate( 'c' ),
			'core'        => kmbk_app_engine()->get_settings(),
			'pro'         => get_option( 'kmbk_app_engine_pro_settings', array() ),
		);

		nocache_headers();
		header( 'Content-Type: application/json; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="kmbk-app-engine-settings-' . gmdate( 'Ymd' ) . '.json"' );
		echo wp_json_encode( $payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES );
		exit;
	}

	/**
	 * Import core + Pro settings from uploaded JSON file.
	 */
	public function handle_import_settings(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Unauthorized.', 'kmbk-app-engine' ) );
		}
		check_admin_referer( 'kmbkae_import_settings', 'kmbkae_import_nonce' );

		$msg      = 'import_error';
		$tmp_name = isset( $_FILES['kmbkae_import_file']['tmp_name'] ) ? sanitize_text_field( wp_unslash( $_FILES['kmbkae_import_file']['tmp_name'] ) ) : '';
		if ( '' !== $tmp_name && is_uploaded_file( $tmp_name ) ) {
			require_once ABSPATH . 'wp-admin/includes/file.php';
			WP_Filesystem();
			global $wp_filesystem;
			$raw  = ( $wp_filesystem instanceof \WP_Filesystem_Base ) ? $wp_filesystem->get_contents( $tmp_name ) : false;
			$data = is_string( $raw ) ? json_decode( $raw, true ) : null;
			if ( is_array( $data ) && ! empty( $data['core'] ) && is_array( $data['core'] ) ) {
				$allowed_keys = array_keys( Plugin::default_settings() );
				$filtered     = array_intersect_key( $data['core'], array_flip( $allowed_keys ) );
				kmbk_app_engine()->update_settings( $filtered );
				if ( ! empty( $data['pro'] ) && is_array( $data['pro'] ) ) {
					update_option( 'kmbk_app_engine_pro_settings', $data['pro'] );
				}
				delete_transient( 'kmbk_app_engine_live_probe' );
				$msg = 'imported';
			}
		}

		wp_safe_redirect(
			add_query_arg(
				array(
					'page'       => 'kmbk-app-engine',
					'tab'        => 'health',
					'kmbkae_msg' => $msg,
				),
				admin_url( 'admin.php' )
			)
		);
		exit;
	}

	/**
	 * Save tab-scoped settings safely.
	 */
	public function handle_save_settings(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Unauthorized.', 'kmbk-app-engine' ) );
		}
		check_admin_referer( 'kmbkae_save_settings', 'kmbkae_settings_nonce' );

		$tab    = sanitize_key( (string) wp_unslash( $_POST['kmbkae_tab'] ?? 'identity' ) );
		$plugin = kmbk_app_engine();
		$update = array();

		if ( 'identity' === $tab ) {
			$icon_id        = absint( $_POST['icon_attachment_id'] ?? 0 );
			$maskable_bg    = sanitize_hex_color( (string) wp_unslash( $_POST['icon_maskable_bg'] ?? '#ffffff' ) ) ?: '#ffffff';
			$bg_color       = sanitize_hex_color( (string) wp_unslash( $_POST['background_color'] ?? '#ffffff' ) ) ?: '#ffffff';
			$splash_enabled = ! empty( $_POST['ios_splash_enabled'] ) ? 1 : 0;
			$prev_id        = absint( $plugin->get_setting( 'icon_attachment_id', 0 ) );
			$prev_bg        = (string) $plugin->get_setting( 'icon_maskable_bg', '#ffffff' );
			$prev_splash_bg = (string) $plugin->get_setting( 'background_color', '#ffffff' );
			$prev_splashes  = $plugin->get_setting( 'generated_splashes', array() );

			$raw_cats   = isset( $_POST['categories'] ) && is_array( $_POST['categories'] ) ? array_map( 'sanitize_key', wp_unslash( $_POST['categories'] ) ) : array();
			$valid_cats = array_values( array_intersect( $raw_cats, ManifestEndpoint::allowed_categories() ) );

			$status_bar = sanitize_key( (string) wp_unslash( $_POST['ios_status_bar'] ?? 'default' ) );
			if ( ! in_array( $status_bar, array( 'default', 'black', 'black-translucent' ), true ) ) {
				$status_bar = 'default';
			}

			$dark_color_raw = trim( (string) wp_unslash( $_POST['theme_color_dark'] ?? '' ) );
			$dark_enabled   = ! empty( $_POST['theme_color_dark_enabled'] );

			$update = array(
				'enabled'                  => ! empty( $_POST['enabled'] ) ? 1 : 0,
				'app_name'                 => sanitize_text_field( (string) wp_unslash( $_POST['app_name'] ?? '' ) ),
				'short_name'               => mb_substr( sanitize_text_field( (string) wp_unslash( $_POST['short_name'] ?? '' ) ), 0, 16 ),
				'description'              => sanitize_text_field( (string) wp_unslash( $_POST['description'] ?? '' ) ),
				'start_url'                => sanitize_text_field( (string) wp_unslash( $_POST['start_url'] ?? Plugin::default_start_path() ) ),
				'utm_enabled'              => ! empty( $_POST['utm_enabled'] ) ? 1 : 0,
				'utm_source'               => sanitize_key( (string) wp_unslash( $_POST['utm_source'] ?? 'pwa' ) ),
				'utm_medium'               => sanitize_key( (string) wp_unslash( $_POST['utm_medium'] ?? 'homescreen' ) ),
				'utm_campaign'             => sanitize_key( (string) wp_unslash( $_POST['utm_campaign'] ?? '' ) ),
				'display'                  => in_array( sanitize_key( (string) wp_unslash( $_POST['display'] ?? 'standalone' ) ), array( 'standalone', 'fullscreen', 'minimal-ui', 'browser' ), true ) ? sanitize_key( (string) wp_unslash( $_POST['display'] ?? 'standalone' ) ) : 'standalone',
				'orientation'              => in_array( sanitize_key( (string) wp_unslash( $_POST['orientation'] ?? 'any' ) ), array( 'any', 'portrait', 'landscape', 'natural' ), true ) ? sanitize_key( (string) wp_unslash( $_POST['orientation'] ?? 'any' ) ) : 'any',
				'categories'               => $valid_cats,
				'theme_color'              => sanitize_hex_color( (string) wp_unslash( $_POST['theme_color'] ?? '#0f172a' ) ) ?: '#0f172a',
				'theme_color_dark'         => $dark_enabled ? ( sanitize_hex_color( $dark_color_raw ) ?: '#0f172a' ) : '',
				'background_color'         => $bg_color,
				'ios_status_bar'           => $status_bar,
				'ios_splash_enabled'       => $splash_enabled,
				'icon_attachment_id'       => $icon_id,
				'icon_maskable_bg'         => $maskable_bg,
				'screenshot_mobile_id'     => absint( $_POST['screenshot_mobile_id'] ?? 0 ),
				'screenshot_desktop_id'    => absint( $_POST['screenshot_desktop_id'] ?? 0 ),
				'share_target_enabled'     => ! empty( $_POST['share_target_enabled'] ) ? 1 : 0,
				'share_target_action'      => sanitize_text_field( (string) wp_unslash( $_POST['share_target_action'] ?? '/' ) ),
				'share_target_param_title' => sanitize_key( (string) wp_unslash( $_POST['share_target_param_title'] ?? 's' ) ),
				'share_target_param_text'  => sanitize_key( (string) wp_unslash( $_POST['share_target_param_text'] ?? 'shared_text' ) ),
				'share_target_param_url'   => sanitize_key( (string) wp_unslash( $_POST['share_target_param_url'] ?? 'shared_url' ) ),
			);

			$force_regen = ! empty( $_POST['kmbkae_regen_icons'] );
			if ( $icon_id > 0 && ( $icon_id !== $prev_id || $maskable_bg !== $prev_bg || $force_regen ) ) {
				$generated = $plugin->icons->generate_from_attachment( $icon_id, $maskable_bg );
				if ( ! empty( $generated ) ) {
					$update['generated_icons'] = $generated;
				}
			} elseif ( 0 === $icon_id ) {
				$update['generated_icons']    = array();
				$update['generated_splashes'] = array();
			}

			if ( $icon_id > 0 && $splash_enabled && ( $icon_id !== $prev_id || $bg_color !== $prev_splash_bg || empty( $prev_splashes ) || $force_regen ) ) {
				$update['generated_splashes'] = $plugin->icons->generate_ios_splashes( $icon_id, $bg_color );
			} elseif ( ! $splash_enabled ) {
				$update['generated_splashes'] = array();
			}
		} elseif ( 'caching' === $tab ) {
			$strategy = sanitize_key( (string) wp_unslash( $_POST['cache_strategy'] ?? 'balanced' ) );
			if ( ! in_array( $strategy, array( 'balanced', 'fresh', 'offline' ), true ) ) {
				$strategy = 'balanced';
			}

			$update = array(
				'cache_strategy'           => $strategy,
				'max_image_entries'        => max( 10, min( 300, absint( $_POST['max_image_entries'] ?? 60 ) ) ),
				'max_page_entries'         => max( 10, min( 200, absint( $_POST['max_page_entries'] ?? 50 ) ) ),
				'max_asset_entries'        => max( 20, min( 300, absint( $_POST['max_asset_entries'] ?? 80 ) ) ),
				'cache_ttl_hours'          => max( 1, min( 720, absint( $_POST['cache_ttl_hours'] ?? 24 ) ) ),
				'navigation_preload'       => ! empty( $_POST['navigation_preload'] ) ? 1 : 0,
				'bypass_woocommerce'       => ! empty( $_POST['bypass_woocommerce'] ) ? 1 : 0,
				'bypass_logged_in'         => ! empty( $_POST['bypass_logged_in'] ) ? 1 : 0,
				'clear_cache_on_auth'      => ! empty( $_POST['clear_cache_on_auth'] ) ? 1 : 0,
				'excluded_urls'            => sanitize_textarea_field( (string) wp_unslash( $_POST['excluded_urls'] ?? '' ) ),
				'offline_mode'             => ( 'page' === sanitize_key( (string) wp_unslash( $_POST['offline_mode'] ?? 'builtin' ) ) ) ? 'page' : 'builtin',
				'offline_page_id'          => absint( $_POST['offline_page_id'] ?? 0 ),
				'offline_heading'          => sanitize_text_field( (string) wp_unslash( $_POST['offline_heading'] ?? '' ) ),
				'offline_message'          => sanitize_textarea_field( (string) wp_unslash( $_POST['offline_message'] ?? '' ) ),
				'toast_offline_enabled'    => ! empty( $_POST['toast_offline_enabled'] ) ? 1 : 0,
				'toast_update_enabled'     => ! empty( $_POST['toast_update_enabled'] ) ? 1 : 0,
				'delete_data_on_uninstall' => ! empty( $_POST['delete_data_on_uninstall'] ) ? 1 : 0,
			);
		} elseif ( 'prompt' === $tab ) {
			$theme_mode = sanitize_key( (string) wp_unslash( $_POST['prompt_theme'] ?? 'auto' ) );
			if ( ! in_array( $theme_mode, array( 'auto', 'light', 'dark' ), true ) ) {
				$theme_mode = 'auto';
			}

			$update = array(
				'prompt_enabled'       => ! empty( $_POST['prompt_enabled'] ) ? 1 : 0,
				'prompt_ios_enabled'   => ! empty( $_POST['prompt_ios_enabled'] ) ? 1 : 0,
				'prompt_position'      => ( 'top' === sanitize_key( (string) wp_unslash( $_POST['prompt_position'] ?? 'bottom' ) ) ) ? 'top' : 'bottom',
				'prompt_theme'         => $theme_mode,
				'prompt_title'         => sanitize_text_field( (string) wp_unslash( $_POST['prompt_title'] ?? '' ) ),
				'prompt_subtitle'      => sanitize_text_field( (string) wp_unslash( $_POST['prompt_subtitle'] ?? '' ) ),
				'prompt_button_label'  => sanitize_text_field( (string) wp_unslash( $_POST['prompt_button_label'] ?? 'Install' ) ),
				'prompt_cooldown_days' => max( 0, min( 365, absint( $_POST['prompt_cooldown_days'] ?? 14 ) ) ),
			);
		}

		if ( ! empty( $update ) ) {
			$plugin->update_settings( $update );
			delete_transient( 'kmbk_app_engine_live_probe' );
		}

		wp_safe_redirect(
			add_query_arg(
				array(
					'page'       => 'kmbk-app-engine',
					'tab'        => $tab,
					'kmbkae_msg' => 'saved',
				),
				admin_url( 'admin.php' )
			)
		);
		exit;
	}

	/**
	 * Render the admin interface.
	 */
	public function render_page(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		$plugin     = kmbk_app_engine();
		$settings   = $plugin->get_settings();
		$tabs       = $this->get_tabs();
		$active_tab = sanitize_key( (string) wp_unslash( $_GET['tab'] ?? 'health' ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( ! isset( $tabs[ $active_tab ] ) ) {
			$active_tab = 'health';
		}

		$msg = sanitize_key( (string) wp_unslash( $_GET['kmbkae_msg'] ?? '' ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		?>
		<div class="wrap kmbkae-admin-wrap">
			<div class="kmbkae-header">
				<div>
					<span class="kmbkae-eyebrow"><?php esc_html_e( 'KMBK ENGINE SERIES • PWA v', 'kmbk-app-engine' ); ?><?php echo esc_html( KMBK_APP_ENGINE_VERSION ); ?></span>
					<h1>
						<?php esc_html_e( 'KMBK App Engine', 'kmbk-app-engine' ); ?>
						<?php if ( $plugin->is_pro_active() ) : ?>
							<span class="kmbkae-pill kmbkae-pill--pro"><?php esc_html_e( 'PRO', 'kmbk-app-engine' ); ?></span>
						<?php else : ?>
							<span class="kmbkae-pill"><?php esc_html_e( 'FREE', 'kmbk-app-engine' ); ?></span>
						<?php endif; ?>
					</h1>
				</div>
				<div class="kmbkae-header-links">
					<a class="button" href="<?php echo esc_url( $plugin->manifest_url() ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'View Manifest JSON', 'kmbk-app-engine' ); ?></a>
					<a class="button" href="<?php echo esc_url( $plugin->sw_url() ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'View Service Worker', 'kmbk-app-engine' ); ?></a>
					<a class="button" href="<?php echo esc_url( $plugin->offline_url() ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Preview Offline Page', 'kmbk-app-engine' ); ?></a>
				</div>
			</div>

			<?php if ( 'saved' === $msg ) : ?>
				<div class="kmbkae-alert kmbkae-alert--success"><?php esc_html_e( 'Settings saved successfully.', 'kmbk-app-engine' ); ?></div>
			<?php elseif ( 'cache_bumped' === $msg ) : ?>
				<div class="kmbkae-alert kmbkae-alert--success"><?php esc_html_e( 'Service Worker cache version incremented — active visitors will refresh cleanly on next load.', 'kmbk-app-engine' ); ?></div>
			<?php elseif ( 'rewrites_flushed' === $msg ) : ?>
				<div class="kmbkae-alert kmbkae-alert--success"><?php esc_html_e( 'WordPress rewrite rules flushed.', 'kmbk-app-engine' ); ?></div>
			<?php elseif ( 'probe_refreshed' === $msg ) : ?>
				<div class="kmbkae-alert kmbkae-alert--success"><?php esc_html_e( 'Live HTTP endpoint probes refreshed.', 'kmbk-app-engine' ); ?></div>
			<?php elseif ( 'imported' === $msg ) : ?>
				<div class="kmbkae-alert kmbkae-alert--success"><?php esc_html_e( 'Settings imported from JSON successfully.', 'kmbk-app-engine' ); ?></div>
			<?php elseif ( 'import_error' === $msg ) : ?>
				<div class="kmbkae-alert kmbkae-alert--error"><?php esc_html_e( 'Could not import JSON settings. Please upload a valid KMBK App Engine export file.', 'kmbk-app-engine' ); ?></div>
			<?php endif; ?>

			<nav class="kmbkae-tabs">
				<?php foreach ( $tabs as $slug => $label ) : ?>
					<a href="<?php echo esc_url( admin_url( 'admin.php?page=kmbk-app-engine&tab=' . $slug ) ); ?>" class="kmbkae-tab <?php echo $active_tab === $slug ? 'is-active' : ''; ?>">
						<?php echo esc_html( $label ); ?>
					</a>
				<?php endforeach; ?>
			</nav>

			<div class="kmbkae-body">
				<?php
				if ( 'health' === $active_tab ) {
					$this->render_health_tab( $settings );
				} elseif ( 'identity' === $active_tab ) {
					$this->render_identity_tab( $settings );
				} elseif ( 'caching' === $active_tab ) {
					$this->render_caching_tab( $settings );
				} elseif ( 'prompt' === $active_tab ) {
					$this->render_prompt_tab( $settings );
				} else {
					/**
					 * Render custom tab added by KMBK App Engine Pro.
					 */
					do_action( 'kmbk_app_engine_render_tab_' . $active_tab, $settings );
				}
				?>
			</div>
		</div>
		<?php
	}

	/**
	 * @param array<string, mixed> $s Settings.
	 */
	private function render_health_tab( array $s ): void {
		$plugin    = kmbk_app_engine();
		$icons     = $plugin->icons->get_active_icons();
		$splashes  = is_array( $s['generated_splashes'] ?? null ) ? $s['generated_splashes'] : array();
		$https     = is_ssl() || 0 === strpos( home_url(), 'https://' );
		$probes    = $this->run_live_endpoint_probes( false );
		$conflicts = $this->detect_conflicting_plugins();

		$checks = array(
			array(
				'label' => __( 'HTTPS Active', 'kmbk-app-engine' ),
				'ok'    => $https,
				'note'  => $https ? __( 'Required for Service Workers & PWA installs — active.', 'kmbk-app-engine' ) : __( 'HTTPS is required for Service Workers in production.', 'kmbk-app-engine' ),
			),
			array(
				'label' => __( 'PWA Engine Enabled', 'kmbk-app-engine' ),
				'ok'    => ! empty( $s['enabled'] ),
				'note'  => ! empty( $s['enabled'] ) ? __( 'Manifest, meta tags, and Service Worker are live.', 'kmbk-app-engine' ) : __( 'Currently paused under App Identity & Icons.', 'kmbk-app-engine' ),
			),
			array(
				'label' => __( 'Live Manifest Endpoint Probe', 'kmbk-app-engine' ),
				'ok'    => ! empty( $probes['manifest']['ok'] ),
				'note'  => (string) ( $probes['manifest']['note'] ?? '' ),
			),
			array(
				'label' => __( 'Live Service Worker Header Probe', 'kmbk-app-engine' ),
				'ok'    => ! empty( $probes['sw']['ok'] ),
				'note'  => (string) ( $probes['sw']['note'] ?? '' ),
			),
			array(
				'label' => __( 'App Icons (192×192, 512×512, Maskable & iOS)', 'kmbk-app-engine' ),
				'ok'    => ! empty( $icons['icon_192'] ) && ! empty( $icons['icon_512'] ) && ! empty( $icons['maskable_512'] ) && ! empty( $icons['apple_180'] ),
				'note'  => ( ! empty( $icons['maskable_512'] ) && ! empty( $icons['apple_180'] ) )
					/* translators: %d: Number of generated iOS splash screens. */
					? sprintf( __( 'All PNG icons ready (%d iOS splash screens generated).', 'kmbk-app-engine' ), count( $splashes ) )
					: __( 'Upload a 512×512 PNG under App Identity & Icons to auto-generate standard, maskable, Apple Touch & iOS splash screens.', 'kmbk-app-engine' ),
			),
			array(
				'label' => __( 'No Conflicting PWA / Push Service Workers', 'kmbk-app-engine' ),
				'ok'    => empty( $conflicts ),
				'note'  => empty( $conflicts )
					? __( 'No competing Service Worker plugins detected.', 'kmbk-app-engine' )
					/* translators: %s: Comma-separated list of conflicting plugin names. */
					: sprintf( __( 'Potential Service Worker conflict detected with: %s.', 'kmbk-app-engine' ), implode( ', ', $conflicts ) ),
			),
		);

		$passed = count( array_filter( $checks, static fn( array $c ): bool => $c['ok'] ) );
		?>
		<div class="kmbkae-grid-2">
			<div class="kmbkae-panel">
				<div class="kmbkae-panel-header">
					<h2><?php esc_html_e( 'Live PWA Readiness Health Check', 'kmbk-app-engine' ); ?></h2>
					<span class="kmbkae-badge <?php echo $passed === count( $checks ) ? 'kmbkae-badge--ok' : 'kmbkae-badge--warn'; ?>">
						<?php echo esc_html( sprintf( '%d / %d Ready', $passed, count( $checks ) ) ); ?>
					</span>
				</div>
				<ul class="kmbkae-checklist">
					<?php foreach ( $checks as $c ) : ?>
						<li class="<?php echo $c['ok'] ? 'is-ok' : 'is-warn'; ?>">
							<span class="kmbkae-dot"></span>
							<div>
								<strong><?php echo esc_html( $c['label'] ); ?></strong>
								<p><?php echo esc_html( $c['note'] ); ?></p>
							</div>
						</li>
					<?php endforeach; ?>
				</ul>

				<div class="kmbkae-actions-bar">
					<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="display:inline-block;">
						<input type="hidden" name="action" value="kmbkae_quick_action" />
						<input type="hidden" name="kmbkae_action" value="bump_cache" />
						<?php wp_nonce_field( 'kmbkae_quick_action', 'kmbkae_quick_nonce' ); ?>
						<button type="submit" class="button button-primary">
							<?php
							/* translators: %s: Service Worker cache version string. */
							echo esc_html( sprintf( __( 'Clear & Bump SW Cache (v%s)', 'kmbk-app-engine' ), (string) $s['cache_version'] ) );
							?>
						</button>
					</form>
					<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="display:inline-block;">
						<input type="hidden" name="action" value="kmbkae_quick_action" />
						<input type="hidden" name="kmbkae_action" value="run_probe" />
						<?php wp_nonce_field( 'kmbkae_quick_action', 'kmbkae_quick_nonce' ); ?>
						<button type="submit" class="button"><?php esc_html_e( 'Re-Run Live Probe', 'kmbk-app-engine' ); ?></button>
					</form>
					<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="display:inline-block;">
						<input type="hidden" name="action" value="kmbkae_quick_action" />
						<input type="hidden" name="kmbkae_action" value="flush_rewrites" />
						<?php wp_nonce_field( 'kmbkae_quick_action', 'kmbkae_quick_nonce' ); ?>
						<button type="submit" class="button"><?php esc_html_e( 'Flush Rewrite Rules', 'kmbk-app-engine' ); ?></button>
					</form>
				</div>
			</div>

			<div class="kmbkae-panel">
				<h2><?php esc_html_e( 'Live Install Preview', 'kmbk-app-engine' ); ?></h2>
				<div class="kmbkae-phone-preview" style="--kmbkae-theme:<?php echo esc_attr( (string) $s['theme_color'] ); ?>;">
					<div class="kmbkae-phone-bar">
						<span>9:41</span>
						<span><?php echo esc_html( (string) $s['short_name'] ); ?></span>
					</div>
					<div class="kmbkae-phone-body">
						<div class="kmbkae-phone-banner">
							<?php if ( ! empty( $icons['icon_192'] ) ) : ?>
								<img src="<?php echo esc_url( $icons['icon_192'] ); ?>" alt="" />
							<?php else : ?>
								<div class="kmbkae-phone-icon-placeholder">PWA</div>
							<?php endif; ?>
							<div class="kmbkae-phone-banner-text">
								<strong><?php echo esc_html( (string) $s['prompt_title'] ); ?></strong>
								<span><?php echo esc_html( (string) $s['prompt_subtitle'] ); ?></span>
							</div>
							<span class="kmbkae-phone-cta"><?php echo esc_html( (string) $s['prompt_button_label'] ); ?></span>
						</div>
					</div>
				</div>

				<div style="margin-top:16px;padding-top:14px;border-top:1px solid #f1f5f9;">
					<h3 style="margin:0 0 8px;font-size:14px;"><?php esc_html_e( 'Export / Import Settings (JSON)', 'kmbk-app-engine' ); ?></h3>
					<div style="display:flex;gap:10px;flex-wrap:wrap;align-items:center;">
						<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
							<input type="hidden" name="action" value="kmbkae_export_settings" />
							<?php wp_nonce_field( 'kmbkae_export_settings', 'kmbkae_export_nonce' ); ?>
							<button type="submit" class="button"><?php esc_html_e( 'Export JSON', 'kmbk-app-engine' ); ?></button>
						</form>
						<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" enctype="multipart/form-data" style="display:flex;gap:6px;align-items:center;">
							<input type="hidden" name="action" value="kmbkae_import_settings" />
							<?php wp_nonce_field( 'kmbkae_import_settings', 'kmbkae_import_nonce' ); ?>
							<input type="file" name="kmbkae_import_file" accept="application/json,.json" required style="max-width:190px;" />
							<button type="submit" class="button"><?php esc_html_e( 'Import', 'kmbk-app-engine' ); ?></button>
						</form>
					</div>
				</div>

				<?php if ( ! $plugin->is_pro_active() ) : ?>
					<div class="kmbkae-pro-callout" style="margin-top:16px;">
						<strong><?php esc_html_e( 'Unlock Web Push, App-Shell & Store Packaging with KMBK App Engine Pro', 'kmbk-app-engine' ); ?></strong>
						<p><?php esc_html_e( 'Add self-hosted VAPID Web Push Notifications (Android, Desktop & iOS 16.4+), Standalone Top + Bottom App-Shell with WooCommerce Cart Badges, Prompt Targeting & QR Code, Dynamic Pre-Caching & Save-for-Offline, Google Play TWA / iOS Universal Links, and Time-Series Analytics.', 'kmbk-app-engine' ); ?></p>
					</div>
				<?php endif; ?>
			</div>
		</div>
		<?php
	}

	/**
	 * @param array<string, mixed> $s Settings.
	 */
	private function render_identity_tab( array $s ): void {
		$icons       = kmbk_app_engine()->icons->get_active_icons();
		$icon_id     = absint( $s['icon_attachment_id'] ?? 0 );
		$preview     = $icons['icon_192'] ?? ( $icon_id ? (string) wp_get_attachment_image_url( $icon_id, 'thumbnail' ) : '' );
		$ss_mob_id   = absint( $s['screenshot_mobile_id'] ?? 0 );
		$ss_mob_url  = $ss_mob_id ? (string) wp_get_attachment_image_url( $ss_mob_id, 'thumbnail' ) : '';
		$ss_desk_id  = absint( $s['screenshot_desktop_id'] ?? 0 );
		$ss_desk_url = $ss_desk_id ? (string) wp_get_attachment_image_url( $ss_desk_id, 'thumbnail' ) : '';
		$saved_cats  = is_array( $s['categories'] ?? null ) ? $s['categories'] : array();
		$splashes    = is_array( $s['generated_splashes'] ?? null ) ? $s['generated_splashes'] : array();
		?>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="kmbkae-panel">
			<input type="hidden" name="action" value="kmbkae_save_settings" />
			<input type="hidden" name="kmbkae_tab" value="identity" />
			<?php wp_nonce_field( 'kmbkae_save_settings', 'kmbkae_settings_nonce' ); ?>

			<h2><?php esc_html_e( 'App Identity, Icons, iOS Splashes & Richer Install UI', 'kmbk-app-engine' ); ?></h2>
			<table class="form-table">
				<tr>
					<th><?php esc_html_e( 'Enable PWA', 'kmbk-app-engine' ); ?></th>
					<td>
						<label><input type="checkbox" name="enabled" value="1" <?php checked( ! empty( $s['enabled'] ) ); ?> /> <?php esc_html_e( 'Serve Web App Manifest, Service Worker, and iOS/Android meta tags', 'kmbk-app-engine' ); ?></label>
					</td>
				</tr>
				<tr>
					<th><label for="kmbkae_app_name"><?php esc_html_e( 'Application Name', 'kmbk-app-engine' ); ?></label></th>
					<td><input type="text" id="kmbkae_app_name" name="app_name" value="<?php echo esc_attr( (string) $s['app_name'] ); ?>" class="regular-text" required /></td>
				</tr>
				<tr>
					<th><label for="kmbkae_short_name"><?php esc_html_e( 'Short Name', 'kmbk-app-engine' ); ?></label></th>
					<td>
						<input type="text" id="kmbkae_short_name" name="short_name" value="<?php echo esc_attr( (string) $s['short_name'] ); ?>" maxlength="16" class="regular-text" required />
						<p class="description"><?php esc_html_e( 'Displayed beneath the Home Screen icon (12 characters or fewer recommended).', 'kmbk-app-engine' ); ?></p>
					</td>
				</tr>
				<tr>
					<th><label for="kmbkae_description"><?php esc_html_e( 'Description', 'kmbk-app-engine' ); ?></label></th>
					<td><input type="text" id="kmbkae_description" name="description" value="<?php echo esc_attr( (string) $s['description'] ); ?>" class="large-text" /></td>
				</tr>
				<tr>
					<th><label for="kmbkae_start_url"><?php esc_html_e( 'Start URL & UTM Tracking', 'kmbk-app-engine' ); ?></label></th>
					<td>
						<input type="text" id="kmbkae_start_url" name="start_url" value="<?php echo esc_attr( (string) $s['start_url'] ); ?>" class="regular-text code" />
						<div style="margin-top:8px;">
							<label><input type="checkbox" name="utm_enabled" value="1" <?php checked( ! empty( $s['utm_enabled'] ) ); ?> /> <?php esc_html_e( 'Append UTM parameters to start_url for installed PWA attribution:', 'kmbk-app-engine' ); ?></label>
						</div>
						<div style="display:flex;gap:8px;flex-wrap:wrap;margin-top:6px;">
							<input type="text" name="utm_source" value="<?php echo esc_attr( (string) $s['utm_source'] ); ?>" placeholder="utm_source (pwa)" style="width:140px;" />
							<input type="text" name="utm_medium" value="<?php echo esc_attr( (string) $s['utm_medium'] ); ?>" placeholder="utm_medium (homescreen)" style="width:160px;" />
							<input type="text" name="utm_campaign" value="<?php echo esc_attr( (string) $s['utm_campaign'] ); ?>" placeholder="utm_campaign (optional)" style="width:170px;" />
						</div>
					</td>
				</tr>
				<tr>
					<th><label for="kmbkae_display"><?php esc_html_e( 'Display Mode, Orientation & iOS Status Bar', 'kmbk-app-engine' ); ?></label></th>
					<td>
						<select id="kmbkae_display" name="display">
							<option value="standalone" <?php selected( $s['display'], 'standalone' ); ?>><?php esc_html_e( 'Standalone (Recommended)', 'kmbk-app-engine' ); ?></option>
							<option value="minimal-ui" <?php selected( $s['display'], 'minimal-ui' ); ?>><?php esc_html_e( 'Minimal UI', 'kmbk-app-engine' ); ?></option>
							<option value="fullscreen" <?php selected( $s['display'], 'fullscreen' ); ?>><?php esc_html_e( 'Fullscreen', 'kmbk-app-engine' ); ?></option>
							<option value="browser" <?php selected( $s['display'], 'browser' ); ?>><?php esc_html_e( 'Browser Tab', 'kmbk-app-engine' ); ?></option>
						</select>
						<select name="orientation" style="margin-left:6px;">
							<option value="any" <?php selected( $s['orientation'], 'any' ); ?>><?php esc_html_e( 'Any Orientation', 'kmbk-app-engine' ); ?></option>
							<option value="portrait" <?php selected( $s['orientation'], 'portrait' ); ?>><?php esc_html_e( 'Portrait', 'kmbk-app-engine' ); ?></option>
							<option value="landscape" <?php selected( $s['orientation'], 'landscape' ); ?>><?php esc_html_e( 'Landscape', 'kmbk-app-engine' ); ?></option>
						</select>
						<select name="ios_status_bar" style="margin-left:6px;">
							<option value="default" <?php selected( (string) $s['ios_status_bar'], 'default' ); ?>><?php esc_html_e( 'iOS Bar: Default', 'kmbk-app-engine' ); ?></option>
							<option value="black" <?php selected( (string) $s['ios_status_bar'], 'black' ); ?>><?php esc_html_e( 'iOS Bar: Black', 'kmbk-app-engine' ); ?></option>
							<option value="black-translucent" <?php selected( (string) $s['ios_status_bar'], 'black-translucent' ); ?>><?php esc_html_e( 'iOS Bar: Translucent', 'kmbk-app-engine' ); ?></option>
						</select>
					</td>
				</tr>
				<tr>
					<th><?php esc_html_e( 'Theme & Background Colors', 'kmbk-app-engine' ); ?></th>
					<td>
						<label style="margin-right:16px;"><?php esc_html_e( 'Theme Color:', 'kmbk-app-engine' ); ?> <input type="color" name="theme_color" value="<?php echo esc_attr( (string) $s['theme_color'] ); ?>" /></label>
						<label style="margin-right:16px;"><?php esc_html_e( 'Splash Background:', 'kmbk-app-engine' ); ?> <input type="color" name="background_color" value="<?php echo esc_attr( (string) $s['background_color'] ); ?>" /></label>
						<label><?php esc_html_e( 'Maskable Padding:', 'kmbk-app-engine' ); ?> <input type="color" name="icon_maskable_bg" value="<?php echo esc_attr( (string) $s['icon_maskable_bg'] ); ?>" /></label>
						<div style="margin-top:10px;">
							<label>
								<input type="checkbox" name="theme_color_dark_enabled" value="1" <?php checked( '' !== (string) $s['theme_color_dark'] ); ?> />
								<?php esc_html_e( 'Separate Dark Mode Status Bar Color:', 'kmbk-app-engine' ); ?>
							</label>
							<input type="color" name="theme_color_dark" value="<?php echo esc_attr( (string) ( $s['theme_color_dark'] ?: '#0f172a' ) ); ?>" style="margin-left:6px;" />
						</div>
					</td>
				</tr>
				<tr>
					<th><?php esc_html_e( 'Master App Icon (512×512 PNG)', 'kmbk-app-engine' ); ?></th>
					<td>
						<div class="kmbkae-icon-picker">
							<input type="hidden" id="kmbkae_icon_id" name="icon_attachment_id" value="<?php echo esc_attr( (string) $icon_id ); ?>" />
							<div class="kmbkae-icon-preview" id="kmbkae_icon_preview">
								<?php if ( '' !== $preview ) : ?>
									<img src="<?php echo esc_url( $preview ); ?>" alt="" />
								<?php else : ?>
									<span>512×512</span>
								<?php endif; ?>
							</div>
							<div>
								<button type="button" class="button" id="kmbkae_pick_icon"><?php esc_html_e( 'Choose / Upload Icon', 'kmbk-app-engine' ); ?></button>
								<button type="button" class="button" id="kmbkae_clear_icon"><?php esc_html_e( 'Remove', 'kmbk-app-engine' ); ?></button>
								<label style="display:block;margin-top:8px;">
									<input type="checkbox" name="ios_splash_enabled" value="1" <?php checked( ! empty( $s['ios_splash_enabled'] ) ); ?> />
									<?php
									/* translators: %d: Number of active iOS splash screens. */
									echo esc_html( sprintf( __( 'Auto-generate branded iOS Splash Screens (%d currently active)', 'kmbk-app-engine' ), count( $splashes ) ) );
									?>
								</label>
								<label style="display:block;margin-top:4px;">
									<input type="checkbox" name="kmbkae_regen_icons" value="1" />
									<?php esc_html_e( 'Force regenerate all icons & iOS splash screens on save', 'kmbk-app-engine' ); ?>
								</label>
							</div>
						</div>
					</td>
				</tr>
				<tr>
					<th><?php esc_html_e( 'Richer Install Screenshots', 'kmbk-app-engine' ); ?></th>
					<td>
						<p class="description" style="margin-bottom:10px;"><?php esc_html_e( 'Add a portrait mobile screenshot and/or landscape desktop screenshot to unlock Chrome & Edge’s App-Store-style richer install dialog.', 'kmbk-app-engine' ); ?></p>
						<div style="display:flex;gap:24px;flex-wrap:wrap;">
							<div class="kmbkae-icon-picker">
								<input type="hidden" id="kmbkae_ss_mobile_id" name="screenshot_mobile_id" value="<?php echo esc_attr( (string) $ss_mob_id ); ?>" />
								<div class="kmbkae-icon-preview" id="kmbkae_ss_mobile_preview">
									<?php echo '' !== $ss_mob_url ? '<img src="' . esc_url( $ss_mob_url ) . '" alt="" />' : '<span>Mobile</span>'; ?>
								</div>
								<div>
									<button type="button" class="button" id="kmbkae_pick_ss_mobile"><?php esc_html_e( 'Mobile (Narrow)', 'kmbk-app-engine' ); ?></button><br />
									<button type="button" class="button" id="kmbkae_clear_ss_mobile" style="margin-top:4px;"><?php esc_html_e( 'Remove', 'kmbk-app-engine' ); ?></button>
								</div>
							</div>
							<div class="kmbkae-icon-picker">
								<input type="hidden" id="kmbkae_ss_desktop_id" name="screenshot_desktop_id" value="<?php echo esc_attr( (string) $ss_desk_id ); ?>" />
								<div class="kmbkae-icon-preview" id="kmbkae_ss_desktop_preview">
									<?php echo '' !== $ss_desk_url ? '<img src="' . esc_url( $ss_desk_url ) . '" alt="" />' : '<span>Desktop</span>'; ?>
								</div>
								<div>
									<button type="button" class="button" id="kmbkae_pick_ss_desktop"><?php esc_html_e( 'Desktop (Wide)', 'kmbk-app-engine' ); ?></button><br />
									<button type="button" class="button" id="kmbkae_clear_ss_desktop" style="margin-top:4px;"><?php esc_html_e( 'Remove', 'kmbk-app-engine' ); ?></button>
								</div>
							</div>
						</div>
					</td>
				</tr>
				<tr>
					<th><?php esc_html_e( 'App Categories', 'kmbk-app-engine' ); ?></th>
					<td>
						<div style="display:flex;flex-wrap:wrap;gap:10px 16px;">
							<?php foreach ( ManifestEndpoint::allowed_categories() as $cat ) : ?>
								<label><input type="checkbox" name="categories[]" value="<?php echo esc_attr( $cat ); ?>" <?php checked( in_array( $cat, $saved_cats, true ) ); ?> /> <?php echo esc_html( ucfirst( $cat ) ); ?></label>
							<?php endforeach; ?>
						</div>
					</td>
				</tr>
				<tr>
					<th><?php esc_html_e( 'Web Share Target (Android)', 'kmbk-app-engine' ); ?></th>
					<td>
						<label><input type="checkbox" name="share_target_enabled" value="1" <?php checked( ! empty( $s['share_target_enabled'] ) ); ?> /> <?php esc_html_e( 'Allow Android users to share text/links into this site from the OS Share sheet', 'kmbk-app-engine' ); ?></label>
						<div style="display:flex;gap:8px;flex-wrap:wrap;margin-top:8px;">
							<input type="text" name="share_target_action" value="<?php echo esc_attr( (string) $s['share_target_action'] ); ?>" placeholder="/ (Action URL)" class="code" style="width:160px;" />
							<input type="text" name="share_target_param_title" value="<?php echo esc_attr( (string) $s['share_target_param_title'] ); ?>" placeholder="title param (s)" class="code" style="width:130px;" />
							<input type="text" name="share_target_param_text" value="<?php echo esc_attr( (string) $s['share_target_param_text'] ); ?>" placeholder="text param" class="code" style="width:130px;" />
							<input type="text" name="share_target_param_url" value="<?php echo esc_attr( (string) $s['share_target_param_url'] ); ?>" placeholder="url param" class="code" style="width:130px;" />
						</div>
					</td>
				</tr>
			</table>

			<?php submit_button( __( 'Save Identity & Generate Icons/Splashes', 'kmbk-app-engine' ) ); ?>
		</form>
		<?php
	}

	/**
	 * @param array<string, mixed> $s Settings.
	 */
	private function render_caching_tab( array $s ): void {
		$pages = get_pages( array( 'post_status' => 'publish' ) );
		?>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="kmbkae-panel">
			<input type="hidden" name="action" value="kmbkae_save_settings" />
			<input type="hidden" name="kmbkae_tab" value="caching" />
			<?php wp_nonce_field( 'kmbkae_save_settings', 'kmbkae_settings_nonce' ); ?>

			<h2><?php esc_html_e( 'Smart Caching, TTL Limits & Offline Fallback', 'kmbk-app-engine' ); ?></h2>
			<table class="form-table">
				<tr>
					<th><label for="kmbkae_strategy"><?php esc_html_e( 'Caching Strategy', 'kmbk-app-engine' ); ?></label></th>
					<td>
						<select id="kmbkae_strategy" name="cache_strategy">
							<option value="balanced" <?php selected( $s['cache_strategy'], 'balanced' ); ?>><?php esc_html_e( 'Balanced (Recommended) — Network-First HTML, Stale-While-Revalidate CSS/JS, Cache-First Images', 'kmbk-app-engine' ); ?></option>
							<option value="fresh" <?php selected( $s['cache_strategy'], 'fresh' ); ?>><?php esc_html_e( 'Fresh-First — Network-First HTML/CSS/JS, Cache-First Images', 'kmbk-app-engine' ); ?></option>
							<option value="offline" <?php selected( $s['cache_strategy'], 'offline' ); ?>><?php esc_html_e( 'Offline-Heavy — Stale-While-Revalidate HTML & Assets, Cache-First Images', 'kmbk-app-engine' ); ?></option>
						</select>
					</td>
				</tr>
				<tr>
					<th><?php esc_html_e( 'Automatic Safety Bypasses & Performance', 'kmbk-app-engine' ); ?></th>
					<td>
						<label style="display:block;margin-bottom:6px;"><input type="checkbox" name="bypass_woocommerce" value="1" <?php checked( ! empty( $s['bypass_woocommerce'] ) ); ?> /> <?php esc_html_e( 'Never cache WooCommerce Cart, Checkout, My Account, or AJAX cart calls', 'kmbk-app-engine' ); ?></label>
						<label style="display:block;margin-bottom:6px;"><input type="checkbox" name="bypass_logged_in" value="1" <?php checked( ! empty( $s['bypass_logged_in'] ) ); ?> /> <?php esc_html_e( 'Respect private/no-store headers (protects logged-in users & KMBK Member Engine gated pages)', 'kmbk-app-engine' ); ?></label>
						<label style="display:block;margin-bottom:6px;"><input type="checkbox" name="clear_cache_on_auth" value="1" <?php checked( ! empty( $s['clear_cache_on_auth'] ) ); ?> /> <?php esc_html_e( 'Automatically clear cached HTML pages on WordPress login / logout', 'kmbk-app-engine' ); ?></label>
						<label style="display:block;"><input type="checkbox" name="navigation_preload" value="1" <?php checked( ! empty( $s['navigation_preload'] ) ); ?> /> <?php esc_html_e( 'Enable Service Worker Navigation Preload for faster Network-First page loads', 'kmbk-app-engine' ); ?></label>
					</td>
				</tr>
				<tr>
					<th><?php esc_html_e( 'Cache Size Caps & TTL', 'kmbk-app-engine' ); ?></th>
					<td>
						<label style="margin-right:14px;"><?php esc_html_e( 'Max Pages:', 'kmbk-app-engine' ); ?> <input type="number" name="max_page_entries" value="<?php echo esc_attr( (string) $s['max_page_entries'] ); ?>" min="10" max="200" style="width:72px;" /></label>
						<label style="margin-right:14px;"><?php esc_html_e( 'Max CSS/JS:', 'kmbk-app-engine' ); ?> <input type="number" name="max_asset_entries" value="<?php echo esc_attr( (string) $s['max_asset_entries'] ); ?>" min="20" max="300" style="width:72px;" /></label>
						<label style="margin-right:14px;"><?php esc_html_e( 'Max Images:', 'kmbk-app-engine' ); ?> <input type="number" name="max_image_entries" value="<?php echo esc_attr( (string) $s['max_image_entries'] ); ?>" min="10" max="300" style="width:72px;" /></label>
						<label><?php esc_html_e( 'Page TTL (hrs):', 'kmbk-app-engine' ); ?> <input type="number" name="cache_ttl_hours" value="<?php echo esc_attr( (string) $s['cache_ttl_hours'] ); ?>" min="1" max="720" style="width:72px;" /></label>
					</td>
				</tr>
				<tr>
					<th><label for="kmbkae_excluded"><?php esc_html_e( 'Excluded URL Patterns', 'kmbk-app-engine' ); ?></label></th>
					<td>
						<textarea id="kmbkae_excluded" name="excluded_urls" rows="5" class="large-text code"><?php echo esc_textarea( (string) $s['excluded_urls'] ); ?></textarea>
						<p class="description"><?php esc_html_e( 'One URL path or query substring per line. /wp-admin/, /wp-login.php, /wp-json/, and Range media requests are always excluded.', 'kmbk-app-engine' ); ?></p>
					</td>
				</tr>
				<tr>
					<th><?php esc_html_e( 'Offline Fallback Screen', 'kmbk-app-engine' ); ?></th>
					<td>
						<label style="margin-right:18px;"><input type="radio" name="offline_mode" value="builtin" <?php checked( $s['offline_mode'], 'builtin' ); ?> /> <?php esc_html_e( 'Built-In Branded Offline Card (auto-reloads when back online)', 'kmbk-app-engine' ); ?></label>
						<label><input type="radio" name="offline_mode" value="page" <?php checked( $s['offline_mode'], 'page' ); ?> /> <?php esc_html_e( 'Custom WordPress Page', 'kmbk-app-engine' ); ?></label>
						<div style="margin-top:10px;">
							<select name="offline_page_id">
								<option value="0"><?php esc_html_e( '— Select Custom Page (optional) —', 'kmbk-app-engine' ); ?></option>
								<?php foreach ( $pages as $pg ) : ?>
									<option value="<?php echo esc_attr( (string) $pg->ID ); ?>" <?php selected( (int) $s['offline_page_id'], (int) $pg->ID ); ?>><?php echo esc_html( $pg->post_title ); ?></option>
								<?php endforeach; ?>
							</select>
						</div>
					</td>
				</tr>
				<tr>
					<th><label for="kmbkae_off_head"><?php esc_html_e( 'Built-In Offline Copy', 'kmbk-app-engine' ); ?></label></th>
					<td>
						<input type="text" id="kmbkae_off_head" name="offline_heading" value="<?php echo esc_attr( (string) $s['offline_heading'] ); ?>" class="regular-text" placeholder="<?php esc_attr_e( 'You are currently offline', 'kmbk-app-engine' ); ?>" /><br />
						<textarea name="offline_message" rows="2" class="large-text" style="margin-top:6px;"><?php echo esc_textarea( (string) $s['offline_message'] ); ?></textarea>
					</td>
				</tr>
				<tr>
					<th><?php esc_html_e( 'Live Status Toasts', 'kmbk-app-engine' ); ?></th>
					<td>
						<label style="display:block;margin-bottom:6px;"><input type="checkbox" name="toast_offline_enabled" value="1" <?php checked( ! empty( $s['toast_offline_enabled'] ) ); ?> /> <?php esc_html_e( 'Show subtle toast when visitor goes offline or reconnects', 'kmbk-app-engine' ); ?></label>
						<label style="display:block;"><input type="checkbox" name="toast_update_enabled" value="1" <?php checked( ! empty( $s['toast_update_enabled'] ) ); ?> /> <?php esc_html_e( 'Show "New version available — Refresh" toast when Service Worker updates (waits safely for user click)', 'kmbk-app-engine' ); ?></label>
					</td>
				</tr>
				<tr>
					<th><?php esc_html_e( 'Clean Uninstall', 'kmbk-app-engine' ); ?></th>
					<td>
						<label><input type="checkbox" name="delete_data_on_uninstall" value="1" <?php checked( ! empty( $s['delete_data_on_uninstall'] ) ); ?> /> <?php esc_html_e( 'Delete all KMBK App Engine settings, tables, generated icons, and iOS splashes when uninstalled', 'kmbk-app-engine' ); ?></label>
					</td>
				</tr>
			</table>

			<?php submit_button( __( 'Save Caching & Offline Settings', 'kmbk-app-engine' ) ); ?>
		</form>
		<?php
	}

	/**
	 * @param array<string, mixed> $s Settings.
	 */
	private function render_prompt_tab( array $s ): void {
		?>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="kmbkae-panel">
			<input type="hidden" name="action" value="kmbkae_save_settings" />
			<input type="hidden" name="kmbkae_tab" value="prompt" />
			<?php wp_nonce_field( 'kmbkae_save_settings', 'kmbkae_settings_nonce' ); ?>

			<h2><?php esc_html_e( 'Smart Android + iOS/iPadOS Install Prompt', 'kmbk-app-engine' ); ?></h2>
			<table class="form-table">
				<tr>
					<th><?php esc_html_e( 'Install Banners', 'kmbk-app-engine' ); ?></th>
					<td>
						<label style="display:block;margin-bottom:6px;"><input type="checkbox" name="prompt_enabled" value="1" <?php checked( ! empty( $s['prompt_enabled'] ) ); ?> /> <?php esc_html_e( 'Show branded Install Banner on Chrome, Edge & Android (beforeinstallprompt)', 'kmbk-app-engine' ); ?></label>
						<label style="display:block;"><input type="checkbox" name="prompt_ios_enabled" value="1" <?php checked( ! empty( $s['prompt_ios_enabled'] ) ); ?> /> <?php esc_html_e( 'Show guided "Tap Share → Add to Home Screen" sheet on iOS & iPadOS Safari', 'kmbk-app-engine' ); ?></label>
					</td>
				</tr>
				<tr>
					<th><label for="kmbkae_pos"><?php esc_html_e( 'Banner Position & Color Theme', 'kmbk-app-engine' ); ?></label></th>
					<td>
						<select id="kmbkae_pos" name="prompt_position">
							<option value="bottom" <?php selected( $s['prompt_position'], 'bottom' ); ?>><?php esc_html_e( 'Floating Bottom Card (Recommended)', 'kmbk-app-engine' ); ?></option>
							<option value="top" <?php selected( $s['prompt_position'], 'top' ); ?>><?php esc_html_e( 'Floating Top Bar', 'kmbk-app-engine' ); ?></option>
						</select>
						<select name="prompt_theme" style="margin-left:8px;">
							<option value="auto" <?php selected( (string) $s['prompt_theme'], 'auto' ); ?>><?php esc_html_e( 'Auto Light / Dark Mode', 'kmbk-app-engine' ); ?></option>
							<option value="light" <?php selected( (string) $s['prompt_theme'], 'light' ); ?>><?php esc_html_e( 'Always Light', 'kmbk-app-engine' ); ?></option>
							<option value="dark" <?php selected( (string) $s['prompt_theme'], 'dark' ); ?>><?php esc_html_e( 'Always Dark', 'kmbk-app-engine' ); ?></option>
						</select>
					</td>
				</tr>
				<tr>
					<th><label for="kmbkae_ptitle"><?php esc_html_e( 'Banner Heading', 'kmbk-app-engine' ); ?></label></th>
					<td><input type="text" id="kmbkae_ptitle" name="prompt_title" value="<?php echo esc_attr( (string) $s['prompt_title'] ); ?>" class="regular-text" /></td>
				</tr>
				<tr>
					<th><label for="kmbkae_psub"><?php esc_html_e( 'Banner Subtitle', 'kmbk-app-engine' ); ?></label></th>
					<td><input type="text" id="kmbkae_psub" name="prompt_subtitle" value="<?php echo esc_attr( (string) $s['prompt_subtitle'] ); ?>" class="large-text" /></td>
				</tr>
				<tr>
					<th><label for="kmbkae_pbtn"><?php esc_html_e( 'Install Button Label', 'kmbk-app-engine' ); ?></label></th>
					<td><input type="text" id="kmbkae_pbtn" name="prompt_button_label" value="<?php echo esc_attr( (string) $s['prompt_button_label'] ); ?>" class="regular-text" /></td>
				</tr>
				<tr>
					<th><label for="kmbkae_cool"><?php esc_html_e( 'Dismiss Cooldown (Days)', 'kmbk-app-engine' ); ?></label></th>
					<td><input type="number" id="kmbkae_cool" name="prompt_cooldown_days" value="<?php echo esc_attr( (string) $s['prompt_cooldown_days'] ); ?>" min="0" max="365" style="width:90px;" /> <?php esc_html_e( 'days before showing the banner again after a visitor taps "Not now"', 'kmbk-app-engine' ); ?></td>
				</tr>
				<tr>
					<th><?php esc_html_e( 'Manual Install Shortcode & Gutenberg Block', 'kmbk-app-engine' ); ?></th>
					<td>
						<code>[kmbk_app_engine_install label="Install App"]</code> &nbsp;or insert the <strong>PWA Install Button</strong> Gutenberg block.
						<p class="description"><?php esc_html_e( 'Automatically triggers native install on Android/Desktop or opens the iOS/iPadOS Safari install guide.', 'kmbk-app-engine' ); ?></p>
					</td>
				</tr>
			</table>

			<?php submit_button( __( 'Save Install Prompt Settings', 'kmbk-app-engine' ) ); ?>
		</form>
		<?php
	}
}
