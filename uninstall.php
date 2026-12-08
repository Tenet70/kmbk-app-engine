<?php
/**
 * Optional clean uninstall for KMBK App Engine.
 *
 * @package KMBKAppEngine
 */

declare(strict_types=1);

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

$kmbk_app_engine_settings = get_option( 'kmbk_app_engine_settings', array() );
if ( empty( $kmbk_app_engine_settings['delete_data_on_uninstall'] ) ) {
	return;
}

delete_option( 'kmbk_app_engine_settings' );
delete_option( 'kmbk_app_engine_version' );
delete_option( 'kmbk_app_engine_pro_settings' );
delete_option( 'kmbk_app_engine_pro_stats' );

$kmbk_app_engine_uploads = wp_upload_dir();
$kmbk_app_engine_dir     = trailingslashit( $kmbk_app_engine_uploads['basedir'] ) . 'kmbk-app-engine/icons';
if ( is_dir( $kmbk_app_engine_dir ) ) {
	$kmbk_app_engine_files = glob( trailingslashit( $kmbk_app_engine_dir ) . '*.png' );
	if ( is_array( $kmbk_app_engine_files ) ) {
		foreach ( $kmbk_app_engine_files as $kmbk_app_engine_file ) {
			wp_delete_file( $kmbk_app_engine_file );
		}
	}
}
