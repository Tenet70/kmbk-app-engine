<?php
/**
 * Plugin Name:       KMBK App Engine — Modern WordPress PWA
 * Plugin URI:        https://github.com/Tenet70/kmbk-app-engine
 * Description:       Progressive Web App engine for WordPress with Service Workers, auto maskable & iOS splash icons, WooCommerce-safe caching, WP-CLI, and Health Check.
 * Version:           1.2.0
 * Requires at least: 6.2
 * Requires PHP:      7.4
 * Author:            KMBK App Engine
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       kmbk-app-engine
 *
 * @package KMBKAppEngine
 */

declare(strict_types=1);

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'KMBK_APP_ENGINE_VERSION', '1.2.0' );
define( 'KMBK_APP_ENGINE_FILE', __FILE__ );
define( 'KMBK_APP_ENGINE_PATH', plugin_dir_path( __FILE__ ) );
define( 'KMBK_APP_ENGINE_URL', plugin_dir_url( __FILE__ ) );
define( 'KMBK_APP_ENGINE_BASENAME', plugin_basename( __FILE__ ) );

require_once KMBK_APP_ENGINE_PATH . 'src/Autoloader.php';

\KMBKAppEngine\Autoloader::register();

register_activation_hook( __FILE__, array( \KMBKAppEngine\Plugin::class, 'activate' ) );
register_deactivation_hook( __FILE__, array( \KMBKAppEngine\Plugin::class, 'deactivate' ) );

/**
 * Return the singleton KMBK App Engine instance.
 */
function kmbk_app_engine(): \KMBKAppEngine\Plugin {
	return \KMBKAppEngine\Plugin::instance();
}

add_action(
	'plugins_loaded',
	static function (): void {
		kmbk_app_engine()->boot();
	}
);
