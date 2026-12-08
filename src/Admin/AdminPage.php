<?php
/**
 * KMBK App Engine WP Admin Dashboard (Health Check, Identity & Icons, Caching & Offline, Install Prompt).
 *
 * @package KMBKAppEngine\Admin
 */

declare(strict_types=1);

namespace KMBKAppEngine\Admin;

use KMBKAppEngine\Plugin;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class AdminPage {

	public function register_hooks(): void {
		add_action( 'admin_menu', array( $this, 'register_menu' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_assets' ) );
		add_action( 'admin_post_kmbkae_save_settings', array( $this, 'handle_save_settings' ) );
		add_action( 'admin_post_kmbkae_quick_action', array( $this, 'handle_quick_action' ) );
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
	 * Handle quick actions (bump SW cache version or flush rewrite rules).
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
			$msg = 'rewrites_flushed';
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
			$icon_id     = absint( $_POST['icon_attachment_id'] ?? 0 );
			$maskable_bg = sanitize_hex_color( (string) wp_unslash( $_POST['icon_maskable_bg'] ?? '#ffffff' ) ) ?: '#ffffff';
			$prev_id     = absint( $plugin->get_setting( 'icon_attachment_id', 0 ) );
			$prev_bg     = (string) $plugin->get_setting( 'icon_maskable_bg', '#ffffff' );

			$update = array(
				'enabled'            => ! empty( $_POST['enabled'] ) ? 1 : 0,
				'app_name'           => sanitize_text_field( (string) wp_unslash( $_POST['app_name'] ?? '' ) ),
				'short_name'         => mb_substr( sanitize_text_field( (string) wp_unslash( $_POST['short_name'] ?? '' ) ), 0, 16 ),
				'description'        => sanitize_text_field( (string) wp_unslash( $_POST['description'] ?? '' ) ),
				'start_url'          => sanitize_text_field( (string) wp_unslash( $_POST['start_url'] ?? Plugin::default_start_path() ) ),
				'display'            => in_array( $_POST['display'] ?? 'standalone', array( 'standalone', 'fullscreen', 'minimal-ui', 'browser' ), true ) ? sanitize_key( (string) $_POST['display'] ) : 'standalone',
				'orientation'        => in_array( $_POST['orientation'] ?? 'any', array( 'any', 'portrait', 'landscape', 'natural' ), true ) ? sanitize_key( (string) $_POST['orientation'] ) : 'any',
				'theme_color'        => sanitize_hex_color( (string) wp_unslash( $_POST['theme_color'] ?? '#0f172a' ) ) ?: '#0f172a',
				'background_color'   => sanitize_hex_color( (string) wp_unslash( $_POST['background_color'] ?? '#ffffff' ) ) ?: '#ffffff',
				'icon_attachment_id' => $icon_id,
				'icon_maskable_bg'   => $maskable_bg,
			);

			if ( $icon_id > 0 && ( $icon_id !== $prev_id || $maskable_bg !== $prev_bg || ! empty( $_POST['kmbkae_regen_icons'] ) ) ) {
				$generated = $plugin->icons->generate_from_attachment( $icon_id, $maskable_bg );
				if ( ! empty( $generated ) ) {
					$update['generated_icons'] = $generated;
				}
			} elseif ( 0 === $icon_id ) {
				$update['generated_icons'] = array();
			}
		} elseif ( 'caching' === $tab ) {
			$strategy = sanitize_key( (string) wp_unslash( $_POST['cache_strategy'] ?? 'balanced' ) );
			if ( ! in_array( $strategy, array( 'balanced', 'fresh', 'offline' ), true ) ) {
				$strategy = 'balanced';
			}

			$update = array(
				'cache_strategy'           => $strategy,
				'max_image_entries'        => max( 10, min( 300, absint( $_POST['max_image_entries'] ?? 60 ) ) ),
				'bypass_woocommerce'       => ! empty( $_POST['bypass_woocommerce'] ) ? 1 : 0,
				'bypass_logged_in'         => ! empty( $_POST['bypass_logged_in'] ) ? 1 : 0,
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
			$update = array(
				'prompt_enabled'       => ! empty( $_POST['prompt_enabled'] ) ? 1 : 0,
				'prompt_ios_enabled'   => ! empty( $_POST['prompt_ios_enabled'] ) ? 1 : 0,
				'prompt_position'      => ( 'top' === sanitize_key( (string) wp_unslash( $_POST['prompt_position'] ?? 'bottom' ) ) ) ? 'top' : 'bottom',
				'prompt_title'         => sanitize_text_field( (string) wp_unslash( $_POST['prompt_title'] ?? '' ) ),
				'prompt_subtitle'      => sanitize_text_field( (string) wp_unslash( $_POST['prompt_subtitle'] ?? '' ) ),
				'prompt_button_label'  => sanitize_text_field( (string) wp_unslash( $_POST['prompt_button_label'] ?? 'Install' ) ),
				'prompt_cooldown_days' => max( 0, min( 365, absint( $_POST['prompt_cooldown_days'] ?? 14 ) ) ),
			);
		}

		if ( ! empty( $update ) ) {
			$plugin->update_settings( $update );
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
					<span class="kmbkae-eyebrow"><?php esc_html_e( 'KMBK ENGINE SERIES • PWA', 'kmbk-app-engine' ); ?></span>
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
		$plugin = kmbk_app_engine();
		$icons  = $plugin->icons->get_active_icons();
		$https  = is_ssl() || 0 === strpos( home_url(), 'https://' );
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
				'label' => __( 'App Icons (192×192 & 512×512)', 'kmbk-app-engine' ),
				'ok'    => ! empty( $icons['icon_192'] ) && ! empty( $icons['icon_512'] ),
				'note'  => ( ! empty( $icons['icon_192'] ) && ! empty( $icons['icon_512'] ) ) ? __( 'Standard PNG icons ready for Chrome, Edge & Android.', 'kmbk-app-engine' ) : __( 'Upload a 512×512 icon under App Identity & Icons.', 'kmbk-app-engine' ),
			),
			array(
				'label' => __( 'Android Maskable & iOS Touch Icons', 'kmbk-app-engine' ),
				'ok'    => ! empty( $icons['maskable_512'] ) && ! empty( $icons['apple_180'] ),
				'note'  => ( ! empty( $icons['maskable_512'] ) && ! empty( $icons['apple_180'] ) ) ? __( 'Safe-zone maskable PNGs and 180×180 Apple Touch Icon generated.', 'kmbk-app-engine' ) : __( 'Upload an icon in App Identity & Icons to auto-generate maskable & iOS sizes.', 'kmbk-app-engine' ),
			),
			array(
				'label' => __( 'Dynamic Root-Scoped Service Worker', 'kmbk-app-engine' ),
				'ok'    => true,
				'note'  => sprintf(
					/* translators: 1: SW URL, 2: Cache version */
					__( 'Serving dynamically at %1$s (Cache v%2$s) — no webroot file writes needed.', 'kmbk-app-engine' ),
					$plugin->sw_url(),
					(string) $s['cache_version']
				),
			),
		);

		$passed = count( array_filter( $checks, static fn( array $c ): bool => $c['ok'] ) );
		?>
		<div class="kmbkae-grid-2">
			<div class="kmbkae-panel">
				<div class="kmbkae-panel-header">
					<h2><?php esc_html_e( 'PWA Readiness Health Check', 'kmbk-app-engine' ); ?></h2>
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
							echo esc_html(
								sprintf(
									/* translators: %s: current cache version */
									__( 'Clear & Bump SW Cache (v%s)', 'kmbk-app-engine' ),
									(string) $s['cache_version']
								)
							);
							?>
						</button>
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

				<?php if ( ! $plugin->is_pro_active() ) : ?>
					<div class="kmbkae-pro-callout">
						<strong><?php esc_html_e( 'Unlock Native App-Shell with KMBK App Engine Pro', 'kmbk-app-engine' ); ?></strong>
						<p><?php esc_html_e( 'Add a mobile App-Shell Bottom Tab Bar (standalone mode only), Pull-to-Refresh, Home Screen App Shortcuts, Offline Pre-Cache URLs, and Install & Standalone Analytics (with KMBK Metric Engine integration).', 'kmbk-app-engine' ); ?></p>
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
		$icons   = kmbk_app_engine()->icons->get_active_icons();
		$icon_id = absint( $s['icon_attachment_id'] ?? 0 );
		$preview = $icons['icon_192'] ?? ( $icon_id ? (string) wp_get_attachment_image_url( $icon_id, 'thumbnail' ) : '' );
		?>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="kmbkae-panel">
			<input type="hidden" name="action" value="kmbkae_save_settings" />
			<input type="hidden" name="kmbkae_tab" value="identity" />
			<?php wp_nonce_field( 'kmbkae_save_settings', 'kmbkae_settings_nonce' ); ?>

			<h2><?php esc_html_e( 'App Identity & Automatic Icon Generator', 'kmbk-app-engine' ); ?></h2>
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
					<th><label for="kmbkae_start_url"><?php esc_html_e( 'Start URL (Relative Path)', 'kmbk-app-engine' ); ?></label></th>
					<td>
						<input type="text" id="kmbkae_start_url" name="start_url" value="<?php echo esc_attr( (string) $s['start_url'] ); ?>" class="regular-text code" />
						<p class="description"><?php esc_html_e( 'Path opened when launching the installed app (automatically supports subdirectory installs).', 'kmbk-app-engine' ); ?></p>
					</td>
				</tr>
				<tr>
					<th><label for="kmbkae_display"><?php esc_html_e( 'Display Mode & Orientation', 'kmbk-app-engine' ); ?></label></th>
					<td>
						<select id="kmbkae_display" name="display">
							<option value="standalone" <?php selected( $s['display'], 'standalone' ); ?>><?php esc_html_e( 'Standalone (Native App Feel — Recommended)', 'kmbk-app-engine' ); ?></option>
							<option value="minimal-ui" <?php selected( $s['display'], 'minimal-ui' ); ?>><?php esc_html_e( 'Minimal UI', 'kmbk-app-engine' ); ?></option>
							<option value="fullscreen" <?php selected( $s['display'], 'fullscreen' ); ?>><?php esc_html_e( 'Fullscreen', 'kmbk-app-engine' ); ?></option>
							<option value="browser" <?php selected( $s['display'], 'browser' ); ?>><?php esc_html_e( 'Browser Tab', 'kmbk-app-engine' ); ?></option>
						</select>
						<select name="orientation" style="margin-left:8px;">
							<option value="any" <?php selected( $s['orientation'], 'any' ); ?>><?php esc_html_e( 'Any Orientation', 'kmbk-app-engine' ); ?></option>
							<option value="portrait" <?php selected( $s['orientation'], 'portrait' ); ?>><?php esc_html_e( 'Portrait', 'kmbk-app-engine' ); ?></option>
							<option value="landscape" <?php selected( $s['orientation'], 'landscape' ); ?>><?php esc_html_e( 'Landscape', 'kmbk-app-engine' ); ?></option>
						</select>
					</td>
				</tr>
				<tr>
					<th><?php esc_html_e( 'Theme & Background Colors', 'kmbk-app-engine' ); ?></th>
					<td>
						<label style="margin-right:18px;"><?php esc_html_e( 'Theme / Status Bar:', 'kmbk-app-engine' ); ?> <input type="color" name="theme_color" value="<?php echo esc_attr( (string) $s['theme_color'] ); ?>" /></label>
						<label style="margin-right:18px;"><?php esc_html_e( 'Splash Background:', 'kmbk-app-engine' ); ?> <input type="color" name="background_color" value="<?php echo esc_attr( (string) $s['background_color'] ); ?>" /></label>
						<label><?php esc_html_e( 'Maskable Padding Fill:', 'kmbk-app-engine' ); ?> <input type="color" name="icon_maskable_bg" value="<?php echo esc_attr( (string) $s['icon_maskable_bg'] ); ?>" /></label>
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
									<input type="checkbox" name="kmbkae_regen_icons" value="1" />
									<?php esc_html_e( 'Force regenerate 192×192, 512×512, Maskable & 180×180 Apple Touch PNGs on save', 'kmbk-app-engine' ); ?>
								</label>
								<p class="description"><?php esc_html_e( 'Upload one square PNG (512×512+). KMBK App Engine automatically generates every standard, Android Maskable safe-zone, and iOS icon variant.', 'kmbk-app-engine' ); ?></p>
							</div>
						</div>
					</td>
				</tr>
			</table>

			<?php submit_button( __( 'Save Identity & Generate Icons', 'kmbk-app-engine' ) ); ?>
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

			<h2><?php esc_html_e( 'Smart Caching & Offline Fallback', 'kmbk-app-engine' ); ?></h2>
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
					<th><?php esc_html_e( 'Automatic Safety Bypasses', 'kmbk-app-engine' ); ?></th>
					<td>
						<label style="display:block;margin-bottom:6px;"><input type="checkbox" name="bypass_woocommerce" value="1" <?php checked( ! empty( $s['bypass_woocommerce'] ) ); ?> /> <?php esc_html_e( 'Never cache WooCommerce Cart, Checkout, My Account, or AJAX cart calls', 'kmbk-app-engine' ); ?></label>
						<label style="display:block;"><input type="checkbox" name="bypass_logged_in" value="1" <?php checked( ! empty( $s['bypass_logged_in'] ) ); ?> /> <?php esc_html_e( 'Respect private/no-store headers (protects logged-in users & KMBK Member Engine gated pages)', 'kmbk-app-engine' ); ?></label>
					</td>
				</tr>
				<tr>
					<th><label for="kmbkae_max_images"><?php esc_html_e( 'Image Cache Limit', 'kmbk-app-engine' ); ?></label></th>
					<td><input type="number" id="kmbkae_max_images" name="max_image_entries" value="<?php echo esc_attr( (string) $s['max_image_entries'] ); ?>" min="10" max="300" style="width:90px;" /> <?php esc_html_e( 'cached images max (oldest automatically pruned)', 'kmbk-app-engine' ); ?></td>
				</tr>
				<tr>
					<th><label for="kmbkae_excluded"><?php esc_html_e( 'Excluded URL Patterns', 'kmbk-app-engine' ); ?></label></th>
					<td>
						<textarea id="kmbkae_excluded" name="excluded_urls" rows="5" class="large-text code"><?php echo esc_textarea( (string) $s['excluded_urls'] ); ?></textarea>
						<p class="description"><?php esc_html_e( 'One URL path or query substring per line. /wp-admin/, /wp-login.php, and /wp-json/ are always excluded.', 'kmbk-app-engine' ); ?></p>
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
						<label style="display:block;"><input type="checkbox" name="toast_update_enabled" value="1" <?php checked( ! empty( $s['toast_update_enabled'] ) ); ?> /> <?php esc_html_e( 'Show "New version available — Refresh" toast when Service Worker updates', 'kmbk-app-engine' ); ?></label>
					</td>
				</tr>
				<tr>
					<th><?php esc_html_e( 'Clean Uninstall', 'kmbk-app-engine' ); ?></th>
					<td>
						<label><input type="checkbox" name="delete_data_on_uninstall" value="1" <?php checked( ! empty( $s['delete_data_on_uninstall'] ) ); ?> /> <?php esc_html_e( 'Delete all KMBK App Engine settings and generated icon files when uninstalled', 'kmbk-app-engine' ); ?></label>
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

			<h2><?php esc_html_e( 'Smart Android + iOS Install Prompt', 'kmbk-app-engine' ); ?></h2>
			<table class="form-table">
				<tr>
					<th><?php esc_html_e( 'Install Banners', 'kmbk-app-engine' ); ?></th>
					<td>
						<label style="display:block;margin-bottom:6px;"><input type="checkbox" name="prompt_enabled" value="1" <?php checked( ! empty( $s['prompt_enabled'] ) ); ?> /> <?php esc_html_e( 'Show branded Install Banner on Chrome, Edge & Android (beforeinstallprompt)', 'kmbk-app-engine' ); ?></label>
						<label style="display:block;"><input type="checkbox" name="prompt_ios_enabled" value="1" <?php checked( ! empty( $s['prompt_ios_enabled'] ) ); ?> /> <?php esc_html_e( 'Show guided "Tap Share → Add to Home Screen" sheet on iOS Safari', 'kmbk-app-engine' ); ?></label>
					</td>
				</tr>
				<tr>
					<th><label for="kmbkae_pos"><?php esc_html_e( 'Banner Position', 'kmbk-app-engine' ); ?></label></th>
					<td>
						<select id="kmbkae_pos" name="prompt_position">
							<option value="bottom" <?php selected( $s['prompt_position'], 'bottom' ); ?>><?php esc_html_e( 'Floating Bottom Card (Recommended)', 'kmbk-app-engine' ); ?></option>
							<option value="top" <?php selected( $s['prompt_position'], 'top' ); ?>><?php esc_html_e( 'Floating Top Bar', 'kmbk-app-engine' ); ?></option>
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
					<th><?php esc_html_e( 'Manual Install Button Shortcode', 'kmbk-app-engine' ); ?></th>
					<td>
						<code>[kmbk_app_engine_install label="Install App"]</code>
						<p class="description"><?php esc_html_e( 'Drop anywhere on a page, header, or footer. Automatically triggers native install on Android/Desktop or opens the iOS Safari install guide.', 'kmbk-app-engine' ); ?></p>
					</td>
				</tr>
			</table>

			<?php submit_button( __( 'Save Install Prompt Settings', 'kmbk-app-engine' ) ); ?>
		</form>
		<?php
	}
}
