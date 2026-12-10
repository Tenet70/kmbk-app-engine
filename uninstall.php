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
delete_option( 'kmbk_app_engine_pro_vapid' );
delete_option( 'kmbk_app_engine_pro_db_version' );
delete_transient( 'kmbk_app_engine_live_probe' );

global $wpdb;
// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.DirectDatabaseQuery.SchemaChange
$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}kmbkae_push_subscriptions" );
// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.DirectDatabaseQuery.SchemaChange
$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}kmbkae_push_campaigns" );
// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.DirectDatabaseQuery.SchemaChange
$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}kmbkae_analytics_daily" );

$kmbk_app_engine_uploads = wp_upload_dir();
foreach ( array( 'kmbk-app-engine/icons', 'kmbk-app-engine/splashes' ) as $kmbk_app_engine_sub ) {
	$kmbk_app_engine_dir = trailingslashit( $kmbk_app_engine_uploads['basedir'] ) . $kmbk_app_engine_sub;
	if ( is_dir( $kmbk_app_engine_dir ) ) {
		$kmbk_app_engine_files = glob( trailingslashit( $kmbk_app_engine_dir ) . '*.png' );
		if ( is_array( $kmbk_app_engine_files ) ) {
			foreach ( $kmbk_app_engine_files as $kmbk_app_engine_file ) {
				wp_delete_file( $kmbk_app_engine_file );
			}
		}
	}
}
