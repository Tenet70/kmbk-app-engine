<?php
/**
 * Branded built-in Offline Fallback Page endpoint (/kmbk-app-offline/ & ?kmbk_app_engine_offline=1).
 *
 * @package KMBKAppEngine\Pwa
 */

declare(strict_types=1);

namespace KMBKAppEngine\Pwa;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class OfflineEndpoint {

	public function register_hooks(): void {
		add_action( 'init', array( self::class, 'register_rewrite_rules' ) );
		add_filter( 'query_vars', array( $this, 'register_query_vars' ) );
		add_action( 'template_redirect', array( $this, 'maybe_serve_offline' ), 1 );
	}

	public static function register_rewrite_rules(): void {
		add_rewrite_rule( '^kmbk-app-offline/?$', 'index.php?kmbk_app_engine_offline=1', 'top' );
	}

	/**
	 * @param array<int, string> $vars Query vars.
	 * @return array<int, string>
	 */
	public function register_query_vars( array $vars ): array {
		$vars[] = 'kmbk_app_engine_offline';
		return $vars;
	}

	public function maybe_serve_offline(): void {
		if ( ! get_query_var( 'kmbk_app_engine_offline' ) ) {
			return;
		}

		$plugin   = kmbk_app_engine();
		$settings = $plugin->get_settings();
		$icons    = $plugin->icons->get_active_icons();
		$icon_url = $icons['icon_192'] ?? '';
		$app_name = (string) ( $settings['app_name'] ?: get_bloginfo( 'name' ) );
		$heading  = (string) ( $settings['offline_heading'] ?: __( 'You are currently offline', 'kmbk-app-engine' ) );
		$message  = (string) ( $settings['offline_message'] ?: __( 'Check your internet connection and tap below to reconnect.', 'kmbk-app-engine' ) );
		$theme    = sanitize_hex_color( (string) $settings['theme_color'] ) ?: '#0f172a';
		$bg       = sanitize_hex_color( (string) $settings['background_color'] ) ?: '#ffffff';

		status_header( 200 );
		header( 'Content-Type: text/html; charset=utf-8' );
		header( 'X-Robots-Tag: noindex, nofollow' );
		?>
<!doctype html>
<html <?php language_attributes(); ?>>
<head>
	<meta charset="<?php bloginfo( 'charset' ); ?>" />
	<meta name="viewport" content="width=device-width, initial-scale=1" />
	<meta name="theme-color" content="<?php echo esc_attr( $theme ); ?>" />
	<title><?php echo esc_html( $heading . ' — ' . $app_name ); ?></title>
	<style>
		* { box-sizing: border-box; }
		body {
			margin: 0;
			min-height: 100vh;
			display: flex;
			align-items: center;
			justify-content: center;
			padding: 24px;
			font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif;
			background: <?php echo esc_attr( $bg ); ?>;
			color: #0f172a;
		}
		.kmbkae-offline-card {
			width: 100%;
			max-width: 420px;
			background: #ffffff;
			border: 1px solid #e2e8f0;
			border-radius: 20px;
			padding: 36px 28px;
			text-align: center;
			box-shadow: 0 20px 45px rgba(15, 23, 42, 0.08);
		}
		.kmbkae-offline-icon {
			width: 72px;
			height: 72px;
			border-radius: 18px;
			object-fit: cover;
			margin: 0 auto 18px;
			display: block;
			box-shadow: 0 8px 20px rgba(15, 23, 42, 0.12);
		}
		.kmbkae-offline-badge {
			display: inline-block;
			font-size: 11px;
			font-weight: 700;
			letter-spacing: 0.08em;
			text-transform: uppercase;
			color: #475569;
			background: #f1f5f9;
			padding: 5px 12px;
			border-radius: 999px;
			margin-bottom: 14px;
		}
		h1 { margin: 0 0 10px; font-size: 22px; line-height: 1.25; }
		p { margin: 0 0 24px; color: #475569; font-size: 15px; line-height: 1.55; }
		.kmbkae-offline-btn {
			display: inline-flex;
			align-items: center;
			justify-content: center;
			gap: 8px;
			padding: 12px 24px;
			border: 0;
			border-radius: 12px;
			background: <?php echo esc_attr( $theme ); ?>;
			color: #ffffff;
			font-size: 15px;
			font-weight: 600;
			cursor: pointer;
		}
		.kmbkae-offline-btn:hover { opacity: 0.92; }
	</style>
</head>
<body>
	<main class="kmbkae-offline-card">
		<?php if ( '' !== $icon_url ) : ?>
			<img class="kmbkae-offline-icon" src="<?php echo esc_url( $icon_url ); ?>" alt="<?php echo esc_attr( $app_name ); ?>" />
		<?php endif; ?>
		<div class="kmbkae-offline-badge"><?php echo esc_html( $app_name ); ?></div>
		<h1><?php echo esc_html( $heading ); ?></h1>
		<p><?php echo esc_html( $message ); ?></p>
		<button type="button" class="kmbkae-offline-btn" onclick="window.location.reload();">
			<?php esc_html_e( 'Try Again', 'kmbk-app-engine' ); ?>
		</button>
	</main>
	<?php
	wp_print_inline_script_tag(
		"window.addEventListener('online', function () { window.location.reload(); });"
	);
	?>
</body>
</html>
		<?php
		exit;
	}
}
